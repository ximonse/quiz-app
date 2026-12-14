<?php
// The teacher's quiz and learning trail library.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai/quiz-service.php';
require_once __DIR__ . '/../includes/teacher-studio.php';
require_once __DIR__ . '/../includes/classroom-admin.php';
require_once __DIR__ . '/../includes/quiz-tags.php';
require_once __DIR__ . '/../includes/larstig.php';
require_once __DIR__ . '/../includes/teacher-library-actions.php';
require_once __DIR__ . '/../includes/teacher-library-bulk.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');

$teacherId = getCurrentTeacherID();
$error = '';
$success = '';


// Share from the library using the same ownership and publication checks as Klasser.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    requireValidCsrf();
    try {
        $_SESSION['dashboard_assignment'] = libraryAssign($teacherId, $_POST);
    } catch (DomainException $e) { $_SESSION['dashboard_error'] = $e->getMessage(); }
    catch (RuntimeException $e) { $_SESSION['dashboard_error'] = 'Utdelningen kunde inte sparas. Försök igen.'; }
    $view = array_filter(array_intersect_key($_GET, array_flip(['q','sort','tag','kind','status'])), 'is_string');
    header('Location: dashboard.php'.($view ? '?'.http_build_query($view) : '')); exit;
}

// Several picked rows in one action. Redirects, so a reload never repeats it.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk') {
    requireValidCsrf();
    $published = [];
    try { $_SESSION['dashboard_message'] = libraryBulkRun($teacherId, $_POST, $published); }
    catch (DomainException | QuizAiError $e) { $_SESSION['dashboard_error'] = $e->getMessage(); }
    catch (RuntimeException | PDOException $e) { $_SESSION['dashboard_error'] = 'Åtgärden kunde inte genomföras. Försök igen.'; }
    $view = array_filter(array_intersect_key($_GET, array_flip(['q','sort','tag','kind','status'])), 'is_string');
    // Publicerat innehåll ska delas ut, precis som när en ensam rad publiceras.
    // Quiz och lärstigar delas var för sig: de har inte samma mottagare.
    $publishedKinds = array_unique(array_map(static fn($entry)=>explode(':',$entry,2)[0], $published));
    if (count($publishedKinds) === 1) $view['share'] = implode(',', $published);
    elseif (count($publishedKinds) > 1) {
        $_SESSION['dashboard_message'] .= ' Dela ut quizen och lärstigarna var för sig.';
    }
    header('Location: dashboard.php'.($view ? '?'.http_build_query($view) : ''), true, 303); exit;
}

// Livscykeln för ett quiz: ta tillbaka från eleverna, lägg undan, plocka fram.
// Arkivering rör inte publiceringen, så ett arkiverat quiz som eleverna redan
// har går att öppna under Tidigare.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['unpublish','archive','restore'], true)) {
    requireValidCsrf();
    $quizId = is_string($_POST['quiz_id'] ?? null) ? $_POST['quiz_id'] : '';
    $trailId = is_string($_POST['trail_id'] ?? null) ? $_POST['trail_id'] : '';
    try {
        // Lärstigen tas tillbaka från samma rad som quizet. Avpublicering stoppar
        // nya starter; en elev som har börjat behåller sin påbörjade version.
        if ($trailId !== '' && $_POST['action'] === 'unpublish') {
            trailHide(trailDb(), $teacherId, $trailId, false);
            $_SESSION['dashboard_message'] = 'Lärstigen är avpublicerad. Eleverna når den inte längre, men en elev som har börjat behåller sin påbörjade version.';
            $view = array_filter(array_intersect_key($_GET, array_flip(['q','sort','tag','kind','status'])), 'is_string');
            header('Location: dashboard.php'.($view ? '?'.http_build_query($view) : ''), true, 303); exit;
        }
        $_SESSION['dashboard_message'] = match ($_POST['action']) {
            'unpublish' => aiUnpublishQuiz($quizId, $teacherId) ? 'Quizet är avpublicerat. Eleverna når det inte längre.' : '',
            'archive' => aiArchiveQuiz($quizId, $teacherId, true) ? 'Quizet är arkiverat och ligger under Arkiverat.' : '',
            'restore' => aiArchiveQuiz($quizId, $teacherId, false) ? 'Quizet är återställt.' : '',
        };
    } catch (QuizAiError $e) { $_SESSION['dashboard_error'] = $e->getMessage(); }
    catch (PDOException) { $_SESSION['dashboard_error'] = 'Lärstigen kunde inte ändras. Försök igen.'; }
    $view = array_filter(array_intersect_key($_GET, array_flip(['q','sort','tag','kind','status'])), 'is_string');
    header('Location: dashboard.php'.($view ? '?'.http_build_query($view) : ''), true, 303); exit;
}

// --- Handle delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireValidCsrf();
    $deleteId = $_POST['quiz_id'] ?? '';
    $deleted = updateJSONLocked(QUIZZES_FILE, function (&$lockedQuizzes) use ($deleteId, $teacherId) {
        if (isset($lockedQuizzes[$deleteId]) && ($lockedQuizzes[$deleteId]['teacher_id'] ?? '') === $teacherId) {
            unset($lockedQuizzes[$deleteId]);
            return true;
        }
        return false;
    });
    if ($deleted) {
        $success = 'Quiz raderad!';
    }
}


