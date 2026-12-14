<?php
// admin/followup.php — Uppföljning: en klass eller grupp i taget, en rad per
// elev. Svarar på frågorna man ställer sig mellan lektionerna: vem är efter,
// vem har repetition att göra, och vad sitter lösast just nu.
// Nästan en läsvy: enda skrivningen är att avsluta eller återuppta den öppnade
// utdelningen, samma åtgärd som i klassvyn. Resten av redigeringen ligger kvar
// i classes.php.
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom-admin.php';
require_once __DIR__.'/../includes/classroom-practice.php';
require_once __DIR__.'/../includes/repetition-overview.php';
require_once __DIR__.'/../includes/larstig-report.php';
require_once __DIR__.'/../includes/teacher-shell.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher=getCurrentTeacherID(); $data=classroomRead();
$classes=array_filter($data['classes'] ?? [],fn($c)=>$c['teacher_id']===$teacher);
$groups=array_filter($data['groups'] ?? [],fn($g)=>$g['teacher_id']===$teacher);

$assignmentId=is_string($_GET['assignment'] ?? null) ? $_GET['assignment'] : '';
$assignment=$data['assignments'][$assignmentId] ?? null;
if ($assignmentId!=='' && (!$assignment || $assignment['teacher_id']!==$teacher)) {
    $assignment=null;
    http_response_code(404);
}

// Avsluta eller återuppta den öppnade utdelningen. Bara de två åtgärderna som
// vyn själv erbjuder, så en POST hit aldrig kan nå resten av
// classroomAdminAction() och till exempel radera en grupp. Adressen byggs av
// värden som redan är kontrollerade, aldrig av rå POST.
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    requireValidCsrf();
    try {
        if (!$assignment) throw new DomainException('Utdelningen hittades inte.');
        if (!in_array($_POST['action'] ?? '',['assignments_end','assignments_resume'],true))
            throw new DomainException('Åtgärden hör inte till den här vyn.');
        $_SESSION['classroom_message']=classroomAdminAction($teacher,
            ['action'=>$_POST['action'],'assignment_ids'=>[$assignmentId]],[]);
        $back=in_array($_POST['view'] ?? '',['fragor','matris'],true) ? '&view='.$_POST['view'] : '';
        header('Location: followup.php?assignment='.rawurlencode($assignmentId).$back,true,303); exit;
    }
    catch (DomainException $e) { $error=$e->getMessage(); }
    catch (RuntimeException $e) { $error='Ändringen kunde inte sparas. Försök igen.'; }
    $data=classroomRead();
    $assignment=$data['assignments'][$assignmentId] ?? null;
    if ($assignment && $assignment['teacher_id']!==$teacher) $assignment=null;
}
$message=$_SESSION['classroom_message'] ?? ''; unset($_SESSION['classroom_message']);

// Valet står kvar i adressen, så en uppdatering eller en bakåtknapp visar samma grupp.
$selected=is_string($_GET['target'] ?? null) ? $_GET['target'] : '';
if ($assignment) $selected=$assignment['target_type'].':'.$assignment['target_id'];
if ($selected==='' && $classes) $selected='classes:'.array_key_first($classes);
[$kind,$targetId]=array_pad(explode(':',$selected,2),2,'');
$members=[]; $targetName='';
if ($kind==='classes' && isset($classes[$targetId])) {
    $targetName=$classes[$targetId]['name'];
    $members=array_filter($data['students'] ?? [],fn($s)=>$s['teacher_id']===$teacher && $s['class_id']===$targetId && !empty($s['active']));
} elseif ($kind==='groups' && isset($groups[$targetId])) {
    $targetName=$groups[$targetId]['name'];
    $members=array_filter($data['students'] ?? [],fn($s)=>$s['teacher_id']===$teacher && !empty($s['active']) && in_array($s['id'],$groups[$targetId]['students'],true));
} elseif ($kind==='students' && $assignment) {
    $pupil=$data['students'][$targetId] ?? null;
    if (($pupil['teacher_id'] ?? null)===$teacher) $targetName=$pupil['name'];
}
uasort($members,fn($a,$b)=>strcmp($a['name'],$b['name']));

