<?php
require_once __DIR__.'/larstig.php';
require_once __DIR__.'/classroom.php';

function trailPupilResults(PDO $db, string $teacher, string $student): array {
    $scope = [$teacher, $student];
    $sessions = trailQuery($db, 'SELECT s.trail, s.state, v.document FROM trail_sessions s
        JOIN trails t ON t.id=s.trail JOIN trail_versions v ON v.id=s.version AND v.trail=s.trail
        WHERE t.teacher=? AND s.student=?', $scope)->fetchAll(PDO::FETCH_ASSOC);
    $attempts = [];
    foreach (trailQuery($db, 'SELECT a.trail, a.block, a.number, a.choice, a.correct, a.phase, a.created
        FROM trail_attempts a JOIN trails t ON t.id=a.trail
        WHERE t.teacher=? AND a.student=? ORDER BY a.number', $scope) as $attempt) {
        $id = $attempt['trail'];
        $attempts[$id]['latest'] = max($attempts[$id]['latest'] ?? 0, (int)$attempt['created']);
        if (!(int)$attempt['correct']) $attempts[$id]['wrong'][$attempt['block']][] = $attempt;
    }

    $results = [];
    foreach ($sessions as $session) {
        $id = $session['trail'];
        $document = json_decode($session['document'], true, flags: JSON_THROW_ON_ERROR);
        $state = json_decode($session['state'], true, flags: JSON_THROW_ON_ERROR);
        $questions = [];
        foreach (trailBlocks($document) as $block) {
            $wrong = $attempts[$id]['wrong'][$block['id']] ?? [];
            if ($wrong) $questions[] = ['block'=>$block, 'wrong'=>$wrong];
        }
        $results[] = [
            'title'=>$document['title'],
            'finished'=>!empty($state['finished']),
            'latest'=>$attempts[$id]['latest'] ?? null,
            'questions'=>$questions,
        ];
    }
    usort($results, fn($a,$b) => ($b['latest'] <=> $a['latest']) ?: strnatcasecmp($a['title'],$b['title']));
    return $results;
}

function trailResultImage(array $image): string {
    return '<img class="trail-result-image" loading="lazy" src="../api/question-image.php?file='.
        rawurlencode($image['file']).'" alt="'.classroomEscape($image['alt']).'">';
}

function trailResultHotspotHtml(array $item, string $choice): string {
    $index = array_search($choice, array_column($item['areas'], 'id'), true);
    if ($index === false) return 'Svaret kunde inte läsas.';
    $area = $item['areas'][$index];
    $shape = match ($area['shape']) {
        'polygon' => '<polygon points="'.implode(' ', array_map(
            fn($point) => implode(',', array_map('intval', $point)), $area['points'])).'"/>',
        'ellipse' => '<ellipse cx="500" cy="500" rx="495" ry="495"/>',
        'rectangle' => '<rect x="5" y="5" width="990" height="990"/>',
    };
    return 'Område '.chr(65+$index).' <span class="trail-result-hotspot">'.trailResultImage($item['image']).
        '<svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none">'.
        sprintf('<svg x="%d" y="%d" width="%d" height="%d" viewBox="0 0 1000 1000" preserveAspectRatio="none" overflow="visible">',
            $area['x'], $area['y'], $area['width'], $area['height']).
        $shape.'</svg></svg></span>';
}

function trailResultAnswerHtml(array $block, ?string $choice): string {
    $item = $block['source']['item'];
    $type = $block['source']['quizType'];
    if ($type === 'fact' || $type === 'glossary') {
        return classroomEscape($choice === null ? ($item['description'] ?? $item['translation']) :
            (trailOptions($block)[$choice] ?? 'Svaret kunde inte läsas.'));
    }
    if ($type === 'image_hotspot') return trailResultHotspotHtml($item, $choice ?? $item['correctAreaId']);

    $submitted = $choice === null ? null : json_decode($choice, true, flags: JSON_THROW_ON_ERROR);
    if ($type === 'image_choice') {
        $choices = array_column($item['choices'], null, 'id');
        $ids = $submitted ?? array_column(array_filter($item['choices'], fn($entry) => $entry['correct']), 'id');
        return implode(' ', array_map(fn($id) => trailResultImage($choices[$id]['image']), $ids));
    }

    $objects = array_column($item['objects'], null, 'id');
    if ($type === 'order') {
        $ids = $submitted ?? array_keys($objects);
        if (!$ids) return 'Inga objekt placerades.';
        return classroomEscape(implode(' → ', array_map(fn($id) => aiSortLabel($objects[$id]), $ids)));
    }

    $fields = array_column($item['fields'], null, 'id');
    $placements = $submitted ?? array_map(fn($object) => [$object['id'], $object['field']], $item['objects']);
    $labels = [];
    foreach ($placements as [$id, $field]) {
        $labels[] = aiSortLabel($objects[$id]).' → '.($field === null ? 'Utanför fälten' : aiSortLabel($fields[$field]));
    }
    return classroomEscape(implode(' · ', $labels));
}

function trailWrongQuestionsHtml(array $result): string {
    $questions = $result['questions'];
    if (!$questions) {
        return $result['latest'] === null ? '<span class="muted">Inga sparade svar ännu.</span>' :
            '<span class="muted">Inga felsvar.</span>';
    }
    $html = '<details><summary>'.count($questions).' '.(count($questions) === 1 ? 'fråga' : 'frågor').
        ' blev fel</summary><ul class="wrong-list">';
    foreach ($questions as ['block'=>$block, 'wrong'=>$wrong]) {
        $question = trailQuestionProjection($block);
        $html .= '<li><strong>'.classroomEscape($question['prompt']).'</strong>';
        if ($question['image'] && $question['type'] !== 'image_hotspot') $html .= '<br>'.trailResultImage($question['image']);
        foreach ($wrong as $attempt) {
            $context = 'Försök '.(int)$attempt['number'].($attempt['phase'] === 'review' ? ' · slutrepetition' : '');
            $html .= '<br><span class="muted">'.classroomEscape($context).'</span> · Eleven svarade: '.
                trailResultAnswerHtml($block, $attempt['choice']);
        }
        $html .= '<br><span class="muted">Rätt svar: '.trailResultAnswerHtml($block, null).'</span></li>';
    }
    return $html.'</ul></details>';
}
