<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom.php';
header('Cache-Control: no-store');
$student=classroomStudent();
if (!$student) { header('Location: ../student/'); exit; }

// v1: bara fakta/glosquiz, samma begränsning som classroomRecord() använder
// när den fyller repetitionspoolen (sort/ordning/bildval har ingen egen
// repetitionsspelare än). repetitionPlayableCards() avgör vilka kort som går
// att öva på, så elevens startsida räknar exakt det som visas här.
$queue=[];
foreach (repetitionPlayableCards($student['id'],$student['teacher_id'],10) as $playable) {
    $options=array_values(array_slice($playable['wrongs'],0,3)); $options[]=$playable['answer']; shuffle($options);
    $queue[]=['quiz_id'=>$playable['card']['quiz_id'],'question_index'=>$playable['card']['question_index'],
        'prompt'=>$playable['prompt'],'answer'=>$playable['answer'],'options'=>$options];
}
?>
<!doctype html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Repetition</title><link rel="stylesheet" href="../assets/classroom.css"><script src="../engine/result-save.js?v=1"></script></head>
<body class="classroom"><main class="pupil-home">
<header><div><p class="muted">Hej <?= classroomEscape($student['name']) ?></p><h1>Repetition</h1></div><a class="button secondary" href="../student/">Till mina uppgifter</a></header>
<?php if (!$queue): ?>
<section class="panel"><p>Inget att repetera just nu.</p></section>
<?php else: ?>
<section class="panel" id="review-root">
    <p id="review-progress" class="status"></p>
    <p id="review-question" style="font-size:1.3em;margin:16px 0"></p>
    <div id="review-options" style="display:flex;flex-direction:column;gap:8px"></div>
    <p id="review-feedback" role="status" style="min-height:1.4em;margin-top:12px"></p>
    <p id="review-done" hidden>Bra jobbat, klart för idag!</p>
    <p><a class="button secondary" href="../student/">Till mina uppgifter</a></p>
</section>
<script>window.reviewQueue=<?= json_encode($queue,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;window.reviewCsrf=<?= json_encode(getCsrfToken()) ?>;</script>
<script src="../engine/review-player.js?v=<?= filemtime(__DIR__.'/../engine/review-player.js') ?>"></script>
<?php endif; ?>
</main></body></html>
