<?php
// admin/edit.php — Edit existing quiz
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/teacher-studio.php';
if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }

$quizId = $_GET['id'] ?? '';
$quizzes = readJSON(QUIZZES_FILE);

if (!isset($quizzes[$quizId]) || ($quizzes[$quizId]['teacher_id'] ?? '') !== getCurrentTeacherID()) {
    header('Location: dashboard.php');
    exit;
}

$quiz = $quizzes[$quizId];
$csrfToken = getCsrfToken();
$error = '';
require_once __DIR__ . '/../ai/quiz-service.php';
$editRevision = aiRevision($quiz);
$quiz=aiEffectiveQuiz($quiz);
if (quizTypeRoute($quiz['type'])['editor']!=='edit.php') { header('Location: '.quizTypeRoute($quiz['type'])['editor'].'?id='.urlencode($quizId)); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $title = trim($_POST['title'] ?? '');
    if (!$title) {
        $error = 'Titel krävs.';
    } else {
        // Update settings
        $quiz['title'] = $title;
        $quiz['settings']['answer_mode'] = $_POST['answer_mode'] ?? 'multiple_choice';
        if ($quiz['type'] === 'fact') {
            $quiz['settings']['question_direction'] = $_POST['question_direction'] ?? 'concept';
            $quiz['settings']['concept_language'] = (($_POST['concept_language'] ?? 'sv') === 'same') ? 'same' : 'sv';
        }
        $quiz['settings']['required_correct'] = max(1, intval($_POST['required_correct'] ?? ($quiz['settings']['required_correct'] ?? 1)));
        $quiz['settings']['reverse_enabled'] = isset($_POST['reverse_enabled']);
        $quiz['settings']['reverse_answer_mode'] = $_POST['reverse_answer_mode'] ?? 'multiple_choice';
        $quiz['settings']['reverse_required_correct'] = max(1, intval($_POST['reverse_required_correct'] ?? ($quiz['settings']['reverse_required_correct'] ?? 1)));
        $quiz['settings']['quiz_mode'] = $_POST['quiz_mode'] ?? 'training';
        $quiz['settings']['tts_enabled'] = isset($_POST['tts_enabled']);
        $quiz['settings']['language'] = $_POST['language'] ?? 'sv';
        $quiz['settings']['spelling_mode'] = $_POST['spelling_mode'] ?? 'student_choice';
        $quiz['settings']['generate_flashcards'] = isset($_POST['generate_flashcards']);
        $quiz['settings']['flashcard_mix_directions'] = isset($_POST['flashcard_mix_directions']);
        $quiz['settings']['spaced_repetition'] = isset($_POST['spaced_repetition']);

        // Time lock
        $opens = quizTimeLockValue($_POST['time_lock_opens'] ?? null);
        $closes = quizTimeLockValue($_POST['time_lock_closes'] ?? null);
        $quiz['settings']['time_lock'] = ($opens || $closes) ? ['opens' => $opens ?: null, 'closes' => $closes ?: null] : null;

        // Re-parse CSV if provided
        $csvData = trim($_POST['csv_data'] ?? '');
        $newItems = null;
        if ($csvData) {
            $parsedItems = parseCSV($csvData, $quiz['type']);
            if (!empty($parsedItems)) {
                $images = json_decode($_POST['item_images'] ?? '[]', true);
                if (!is_array($images)) $images = [];
                foreach ($parsedItems as $i => &$parsedItem) {
                    // Only retain an image from this quiz's original rows.
                    $originalIndex = $images[$i] ?? null;
                    if (is_int($originalIndex) && isset($quiz['items'][$originalIndex]['image'])) {
                        $parsedItem['image'] = $quiz['items'][$originalIndex]['image'];
                    }
                    if ($quiz['type'] === 'fact' && is_int($originalIndex) && isset($quiz['items'][$originalIndex]['reverse_wrong_options'])) {
                        $parsedItem['reverse_wrong_options'] = $quiz['items'][$originalIndex]['reverse_wrong_options'];
                    }
                }
                unset($parsedItem);
                $newItems = $parsedItems;
                $quiz['items'] = $parsedItems;
            } else {
                $error = 'Kunde inte tolka CSV-data.';
            }
        }

        if (!$error) {
            $newTitle = $quiz['title'];
            $newSettings = $quiz['settings'];
            // Skriv bara title/settings/items — läs en färsk kopia under låset så
            // att t.ex. ett elevresultat som sparats samtidigt inte skrivs över.
            $teacherId = getCurrentTeacherID();
            $expectedRevision = $_POST['edit_revision'] ?? '';
            try {
            updateJSONLocked(QUIZZES_FILE, function (&$lockedQuizzes) use ($quizId, $newTitle, $newSettings, $newItems, $teacherId, $expectedRevision) {
                $current = aiOwn($lockedQuizzes, $quizId, $teacherId);
                aiRequireWritable($current);
                if (!hash_equals(aiRevision($current), $expectedRevision)) {
                    throw new QuizAiError('Quizet ändrades sedan du öppnade sidan. Ladda om innan du sparar.', 409);
                }
                $changes=['title'=>$newTitle,'settings'=>$newSettings];
                if ($newItems!==null) $changes['items']=$newItems;
                aiStageDocument($lockedQuizzes[$quizId],$changes);
            });
            header('Location: ../admin/review.php?id='.urlencode($quizId));
            exit;
            } catch (QuizAiError $e) { $error = $e->getMessage(); }
        }
    }
}