// Load quizzes for list
$quizzes = readJSON(QUIZZES_FILE);
$myQuizzes = array_filter($quizzes, fn($q) => ($q['teacher_id'] ?? '') === $teacherId);
$myQuizzes = array_values($myQuizzes);
// Use the same tags for filtering and for the quiz card, including pending edits.
$quizTags = [];
$tagOptions = [];
foreach ($myQuizzes as $libraryQuiz) {
    $tags = quizTagLabels((string)(aiEffectiveQuiz($libraryQuiz)['tags'] ?? ''));
    $quizTags[$libraryQuiz['id']] = $tags;
    foreach ($tags as $key => $label) {
        $tagOptions[$key] ??= ['label' => $label, 'count' => 0];
        $tagOptions[$key]['count']++;
    }
}
$classroom = classroomRead();
$targets = libraryTargets($classroom,$teacherId);
$assignedTo = [];
foreach ($classroom['assignments'] ?? [] as $assignmentId => $a) {
    if ($a['teacher_id'] !== $teacherId || !in_array($a['kind'], ['quiz','trail'], true)) continue;
    $target = $classroom[$a['target_type']][$a['target_id']] ?? null;
    if (($target['teacher_id'] ?? null) !== $teacherId) continue;
    $assignedTo[$a['kind']][$a['content_id']][$a['target_type'].':'.$a['target_id']] = [
        'id'=>$assignmentId, 'name'=>$target['name'], 'type'=>['groups'=>'Grupp','classes'=>'Klass','students'=>'Elev'][$a['target_type']] ?? '',
        'ended'=>!empty($a['ended']),
    ];
}
// Delningsrutan förkryssar de utdelningar som är igång och visar de avslutade
// som urkryssade, så ett urkryssat kryss betyder att utdelningen ska avslutas.
// Bara mottagare som har en ruta räknas: en utdelning till en elev som har
// slutat syns inte i listan och ska inte avslutas av ett sparat formulär.
$shareState = static function (array $rows, bool $ended) use ($targets): string {
    $keys = array_keys(array_filter($rows, static fn($row)=>$row['ended'] === $ended));
    return json_encode(array_values(array_intersect($keys, array_keys($targets))));
};
$trailConfigured = (bool)getenv('LARSTIG_DATA_DIR');
$trails = [];
$trailError = '';
if ($trailConfigured) {
    try {
        $trailDb = trailDb();
        $trails = trailTeacherList($trailDb, $teacherId);
    } catch (QuizAiError | PDOException) {
        $trailError = 'Lärstigarna kunde inte läsas in.';
    }
}
// Lärstigens taggar sitter på hyllan, inte i dokumentet, men filtret och
// raderna är desamma som för quiz.
$trailTags = [];
foreach ($trails as $trail) {
    $tags = trailTags($trail);
    $trailTags[$trail['id']] = $tags;
    foreach ($tags as $key => $label) {
        $tagOptions[$key] ??= ['label' => $label, 'count' => 0];
        $tagOptions[$key]['count']++;
    }
}
uasort($tagOptions, fn($a, $b) => ($b['count'] <=> $a['count']) ?: strnatcasecmp($a['label'], $b['label']));
$stateLabels = ['published'=>'Publicerat', 'draft'=>'Utkast', 'changed'=>'Publicerat + utkast', 'archived'=>'Arkiverat'];
$e = 'teacherShellEscape';
$libraryDate = static function (int $timestamp): string {
    $months = [1=>'jan','feb','mars','apr','maj','juni','juli','aug','sep','okt','nov','dec'];
    if (!$timestamp) return '';
    $date = (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Stockholm'));
    return $date->format('j').' '.$months[(int)$date->format('n')];
};
$libraryIcon = static function (bool $trail): string {
    $shape = $trail
        ? '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="6" r="2"/><path d="M8 18h6a3 3 0 0 0 0-6h-4a3 3 0 0 1 0-6h6"/>'
        : '<rect x="5" y="4" width="14" height="16" rx="2"/><path d="m8 9 1 1 2-2m2 1h3m-8 6 1 1 2-2m2 1h3"/>';
    return '<span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 border '.($trail ? 'bg-sky-50 text-sky-700 border-sky-200/80' : 'bg-pine-50 text-pine-700 border-pine-200/80').'"><svg class="studio-icon w-3.5 h-3.5" viewBox="0 0 24 24" aria-hidden="true">'.$shape.'</svg></span>';
};
$renderRecipients = static function (array $recipients, bool $published) use ($e): void {
    if (!$recipients) { echo $published ? 'Inte utdelad' : '–'; return; }
    echo implode(', ', array_map(static fn(array $recipient): string =>
        '<a class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-semibold bg-pine-50 text-pine-800 border border-pine-200 hover:bg-pine-100" href="followup.php?assignment='.rawurlencode((string)$recipient['id']).'" aria-label="Följ upp '.$e($recipient['type'].' '.$recipient['name']).'">'.$e($recipient['name']).'</a>',
        $recipients));
};
$dashboardMessage = $_SESSION['dashboard_message'] ?? ''; unset($_SESSION['dashboard_message']);
$dashboardError = $_SESSION['dashboard_error'] ?? ''; unset($_SESSION['dashboard_error']);
$assignmentReceipt = $_SESSION['dashboard_assignment'] ?? null; unset($_SESSION['dashboard_assignment']);
if ($dashboardMessage) $success = $dashboardMessage;
if ($dashboardError) $error = $dashboardError;
usort($myQuizzes, fn($a, $b) => strcmp($b['created'] ?? '', $a['created'] ?? ''));
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Innehåll</title>
    <link rel="stylesheet" href="../assets/vendor/tailwind-3.4.19.css">
    <script src="../assets/vendor/qrcode-1.0.0.min.js"></script>
    <?= teacherShellStylesheet() ?>
    <link rel="stylesheet" href="../assets/teacher-studio.css?v=<?= filemtime(__DIR__ . '/../assets/teacher-studio.css') ?>">
    <link rel="stylesheet" href="../assets/studio-library-layout.css?v=<?= filemtime(__DIR__ . '/../assets/studio-library-layout.css') ?>">
</head>
<body class="studio-view studio-library min-h-screen flex flex-col text-[13.5px] leading-snug">
<main class="teacher-main-workspace studio-library-frame w-full max-w-6xl mx-auto px-3 sm:px-5 pt-3 pb-8 flex-1">

    <?php studioBar('library', !$trailError); ?>

    <!-- Info-modal: hjälp för att komma igång -->
    <div id="info-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4" onclick="if (event.target === this) toggleInfoModal()">
        <div class="bg-white rounded-xl shadow-xl max-w-lg w-full max-h-[85vh] overflow-y-auto p-6">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-gray-800">Så funkar appen</h2>
                <button type="button" onclick="toggleInfoModal()" class="text-gray-700 hover:text-gray-600 text-2xl leading-none">&times;</button>
            </div>
            <div class="space-y-4 text-sm text-gray-700">
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">📝 Skapa ett quiz</h3>
                    <p>Välj Glosquiz (ord + översättning) eller Faktaquiz (begrepp + beskrivning), skriv en titel och klistra in CSV-data — eller använd 🤖-knappen för AI-hjälp att generera CSV:n åt dig.</p>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">⚙️ Inställningar</h3>
                    <ul class="list-disc list-inside space-y-1">
                        <li><strong>Svarsläge:</strong> Flerval, Skrivsvar, eller Hybrid (flerval först, sedan skrivsvar).</li>
                        <li><strong>Quizläge:</strong> <em>Träning</em> — eleven övar tills alla frågor klarats, får försöka om vid fel. <em>Test</em> — en genomgång utan omtag, med poäng vid slutet.</li>
                        <li><strong>Rätt per fråga:</strong> hur många gånger i rad eleven måste svara rätt på en fråga innan den räknas som klar (gäller i Träning).</li>
                        <li><strong>Omvänd riktning:</strong> efter första rundan körs en till runda åt andra hållet (t.ex. från översättning till ord).</li>
                        <li><strong>Språk:</strong> styr rösten för uppläsning och vilket språk skrivsvar bedöms mot.</li>
                        <li><strong>Stavningsläge:</strong> Generös (tillåter mindre stavfel), Exakt, eller Eleven väljer själv i quizet.</li>
                    </ul>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">🔊 Uppläsning (TTS)</h3>
                    <p>Läser upp meningen och ordet (glosquiz) eller frågan (faktaquiz) på valt språk. Eleven kan stänga av/på ljudet med 🔊/🔇-knappen uppe i quizet.</p>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">📇 Flashcards</h3>
                    <p>Om aktiverat kan eleven bläddra igenom alla glosor som kort (fram/baksida) utan att bli bedömd — bra repetition inför ett test. Avmarkeras automatiskt om du väljer Quizläge "Test", men går att bocka i igen manuellt.</p>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">Dela ut eller dela fritt</h3>
                    <p><strong>Dela ut</strong> lägger quizet i elevernas uppgifter. Under ⋯ hittar du <strong>QR-kod med elevinloggning</strong> för att öppna quizet direkt och spara resultatet på elevkontot. <strong>Dela fritt</strong> låter även gäster spela.</p>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">📊 Statistik</h3>
                    <p>Klicka på 📊-ikonen på raden för att se: antal genomförda quiz, snitträtt i procent, de svåraste frågorna (flest fel) och en lista över de senaste 20 resultaten med namn och poäng. Du kan även rensa alla resultat därifrån.</p>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 mb-1">✏️ Redigera / Radera</h3>
                    <p>Ändra inställningar eller uppdatera CSV-datan via ✏️. Radering ligger i ⋯-menyn på raden, är permanent och tar bort alla sparade elevresultat för det quizet.</p>
                </div>
            </div>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm" role="status"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>


    <!-- Teacher content library -->
    <h1 id="library-title" class="text-xl sm:text-2xl font-bold tracking-tight text-stone-900 mb-2.5">Innehåll</h1>
    <?php if ($trailError): ?><p role="status" class="mb-2 text-sm text-gray-700"><?= $e($trailError) ?></p><?php endif; ?>
    <section class="teacher-module bg-white rounded-xl border border-sand-200 shadow-xs overflow-visible" aria-label="Ditt innehåll">
        <div class="px-3 py-2.5 border-b border-sand-200 bg-sand-50/70 rounded-t-xl flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
            <div class="library-filter-controls">
                <?php if ($myQuizzes || $trails): ?>
                <label for="search-input" class="sr-only"><?= $trailConfigured ? 'Sök innehåll' : 'Sök quiz' ?></label>
                <span class="relative col-span-2 sm:w-52"><?= studioIcon('search','w-3.5 h-3.5 text-stone-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none') ?><input type="search" id="search-input" oninput="filterQuizzes()" placeholder="Sök titel, ämne, tagg" class="w-full pl-8 pr-2.5 py-1 rounded-lg border border-sand-300 bg-white text-xs text-stone-900 placeholder:text-stone-400 focus:border-pine-600 focus:ring-2 focus:ring-pine-600/15 focus:outline-none"></span>
                <div class="min-w-0"><label for="status-select" class="sr-only">Status</label>
                <select id="status-select" onchange="filterQuizzes()" class="w-full px-2.5 py-1 rounded-lg border border-sand-300 bg-white text-xs text-stone-800 focus:border-pine-600 focus:ring-2 focus:ring-pine-600/15 focus:outline-none cursor-pointer">
                    <option value="">Alla statusar</option>
                    <?php foreach ($stateLabels as $key => $label): ?><option value="<?= $key ?>"><?= $e($label) ?></option><?php endforeach; ?>
                </select></div>
                <div class="col-span-2 sm:col-span-1 order-4 min-w-0"><label for="sort-select" class="sr-only">Sortera</label>
                <select id="sort-select" onchange="sortQuizzes()" class="w-full px-2.5 py-1 rounded-lg border border-sand-300 bg-white text-xs text-stone-800 focus:border-pine-600 focus:ring-2 focus:ring-pine-600/15 focus:outline-none cursor-pointer">
                    <option value="updated-desc">Senast ändrade</option>
                    <option value="updated-asc">Tidigast ändrade</option>
                    <option value="created-desc">Nyast först</option>
                    <option value="created-asc">Äldst först</option>
                    <option value="title-asc">Titel A-Ö</option>
                    <option value="title-desc">Titel Ö-A</option>
                    <option value="type">Typ</option>
                    <option value="subject">Ämne</option>
                    <option value="status-asc">Status A–Ö</option>
                    <option value="status-desc">Status Ö–A</option>
                    <option value="recipients-desc">Flest utdelningar</option>
                    <option value="recipients-asc">Minst utdelningar</option>
                </select></div>
                <?php if ($tagOptions): ?>
                <div class="workflow-tag-filter order-3 min-w-0">
                    <label for="tag-select" class="sr-only">Tagg</label>
                    <select id="tag-select" onchange="filterQuizzes()" class="w-full px-2.5 py-1 rounded-lg border border-sand-300 bg-white text-xs text-stone-800 focus:border-pine-600 focus:ring-2 focus:ring-pine-600/15 focus:outline-none cursor-pointer">
                        <option value="">Alla taggar</option>
                        <?php foreach ($tagOptions as $key => $entry): ?>
                            <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($entry['label']) ?> (<?= $entry['count'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!$myQuizzes && !$trails): ?>
            <p class="text-sm text-gray-700">Här visas innehållet du skapar.</p>
        <?php else: ?>
        <form method="post" id="library-bulk" class="library-bulk" hidden aria-label="Åtgärder för markerade rader">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="bulk">
            <div class="library-bulk-row">
                <output id="library-bulk-count" aria-live="polite"></output>
                <span class="library-bulk-buttons">
                    <button type="submit" name="bulk" value="publish" data-bulk-publish>Publicera</button>
                    <button type="button" data-bulk-share>Dela ut</button>
                    <button type="submit" name="bulk" value="unpublish" data-bulk-unpublish>Avpublicera</button>
                    <button type="submit" name="bulk" value="archive" data-bulk-archive>Arkivera</button>
                    <button type="submit" name="bulk" value="restore" data-bulk-restore>Återställ</button>
                    <button type="button" id="library-bulk-tag-toggle" aria-expanded="false" aria-controls="library-bulk-tags" data-bulk-tag>Taggar</button>
                    <button type="submit" name="bulk" value="delete" class="library-bulk-danger" data-bulk-delete>Radera</button>
                    <button type="button" id="library-bulk-clear">Avmarkera</button>
                </span>
            </div>
            <div class="library-bulk-row" id="library-bulk-tags" hidden>
                <label for="library-tag-add">Lägg till</label>
                <input type="text" id="library-tag-add" name="tag_add" maxlength="500" placeholder="t.ex. prov, ht26" autocomplete="off">
                <label for="library-tag-remove">Ta bort</label>
                <input type="text" id="library-tag-remove" name="tag_remove" maxlength="500" placeholder="t.ex. ht25" autocomplete="off">
                <button type="submit" name="bulk" value="tag">Spara taggarna</button>
            </div>
            <p class="library-bulk-note" id="library-bulk-note" hidden></p>
        </form>
        <div class="hidden md:grid library-layout items-center gap-3 px-3.5 py-1.5 text-[11px] font-bold text-stone-500 border-b border-sand-200 bg-sand-50/40">
            <span class="library-column library-column-title"><label class="library-pick-all"><input type="checkbox" id="library-pick-all"><span class="library-pick-all-text">Alla</span></label><button type="button" class="library-sort-heading" data-library-sort="title" data-sort-first="asc">Titel &amp; innehåll</button></span>
            <span class="library-column"><button type="button" class="library-sort-heading" data-library-sort="status" data-sort-first="asc">Status</button></span>
            <span class="library-column"><button type="button" class="library-sort-heading" data-library-sort="recipients" data-sort-first="desc">Utdelad till</button></span>
            <span class="library-column hidden lg:block"><button type="button" class="library-sort-heading" data-library-sort="updated" data-sort-first="desc">Ändrad</button></span>
            <span class="text-right">Åtgärder</span>
        </div>
        <div id="quiz-list" class="striped-list">
            <?php foreach ($myQuizzes as $quiz):
                $storedQuiz=$quiz; $quiz=aiEffectiveQuiz($quiz);
                $type = $quiz['type'] ?? 'glossary';
                $typeBadge = quizTypeRoute($type)['label'];
                $reviewState=aiReviewState($storedQuiz);
                $itemCount = count($quiz['items'] ?? []);
                // Inloggade elever och oinloggade spelare är två olika tal, inte ett.
                $reachedNames = array_values($assignedTo['quiz'][$quiz['id']] ?? []);
                $state = $reviewState === 'pending' ? 'changed' : $reviewState;
                // Repetition kräver rätt typ, publicerat OCH utdelat; säg vilket som fattas.
                $repetitionOn = !empty($quiz['settings']['spaced_repetition']) && in_array($type, ['fact','glossary'], true);
                // Ett arkiverat quiz delas inte ut på nytt, men det eleverna redan har är kvar.
                $liveContent = aiArchived($storedQuiz) ? null
                    : classroomContent(['kind' => 'quiz', 'content_id' => $quiz['id'], 'teacher_id' => $teacherId]);
                $itemWord = $type === 'glossary' ? 'glosor' : 'frågor';
                $subject = htmlspecialchars($quiz['subject'] ?? '');
                $tags = $quizTags[$quiz['id']];
                $created = (int)strtotime($storedQuiz['created'] ?? '');
                $updated = (int)strtotime($storedQuiz['updated'] ?? $storedQuiz['published_at'] ?? '') ?: $created;
                $editUrl = quizTypeRoute($type)['editor'].'?id='.urlencode($quiz['id']);
                $playUrl = '../play/index.php?id=' . urlencode($quiz['id']);
            ?>
            <article class="library-record px-3.5 py-2 hover:bg-sand-50/90 transition-colors md:grid library-layout md:items-center md:gap-3" data-content="quiz:<?= $e($quiz['id']) ?>" data-assigned="<?= $e($shareState($assignedTo['quiz'][$quiz['id']] ?? [], false)) ?>" data-ended="<?= $e($shareState($assignedTo['quiz'][$quiz['id']] ?? [], true)) ?>"
                 data-kind="quiz" data-state="<?= $state ?>" data-status-label="<?= $e($stateLabels[$state]) ?>" data-recipients="<?= count($reachedNames) ?>" data-created="<?= $created ?>" data-updated="<?= $updated ?>"
                 data-title="<?= htmlspecialchars($quiz['title']) ?>"
                 data-type="<?= $e($type) ?>"
                 data-subject="<?= $subject ?>"
                 data-tags="<?= htmlspecialchars(implode(',', array_keys($tags))) ?>">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <label class="library-pick"><input type="checkbox" form="library-bulk" name="picked[]" value="quiz:<?= $e($quiz['id']) ?>:<?= $e(aiRevision($storedQuiz)) ?>" aria-label="Markera <?= $e($quiz['title']) ?>"></label>
                        <?= $libraryIcon(false) ?>
                        <div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                            <h3 class="font-display font-bold text-[13.5px] text-stone-900 leading-tight"><a href="<?= $e($editUrl) ?>"><?= $e($quiz['title']) ?></a></h3>
                            <p class="text-[11.5px] text-stone-500"><?= $e($typeBadge) ?><?= $subject ? ' · '.$subject : '' ?><?= !empty($quiz['grade']) ? ' · '.$e($quiz['grade']) : '' ?> · <?= $itemCount ?> <?= $itemCount === 1 ? ($type === 'glossary' ? 'glosa' : 'fråga') : $itemWord ?></p>
                            </div><div class="flex flex-wrap items-center gap-x-1.5 leading-none mt-0.5">
                            <?php foreach ($tags as $key => $tag): ?>
                                <span class="workflow-item-tag" title="<?= $e($tag) ?>">#<?= $e($tag) ?></span>
                            <?php endforeach; ?>
                        </div></div>
                    </div>
                    <div class="mt-1.5 md:mt-0 pl-9 md:pl-0 min-w-0"><?php libraryStatusBadge($state,$stateLabels[$state]); ?>
                        <?php if ($repetitionOn): ?><span class="block text-[11px] text-stone-500"><?= $reachedNames && $liveContent ? 'Repetition' : ($liveContent ? 'Repetition: inte utdelad' : 'Repetition: inte publicerat') ?></span><?php endif; ?>
                    </div>
                    <div class="library-recipients flex flex-wrap items-center gap-1 pl-9 md:pl-0 text-[11.5px] text-stone-400"><?php $renderRecipients($reachedNames, (bool)$liveContent); ?></div>
                    <time class="hidden lg:block text-[11.5px] text-stone-500"<?= $updated ? ' datetime="'.date('Y-m-d', $updated).'"' : '' ?>><?= $libraryDate($updated) ?: '–' ?></time>
                    <div class="mt-1.5 md:mt-0 library-row-tools">

                        <?php
                        $reviewUrl = 'review.php?id='.rawurlencode($quiz['id']);
                        libraryRowAction($state === 'archived' ? 'Öppna' : 'Redigera','edit',['href'=>$editUrl]);
                        libraryRowAction('Statistik','stats',['href'=>'stats.php?id='.rawurlencode($quiz['id'])]);
                        if ($state !== 'archived') {
                            if ($liveContent) libraryRowAction($reachedNames ? 'Dela igen' : 'Dela','share',['data-share'=>'']);
                            elseif ($reviewState==='draft') libraryRowAction('Publicera','share',['href'=>$reviewUrl.'&share=1']);
                            if ($liveContent && (isset($liveContent['items']) || preg_match('/^[a-f0-9]+$/D',$quiz['id']))) libraryRowAction('QR-kod','qr',['data-qr'=>'../student/?quiz='.rawurlencode($quiz['id'])]);
                        }
                        ?>
                        <details class="relative menu" data-more>
                            <summary class="row-tool icon-only cursor-pointer" aria-label="Fler åtgärder för <?= $e($quiz['title']) ?>">&#8943;</summary>
                            <div class="menu-items absolute right-0 mt-1.5 w-44 p-1 rounded-xl bg-white border border-sand-200 shadow-lg z-30 space-y-0.5">
                            <a href="<?= $e($reviewUrl) ?>"<?= $reviewState !== 'published' ? ' aria-label="Granska och publicera"' : '' ?>>Granska</a>
                            <?php if ($reviewState==='published'): ?>
                            <button type="button" data-library-copy="<?= $e($playUrl) ?>" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Dela fritt: kopiera länk</button>
                            <button type="button" data-qr="<?= $e($playUrl) ?>" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Dela fritt: QR-kod</button>
                            <?php endif; ?>
                            <?php if ($state === 'archived'): ?>
                            <form method="POST"><?= csrfField() ?><input type="hidden" name="quiz_id" value="<?= $e($quiz['id']) ?>">
                                <button type="submit" name="action" value="restore" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Återställ quizet</button>
                            </form>
                            <?php else: ?>
                            <?php if ($reviewState !== 'draft'): ?>
                            <form method="POST" data-confirm="Avpublicera ”<?= $e($quiz['title']) ?>”? Eleverna når det inte längre, men dina resultat och statistik är kvar."><?= csrfField() ?><input type="hidden" name="quiz_id" value="<?= $e($quiz['id']) ?>">
                                <button type="submit" name="action" value="unpublish" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Avpublicera</button>
                            </form>
                            <?php endif; ?>
                            <form method="POST" data-confirm="Arkivera ”<?= $e($quiz['title']) ?>”? Det försvinner ur listan men eleverna kan öppna det under Tidigare."><?= csrfField() ?><input type="hidden" name="quiz_id" value="<?= $e($quiz['id']) ?>">
                                <button type="submit" name="action" value="archive" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Arkivera</button>
                            </form>
                            <?php endif; ?>
                            <form method="POST" onsubmit="return confirm('Radera detta quiz?')">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="quiz_id" value="<?= htmlspecialchars($quiz['id']) ?>">
                                <button type="submit" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-red-100">Radera quizet</button>
                            </form>
                        </div>
                    </details>
                </div>
            </article>
            <?php endforeach; ?>
            <?php foreach ($trails as $trail):
                $document = json_decode($trail['draft'], true);
                $state = trailPublicationState($trail);
                $link = 'larstig.php?library=1&id='.rawurlencode($trail['id']);
                $play = '../play/larstig.php?id='.rawurlencode($trail['id']);
                $created = (int)$trail['created_at'];
                $updated = (int)$trail['updated_at'] ?: $created;
                $recipients = array_values($assignedTo['trail'][$trail['id']] ?? []);
                $trailMeta = array_filter(['Lärstig',$document['theme'] ?? '',$document['audience'] ?? '',count($document['moments'] ?? []).' moment']);
                $tags = $trailTags[$trail['id']];
                // Säger om utkastet är genomgånget som elev, så bulkrutan kan
                // säga vad som publiceras oprovat.
                $reviewed = trailReviewed($trailDb, $trail['id'], $trail['draft_revision']);
            ?>
            <article class="library-record px-3.5 py-2 hover:bg-sand-50/90 transition-colors md:grid library-layout md:items-center md:gap-3" data-content="trail:<?= $e($trail['id']) ?>" data-assigned="<?= $e($shareState($assignedTo['trail'][$trail['id']] ?? [], false)) ?>" data-ended="<?= $e($shareState($assignedTo['trail'][$trail['id']] ?? [], true)) ?>" data-kind="trail" data-state="<?= $state ?>" data-status-label="<?= $e($stateLabels[$state]) ?>" data-recipients="<?= count($recipients) ?>" data-created="<?= $created ?>" data-updated="<?= $updated ?>"
                     data-title="<?= $e($document['title'] ?? '') ?>" data-type="Lärstig" data-subject="<?= $e($document['theme'] ?? '') ?>"
                     data-tags="<?= $e(implode(',', array_keys($tags))) ?>" data-audience="<?= $e($document['audience'] ?? '') ?>"
                     data-reviewed="<?= $reviewed ? '1' : '0' ?>">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <label class="library-pick"><input type="checkbox" form="library-bulk" name="picked[]" value="trail:<?= $e($trail['id']) ?>:<?= $e($trail['draft_revision']) ?>" aria-label="Markera <?= $e($document['title'] ?? '') ?>"></label>
                        <?= $libraryIcon(true) ?>
                        <div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5"><h3 class="font-display font-bold text-[13.5px] text-stone-900 leading-tight"><a href="<?= $e($link) ?>" data-library-link><?= $e($document['title'] ?? '') ?></a></h3>
                        <p class="text-[11.5px] text-stone-500"><?= $e(implode(' · ', $trailMeta)) ?></p></div>
                        <?php if ($tags): ?><div class="flex flex-wrap items-center gap-x-1.5 leading-none mt-0.5">
                            <?php foreach ($tags as $tag): ?>
                                <span class="workflow-item-tag" title="<?= $e($tag) ?>">#<?= $e($tag) ?></span>
                            <?php endforeach; ?>
                        </div><?php endif; ?></div>
                    </div>
                    <div class="mt-1.5 md:mt-0 pl-9 md:pl-0 min-w-0"><?php libraryStatusBadge($state,$stateLabels[$state]); ?></div>
                    <div class="library-recipients flex flex-wrap items-center gap-1 pl-9 md:pl-0 text-[11.5px] text-stone-400"><?php $renderRecipients($recipients, (bool)$trail['published']); ?></div>
                    <time class="hidden lg:block text-[11.5px] text-stone-500"<?= $updated ? ' datetime="'.date('Y-m-d', $updated).'"' : '' ?>><?= $libraryDate($updated) ?: '–' ?></time>
                    <div class="mt-1.5 md:mt-0 library-row-tools">

                        <?php
                        libraryRowAction($state === 'archived' ? 'Öppna' : 'Redigera','edit',['href'=>$link,'data-library-link'=>'']);
                        if ($state !== 'archived') {
                            libraryRowAction('Statistik','stats',['data-trail-stats'=>'']);
                            if ($trail['published']) {
                                libraryRowAction($recipients ? 'Dela igen' : 'Dela','share',['data-share'=>'']);
                                libraryRowAction('QR-kod','qr',['data-qr'=>'../student/?trail='.rawurlencode($trail['id'])]);
                            } else libraryRowAction('Publicera','share',['href'=>$link.'&share=1#trail-publication','data-library-link'=>'']);
                        }
                        ?>
                            <details class="relative menu" data-more>
                                <summary class="row-tool icon-only cursor-pointer" aria-label="Fler åtgärder för <?= $e($document['title'] ?? '') ?>">&#8943;</summary>
                                <div class="menu-items absolute right-0 mt-1.5 w-44 p-1 rounded-xl bg-white border border-sand-200 shadow-lg z-30 space-y-0.5">
                                    <?php if ($state !== 'archived'): ?>
                                    <a href="<?= $e($play.'&preview=1') ?>">Förhandsgranska utkast</a>
                                    <?php if ($trail['published']): ?>
                                    <a href="<?= $e('../student/?trail='.rawurlencode($trail['id'])) ?>">Elevlänk</a>
                                    <button type="button" data-trail-copy="<?= $e('../student/?trail='.rawurlencode($trail['id'])) ?>">Kopiera elevlänk</button>
                                    <form method="POST" data-confirm="Avpublicera ”<?= $e($document['title'] ?? '') ?>”? Eleverna når den inte längre, men en elev som har börjat behåller sin påbörjade version."><?= csrfField() ?><input type="hidden" name="trail_id" value="<?= $e($trail['id']) ?>">
                                        <button type="submit" name="action" value="unpublish" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Avpublicera</button>
                                    </form>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                    <?php teacherTrailDeleteForm($link,$trail,$document['title'],'block w-full text-left text-sm px-2 py-1 rounded hover:bg-red-100',true); ?>
                                </div>
                            </details>
                    </div>
            </article>
            <?php endforeach; ?>
        </div>
        <p id="quiz-no-results" class="py-7 px-4 text-center text-xs text-stone-700" hidden>Inget innehåll matchar de valda filtren.</p>
        <div class="px-3.5 py-2 border-t border-sand-200 bg-sand-50/70 rounded-b-xl flex items-center justify-between gap-3 text-xs text-stone-600"><div>Visar <span id="quiz-count" aria-live="polite"><?= count($myQuizzes) + count($trails) ?></span> av <?= count($myQuizzes) + count($trails) ?> objekt</div>
            <button type="button" id="library-reset" class="px-2.5 py-1 rounded-md text-[11.5px] font-semibold text-pine-700 bg-pine-50 border border-pine-200 hover:bg-pine-100" hidden>Rensa filter</button></div>
        <p id="library-feedback" class="px-3.5 text-xs text-pine-700 empty:hidden" role="status"><?php if ($assignmentReceipt): ?>
            <?php $shared = array_filter($assignmentReceipt, static fn($entry)=>empty($entry['ended']));
                  $stopped = array_filter($assignmentReceipt, static fn($entry)=>!empty($entry['ended'])); ?>
            <?php if ($shared): ?><?= $e('Utdelad till '.implode(', ',array_unique(array_column($shared,'name'))).'.') ?><?php endif; ?>
            <?php if ($stopped): ?><?= $e('Avslutad för '.implode(', ',array_unique(array_column($stopped,'name'))).'. Eleverna hittar den under Tidigare.') ?><?php endif; ?>
            <?php if (count($shared) === 1): $entry = reset($shared); ?>
                <a href="followup.php?assignment=<?= rawurlencode($entry['id']) ?>">Följ upp utdelningen</a>
            <?php elseif ($shared): ?>
                <a href="followup.php">Utdelat och resultat</a>
            <?php endif; ?>
        <?php endif; ?></p>
        <?php endif; ?>
    </section>
</main>

<?php libraryDialogs($targets); ?>

<script>
function sortQuizzes() {
    const list = document.getElementById('quiz-list');
    if (!list) return;
    const rows = [...list.children];
    const val = document.getElementById('sort-select').value;

    const [field, direction] = val.split('-');
    const order = direction === 'desc' ? -1 : 1;
    rows.sort((a, b) => {
        switch (val) {
            case 'updated-desc':
            case 'updated-asc': {
                const left = Number(a.dataset.updated);
                const right = Number(b.dataset.updated);
                return left && right ? order * (left - right) : Number(!left) - Number(!right);
            }
            case 'status-asc':
            case 'status-desc': return order * a.dataset.statusLabel.localeCompare(b.dataset.statusLabel, 'sv');
            case 'recipients-asc':
            case 'recipients-desc': return order * (Number(a.dataset.recipients) - Number(b.dataset.recipients));
            case 'created-desc': return Number(b.dataset.created) - Number(a.dataset.created);
            case 'created-asc': return Number(a.dataset.created) - Number(b.dataset.created);
            case 'title-asc': return a.dataset.title.localeCompare(b.dataset.title, 'sv');
            case 'title-desc': return b.dataset.title.localeCompare(a.dataset.title, 'sv');
            case 'type': return a.dataset.type.localeCompare(b.dataset.type);
            case 'subject': return a.dataset.subject.localeCompare(b.dataset.subject, 'sv');
            default: return 0;
        }
    });
    rows.forEach(row => list.appendChild(row));
    for (const heading of document.querySelectorAll('[data-library-sort]')) {
        const active = field === heading.dataset.librarySort;
        const column = heading.closest('.library-column');
        column.dataset.direction = active ? direction : '';
        const label = heading.textContent;
        heading.setAttribute('aria-label', active ? label + (direction === 'asc' ? ', stigande' : ', fallande') : label);
    }
    updateLibraryUrl();
}

// Bekräftelsetexter med quizets titel ligger i data-confirm, aldrig inline i onsubmit.
// Lärstigens raderingsformulär bekräftar redan i sitt eget onsubmit och hoppas
// över här, så läraren inte får samma fråga två gånger.
for (const form of document.querySelectorAll('form[data-confirm]:not([onsubmit])'))
    form.addEventListener('submit', event => { if (!confirm(form.dataset.confirm)) event.preventDefault(); });

// En öppen rad-meny ska stängas när man klickar någon annanstans.
document.addEventListener('click', function (event) {
    document.querySelectorAll('details[data-more][open]').forEach(function (menu) {
        if (!menu.contains(event.target)) menu.open = false;
    });
});

const libraryKindButtons = [...document.querySelectorAll('.teacher-kind-pills [data-kind]')];
const defaultLibraryKind = '';
let libraryKind = defaultLibraryKind;

function filterQuizzes() {
    const list = document.getElementById('quiz-list');
    if (!list) return;
    const query = document.getElementById('search-input').value.trim().toLocaleLowerCase('sv');
    const status = document.getElementById('status-select').value;
    const tagSelect = document.getElementById('tag-select');
    const pickedTag = libraryKind === 'trail' ? '' : tagSelect?.value || '';
    if (tagSelect) tagSelect.closest('.workflow-tag-filter').hidden = libraryKind === 'trail';
    let visible = 0;
    for (const row of list.children) {
        const haystack = [row.dataset.title, row.dataset.subject, row.dataset.tags, row.dataset.type, row.dataset.audience, row.dataset.kind === 'quiz' ? 'quiz' : 'lärstig'].join(' ').toLocaleLowerCase('sv');
        // Arkiverat är undanlagt: det syns bara när läraren ber om det i statusfiltret.
        row.hidden = (libraryKind && row.dataset.kind !== libraryKind) || (status && row.dataset.state !== status) ||
            (row.dataset.state === 'archived' && status !== 'archived') ||
            !haystack.includes(query) || (pickedTag && !row.dataset.tags.split(',').includes(pickedTag));
        if (!row.hidden) visible++;
    }
    document.getElementById('quiz-count').textContent = visible;
    document.getElementById('quiz-no-results').hidden = visible > 0;
    document.getElementById('library-reset').hidden = !query && !status && libraryKind === defaultLibraryKind && !pickedTag &&
        document.getElementById('sort-select').value === 'updated-desc';
    // Markeringarna står kvar; bara räkningen och knapparna uppdateras.
    window.updateLibrarySelection?.();
    updateLibraryUrl();
}

function updateLibraryUrl() {
    const url = new URL(location.href);
    const values = {
        q: document.getElementById('search-input')?.value.trim(),
        status: document.getElementById('status-select')?.value,
        sort: document.getElementById('sort-select')?.value,
        tag: document.getElementById('tag-select')?.value,
        kind: libraryKind === defaultLibraryKind ? null : (libraryKind || 'all')
    };
    if (values.sort === 'updated-desc') delete values.sort;
    for (const key of ['q','status','sort','tag','kind']) {
        if (values[key]) url.searchParams.set(key, values[key]); else url.searchParams.delete(key);
    }
    if (url.href !== location.href) history.replaceState(history.state, '', url);
    for (const element of document.querySelectorAll('[data-library-link], [data-trail-delete-form]')) {
        const attribute = element instanceof HTMLFormElement ? 'action' : 'href';
        const target = new URL(element.getAttribute(attribute), location.href);
        for (const key of ['q','status','sort','tag','kind']) {
            if (values[key]) target.searchParams.set(key, values[key]); else target.searchParams.delete(key);
        }
        element.setAttribute(attribute, target.href);
    }
}

function selectLibraryKind(kind) {
    libraryKind = kind;
    for (const button of libraryKindButtons) {
        if (kind === button.dataset.kind) button.setAttribute('aria-current', 'page');
        else button.removeAttribute('aria-current');
    }
    filterQuizzes();
}

if (document.getElementById('quiz-list')) {
    const params = new URLSearchParams(location.search);
    const search = document.getElementById('search-input');
    const sort = document.getElementById('sort-select');
    const status = document.getElementById('status-select');
    const tagSelect = document.getElementById('tag-select');
    search.value = params.get('q') || '';
    const wanted = (params.get('tag') || '').toLocaleLowerCase('sv');
    if (tagSelect && [...tagSelect.options].some(option => option.value === wanted)) tagSelect.value = wanted;
    if ([...sort.options].some(option => option.value === params.get('sort'))) sort.value = params.get('sort');
    if ([...status.options].some(option => option.value === params.get('status'))) status.value = params.get('status');
    const kind = params.get('kind') === 'all' ? '' : params.get('kind');
    selectLibraryKind(libraryKindButtons.some(button => button.dataset.kind === kind) ? kind : defaultLibraryKind);
    sortQuizzes();
    for (const heading of document.querySelectorAll('[data-library-sort]')) {
        heading.addEventListener('click', () => {
            const field = heading.dataset.librarySort;
            const selected = sort.value === field + '-asc' || sort.value === field + '-desc';
            const direction = selected ? (sort.value.endsWith('-asc') ? 'desc' : 'asc') : heading.dataset.sortFirst;
            sort.value = field + '-' + direction;
            sortQuizzes();
        });
    }
    for (const button of libraryKindButtons) button.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        selectLibraryKind(button.dataset.kind);
    });
    document.getElementById('library-reset').addEventListener('click', () => {
        search.value = '';
        status.value = '';
        sort.value = 'updated-desc';
        if (tagSelect) tagSelect.value = '';
        selectLibraryKind(defaultLibraryKind);
        sortQuizzes();
        search.focus();
    });
}

