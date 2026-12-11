<?php
// Aktivitetsvyns aggregering. Helt syntetisk temporär lagring: aldrig den
// riktiga config.local.php eller data/.
$root=dirname(__DIR__); $fixture=sys_get_temp_dir().'/quiz-activity-test-'.bin2hex(random_bytes(8));
mkdir($fixture.'/data',0755,true);
copy($root.'/config.php',$fixture.'/config.php');
foreach (['repetition','classroom','classroom-practice','activity'] as $include)
    copy($root.'/includes/'.$include.'.php',$fixture.'/'.$include.'.php');
register_shutdown_function(function () use ($fixture) {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($fixture);
});
require $fixture.'/config.php'; require $fixture.'/activity.php';
$passed=0;
function check($condition,string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }
$zone=activityZone();
$at=fn(string $when)=>(new DateTimeImmutable($when,$zone))->getTimestamp();
$utc=fn(string $when)=>(new DateTimeImmutable($when,$zone))->setTimezone(new DateTimeZone('UTC'))->format('c');

// --- Periodgränser: svensk tid, vecka från måndag ---
// Onsdag 10 december 2026, 09:15 svensk tid.
$now=new DateTimeImmutable('2026-12-10 09:15:00',$zone);
check(activityPeriodStart('today',$now)===$at('2026-12-10 00:00:00'),'I dag ska börja vid midnatt svensk tid.');
check(activityPeriodStart('week',$now)===$at('2026-12-07 00:00:00'),'Veckan ska börja på måndagen.');
check(activityPeriodStart('month',$now)===$at('2026-12-01 00:00:00'),'Månaden ska börja den första.');
check(activityPeriodStart('all',$now)===null,'Totalt ska inte ha någon gräns.');
// Natten till måndag hör till den nya veckan, inte till den gamla.
$monday=new DateTimeImmutable('2026-12-07 00:30:00',$zone);
check(activityPeriodStart('week',$monday)===$at('2026-12-07 00:00:00'),'Måndag 00:30 ska höra till den nya veckan.');
// Ett dygn räknas i svensk tid: 00:30 svensk tid är 23:30 UTC dagen före, och
// får inte hamna i gårdagens hink.
check(activityPeriodStart('today',$monday)===$at('2026-12-07 00:00:00'),'Dygnet ska räknas i svensk tid, inte i UTC.');
// Nyårsveckan: 1 januari 2027 är en fredag, och dess ISO-vecka börjar i december.
$newYear=new DateTimeImmutable('2027-01-01 08:00:00',$zone);
check(activityPeriodStart('week',$newYear)===$at('2026-12-28 00:00:00'),'ISO-veckan över nyår ska börja i december.');
check(activityPeriodStart('month',$newYear)===$at('2027-01-01 00:00:00'),'Månaden ska börja den 1 januari.');

// --- Underlag ---
$students=['s1'=>['name'=>'Astrid','class_id'=>'c1'],'s2'=>['name'=>'Nils','class_id'=>'c1'],'s3'=>['name'=>'Vera','class_id'=>'c2']];
$data=[
    'assignments'=>['a1'=>['title'=>'Glosor v.50'],'a2'=>['title'=>'Tyska kort'],'a3'=>['title'=>'Instruktion']],
    'attempts'=>[
        // Astrid: ett quizpass i dag, ett i förra veckan.
        'x1'=>['student_id'=>'s1','assignment_id'=>'a1','kind'=>'quiz','right'=>8,'wrong'=>2,'cards'=>0,'updated'=>$utc('2026-12-10 08:00:00')],
        'x2'=>['student_id'=>'s1','assignment_id'=>'a1','kind'=>'quiz','right'=>5,'wrong'=>5,'cards'=>0,'updated'=>$utc('2026-12-02 08:00:00')],
        // Astrid: flashcards räknas i kort, aldrig som svar.
        'x3'=>['student_id'=>'s1','assignment_id'=>'a2','kind'=>'cards','right'=>0,'wrong'=>0,'cards'=>40,'updated'=>$utc('2026-12-09 08:00:00')],
        // Nils: bara en hämtad PDF — inte övning.
        'x4'=>['student_id'=>'s2','assignment_id'=>'a3','kind'=>'material','right'=>0,'wrong'=>0,'cards'=>0,'updated'=>$utc('2026-12-10 07:00:00')],
        // En lärstigsutdelning: kind 'trail' i classroom.json, men övningen
        // ligger i SQLite. Räknas den här dubbelräknas Veras lärstigspass.
        'x6'=>['student_id'=>'s3','assignment_id'=>'a4','kind'=>'trail','right'=>4,'wrong'=>2,'cards'=>0,'updated'=>$utc('2026-12-10 11:30:00')],
        // En annan lärares elev, som aldrig får synas i urvalet.
        'x5'=>['student_id'=>'other','assignment_id'=>'a1','kind'=>'quiz','right'=>99,'wrong'=>0,'cards'=>0,'updated'=>$utc('2026-12-10 08:30:00')],
    ],
];
// Vera: sex lärstigssvar, fyra samma dag och två dagen efter.
$answers=[];
foreach ([['2026-12-09 10:00:00',1],['2026-12-09 10:01:00',1],['2026-12-09 10:02:00',0],['2026-12-09 10:03:00',1]] as [$when,$correct])
    $answers[]=['student'=>'s3','trail'=>'t1','title'=>'Vikingatiden','correct'=>$correct,'created'=>$at($when)];
