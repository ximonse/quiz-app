<?php
// Avsluta och återuppta en utdelning. Helt syntetisk lagring: den riktiga
// config.local.php, quizdatan och lärstigsdatabasen laddas aldrig.
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir().'/quiz-assignment-test-'.bin2hex(random_bytes(8));
mkdir($fixture.'/data', 0755, true); mkdir($fixture.'/ai', 0755, true);
mkdir($fixture.'/includes', 0755, true); mkdir($fixture.'/trails', 0755, true);
mkdir($fixture.'/web', 0755, true);
copy($root.'/config.php', $fixture.'/config.php');
foreach (glob($root.'/ai/*.php') as $file) copy($file, $fixture.'/ai/'.basename($file));
foreach (glob($root.'/includes/*.php') as $file) copy($file, $fixture.'/includes/'.basename($file));
register_shutdown_function(function () use ($fixture) {
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($fixture);
});
putenv('LARSTIG_DATA_DIR='.$fixture.'/trails');
$_SERVER['DOCUMENT_ROOT'] = $fixture.'/web';
require $fixture.'/config.php';
require $fixture.'/ai/quiz-service.php';
require $fixture.'/includes/classroom-admin.php';
require $fixture.'/includes/teacher-library-actions.php';

$passed = 0;
function check($condition, string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }
function rejects(callable $operation, string $expected): void {
    try { $operation(); } catch (DomainException | QuizAiError $e) {
        check(str_contains($e->getMessage(), $expected), 'Fel avvisning: '.$e->getMessage()); return;
    }
    throw new RuntimeException('Förväntade en avvisning för: '.$expected);
}

$teacher = 'teacher-a';
writeJSON(TEACHERS_FILE, ['teacher-a'=>['active'=>true,'name'=>'Test'], 'teacher-b'=>['active'=>true,'name'=>'Other']]);
$item = ['concept'=>'Vad är en ramp?','description'=>'Lutande plan','wrong_options'=>['Hjul','Skruv','Hävstång']];
$quiz = static fn(string $id, string $title): array => ['id'=>$id,'teacher_id'=>'teacher-a','title'=>$title,'type'=>'fact',
    'items'=>[$item],'created'=>'2026-12-01 08:00:00','results'=>[],'publication'=>'published','published_at'=>'2026-12-01 09:00:00'];
writeJSON(QUIZZES_FILE, ['q_one'=>$quiz('q_one','Enkla maskiner'), 'q_two'=>$quiz('q_two','Hävstänger')]);

// Klass, grupp och två elever. Eleven i 6B nås bara via gruppen.
$seed = static function () use ($teacher): void {
    writeJSON(CLASSROOM_FILE, [
        'classes'=>['c_a'=>['id'=>'c_a','teacher_id'=>$teacher,'name'=>'6A'],
                    'c_b'=>['id'=>'c_b','teacher_id'=>$teacher,'name'=>'6B']],
        'groups'=>['g_one'=>['id'=>'g_one','teacher_id'=>$teacher,'name'=>'Stödgrupp','students'=>['s_one','s_two']]],
        'students'=>[
            's_one'=>['id'=>'s_one','teacher_id'=>$teacher,'class_id'=>'c_a','name'=>'Alex','code'=>'Blå Björk Hagel','active'=>true,'version'=>1],
            's_two'=>['id'=>'s_two','teacher_id'=>$teacher,'class_id'=>'c_b','name'=>'Kim','code'=>'Grön Ek Sol','active'=>true,'version'=>1],
        ],
        'assignments'=>[
            'a_one'=>['id'=>'a_one','teacher_id'=>$teacher,'target_type'=>'classes','target_id'=>'c_a',
                'created'=>'2026-12-02T08:00:00+00:00','kind'=>'quiz','content_id'=>'q_one','title'=>'Enkla maskiner'],
            'a_two'=>['id'=>'a_two','teacher_id'=>$teacher,'target_type'=>'groups','target_id'=>'g_one',
                'created'=>'2026-12-03T08:00:00+00:00','kind'=>'quiz','content_id'=>'q_two','title'=>'Hävstänger'],
            'a_other'=>['id'=>'a_other','teacher_id'=>'teacher-b','target_type'=>'classes','target_id'=>'c_x',
                'created'=>'2026-12-03T08:00:00+00:00','kind'=>'quiz','content_id'=>'q_two','title'=>'Annans'],
        ],
        'attempts'=>[],
    ]);
};
$end = static fn(array $ids, string $action='assignments_end'): string =>
    classroomAdminAction('teacher-a', ['action'=>$action,'assignment_ids'=>$ids], []);
