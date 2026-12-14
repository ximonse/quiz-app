<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom.php';
require_once __DIR__.'/../includes/larstig.php';

// Format authored prose after escaping it. Only these fixed tags can be emitted.
$prose = static function (string $text): string {
    $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $formatted = preg_replace(
        ['/(?<!\*)\*\*(?![\s*])([^*\r\n]*?[^\s*])\*\*(?!\*)/u',
         '/(?<!\*)\*(?![\s*])([^*\r\n]*?[^\s*])\*(?!\*)/u'],
        ['<strong>$1</strong>', '<em>$1</em>'],
        $safe
    );
    return $formatted ?? $safe;
};

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) { http_response_code(404); exit('Lärstigen finns inte.'); }
$preview = isset($_GET['preview']);
$shareAfterPreview = $preview && ($_GET['share'] ?? '')==='1';
$teacher = getCurrentTeacherID();
$student = $preview ? null : classroomStudent();
$url = 'larstig.php?id='.$id.($preview ? '&preview=1' : '').($shareAfterPreview ? '&share=1' : '');
$escape = 'classroomEscape';
$posting = $_SERVER['REQUEST_METHOD'] === 'POST';
try {
    if ($preview && !$teacher) throw new QuizAiError('Förhandsgranskning kräver lärarinloggning.',403);
    if (!$preview && !$student) {
        header('Location: ../student/?trail='.$id,true,303);
        exit;
    }
    if ($posting) requireValidCsrf();
    $db = trailDb();
    if ($preview) {
        $trail = trailGet($db,$id,$teacher);
        $version = $trail['draft_revision'];
        $document = json_decode($trail['draft'],true,flags:JSON_THROW_ON_ERROR);
        $previewState = $_SESSION['trail_preview'] ?? null;
        if (($previewState['id'] ?? null) !== $id || ($previewState['version'] ?? null) !== $version) {
            $previewState = ['id'=>$id,'version'=>$version,'revision'=>0,'state'=>trailEmptyState()];
        }
        $revision = $previewState['revision'];
        $state = $previewState['state'];
        $lastPosition = count(trailBlocks($document))-1;
        $browse = filter_var(($posting ? ($_POST['preview_browse'] ?? '') : ($_GET['browse'] ?? '')),FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>0,'max_range'=>$lastPosition]]);
        // A browse page belongs to its form, not to the shared preview session.
        if ($browse !== false && ($browse !== $state['position'] || $state['finished'] ||
            ($browse === $lastPosition && !empty($state['queue'])))) {
            $state = array_replace($state,[
                'position'=>$browse, 'finished'=>false, 'feedback'=>null, 'attempts'=>0, 'queue'=>[], 'supportSeen'=>false
            ]);
        }
    } else {
        $session = trailSession($db,$id,$student);
        $document = json_decode($session['document'],true,flags:JSON_THROW_ON_ERROR);
        $state = json_decode($session['state'],true,flags:JSON_THROW_ON_ERROR);
        $revision = (int)$session['revision'];
    }
    if ($posting) {
        $posted = filter_var($_POST['revision'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $action = $_POST['action'] ?? null;
        $request = $_POST['request'] ?? null;
        $choice = $_POST['choice'] ?? '';
        $checked = $_POST['checked'] ?? [];
        $usedSupport = ($_POST['support'] ?? null) === '1';
        $actions = $preview ? ['answer','retry','next','checklist'] : ['answer','retry','next','checklist','support'];
        if ($posted === false || !is_string($action) || !in_array($action,$actions,true) ||
            !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D',$request) ||
            !is_array($checked) || count($checked)>20 || array_filter($checked,static fn($item)=>!is_string($item)) ||
            !is_string($choice) || strlen($choice)>4096) {
            throw new QuizAiError('Handlingen kunde inte läsas.');
        }
        if ($preview) {
            if ($revision !== $posted || ($_POST['version'] ?? null) !== $version ||
                (isset($_POST['preview_browse']) && $browse === false)) {
                throw new QuizAiError('Utkastet eller förhandsgranskningen har ändrats.',409);
            }
            [$state] = trailApply($document,$state,$action,$choice,$checked,$usedSupport);
            $previewState['state'] = $state;
            $previewState['revision']++;
            if ($state['finished']) {
                trailRecordReview($db,$id,$teacher,$version);
                $_SESSION['trail_preview_complete'] = [$id=>$version];
            }
        } else {
            trailProgress($db,$id,$student,$posted,$request,$action,$choice,$checked,$usedSupport);
            if ($action === 'support') { http_response_code(204); exit; }
        }
        if ($preview) $_SESSION['trail_preview'] = $previewState;
        header('Location: '.$url,true,303);
        exit;
    }
} catch (QuizAiError $e) {
    http_response_code($e->status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<p role="alert">'.$escape($e->getMessage()).'</p>';
    if ($e->status === 409) echo '<a href="'.$escape($url).'">Öppna sparad position</a>';
    exit;
}
$labels = ['purpose'=>'Syfte','prepare'=>'Material','read'=>'Läs','watch'=>'Titta','do'=>'Gör','practice'=>'Träna','finish'=>'Färdig'];
$blocks = trailBlocks($document);
$frontier = $state['position'];
$completed = $state['finished'];
$stepUrl = static fn(int $target): string => $url.($preview ? '&browse='.$target :
    ($target < $frontier && trailLessonPage($document,$target)[1] < $frontier ? '&review='.$target : ''));
$revisit = filter_var($_GET['review'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$revisiting = $revisit !== false && $revisit < $frontier && trailLessonPage($document,$revisit)[1] < $frontier;
if ($revisiting) $state['position'] = $revisit;
$repeating = !$revisiting && trailRepeating($blocks,$state);
[$pageStart, $pageEnd, $lessonText, $lessonImage] = $repeating ?
    [$frontier,$frontier,null,null] : trailLessonPage($document,$state['position']);
$block = $repeating ? trailCurrentBlock($blocks,$state) : $blocks[$pageEnd];
$atEnd = !$revisiting && $state['finished'];
$position = 0;
foreach ($document['moments'] as $index=>$moment) {
    if ($state['position'] < $position + count($moment['blocks'])) break;
    $position += count($moment['blocks']);
}
$isPurpose = !$repeating && $moment['label'] === 'purpose';
$feedback = $revisiting ? null : $state['feedback'];
$isQuestion = $block['type'] === 'question';
$question = $isQuestion ? trailQuestionProjection($block) : null;
$questionType = $question['type'] ?? null;
$usesBoard = in_array($questionType,['sort','order'],true);
$isPicture = $questionType === 'image_choice';
$isHotspot = $questionType === 'image_hotspot';
$hotspotUsesLessonImage = $isHotspot && $question['image']['file'] === ($lessonImage['resource']['image']['file'] ?? null);
$manual = $usesBoard || $isHotspot || ($isPicture && $question['multiple']);
// Tre eller fler alternativ: eleven markerar först och svarar sedan, så ett
// klick bredvid inte räknas som svaret. Två alternativ svarar på klicket.
$picksFirst = $isQuestion && !$manual &&
    count($isPicture ? ($question['choices'] ?? []) : ($question['options'] ?? [])) >= 3;
$hasSubmit = $manual || $picksFirst;
// Ett bräde, en bild eller en utpekningsbild behöver hela bredden, så
// svarsrutan lägger sig längs nederkanten i stället för att ta en spalt.
$wideLayout = $usesBoard || $isHotspot || $isPicture;
$support = $supportImage = null;
if (!$lessonText && isset($block['supportTextBlockId'])) {
    [$supportBlock,$supportImage] = trailSupportContent($document,$block['supportTextBlockId']);
    $support = $supportBlock['body'] ?? null;
}
$canRetry = trailMayRetry($document,$state);
// Rätt svar visas först när inget försök återstår, och bara här i sidan: det
// sparas inte i elevens tillstånd och finns inte i källan under ett omtag.
if ($isQuestion && $feedback && !$feedback['correct'] && !$canRetry) $feedback += trailSolution($block);
$showNext = trailMayAdvance($document,$block,$state,$repeating);
$browseNext = $preview && (!$showNext || $repeating);
$nextLabel = match ($block['type']) {
    'conclusion' => 'Slutför',
    'video' => $preview || $isPurpose ? 'Nästa' : 'Jag har tittat klart',
    'practical' => $preview ? 'Nästa' : 'Jag är klar med uppgiften',
    default => $feedback && !$feedback['correct'] ? 'Fortsätt med frågan olöst' : 'Nästa'
};
$request = trailId();
$workList = $block['type'] === 'checklist' && isset($block['maxVisible']);
$checked = $state['checks'][$block['id']] ?? [];
$window = $workList ? trailChecklistWindow($block,$checked) : null;
$film = $block['type'] === 'video' ? $block : null;
if ($isPurpose) {
    $content = array_column($moment['blocks'],null,'type');
    $film = $content['video'] ?? null;
} elseif (!$film && !$repeating && ($lessonText || in_array($block['type'],['question','checklist','practical','text'],true))) {
    for ($previous = $pageStart - 1; $previous >= max(0,$position-1); $previous--) {
        if ($blocks[$previous]['type'] === 'video') { $film = $blocks[$previous]; break; }
        if ($previous === $position) break;
    }
}
$icons = [
    'purpose'=>'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4 2.8c-.7.3-1 1-1 2.2m0 3h.01"/>',
    'prepare'=>'<path d="M4 7h16v13H4zM8 7V4h8v3M4 12h16"/>',
    'read'=>'<path d="M12 5v15M3 4c4-1 7 0 9 2 2-2 5-3 9-2v15c-4-1-7 0-9 2-2-2-5-3-9-2z"/>',
    'watch'=>'<rect x="3" y="4" width="18" height="16" rx="3"/><path d="m10 8 6 4-6 4z"/>',
    'do'=>'<path d="m4 20 4-1L20 7l-4-4L4 15zM13 6l4 4"/>',
    'practice'=>'<path d="M8 12h8M2 12h2m16 0h2"/><rect x="4" y="7" width="4" height="10" rx="1"/><rect x="16" y="7" width="4" height="10" rx="1"/>',
    'finish'=>'<path d="M5 22V3h14l-3 5 3 5H5"/>',
];
require_once __DIR__.'/../includes/larstig-icons.php';
$workIcons = [
    'pencil'=>$icons['do'],
    'tools'=>'<path d="m3 20 9-9m-6-6 3-3 4 4-3 3zm9 7 6 6-3 3-6-6m1-6 4-4 4 4-4 4"/>',
    'run'=>'<circle cx="16" cy="4" r="2"/><path d="m7 11 4-4 3 2 2 4h4m-7-4-3 6 4 2-1 5m-3-7-3 4H3"/>',
    'binoculars'=>'<circle cx="6" cy="16" r="4"/><circle cx="18" cy="16" r="4"/><path d="m2 15 2-7h4l2 7m4 0 2-7h4l2 7m-12 0h4"/>',
    'hands'=>'<path d="M12 14V5a1 1 0 0 1 2 0v5-7a1 1 0 0 1 2 0v7-5a1 1 0 0 1 2 0v6-3a1 1 0 0 1 2 0v5c0 5-2 8-6 8h-2c-2 0-3-1-4-3l-3-4a2 2 0 0 1 3-2l2 2"/>',
];
$icon = static fn(string $shape): string => '<svg class="ls-icon" viewBox="0 0 24 24" aria-hidden="true">'.$shape.'</svg>';
$readText = match ($block['type']) {
    'question' => $question['prompt'],
    'conclusion' => $block['summary'].' '.$block['nextAction'],
    'video','practical' => $block['instruction'],
    'image' => $block['alt'],
    'checklist' => implode('. ',array_column($window['items'] ?? $block['items'],'label')),
    default => $block['body'],
};
$renderImage = static function (array $image, bool $frame = false) use ($escape, $prose): void { ?>
    <?php if ($image['resource']['kind'] === 'placeholder'): ?><p><?= $escape($image['resource']['note']) ?></p>
    <?php else: ?><figure class="ls-media<?= $frame ? ' ls-media--frame' : '' ?>"><img src="../api/question-image.php?file=<?= rawurlencode($image['resource']['image']['file']) ?>"
        alt="<?= $escape($image['alt']) ?>"><?php if ($frame || isset($image['caption'])): ?><figcaption><?= $prose($image['caption'] ?? '') ?></figcaption><?php endif; ?></figure><?php endif; ?>
<?php };
$language = trailLanguage($document);
?>
<!doctype html>
<html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $escape($document['title']) ?></title>
<link rel="stylesheet" href="../assets/larstig.css?v=<?= filemtime(__DIR__.'/../assets/larstig.css') ?>">
<?php if ($isHotspot): ?><link rel="stylesheet" href="../assets/larstig-hotspots.css?v=<?= filemtime(__DIR__.'/../assets/larstig-hotspots.css') ?>"><?php endif; ?>
<?php if ($usesBoard): ?><link rel="stylesheet" href="../engine/sort.css"><?php endif; ?>
<body class="larstig"><main class="ls-shell">
<header class="ls-header"><h1 lang="<?= $language ?>" data-speak-lang="<?= $language ?>"><?= $escape($document['title']) ?></h1>
<button type="button" class="ls-listen" id="trail-read" aria-label="Uppläsning" aria-pressed="true"><?= $icon('<path d="M3 9v6h4l5 4V5L7 9z"/><path class="ls-sound-on" d="M16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12"/><path class="ls-sound-off" d="m16 9 6 6m0-6-6 6"/>') ?></button>
<?php if ($preview): ?><a class="ls-draft-link" href="../admin/larstig.php?id=<?= $id ?><?= $shareAfterPreview ? '&amp;library=1&amp;share=1#trail-publication' : '' ?>">Till utkastet</a>
<?php else: ?><a class="ls-home" href="../student/"><?= $icon('<path d="m3 10 9-7 9 7M5 9v12h14V9M10 21v-7h4v7"/>') ?>Hem</a><?php endif; ?></header>
<?php if ($preview): ?><p>Förhandsgranskning. Du kan hoppa mellan moment och slutföra granskningen vid avslutet.</p><?php endif; ?>
<?php if ($language !== 'sv'): ?><p class="ls-voice-note" id="trail-voice-note" role="status" hidden></p><?php endif; ?>
<ol class="ls-steps" aria-label="Arbetsmoment">
<?php $start = 0;
foreach ($document['moments'] as $step=>$entry):
    $end = $start + count($entry['blocks']);
    $done = !$preview && ($completed || $end <= $frontier);
    // D28: a moment passed with an unsolved question gets a neutral mark, not ✓.
    $open = $done && array_intersect(array_column($entry['blocks'],'id'),array_keys(array_filter($state['results'] ?? [],static fn($r)=>$r==='unresolved')));
    $current = $step === $index && !$atEnd && !$repeating; ?>
    <?php if ($repeating && $step === $index): ?>
        <li class="ls-step" aria-current="step"><span class="ls-step-icon" aria-hidden="true"><?= $icon($icons['practice']) ?></span>
            <span>Repetera</span></li>
    <?php endif; ?>
    <li class="ls-step" <?= $current ? 'aria-current="step"' : '' ?> data-state="<?= $open ? 'open' : ($done ? 'done' : 'pending') ?>">
        <?php if ($preview || $start <= $frontier): ?>
        <a class="ls-step-link" href="<?= $escape($stepUrl($start)) ?>">
        <?php endif; ?>
        <span class="ls-step-icon" aria-hidden="true"><?= trailCustomIcon($entry['icon'] ?? [],$icon) ?? $icon($workIcons[$entry['workIcon'] ?? ''] ?? $icons[$entry['label']]) ?></span>
        <?php // The step says what the moment is, in the teacher's own words. The purpose page has no
        // ordinary title: its title is the heading the pupil reads, so the step keeps the type word.
        $stepName = $entry['label'] === 'purpose' || trim($entry['title'] ?? '') === ''
            ? $labels[$entry['label']] : $entry['title']; ?>
        <span class="ls-step-name" title="<?= $escape($stepName) ?>"><?= $escape($stepName) ?></span>
        <?php if ($open): ?><span class="ls-step-state ls-step-state--open" aria-label="Genomfört, med olöst fråga">○</span>
        <?php elseif ($done): ?><span class="ls-step-state" aria-label="Klart">✓</span><?php endif; ?>
        <?php if ($preview || $start <= $frontier): ?></a><?php endif; ?>
    </li>
<?php $start = $end; endforeach; ?>
</ol>
<section class="ls-card" aria-labelledby="moment" lang="<?= $language ?>" data-speak-lang="<?= $language ?>">
<?php $use = trailUse($document);
// The use colours the first big card and is written out at its top. Later pages keep their own look.
$firstUse = $use !== null && $pageStart === 0 && !$repeating && !$atEnd ? $use : null;
$useMark = $firstUse === null ? '' : '<p class="ls-use">'.$escape(TRAIL_USES[$firstUse]).'</p>';
$useAttr = $firstUse === null ? '' : ' data-use="'.$firstUse.'"'; ?>
<?php if ($isPurpose): ?>
<div class="ls-goal-card ls-purpose-card"<?= $useAttr ?>>
    <?= $useMark ?>
    <h2 id="moment"><?= $escape(trailPurposeHeading($moment)) ?></h2>
    <?php if ($lessonText || $lessonImage): ?>
        <div<?= $lessonText && $lessonImage ? ' class="ls-reading"' : '' ?>>
            <?php if ($lessonText): ?><p><?= $prose($lessonText['body']) ?></p><?php endif; ?>
            <?php if ($lessonImage) $renderImage($lessonImage); ?>
        </div>
    <?php endif; ?>
<?php elseif ($block['type'] !== 'introduction'): ?>
<h2 id="moment"><?= $atEnd ? 'Färdig' : ($repeating ? 'Repetition' : $escape($moment['title'])) ?></h2>
<?php if ($repeating): $left = count($state['queue']); ?>
<!-- What is repeated and why, before the question (E). -->
<p class="ls-review-intro">Här kommer frågorna du inte löste under lärstigen, en i taget. Försök igen nu när du har gått igenom hela stigen.
<strong><?= $left === 1 ? 'En fråga kvar.' : $left.' frågor kvar.' ?></strong></p>
<?php endif; ?>
<?php endif; ?>
<?php if ($film): ?>
    <div class="ls-film" data-film="<?= $escape($film['id']) ?>">
    <h3><?= $escape($film['title']) ?></h3>
    <p><?= $prose($film['instruction']) ?></p>
    <?php if (isset($film['description'])): ?><p><?= $prose($film['description']) ?></p><?php endif; ?>
    <?php if ($film['resource']['kind'] === 'link'):
        $filmUrl = $film['resource']['url'];
        $filmPath = parse_url($filmUrl, PHP_URL_PATH) ?? '';
        $directVideo = preg_match('/\.(mp4|webm|ogv)$/iD',$filmPath);
        $embedUrl = null;
        $embedPolicy = 'no-referrer';
        $drivePlayer = false;
        if (!$directVideo) {
            $host = strtolower(parse_url($filmUrl, PHP_URL_HOST) ?? '');
            parse_str(parse_url($filmUrl, PHP_URL_QUERY) ?? '',$query);
            $videoId = $host === 'youtu.be' ? ltrim($filmPath,'/') :
                (in_array($host,['youtube.com','www.youtube.com','m.youtube.com'],true) && $filmPath === '/watch' ? ($query['v'] ?? '') : '');
            if (is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$videoId)) {
                $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $videoId;
                $embedPolicy = 'origin';
            } elseif ($host === 'drive.google.com' && preg_match('~^/file/d/([A-Za-z0-9_-]+)/(?:view|preview)/?$~D', $filmPath, $driveFile)) {
                $embedUrl = 'https://drive.google.com/file/d/' . $driveFile[1] . '/preview';
                $drivePlayer = true;
                $resourceKey = $query['resourcekey'] ?? null;
                if (is_string($resourceKey) && preg_match('/^[A-Za-z0-9_-]+$/D', $resourceKey)) {
                    $embedUrl .= '?resourcekey=' . $resourceKey;
                }
            }
        }
        if ($directVideo || $embedUrl): ?>
            <button type="button" class="ls-film-open" id="trail-film-open" aria-haspopup="dialog">
                <span aria-hidden="true">▶</span> Visa filmen
            </button>
            <dialog class="ls-film-dialog" id="trail-film-dialog" aria-labelledby="trail-film-title">
                <header class="ls-film-dialog-header">
                    <h2 id="trail-film-title"><?= $escape($film['title']) ?></h2>
                    <form method="dialog"><button type="submit" class="ls-film-close" aria-label="Stäng" autofocus><span aria-hidden="true">×</span></button></form>
                </header>
                <?php if ($directVideo): ?>
                    <video controls playsinline preload="none" src="<?= $escape($filmUrl) ?>"></video>
                <?php else: ?>
                    <?php if ($drivePlayer): ?><div class="ls-film-drive"><?php endif; ?>
                    <iframe title="<?= $escape($film['title']) ?>" data-src="<?= $escape($embedUrl) ?>" referrerpolicy="<?= $embedPolicy ?>" allowfullscreen></iframe>
                    <?php if ($drivePlayer): ?></div><?php endif; ?>
                <?php endif; ?>
            </dialog>
        <?php endif; ?>
        <a href="<?= $escape($filmUrl) ?>" target="_blank" rel="noopener noreferrer">Öppna filmen i ny flik</a>
    <?php else: ?><p><?= $escape($film['resource']['note']) ?></p><?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($isPurpose): ?>
</div>
<?php elseif ($block['type'] === 'introduction'): ?>
    <div class="ls-opening">
        <div class="ls-goal-card"<?= $useAttr ?>>
            <?= $useMark ?>
            <h2 id="moment"><?= $escape(trailGoalHeading($document)) ?></h2>
            <ul class="ls-goals"><?php foreach ($document['learningGoals'] as $goal): ?><li><?= $prose($goal) ?></li><?php endforeach; ?></ul>
        </div>
        <aside class="ls-opening-note" aria-labelledby="opening-note">
            <h3 id="opening-note">Tänk på</h3>
            <p><?= $prose($block['body']) ?></p>
        </aside>
    </div>
<?php elseif ($block['type'] === 'conclusion'): ?>
    <p><?= $prose($block['summary']) ?></p>
    <?php $actionText = $atEnd ? ($block['afterCompletion'] ?? null) : $block['nextAction']; ?>
    <?php if ($actionText !== null): ?><p><strong><?= $prose($actionText) ?></strong></p><?php endif; ?>
<?php elseif ($lessonText): ?>
    <div class="<?= $lessonImage && (!$hotspotUsesLessonImage || $revisiting) ? 'ls-reading' : '' ?>">
        <p><?= $prose($lessonText['body']) ?></p>
        <?php if ($lessonImage && (!$hotspotUsesLessonImage || $revisiting)) $renderImage($lessonImage); ?>
    </div>
    <?php if ($revisiting && $isQuestion): ?><p><?= $escape($readText) ?></p><?php endif; ?>
<?php elseif ($block['type'] === 'image'): ?>
    <?php $renderImage($block, frame: true); ?>
<?php elseif ($block['type'] === 'practical'): ?>
    <p><?= $prose($block['instruction']) ?></p>
    <ul><?php foreach ($block['criteria'] as $criterion): ?><li><?= $prose($criterion) ?></li><?php endforeach; ?></ul>
<?php elseif ($revisiting && $isQuestion): ?>
    <p><?= $escape($readText) ?></p>
<?php elseif ($revisiting && $block['type'] === 'checklist'): ?>
    <ul><?php foreach ($window['items'] ?? $block['items'] as $item): ?><li><?= $prose($item['label']) ?></li><?php endforeach; ?></ul>
<?php elseif (!$isQuestion && !in_array($block['type'],['checklist','video'],true)): ?>
    <p><?= $prose($block['body']) ?></p>
<?php endif; ?>
<?php if ($revisiting): ?>
<?php if ($isHotspot && !$hotspotUsesLessonImage): ?>
<figure class="ls-media"><img src="../api/question-image.php?file=<?= rawurlencode($question['image']['file']) ?>"
    alt="<?= $escape($question['image']['alt']) ?>"></figure>
<?php endif; ?>
<nav class="ls-nav" aria-label="Tidigare steg">
<?php if ($pageStart > 0): ?><a class="ls-button ls-back" href="<?= $escape($url.'&review='.($pageStart-1)) ?>">Tillbaka</a><?php endif; ?>
<a class="ls-button ls-button--primary" href="<?= $escape($stepUrl($pageEnd+1)) ?>">Nästa</a>
</nav>
<?php elseif (!$atEnd): ?>
<form method="post" id="trail-form"><?= csrfField() ?>
<input type="hidden" name="revision" value="<?= $revision ?>">
<input type="hidden" name="request" value="<?= $request ?>">
<?php if ($preview): ?>
<input type="hidden" name="version" value="<?= $version ?>">
<?php if ($browse !== false): ?><input type="hidden" name="preview_browse" value="<?= $browse ?>"><?php endif; ?>
<?php endif; ?>
<input type="hidden" name="choice" value="">
<input type="hidden" name="support" value="<?= $isQuestion && ($lessonText || !empty($state['supportSeen'])) ? '1' : '0' ?>">
<?php if ($block['type'] === 'checklist'): ?>
    <fieldset id="trail-materials"<?= $workList ? ' class="ls-worklist"' : '' ?>>
<?php if ($workList): ?>
<legend class="ls-visually-hidden">Arbetssteg</legend>
<?php foreach ($checked as $idChecked): ?><input type="hidden" name="checked[]" value="<?= $escape($idChecked) ?>"><?php endforeach; ?>
<ol start="<?= (array_key_first($window['items']) ?? 0)+1 ?>">
<?php foreach ($window['items'] as $itemIndex=>$item):
    $done = in_array($item['id'],$checked,true);
    $active = $itemIndex === $window['current'];
    $pending = !$done && !$active && $item['required'];
    $status = $done ? 'Klar' : ($active ? 'Aktuell' : ($pending ? 'Kommer sedan' : 'Valfri'));
?>
    <li data-state="<?= $escape($status) ?>">
        <label><input type="checkbox" name="checked[]" value="<?= $escape($item['id']) ?>"
            <?= $done ? 'checked disabled' : ($pending ? 'disabled' : '') ?>
            >
            <span><?= $prose($item['label']) ?></span>
        </label>
    </li>
<?php endforeach; ?>
</ol>
<?php $extras = array_filter($block['items'],static fn($item)=>!$item['required']); ?>
<?php if ($extras): ?>
<details class="ls-extras"><summary><?= $icon('<path d="M5 12h14M12 5v14"/>') ?><span class="ls-visually-hidden">Valfria extrauppgifter</span></summary>
<?php foreach ($extras as $item): $done = in_array($item['id'],$checked,true); ?>
<label><input type="checkbox" name="checked[]" value="<?= $escape($item['id']) ?>" <?= $done ? 'checked disabled' : '' ?>>
<span><?= $prose($item['label']) ?></span></label>
<?php endforeach; ?>
</details>
<?php endif; ?>
<?php else: ?>
    <legend class="ls-visually-hidden">Utrustning</legend>
    <?php foreach ($block['items'] as $item): ?>
        <label><input type="checkbox" name="checked[]" value="<?= $escape($item['id']) ?>"
            <?= in_array($item['id'],$state['checks'][$block['id']] ?? [],true) ? 'checked' : '' ?>>
            <?= $prose($item['label']) ?><?= $item['required'] ? '' : ' (valfritt)' ?></label>
    <?php endforeach; ?>
<?php endif; ?>
    </fieldset>
    <button type="submit" name="action" value="checklist" id="trail-checklist" hidden></button>
    <noscript><button name="action" value="checklist">Spara material</button></noscript>
<?php endif; ?>
<?php if ($isQuestion): ?>
<div class="ls-question-layout<?= $wideLayout ? ' ls-ribbon-layout' : ' ls-choice-layout' ?>">
<?php if (!$wideLayout): ?>
<!-- Frågan står över båda spalterna, så svarsrutan börjar i höjd med det
     översta svarsalternativet i stället för med frågetexten. -->
<h3 class="ls-question-prompt ls-question-head"><?= $escape($readText) ?></h3>
<?php endif; ?>
<div class="ls-question-content">
<?php if ($support !== null): ?>
<button type="button" class="ls-button ls-support-open" aria-haspopup="dialog" aria-controls="trail-support">Visa stödtext</button>
<dialog class="ls-support" id="trail-support" aria-labelledby="trail-support-title"
    <?= !$preview && empty($state['supportSeen']) ? 'data-support-request="'.trailId().'"' : '' ?>>
    <h3 id="trail-support-title" tabindex="-1" autofocus>Stödtext</h3>
    <div class="ls-support-content" tabindex="0">
        <?php if ($supportImage): ?>
        <div class="ls-reading"><p><?= $prose($support) ?></p><?php $renderImage($supportImage); ?></div>
        <?php else: ?><p><?= $prose($support) ?></p><?php endif; ?>
    </div>
    <div class="ls-support-actions">
        <button type="button" class="ls-button ls-button--primary ls-support-close">Tillbaka till frågan</button>
    </div>
</dialog>
<?php endif; ?>
<?php if (!$isHotspot && $question['image'] && $question['image']['file'] !== ($lessonImage['resource']['image']['file'] ?? null)): ?>
<figure class="ls-media"><img src="../api/question-image.php?file=<?= rawurlencode($question['image']['file']) ?>"
    alt="<?= $escape($question['image']['alt']) ?>"></figure>
<?php endif; ?>
<?php if ($usesBoard): ?>
<h3 class="ls-question-prompt"><?= $escape($readText) ?></h3>
<p><?= $questionType === 'sort' ? 'Flytta föremålen till rätt fält.' : 'Lägg föremålen i rätt ordning på linjen.' ?> Du kan välja ett föremål med Enter eller mellanslag och sedan välja plats.</p>
<div id="trail-sort" class="sort-board">
<?php if ($questionType === 'order'): ?>
<div class="order-track <?= $question['orientation'] === 'vertical' ? 'vertical' : '' ?>">
    <div class="order-labels"><?php foreach (['start','middle','end'] as $label): ?><span><?= $escape($question['labels'][$label]) ?></span><?php endforeach; ?></div>
    <div class="order-line" data-field="line" data-axis="<?= $question['orientation'] === 'vertical' ? 'y' : 'x' ?>" tabindex="0" aria-label="Ordning"></div>
</div>
<?php else: ?><div class="sort-fields"></div><?php endif; ?>
<div class="sort-tray" data-field="" tabindex="0" aria-label="Objekt som inte ligger i något fält"></div></div>
<p id="trail-sort-status" class="ls-sort-status" role="status"></p>
<?php elseif ($isHotspot): ?>
<figure class="ls-media">
    <div id="trail-hotspots" class="ls-hotspot-image" role="group" aria-labelledby="trail-hotspot-prompt">
        <img src="../api/question-image.php?file=<?= rawurlencode($question['image']['file']) ?>"
            alt="<?= $escape($question['image']['alt']) ?>">
        <?php foreach ($question['areas'] as $index=>$area): ?>
        <label class="ls-hotspot-area" data-shape="<?= $escape($area['shape']) ?>" data-speak="<?= TRAIL_AREA_LABEL[$language] ?> <?= chr(65+$index) ?>"
            style="left:<?= $area['x']/10 ?>%;top:<?= $area['y']/10 ?>%;width:<?= $area['width']/10 ?>%;height:<?= $area['height']/10 ?>%">
            <input class="ls-visually-hidden" type="radio" name="hotspot" value="<?= $escape($area['id']) ?>"
                <?= ($feedback['selectedId'] ?? null) === $area['id'] ? 'checked' : '' ?> <?= $feedback ? 'disabled' : '' ?>>
            <?php if ($area['shape'] !== 'polygon'): ?><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <?php if ($area['shape'] === 'ellipse'): ?><ellipse cx="50" cy="50" rx="48" ry="48"/>
                <?php else: ?><rect x="2" y="2" width="96" height="96"/><?php endif; ?>
            </svg><?php endif; ?>
            <span><span class="ls-visually-hidden"><?= TRAIL_AREA_LABEL[$language] ?> </span><?= chr(65+$index) ?></span>
        </label>
        <?php endforeach; ?>
    </div>
    <?php if ($hotspotUsesLessonImage && isset($lessonImage['caption'])): ?>
    <figcaption><?= $prose($lessonImage['caption']) ?></figcaption>
    <?php endif; ?>
</figure>
<h3 class="ls-question-prompt" id="trail-hotspot-prompt"><?= $escape($readText) ?></h3>
<?php elseif ($isPicture): ?>
<h3 class="ls-question-prompt"><?= $escape($readText) ?></h3>
<p><?= $question['multiple'] ? 'Välj alla bilder som stämmer.' : 'Välj en bild.' ?></p>
<div id="trail-pictures"></div>
<?php else: ?><div id="trail-choice"></div><?php endif; ?>
<script type="application/json" id="trail-question"><?= json_encode($question+['feedback'=>$feedback],
    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
</div>
<div class="ls-question-response">
<?php if ($feedback): ?>
<div class="ls-feedback" tabindex="-1" data-state="<?= $feedback['correct'] ? 'correct' : 'retry' ?>" id="trail-feedback">
    <strong><?= $feedback['correct'] ? 'Rätt svar' : 'Tänk efter' ?></strong>
    <?php if ($usesBoard): ?><p><?= $feedback['right'] ?> av <?= $feedback['total'] ?> <?= $questionType === 'order' ? 'i rätt ordning' : 'rätt placerade' ?>.</p><?php endif; ?>
    <?php if ($isPicture): ?><p><?= $feedback['right'] ?> rätt valda, <?= $feedback['wrong'] ?> fel valda och <?= $feedback['missed'] ?> missade.</p><?php endif; ?>
    <p><?= $prose($feedback['correct'] ? ($block['correctFeedback'] ?? 'Du kan gå vidare.') :
        ($block['incorrectFeedback'] ?? ($canRetry ? ($isHotspot && !isset($block['supportTextBlockId']) ?
            'Titta på bilden igen och jämför områdena.' : 'Tänk på vad som står i undervisningstexten.') :
            'Du kan fortsätta med frågan markerad som olöst.'))) ?></p>
    <?php if (!$feedback['correct'] && !$canRetry && !$repeating && $document['settings']['repeatWrongAtEnd']): ?>
    <p>Frågan kommer tillbaka i slutrepetitionen.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php endif; ?>
<div class="ls-nav">
<?php if ($pageStart>0): ?><a class="ls-button ls-back" href="<?= $escape($url.($preview ? '&browse=' : '&review=').($pageStart-1)) ?>">Tillbaka</a><?php endif; ?>
<?php if ($isQuestion): ?>
<button type="submit" class="ls-button ls-button--primary" name="action" value="answer" id="trail-answer"
    <?= $hasSubmit && !$feedback ? '' : 'hidden' ?> <?= $isHotspot || $picksFirst ? 'disabled' : '' ?>><?= $usesBoard ? 'Kontrollera svaret' : 'Svara' ?></button>
<?php endif; ?>
<?php if ($canRetry): ?><button name="action" value="retry" class="ls-button ls-button--primary">Försök igen</button><?php endif; ?>
<?php if ($browseNext): ?>
<a class="ls-button <?= $showNext ? 'ls-button--secondary' : 'ls-button--primary' ?>"
    href="<?= $escape($stepUrl($repeating ? $frontier : $pageEnd+1)) ?>">
    <?= $repeating ? 'Gå till avslutet' : ($isQuestion ? 'Nästa utan att svara' : 'Nästa utan att bocka av') ?>
</a>
<?php endif; ?>
<?php $retryOffered = $canRetry && $feedback && !$feedback['correct']; ?>
<?php if ($showNext || (!$preview && !$retryOffered && !$hasSubmit)): ?>
<button name="action" value="next" class="ls-button <?= $retryOffered ? 'ls-button--secondary' : 'ls-button--primary' ?>" <?= $showNext ? '' : 'disabled' ?>><?= $showNext ? $nextLabel : 'Nästa' ?></button>
<?php endif; ?>
</div>
<?php if ($isQuestion): ?></div><?php endif; ?>
</form>
<?php elseif ($preview): ?>
<?php if ($trail['published'] === $version): ?>
<p role="status"><strong>Granskningen är registrerad.</strong> Den här versionen är redan publicerad.</p>
<div class="ls-nav"><a class="ls-button ls-button--primary" href="../admin/larstig.php?<?= $escape(http_build_query(['id'=>$id,'share'=>'trail:'.$id])) ?>#trail-assignment">Dela</a>
<a class="ls-button ls-button--secondary" href="../admin/larstig.php?id=<?= $escape($id) ?>">Tillbaka till utkastet</a></div>
<?php else: ?>
<p role="status"><strong>Granskningen är registrerad.</strong> Lärstigen är inte publicerad än.</p>
<!-- From review straight to sharing (H): publish this reviewed revision, then the share dialog opens on the trail's own page (D31). -->
<form method="post" action="../admin/larstig.php?<?= $escape(http_build_query(['id'=>$id,'library'=>'1','share'=>'1'])) ?>" class="ls-nav">
<?= csrfField() ?><input type="hidden" name="revision" value="<?= $escape($version) ?>">
<button class="ls-button ls-button--primary" name="action" value="publish">Publicera och dela</button>
<a class="ls-button ls-button--secondary" href="../admin/larstig.php?id=<?= $escape($id) ?>">Tillbaka till utkastet</a>
</form>
<?php endif; ?>
<?php else: ?><a href="../student/">Mina uppgifter</a><?php endif; ?>
</section></main>
<script src="../engine/tts.js?v=<?= filemtime(__DIR__.'/../engine/tts.js') ?>"></script>
<script src="../engine/hold-speak.js?v=<?= filemtime(__DIR__.'/../engine/hold-speak.js') ?>"></script>
<?php if ($usesBoard && !$revisiting): ?>
<script src="../engine/drag-board.js?v=<?= filemtime(__DIR__.'/../engine/drag-board.js') ?>"></script>
<script src="../engine/sort-board.js?v=<?= filemtime(__DIR__.'/../engine/sort-board.js') ?>"></script>
<?php elseif ($isPicture && !$revisiting): ?>
<script src="../engine/picture-choice.js"></script>
<?php elseif ($isQuestion && !$isHotspot && !$revisiting): ?>
<script src="../assets/vendor/react-18.3.1.min.js"></script>
<script src="../assets/vendor/react-dom-18.3.1.min.js"></script>
<script src="../engine/choice-question.js"></script>
<?php endif; ?>
<?php if ($isHotspot): ?><script src="../engine/larstig-hotspots.js?v=<?= filemtime(__DIR__.'/../engine/larstig-hotspots.js') ?>"></script><?php endif; ?>
<script src="../engine/larstig.js?v=<?= filemtime(__DIR__.'/../engine/larstig.js') ?>"></script>
</body></html>