// Same parseCSV function as create.php
function parseCSV($csvText, $type) {
    $lines = array_values(array_filter(array_map('trim', explode("\n", $csvText))));
    $items = [];
    $first = strtolower($lines[0] ?? '');
    if (preg_match('/^(mening;ord;|begrepp;beskrivning;)/', $first)) array_shift($lines);

    foreach ($lines as $line) {
        $cols = array_map('trim', explode(';', $line));
        if ($type === 'glossary') {
            if (count($cols) < 6) return [];
            if ($cols[0] === '' || $cols[1] === '' || $cols[2] === '') return []; // saknar mening/ord/översättning
            $items[] = [
                'sentence' => $cols[0], 'word' => $cols[1], 'translation' => $cols[2],
                'wrong_options' => array_filter([$cols[3] ?? '', $cols[4] ?? '', $cols[5] ?? '']),
                'reverse_wrong_options' => array_filter([$cols[6] ?? '', $cols[7] ?? '', $cols[8] ?? ''])
            ];
        } else {
            if (count($cols) < 5) return [];
            if ($cols[0] === '' || $cols[1] === '') return []; // saknar begrepp/beskrivning
            $items[] = [
                'concept' => $cols[0], 'description' => $cols[1],
                'wrong_options' => array_filter([$cols[2] ?? '', $cols[3] ?? '', $cols[4] ?? ''])
            ];
        }
    }
    return $items;
}

$s = $quiz['settings'];
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redigera: <?= htmlspecialchars($quiz['title']) ?></title>
    <link rel="stylesheet" href="../assets/vendor/tailwind-3.4.19.css">
    <link rel="stylesheet" href="../engine/themes.css">
    <?= teacherShellStylesheet() ?>
    <link rel="stylesheet" href="../assets/quiz-author.css">
    <link rel="stylesheet" href="../assets/teacher-studio.css?v=<?= filemtime(__DIR__.'/../assets/teacher-studio.css') ?>">
    <link rel="stylesheet" href="../assets/studio-quiz-layout.css?v=<?= filemtime(__DIR__.'/../assets/studio-quiz-layout.css') ?>">
</head>
<body class="quiz-author-page studio-view min-h-screen">
<div class="teacher-main-workspace studio-frame">
    <?php studioBar('edit'); ?>

    <?php if ($error): ?>
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" onsubmit="return prepareSubmit();" class="studio-quiz-form studio-quiz-card bg-white rounded-2xl border border-sand-200 shadow-sm overflow-visible">
        <header class="studio-workbench-head studio-quiz-head">
    <div class="flex items-start sm:items-center gap-3 min-w-0">
        <a class="studio-btn studio-btn-back" href="dashboard.php"><?= studioIcon('back') ?> Innehåll</a>
        <div class="hidden sm:block h-6 w-px bg-sand-200" aria-hidden="true"></div>
        <div class="min-w-0">
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 id="studio-quiz-name"><?= htmlspecialchars($quiz['title']) ?></h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-pine-50 text-pine-700 border border-pine-100">Quiz</span>
            </div>
        </div>
    </div>
    <div class="studio-actions mt-3">
        <button type="button" class="studio-btn" data-quiz-settings-toggle aria-controls="studio-quiz-settings" aria-expanded="false"><?= studioIcon('settings') ?> Inställningar</button>
        <button type="submit" class="studio-btn "><?= studioIcon('save') ?> Spara för granskning</button>
        <a class="studio-btn studio-btn-muted" href="review.php?id=<?= urlencode($quizId) ?>"><?= studioIcon('publish') ?> Granska &amp; publicera</a>
        <a class="studio-btn studio-btn-accent" href="../play/<?= quizTypeRoute($quiz['type'])['player'] ?>?id=<?= urlencode($quizId) ?>&amp;name=F%C3%B6rhandsvisning&amp;preview=1"><?= studioIcon('preview') ?> Förhandsgranska</a>
    </div>
