<?php
// Follow-up per question for one trail and a set of pupils (stage 6.4).
// Read-only. Each pupil's answers are read against the version they worked in,
// so a wrong answer is labelled with the options that pupil actually saw.
require_once __DIR__.'/larstig-results.php';

const TRAIL_OUTCOMES = [
    'direct'=>['✓','rätt direkt'], 'retry'=>['↻','efter omförsök'], 'review'=>['R','i repetitionen'],
    'support'=>['S','efter stödtext'], 'unresolved'=>['✕','olöst'], 'open'=>['…','pågår'], 'none'=>['–','inte nådd'],
];

const TRAIL_DIRECT_WITH_SUPPORT = ['✓S', 'rätt direkt med stödtext'];

// One pupil's answers to one question → outcome code. The first correct answer decides
// how it was solved; repetition outranks stödtext, which outranks a plain retry.
// Without a correct answer it is unsolved only once the pupil has moved on.
function trailOutcome(array $attempts, bool $settled = true): string {
    if (!$attempts) return 'none';
    foreach ($attempts as $index => $attempt) {
        if (!(int)$attempt['correct']) continue;
        if ($index === 0) return 'direct';
        if ($attempt['phase'] === 'review') return 'review';
        // Stödtext counts only when the pupil turned to it after a first try without it;
        // a text on the same page as the question is there from the start.
        return (int)$attempt['support'] && !(int)$attempts[0]['support'] ? 'support' : 'retry';
    }
    return $settled ? 'unresolved' : 'open';
}

