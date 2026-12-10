<?php
// admin/activity.php — Aktivitet: vem har övat, när, hur mycket och hur bra.
// Fem vyer över samma underlag: Senast övat, Mest övat, Bäst, Jämför klasser
// och Inte övat. Vy, period och valda klasser står i adressen, så en
// uppdatering eller en bakåtknapp ger samma bild.
// Läsvy; all redigering ligger kvar i classes.php.
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/activity.php';
require_once __DIR__.'/../includes/classroom-practice.php';
require_once __DIR__.'/../includes/larstig.php';
require_once __DIR__.'/../includes/repetition-overview.php';
require_once __DIR__.'/../includes/teacher-shell.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');

$teacher=getCurrentTeacherID(); $data=classroomRead();
$classes=array_filter($data['classes'] ?? [],fn($c)=>$c['teacher_id']===$teacher);
$groups=array_filter($data['groups'] ?? [],fn($g)=>$g['teacher_id']===$teacher);
uasort($classes,fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
uasort($groups,fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));

$views=['latest'=>'Senast övat','most'=>'Mest övat','best'=>'Bäst','classes'=>'Jämför klasser','idle'=>'Inte övat'];
$view=is_string($_GET['view'] ?? null) && isset($views[$_GET['view']]) ? $_GET['view'] : 'latest';
$period=is_string($_GET['period'] ?? null) && isset(activityPeriods()[$_GET['period']]) ? $_GET['period'] : 'week';
// Senast övat har ingen period: den visar den senaste aktiviteten som den är.
if ($view==='latest') $period='all';
$kind=is_string($_GET['kind'] ?? null) && isset(activityKinds()[$_GET['kind']]) ? $_GET['kind'] : 'all';
$kinds=activityKindFilter($kind);
// Flashcards bär ingen andel rätt, och utanför dem är kortkolumnen alltid noll.
$showCards=(bool)array_intersect($kinds,['cards','deck']);
$showAnswers=(bool)array_intersect($kinds,['quiz','trail']);
// Flashcards har ingen andel rätt, så "Bäst" finns inte för dem.
if (!$showAnswers && $view==='best') $view='most';
if (!$showAnswers) unset($views['best']);

$selected=$_GET['target'] ?? null;
if (is_string($selected)) $selected=[$selected];
if (!is_array($selected)) $selected=[];
$targets=activityTargets($data,$teacher,$selected);
// Inget valt: alla klasser, så vyn säger något direkt utan att man kryssar först.
if (!$targets) $targets=activityTargets($data,$teacher,array_map(fn($id)=>'classes:'.$id,array_keys($classes)));
$members=activityMembers($data,$targets);

$trailSessions=[]; $trailUnavailable=false;
if (getenv('LARSTIG_DATA_DIR') && in_array('trail',$kinds,true)) {
    try { $trailSessions=activityTrailSessions(activityTrailAnswers(trailDb(),$teacher)); }
    catch (QuizAiError|PDOException|JsonException $e) { $trailUnavailable=true; }
}
$rows=activitySummary($data,$members,$trailSessions,activityPeriodStart($period),$kinds);

$className=fn(string $id)=>(string)($data['classes'][$id]['name'] ?? 'Borttagen klass');
// Vy, period, innehåll och klassurval följer med varje länk, så valet står kvar i adressen.
$link=function(array $change) use ($view,$period,$kind,$targets): string {
    $query=array_merge(['view'=>$view,'period'=>$period,'kind'=>$kind,'target'=>array_keys($targets)],$change);
    return 'activity.php?'.http_build_query(array_filter($query,fn($value)=>$value!==null && $value!==[] && $value!==''));
};
?>
<!doctype html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Aktivitet</title><link rel="stylesheet" href="../assets/classroom.css"><?= teacherShellStylesheet() ?>
<style>
/* Samma språk som huvudmenyn — 7px radie, fet markering mot --admin-selection —
   men egna regler: navets stilar är scopade till .teacher-main-nav, och att
   öppna dem för den här sidan hade ändrat utseendet i varje annan lärarvy. */
