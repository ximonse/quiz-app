<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom.php';
require_once __DIR__.'/../includes/larstig.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) { http_response_code(404); exit('Lärstigen finns inte.'); }
$preview = isset($_GET['preview']);
$teacher = getCurrentTeacherID();
$student = $preview ? null : classroomStudent();
$url = 'larstig.php?id='.$id.($preview ? '&preview=1' : '');
$escape = 'classroomEscape';
try {
    if ($preview && !$teacher) throw new QuizAiError('Förhandsgranskning kräver lärarinloggning.',403);
    if (!$preview && !$student) {
        header('Location: ../student/?trail='.$id,true,303);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') requireValidCsrf();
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
    } else {
        $session = trailSession($db,$id,$student);
        $document = json_decode($session['document'],true,flags:JSON_THROW_ON_ERROR);
        $state = json_decode($session['state'],true,flags:JSON_THROW_ON_ERROR);
        $revision = (int)$session['revision'];
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $posted = filter_var($_POST['revision'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $action = $_POST['action'] ?? null;
        $request = $_POST['request'] ?? null;
        $choice = $_POST['choice'] ?? '';
        $checked = $_POST['checked'] ?? [];
        $usedSupport = ($_POST['support'] ?? null) === '1';
        if ($posted === false || !is_string($action) || !in_array($action,['answer','retry','next','checklist'],true) ||
            !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D',$request) ||
            !is_array($checked) || count($checked)>20 || array_filter($checked,static fn($item)=>!is_string($item)) ||
            !is_string($choice) || ($choice !== '' && !preg_match('/^[a-f0-9]{32}$/D',$choice))) {
            throw new QuizAiError('Handlingen kunde inte läsas.');
        }
        if ($preview) {
            if ($revision !== $posted || ($_POST['version'] ?? null) !== $version) {
                throw new QuizAiError('Utkastet eller förhandsgranskningen har ändrats.',409);
            }
            [$state] = trailApply($document,$state,$action,$choice,$checked,$usedSupport);
            $previewState['state'] = $state;
            $previewState['revision']++;
            if ($state['finished']) $_SESSION['trail_preview_complete'] = [$id=>$version];
        } else {
            trailProgress($db,$id,$student,$posted,$request,$action,$choice,$checked,$usedSupport);
        }
        if ($preview) $_SESSION['trail_preview'] = $previewState;
        header('Location: '.$url,true,303);
        exit;
    }
    if ($preview) $_SESSION['trail_preview'] = $previewState;
} catch (QuizAiError $e) {
    http_response_code($e->status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<p role="alert">'.$escape($e->getMessage()).'</p>';
    if ($e->status === 409) echo '<a href="'.$escape($url).'">Öppna sparad position</a>';
    exit;
}
$labels = ['prepare'=>'Material','read'=>'Läs','watch'=>'Titta','do'=>'Gör','practice'=>'Träna','finish'=>'Färdig'];
$blocks = trailBlocks($document);
$frontier = $state['position'];
$revisit = filter_var($_GET['review'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$revisiting = $revisit !== false && $revisit < $frontier;
if ($revisiting) $state['position'] = $revisit;
$repeating = !$revisiting && trailRepeating($blocks,$state);
$block = trailCurrentBlock($blocks,$state);
$atEnd = !$revisiting && $state['finished'];
$position = 0;
foreach ($document['moments'] as $index=>$moment) {
    if ($state['position'] < $position + count($moment['blocks'])) break;
    $position += count($moment['blocks']);
}
$feedback = $revisiting ? null : $state['feedback'];
$isQuestion = $block['type'] === 'question';
$optionLabels = $isQuestion ? trailOptions($block) : [];
$support = null;
if (isset($block['supportTextBlockId'])) {
    foreach ($blocks as $candidate) {
        if ($candidate['id'] === $block['supportTextBlockId']) { $support = $candidate['body']; break; }
    }
}
$canRetry = trailMayRetry($document,$state);
$showNext = trailMayAdvance($document,$block,$state,$repeating);
$nextLabel = match ($block['type']) {
    'conclusion' => 'Slutför',
    'video' => 'Jag har tittat klart',
    'practical' => 'Jag är klar med uppgiften',
    default => $feedback && !$feedback['correct'] ? 'Fortsätt med frågan olöst' : 'Nästa'
};
$request = trailId();
$readText = match ($block['type']) {
    'question' => $block['source']['item']['concept'],
    'conclusion' => $block['summary'].' '.$block['nextAction'],
    'video','practical' => $block['instruction'],
    'image' => $block['alt'],
    'checklist' => implode('. ',array_column($block['items'],'label')),
    default => $block['body'],
};
?>
<!doctype html>
<html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $escape($document['title']) ?></title>
<link rel="stylesheet" href="../assets/larstig.css?v=<?= filemtime(__DIR__.'/../assets/larstig.css') ?>">
<body class="larstig"><main class="ls-shell">
<header class="ls-header"><h1><?= $escape($document['title']) ?></h1>
<?php if ($preview): ?><a href="../admin/larstig.php?id=<?= $id ?>">Till utkastet</a><?php endif; ?></header>
<?php if ($preview): ?><p role="status">Förhandsgranskning</p><?php endif; ?>
<ol class="ls-steps" aria-label="Arbetsmoment">
<?php foreach ($document['moments'] as $step=>$entry):
    $done = $step < $index || $atEnd;
    $current = $step === $index && !$done && !$repeating; ?>
    <?php if ($repeating && $step === $index): ?>
        <li class="ls-step" aria-current="step"><span class="ls-step-icon" aria-hidden="true">↻</span>
            <span>Repetera</span><span class="ls-step-state">Pågår</span></li>
    <?php endif; ?>
    <li class="ls-step" <?= $current ? 'aria-current="step"' : '' ?> data-state="<?= $done ? 'done' : 'pending' ?>">
        <span class="ls-step-icon" aria-hidden="true"><?= $done ? '✓' : $step+1 ?></span>
        <span><?= $escape($labels[$entry['label']]) ?></span>
        <span class="ls-step-state"><?= $done ? 'Klart' : ($current ? 'Pågår' : 'Kommer') ?></span>
    </li>
<?php endforeach; ?>
</ol>
<section class="ls-card" aria-labelledby="moment">
<p class="ls-muted"><?php if ($repeating): ?>Frågor kvar i repetitionen: <?= count($state['queue']) ?>
<?php else: ?>Moment <?= $index+1 ?> av <?= count($document['moments']) ?><?php endif; ?></p>
<h2 id="moment"><?= $atEnd ? 'Färdig' : ($repeating ? 'Repetition' : $escape($moment['title'])) ?></h2>
<button type="button" class="ls-button ls-button--quiet" id="trail-read" data-text="<?= $escape($readText) ?>">Läs upp</button>
<?php if ($block['type'] === 'introduction'): ?>
    <p><?= $escape($block['body']) ?></p>
    <ul><?php foreach ($document['learningGoals'] as $goal): ?><li><?= $escape($goal) ?></li><?php endforeach; ?></ul>
<?php elseif ($block['type'] === 'conclusion'): ?>
    <p><?= $escape($block['summary']) ?></p><p><strong><?= $escape($block['nextAction']) ?></strong></p>
<?php elseif ($block['type'] === 'image'): ?>
    <?php if ($block['resource']['kind'] === 'placeholder'): ?><p><?= $escape($block['resource']['note']) ?></p>
    <?php else: ?><figure class="ls-media"><img src="../api/question-image.php?file=<?= rawurlencode($block['resource']['image']['file']) ?>"
        alt="<?= $escape($block['alt']) ?>"><?php if (isset($block['caption'])): ?><figcaption><?= $escape($block['caption']) ?></figcaption><?php endif; ?></figure><?php endif; ?>
<?php elseif ($block['type'] === 'video'): ?>
    <h3><?= $escape($block['title']) ?></h3>
    <p><?= $escape($block['instruction']) ?></p>
    <?php if (isset($block['description'])): ?><p><?= $escape($block['description']) ?></p><?php endif; ?>
    <?php if ($block['resource']['kind'] === 'link'): ?>
        <a class="ls-button" href="<?= $escape($block['resource']['url']) ?>" target="_blank" rel="noopener noreferrer">Öppna filmen i ny flik</a>
    <?php else: ?><p><?= $escape($block['resource']['note']) ?></p><?php endif; ?>
<?php elseif ($block['type'] === 'practical'): ?>
    <p><?= $escape($block['instruction']) ?></p>
    <ul><?php foreach ($block['criteria'] as $criterion): ?><li><?= $escape($criterion) ?></li><?php endforeach; ?></ul>
<?php elseif ($revisiting && $isQuestion): ?>
    <p><?= $escape($readText) ?></p>
<?php elseif ($revisiting && $block['type'] === 'checklist'): ?>
    <ul><?php foreach ($block['items'] as $item): ?><li><?= $escape($item['label']) ?></li><?php endforeach; ?></ul>
<?php elseif (!$isQuestion && $block['type'] !== 'checklist'): ?>
    <p><?= $escape($block['body']) ?></p>
<?php endif; ?>
<?php if ($revisiting): ?>
<nav class="ls-nav" aria-label="Tidigare steg">
<?php if ($revisit > 0): ?><a class="ls-button" href="<?= $escape($url.'&review='.($revisit-1)) ?>">Tillbaka</a><?php endif; ?>
<a class="ls-button ls-button--primary" href="<?= $escape($url) ?>">Till sparad position</a>
</nav>
<?php elseif (!$atEnd): ?>
<form method="post" id="trail-form"><?= csrfField() ?>
<input type="hidden" name="revision" value="<?= $revision ?>">
<input type="hidden" name="request" value="<?= $request ?>">
<?php if ($preview): ?><input type="hidden" name="version" value="<?= $version ?>"><?php endif; ?>
<input type="hidden" name="choice" value="">
<input type="hidden" name="support" value="0">
<?php if ($block['type'] === 'checklist'): ?>
    <fieldset id="trail-materials"><legend>Markera materialet du har framme</legend>
    <?php foreach ($block['items'] as $item): ?>
        <label><input type="checkbox" name="checked[]" value="<?= $escape($item['id']) ?>"
            <?= in_array($item['id'],$state['checks'][$block['id']] ?? [],true) ? 'checked' : '' ?>>
            <?= $escape($item['label']) ?><?= $item['required'] ? '' : ' (valfritt)' ?></label>
    <?php endforeach; ?>
    </fieldset>
    <button type="submit" name="action" value="checklist" id="trail-checklist" hidden></button>
    <noscript><button name="action" value="checklist">Spara material</button></noscript>
    <?php if (!$showNext): ?><p>Markera allt obligatoriskt material för att gå vidare.</p><?php endif; ?>
<?php endif; ?>
<?php if ($isQuestion): ?>
<?php if ($support !== null): ?>
<details class="ls-support"><summary>Visa undervisningstexten igen</summary><p><?= $escape($support) ?></p></details>
<?php endif; ?>
<div id="trail-choice"></div>
<script type="application/json" id="trail-question"><?= json_encode([
    'prompt'=>$readText,
    'options'=>array_map(static fn($id,$label)=>['id'=>$id,'label'=>$label],array_keys($optionLabels),array_values($optionLabels)),
    'feedback'=>$feedback,
],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<button type="submit" name="action" value="answer" id="trail-answer" hidden></button>
<?php if ($feedback): ?>
<div class="ls-feedback" tabindex="-1" data-state="<?= $feedback['correct'] ? 'correct' : 'retry' ?>" id="trail-feedback">
    <strong><?= $feedback['correct'] ? 'Rätt svar' : 'Försök att se sambandet' ?></strong>
    <p><?= $escape($feedback['correct'] ? ($block['correctFeedback'] ?? 'Du kan gå vidare.') :
        ($block['incorrectFeedback'] ?? ($canRetry ? 'Tänk på vad som står i undervisningstexten.' : 'Du kan fortsätta med frågan markerad som olöst.'))) ?></p>
</div>
<?php endif; ?>
<?php endif; ?>
<?php if ($showNext || $canRetry || $frontier>0): ?>
<div class="ls-nav">
<?php if ($frontier>0): ?><a class="ls-button" href="<?= $escape($url.'&review='.($frontier-1)) ?>">Tillbaka</a><?php endif; ?>
<?php if ($canRetry): ?><button name="action" value="retry" class="ls-button ls-button--secondary">Försök igen</button><?php endif; ?>
<?php if ($showNext): ?><button name="action" value="next" class="ls-button ls-button--primary"><?= $nextLabel ?></button><?php endif; ?>
</div>
<?php endif; ?>
</form>
<?php elseif ($preview): ?><p role="status">Förhandsgranskningen är genomförd. Du kan publicera utkastet.</p>
<?php else: ?><a href="../student/">Mina uppgifter</a><?php endif; ?>
</section></main>
<script src="../engine/tts.js"></script>
<?php if ($isQuestion && !$revisiting): ?>
<script src="../assets/vendor/react-18.3.1.min.js"></script>
<script src="../assets/vendor/react-dom-18.3.1.min.js"></script>
<script src="../engine/choice-question.js"></script>
<?php endif; ?>
<script src="../engine/larstig.js?v=<?= filemtime(__DIR__.'/../engine/larstig.js') ?>"></script>
</body></html>