</header>
        <?= csrfField() ?>
        <input type="hidden" name="edit_revision" value="<?= htmlspecialchars($editRevision) ?>">
        <input type="hidden" name="item_images" id="item_images" value="[]">

        <div id="studio-quiz-settings" class="studio-quiz-settings space-y-3" hidden>
        <p><a class="underline" href="images.php?id=<?= urlencode($quizId) ?>">Infobild till frågan</a></p>
        <div>
            <label class="block text-sm font-medium mb-1" style="color: var(--text-primary)">Titel</label>
            <input type="text" name="title" value="<?= htmlspecialchars($quiz['title']) ?>" required class="w-full px-3 py-2 border rounded-lg" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
        </div>

        <details class="quiz-author-tools">
            <summary>Inställningar och tidsspärr</summary>
        <fieldset class="border rounded-lg p-4" style="border-color: var(--border)">
            <legend class="text-sm font-medium px-2" style="color: var(--text-primary)">Inställningar</legend>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Svarsläge</label>
                    <select name="answer_mode" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <option value="multiple_choice" <?= $s['answer_mode'] === 'multiple_choice' ? 'selected' : '' ?>>Flerval</option>
                        <option value="text_only" <?= $s['answer_mode'] === 'text_only' ? 'selected' : '' ?>>Skrivsvar</option>
                        <option value="hybrid" <?= $s['answer_mode'] === 'hybrid' ? 'selected' : '' ?>>Hybrid (alla ord som flerval, sedan alla som skrivsvar)</option>
                    </select>
                </div>
                <?php if ($quiz['type'] === 'fact'): ?>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Vad är frågan?</label>
                    <select name="question_direction" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <option value="concept" <?= ($s['question_direction'] ?? 'concept') === 'concept' ? 'selected' : '' ?>>Begrepp → skriv/välj beskrivning</option>
                        <option value="description" <?= ($s['question_direction'] ?? '') === 'description' ? 'selected' : '' ?>>Beskrivning → skriv/välj begrepp</option>
                    </select>
                    <p class="text-xs mt-1" style="color: var(--text-secondary)">Vid Skrivsvar/Hybrid: välj "Beskrivning" om beskrivningarna är hela meningar — då skriver eleven det korta begreppet istället.</p>
                    <label class="block text-xs mb-1 mt-2" style="color: var(--text-secondary)">Begreppet läses på</label>
                    <select name="concept_language" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <option value="sv" <?= ($s['concept_language'] ?? 'sv') !== 'same' ? 'selected' : '' ?>>Svenska</option>
                        <option value="same" <?= ($s['concept_language'] ?? 'sv') === 'same' ? 'selected' : '' ?>>Valt språk</option>
                    </select>
                    <p class="text-xs mt-1" style="color: var(--text-secondary)">Läses begreppet på svenska eller på det valda språket? Beskrivningen läses alltid på det valda språket.</p>
                </div>
                <?php endif; ?>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Quizläge</label>
                    <select name="quiz_mode" id="quiz-mode-select" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)" onchange="onQuizModeChange()">
                        <option value="training" <?= ($s['quiz_mode'] ?? 'training') === 'training' ? 'selected' : '' ?>>Träning</option>
                        <option value="test" <?= ($s['quiz_mode'] ?? '') === 'test' ? 'selected' : '' ?>>Test</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Rätt per fråga</label>
                    <input type="number" name="required_correct" min="1" max="10" value="<?= $s['required_correct'] ?? 1 ?>" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                </div>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Språk</label>
                    <select name="language" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <?php foreach (['sv'=>'Svenska','en'=>'Engelska','es'=>'Spanska','fr'=>'Franska','de'=>'Tyska','fi'=>'Finska','uk'=>'Ukrainska'] as $code => $name): ?>
                            <option value="<?= $code ?>" <?= ($s['language'] ?? 'sv') === $code ? 'selected' : '' ?>><?= $name ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Stavningsläge</label>
                    <select name="spelling_mode" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <option value="student_choice" <?= ($s['spelling_mode'] ?? 'student_choice') === 'student_choice' ? 'selected' : '' ?>>Eleven väljer</option>
                        <option value="easy" <?= ($s['spelling_mode'] ?? '') === 'easy' ? 'selected' : '' ?>>Generös</option>
                        <option value="puritan" <?= ($s['spelling_mode'] ?? '') === 'puritan' ? 'selected' : '' ?>>Exakt</option>
                    </select>
                </div>
                <div class="col-span-2 flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 text-sm cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" name="reverse_enabled" <?= !empty($s['reverse_enabled']) ? 'checked' : '' ?> onchange="toggleReverseFields()"> Omvänd riktning
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" name="tts_enabled" <?= !empty($s['tts_enabled']) ? 'checked' : '' ?>> Uppläsning (TTS)
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" name="generate_flashcards" id="generate-flashcards-checkbox" <?= ($s['generate_flashcards'] ?? true) ? 'checked' : '' ?>> Flashcards
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" name="flashcard_mix_directions" <?= !empty($s['flashcard_mix_directions']) ? 'checked' : '' ?>> Blanda riktning i flashcards (båda hållen för varje kort)
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" name="spaced_repetition" <?= !empty($s['spaced_repetition']) ? 'checked' : '' ?>> Lägg till i elevernas repetition
                    </label>
                </div>
            </div>
        </fieldset>

        <fieldset id="reverse-fields" class="border rounded-lg p-4 <?= empty($s['reverse_enabled']) ? 'hidden' : '' ?>" style="border-color: var(--border)">
            <legend class="text-sm font-medium px-2" style="color: var(--text-primary)">Omvänd riktning</legend>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Omvänt svarsläge</label>
                    <select name="reverse_answer_mode" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        <option value="multiple_choice" <?= ($s['reverse_answer_mode'] ?? 'multiple_choice') === 'multiple_choice' ? 'selected' : '' ?>>Flerval</option>
                        <option value="text_only" <?= ($s['reverse_answer_mode'] ?? '') === 'text_only' ? 'selected' : '' ?>>Skrivsvar</option>
                        <option value="hybrid" <?= ($s['reverse_answer_mode'] ?? '') === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Rätt per fråga (omvänd)</label>
                    <input type="number" name="reverse_required_correct" min="1" max="10" value="<?= $s['reverse_required_correct'] ?? 1 ?>" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                </div>
            </div>
        </fieldset>

        <fieldset class="border rounded-lg p-4" style="border-color: var(--border)">
            <legend class="text-sm font-medium px-2" style="color: var(--text-primary)">Tidsspärr</legend>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Öppnar</label>
                    <input type="datetime-local" name="time_lock_opens" value="<?= htmlspecialchars(quizTimeLockInput($s['time_lock']['opens'] ?? null)) ?>" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                </div>
                <div>
                    <label class="block text-xs mb-1" style="color: var(--text-secondary)">Stänger</label>
                    <input type="datetime-local" name="time_lock_closes" value="<?= htmlspecialchars(quizTimeLockInput($s['time_lock']['closes'] ?? null)) ?>" class="w-full px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                </div>
            </div>
        </fieldset>

        </details>

        </div>
        <details id="studio-quiz-import" class="quiz-author-tools quiz-author-import studio-quiz-import" hidden>
                <summary>Importera frågor från CSV</summary>
                <div id="bulk-replace-box">
                    <input type="file" id="bulk-csv-file" accept=".txt,.csv" onchange="loadBulkCsvFile(this)" class="w-full text-xs mb-2" style="color: var(--text-primary)">
                    <textarea id="bulk-csv-textarea" rows="2" placeholder="...eller klistra in CSV här" class="w-full px-3 py-2 border rounded-lg font-mono text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)" oninput="growBulkTextArea()"></textarea>
                    <label class="flex items-center gap-2 text-xs mt-2 cursor-pointer" style="color: var(--text-primary)">
                        <input type="checkbox" id="append-mode-checkbox" checked> Lägg till som nya frågor (annars ersätts frågelistan)
                    </label>
                </div>
            <button type="button" class="quiz-author-secondary" onclick="importQuizRows()">Visa i frågelistan</button>
        </details>

        <section class="quiz-question-workspace grid grid-cols-1 md:grid-cols-[280px_minmax(0,1fr)] lg:grid-cols-[305px_minmax(0,1fr)]" aria-labelledby="quiz-question-heading">
            <aside class="quiz-question-sidebar bg-sand-50/90 border-b md:border-b-0 md:border-r border-sand-200 p-4 flex flex-col gap-3.5 md:rounded-bl-2xl" aria-labelledby="quiz-question-heading">
                <h2 id="quiz-question-heading">Frågor <span id="quiz-question-count" class="text-xs font-medium text-stone-500 bg-sand-200/70 px-2 py-0.5 rounded-full"></span></h2>
                <div class="flex flex-wrap items-center gap-2"><button type="button" class="quiz-author-primary" onclick="addItemRow()">+ Lägg till <?= $quiz['type'] === 'glossary' ? 'glosa' : 'fråga' ?></button><button type="button" data-quiz-import-toggle aria-label="Importera frågor från CSV" aria-controls="studio-quiz-import" aria-expanded="false" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium text-stone-700 bg-white border border-sand-300 hover:bg-sand-100">Importera CSV</button></div>
                <ol id="quiz-question-list" aria-labelledby="quiz-question-heading"></ol>
                <p id="quiz-question-move-help" class="quiz-visually-hidden">Dra i handtaget eller använd pil upp och ned för att ändra ordningen.</p>
                <p id="quiz-question-status" class="quiz-visually-hidden" role="status"></p>
            </aside>
            <div id="items-editor" class="p-5 sm:p-7 lg:p-8 min-w-0 bg-white md:rounded-br-2xl">
                <?php foreach ($quiz['items'] as $itemIndex => $item): ?>
                    <?php if ($quiz['type'] === 'glossary'): ?>
                    <div data-original-index="<?= $itemIndex ?>" class="item-row border rounded-lg p-3" style="border-color: var(--border)">
                        <div class="flex items-start gap-2 mb-2">
                            <input type="text" data-field="mening" aria-label="Mening" value="<?= htmlspecialchars($item['sentence'] ?? '') ?>" placeholder="Mening" class="flex-1 px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <button type="button" data-remove-question aria-label="Ta bort frågan" title="Ta bort" class="text-red-500 hover:text-red-700 shrink-0 px-1">🗑️</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 mb-2">
                            <input type="text" data-field="ord" aria-label="Ord" value="<?= htmlspecialchars($item['word'] ?? '') ?>" placeholder="Ord" class="px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <label class="quiz-answer-field min-w-0"><span class="quiz-answer-label">Rätt översättning</span><input type="text" data-field="oversattning" value="<?= htmlspecialchars($item['translation'] ?? '') ?>" placeholder="Översättning" class="px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)"></label>
                        </div>
                        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ</span>
                            <input type="text" data-field="fel1" value="<?= htmlspecialchars($item['wrong_options'][0] ?? '') ?>" placeholder="Fel 1" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="fel2" value="<?= htmlspecialchars($item['wrong_options'][1] ?? '') ?>" placeholder="Fel 2" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="fel3" value="<?= htmlspecialchars($item['wrong_options'][2] ?? '') ?>" placeholder="Fel 3" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        </div>
                        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ i omvänd träning</span>
                            <input type="text" data-field="ofel1" value="<?= htmlspecialchars($item['reverse_wrong_options'][0] ?? '') ?>" placeholder="Omvänt fel 1 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="ofel2" value="<?= htmlspecialchars($item['reverse_wrong_options'][1] ?? '') ?>" placeholder="Omvänt fel 2 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="ofel3" value="<?= htmlspecialchars($item['reverse_wrong_options'][2] ?? '') ?>" placeholder="Omvänt fel 3 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        </div>
                    </div>
                    <?php else: ?>
                    <div data-original-index="<?= $itemIndex ?>" class="item-row border rounded-lg p-3" style="border-color: var(--border)">
                        <div class="flex items-start gap-2 mb-2">
                            <input type="text" data-field="begrepp" aria-label="Begrepp" value="<?= htmlspecialchars($item['concept'] ?? '') ?>" placeholder="Begrepp" class="flex-1 px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <button type="button" data-remove-question aria-label="Ta bort frågan" title="Ta bort" class="text-red-500 hover:text-red-700 shrink-0 px-1">🗑️</button>
                        </div>
                        <label class="quiz-answer-field min-w-0"><span class="quiz-answer-label">Rätt svar</span><textarea data-field="beskrivning" placeholder="Beskrivning" rows="2" class="w-full px-2 py-1 border rounded text-sm mb-2" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)"><?= htmlspecialchars($item['description'] ?? '') ?></textarea></label>
                        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ</span>
                            <input type="text" data-field="ffel1" value="<?= htmlspecialchars($item['wrong_options'][0] ?? '') ?>" placeholder="Fel 1" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="ffel2" value="<?= htmlspecialchars($item['wrong_options'][1] ?? '') ?>" placeholder="Fel 2" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                            <input type="text" data-field="ffel3" value="<?= htmlspecialchars($item['wrong_options'][2] ?? '') ?>" placeholder="Fel 3" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <p id="quiz-question-empty" class="quiz-question-empty">Lägg till en fråga eller importera frågor från CSV.</p>
        </section>
        <input type="hidden" name="csv_data" id="csv_data_hidden">

    </form>
