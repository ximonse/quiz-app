<?php
// Follow-up per question (stage 6.4). Synthetic pupils with known answer patterns
// in temporary storage: never the real config.local.php or data.
$root=dirname(__DIR__); $fixture=sys_get_temp_dir().'/quiz-trail-report-'.bin2hex(random_bytes(8));
mkdir($fixture.'/data/larstig',0755,true); mkdir($fixture.'/ai',0755,true); mkdir($fixture.'/includes',0755,true);
copy($root.'/config.php',$fixture.'/config.php');
foreach (glob($root.'/ai/*.php') as $file) copy($file,$fixture.'/ai/'.basename($file));
foreach (glob($root.'/includes/*.php') as $file) copy($file,$fixture.'/includes/'.basename($file));
register_shutdown_function(function () use ($fixture) {
    gc_collect_cycles();
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) @rmdir($entry->getPathname()); else @unlink($entry->getPathname()); }
    @rmdir($fixture);
});
require $fixture.'/config.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP: trail report checks need pdo_sqlite\n"; exit; }
// Outside the app root, so trailDb() accepts the directory without the Apache rule.
$dataDir=sys_get_temp_dir().'/quiz-trail-report-db-'.bin2hex(random_bytes(8));
mkdir($dataDir);
register_shutdown_function(function () use ($dataDir) {
    // Release every handle on the SQLite file (an exception's trace holds one) so Windows can delete it.
    $GLOBALS['db']=$GLOBALS['e']=null; gc_collect_cycles();
    foreach (glob($dataDir.'/*') as $f) @unlink($f); @rmdir($dataDir); });
putenv('LARSTIG_DATA_DIR='.$dataDir);
$_SERVER['DOCUMENT_ROOT']=$fixture;
require $fixture.'/includes/larstig-report.php';
$passed=0;
function check($condition,string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }

$fact=fn(string $id,string $question)=>['id'=>$id,'type'=>'question','choiceSalt'=>'salt-'.$id,'source'=>['kind'=>'inline','quizType'=>'fact',
    'item'=>['question'=>$question,'description'=>'Rätt','wrong_options'=>['Fel A','Fel B'],'image'=>null]]];
$document=['title'=>'Syntetisk','settings'=>['requireCorrect'=>false,'repeatWrongAtEnd'=>true,'maxImmediateRetries'=>2],'moments'=>[
    ['id'=>'m1','title'=>'Läs','blocks'=>[$fact('q1','Fråga ett')]],
    ['id'=>'m2','title'=>'Träna','blocks'=>[$fact('q2','Fråga två'),$fact('q3','Fråga tre')]],
]];
$db=trailDb();
$trail=trailSaveDraft($db,'teacher-a',null,'',$document);
$version=trailGet($db,$trail,'teacher-a')['draft_revision'];
trailPublish($db,'teacher-a',$trail,$version,true);
$option=fn(string $q,string $label)=>array_search($label,trailOptions($fact($q,'')),true);

// [pupil => [state, [block => [[correct, phase, support, label], ...]]]]
$patterns=[
    'p1'=>[['finished'=>true],['q1'=>[[1,'work',1]],'q2'=>[[1]],'q3'=>[[1]]]],
    'p2'=>[['finished'=>true],['q1'=>[[0],[1]],'q2'=>[[0],[1,'work',1]],'q3'=>[[0],[0],[0]]]],
    'p3'=>[['finished'=>true],['q1'=>[[1]],'q2'=>[[0],[1,'review']],'q3'=>[[0,'work',0,'Fel B']]]],
    'p4'=>[['results'=>['q1'=>'correct']],['q1'=>[[1,'work',1]],'q2'=>[[0,'work',1]]]],
    'outsider'=>[['finished'=>true],['q1'=>[[0],[0],[0]]]],
];
foreach ($patterns as $student=>[$state,$blocks]) {
    trailQuery($db,'INSERT INTO trail_sessions (trail,student,version,revision,state) VALUES (?,?,?,0,?)',
        [$trail,$student,$version,json_encode($state+['results'=>[]])]);
    foreach ($blocks as $block=>$attempts) foreach ($attempts as $n=>$a) {
        $label=$a[3] ?? ($a[0] ? 'Rätt' : 'Fel A');
        trailQuery($db,'INSERT INTO trail_attempts (trail,student,block,number,choice,correct,created,phase,support) VALUES (?,?,?,?,?,?,?,?,?)',
            [$trail,$student,$block,$n+1,$option($block,$label),$a[0],1765530000+$n,$a[1] ?? 'work',$a[2] ?? 0]);
    }
}
$students=['p1'=>'Blå Ek','p2'=>'Röd Ek','p3'=>'Grön Tall','p4'=>'Gul Björk','p5'=>'Grå Rönn'];
$report=trailQuestionReport($db,$trail,'teacher-a',$students);
$byId=array_column($report['questions'],null,'id');
check($report['started']===4,'Started should count the four pupils with a session, not the outsider.');
check(array_column($report['questions'],'id')===['q1','q2','q3'],'Questions should follow the published order.');
check($byId['q2']['moment']==='Träna' && $byId['q1']['prompt']==='Fråga ett','Questions should carry prompt and moment.');

