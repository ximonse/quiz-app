<?php
require_once __DIR__ . '/common.php';
function aiEffectiveQuiz(array $quiz): array {
    return array_replace($quiz, $quiz['pending_document'] ?? []);
}
function aiPublished(array $quiz): bool { return ($quiz['publication'] ?? 'published') === 'published'; }
// Arkivering är lärarens egen undanläggning: quizet försvinner ur biblioteket
// men eleverna når det kvar, under Tidigare. Publiceringen är den egna spaken
// som styr elevernas åtkomst. Jämför trailArchive() för lärstigar.
function aiArchived(array $quiz): bool { return !empty($quiz['archived']); }
function aiReviewState(array $quiz): string {
    if (aiArchived($quiz)) return 'archived';
    return !aiPublished($quiz) ? 'draft' : (isset($quiz['pending_document']) ? 'pending' : 'published');
}
// Ett arkiverat quiz ligger undanlagt och ändras inte förrän det återställs.
function aiRequireWritable(array $quiz): void {
    if (aiArchived($quiz)) throw new QuizAiError('Quizet är arkiverat. Återställ det innan du ändrar det.',409);
}
function aiStageDocument(array &$quiz, array $document): void {
    if (aiPublished($quiz)) $quiz['pending_document'] = array_replace($quiz['pending_document'] ?? [], $document);
    else $quiz = array_replace($quiz, $document);
    $quiz['updated'] = date('Y-m-d H:i:s');
}
function aiPublishDocument(array $quiz, string $revision): array {
    aiRequireWritable($quiz);
    if (!hash_equals(aiRevision($quiz),$revision)) throw new QuizAiError('Quizet ändrades. Granska den nya versionen innan du publicerar.',409);
    $quiz=aiEffectiveQuiz($quiz); unset($quiz['pending_document']);
    $quiz['publication']='published'; $quiz['published_at']=date('Y-m-d H:i:s');
    return $quiz;
}
function aiPublishQuiz(string $id, string $teacherId, string $revision): array {
    return aiUpdate(QUIZZES_FILE, function (&$quizzes) use ($id,$teacherId,$revision) {
        $quiz=aiOwn($quizzes,$id,$teacherId);
        $quiz=aiPublishDocument($quiz,$revision);
        $quizzes[$id]=$quiz; return aiView($quiz);
    });
}
// Avpublicering tar tillbaka quizet från eleverna. Ett väntande utkast vävs in
// i dokumentet först: annars skulle pending_document ligga kvar som ett lager
// ovanpå ett opublicerat quiz, och nästa ändring skrivas in under det.
function aiUnpublishQuiz(string $id, string $teacherId): array {
    return aiUpdate(QUIZZES_FILE, function (&$quizzes) use ($id,$teacherId) {
        $quiz=aiOwn($quizzes,$id,$teacherId);
        aiRequireWritable($quiz);
        if (!aiPublished($quiz)) throw new QuizAiError('Quizet är inte publicerat.',409);
        $quiz=aiEffectiveQuiz($quiz); unset($quiz['pending_document']);
        $quiz['publication']='draft'; unset($quiz['published_at']);
        $quiz['updated']=date('Y-m-d H:i:s');
        $quizzes[$id]=$quiz; return aiView($quiz);
    });
}
// Arkivera eller återställ. Publiceringen rörs inte, så elevernas åtkomst är
// kvar och quizet hamnar under Tidigare i stället för att försvinna.
function aiArchiveQuiz(string $id, string $teacherId, bool $archived): array {
    return aiUpdate(QUIZZES_FILE, function (&$quizzes) use ($id,$teacherId,$archived) {
        $quiz=aiOwn($quizzes,$id,$teacherId);
        if (aiArchived($quiz)===$archived) throw new QuizAiError($archived ? 'Quizet är redan arkiverat.' : 'Quizet är inte arkiverat.',409);
        if ($archived) $quiz['archived']=true; else unset($quiz['archived']);
        $quiz['updated']=date('Y-m-d H:i:s');
        $quizzes[$id]=$quiz; return aiView($quiz);
    });
}
function aiStudentQuiz(array $quiz, bool $preview = false): array {
    if ($preview) {
        if (!isLoggedInAsTeacher() || ($quiz['teacher_id'] ?? null)!==getCurrentTeacherID())
            throw new QuizAiError('Förhandsvisning kräver ditt lärarkonto.',403);
        return aiEffectiveQuiz($quiz);
    }
    if (!aiPublished($quiz)) throw new QuizAiError('Quizet är inte publicerat ännu.',403);
    return $quiz;
}