$assignments = static fn(): array => classroomRead()['assignments'];

// --- Markeringen valideras före första skrivningen ---------------------
$seed();
rejects(fn() => $end([]), 'Markera minst en utdelning');
rejects(fn() => $end(array_fill(0, 251, 'a_one')), 'Markera minst en utdelning');
rejects(fn() => $end(['a_one', ['a_two']]), 'hittades inte');
// En annan lärares utdelning stoppar hela omgången innan något skrivs.
rejects(fn() => $end(['a_one','a_other']), 'hittades inte');
rejects(fn() => $end(['a_one','a_saknas']), 'hittades inte');
check(empty($assignments()['a_one']['ended']), 'En avvisad omgång avslutade något ändå.');

// --- Avsluta och återuppta --------------------------------------------
$receipt = $end(['a_one','a_two']);
check(str_contains($receipt, '2 utdelningar') && str_contains($receipt, 'Tidigare'), 'Kvittot säger inte vad som hände: '.$receipt);
$rows = $assignments();
check(!empty($rows['a_one']['ended']) && !empty($rows['a_two']['ended']), 'Utdelningarna avslutades inte.');
check(empty($rows['a_other']['ended']), 'En annan lärares utdelning rördes.');
check(str_contains($end(['a_one','a_two']), 'redan avslutade'), 'Ett andra avslut borde vara en no-op.');
// Dubbletter i markeringen räknas en gång.
check(str_contains($end(['a_one','a_one'], 'assignments_resume'), '1 utdelning är igång'), 'Återupptagning räknade dubbletter.');
check(!isset($assignments()['a_one']['ended']), 'Återupptagningen tog inte bort ended.');
check(str_contains($end(['a_one'], 'assignments_resume'), 'redan igång'), 'En andra återupptagning borde vara en no-op.');

// --- Eleven kommer åt en avslutad utdelning ---------------------------
$seed();
$end(['a_one']);
$data = classroomRead();
check(classroomAllowed($data, $data['students']['s_one'], $data['assignments']['a_one']),
    'En avslutad utdelning stängde ute eleven.');
check(classroomContent($data['assignments']['a_one'], 's_one') !== null,
    'Innehållet i en avslutad utdelning gick inte att hämta.');

// --- Dela ut igen återupptar i stället för att dubblera ---------------
$seed();
$end(['a_one']);
$before = count($assignments());
$result = classroomUpdate(static fn(&$data) => classroomAssign($data, 'teacher-a', 'classes', 'c_a', 'quiz', 'q_one', 'teacher'));
check($result['assignment']['id'] === 'a_one', 'En ny utdelning lades intill den avslutade.');
check(count($assignments()) === $before, 'Antalet utdelningar ändrades.');
check(!isset($assignments()['a_one']['ended']), 'Utdelningen återupptogs inte.');
// En utdelning som pågår får fortfarande en ny rad för quiz, som förut.
$result = classroomUpdate(static fn(&$data) => classroomAssign($data, 'teacher-a', 'classes', 'c_a', 'quiz', 'q_one', 'teacher'));
check($result['assignment']['id'] !== 'a_one' && count($assignments()) === $before + 1,
    'En pågående quizutdelning borde fortfarande kunna delas ut igen.');

// --- Samma väg genom dialogen i biblioteket ---------------------------
$seed();
$end(['a_one']);
$before = count($assignments());
libraryAssign('teacher-a', ['content'=>'quiz:q_one','targets'=>['classes:c_a']]);
check(count($assignments()) === $before && !isset($assignments()['a_one']['ended']),
    'Dialogen återupptog inte den avslutade utdelningen.');

echo "PASS: $passed checks for ending and resuming an assignment.\n";
