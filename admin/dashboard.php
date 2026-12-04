<?php
// The teacher's quiz and learning trail library.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai/quiz-service.php';
require_once __DIR__ . '/../includes/teacher-shell.php';
require_once __DIR__ . '/../includes/classroom-admin.php';
require_once __DIR__ . '/../includes/quiz-tags.php';
require_once __DIR__ . '/../includes/larstig.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }

$teacherId = getCurrentTeacherID();
$error = '';
$success = '';


// --- Dela ut till klass eller grupp ---
// Samma handling som i Klasser, via classroomAdminAction(), sa reglerna om
// agarskap, publicering och dubbletter bara finns pa ett stalle.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    requireValidCsrf();
    try {
        $receipt = null;
        classroomAdminAction($teacherId, $_POST, [], $receipt);
        $_SESSION['dashboard_assignment'] = $receipt;
    } catch (DomainException $e) { $_SESSION['dashboard_error'] = $e->getMessage(); }
    catch (RuntimeException $e) { $_SESSION['dashboard_error'] = 'Utdelningen kunde inte sparas. Försök igen.'; }
    $view = array_filter(array_intersect_key($_GET, array_flip(['q','sort','tag','kind','status'])), 'is_string');
    header('Location: dashboard.php'.($view ? '?'.http_build_query($view) : '')); exit;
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
uasort($tagOptions, fn($a, $b) => ($b['count'] <=> $a['count']) ?: strnatcasecmp($a['label'], $b['label']));