// Markering av flera rader. Valen sitter i raderna, inte i filtret, så de
// står kvar när läraren söker eller byter status. Rader som filtret döljer
// räknas separat och nämns i bekräftelsen, så ingen raderar i blindo.
const libraryBulkForm = document.getElementById('library-bulk');
if (libraryBulkForm) {
    const picks = () => [...document.querySelectorAll('#quiz-list input[name="picked[]"]')];
    const pickAll = document.getElementById('library-pick-all');
    const count = document.getElementById('library-bulk-count');
    const note = document.getElementById('library-bulk-note');
    const tagRow = document.getElementById('library-bulk-tags');
    const tagToggle = document.getElementById('library-bulk-tag-toggle');
    const word = (n, one, many) => n + ' ' + (n === 1 ? one : many);

    const chosen = () => picks().filter(box => box.checked).map(box => ({box, row: box.closest('.library-record')}));
    // Utdelning skriver inget förrän rutan skickas, så den öppnas här i sidan.
    // Ångrar läraren sig står markeringen kvar.
    const shareButton = libraryBulkForm.querySelector('[data-bulk-share]');
    shareButton.addEventListener('click', () => window.teacherShareOpen?.(
        chosen().map(entry => entry.box.value.split(':').slice(0, 2).join(':')), shareButton));
    const visibleBoxes = () => picks().filter(box => !box.closest('.library-record').hidden);

    window.updateLibrarySelection = function () {
        const selected = chosen();
        const hidden = selected.filter(entry => entry.row.hidden).length;
        const states = selected.map(entry => entry.row.dataset.state);
        const shelved = states.filter(state => state === 'archived').length;
        const taggable = selected.filter(entry => entry.row.dataset.state !== 'archived').length;
        libraryBulkForm.hidden = selected.length === 0;
        count.textContent = word(selected.length, 'markerad', 'markerade');
        note.hidden = hidden === 0;
        note.textContent = hidden ? hidden + ' av dem döljs av filtret just nu.' : '';
        // Varje knapp tänds av det markeringen faktiskt kan göra.
        libraryBulkForm.querySelector('[data-bulk-archive]').disabled = shelved === selected.length;
        libraryBulkForm.querySelector('[data-bulk-restore]').disabled = shelved === 0;
        libraryBulkForm.querySelector('[data-bulk-tag]').disabled = taggable === 0;
        libraryBulkForm.querySelector('[data-bulk-publish]').disabled = !states.some(state => state === 'draft' || state === 'changed');
        libraryBulkForm.querySelector('[data-bulk-unpublish]').disabled = !states.some(state => state === 'published' || state === 'changed');
        // Utdelning når bara publicerat innehåll, och quiz och lärstigar
        // delas var för sig: de har inte samma mottagare.
        const kinds = new Set(selected.map(entry => entry.box.value.split(':')[0]));
        shareButton.disabled = selected.length === 0 || kinds.size > 1 ||
            !states.every(state => state === 'published' || state === 'changed');
        const boxes = visibleBoxes();
        pickAll.checked = boxes.length > 0 && boxes.every(box => box.checked);
        pickAll.indeterminate = !pickAll.checked && boxes.some(box => box.checked);
        // Rutan gäller det listan visar just nu, så den säger hur många det är.
        pickAll.disabled = boxes.length === 0;
        pickAll.setAttribute('aria-label', 'Markera alla ' + word(boxes.length, 'rad som visas', 'rader som visas'));
        pickAll.title = pickAll.getAttribute('aria-label');
        if (taggable === 0 && !tagRow.hidden) {
            tagRow.hidden = true;
            tagToggle.setAttribute('aria-expanded', 'false');
        }
    };

    for (const box of picks()) box.addEventListener('change', updateLibrarySelection);
    pickAll.addEventListener('change', () => {
        for (const box of visibleBoxes()) box.checked = pickAll.checked;
        updateLibrarySelection();
    });
    document.getElementById('library-bulk-clear').addEventListener('click', () => {
        for (const box of picks()) box.checked = false;
        updateLibrarySelection();
    });
    // Enter i ett taggfält ska spara taggarna, inte publicera: utan detta
    // skickar webbläsaren formuläret via dess första knapp, som är Publicera.
    for (const field of [document.getElementById('library-tag-add'), document.getElementById('library-tag-remove')]) {
        field.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            libraryBulkForm.requestSubmit(tagRow.querySelector('[value=tag]'));
        });
    }
    tagToggle.addEventListener('click', () => {
        tagRow.hidden = !tagRow.hidden;
        tagToggle.setAttribute('aria-expanded', String(!tagRow.hidden));
        if (!tagRow.hidden) document.getElementById('library-tag-add').focus();
    });

    libraryBulkForm.addEventListener('submit', event => {
        const action = event.submitter?.value;
        const selected = chosen();
        if (!selected.length) { event.preventDefault(); return; }
        const hidden = selected.filter(entry => entry.row.hidden).length;
        const titles = selected.slice(0, 6).map(entry => '· ' + entry.row.dataset.title).join('\n');
        const more = selected.length > 6 ? '\n· … och ' + (selected.length - 6) + ' till' : '';
        const extra = hidden ? '\n\n' + word(hidden, 'rad', 'rader') + ' döljs av filtret just nu.' : '';
        if (action === 'delete') {
            if (!confirm('Radera ' + word(selected.length, 'markerad rad', 'markerade rader') + ' permanent?\n\n' + titles + more +
                '\n\nSparade elevresultat för quizen försvinner. Lärstigar som elever har börjat på kan inte raderas — arkivera dem i stället.' + extra)) event.preventDefault();
        } else if (action === 'archive') {
            if (!confirm('Arkivera ' + word(selected.length, 'markerad rad', 'markerade rader') + '? De försvinner ur listan men eleverna når det de redan har, under Tidigare.' + extra)) event.preventDefault();
        } else if (action === 'unpublish') {
            if (!confirm('Avpublicera ' + word(selected.length, 'markerad rad', 'markerade rader') + '? Eleverna når innehållet inte längre.\n\n' + titles + more +
                '\n\nEn elev som börjat på en lärstig behåller sin påbörjade version. Dina resultat och din statistik är kvar.' + extra)) event.preventDefault();
        } else if (action === 'publish') {
            // Säg rakt ut vad som hoppas över: granskningssidan, och för
            // "Publicerat + utkast" att de väntande ändringarna går live.
            const pending = selected.filter(entry => entry.row.dataset.state === 'changed').length;
            const staged = pending ? '\n\n' + word(pending, 'rad har', 'rader har') + ' väntande ändringar som går ut till eleverna direkt.' : '';
            const untried = selected.filter(entry => entry.row.dataset.kind === 'trail' && entry.row.dataset.reviewed === '0').length;
            const unseen = untried ? '\n\n' + word(untried, 'lärstig är', 'lärstigar är') + ' inte genomgången som elev och publiceras ändå.' : '';
            if (!confirm('Publicera ' + word(selected.length, 'markerad rad', 'markerade rader') + ' utan att öppna granskningssidan?\n\n' + titles + more + staged + unseen + extra)) event.preventDefault();
        }
    });

    updateLibrarySelection();
}

for (const button of document.querySelectorAll('[data-trail-copy],[data-library-copy]')) {
    button.addEventListener('click', async () => {
        const feedback = document.getElementById('library-feedback');
        try {
            await navigator.clipboard.writeText(new URL(button.dataset.trailCopy ?? button.dataset.libraryCopy, location.href).href);
            feedback.textContent = 'Elevlänken är kopierad.';
        } catch {
            feedback.textContent = 'Elevlänken kunde inte kopieras. Öppna Elevlänk för att kopiera adressen.';
        }
    });
}

function toggleInfoModal() {
    document.getElementById('info-modal').classList.toggle('hidden');
}
</script>
<script src="../engine/teacher-share-dialog.js?v=<?= filemtime(__DIR__.'/../engine/teacher-share-dialog.js') ?>" defer></script>
<script src="../engine/teacher-library-actions.js?v=<?= filemtime(__DIR__.'/../engine/teacher-library-actions.js') ?>" defer></script>
</body>
</html>
