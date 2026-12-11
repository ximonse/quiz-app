<?php
// En klass: vad som delats ut till den, och hur klassens elever övat på en vald
// utdelning. Läsvy; all redigering ligger kvar i classes.php.
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom-admin.php';
require_once __DIR__.'/../includes/classroom-practice.php';
require_once __DIR__.'/../includes/teacher-shell.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher=getCurrentTeacherID(); $data=classroomRead(); $id=(string)($_GET['id'] ?? '');
// Samma svar för okänd och annans klass, så ingen kan avgöra att den finns.
try { $class=classroomOwned($data,'classes',$id,$teacher); }
catch (DomainException $e) { header('Location: classes.php'); exit; }
// Enda skrivningen i vyn: avsluta eller återuppta utdelningar som läraren markerat.
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    requireValidCsrf();
    try {
        // Bara de två åtgärderna vyn själv erbjuder. Resten av redigeringen
        // ligger kvar i classes.php, så en POST hit inte kan radera en klass.
        if (!in_array($_POST['action'] ?? '',['assignments_end','assignments_resume'],true))
            throw new DomainException('Åtgärden hör inte till den här vyn.');
        $_SESSION['classroom_message']=classroomAdminAction($teacher,$_POST,[]);
        header('Location: class.php?id='.rawurlencode($id),true,303); exit;
    }
    catch (DomainException $e) { $error=$e->getMessage(); }
    catch (RuntimeException $e) { $error='Ändringen kunde inte sparas. Försök igen.'; }
    $data=classroomRead();
}
$message=$_SESSION['classroom_message'] ?? ''; unset($_SESSION['classroom_message']);
$assignments=classroomClassAssignments($data,$id,$teacher);
$selected=(string)($_GET['assignment'] ?? '');
$assignment=$assignments[$selected] ?? null;
// Klassens elever, borttagna sist. Borttagna står kvar med sin historik.
$members=array_filter($data['students'] ?? [],fn($s)=>$s['teacher_id']===$teacher && $s['class_id']===$id);
uasort($members,fn($a,$b)=>[empty($a['active']),$a['name']]<=>[empty($b['active']),$b['name']]);
$rows=[];
if ($assignment) {
    $reached=classroomAssignmentPupils($data,$assignment,$teacher);
    foreach ($members as $sid=>$s) {
        if ($assignment['target_type']!=='classes' && !isset($reached[$sid])) continue;
        $rows[]=classroomPracticeRow($data,$selected,$sid,$assignment['kind'])
            +['first'=>'<a href="pupil.php?id='.classroomEscape(urlencode($sid)).'">'.classroomEscape($s['name']).'</a>'.(empty($s['active'])?' <span class="muted">(borttagen)</span>':'')];
    }
}
?>
<!doctype html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= classroomEscape($class['name']) ?></title><link rel="stylesheet" href="../assets/classroom.css"><?= teacherShellStylesheet() ?></head><body class="classroom"><main>
<?php teacherShell('klasser',$class['name'],'Klass'); ?>
<p class="shortcut"><a href="cards.php?class=<?= classroomEscape(urlencode($id)) ?>">Inloggningskort för <?= classroomEscape($class['name']) ?></a></p>
<?php if ($message): ?><p class="notice" role="status"><?= classroomEscape($message) ?></p><?php endif; ?>
<?php if ($error): ?><p class="notice error" role="alert"><?= classroomEscape($error) ?></p><?php endif; ?>
<section class="panel"><h2>Utdelat till klassen</h2>
<?php if (!$assignments): ?><p>Inget utdelat till den här klassen ännu.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th><label class="assignment-pick assignment-pick-all"><input type="checkbox" id="pick-all-assignments" aria-label="Markera alla utdelningar"><span>Alla</span></label></th><th data-sort="text">Uppgift</th><th data-sort="text">Typ</th><th data-sort="date">Utdelad</th><th data-sort="text">Läge</th></tr></thead><tbody>
<?php foreach ($assignments as $aid=>$a): ?>
<tr<?= $aid===$selected?' class="chosen"':'' ?>><td><label class="assignment-pick"><input type="checkbox" class="apick" form="bulk-assignments" name="assignment_ids[]" value="<?= classroomEscape($aid) ?>" aria-label="Markera <?= classroomEscape($a['title']) ?>"></label></td><td><a href="?id=<?= classroomEscape(urlencode($id)) ?>&amp;assignment=<?= classroomEscape(urlencode($aid)) ?>"><?= classroomEscape($a['title']) ?></a><?= $a['target_type']==='students' ? ' <span class="muted">Enskild elev</span>' : ($a['via_group']!=='' ? ' <span class="muted">via grupp '.classroomEscape($a['via_group']).'</span>' : '') ?></td><td><?= classroomEscape(classroomKindLabel($a['kind'])) ?></td><td><?= classroomEscape((new DateTimeImmutable($a['created']))->setTimezone(new DateTimeZone('Europe/Stockholm'))->format('Y-m-d')) ?></td><td><?= empty($a['ended'])?'Pågår':'Avslutad' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<form method="post" id="bulk-assignments"><?= csrfField() ?>
<p><button name="action" value="assignments_end" class="secondary">Avsluta valda</button> <button name="action" value="assignments_resume" class="secondary">Återuppta valda</button></p>
<p class="muted">En avslutad utdelning ligger kvar under Tidigare hos eleven och resultaten sparas — den försvinner bara från dagens uppgifter. Dela ut samma innehåll till samma mottagare igen för att återuppta den.</p></form>
<?php endif; ?></section>
<?php if ($assignment): ?>
<section class="panel"><h2><?= classroomEscape($assignment['title']) ?></h2>
<p class="muted"><?= classroomEscape(classroomKindLabel($assignment['kind'])) ?><?= $assignment['target_type']==='students' ? ' · utdelad till enskild elev' : ($assignment['via_group']!=='' ? ' · utdelad via grupp '.classroomEscape($assignment['via_group']) : '') ?> · <?= count($rows) ?> <?= count($rows)===1?'elev':'elever' ?> i klassen. Siffrorna gäller den här utdelningen.</p>
<p><a href="followup.php?assignment=<?= rawurlencode($selected) ?>">Följ upp hela utdelningen</a></p>
<?php if ($assignment['kind']==='quiz'):
    $quizzes=is_file(QUIZZES_FILE)?(json_decode(file_get_contents(QUIZZES_FILE),true) ?: []):[];
    if (($quizzes[$assignment['content_id']]['teacher_id'] ?? '')===$teacher): ?>