</div>

<script>
const QUIZ_TYPE = <?= json_encode($quiz['type']) ?>;
const GLOSSARY_ROW_HTML = `
    <div class="item-row border rounded-lg p-3" style="border-color: var(--border)">
        <div class="flex items-start gap-2 mb-2">
            <input type="text" data-field="mening" aria-label="Mening" placeholder="Mening" class="flex-1 px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <button type="button" data-remove-question aria-label="Ta bort frågan" title="Ta bort" class="text-red-500 hover:text-red-700 shrink-0 px-1">🗑️</button>
        </div>
        <div class="grid grid-cols-2 gap-2 mb-2">
            <input type="text" data-field="ord" aria-label="Ord" placeholder="Ord" class="px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <label class="quiz-answer-field min-w-0"><span class="quiz-answer-label">Rätt översättning</span><input type="text" data-field="oversattning" placeholder="Översättning" class="px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)"></label>
        </div>
        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ</span>
            <input type="text" data-field="fel1" placeholder="Fel 1" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="fel2" placeholder="Fel 2" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="fel3" placeholder="Fel 3" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
        </div>
        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ i omvänd träning</span>
                            <input type="text" data-field="ofel1" placeholder="Omvänt fel 1 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="ofel2" placeholder="Omvänt fel 2 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="ofel3" placeholder="Omvänt fel 3 (valfri)" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
        </div>
    </div>`;