$practiceRows=[];
// A trail can also be followed per question (6.4); Elever stays the default view.
$view=$assignment && $assignment['kind']==='trail' && in_array($_GET['view'] ?? '',['fragor','matris'],true) ? $_GET['view'] : 'elever';
$report=null; $reportError='';
if ($assignment && $view!=='elever') {
    $names=array_map(fn($s)=>$s['name'],classroomAssignmentPupils($data,$assignment,$teacher));
    uasort($names,fn($a,$b)=>strnatcmp(classroomFold($a),classroomFold($b)));
    try { $report=trailQuestionReport(trailDb(),$assignment['content_id'],$teacher,$names); }
    catch (QuizAiError | PDOException $e) { $reportError='Lärstigens svar kunde inte läsas.'; }
} elseif ($assignment) {
    $recipients=classroomAssignmentPupils($data,$assignment,$teacher);
    uasort($recipients,fn($a,$b)=>strnatcmp(classroomFold($a['name']),classroomFold($b['name'])));
    foreach ($recipients as $sid=>$student) {
        $practiceRows[]=classroomPracticeRow($data,$assignmentId,$sid,$assignment['kind']) + [
            'first'=>'<a href="pupil.php?id='.rawurlencode($sid).'#assignment-'.rawurlencode($assignmentId).'">'.classroomEscape($student['name']).'</a>',
        ];
    }
} elseif ($assignmentId==='') {
    // Utdelningar som når de här eleverna, så "klart av" räknar rätt antal.
    $assignments=[];
    foreach ($data['assignments'] ?? [] as $aid=>$a) {
        if ($a['teacher_id']!==$teacher) continue;
        if ($targetName!=='' && $a['target_type']===$kind && $a['target_id']===$targetId) {
            $assignments[$aid]=$a;
            continue;
        }
        foreach ($members as $sid=>$s) if (classroomAllowed($data,$s,$a)) { $assignments[$aid]=$a; break; }
    }
    $repetition=repetitionSummaryFor(array_keys($members),readJSON(QUIZZES_FILE),$teacher);
    $rows=[];
    foreach ($members as $sid=>$s) {
        $done=0; $reaches=0; $latest=null;
        foreach ($assignments as $aid=>$a) {
            if (!classroomAllowed($data,$s,$a)) continue;
            $reaches++;
            if ($a['kind']==='trail') {
                $content=classroomContent($a,$sid);
                if (classroomTrailPupilState($content)['state']==='done') $done++;
                // Trail answers count as practice too, so a pupil who just finished one is not "aldrig".
                if (($content['last'] ?? null)!==null) $latest=max($latest ?? 0,$content['last']);
                continue;
            }
            $attempts=classroomAttempts($data,$aid,$sid);
            if (classroomStatus($attempts,$a['kind'])==='Klart') $done++;
            foreach ($attempts as $attempt) $latest=max($latest ?? 0,strtotime($attempt['updated']));
        }
        $rows[$sid]=['name'=>$s['name'],'done'=>$done,'reaches'=>$reaches,'latest'=>$latest]+$repetition[$sid];
    }
}
?>
<!doctype html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Uppföljning</title><link rel="stylesheet" href="../assets/classroom.css"><?php if ($assignment && $assignment['kind']==='trail'): ?><link rel="stylesheet" href="../assets/larstig-followup.css?v=<?= filemtime(__DIR__.'/../assets/larstig-followup.css') ?>"><?php endif; ?><?= teacherShellStylesheet() ?></head><body class="classroom teacher-workflow"><main class="teacher-main-workspace teacher-page">
<?php teacherShell('uppfoljning','Uppföljning'); ?>
<?php if ($message): ?><p class="notice" role="status"><?= classroomEscape($message) ?></p><?php endif; ?>
<?php if ($error): ?><p class="notice error" role="alert"><?= classroomEscape($error) ?></p><?php endif; ?>
<?php if ($assignment): ?>
<section class="workflow-panel">
    <div class="workflow-heading">
        <div>
            <p class="workflow-muted"><?= (['groups'=>'Grupp','classes'=>'Klass','students'=>'Elev'][$assignment['target_type']] ?? '') ?> · <?= classroomEscape($targetName!=='' ? $targetName : 'Borttagen mottagare') ?><?= empty($assignment['ended'])?'':' · Avslutad' ?></p>
            <h2><?= classroomEscape($assignment['title']) ?></h2>
        </div>
        <div class="workflow-heading-actions">
            <a class="workflow-link" href="followup.php?target=<?= rawurlencode($selected) ?>">Till översikten</a>
            <?php $ended=!empty($assignment['ended']); ?>
            <form method="post" id="assignment-state"><?= csrfField() ?>
                <input type="hidden" name="view" value="<?= classroomEscape($view) ?>">
                <button name="action" value="<?= $ended?'assignments_resume':'assignments_end' ?>" class="secondary" data-ended="<?= $ended?'1':'' ?>"><?= $ended?'Återuppta utdelningen':'Avsluta utdelningen' ?></button>
            </form>
        </div>
    </div>
    <p class="workflow-muted">En avslutad utdelning ligger kvar under Tidigare hos eleven och resultaten sparas — den försvinner bara från dagens uppgifter.</p>
    <?php if ($assignment['kind']==='trail') echo trailReportTabs($assignmentId,$view); ?>
    <?php if ($view==='elever'): ?>
    <p class="workflow-muted"><?= classroomEscape(classroomKindLabel($assignment['kind'])) ?> · Utdelad <?= classroomEscape(substr($assignment['created'],0,10)) ?> · <?= count($practiceRows) ?> <?= count($practiceRows)===1?'elev':'elever' ?></p>
    <?php classroomPracticeTable('Elev',$practiceRows); ?>
    <?php elseif ($reportError): ?><p role="alert"><?= classroomEscape($reportError) ?></p>
    <?php elseif ($view==='fragor'): ?><?= trailReportQuestionsHtml($report,$names) ?>
    <?php else: ?><?= trailReportMatrixHtml($report,$names) ?><?php endif; ?>
