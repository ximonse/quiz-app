<?php
// Bulk actions in the teacher's library. Entirely synthetic storage: the real
// config.local.php, quiz data and trail database are never loaded.
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir().'/quiz-bulk-test-'.bin2hex(random_bytes(8));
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
// The trail database lives outside the document root, so the managed
// web-blocked directory is not required in the fixture.
$_SERVER['DOCUMENT_ROOT'] = $fixture.'/web';
require $fixture.'/config.php';
require $fixture.'/ai/quiz-service.php';
require $fixture.'/includes/larstig.php';
require $fixture.'/includes/teacher-library-bulk.php';

$passed = 0;
function check($condition, string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }
function rejects(callable $operation, string $expected): void {
    try { $operation(); } catch (DomainException | QuizAiError $e) {
        check(str_contains($e->getMessage(), $expected), 'Wrong rejection: '.$e->getMessage()); return;
    }
    throw new RuntimeException('Expected rejection for: '.$expected);
}

$teacher = 'teacher-a';
writeJSON(TEACHERS_FILE, ['teacher-a'=>['active'=>true,'name'=>'Test'], 'teacher-b'=>['active'=>true,'name'=>'Other']]);
$item = ['concept'=>'Vad är en ramp?','description'=>'Lutande plan','wrong_options'=>['Hjul','Skruv','Hävstång']];
$make = static function (string $id, string $owner, string $title, bool $published, string $tags = '') use ($item): array {
    $quiz = ['id'=>$id,'teacher_id'=>$owner,'title'=>$title,'type'=>'fact','tags'=>$tags,
        'items'=>[$item],'created'=>'2026-12-01 08:00:00','results'=>[],'publication'=>'draft'];
    if ($published) { $quiz['publication'] = 'published'; $quiz['published_at'] = '2026-12-01 09:00:00'; }
    return $quiz;
};
$seed = static function () use ($make): void {
    writeJSON(QUIZZES_FILE, [
        'q_one'=>$make('q_one','teacher-a','Enkla maskiner',false,'NO'),
        'q_two'=>$make('q_two','teacher-a','Hävstänger',true,'NO, prov'),
        'q_other'=>$make('q_other','teacher-b','Någon annans quiz',false),
    ]);
};
$pick = static fn(string $id): string => 'quiz:'.$id.':'.aiRevision(aiRead(QUIZZES_FILE)[$id]);

// --- Picks are validated before anything happens -----------------------
$seed();
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>[]]), 'Markera minst en rad');
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>['quiz:q_one']]), 'kunde inte läsas');
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>['note:q_one:'.str_repeat('a',32)]]), 'kunde inte läsas');
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'rename','picked'=>[$pick('q_one')]]), 'Okänd åtgärd');
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'delete',
    'picked'=>array_fill(0, LIBRARY_BULK_LIMIT + 1, $pick('q_one'))]), 'högst');

// Another teacher's row stops the whole batch before the first write.
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>[$pick('q_one'), $pick('q_other')]]), 'not found in your account');
check(count(aiRead(QUIZZES_FILE)) === 3, 'A refused batch deleted something anyway.');

// --- Delete ------------------------------------------------------------
$receipt = libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>[$pick('q_one'), $pick('q_two')]]);
$left = aiRead(QUIZZES_FILE);
check(!isset($left['q_one']) && !isset($left['q_two']) && isset($left['q_other']), 'Bulk delete removed the wrong rows.');
check(str_contains($receipt, '2 raderade') && str_contains($receipt, 'Enkla maskiner'), 'Delete receipt does not name what happened: '.$receipt);