const FACT_ROW_HTML = `
    <div class="item-row border rounded-lg p-3" style="border-color: var(--border)">
        <div class="flex items-start gap-2 mb-2">
            <input type="text" data-field="begrepp" aria-label="Begrepp" placeholder="Begrepp" class="flex-1 px-2 py-1 border rounded text-sm" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <button type="button" data-remove-question aria-label="Ta bort frågan" title="Ta bort" class="text-red-500 hover:text-red-700 shrink-0 px-1">🗑️</button>
        </div>
        <label class="quiz-answer-field min-w-0"><span class="quiz-answer-label">Rätt svar</span><textarea data-field="beskrivning" placeholder="Beskrivning" rows="2" class="w-full px-2 py-1 border rounded text-sm mb-2" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)"></textarea></label>
        <div class="quiz-wrong-options">
                            <span class="quiz-answer-label">Felaktiga alternativ</span>
                            <input type="text" data-field="ffel1" placeholder="Fel 1" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="ffel2" placeholder="Fel 2" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <input type="text" data-field="ffel3" placeholder="Fel 3" class="px-2 py-1 border rounded text-xs" style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
        </div>
    </div>`;
const GLOSSARY_FIELDS = ['mening', 'ord', 'oversattning', 'fel1', 'fel2', 'fel3', 'ofel1', 'ofel2', 'ofel3'];
const FACT_FIELDS = ['begrepp', 'beskrivning', 'ffel1', 'ffel2', 'ffel3'];