.activity-filters{display:flex;gap:10px;flex-wrap:wrap;align-items:center;font-size:14px;margin-bottom:6px}
.activity-filters .lead{font-weight:600;color:var(--admin-muted,#6b6356)}
.activity-filters a{display:flex;align-items:center;min-height:28px;padding:1px 8px;border:1px solid transparent;border-radius:7px;text-decoration:none;color:inherit}
.activity-filters a:hover{background:var(--admin-selection,#ece6da)}
.activity-filters a[aria-current=page]{background:var(--admin-selection,#ece6da);color:var(--admin-accent-hover,inherit);font-weight:600}
/* Den valda posten är fet. Utan reserverad plats för fetstilen blir posten
   några pixlar bredare när man byter val, så allt efter den hoppar i sidled —
   samma problem och samma lösning som huvudmenyns teacher-nav-label: en fet,
   osynlig kopia utan höjd sätter bredden. */
.activity-filters a > span{display:flex;flex-direction:column;align-items:center;gap:0}
.activity-filters a > span::after{content:attr(data-label);font-weight:600;height:0;overflow:hidden;visibility:hidden;pointer-events:none}
.activity-targets{display:flex;gap:12px;flex-wrap:wrap;align-items:center;font-size:14px;margin:0 0 12px}
.activity-targets label{display:flex;gap:5px;align-items:center;min-height:28px}
.activity-targets .lead{font-weight:600;color:var(--admin-muted,#6b6356)}
</style>
</head><body class="classroom teacher-workflow"><main class="teacher-main-workspace teacher-page">
<?php teacherShell('aktivitet','Aktivitet','Vem har övat, när, hur mycket och hur bra'); ?>

<?php if (!$classes && !$groups): ?>
<section class="workflow-panel"><h2>Ingen klass ännu</h2>
<p>Skapa en klass i <a href="classes.php">Klasser</a>, lägg till elever och dela ut något. Då fylls den här vyn.</p></section>
<?php else: ?>

<section class="workflow-panel">
<nav class="activity-filters" aria-label="Vy">
<?php foreach ($views as $key=>$label): ?>
<a href="<?= classroomEscape($link(['view'=>$key])) ?>"<?= $view===$key?' aria-current="page"':'' ?>><?= teacherNavLabel($label) ?></a>
<?php endforeach; ?>
</nav>

<nav class="activity-filters" aria-label="Innehåll"><span class="lead">Innehåll</span>
<?php foreach (activityKinds() as $key=>$label): if ($key==='trail' && !getenv('LARSTIG_DATA_DIR')) continue; ?>
<a href="<?= classroomEscape($link(['kind'=>$key])) ?>"<?= $kind===$key?' aria-current="page"':'' ?>><?= teacherNavLabel($label) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($view!=='latest'): ?>
<nav class="activity-filters" aria-label="Period"><span class="lead">Period</span>
<?php foreach (activityPeriods() as $key=>$label): ?>
<a href="<?= classroomEscape($link(['period'=>$key])) ?>"<?= $period===$key?' aria-current="page"':'' ?>><?= teacherNavLabel($label) ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>

<form method="get" class="activity-targets">
<input type="hidden" name="view" value="<?= classroomEscape($view) ?>">
<input type="hidden" name="period" value="<?= classroomEscape($period) ?>">
<input type="hidden" name="kind" value="<?= classroomEscape($kind) ?>">
<span class="lead">Klasser</span>
<?php foreach ($classes as $cid=>$class): ?>
<label><input type="checkbox" name="target[]" value="classes:<?= classroomEscape($cid) ?>"<?= isset($targets['classes:'.$cid])?' checked':'' ?>> <?= classroomEscape($class['name']) ?></label>
<?php endforeach; ?>
<?php if ($groups): ?><span class="lead">Grupper</span><?php endif; ?>
<?php foreach ($groups as $gid=>$group): ?>
<label><input type="checkbox" name="target[]" value="groups:<?= classroomEscape($gid) ?>"<?= isset($targets['groups:'.$gid])?' checked':'' ?>> <?= classroomEscape($group['name']) ?></label>
<?php endforeach; ?>
<button class="workflow-primary">Visa</button>
</form>

<?php if (!$members): ?>
<p>Inga aktiva elever i urvalet.</p>
<?php else: ?>

<?php if ($view==='latest'):
    $latest=array_filter($rows,fn($row)=>$row['latest']!==null);
    uasort($latest,fn($a,$b)=>$b['latest']<=>$a['latest']);
    $latest=array_slice($latest,0,ACTIVITY_LATEST_LIMIT,true); ?>
<h2>Senast övat<?= $kind==='all'?'':' · '.classroomEscape(activityKinds()[$kind]) ?></h2>
<p class="workflow-muted">De <?= ACTIVITY_LATEST_LIMIT ?> elever som övade senast — en rad per elev, inte per pass, så den flitigaste inte tar hela listan.</p>
<div class="table-wrap"><table><thead><tr><th data-sort="text">Elev</th><th data-sort="text">Klass</th><th data-sort="number">Senast</th><th data-sort="text">Vad</th><th data-sort="text">Resultat</th></tr></thead><tbody>
<?php foreach ($latest as $id=>$row): ?>
<tr><td><a href="pupil.php?id=<?= rawurlencode($id) ?>"><?= classroomEscape($row['name']) ?></a></td>
<td><?= classroomEscape($className($row['class_id'])) ?></td>
<td data-sort-value="<?= (int)$row['latest'] ?>"><?= classroomEscape(activityWhen($row['latest'])) ?></td>
<td><?= classroomEscape(activityKindLabel($row['latest_kind'])) ?>: <?= classroomEscape($row['latest_label']!==''?$row['latest_label']:'Borttagen utdelning') ?></td>
<td><?= classroomEscape($row['latest_result']) ?></td></tr>
<?php endforeach; ?>
<?php if (!$latest): ?><tr><td colspan="5">Ingen av eleverna i urvalet har övat ännu.</td></tr><?php endif; ?>
</tbody></table></div>

<?php elseif ($view==='most' || $view==='best'):
    $listed=$view==='best'
        ? array_filter($rows,fn($row)=>$row['answers']>=ACTIVITY_MIN_ANSWERS)
        : array_filter($rows,'activityTrained');
    uasort($listed,$view==='best'
        ? fn($a,$b)=>[activityShare($b),$b['answers']]<=>[activityShare($a),$a['answers']]
        : fn($a,$b)=>[$b['answers'],$b['cards']]<=>[$a['answers'],$a['cards']]);
    $columns=2+($showAnswers?3:0)+1+($showCards?1:0)+1; ?>
<h2><?= classroomEscape($views[$view]) ?> · <?= classroomEscape(activityPeriodLabel($period)) ?><?= $kind==='all'?'':' · '.classroomEscape(activityKinds()[$kind]) ?></h2>
<p class="workflow-muted"><?php if ($showAnswers): ?>Svar = besvarade frågor<?= $kind==='all'?' i quiz och lärstig':'' ?>. <?php endif; ?>
<?php if ($showCards): ?>Flashcards räknas i kort och har en egen kolumn, eftersom ett kort inte är en fråga och inte kan vara rätt eller fel. <?php endif; ?>
<?php if ($view==='best'): ?>Bara elever med minst <?= ACTIVITY_MIN_ANSWERS ?> svar i perioden är med — annars toppar den som svarat en enda fråga rätt.<?php endif; ?></p>
<div class="table-wrap"><table><thead><tr><th data-sort="text">Elev</th><th data-sort="text">Klass</th>
<?php if ($showAnswers): ?><th data-sort="number">Svar</th><th data-sort="number">Rätt</th><th data-sort="number">Andel rätt</th><?php endif; ?>
<th data-sort="number">Pass</th><?php if ($showCards): ?><th data-sort="number">Kort</th><?php endif; ?>
<th data-sort="number">Senast</th></tr></thead><tbody>
<?php foreach ($listed as $id=>$row): $share=activityShare($row); ?>
<tr><td><a href="pupil.php?id=<?= rawurlencode($id) ?>"><?= classroomEscape($row['name']) ?></a></td>
<td><?= classroomEscape($className($row['class_id'])) ?></td>
<?php if ($showAnswers): ?><td><?= (int)$row['answers'] ?></td><td><?= (int)$row['right'] ?></td>
<td data-sort-value="<?= $share===null?'':$share ?>"><?= $share===null?'—':$share.' %' ?></td><?php endif; ?>
<td><?= (int)$row['passes'] ?></td><?php if ($showCards): ?><td><?= (int)$row['cards'] ?></td><?php endif; ?>
<td data-sort-value="<?= (int)$row['latest'] ?>"><?= classroomEscape(activityWhen($row['latest'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!$listed): ?><tr><td colspan="<?= $columns ?>"><?= $view==='best'?'Ingen elev har ännu '.ACTIVITY_MIN_ANSWERS.' svar i perioden.':'Ingen övning i perioden.' ?></td></tr><?php endif; ?>
</tbody></table></div>

<?php elseif ($view==='classes'): ?>
<h2>Jämför klasser · <?= classroomEscape(activityPeriodLabel($period)) ?><?= $kind==='all'?'':' · '.classroomEscape(activityKinds()[$kind]) ?></h2>
<p class="workflow-muted">Andelen som övat och medianen gör jämförelsen läsbar även när klasserna är olika stora: ett rått totaltal säger mest hur många elever klassen har.</p>
<div class="table-wrap"><table><thead><tr><th data-sort="text">Klass eller grupp</th><th data-sort="number">Aktiva elever</th><th data-sort="number">Övat i perioden</th>
<?php if ($showAnswers): ?><th data-sort="number">Svar</th><th data-sort="number">Andel rätt</th><th data-sort="number">Median svar/elev</th><?php endif; ?>
<?php if ($showCards): ?><th data-sort="number">Kort</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($targets as $key=>$target): $totals=activityTotals($rows,$target['ids']);
    $share=$totals['trained'] && $totals['active'] ? (int)round($totals['trained']/$totals['active']*100) : 0; ?>
<tr><td><?= classroomEscape($target['name']) ?> <span class="muted"><?= $target['kind']==='groups'?'grupp':'klass' ?></span></td>
<td><?= $totals['active'] ?></td>
<td data-sort-value="<?= $share ?>"><?= $totals['trained'] ?> <span class="muted">(<?= $share ?> %)</span></td>
<?php if ($showAnswers): ?><td><?= $totals['answers'] ?></td>
<td data-sort-value="<?= $totals['share']===null?'':$totals['share'] ?>"><?= $totals['share']===null?'—':$totals['share'].' %' ?></td>
<td><?= $totals['median'] ?></td><?php endif; ?>
<?php if ($showCards): ?><td><?= $totals['cards'] ?></td><?php endif; ?></tr>
<?php endforeach; ?>
</tbody></table></div>

<?php else:
    $idle=array_filter($rows,fn($row)=>!activityTrained($row));
    uasort($idle,fn($a,$b)=>[$a['latest']??0,$a['name']]<=>[$b['latest']??0,$b['name']]);
    $repetition=repetitionSummaryFor(array_keys($idle),readJSON(QUIZZES_FILE),$teacher); ?>
<h2>Inte övat · <?= classroomEscape(activityPeriodLabel($period)) ?><?= $kind==='all'?'':' · '.classroomEscape(activityKinds()[$kind]) ?></h2>
<p class="workflow-muted">Eleverna utan övning i perioden, längst sedan först. Topplistorna visar dem som redan gör jobbet; den här visar dem som behöver en knuff.</p>
<div class="table-wrap"><table><thead><tr><th data-sort="text">Elev</th><th data-sort="text">Klass</th><th data-sort="number">Senast övat</th><th data-sort="number">Dagar sedan</th><th data-sort="number">Repetition att göra</th></tr></thead><tbody>
<?php foreach ($idle as $id=>$row): $days=activityDaysSince($row['latest']); ?>
<tr><td><a href="pupil.php?id=<?= rawurlencode($id) ?>"><?= classroomEscape($row['name']) ?></a></td>
<td><?= classroomEscape($className($row['class_id'])) ?></td>
<td data-sort-value="<?= $row['latest']===null?'':(int)$row['latest'] ?>"><?= classroomEscape(activityWhen($row['latest'])) ?></td>
<td data-sort-value="<?= $days===null?'':$days ?>"<?= $days===null||$days>7?' class="behind"':'' ?>><?= $days===null?'—':$days ?></td>
<td data-sort-value="<?= (int)($repetition[$id]['due'] ?? 0) ?>"<?= !empty($repetition[$id]['due'])?' class="behind"':'' ?>><?= !empty($repetition[$id]['due'])?(int)$repetition[$id]['due'].' kort':'—' ?></td></tr>
<?php endforeach; ?>
<?php if (!$idle): ?><tr><td colspan="5">Alla elever i urvalet har övat i perioden.</td></tr><?php endif; ?>
</tbody></table></div>
<?php endif; ?>

<p class="workflow-muted">Räknas ur elevernas övning på utdelat innehåll och ur lärstigssvaren. Utdelade PDF:er är hämtningar, inte övning, och räknas inte.
Repetitionen har bara ett senast-värde per kort och kan inte summeras bakåt; den visas som förfallna kort, inte som volym.
Dygn, veckor och månader i svensk tid, vecka från måndag. Oinloggade spelare saknar identitet över tid och finns i <a href="browser-ids.php">Oinloggade spelare</a>.
<?php if ($trailUnavailable): ?><strong>Lärstigssvaren är inte tillgängliga just nu, så de saknas i siffrorna.</strong><?php endif; ?></p>
<?php endif; ?>
</section>
<?php endif; ?>
</main></body></html>