<p><a href="stats.php?id=<?= classroomEscape(urlencode($assignment['content_id'])) ?>">Statistik för quizet: snitt och svåraste frågorna</a> <span class="muted">Räknar alla som övat på quizet, även utanför den här utdelningen.</span></p>
<?php endif; endif; ?>
<?php classroomPracticeTable('Elev',$rows); ?></section>
<?php elseif ($assignments): ?><p class="muted">Välj en uppgift ovan för att se hur klassens elever övat.</p><?php endif; ?>
<section class="panel"><h2>Elever i klassen</h2><div class="table-wrap"><table><thead><tr><th data-sort="text">Elev</th><th data-sort="text">Inloggning</th></tr></thead><tbody>
<?php foreach ($members as $sid=>$s): ?><tr><td><a href="pupil.php?id=<?= classroomEscape(urlencode($sid)) ?>"><?= classroomEscape($s['name']) ?></a><?= empty($s['active'])?' <span class="muted">(borttagen)</span>':'' ?></td><td><?= classroomEscape($s['code']) ?></td></tr><?php endforeach; ?>
<?php if (!$members): ?><tr><td colspan="2">Inga elever i klassen.</td></tr><?php endif; ?></tbody></table></div></section>
<script>
const endForm=document.getElementById('bulk-assignments');
if(endForm){
  const picks=()=>[...document.querySelectorAll('.apick')],chosen=()=>picks().filter(p=>p.checked);
  const all=document.getElementById('pick-all-assignments');
  if(all){
    all.addEventListener('change',()=>picks().forEach(p=>{p.checked=all.checked;}));
    picks().forEach(p=>p.addEventListener('change',()=>{
      all.checked=chosen().length===picks().length;
      all.indeterminate=!all.checked&&chosen().length>0;
    }));
  }
  endForm.addEventListener('submit',e=>{
    const n=chosen().length;
    if(!n){e.preventDefault();alert('Markera minst en utdelning i listan först.');return;}
    const resume=e.submitter&&e.submitter.value==='assignments_resume';
    const text=resume
      ?'Återuppta '+n+(n===1?' utdelning':' utdelningar')+'? De hamnar bland elevernas uppgifter igen.'
      :'Avsluta '+n+(n===1?' utdelning':' utdelningar')+'? Eleverna hittar dem under Tidigare, och resultaten sparas. Gäller en utdelning via grupp även elever i andra klasser.';
    if(!confirm(text))e.preventDefault();
  });
}
</script>
</main></body></html>