foreach ([['2026-12-10 11:00:00',1],['2026-12-10 11:01:00',1]] as [$when,$correct])
    $answers[]=['student'=>'s3','trail'=>'t1','title'=>'Vikingatiden','correct'=>$correct,'created'=>$at($when)];
$sessions=activityTrailSessions($answers);
check(count($sessions)===2,'Lärstigssvar ska bli ett pass per elev, lärstig och dag.');
$first=$sessions[0];
check($first['total']===4 && $first['right']===3,'Passet ska summera svaren för sin dag.');
check($first['created']===$at('2026-12-09 10:03:00'),'Passets tid ska vara det senaste svaret i passet.');

// --- Sammanställning över hela historiken ---
$all=activitySummary($data,$students,$sessions,null);
check(array_keys($all)===['s1','s2','s3'],'Bara eleverna i urvalet ska få rader.');
check($all['s1']['answers']===20 && $all['s1']['right']===13,'Quizvolymen ska summera right+wrong över passen.');
check($all['s1']['cards']===40,'Flashcards ska räknas i kort.');
check($all['s1']['passes']===3,'Varje försök ska räknas som ett pass.');
check($all['s2']['answers']===0 && $all['s2']['passes']===0,'En hämtad PDF är inte övning.');
check($all['s2']['latest']===null,'En hämtad PDF ska inte heller räknas som senast övat.');
check($all['s3']['answers']===6 && $all['s3']['right']===5,'Lärstigssvaren ska summeras som svar.');
check($all['s3']['passes']===2,'Lärstigspassen ska räknas som pass.');
check($all['s3']['cards']===0,'En lärstigsutdelnings försök får inte räknas som kort.');
check($all['s3']['latest']!==$at('2026-12-10 11:30:00'),'Lärstigen ska räknas ur sina egna svar, inte ur utdelningens försök.');
check($all['s3']['latest']===$at('2026-12-10 11:01:00') && $all['s3']['latest_kind']==='trail','Senast övat ska peka på det senaste lärstigspasset.');
check($all['s1']['latest_label']==='Glosor v.50','Titeln ska komma från utdelningens egen ögonblicksbild.');

// --- Period: i dag ---
$today=activitySummary($data,$students,$sessions,activityPeriodStart('today',$now));
check($today['s1']['answers']===10 && $today['s1']['right']===8,'Bara dagens pass ska räknas i dag.');
check($today['s1']['cards']===0,'Gårdagens kort ska inte räknas i dag.');
check($today['s1']['passes']===1,'Bara dagens pass ska räknas som pass i dag.');
check($today['s3']['answers']===2,'Bara dagens lärstigspass ska räknas i dag.');
// Senast övat gäller alltid hela historiken, även när perioden är smal: annars
// kan "Inte övat" inte säga hur länge sedan det var.
check($today['s1']['latest']===$all['s1']['latest'],'Senast övat ska inte påverkas av perioden.');

// --- Period: veckan ---
$week=activitySummary($data,$students,$sessions,activityPeriodStart('week',$now));
check($week['s1']['answers']===10,'Passet den 2 december ligger utanför veckan.');
check($week['s1']['cards']===40,'Kortpasset den 9 december ligger inom veckan.');
$month=activitySummary($data,$students,$sessions,activityPeriodStart('month',$now));
check($month['s1']['answers']===20,'Båda quizpassen ligger inom december.');