$classroom = classroomRead();
$targets = [];
foreach ($classroom['classes'] ?? [] as $cid => $c) if ($c['teacher_id'] === $teacherId) $targets['classes:'.$cid] = $c['name'];
foreach ($classroom['groups'] ?? [] as $gid => $g) if ($g['teacher_id'] === $teacherId) $targets['groups:'.$gid] = 'Grupp: '.$g['name'];
$assignedTo = [];
foreach ($classroom['assignments'] ?? [] as $assignmentId => $a) {
    if ($a['teacher_id'] !== $teacherId || !in_array($a['kind'], ['quiz','trail'], true)) continue;
    $target = $classroom[$a['target_type']][$a['target_id']] ?? null;
    if (($target['teacher_id'] ?? null) !== $teacherId) continue;
    $assignedTo[$a['kind']][$a['content_id']][$a['target_type'].':'.$a['target_id']] = [
        'id'=>$assignmentId, 'name'=>$target['name'], 'type'=>$a['target_type'] === 'groups' ? 'Grupp' : 'Klass',
    ];
}
$trailConfigured = (bool)getenv('LARSTIG_DATA_DIR');
$trails = [];
$trailError = '';
if ($trailConfigured) {
    try {
        $trails = trailTeacherList(trailDb(), $teacherId);
    } catch (QuizAiError | PDOException) {
        $trailError = 'Lärstigarna kunde inte läsas in.';
    }
}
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
    return '<span class="library-icon'.($trail ? ' library-icon-trail' : '').'"><svg viewBox="0 0 24 24" aria-hidden="true">'.$shape.'</svg></span>';
};
$renderRecipients = static function (array $recipients, bool $published) use ($e): void {
    if (!$recipients) { echo $published ? 'Inte utdelad' : '–'; return; }
    echo implode(', ', array_map(static fn(array $recipient): string =>
        '<a href="followup.php?assignment='.rawurlencode((string)$recipient['id']).'" aria-label="Följ upp '.$e($recipient['type'].' '.$recipient['name']).'">'.$e($recipient['name']).'</a>',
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
    <link rel="stylesheet" href="../engine/themes.css">
    <link rel="stylesheet" href="../assets/teacher-shell.css?v=<?= filemtime(__DIR__ . '/../assets/teacher-shell.css') ?>">
    <link rel="stylesheet" href="../assets/teacher-library.css?v=<?= filemtime(__DIR__ . '/../assets/teacher-library.css') ?>">
    <style>
        @media print {
            body.print-quiz-qr { background: white; }
            body.print-quiz-qr > .teacher-page, .print-quiz-qr .qr-modal-actions { display: none; }
            .print-quiz-qr #qr-modal { position: static; background: white; }
            .print-quiz-qr #qr-modal > div { box-shadow: none; }
            .print-quiz-qr #qr-modal-code { padding: 24px; }
        }
    </style>
</head>
<body class="teacher-workflow teacher-content-design min-h-screen">
<div class="teacher-page">

    <?php teacherShell('innehall','Innehåll'); ?>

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
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>


    <!-- Teacher content library -->
    <div class="library-heading">
        <h2 id="library-title">Ditt innehåll</h2>
        <?php if ($trailConfigured): ?>
        <details class="library-create relative" data-more>
            <summary class="workflow-primary">+ Skapa nytt</summary>
            <div class="library-menu">
                <a href="create.php">Nytt quiz</a>
                <?php if (!$trailError): ?><a href="larstig.php?new=1&amp;library=1#trail-editor-form" data-library-link>Ny lärstig</a><?php endif; ?>
            </div>
        </details>
        <?php else: ?><a href="create.php" class="workflow-primary">Skapa quiz</a><?php endif; ?>
    </div>
    <?php if ($trailError): ?><p role="status" class="mb-2 text-sm text-gray-700"><?= $e($trailError) ?></p><?php endif; ?>
    <section class="workflow-panel teacher-library" aria-labelledby="library-title">
        <div class="library-toolbar">
            <?php if ($trailConfigured): ?>
            <div class="library-types" role="group" aria-label="Innehållstyp">
                <button type="button" data-kind="" aria-pressed="true">Alla</button>
                <button type="button" data-kind="quiz" aria-pressed="false">Quiz</button>
                <button type="button" data-kind="trail" aria-pressed="false">Lärstigar</button>
            </div>
            <?php endif; ?>
            <div class="library-filters">
                <?php if ($myQuizzes || $trails): ?>
                <label for="search-input" class="content-visually-hidden"><?= $trailConfigured ? 'Sök innehåll' : 'Sök quiz' ?></label>
                <input type="search" id="search-input" oninput="filterQuizzes()" placeholder="Sök titel, ämne eller etikett" class="workflow-search">
                <label for="status-select" class="content-visually-hidden">Status</label>
                <select id="status-select" onchange="filterQuizzes()">
                    <option value="">Alla statusar</option>
                    <?php foreach ($stateLabels as $key => $label): ?><option value="<?= $key ?>"><?= $e($label) ?></option><?php endforeach; ?>
                </select>
                <label for="sort-select" class="content-visually-hidden">Sortera</label>
                <select id="sort-select" onchange="sortQuizzes()" class="text-sm px-2 py-1 border border-gray-500 rounded">
                    <option value="updated-desc">Senast ändrade</option>
                    <option value="created-desc">Nyast först</option>
                    <option value="created-asc">Äldst först</option>
                    <option value="title-asc">Titel A-Ö</option>
                    <option value="title-desc">Titel Ö-A</option>
                    <option value="type">Typ</option>
                    <option value="subject">Ämne</option>
                </select>
                <?php if ($tagOptions): ?>
                <div class="workflow-tag-filter">
                    <label for="tag-select" class="workflow-muted">Tagg</label>
                    <select id="tag-select" onchange="filterQuizzes()">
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
        <div class="library-grid library-columns" aria-hidden="true"><span>Titel</span><span>Status</span><span>Utdelad till</span><span class="library-date">Ändrad</span><span></span></div>
        <div id="quiz-list">
            <?php foreach ($myQuizzes as $quiz):
                $storedQuiz=$quiz; $quiz=aiEffectiveQuiz($quiz);
                $type = $quiz['type'] ?? 'glossary';
                $typeBadge = quizTypeRoute($type)['label'];
                $reviewState=aiReviewState($storedQuiz);
                $itemCount = count($quiz['items'] ?? []);
                $resultCount = count($quiz['results'] ?? []);
                // Inloggade elever och oinloggade spelare är två olika tal, inte ett.
                $pupilResults = count(array_filter($quiz['results'] ?? [], fn($r) => !empty($r['student_id'])));
                $guestResults = $resultCount - $pupilResults;
                $reachedNames = array_values($assignedTo['quiz'][$quiz['id']] ?? []);
                $state = $reviewState === 'pending' ? 'changed' : $reviewState;
                // Repetition kräver rätt typ, publicerat OCH utdelat; säg vilket som fattas.
                $repetitionOn = !empty($quiz['settings']['spaced_repetition']) && in_array($type, ['fact','glossary'], true);
                $liveContent = classroomContent(['kind' => 'quiz', 'content_id' => $quiz['id'], 'teacher_id' => $teacherId]);
                $canAssign = $liveContent && $targets;
                $itemWord = $type === 'glossary' ? 'glosor' : 'frågor';
                $subject = htmlspecialchars($quiz['subject'] ?? '');
                $tags = $quizTags[$quiz['id']];
                $created = (int)strtotime($storedQuiz['created'] ?? '');
                $updated = (int)strtotime($storedQuiz['updated'] ?? $storedQuiz['published_at'] ?? '') ?: $created;
                $editUrl = quizTypeRoute($type)['editor'].'?id='.urlencode($quiz['id']);
                $playUrl = '../play/index.php?id=' . urlencode($quiz['id']);
            ?>
            <article class="workflow-item"
                 data-kind="quiz" data-state="<?= $state ?>" data-created="<?= $created ?>" data-updated="<?= $updated ?>"
                 data-title="<?= htmlspecialchars($quiz['title']) ?>"
                 data-type="<?= $e($type) ?>"
                 data-subject="<?= $subject ?>"
                 data-tags="<?= htmlspecialchars(implode(',', array_keys($tags))) ?>">
                <div class="library-grid quiz-row">
                    <div class="library-entry">
                        <?= $libraryIcon(false) ?>
                        <div>
                            <h3 class="library-name"><a href="<?= $e($editUrl) ?>"><?= $e($quiz['title']) ?></a></h3>
                            <p class="library-meta"><?= $e($typeBadge) ?><?= $subject ? ' · '.$subject : '' ?><?= !empty($quiz['grade']) ? ' · '.$e($quiz['grade']) : '' ?> · <?= $itemCount ?> <?= $itemCount === 1 ? ($type === 'glossary' ? 'glosa' : 'fråga') : $itemWord ?></p>
                            <?php foreach ($tags as $key => $tag): ?>
                                <span class="workflow-badge workflow-item-tag" data-tone="<?= crc32((string)$key) & 7 ?>" title="<?= $e($tag) ?>"><?= $e($tag) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="library-state"><span class="library-badge" data-state="<?= $state ?>"><?= $stateLabels[$state] ?></span>
                        <?php if ($repetitionOn): ?><span class="library-meta"><?= $reachedNames && $liveContent ? 'Repetition' : ($liveContent ? 'Repetition: inte utdelad' : 'Repetition: inte publicerat') ?></span><?php endif; ?>
                    </div>
                    <div class="library-recipients"><?php $renderRecipients($reachedNames, (bool)$liveContent); ?></div>
                    <time class="library-date"<?= $updated ? ' datetime="'.date('Y-m-d', $updated).'"' : '' ?>><?= $libraryDate($updated) ?: '–' ?></time>
                    <div class="library-actions">
                        <a href="<?= $e($editUrl) ?>" class="quiz-card-secondary">Redigera</a>
                        <details class="relative" data-more>
                            <summary class="library-more" aria-label="Fler åtgärder för <?= $e($quiz['title']) ?>">&#8943;</summary>
                            <div class="library-menu">
                            <a href="review.php?id=<?= urlencode($quiz['id']) ?>"<?= $reviewState !== 'published' ? ' aria-label="Granska och publicera"' : '' ?>>Granska</a>
                            <?php if ($canAssign): ?>
                            <button type="button" data-assign="<?= $e($quiz['id']) ?>" aria-expanded="false" aria-controls="assign-<?= $e($quiz['id']) ?>">Dela ut</button>
                            <?php elseif ($liveContent): ?>
                            <p class="library-menu-note">Skapa en klass i <a href="classes.php">Klasser</a> för att kunna dela ut quizet.</p>
                            <?php else: ?>
                            <p class="library-menu-note">Publicera quizet för att kunna dela ut det till en klass.</p>
                            <?php endif; ?>
                            <a href="stats.php?id=<?= urlencode($quiz['id']) ?>">Statistik · <?= $pupilResults ?> elevsvar<?= $guestResults ? ' · '.$guestResults.' oinloggade' : '' ?></a>
                            <?php if (isset($liveContent['items'])): ?>
                            <button type="button" data-quiz-qr="../student/?quiz=<?= rawurlencode($quiz['id']) ?>" data-quiz-title="<?= htmlspecialchars($storedQuiz['title'], ENT_QUOTES) ?>" onclick="showQrCode(this.dataset.quizQr, this.dataset.quizTitle, true)" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">QR-kod med elevinloggning</button>
                            <?php endif; ?>
                            <?php if ($reviewState==='published'): ?>
                            <button onclick="copyLink('<?= htmlspecialchars($playUrl) ?>')" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Dela fritt: kopiera länk</button>
                            <button type="button" data-play-url="<?= htmlspecialchars($playUrl) ?>" data-quiz-title="<?= htmlspecialchars($quiz['title'], ENT_QUOTES) ?>" onclick="showQrCode(this.dataset.playUrl, this.dataset.quizTitle)" class="block w-full text-left text-sm px-2 py-1 rounded hover:bg-gray-100">Dela fritt: QR-kod</button>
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
            </div>
            <?php if (($assignmentReceipt['content_id'] ?? null) === $quiz['id']): ?>
            <div class="workflow-receipt" role="status">
                <span>Utdelad till <?= $assignmentReceipt['target_type'] === 'groups' ? 'gruppen ' : '' ?><?= htmlspecialchars($assignmentReceipt['recipient']) ?>.</span>
                <a href="followup.php?assignment=<?= urlencode($assignmentReceipt['id']) ?>">Följ upp utdelningen</a>
            </div>
            <?php endif; ?>
            <?php if ($canAssign): ?>
            <form method="POST" id="assign-<?= htmlspecialchars($quiz['id']) ?>" data-assign-panel hidden class="workflow-assign">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="assign">
                <input type="hidden" name="content" value="quiz:<?= htmlspecialchars($quiz['id']) ?>">
                <label for="target-<?= htmlspecialchars($quiz['id']) ?>">Mottagare för <?= htmlspecialchars($quiz['title']) ?></label>
                <div class="workflow-assign-controls">
                <select id="target-<?= htmlspecialchars($quiz['id']) ?>" name="target" required class="px-2 py-1 border border-gray-500 rounded text-sm">
                    <option value="">Välj klass eller grupp</option>
                    <?php foreach ($targets as $value => $label): ?><option value="<?= htmlspecialchars($value) ?>"><?= htmlspecialchars($label) ?></option><?php endforeach; ?>
                </select>
                <button type="submit" class="workflow-primary">Dela ut</button>
                <button type="button" data-assign-cancel class="workflow-link">Avbryt</button>
                </div>
                <?php if ($repetitionOn && !$reachedNames): ?><p class="mt-1 text-xs text-gray-700">Repetitionen börjar samla kort när klassens elever övat på quizet.</p><?php endif; ?>
            </form>
            <?php endif; ?>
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
            ?>
            <article class="workflow-item" data-kind="trail" data-state="<?= $state ?>" data-created="<?= $created ?>" data-updated="<?= $updated ?>"
                     data-title="<?= $e($document['title'] ?? '') ?>" data-type="Lärstig" data-subject="<?= $e($document['theme'] ?? '') ?>"
                     data-tags="" data-audience="<?= $e($document['audience'] ?? '') ?>">
                <div class="library-grid quiz-row">
                    <div class="library-entry">
                        <?= $libraryIcon(true) ?>
                        <div><h3 class="library-name"><a href="<?= $e($link) ?>" data-library-link><?= $e($document['title'] ?? '') ?></a></h3>
                        <p class="library-meta"><?= $e(implode(' · ', $trailMeta)) ?></p></div>
                    </div>
                    <div class="library-state"><span class="library-badge" data-state="<?= $state ?>"><?= $stateLabels[$state] ?></span></div>
                    <div class="library-recipients"><?php $renderRecipients($recipients, (bool)$trail['published']); ?></div>
                    <time class="library-date"<?= $updated ? ' datetime="'.date('Y-m-d', $updated).'"' : '' ?>><?= $libraryDate($updated) ?: '–' ?></time>
                    <div class="library-actions">
                        <a href="<?= $e($link) ?>" class="quiz-card-secondary" data-library-link><?= $state === 'archived' ? 'Öppna' : 'Redigera' ?></a>
                        <?php if ($state !== 'archived'): ?>
                        <details class="relative" data-more>
                            <summary class="library-more" aria-label="Fler åtgärder för <?= $e($document['title'] ?? '') ?>">&#8943;</summary>
                            <div class="library-menu">
                                <a href="<?= $e($play.'&preview=1') ?>">Förhandsgranska utkast</a>
                                <?php if ($trail['published']): ?>
                                <a href="<?= $e($link) ?>#trail-assignment" data-library-link>Dela ut</a>
                                <a href="<?= $e($play) ?>">Elevlänk</a>
                                <button type="button" data-trail-copy="<?= $e($play) ?>">Kopiera elevlänk</button>
                                <?php endif; ?>
                            </div>
                        </details>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <p id="quiz-no-results" class="workflow-muted" hidden>Inget innehåll matchar de valda filtren.</p>
        <div class="library-footer"><span id="quiz-count" aria-live="polite"><?= count($myQuizzes) + count($trails) ?></span> objekt
            <button type="button" id="library-reset" class="workflow-link" hidden>Rensa filter</button></div>
        <p id="library-feedback" class="workflow-muted" role="status"></p>
        <?php endif; ?>
    </section>
    <div class="workflow-toolbar workflow-footer">
        <button type="button" onclick="toggleInfoModal()" class="workflow-link">Så funkar appen</button>
        <a href="ai.php" class="inline-block px-4 py-2 rounded-lg bg-white border border-blue-200 text-blue-700 hover:bg-blue-50 font-medium text-sm">ai-api</a>
    </div>
</div>

<!-- QR-kod modal -->
<div id="qr-modal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50" onclick="if(event.target===this) closeQrModal()">
    <div class="bg-white rounded-xl shadow-lg p-6 max-w-sm w-full mx-4 text-center">
        <h3 id="qr-modal-title" class="text-lg font-bold text-gray-800 mb-3"></h3>
        <p id="qr-modal-instructions" class="text-sm text-gray-700 mb-3" hidden>Skanna med kameran. Logga in om du blir ombedd.</p>
        <div id="qr-modal-code" class="flex justify-center mb-3"></div>
        <p id="qr-modal-url" class="text-xs text-gray-700 break-all mb-4"></p>
        <div class="qr-modal-actions flex gap-2 justify-center">
            <a id="qr-modal-download" download="quiz-qr.png" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1.5 rounded text-sm">
                Ladda ner
            </a>
            <button type="button" onclick="printQuizQr()" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-3 py-1.5 rounded text-sm">Skriv ut</button>
            <button onclick="closeQrModal()" class="bg-gray-300 hover:bg-gray-400 text-gray-800 px-3 py-1.5 rounded text-sm">
                Stäng
            </button>
        </div>
    </div>
</div>

<script>
function copyLink(path) {
    const url = new URL(path, window.location.href).href;
    navigator.clipboard.writeText(url).then(() => alert('Länk kopierad!'));
}

function showQrCode(path, title, requiresLogin = false) {
    const url = new URL(path, window.location.href).href;
    const container = document.getElementById('qr-modal-code');
    container.innerHTML = '';
    new QRCode(container, {
        text: url,
        width: 220,
        height: 220
    });
    document.getElementById('qr-modal-title').textContent = title || 'QR-kod';
    document.getElementById('qr-modal-instructions').hidden = !requiresLogin;
    document.getElementById('qr-modal-url').textContent = url;
    document.getElementById('qr-modal').classList.remove('hidden');
    document.getElementById('qr-modal').classList.add('flex');

    setTimeout(() => {
        const canvas = container.querySelector('canvas');
        const downloadLink = document.getElementById('qr-modal-download');
        downloadLink.download = (title || 'Quiz').replace(/[\\/:*?"<>|]/g, '-') + (requiresLogin ? ' - elevinloggning' : '') + '.png';
        if (canvas) {
            const margin = 24;
            const printable = document.createElement('canvas');
            printable.width = canvas.width + 2 * margin;
            printable.height = canvas.height + 2 * margin;
            const context = printable.getContext('2d');
            context.fillStyle = '#fff';
            context.fillRect(0, 0, printable.width, printable.height);
            context.drawImage(canvas, margin, margin);
            downloadLink.href = printable.toDataURL('image/png');
        } else {
            const img = container.querySelector('img');
            downloadLink.href = img ? img.src : '#';
        }
    }, 50);
}

function printQuizQr() {
    document.body.classList.add('print-quiz-qr');
    window.addEventListener('afterprint', () => document.body.classList.remove('print-quiz-qr'), {once:true});
    window.print();
}

function closeQrModal() {
    document.getElementById('qr-modal').classList.add('hidden');
    document.getElementById('qr-modal').classList.remove('flex');
}

function sortQuizzes() {
    const list = document.getElementById('quiz-list');
    if (!list) return;
    const rows = [...list.children];
    const val = document.getElementById('sort-select').value;

    rows.sort((a, b) => {
        switch (val) {
            case 'updated-desc': return Number(b.dataset.updated) - Number(a.dataset.updated);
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
    updateLibraryUrl();
}

function setAssignmentPanel(item, open) {
    item.querySelector('[data-assign-panel]').hidden = !open;
    item.querySelector('[data-assign]').setAttribute('aria-expanded', String(open));
}

document.querySelectorAll('[data-assign]').forEach(button => {
    const item = button.closest('.workflow-item');
    const panel = item.querySelector('[data-assign-panel]');
    button.addEventListener('click', () => {
        const open = panel.hidden;
        document.querySelectorAll('[data-assign-panel]:not([hidden])').forEach(other => {
            if (other !== panel) setAssignmentPanel(other.closest('.workflow-item'), false);
        });
        setAssignmentPanel(item, open);
        button.closest('details').open = false;
        if (open) panel.querySelector('select').focus();
        else button.closest('details').querySelector('summary').focus();
    });
    panel.querySelector('[data-assign-cancel]').addEventListener('click', () => {
        setAssignmentPanel(item, false);
        button.closest('details').querySelector('summary').focus();
    });
});
// En öppen rad-meny ska stängas när man klickar någon annanstans.
document.addEventListener('click', function (event) {
    document.querySelectorAll('details[data-more][open]').forEach(function (menu) {
        if (!menu.contains(event.target)) menu.open = false;
    });
});

const libraryKindButtons = [...document.querySelectorAll('.library-types [data-kind]')];
let libraryKind = '';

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
        row.hidden = (libraryKind && row.dataset.kind !== libraryKind) || (status && row.dataset.state !== status) ||
            !haystack.includes(query) || (pickedTag && !row.dataset.tags.split(',').includes(pickedTag));
        if (!row.hidden) visible++;
    }
    document.getElementById('quiz-count').textContent = visible;
    document.getElementById('quiz-no-results').hidden = visible > 0;
    document.getElementById('library-reset').hidden = !query && !status && !libraryKind && !pickedTag &&
        document.getElementById('sort-select').value === 'updated-desc';
    updateLibraryUrl();
}

function updateLibraryUrl() {
    const url = new URL(location.href);
    const values = {
        q: document.getElementById('search-input')?.value.trim(),
        status: document.getElementById('status-select')?.value,
        sort: document.getElementById('sort-select')?.value,
        tag: document.getElementById('tag-select')?.value,
        kind: libraryKind
    };
    if (values.sort === 'updated-desc') delete values.sort;
    for (const key of ['q','status','sort','tag','kind']) {
        if (values[key]) url.searchParams.set(key, values[key]); else url.searchParams.delete(key);
    }
    if (url.href !== location.href) history.replaceState(history.state, '', url);
    for (const link of document.querySelectorAll('[data-library-link]')) {
        const target = new URL(link.href);
        for (const key of ['q','status','sort','tag','kind']) {
            if (values[key]) target.searchParams.set(key, values[key]); else target.searchParams.delete(key);
        }
        link.href = target.href;
    }
}

function selectLibraryKind(kind) {
    libraryKind = kind;
    for (const button of libraryKindButtons) button.setAttribute('aria-pressed', String(kind === button.dataset.kind));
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
    const kind = params.get('kind') || '';
    selectLibraryKind(libraryKindButtons.some(button => button.dataset.kind === kind) ? kind : '');
    sortQuizzes();
    for (const button of libraryKindButtons) button.addEventListener('click', () => selectLibraryKind(button.dataset.kind));
    document.getElementById('library-reset').addEventListener('click', () => {
        search.value = '';
        status.value = '';
        sort.value = 'updated-desc';
        if (tagSelect) tagSelect.value = '';
        selectLibraryKind('');
        sortQuizzes();
        search.focus();
    });
}

for (const button of document.querySelectorAll('[data-trail-copy]')) {
    button.addEventListener('click', async () => {
        const feedback = document.getElementById('library-feedback');
        try {
            await navigator.clipboard.writeText(new URL(button.dataset.trailCopy, location.href).href);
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
</body>
</html>