$expect=[
    'q1'=>['reached'=>4,'later'=>1,'counts'=>['direct'=>3,'retry'=>1,'review'=>0,'support'=>0,'unresolved'=>0,'open'=>0,'none'=>1]],
    'q2'=>['reached'=>4,'later'=>2,'counts'=>['direct'=>1,'retry'=>0,'review'=>1,'support'=>1,'unresolved'=>0,'open'=>1,'none'=>1]],
    'q3'=>['reached'=>3,'later'=>0,'counts'=>['direct'=>1,'retry'=>0,'review'=>0,'support'=>0,'unresolved'=>2,'open'=>0,'none'=>2]],
];
foreach ($expect as $id=>$numbers) {
    $q=$byId[$id];
    check($q['reached']===$numbers['reached'] && $q['later']===$numbers['later'],"Reached or solved-later is wrong for $id.");
    foreach ($numbers['counts'] as $code=>$count) check($q['counts'][$code]===$count,"Outcome $code is wrong for $id.");
}
check($byId['q1']['directWithSupport']===['p1'=>true,'p4'=>true] && $byId['q2']['directWithSupport']===[],
    'Only correct first attempts with recorded support should be marked.');
check($byId['q2']['outcomes']===['p1'=>'direct','p2'=>'support','p3'=>'review','p4'=>'open','p5'=>'none'],
    'Each pupil should get the outcome of their own answers.');
check($byId['q3']['wrong']===['Fel A'=>['answers'=>3,'pupils'=>1],'Fel B'=>['answers'=>1,'pupils'=>1]],
    'Wrong answers should be grouped by what the pupil saw, counting answers and pupils.');
check($byId['q1']['wrong']===['Fel A'=>['answers'=>1,'pupils'=>1]],'The outsider\'s answers must not be counted.');
check(trailOutcome([['correct'=>0,'phase'=>'work','support'=>1],['correct'=>1,'phase'=>'work','support'=>1]])==='retry',
    'Support present from the first try (text on the same page) is a plain retry.');
check(trailOutcome([['correct'=>0,'phase'=>'work','support'=>1]],false)==='open','An unsettled wrong answer is open.');
check(array_column(trailReportByNeed($report['questions']),'id')===['q2','q3','q1'],'Lowest share solved directly should come first.');

try { trailQuestionReport($db,$trail,'teacher-b',$students); check(false,'Another teacher read the report.'); }
catch (QuizAiError $e) { check($e->status===404,'Another teacher should get not found.'); }
unset($e);
check(trailQuestionReport($db,$trail,'teacher-a',[])['questions']===[],'No pupils gives an empty report.');

$html=trailReportQuestionsHtml($report,$students).trailReportMatrixHtml($report,$students);
check(str_contains($html,'Olöst: Röd Ek') && str_contains($html,'Efter stödtext: Röd Ek'),'The question view should name unsolved and support pupils.');
check(str_contains($html,'1 rätt direkt, 1 i repetitionen, 1 efter stödtext'),'The correct answer line should list how it was solved.');
check(str_contains($html,'3 av 4<br><span class="workflow-muted">2 med stödtext</span>'),
    'Supported first attempts should be a subset of direct answers in the question view.');
check(substr_count($html,'title="rätt direkt med stödtext"')===2 && substr_count($html,'title="rätt direkt"')===3,
    'The matrix should distinguish both kinds of correct first attempt.');
check(!str_contains($html,'outsider'),'The view must not mention a non-recipient.');
// The Data key gets the same numbers as counts only: no pupil IDs or names.
require_once $fixture.'/ai/analytics-tools.php';
$analytics=analyticsTrailQuestions($db,['content_id'=>$trail,'teacher_id'=>'teacher-a'],array_fill_keys(array_keys($students),[]));
check(array_column($analytics,'reached_pupils')===[4,4,3] && $analytics[2]['outcomes']['unresolved']===2,'Analytics should match the follow-up view.');
check($analytics[2]['wrong_answers'][0]===['answer'=>'Fel A','answers'=>3,'pupils'=>1],'Analytics wrong answers should be plain text with counts.');
$json=json_encode($analytics,JSON_UNESCAPED_UNICODE);
foreach ([...array_keys($students),...array_values($students)] as $private) check(!str_contains($json,$private),'Analytics exposed a pupil.');
unset($db);
echo "PASS: $passed trail follow-up per question checks\n";