// --- Innehållsfilter: quiz för sig, lärstig för sig, flashcards för sig ---
$onlyQuiz=activitySummary($data,$students,$sessions,null,activityKindFilter('quiz'));
check($onlyQuiz['s1']['answers']===20 && $onlyQuiz['s1']['cards']===0,'Quizfiltret ska lämna flashcards utanför.');
check($onlyQuiz['s3']['answers']===0 && $onlyQuiz['s3']['latest']===null,'Quizfiltret ska inte räkna lärstigen, inte ens som senast övat.');
$onlyTrail=activitySummary($data,$students,$sessions,null,activityKindFilter('trail'));
check($onlyTrail['s3']['answers']===6 && $onlyTrail['s3']['passes']===2,'Lärstigsfiltret ska behålla lärstigspassen.');
check($onlyTrail['s1']['answers']===0 && $onlyTrail['s1']['latest']===null,'Lärstigsfiltret ska inte räkna quiz eller kort.');
$onlyCards=activitySummary($data,$students,$sessions,null,activityKindFilter('cards'));
check($onlyCards['s1']['cards']===40 && $onlyCards['s1']['answers']===0,'Flashcardsfiltret ska bara ge kort.');
check($onlyCards['s1']['latest']===$at('2026-12-09 08:00:00'),'Flashcardsfiltret ska peka på det senaste kortpasset.');
check(activityKindFilter('trams')===ACTIVITY_KINDS,'Ett okänt filter ska betyda allt.');

// --- Andel, median och summor ---
check(activityShare($all['s1'])===65,'Andel rätt ska vara rätt/svar i procent.');
check(activityShare($all['s2'])===null,'Noll svar är inte noll procent.');
check(activityTrained($all['s1']) && !activityTrained($all['s2']),'Övat ska gälla den som svarat eller nött kort.');
$totals=activityTotals($all,['s1','s2']);
check($totals['active']===2 && $totals['trained']===1,'Klassammanfattningen ska skilja aktiva från dem som övat.');
check($totals['answers']===20 && $totals['share']===65,'Klassens andel rätt ska räknas på klassens egna summor.');
check($totals['median']===10,'Medianen av 20 och 0 svar ska vara 10.');
check(activityMedian([3])===3 && activityMedian([])===0 && activityMedian([1,2,3])===2,'Medianen ska klara ett, inget och ojämnt antal värden.');

// --- Mottagare: bara den egna lärarens, bara aktiva elever ---
$classroom=[
    'classes'=>['c1'=>['name'=>'6A','teacher_id'=>'t'],'c9'=>['name'=>'Annans','teacher_id'=>'annan']],
    'groups'=>['g1'=>['name'=>'Lästräning','teacher_id'=>'t','students'=>['s1','s3']]],
    'students'=>[
        's1'=>['name'=>'Astrid','teacher_id'=>'t','class_id'=>'c1','active'=>true],
        's2'=>['name'=>'Nils','teacher_id'=>'t','class_id'=>'c1','active'=>false],
        's3'=>['name'=>'Vera','teacher_id'=>'t','class_id'=>'c2','active'=>true],
        's9'=>['name'=>'Annans elev','teacher_id'=>'annan','class_id'=>'c9','active'=>true],
    ],
];
$targets=activityTargets($classroom,'t',['classes:c1','classes:c9','groups:g1','classes:saknas','trams']);
check(array_keys($targets)===['classes:c1','groups:g1'],'Bara den egna lärarens kända mottagare ska godtas.');
check($targets['classes:c1']['ids']===['s1'],'En borttagen elev ska inte räknas som aktiv medlem.');
check($targets['groups:g1']['ids']===['s1','s3'],'Gruppen ska ge sina egna medlemmar.');
$members=activityMembers($classroom,$targets);
check(array_keys($members)===['s1','s3'],'En elev i både klass och grupp ska bara förekomma en gång.');

// --- Tidsetiketter ---
check(activityWhen(null)==='aldrig','Utan aktivitet ska tiden vara "aldrig".');
check(activityDaysSince(null)===null,'Utan aktivitet finns inget antal dagar.');
check(activityDaysSince((new DateTimeImmutable('-3 days',$zone))->getTimestamp())===3,'Dagar sedan ska räknas i hela dygn.');
check(str_starts_with(activityWhen((new DateTimeImmutable('now',$zone))->getTimestamp()),'i dag '),'Dagens aktivitet ska visas som "i dag".');

echo "activity: $passed kontroller gick igenom\n";