// --- Archive, restore and unpublish -----------------------------------
$seed();
$receipt = libraryBulkRun($teacher, ['bulk'=>'archive','picked'=>[$pick('q_one'), $pick('q_two')]]);
$shelved = aiRead(QUIZZES_FILE);
check(aiReviewState($shelved['q_one']) === 'archived' && aiReviewState($shelved['q_two']) === 'archived', 'Bulk archive did not shelve the quizzes.');
// Arkivering är lärarens undanläggning: eleverna når det publicerade quizet kvar.
check(aiPublished($shelved['q_two']) && aiStudentQuiz($shelved['q_two'])['title'] === 'Hävstänger', 'Archiving cut the pupils off.');
check(str_contains($receipt, '2 arkiverade'), 'Archive receipt is wrong: '.$receipt);
// Ett arkiverat quiz ändras inte förrän det återställs.
$receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$pick('q_one')],'tag_add'=>'ht26']);
check(str_contains($receipt, 'arkiverat'), 'An archived quiz was edited: '.$receipt);
$receipt = libraryBulkRun($teacher, ['bulk'=>'restore','picked'=>[$pick('q_one'), $pick('q_two')]]);
check(aiReviewState(aiRead(QUIZZES_FILE)['q_two']) === 'published', 'Restore did not bring the quiz back.');
check(str_contains($receipt, '2 arkiverade') === false && str_contains($receipt, '2 '), 'Restore receipt is wrong: '.$receipt);
$receipt = libraryBulkRun($teacher, ['bulk'=>'unpublish','picked'=>[$pick('q_one'), $pick('q_two')]]);
$hidden = aiRead(QUIZZES_FILE);
check(aiReviewState($hidden['q_two']) === 'draft' && !isset($hidden['q_two']['pending_document']), 'Unpublish left a shadow review version.');
check(str_contains($receipt, 'inte publicerat'), 'Unpublishing a draft was not reported: '.$receipt);
$seed();

// --- Publish ----------------------------------------------------------
$stale = 'quiz:q_one:'.str_repeat('b', 64);
$receipt = libraryBulkRun($teacher, ['bulk'=>'publish','picked'=>[$stale]]);
check(aiReviewState(aiRead(QUIZZES_FILE)['q_one']) === 'draft', 'A stale revision published the quiz.');
check(str_contains($receipt, 'Hoppade över 1'), 'Stale publish was not reported: '.$receipt);
$receipt = libraryBulkRun($teacher, ['bulk'=>'publish','picked'=>[$pick('q_one'), $pick('q_two')]]);
check(aiReviewState(aiRead(QUIZZES_FILE)['q_one']) === 'published', 'Bulk publish did not publish the draft.');
check(str_contains($receipt, '1 publicerade') && str_contains($receipt, 'redan publicerat'), 'Publish receipt is wrong: '.$receipt);

// --- Tags -------------------------------------------------------------
$seed();
rejects(fn() => libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$pick('q_one')],'tag_add'=>'','tag_remove'=>'']), 'minst en tagg');
$receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$pick('q_one'), $pick('q_two')],
    'tag_add'=>'ht26, Fysik', 'tag_remove'=>'prov']);
$after = aiRead(QUIZZES_FILE);
check(aiEffectiveQuiz($after['q_one'])['tags'] === 'NO, ht26, Fysik', 'Draft tags were not merged: '.aiEffectiveQuiz($after['q_one'])['tags']);
check(aiEffectiveQuiz($after['q_two'])['tags'] === 'NO, ht26, Fysik', 'Published quiz tags were not merged: '.aiEffectiveQuiz($after['q_two'])['tags']);
// A published quiz keeps showing its published version to pupils.
check(aiReviewState($after['q_two']) === 'pending' && aiStudentQuiz($after['q_two'])['tags'] === 'NO, prov',
    'Tagging a published quiz changed what pupils see.');
check(str_contains($receipt, 'ligger som utkast'), 'Tag receipt does not mention the staged version: '.$receipt);
$receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$pick('q_one')],'tag_add'=>'ht26']);
check(str_contains($receipt, 'fanns redan'), 'Repeated tag was not reported as unchanged: '.$receipt);

