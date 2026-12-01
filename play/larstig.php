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
        if ($posted === false || !is_string($action) || !in_array($action,['answer','retry','next'],true) ||
            !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D',$request) ||
            !is_string($choice) || ($choice !== '' && !preg_match('/^[a-f0-9]{32}$/D',$choice))) {
            throw new QuizAiError('Handlingen kunde inte läsas.');
        }
        if ($preview) {
            if ($revision !== $posted || ($_POST['version'] ?? null) !== $version) {
                throw new QuizAiError('Utkastet eller förhandsgranskningen har ändrats.',409);
            }
            [$state] = trailApply($document,$state,$action,$choice);
            $previewState['state'] = $state;
            $previewState['revision']++;
            if ($state['finished']) $_SESSION['trail_preview_complete'] = [$id=>$version];
        } else {
            trailProgress($db,$id,$student,$posted,$request,$action,$choice);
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
$block = $blocks[$state['position']];
$position = 0;
foreach ($document['moments'] as $index=>$moment) {
    if ($state['position'] < $position + count($moment['blocks'])) break;
    $position += count($moment['blocks']);
}
$feedback = $state['feedback'];
$isQuestion = $block['type'] === 'question';
$optionLabels = $isQuestion ? trailOptions($block) : [];
$support = null;
if (isset($block['supportTextBlockId'])) {
    foreach ($blocks as $candidate) {
        if ($candidate['id'] === $block['supportTextBlockId']) { $support = $candidate['body']; break; }
    }
}
$canRetry = $feedback && !$feedback['correct'] && $state['attempts'] <= $document['settings']['maxImmediateRetries'];
$showNext = !$isQuestion || ($feedback && ($feedback['correct'] || !$document['settings']['requireCorrect'] || !$canRetry));
$request = trailId();
$readText = match ($block['type']) {
    'question' => $block['source']['item']['concept'],
    'conclusion' => $block['summary'].' '.$block['nextAction'],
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
    $done = $step < $index || $state['finished'];
    $current = $step === $index && !$done; ?>
    <li class="ls-step" <?= $current ? 'aria-current="step"' : '' ?> data-state="<?= $done ? 'done' : 'pending' ?>">
        <span class="ls-step-icon" aria-hidden="true"><?= $done ? '✓' : $step+1 ?></span>
        <span><?= $escape($labels[$entry['label']]) ?></span>
        <span class="ls-step-state"><?= $done ? 'Klart' : ($current ? 'Pågår' : 'Kommer') ?></span>
    </li>
<?php endforeach; ?>
</ol>
<section class="ls-card" aria-labelledby="moment">
<p class="ls-muted">Moment <?= $index+1 ?> av <?= count($document['moments']) ?></p>
<h2 id="moment"><?= $state['finished'] ? 'Färdig' : $escape($moment['title']) ?></h2>
<button type="button" class="ls-button ls-button--quiet" id="trail-read" data-text="<?= $escape($readText) ?>">Läs upp</button>
<?php if ($block['type'] === 'introduction'): ?>
    <p><?= $escape($block['body']) ?></p>
    <ul><?php foreach ($document['learningGoals'] as $goal): ?><li><?= $escape($goal) ?></li><?php endforeach; ?></ul>
<?php elseif ($block['type'] === 'conclusion'): ?>
    <p><?= $escape($block['summary']) ?></p><p><strong><?= $escape($block['nextAction']) ?></strong></p>
<?php elseif (!$isQuestion): ?>
    <p><?= $escape($block['body']) ?></p>
<?php endif; ?>
<?php if (!$state['finished']): ?>
<form method="post" id="trail-form"><?= csrfField() ?>
<input type="hidden" name="revision" value="<?= $revision ?>">
<input type="hidden" name="request" value="<?= $request ?>">
<?php if ($preview): ?><input type="hidden" name="version" value="<?= $version ?>"><?php endif; ?>
<input type="hidden" name="choice" value="">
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
<?php if ($showNext || $canRetry): ?>
<div class="ls-nav">
<?php if ($canRetry): ?><button name="action" value="retry" class="ls-button ls-button--secondary">Försök igen</button><?php endif; ?>
<?php if ($showNext): ?><button name="action" value="next" class="ls-button ls-button--primary"><?= $block['type']==='conclusion' ? 'Slutför' : (($feedback && !$feedback['correct']) ? 'Fortsätt med frågan olöst' : 'Nästa') ?></button><?php endif; ?>
</div>
<?php endif; ?>
</form>
<?php elseif ($preview): ?><p role="status">Förhandsgranskningen är genomförd. Du kan publicera utkastet.</p>
<?php else: ?><a href="../student/">Mina uppgifter</a><?php endif; ?>
</section></main>
<script src="../engine/tts.js"></script>
<?php if ($isQuestion): ?>
<script src="../assets/vendor/react-18.3.1.min.js"></script>
<script src="../assets/vendor/react-dom-18.3.1.min.js"></script>
<script src="../engine/choice-question.js"></script>
<?php endif; ?>
<script src="../engine/larstig.js?v=<?= filemtime(__DIR__.'/../engine/larstig.js') ?>"></script>
</body></html>