function addItemRow() {
    const container = document.getElementById('items-editor');
    const wrapper = document.createElement('div');
    wrapper.innerHTML = QUIZ_TYPE === 'glossary' ? GLOSSARY_ROW_HTML : FACT_ROW_HTML;
    const row = wrapper.firstElementChild;
    container.append(row);
    container.dispatchEvent(new CustomEvent('quiz:select', { detail: row }));
}
function importQuizRows() {
    const container = document.getElementById('items-editor');
    const textarea = document.getElementById('bulk-csv-textarea');
    const values = quizQuestionCsvRows(textarea.value, QUIZ_TYPE === 'glossary');
    if (!values.length) {
        alert('Kontrollera att varje rad följer quizets CSV-format.');
        textarea.focus();
        return false;
    }
    const append = document.getElementById('append-mode-checkbox').checked;
    if (!append && container.children.length && !confirm('Ersätta frågelistan, inklusive befintliga bildkopplingar?')) return false;
    const template = document.createElement('template');
    template.innerHTML = QUIZ_TYPE === 'glossary' ? GLOSSARY_ROW_HTML : FACT_ROW_HTML;
    const rows = values.map(columns => {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach((input, index) => { input.value = columns[index] ?? ''; });
        return row;
    });
    if (!append) container.replaceChildren();
    container.append(...rows);
    textarea.value = '';
    document.getElementById('bulk-csv-file').value = '';
    container.dispatchEvent(new CustomEvent('quiz:select', { detail: rows[0] }));
    return true;
}
function growBulkTextArea() {
    const el = document.getElementById('bulk-csv-textarea');
    const lines = el.value.split('\n').length;
    el.rows = Math.max(2, Math.min(20, lines + 1));
}
function loadBulkCsvFile(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
        document.getElementById('bulk-csv-textarea').value = reader.result;
        growBulkTextArea();
    };
    reader.readAsText(file);
}
function buildCsvFromRows() {
    const fields = QUIZ_TYPE === 'glossary' ? GLOSSARY_FIELDS : FACT_FIELDS;
    const rows = document.querySelectorAll('#items-editor .item-row');
    const lines = [];
    rows.forEach(row => {
        const values = fields.map(f => {
            const el = row.querySelector('[data-field="' + f + '"]');
            return el.value.trim().replace(/;/g, ',').replace(/\r?\n/g, ' ');
        });
        lines.push(values.join(';'));
    });
    return lines.join('\n');
}
function prepareSubmit() {
    const bulkText = document.getElementById('bulk-csv-textarea').value.trim();
    const appendMode = document.getElementById('append-mode-checkbox').checked;
    if (!bulkText && document.querySelectorAll('#items-editor .item-row').length === 0) {
        alert('Du måste ha minst en fråga kvar. Lägg till en fråga eller klistra in en CSV-lista.');
        return false;
    }
    let csvData;
    if (bulkText && appendMode) {
        if (!importQuizRows()) return false;
        csvData = buildCsvFromRows();
    } else {
        csvData = bulkText || buildCsvFromRows();
    }
    const replacing = bulkText && !appendMode;
    const originalImages = <?= json_encode(array_map(fn($item) => !empty($item['image']), $quiz['items'])) ?>;
    if (replacing && originalImages.some(Boolean) && !confirm('Om du ersätter frågelistan med CSV tas de gamla frågornas bildkopplingar bort. Fortsätta?')) return false;
    const imageRows = replacing ? [] : Array.from(document.querySelectorAll('#items-editor .item-row')).map(row => {
        const value = row.getAttribute('data-original-index');
        return value === null ? null : Number(value);
    });
    document.getElementById('item_images').value = JSON.stringify(imageRows);
    document.getElementById('csv_data_hidden').value = csvData;
    return true;
}
function onQuizModeChange() {
    // Test-läge passar sällan ihop med flashcards (repetitionsverktyg) —
    // avmarkera som förvalt, men läraren kan fritt återaktivera det.
    if (document.getElementById('quiz-mode-select').value === 'test') {
        document.getElementById('generate-flashcards-checkbox').checked = false;
    }
}
function toggleReverseFields() {
    const enabled = document.querySelector('input[name="reverse_enabled"]').checked;
    document.getElementById('reverse-fields').classList.toggle('hidden', !enabled);
}
</script>
<script src="../engine/quiz-question-list.js"></script>
</body>
</html>