function trailQuestionReport(PDO $db, string $trail, string $teacher, array $students): array {
    $row = trailGet($db, $trail, $teacher);
    $ids = array_keys($students);
    if (!$ids) return ['started'=>0, 'questions'=>[]];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $versions = []; $settled = [];
    foreach (trailQuery($db, "SELECT s.student, s.state, v.document FROM trail_sessions s JOIN trail_versions v ON v.id=s.version
        WHERE s.trail=? AND s.student IN ($in)", [$trail, ...$ids]) as $session) {
        $state = json_decode($session['state'], true, flags: JSON_THROW_ON_ERROR);
        $settled[$session['student']] = !empty($state['finished']) ? true : array_keys($state['results'] ?? []);
        $versions[$session['student']] = array_column(trailBlocks(json_decode($session['document'], true, flags: JSON_THROW_ON_ERROR)), null, 'id');
    }
    // Question order follows the published version, then anything only older versions had.
    $order = [];
    $published = $row['published'] ? trailRow($db, 'SELECT document FROM trail_versions WHERE id=?', [$row['published']]) : null;
    foreach ($published ? [json_decode($published['document'], true, flags: JSON_THROW_ON_ERROR)] : [] as $document) {
        foreach ($document['moments'] as $moment) foreach ($moment['blocks'] as $block) {
            if ($block['type'] === 'question') $order[$block['id']] = ['block'=>$block, 'moment'=>$moment['title']];
        }
    }
    foreach ($versions as $blocks) foreach ($blocks as $id => $block) {
        if ($block['type'] === 'question') $order[$id] ??= ['block'=>$block, 'moment'=>null];
    }
    $answers = [];
    foreach (trailQuery($db, "SELECT student, block, choice, correct, phase, support FROM trail_attempts
        WHERE trail=? AND student IN ($in) ORDER BY student, block, number", [$trail, ...$ids]) as $attempt) {
        $answers[$attempt['block']][$attempt['student']][] = $attempt;
    }

    $questions = [];
    foreach ($order as $id => ['block'=>$block, 'moment'=>$moment]) {
        $outcomes = []; $directWithSupport = []; $wrong = [];
        foreach ($students as $sid => $name) {
            $mine = $answers[$id][$sid] ?? [];
            $done = $settled[$sid] ?? [];
            $outcomes[$sid] = trailOutcome($mine, $done === true || in_array($id, $done, true));
            if ($outcomes[$sid] === 'direct' && (int)$mine[0]['support']) {
                $directWithSupport[$sid] = true;
            }
            $seen = $versions[$sid][$id] ?? $block;
            foreach ($mine as $attempt) {
                if ((int)$attempt['correct']) continue;
                $label = trailResultAnswerHtml($seen, $attempt['choice']);
                $wrong[$label]['answers'] = ($wrong[$label]['answers'] ?? 0) + 1;
                $wrong[$label]['pupils'][$sid] = true;
            }
        }
        $counts = array_count_values($outcomes) + array_fill_keys(array_keys(TRAIL_OUTCOMES), 0);
        uasort($wrong, static fn($a, $b) => count($b['pupils']) <=> count($a['pupils']) ?: $b['answers'] <=> $a['answers']);
        $questions[] = [
            'id'=>$id, 'prompt'=>trailQuestionProjection($block)['prompt'], 'moment'=>$moment,
            'correct'=>trailResultAnswerHtml($block, null), 'outcomes'=>$outcomes, 'counts'=>$counts,
            'directWithSupport'=>$directWithSupport,
            'reached'=>count($students) - $counts['none'],
            'later'=>$counts['retry'] + $counts['review'] + $counts['support'],
            'wrong'=>array_map(static fn($entry) => ['answers'=>$entry['answers'], 'pupils'=>count($entry['pupils'])], $wrong),
        ];
    }
    return ['started'=>count($versions), 'questions'=>$questions];
}

// Lowest share solved directly first: that is where the class needs the teacher.
function trailReportByNeed(array $questions): array {
    $share = static fn($q) => $q['reached'] ? $q['counts']['direct'] / $q['reached'] : 2;
    usort($questions, static fn($a, $b) => $share($a) <=> $share($b));
    return $questions;
}

function trailReportTabs(string $assignmentId, string $view): string {
    $html = '<nav class="trail-report-tabs" aria-label="Visning">';
    foreach (['elever'=>'Elever', 'fragor'=>'Frågor', 'matris'=>'Elev × fråga'] as $key => $label) {
        $html .= '<a href="followup.php?'.classroomEscape(http_build_query(['assignment'=>$assignmentId, 'view'=>$key])).'"'.
            ($key === $view ? ' aria-current="page"' : '').'>'.$label.'</a>';
    }
    return $html.'</nav>';
}

function trailReportQuestionsHtml(array $report, array $students): string {
    $count = count($students);
    $html = '<p class="workflow-muted">'.$report['started'].' av '.$count.' '.($count === 1 ? 'elev' : 'elever').
        ' har börjat · andel av dem som nått frågan · lägst andel rätt direkt först</p>';
    $html .= '<div class="table-wrap"><table class="trail-report"><thead><tr><th>Fråga</th><th>Rätt direkt</th><th>Löst senare</th><th>Olöst</th><th>Vanligaste felsvar</th></tr></thead><tbody>';
    foreach (trailReportByNeed($report['questions']) as $q) {
        $c = $q['counts'];
        $ways = [];
        foreach (['direct', 'retry', 'review', 'support'] as $code) if ($c[$code]) $ways[] = $c[$code].' '.TRAIL_OUTCOMES[$code][1];
        $html .= '<tr><td><details><summary><b>'.classroomEscape($q['prompt']).'</b>'.
            ($q['moment'] !== null ? ' <span class="workflow-muted">· '.classroomEscape($q['moment']).'</span>' : '').'</summary><ul class="trail-report-answers">';
        $html .= '<li>'.$q['correct'].' (rätt)'.($ways ? ' – '.implode(', ', $ways) : '').'</li>';
        foreach ($q['wrong'] as $label => $entry) {
            $html .= '<li>'.$label.' – '.$entry['answers'].' svar'.
                ($entry['pupils'] > 1 ? ' från '.$entry['pupils'].' elever' : '').'</li>';
        }
        $html .= '</ul>';
        $names = [];
        foreach (['unresolved'=>'Olöst', 'support'=>'Efter stödtext'] as $code => $label) {
            foreach ($q['outcomes'] as $sid => $outcome) {
                if ($outcome === $code) $names[] = '<span class="trail-report-chip">'.$label.': '.classroomEscape($students[$sid]).'</span>';
            }
        }
        if ($names) $html .= '<p class="trail-report-chips">'.implode('', $names).'</p>';
        $share = $q['reached'] ? (int)round(100 * $c['direct'] / $q['reached']) : 0;
        $top = array_key_first($q['wrong']);
        $withSupport = count($q['directWithSupport']);
        $html .= '</details></td><td class="trail-report-share"><span class="trail-report-bar'.($share < 70 ? ' low' : '').'" aria-hidden="true"><i style="width:'.$share.'%"></i></span>'.
            ($q['reached'] ? $c['direct'].' av '.$q['reached'] : '–').
            ($withSupport ? '<br><span class="workflow-muted">'.$withSupport.' med stödtext</span>' : '').
            '</td><td>'.$q['later'].'</td><td>'.$c['unresolved'].'</td><td>'.
            ($top === null ? '–' : $top.' ('.$q['wrong'][$top]['pupils'].')').'</td></tr>';
    }
    if (!$report['questions']) $html .= '<tr><td colspan="5">Lärstigen har inga frågor.</td></tr>';
    return $html.'</tbody></table></div><p class="trail-report-legend">Rätt direkt = rätt på första försöket, även med stödtext. Löst senare = efter omförsök, i repetitionen eller efter stödtext. Olöst = eleven gick vidare utan rätt svar.</p>';
}

function trailReportMatrixHtml(array $report, array $students): string {
    $html = '<div class="table-wrap"><table class="trail-report-matrix"><thead><tr><th scope="col">Elev</th>';
    foreach ($report['questions'] as $index => $q) {
        $html .= '<th scope="col"><abbr title="'.classroomEscape($q['prompt']).'">F'.($index + 1).'</abbr></th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($students as $sid => $name) {
        $html .= '<tr><th scope="row">'.classroomEscape($name).'</th>';
        foreach ($report['questions'] as $q) {
            $withSupport = isset($q['directWithSupport'][$sid]);
            [$mark, $label] = $withSupport ?
                TRAIL_DIRECT_WITH_SUPPORT : TRAIL_OUTCOMES[$q['outcomes'][$sid]];
            $html .= '<td class="o o-'.$q['outcomes'][$sid].'" title="'.$label.'"><span aria-hidden="true"'.($withSupport ? ' class="trail-support-mark"' : '').'>'.$mark.'</span><span class="trail-report-hidden">'.$label.'</span></td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div><p class="trail-report-legend">';
    foreach (TRAIL_OUTCOMES as $code => [$mark, $label]) {
        $html .= '<span><b class="o-'.$code.'">'.$mark.'</b> '.$label.'</span>';
        if ($code === 'direct') {
            [$supportMark, $supportLabel] = TRAIL_DIRECT_WITH_SUPPORT;
            $html .= '<span><b class="o-direct trail-support-mark">'.$supportMark.'</b> '.$supportLabel.'</span>';
        }
    }
    return $html.'</p><ol class="trail-report-key">'.implode('', array_map(static fn($q) => '<li>'.classroomEscape($q['prompt']).'</li>', $report['questions'])).'</ol>';
}