</section>
<?php elseif ($assignmentId!==''): ?>
<section class="workflow-panel"><h2>Utdelningen är inte tillgänglig</h2><p><a href="followup.php">Till uppföljningen</a></p></section>
<?php elseif (!$classes && !$groups): ?>
<section class="workflow-panel"><h2>Ingen klass ännu</h2><p>Skapa en klass i <a href="classes.php">Admin</a>, lägg till elever och dela ut något. Då fylls den här vyn.</p></section>
<?php else: ?>
<section class="workflow-panel">
<div class="workflow-heading"><h2><?= $targetName!==''?classroomEscape($targetName):'Välj klass eller grupp' ?></h2></div>
<form method="get" class="workflow-toolbar"><label for="target">Visa klass eller grupp</label><select id="target" name="target">
<optgroup label="Klasser"><?php foreach ($classes as $cid=>$c): ?><option value="classes:<?= classroomEscape($cid) ?>" <?= $selected==='classes:'.$cid?'selected':'' ?>><?= classroomEscape($c['name']) ?></option><?php endforeach; ?></optgroup>
<optgroup label="Grupper"><?php foreach ($groups as $gid=>$g): ?><option value="groups:<?= classroomEscape($gid) ?>" <?= $selected==='groups:'.$gid?'selected':'' ?>><?= classroomEscape($g['name']) ?></option><?php endforeach; ?></optgroup>
</select><button class="workflow-primary">Visa</button></form>
<p class="muted">Klart räknas över de <?= count($assignments) ?> <?= count($assignments)===1?'utdelning':'utdelningar' ?> som når gruppen. Repetitionen samlar kort från dina fakta- och glosquiz som är publicerade och utdelade, när eleven övat på dem inloggad.</p>
<div class="table-wrap"><table><thead><tr><th data-sort="text">Elev</th><th data-sort="number">Klart</th><th data-sort="date">Senast övat</th><th data-sort="number">Repetition att göra</th><th data-sort="text">Svagast just nu</th></tr></thead><tbody>
<?php foreach ($rows as $sid=>$row): ?>
<tr>
<td><a href="pupil.php?id=<?= classroomEscape(urlencode($sid)) ?>"><?= classroomEscape($row['name']) ?></a></td>
<td<?= ($row['reaches'] && $row['done']<$row['reaches'])?' class="behind"':'' ?>><?= $row['reaches']?((int)$row['done'].' av '.(int)$row['reaches']):'—' ?></td>
<td><?= $row['latest']?classroomEscape((new DateTimeImmutable('@'.$row['latest']))->setTimezone(new DateTimeZone('Europe/Stockholm'))->format('Y-m-d')):'aldrig' ?></td>
<td data-sort-value="<?= $row['total'] ? (int)$row['due'] : '' ?>"<?= $row['due']?' class="behind"':'' ?>><?php if ($row['due']): ?><?= (int)$row['due'] ?> kort<?php elseif ($row['total']): ?>Inget i dag<?php else: ?>—<?php endif; ?><?= $row['total']?' <span class="muted">av '.(int)$row['total'].'</span>':'' ?></td>
<td><?= $row['weakest']!==null?classroomEscape($row['weakest']):'—' ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5">Inga aktiva elever i <?= $targetName!==''?classroomEscape($targetName):'den valda gruppen' ?>.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="workflow-muted">Öppna en elev för att se vilka frågor som blev fel.</p>
</section>
<section class="workflow-panel">
    <div class="workflow-heading"><h2>Utdelningar</h2></div>
    <?php if (!$assignments): ?><p>Inga utdelningar till eleverna i det här urvalet ännu.</p><?php else: ?>
    <ul class="workflow-assignments striped-list">
    <?php foreach (array_reverse($assignments,true) as $aid=>$a):
        $recipient=$data[$a['target_type']][$a['target_id']]['name'] ?? 'Borttagen mottagare'; ?>
        <li><a href="followup.php?assignment=<?= rawurlencode($aid) ?>"><?= classroomEscape($a['title']) ?></a>
            <span class="workflow-muted"><?= classroomEscape($recipient) ?> · <?= classroomEscape(classroomKindLabel($a['kind'])) ?> · <?= classroomEscape(substr($a['created'],0,10)) ?><?= empty($a['ended'])?'':' · Avslutad' ?></span></li>
    <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
<script>
// Samma bekräftelse som i klassvyn: avslutet är lätt att ångra, men läraren ska
// veta att en utdelning via grupp även når elever i andra klasser.
const stateForm=document.getElementById('assignment-state');
if(stateForm)stateForm.addEventListener('submit',e=>{
  const resume=e.submitter&&e.submitter.dataset.ended==='1';
  const text=resume
    ?'Återuppta utdelningen? Den hamnar bland elevernas uppgifter igen.'
    :'Avsluta utdelningen? Eleverna hittar den under Tidigare, och resultaten sparas. En utdelning via grupp gäller även elever i andra klasser.';
  if(!confirm(text))e.preventDefault();
});
</script>
</main></body></html>
