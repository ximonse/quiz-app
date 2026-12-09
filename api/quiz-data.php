<?php
// api/quiz-data.php — Serve quiz data to student player
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai/quiz-service.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$quizId = $_GET['id'] ?? '';
if (!$quizId) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing quiz id']);
    exit;
}

$quizzes = readJSON(QUIZZES_FILE);
if (!isset($quizzes[$quizId])) {
    http_response_code(404);
    echo json_encode(['error' => 'Quiz not found']);
    exit;
}

try { $quiz=aiStudentQuiz($quizzes[$quizId],isset($_GET['preview'])); }
catch (QuizAiError $e) { aiJson(['error'=>$e->getMessage()],$e->status); exit; }
$status = isset($_GET['preview']) ? 'open' : quizTimeLockState($quiz['settings']['time_lock'] ?? null);
if ($status === 'not_yet') {
    echo json_encode([
        'status' => $status,
        'opens' => quizTimeLockValue($quiz['settings']['time_lock']['opens'] ?? null),
        'title' => $quiz['title']
    ]);
    exit;
}

// Strip teacher-only fields before sending
$studentQuiz = [
    'id' => $quiz['id'],
    'title' => $quiz['title'],
    'type' => $quiz['type'],
    'settings' => $quiz['settings'],
    'items' => $quiz['items'],
    'status' => $status
];

echo json_encode($studentQuiz);
