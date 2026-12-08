<?php
// En elev: allt eleven fått och övat på. Sökning när man inte har länken.
// Läsvy; all redigering ligger kvar i classes.php.
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom-practice.php';
require_once __DIR__.'/../includes/quiz-errors.php';
require_once __DIR__.'/../includes/larstig-results.php';
require_once __DIR__.'/../includes/teacher-shell.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher=getCurrentTeacherID(); $data=classroomRead();
$id=(string)($_GET['id'] ?? ''); $query=trim((string)($_GET['q'] ?? ''));
$classes=array_filter($data['classes'] ?? [],fn($c)=>$c['teacher_id']===$teacher);
$mine=array_filter($data['students'] ?? [],fn($s)=>$s['teacher_id']===$teacher);
// Borttagna elever får sökas och öppnas: historiken är kvar och utlovad.
$needle=classroomFold($query);
$found=$query===''?[]:array_filter($mine,fn($s)=>strpos(classroomFold($s['name']),$needle)!==false);
uasort($found,fn($a,$b)=>[empty($a['active']),$a['name']]<=>[empty($b['active']),$b['name']]);
$student=null;
if ($id!=='') { try { $student=classroomOwned($data,'students',$id,$teacher); } catch (DomainException $e) { $student=null; } }
$rows=[]; $quizResults=[];
$trailResults=[]; $trailResultsUnavailable=false;
if ($student) {
    if (getenv('LARSTIG_DATA_DIR')) {
        try {
            $trailResults=trailPupilResults(trailDb(),$teacher,$student['id']);
        } catch (QuizAiError|PDOException|JsonException $e) {
            $trailResultsUnavailable=true;
        }
    }
    foreach (readJSON(QUIZZES_FILE) as $quizId=>$quiz) {
        if (($quiz['teacher_id'] ?? '')!==$teacher) continue;
        $results=quizPupilResults($quiz,$student['id']);
        if ($results) $quizResults[$quizId]=['quiz'=>$quiz,'latest'=>$results[0],'tries'=>count($results)];
    }
    uasort($quizResults, fn($a,$b)=>strcmp($b['latest']['timestamp'] ?? '',$a['latest']['timestamp'] ?? ''));
    foreach (classroomPupilAssignments($data,$student) as $aid=>$a) {
        $target=$data[$a['target_type']][$a['target_id']]['name'] ?? (['classes'=>'Borttagen klass','groups'=>'Borttagen grupp','students'=>'Borttagen elev'][$a['target_type']] ?? 'Borttagen mottagare');
        $resultLink=$a['kind']==='quiz' && isset($quizResults[$a['content_id']])
            ? ' <a href="#quiz-'.classroomEscape($a['content_id']).'">Quizresultat</a>' : '';
        $rows[]=classroomPracticeRow($data,$aid,$student['id'],$a['kind'])
            +['first'=>'<span id="assignment-'.classroomEscape($aid).'">'.classroomEscape($a['title']).'</span> <span class="muted">'.classroomEscape(classroomKindLabel($a['kind']).' · '.$target).'</span>'.$resultLink];
    }
}
?>
<!doctype html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $student?classroomEscape($student['name']):'Hitta elev' ?></title><link rel="stylesheet" href="../assets/classroom.css"><?= teacherShellStylesheet() ?></head><body class="classroom"><main>
<?php teacherShell('klasser',$student?$student['name']:'Hitta elev',$student?'Elev':'Sök bland dina elever'); ?>
<?php if ($student): ?><p class="shortcut">Klass: <a href="class.php?id=<?= classroomEscape(urlencode($student['class_id'])) ?>"><?= classroomEscape($classes[$student['class_id']]['name'] ?? 'Klassen') ?></a></p><?php endif; ?>
<section class="panel"><h2>Sök elev</h2><form method="get"><label for="q">Elevens namn</label><input id="q" name="q" value="<?= classroomEscape($query) ?>" maxlength="100" autocomplete="off"><p><button class="secondary">Sök</button></p></form>
<?php if ($query!==''): ?><?php if (!$found): ?><p>Ingen elev matchar <q><?= classroomEscape($query) ?></q>.</p><?php else: ?>
<?php foreach ($found as $sid=>$s): ?><p><a href="?id=<?= classroomEscape(urlencode($sid)) ?>"><?= classroomEscape($s['name']) ?></a> <span class="muted"><?= classroomEscape($classes[$s['class_id']]['name'] ?? 'Borttagen klass') ?><?= empty($s['active'])?' · borttagen':'' ?></span></p><?php endforeach; ?>
<?php endif; endif; ?></section>
<?php if ($id!=='' && !$student): ?><p class="notice error" role="alert">Eleven hittades inte.</p><?php endif; ?>
<?php if ($student): ?>
<section class="panel"><h2>Quizresultat</h2>
<?php if (!$quizResults): ?><p class="muted">Inga sparade quizresultat ännu.</p><?php else: ?>
<div class="table-wrap"><table class="striped-results"><thead><tr><th data-sort="text">Quiz</th><th data-sort="number">Senaste resultat</th><th data-sort="number">Genomförda försök</th><th data-sort="number">Felsvar</th></tr></thead><tbody>
<?php foreach ($quizResults as $quizId=>$entry): $latest=$entry['latest']; ?>
<tr id="quiz-<?= classroomEscape($quizId) ?>">
    <td><a href="stats.php?id=<?= rawurlencode($quizId) ?>"><?= classroomEscape($entry['quiz']['title']) ?></a></td>
    <td data-sort-value="<?= ($latest['total'] ?? 0) > 0 ? (int)($latest['score'] ?? 0) / (int)$latest['total'] : '' ?>"><?= (int)($latest['score'] ?? 0) ?>/<?= (int)($latest['total'] ?? 0) ?> <span class="muted"><?= classroomEscape($latest['timestamp'] ?? '') ?></span></td>
    <td><?= $entry['tries'] ?></td>
    <td data-sort-value="<?= count(quizWrongQuestions($entry['quiz'],$latest)) ?>"><?= quizWrongQuestionsHtml($entry['quiz'],$latest) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?></section>
<?php if (getenv('LARSTIG_DATA_DIR')): ?>
<section class="panel" id="trail-results"><h2>Lärstigsresultat</h2>
<?php if ($trailResultsUnavailable): ?><p class="muted">Lärstigsresultaten är inte tillgängliga just nu.</p>
<?php elseif (!$trailResults): ?><p class="muted">Inga sparade lärstigsresultat ännu.</p>
<?php else: ?>
<div class="table-wrap"><table class="striped-results"><thead><tr><th data-sort="text">Lärstig</th><th data-sort="text">Status</th><th data-sort="number">Felsvar</th></tr></thead><tbody>
<?php foreach ($trailResults as $result): ?>
<tr>
    <td><?= classroomEscape($result['title']) ?></td>
    <td><?= $result['finished'] ? 'Klar' : 'Påbörjad' ?></td>
    <td data-sort-value="<?= $result['latest'] === null ? '' : count($result['questions']) ?>"><?= trailWrongQuestionsHtml($result) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?></section>
<?php endif; ?>
<section class="panel"><h2>Övning</h2>
<p class="muted"><?= classroomEscape($classes[$student['class_id']]['name'] ?? 'Borttagen klass') ?><?= empty($student['active'])?' · borttagen, historiken är kvar':'' ?> · inloggning <?= classroomEscape($student['code']) ?>. En rad per utdelning, även uppgifter eleven inte börjat på.</p>
<?php classroomPracticeTable('Uppgift',$rows); ?></section>
<?php endif; ?>
</main></body></html>
