<?php
// Bulk actions for the teacher's content library: one POST carries several
// picked rows. Ownership of every picked row is checked before the first write,
// as in classroomAdminAction()'s reset_many. A row the app must refuse (a trail
// with pupil work, a revision that moved) is skipped with its reason instead of
// failing the whole batch, so one blocked row never hides what the other rows
// did. A trail whose revision has not been walked as a pupil is published all
// the same and counted, so the receipt can say it reached the pupils untried
// (D30).
require_once __DIR__.'/quiz-tags.php';

const LIBRARY_BULK_LIMIT = 250;

/** Picked rows as [['kind'=>'quiz'|'trail','id'=>string,'revision'=>string], ...]. */
function libraryBulkPicks(array $post): array {
    $picked = $post['picked'] ?? [];
    if (!is_array($picked) || !$picked) throw new DomainException('Markera minst en rad i listan.');
    if (count($picked) > LIBRARY_BULK_LIMIT) throw new DomainException('Markera högst '.LIBRARY_BULK_LIMIT.' rader i samma åtgärd.');
    $picks = [];
    foreach ($picked as $value) {
        if (!is_string($value)) throw new DomainException('Markeringen kunde inte läsas. Ladda om sidan.');
        $parts = explode(':', $value);
        if (count($parts) !== 3 || !in_array($parts[0], ['quiz','trail'], true) ||
            !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $parts[1]) || !preg_match('/^[a-f0-9]{8,128}$/D', $parts[2])) {
            throw new DomainException('Markeringen kunde inte läsas. Ladda om sidan.');
        }
        $picks[$parts[0].':'.$parts[1]] = ['kind'=>$parts[0], 'id'=>$parts[1], 'revision'=>$parts[2]];
    }
    return array_values($picks);
}

/** Tag labels from one text field, validated the same way the MCP tool validates them. */
function libraryBulkTags(mixed $value, string $field): array {
    $text = is_string($value) ? trim($value) : '';
    if ($text === '') return [];
    if (strlen($text) > 500) throw new DomainException('Taggarna får vara högst 500 tecken.');
    $labels = array_values(quizTagLabels($text));
    if (count($labels) > 50) throw new DomainException('Ange högst 50 taggar att '.$field.'.');
    return $labels;
}

/**
 * Run one bulk action. Returns the receipt text for the teacher. Nothing is
 * written when a picked row belongs to someone else: that is tampering or a
 * stale page, not an everyday refusal.
 */
/** $published fylls med "kind:id" för det som faktiskt publicerades, så sidan
 *  kan fråga vilka som ska få det direkt efteråt. */
