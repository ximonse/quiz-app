<?php
// Review warnings for a trail draft (stage 6.5, roadmap I). Only patterns a machine can
// see; they never block saving or publishing. The same function feeds larstig_validate
// and the editor, so the teacher and the AI see the same list.

// mbstring is not available everywhere the app runs (see classroomFold), so UTF-8 by hand.
function trailWarnLower(string $text): string {
    return strtr(strtolower($text), ['Å'=>'å','Ä'=>'ä','Ö'=>'ö','É'=>'é','Ü'=>'ü','Ø'=>'ø','Æ'=>'æ']);
}
function trailWarnLength(string $text): int {
    return preg_match_all('/./us', $text);
}

function trailWarnEnding(string $word): string {
    return preg_replace('/^.*?(.{5})$/us', '$1', $word);
}

// Edit distance counted in words: how many words must be added, removed or swapped.
function trailWarnWordEdits(array $a, array $b): int {
    $row = range(0, count($b));
    foreach ($a as $i => $word) {
        $next = [$i + 1];
        foreach ($b as $j => $other) $next[] = min($row[$j + 1] + 1, $next[$j] + 1, $row[$j] + ($word === $other ? 0 : 1));
        $row = $next;
    }
    return $row[count($b)];
}

function trailWarnWords(string $text): array {
    $text = trailWarnLower(strip_tags($text));
    return preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
}

// Word sequences of length $n, joined, for verbatim comparisons.
function trailWarnGrams(string $text, int $n): array {
    $words = trailWarnWords($text);
    $grams = [];
    for ($i = 0; $i + $n <= count($words); $i++) $grams[implode(' ', array_slice($words, $i, $n))] = true;
    return $grams;
}

function trailWarnShares(string $text, array $grams, int $n): bool {
    return (bool)array_intersect_key(trailWarnGrams($text, $n), $grams);
}