// --- Learning trails --------------------------------------------------
// pdo_sqlite is not enabled in every CLI build; the browser suite starts PHP
// with the extension loaded. Skip rather than fail where it is missing.
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SKIP: trail bulk checks need pdo_sqlite
";
} else {
    $db = trailDb();
    $document = ['schemaVersion'=>1,'title'=>'Vikingatiden','audience'=>'Åk 6','learningGoals'=>[],'moments'=>[
        ['id'=>'opening','label'=>'prepare','title'=>'Introduktion','blocks'=>[['id'=>'intro','type'=>'introduction','body'=>'Vi börjar.']]],
        ['id'=>'closing','label'=>'finish','title'=>'Avslutning','blocks'=>[['id'=>'end','type'=>'conclusion','summary'=>'Klart','nextAction'=>'']]],
    ]];
    $trailA = trailSaveDraft($db, $teacher, null, '', $document);
    $trailB = trailSaveDraft($db, $teacher, null, '', array_replace($document, ['title'=>'Istiden']));
    $trailPick = static function (string $id) use ($db, $teacher): string {
        return 'trail:'.$id.':'.trailGet($db, $id, $teacher)['draft_revision'];
    };

    // Genomgången som elev spärrar inte publiceringen, men kvittot säger ifrån.
    $receipt = libraryBulkRun($teacher, ['bulk'=>'publish','picked'=>[$trailPick($trailB)]]);
    check(trailGet($db, $trailB, $teacher)['published'] !== null, 'An unreviewed trail was refused in bulk: '.$receipt);
    check(str_contains($receipt, 'utan att du gått igenom versionen som elev'),
        'Publishing an unreviewed trail was not reported: '.$receipt);
    $_SESSION['trail_preview_complete'][$trailA] = trailGet($db, $trailA, $teacher)['draft_revision'];
    $receipt = libraryBulkRun($teacher, ['bulk'=>'publish','picked'=>[$trailPick($trailA)]]);
    check(trailGet($db, $trailA, $teacher)['published'] !== null, 'A reviewed trail was not published: '.$receipt);
    check(!str_contains($receipt, 'utan att du gått igenom'), 'A reviewed trail was reported as untried: '.$receipt);

    // A trail a pupil has started is archived, never deleted.
    $version = trailGet($db, $trailA, $teacher)['draft_revision'];
    trailQuery($db, 'INSERT INTO trail_sessions VALUES (?,?,?,?,?)', [$trailA, 's_1', $version, 1, '{}']);
    $receipt = libraryBulkRun($teacher, ['bulk'=>'delete','picked'=>[$trailPick($trailA), $trailPick($trailB)]]);
    check(trailGet($db, $trailA, $teacher) !== null, 'A trail with pupil work was deleted.');
    check(str_contains($receipt, 'Arkivera den') && str_contains($receipt, '1 raderade'), 'Mixed trail delete was not reported: '.$receipt);
    rejects(fn() => trailGet($db, $trailB, $teacher), 'inte tillgänglig');

    $receipt = libraryBulkRun($teacher, ['bulk'=>'archive','picked'=>[$trailPick($trailA)]]);
    $archived = trailGet($db, $trailA, $teacher);
    check((int)$archived['archived'] === 1 && $archived['published'] !== null, 'Archiving a trail unpublished it; it should only leave the library.');
    check(str_contains($receipt, '1 arkiverade'), 'Archive receipt is wrong: '.$receipt);
    $receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$trailPick($trailA)],'tag_add'=>'ht26']);
    check(str_contains($receipt, 'arkiverad'), 'Tagging an archived trail was not refused: '.$receipt);
    libraryBulkRun($teacher, ['bulk'=>'restore','picked'=>[$trailPick($trailA)]]);

    // Taggen är lärarens hyllmetadata: den rör varken utkastet eller det
    // eleverna ser, så ingen ny förhandsgranskning krävs efteråt.
    $before = trailGet($db, $trailA, $teacher);
    trailRecordReview($db, $trailA, $teacher, $before['draft_revision']);
    $receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$trailPick($trailA)],'tag_add'=>'ht26, Historia']);
    $after = trailGet($db, $trailA, $teacher);
    check(trailTags($after) === ['ht26'=>'ht26','historia'=>'Historia'], 'Trail tags were not stored: '.$after['tags']);
    check($after['draft'] === $before['draft'] && $after['draft_revision'] === $before['draft_revision']
        && $after['published'] === $before['published'], 'Tagging a trail changed the draft or the published version.');
    check(trailIsReviewed($db, $trailA, $after['draft_revision']), 'Tagging a trail undid the completed preview.');
    check(str_contains($receipt, '1 markerade fick nya taggar') && !str_contains($receipt, 'ligger som utkast'),
        'Trail tag receipt is wrong: '.$receipt);
    $receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$trailPick($trailA)],'tag_add'=>'HT26','tag_remove'=>'historia']);
    check(trailTags(trailGet($db, $trailA, $teacher)) === ['ht26'=>'ht26'], 'Case-insensitive trail tag merge failed.');
    $receipt = libraryBulkRun($teacher, ['bulk'=>'tag','picked'=>[$trailPick($trailA)],'tag_add'=>'ht26']);
    check(str_contains($receipt, 'fanns redan'), 'Repeated trail tag was not reported as unchanged: '.$receipt);
    rejects(fn() => trailWriteTags($db, $teacher, $trailA, array_map(fn($n) => 'tag'.$n, range(1, 51))), 'högst 50');
    // Release the database handle so the fixture can be removed on Windows.
    $db = null; $trailPick = null;
}

echo "PASS: $passed library bulk checks\n";