function libraryBulkRun(string $teacher, array $post, ?array &$published = null): string {
    $published = [];
    $action = (string)($post['bulk'] ?? '');
    if (!in_array($action, ['delete','archive','restore','unpublish','publish','tag'], true)) throw new DomainException('Okänd åtgärd.');
    $picks = libraryBulkPicks($post);
    $quizPicks = array_values(array_filter($picks, static fn(array $pick) => $pick['kind'] === 'quiz'));
    $trailPicks = array_values(array_filter($picks, static fn(array $pick) => $pick['kind'] === 'trail'));

    $add = $action === 'tag' ? libraryBulkTags($post['tag_add'] ?? null, 'lägga till') : [];
    $remove = $action === 'tag' ? libraryBulkTags($post['tag_remove'] ?? null, 'ta bort') : [];
    if ($action === 'tag' && !$add && !$remove) throw new DomainException('Skriv minst en tagg att lägga till eller ta bort.');

    $staged = false; // True when a published quiz got its tags as a pending edit.
    $unreviewed = []; // Titles of the trails published without a completed preview.
    $done = [];      // Titles of the rows the action changed.
    $skipped = [];   // "Titel: anledning" per row the app refused.
    $titles = [];

    // --- Quizzes ---------------------------------------------------------
    if ($quizPicks) {
        require_once __DIR__.'/../ai/quiz-service.php';
        $stored = aiRead(QUIZZES_FILE);
        foreach ($quizPicks as $pick) {
            // Same answer for an unknown and someone else's quiz.
            $quiz = aiOwn($stored, $pick['id'], $teacher);
            $titles['quiz:'.$pick['id']] = (string)(aiEffectiveQuiz($quiz)['title'] ?? 'Quiz');
        }
        if (in_array($action, ['archive','restore','unpublish'], true)) {
            foreach ($quizPicks as $pick) {
                $title = $titles['quiz:'.$pick['id']];
                try {
                    if ($action === 'unpublish') aiUnpublishQuiz($pick['id'], $teacher);
                    else aiArchiveQuiz($pick['id'], $teacher, $action === 'archive');
                    $done[] = $title;
                } catch (QuizAiError $e) { $skipped[] = $title.': '.rtrim($e->getMessage(), '.'); }
            }
        } elseif ($action === 'delete') {
            $ids = array_column($quizPicks, 'id');
            $removed = updateJSONLocked(QUIZZES_FILE, static function (&$quizzes) use ($ids, $teacher) {
                $gone = [];
                foreach ($ids as $id) {
                    if (($quizzes[$id]['teacher_id'] ?? '') !== $teacher) continue;
                    unset($quizzes[$id]);
                    $gone[] = $id;
                }
                return $gone;
            });
            foreach ($quizPicks as $pick) {
                if (in_array($pick['id'], $removed, true)) $done[] = $titles['quiz:'.$pick['id']];
                else $skipped[] = $titles['quiz:'.$pick['id']].': kunde inte raderas, ladda om sidan';
            }
        } elseif ($action === 'publish') {
            foreach ($quizPicks as $pick) {
                $title = $titles['quiz:'.$pick['id']];
                if (aiReviewState($stored[$pick['id']]) === 'published') { $skipped[] = $title.': redan publicerat'; continue; }
                try { aiPublishQuiz($pick['id'], $teacher, $pick['revision']); $done[] = $title; $published[] = 'quiz:'.$pick['id']; }
                catch (QuizAiError $e) { $skipped[] = $title.': '.rtrim($e->getMessage(), '.'); }
            }
        } else {
            // Tags are staged like every other quiz edit: a published quiz keeps
            // showing its published version to pupils until the teacher publishes.
            $changed = updateJSONLocked(QUIZZES_FILE, static function (&$quizzes) use ($quizPicks, $teacher, $add, $remove) {
                $result = [];
                foreach ($quizPicks as $pick) {
                    $quiz = $quizzes[$pick['id']] ?? null;
                    if (($quiz['teacher_id'] ?? '') !== $teacher) { $result[$pick['id']] = 'ladda om sidan'; continue; }
                    if (aiArchived($quiz)) { $result[$pick['id']] = 'arkiverat, återställ det först'; continue; }
                    if (!hash_equals(aiRevision($quiz), $pick['revision'])) { $result[$pick['id']] = 'quizet ändrades, ladda om sidan'; continue; }
                    $tags = quizTagLabels((string)(aiEffectiveQuiz($quiz)['tags'] ?? ''));
                    $edited = $tags;
                    foreach ($remove as $label) unset($edited[quizTagKey($label)]);
                    foreach ($add as $label) $edited[quizTagKey($label)] ??= $label;
                    if ($edited === $tags) { $result[$pick['id']] = 'taggarna fanns redan'; continue; }
                    $text = implode(', ', $edited);
                    if (strlen($text) > 500) { $result[$pick['id']] = 'för många taggar på quizet'; continue; }
                    aiStageDocument($quiz, ['tags'=>$text]);
                    $quizzes[$pick['id']] = $quiz;
                    $result[$pick['id']] = true;
                }
                return $result;
            });
            foreach ($quizPicks as $pick) {
                $title = $titles['quiz:'.$pick['id']];
                if (($changed[$pick['id']] ?? null) === true) { $done[] = $title; $staged = true; }
                else $skipped[] = $title.': '.($changed[$pick['id']] ?? 'kunde inte ändras');
            }
        }
    }

    // --- Learning trails -------------------------------------------------
    if ($trailPicks) {
        require_once __DIR__.'/larstig.php';
        $db = trailDb();
        $rows = [];
        foreach ($trailPicks as $pick) {
            // trailGet() answers the same way for an unknown and someone else's trail.
            $rows[$pick['id']] = trailGet($db, $pick['id'], $teacher);
            $titles['trail:'.$pick['id']] = (string)(json_decode($rows[$pick['id']]['draft'], true)['title'] ?? 'Lärstig');
        }
        foreach ($trailPicks as $pick) {
            $title = $titles['trail:'.$pick['id']];
            $row = $rows[$pick['id']];
            try {
                if ($action === 'tag') {
                    // Taggen sitter på hyllan, inte i dokumentet: utkastets
                    // revision rörs inte, så den behöver inte stämma här.
                    if ($row['archived']) { $skipped[] = $title.': arkiverad, återställ den först'; continue; }
                    $tags = trailTags($row);
                    $edited = $tags;
                    foreach ($remove as $label) unset($edited[quizTagKey($label)]);
                    foreach ($add as $label) $edited[quizTagKey($label)] ??= $label;
                    if ($edited === $tags) { $skipped[] = $title.': taggarna fanns redan'; continue; }
                    trailWriteTags($db, $teacher, $pick['id'], array_values($edited));
                    $done[] = $title;
                    continue;
                }
                if ($action === 'delete') { trailDelete($db, $teacher, $pick['id'], $pick['revision']); }
                elseif ($action === 'archive') {
                    if ($row['archived']) { $skipped[] = $title.': redan arkiverad'; continue; }
                    trailArchive($db, $teacher, $pick['id'], true);
                } elseif ($action === 'restore') {
                    if (!$row['archived']) { $skipped[] = $title.': inte arkiverad'; continue; }
                    trailArchive($db, $teacher, $pick['id'], false);
                } elseif ($action === 'unpublish') {
                    if ($row['archived']) { $skipped[] = $title.': arkiverad, återställ den först'; continue; }
                    if (!$row['published']) { $skipped[] = $title.': inte publicerad'; continue; }
                    trailHide($db, $teacher, $pick['id'], false);
                } else {
                    if ($row['archived']) { $skipped[] = $title.': arkiverad, återställ den först'; continue; }
                    if ($row['published'] === $row['draft_revision']) { $skipped[] = $title.': redan publicerad'; continue; }
                    // Genomgången som elev spärrar inte längre: knappens ruta
                    // säger hur många som är oprovade, och kvittot upprepar det.
                    if (!trailReviewed($db, $pick['id'], $pick['revision'])) $unreviewed[] = $title;
                    trailPublish($db, $teacher, $pick['id'], $pick['revision'], false, true);
                    $published[] = 'trail:'.$pick['id'];
                }
                $done[] = $title;
            } catch (QuizAiError $e) { $skipped[] = $title.': '.rtrim($e->getMessage(), '.'); }
        }
    }

    $verb = ['delete'=>'raderade', 'archive'=>'arkiverade', 'restore'=>'återställda', 'unpublish'=>'avpublicerade',
        'publish'=>'publicerade', 'tag'=>'fick nya taggar'][$action];
    $receipt = $done ? count($done).' '.($action === 'tag' ? 'markerade '.$verb : $verb).': '.implode(', ', $done).'.'
        : 'Inget ändrades.';
    if ($skipped) $receipt .= ' Hoppade över '.count($skipped).': '.implode('; ', $skipped).'.';
    if ($unreviewed) {
        $receipt .= ' '.count($unreviewed).' publicerades utan att du gått igenom versionen som elev: '.implode(', ', $unreviewed).'.';
    }
    // Lärstigarnas taggar syns direkt; bara quizens ligger som utkast.
    if ($staged) $receipt .= ' Taggarna ligger som utkast på publicerade quiz tills du publicerar dem igen.';
    return $receipt;
}