function trailWarnings(array $document): array {
    $warnings = [];
    $warn = static function (string $code, string $message, ?string $block = null) use (&$warnings) {
        $warnings[] = ['code'=>$code, 'message'=>$message] + ($block === null ? [] : ['block'=>$block]);
    };
    $notes = implode("\n", $document['draftNotes'] ?? []);
    if (!preg_match('/lärandekontrakt|det avgörande/iu', $notes)) {
        $warn('contract_missing', 'Lärandekontraktet saknas i draftNotes. Skriv vad eleven ska lära sig och det avgörande före elevtexten (D27).');
    }

    $title = $document['title'] ?? '';
    $texts = ''; $types = [];
    foreach ($document['moments'] as $moment) foreach ($moment['blocks'] as $block) {
        if (in_array($block['type'], ['text', 'introduction'], true)) $texts .= "\n".($block['body'] ?? '');
        if ($block['type'] === 'question') $types[$block['source']['quizType'] ?? ''] = true;
    }
    $textGrams3 = trailWarnGrams($texts, 3);
    $textGrams8 = trailWarnGrams($texts, 8);
    $taught = array_fill_keys(trailWarnWords($texts.' '.$title), true);
    $concepts = [];
    foreach (array_keys($taught) as $word) if (trailWarnLength($word) >= 8) $concepts[trailWarnEnding($word)] = true;

    foreach ($document['moments'] as $moment) {
        $answers = [];
        foreach ($moment['blocks'] as $block) {
            $id = $block['id'] ?? null;
            if ($block['type'] === 'introduction') {
                $first = trim(strtok($block['body'] ?? '', "\n.") ?: '');
                if ($title !== '' && trailWarnLower($first) === trailWarnLower(trim($title))) {
                    $warn('intro_repeats_title', 'Inledningen upprepar bara lärstigens titel.', $id);
                }
                $body = trailWarnLower($block['body'] ?? '');
                foreach (['order'=>'/\bordning|\bordna\b/u', 'sort'=>'/\bsortera/u'] as $type => $pattern) {
                    if (preg_match($pattern, $body) && empty($types[$type])) {
                        $warn('intro_missing_task', 'Inledningen nämner en uppgift ('.($type === 'order' ? 'ordning' : 'sortering').') som inte finns i lärstigen.', $id);
                    }
                }
            }
            if ($block['type'] === 'conclusion') {
                $next = $block['nextAction'] ?? '';
                if (preg_match('/\b(knapp\w*|klicka\w*|tryck på|Nästa|Slutför|Fortsätt)\b/u', $next)) {
                    $warn('next_action_app', 'Nästa handling hänvisar till appens knappar. Skriv vad eleven gör efter lektionen.', $id);
                }
                $all = ($block['summary'] ?? '').' '.$next;
                if (empty($document['settings']['repeatWrongAtEnd']) && preg_match('/repeti|repeter|sista fråg/iu', $all)) {
                    $warn('conclusion_repetition', 'Avslutningen talar om repetition eller sista frågan, men repetitionen är avstängd.', $id);
                }
            }
            if ($block['type'] !== 'question') continue;
            $item = $block['source']['item'] ?? [];
            $type = $block['source']['quizType'] ?? '';
            $prompt = (string)($item['question'] ?? $item['concept'] ?? $item['sentence'] ?? '');
            if ($prompt !== '' && trailWarnShares($prompt, $textGrams8, 8)) {
                $warn('prompt_copies_text', 'Frågan återger ordagrant en mening ur lärtexten. Byt till ett nytt exempel.', $id);
            }
            if (!in_array($type, ['fact', 'glossary'], true)) continue;
            $correct = (string)($item['description'] ?? $item['translation'] ?? '');
            $wrong = array_map('strval', $item['wrong_options'] ?? []);
            if ($correct === '' || !$wrong) continue;
            $answers[] = trailWarnLower(trim($correct));
            $longest = max(array_map('trailWarnLength', $wrong));
            if (trailWarnLength($correct) >= 1.5 * $longest && trailWarnLength($correct) - $longest >= 15) {
                $warn('correct_longest', 'Rätt svar är tydligt längre än felsvaren och kan väljas utan att kunna.', $id);
            }
            $echoes = static fn(string $option) => trailWarnShares($option, $textGrams3, 3);
            if ($echoes($correct) && !array_filter($wrong, $echoes)) {
                $warn('correct_quotes_text', 'Rätt svar upprepar en fras ur lärtexten som felsvaren saknar.', $id);
            }
            $options = [$correct, ...$wrong];
            // Word order matters: swapped pairs ("A är X. B är Y." / "A är Y. B är X.") are deliberate.
            foreach ($options as $a => $left) foreach (array_slice($options, $a + 1) as $right) {
                // Short options often differ in exactly the word that matters; long ones become hard to tell apart.
                $l = trailWarnWords($left); $r = trailWarnWords($right);
                if (min(count($l), count($r)) >= 6 && trailWarnWordEdits($l, $r) <= 1) {
                    $warn('options_alike', 'Två svarsalternativ skiljer sig bara på ett ord: "'.$left.'" och "'.$right.'".', $id);
                }
            }
            // A term built like a concept the text teaches (fryspunkt beside smältpunkt) but never taught itself.
            $untaught = [];
            foreach (array_unique(trailWarnWords(implode(' ', $options).' '.$prompt)) as $word) {
                if (trailWarnLength($word) < 7 || isset($taught[$word])) continue;
                $ending = trailWarnEnding($word);
                if (isset($concepts[$ending])) $untaught[] = $word;
            }
            if ($untaught) {
                $warn('untaught_term', 'Begrepp som liknar ett i lärtexten men inte lärs ut: '.implode(', ', $untaught).'. Lär ut dem eller ta bort dem.', $id);
            }
        }
        if (count($answers) >= 3 && count(array_unique($answers)) === 1) {
            $warn('same_answer', 'Alla frågor i momentet "'.($moment['title'] ?? '').'" har samma rätta svar.');
        }
    }
    return $warnings;
}
