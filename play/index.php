<?php
// play/index.php — Student entry: name input + activity dashboard
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom.php';
$quizId = $_GET['id'] ?? '';
classroomPlayer($quizId,'quiz');
if (!$quizId) {
    echo '<p>Ingen quiz angiven.</p>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz</title>
    <link rel="stylesheet" href="../assets/vendor/tailwind-3.4.19.css">
    <link rel="stylesheet" href="../engine/themes.css">
    <link rel="stylesheet" href="../assets/larstig.css?v=<?= filemtime(__DIR__.'/../assets/larstig.css') ?>">
</head>
<body class="pupil-study min-h-screen flex items-center justify-center">
<div id="app" class="max-w-md w-full mx-auto p-4">
<?php classroomPlayerBar(); ?>
    <!-- Name input -->
    <div id="name-screen" class="rounded-xl p-8 text-center" style="background: var(--card-bg); border: 1px solid var(--border)">
        <h1 class="study-prompt mb-6" style="color: var(--text-primary)" id="quiz-title">Quiz</h1>
        <form onsubmit="enterQuiz(event)">
            <input type="text" id="name-input" placeholder="Ditt namn" required autofocus
                class="w-full px-4 py-3 rounded-lg border text-center text-lg mb-4"
                style="background: var(--card-bg); color: var(--text-primary); border-color: var(--border)">
            <button type="submit" class="study-primary study-action w-full py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium text-lg">Starta</button>
        </form>
    </div>

    <!-- Dashboard (hidden until name entered) -->
    <div id="dashboard" class="hidden space-y-4">
        <h1 class="study-prompt mb-2" style="color: var(--text-primary)" id="dash-title"></h1>
        <p class="text-center text-sm mb-4" style="color: var(--text-secondary)">Välj aktivitet, <span id="dash-name"></span></p>

        <!-- Flashcards section -->
        <div id="flashcard-section" class="hidden">
            <h3 class="text-xs uppercase tracking-wide mb-2 px-1" style="color: var(--text-secondary)">Träna</h3>
            <a id="flashcard-link" href="#" class="block rounded-lg px-4 py-3 hover:shadow-md transition-shadow" style="background: var(--card-bg); border: 1px solid var(--border)">
                <span class="font-medium" style="color: var(--text-primary)">📇 Flashcards</span>
                <span class="text-xs ml-2" style="color: var(--text-secondary)">Bläddra genom alla</span>
            </a>
        </div>

        <!-- Quiz section (visas när Quizläge är Träning) -->
        <div id="quiz-section" class="hidden">
            <h3 class="text-xs uppercase tracking-wide mb-2 px-1" style="color: var(--text-secondary)">Öva</h3>
            <a id="quiz-link" href="#" class="block rounded-lg px-4 py-3 hover:shadow-md transition-shadow" style="background: var(--card-bg); border: 1px solid var(--border)">
                <span class="font-medium" style="color: var(--text-primary)">📝 Quiz</span>
                <span class="text-xs ml-2" style="color: var(--text-secondary)">Träningsläge med repetition</span>
            </a>
        </div>

        <!-- Test section (visas när Quizläge är Test) -->
        <div id="test-section" class="hidden">
            <h3 class="text-xs uppercase tracking-wide mb-2 px-1" style="color: var(--text-secondary)">Testa</h3>
            <a id="test-link" href="#" class="block rounded-lg px-4 py-3 hover:shadow-md transition-shadow" style="background: var(--card-bg); border: 1px solid var(--border)">
                <span class="font-medium" style="color: var(--text-primary)">🎯 Test</span>
                <span class="text-xs ml-2" style="color: var(--text-secondary)">En genomgång, inga omtag</span>
            </a>
        </div>
    </div>
</div>

<script src="../engine/browser-id.js?v=<?= filemtime(__DIR__ . '/../engine/browser-id.js') ?>"></script>
<script>
const QUIZ_ID = <?= json_encode($quizId) ?>;
let quizData = null;

// Load quiz title
fetch('../api/quiz-data.php?id=' + encodeURIComponent(QUIZ_ID))
    .then(r => r.json())
    .then(data => {
        if (data.error) { document.getElementById('quiz-title').textContent=data.error; document.querySelector('#name-screen form').hidden=true; return; }
        quizData = data;
        document.getElementById('quiz-title').textContent = data.title || 'Quiz';
        const savedName = <?= json_encode(classroomStudent()['name'] ?? null, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?> || sessionStorage.getItem('quiz-student-' + QUIZ_ID);
        if (savedName) {
            document.getElementById('name-input').value = savedName;
            enterQuiz();
        }
    });

function enterQuiz(e) {
    if (e) e.preventDefault();
    const name = document.getElementById('name-input').value.trim();
    if (!name) return;
    sessionStorage.setItem('quiz-student-' + QUIZ_ID, name);
    getQuizBrowserId();

    document.getElementById('name-screen').classList.add('hidden');
    document.getElementById('dashboard').classList.remove('hidden');
    document.getElementById('dash-title').textContent = quizData?.title || 'Quiz';
    document.getElementById('dash-name').textContent = name;

    const PLAYERS = <?= json_encode(['image_choice'=>quizTypeRoute('image_choice')['player'],'sort'=>quizTypeRoute('sort')['player'],'order'=>quizTypeRoute('order')['player']]) ?>;
    const base = (PLAYERS[quizData?.type] || 'quiz.php') + '?id=' + encodeURIComponent(QUIZ_ID) + '&name=' + encodeURIComponent(name) + <?= json_encode(isset($_GET['assignment'])?'&assignment='.urlencode($_GET['assignment']):'') ?>;
    document.getElementById('quiz-link').href = base;

    if (quizData?.settings?.generate_flashcards) {
        document.getElementById('flashcard-section').classList.remove('hidden');
        document.getElementById('flashcard-link').href = 'flashcards.php?id=' + encodeURIComponent(QUIZ_ID) + '&name=' + encodeURIComponent(name);
    }

    // Läraren väljer via Quizläge om eleven kör Träning eller Test — bara ett
    // av alternativen visas, inte båda.
    if (quizData?.settings?.quiz_mode === 'test') {
        document.getElementById('test-section').classList.remove('hidden');
        document.getElementById('test-link').href = base + '&mode=test';
    } else {
        document.getElementById('quiz-section').classList.remove('hidden');
    }
}
</script>
</body>
</html>
