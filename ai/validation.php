<?php
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/../includes/quiz-tags.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/image-validation.php';
require_once __DIR__ . '/sort-validation.php';
require_once __DIR__ . '/order-validation.php';
function aiValidateDocument(array $input, string $teacherId): array {
    $allowed = ['title', 'type', 'subject', 'grade', 'tags', 'settings', 'items'];
    if (array_diff(array_keys($input), $allowed)) throw new QuizAiError('Unknown quiz fields. Do not include id, results or teacher_id.');
    $type = $input['type'] ?? '';
    if (!in_array($type, ['fact', 'glossary', 'image_choice', 'sort', 'order'], true)) throw new QuizAiError('type must be fact, glossary, image_choice, sort or order.');
    $items = $input['items'] ?? null;
    if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 200)
        throw new QuizAiError('Provide 1 to 200 items.');
    $normalized = [];
    foreach ($items as $index => $item) {
        if (!is_array($item)) throw new QuizAiError('Invalid item.');
        if ($type === 'image_choice') { $normalized[] = aiValidateImageQuestion($item,$teacherId); continue; }
        if ($type === 'sort') { $normalized[] = aiValidateSortQuestion($item,$teacherId); continue; }
        if ($type === 'order') { $normalized[] = aiValidateOrderQuestion($item,$teacherId); continue; }
        $fields = $type === 'fact' ? ['concept', 'description'] : ['sentence', 'word', 'translation'];
        if (array_diff(array_keys($item), array_merge($fields, ['wrong_options', 'reverse_wrong_options', 'image'])))
            throw new QuizAiError('Unknown item fields.');
        $entry = [];
        foreach ($fields as $field) $entry[$field] = aiText($item[$field] ?? '', "items.$index.$field");
        foreach (['wrong_options', 'reverse_wrong_options'] as $field) {
            $values = $item[$field] ?? [];
            if (!is_array($values) || !array_is_list($values) || count($values) > 3) throw new QuizAiError("$field needs at most three answers.");
            $entry[$field] = array_map(fn($v) => aiText($v, $field), $values);
            $correct = $field === 'wrong_options' ? ($type === 'fact' ? $entry['description'] : $entry['translation']) :
                ($type === 'fact' ? $entry['concept'] : $entry['word']);
            $choices = array_map(fn($v) => function_exists('mb_strtolower') ? mb_strtolower($v) : strtolower($v), array_merge([$correct], $entry[$field]));
            if (count(array_unique($choices)) !== count($choices)) throw new QuizAiError('Answers must be distinct, including the correct answer.');
        }
        $entry['image'] = aiValidateImage($item['image'] ?? null, $teacherId);
        $normalized[] = $entry;
    }
    $settings = $input['settings'] ?? [];
    if (!is_array($settings)) throw new QuizAiError('Invalid settings.');
    // The contract lives in ai/settings.php so the validator and the description the
    // AI tools advertise are generated from the same arrays.
    $defaults = aiSettingDefaults();
    if (array_diff(array_keys($settings), array_keys($defaults))) throw new QuizAiError('Unknown settings.');
    $settings = array_replace($defaults, $settings);
    foreach (aiSettingChoices() as $key=>$values)
        if (!in_array($settings[$key], $values, true)) throw new QuizAiError("Invalid $key.");
    foreach (aiSettingIntegers() as $key=>[$min,$max])
        if (!is_int($settings[$key]) || $settings[$key] < $min || $settings[$key] > $max) throw new QuizAiError("$key must be $min to $max.");
    foreach (aiSettingBooleans() as $key)
        if (!is_bool($settings[$key])) throw new QuizAiError("$key must be boolean.");
    // No review player exists yet for sort/order/image_choice questions, so the setting
    // would silently do nothing there — reject it instead of accepting a dead flag.
    if ($settings['spaced_repetition'] && !in_array($type, aiRepetitionTypes(), true))
        throw new QuizAiError('spaced_repetition is only available for fact and glossary quizzes.');
    if (!is_string($settings['language']) || !preg_match('/^[a-z]{2}(-[A-Z]{2})?$/D', $settings['language'])) throw new QuizAiError('Invalid language.');
    if ($settings['time_lock'] !== null) {
        if (!is_array($settings['time_lock']) || array_diff(array_keys($settings['time_lock']), ['opens','closes'])) throw new QuizAiError('Invalid time_lock.');
        foreach (['opens','closes'] as $field) {
            $value = $settings['time_lock'][$field] ?? null;
            // Quiz saved from the app's form may still hold the "T" form; normalize both.
            if ($value !== null) {
                $value = quizTimeLockValue($value);
                if ($value === null) throw new QuizAiError('Use local YYYY-MM-DD HH:MM for time locks.');
            }
            $settings['time_lock'][$field] = $value;
        }
        if ($settings['time_lock']['opens'] && $settings['time_lock']['closes'] && $settings['time_lock']['opens'] >= $settings['time_lock']['closes'])
            throw new QuizAiError('Opening must be before closing.');
    }
    // Picture and drag-and-drop types are answered by selection only.
    $rule = aiTypeRules()[$type] ?? null;
    if ($rule && ($settings['answer_mode'] !== 'multiple_choice' || $settings['reverse_enabled']
        || (!$rule['flashcards'] && $settings['generate_flashcards']))) throw new QuizAiError($rule['message']);
    return ['title'=>aiText($input['title'] ?? '', 'title', 300), 'type'=>$type,
        'subject'=>aiText($input['subject'] ?? '', 'subject', 100, false), 'grade'=>aiText($input['grade'] ?? '', 'grade', 100, false),
        'tags'=>implode(',', quizTagLabels(aiText($input['tags'] ?? '', 'tags', 500, false))), 'settings'=>$settings, 'items'=>$normalized];
}
