<?php
require_once __DIR__.'/../ai/common.php';
require_once __DIR__.'/../ai/validation.php';
require_once __DIR__.'/quiz-tags.php';

function trailId(): string { return bin2hex(random_bytes(16)); }

// Spoken language for trail content. The app interface stays Swedish.
const TRAIL_LANGUAGES = ['sv','en','uk'];
const TRAIL_AREA_LABEL = ['sv'=>'Område','en'=>'Area','uk'=>'Область'];

function trailLanguage(array $document): string {
    $language = $document['settings']['language'] ?? 'sv';
    return in_array($language,TRAIL_LANGUAGES,true) ? $language : 'sv';
}

// How the teacher uses the trail. A trail without a use reads as a lesson.
const TRAIL_USES = ['lesson'=>'Lektion','homework'=>'Läxa','extra'=>'Extrauppgift','challenge'=>'Utmaning','explore'=>'Lär dig mer'];

function trailUse(array $document): ?string {
    $use = $document['settings']['use'] ?? null;
    return isset(TRAIL_USES[$use]) ? $use : null;
}

// The purpose page heading is the author's answer to "why learn this?", not the question itself.
// Older trails and new moments carry the editor's own name for the module, so they keep the question.
function trailPurposeHeading(array $moment): string {
    $title = trim($moment['title'] ?? '');
    return $title === '' || $title === 'Syfte' ? 'Varför lära sig det här?' : $title;
}

// The lesson keeps its own word for the goals; the other uses are not tied to a lesson.
function trailGoalHeading(array $document): string {
    return in_array(trailUse($document),[null,'lesson'],true) ? 'Lektionsmål' : 'Lärmål';
}

function trailDb(bool $readOnly = false): PDO {
    $directory = getenv('LARSTIG_DATA_DIR');
    $dir = $directory ? realpath($directory) : false;
    $root = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__));
    if (!$dir || !$root || !is_dir($dir) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new QuizAiError('Lärstig behöver en konfigurerad databas.', 503);
    }
    $normalize = static fn(string $path): string => strtolower(str_replace('\\', '/', $path)).'/';
    $file = $dir.DIRECTORY_SEPARATOR.'larstig.sqlite3';
    if (is_link($file)) {
        throw new QuizAiError('Lärstigs databasfil får inte vara en symbolisk länk.', 503);
    }
    if (str_starts_with($normalize($dir), $normalize($root))) {
        $managed = dirname(__DIR__).'/data/larstig-private';
        $rules = $managed.'/.htaccess';
        if (is_link($managed) || realpath($managed) !== $dir || is_link($rules) ||
            trim((string)@file_get_contents($rules)) !== 'Require all denied') {
            throw new QuizAiError('Använd den webbspärrade katalogen för Lärstigs databas.', 503);
        }
    }
    if ($readOnly && !is_file($file)) {
        throw new QuizAiError('Lärstigs databas är inte tillgänglig.', 503);
    }
    $options = $readOnly ? [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY] : [];
    $db = new PDO('sqlite:'.$file, options: $options);
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    if ($readOnly) return $db;
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 0) {
        trailTransaction($db, static function () use ($db) {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() !== 0) return;
            $db->exec("
                CREATE TABLE IF NOT EXISTS trails (
                    id TEXT PRIMARY KEY, teacher TEXT NOT NULL, draft TEXT NOT NULL,
                    draft_revision TEXT NOT NULL, published TEXT
                );
                CREATE TABLE IF NOT EXISTS trail_versions (
                    id TEXT PRIMARY KEY, trail TEXT NOT NULL REFERENCES trails(id), document TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS trail_sessions (
                    trail TEXT NOT NULL REFERENCES trails(id), student TEXT NOT NULL,
                    version TEXT NOT NULL REFERENCES trail_versions(id), revision INTEGER NOT NULL,
                    state TEXT NOT NULL, PRIMARY KEY (trail,student)
                );
                CREATE TABLE IF NOT EXISTS trail_attempts (
                    trail TEXT NOT NULL, student TEXT NOT NULL, block TEXT NOT NULL,
                    number INTEGER NOT NULL, choice TEXT NOT NULL, correct INTEGER NOT NULL, created INTEGER NOT NULL,
                    PRIMARY KEY (trail,student,block,number),
                    FOREIGN KEY (trail,student) REFERENCES trail_sessions(trail,student)
                );
                CREATE TABLE IF NOT EXISTS trail_receipts (
                    trail TEXT NOT NULL, student TEXT NOT NULL, request TEXT NOT NULL, fingerprint TEXT NOT NULL,
                    PRIMARY KEY (trail,student,request),
                    FOREIGN KEY (trail,student) REFERENCES trail_sessions(trail,student)
                );
                CREATE INDEX IF NOT EXISTS trail_teacher ON trails(teacher);
                PRAGMA user_version=1;
            ");
        });
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) {
        trailTransaction($db, static function () use ($db) {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 1) {
                $db->exec("ALTER TABLE trail_attempts ADD COLUMN phase TEXT NOT NULL DEFAULT 'work';
                    ALTER TABLE trail_attempts ADD COLUMN support INTEGER NOT NULL DEFAULT 0;
                    PRAGMA user_version=2");
            }
        });
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 2) {
        trailTransaction($db,static function () use ($db) {
            if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 2) {
                $db->exec("ALTER TABLE trails ADD COLUMN archived INTEGER NOT NULL DEFAULT 0;
                    CREATE TABLE trail_draft_receipts (
                        teacher TEXT NOT NULL, request TEXT NOT NULL, hash TEXT NOT NULL,
                        response TEXT NOT NULL, PRIMARY KEY (teacher,request)
                    );
                    PRAGMA user_version=3");
            }
        });
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() !== 3) {
        throw new QuizAiError('Lärstigs databasversion stöds inte.', 503);
    }
    // Keep the additive list metadata compatible with older builds during rollback.
    $hasDraftDates = static fn() => (bool)$db->query("SELECT 1 FROM pragma_table_info('trails') WHERE name='created_at'")->fetchColumn();
    if (!$hasDraftDates()) {
        trailTransaction($db, static function () use ($db, $hasDraftDates) {
            if (!$hasDraftDates()) {
                $db->exec('ALTER TABLE trails ADD COLUMN created_at INTEGER;
                    ALTER TABLE trails ADD COLUMN updated_at INTEGER');
            }
        });
    }
    // Taggarna är additiva på samma sätt: en äldre version av koden kan läsa
    // databasen vidare efter en rollback, bara utan taggarna.
    $hasTags = static fn() => (bool)$db->query("SELECT 1 FROM pragma_table_info('trails') WHERE name='tags'")->fetchColumn();
    if (!$hasTags()) {
        trailTransaction($db, static function () use ($db, $hasTags) {
            if (!$hasTags()) $db->exec("ALTER TABLE trails ADD COLUMN tags TEXT NOT NULL DEFAULT ''");
        });
    }
    return $db;
}

function trailTransaction(PDO $db, callable $work): mixed {
    $db->exec('BEGIN IMMEDIATE');
    try {
        $value = $work();
        $db->exec('COMMIT');
        return $value;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function trailTeacherList(PDO $db, string $teacher): array {
    return trailQuery($db, 'SELECT id,draft,published,draft_revision,archived,created_at,updated_at,tags
        FROM trails WHERE teacher=? ORDER BY rowid DESC', [$teacher])->fetchAll(PDO::FETCH_ASSOC);
}

// Taggarna är lärarens egen sortering på hyllan, som arkiveringen, och ligger
// utanför lärstigsdokumentet. En ny tagg ändrar därför varken den publicerade
// versionen, utkastets revision eller kravet på förhandsgranskning. Se D29.
const TRAIL_TAGS_LENGTH = 500;
const TRAIL_TAGS_LIMIT = 50;

/** Distinkta etiketter för en rad ur trails, i samma form som quizens taggar. */
function trailTags(array $trail): array {
    return quizTagLabels((string)($trail['tags'] ?? ''));
}

/** Etiketterna som en lagrad rad, eller ett fel innan något skrivs. */
function trailTagText(array $labels): string {
    if (count($labels) > TRAIL_TAGS_LIMIT) throw new QuizAiError('Ange högst '.TRAIL_TAGS_LIMIT.' taggar på en lärstig.');
    $text = implode(', ', $labels);
    if (strlen($text) > TRAIL_TAGS_LENGTH) throw new QuizAiError('Taggarna får vara högst '.TRAIL_TAGS_LENGTH.' tecken.');
    return $text;
}

function trailWriteTags(PDO $db, string $teacher, string $id, array $labels): string {
    $text = trailTagText($labels);
    $trail = trailGet($db, $id, $teacher);
    if ($trail['archived']) throw new QuizAiError('Lärstigen är arkiverad. Återställ den först.', 409);
    trailQuery($db, 'UPDATE trails SET tags=? WHERE id=? AND teacher=?', [$text, $id, $teacher]);
    return $text;
}

function trailPublicationState(array $trail): string {
    return match (true) {
        (bool)$trail['archived'] => 'archived',
        !$trail['published'] => 'draft',
        $trail['published'] !== $trail['draft_revision'] => 'changed',
        default => 'published',
    };
}

function trailQuery(PDO $db, string $sql, array $params = []): PDOStatement {
    $query = $db->prepare($sql);
    $query->execute($params);
    return $query;
}

function trailRow(PDO $db, string $sql, array $params): ?array {
    return trailQuery($db, $sql, $params)->fetch(PDO::FETCH_ASSOC) ?: null;
}

function trailGet(PDO $db, string $id, string $teacher): array {
    $row = trailRow($db, 'SELECT * FROM trails WHERE id=? AND teacher=?', [$id,$teacher]);
    if (!$row) throw new QuizAiError('Lärstigen är inte tillgänglig.',404);
    return $row;
}

// Archiving is the teacher's own shelf state and does not reach the pupil, who
// finds the trail under Tidigare. Unpublishing stops new starts, while a
// started session keeps its own version and remains visible.
function trailAssignmentContent(PDO $db, string $id, string $teacher, ?string $student): ?array {
    // archived följer med, så elevsidan kan lägga en arkiverad lärstig under
    // Tidigare i stället för bland dagens uppgifter. Åtkomsten rörs inte.
    $row = trailRow($db, 'SELECT v.document, s.state, t.archived FROM trails t
        LEFT JOIN trail_sessions s ON s.trail=t.id AND s.student=?
        JOIN trail_versions v ON v.trail=t.id AND v.id=COALESCE(s.version, t.published)
        WHERE t.id=? AND t.teacher=?',
        [$student, $id, $teacher]);
    if (!$row) return null;
    $document = json_decode($row['document'], true, flags: JSON_THROW_ON_ERROR);
    $state = $row['state'] === null ? null : json_decode($row['state'], true, flags: JSON_THROW_ON_ERROR);
    $content = ['title'=>$document['title'], 'archived'=>!empty($row['archived']),
        'progress'=>$state === null ? 'new' : (!empty($state['finished']) ? 'done' : 'started')];
    if ($state === null) return $content;
    // The teacher's columns (6.2): how far the pupil got in the version they work in.
    $results = array_count_values(array_values($state['results'] ?? []));
    $answers = trailRow($db, 'SELECT COUNT(*) AS answers, COUNT(DISTINCT block) AS reached, MAX(created) AS last
        FROM trail_attempts WHERE trail=? AND student=?', [$id, $student]);
    return $content + [
        'questions'=>count(array_filter(trailBlocks($document), static fn($block) => $block['type'] === 'question')),
        'solved'=>$results['correct'] ?? 0, 'unresolved'=>$results['unresolved'] ?? 0,
        'reached'=>(int)$answers['reached'], 'answers'=>(int)$answers['answers'],
        'last'=>$answers['last'] === null ? null : (int)$answers['last'],
    ];
}

function trailDraftKeyOrder(mixed $value): mixed {
    if (!is_array($value)) return $value;
    ksort($value);
    return array_map('trailDraftKeyOrder',$value);
}

function trailComparableDraft(array $document, array $originalBlocks = []): array {
    foreach ($document['moments'] as &$moment) {
        foreach ($moment['blocks'] as &$block) {
            unset($block['choiceSalt']);
            // The editor export omits the origin of an imported quiz item.
            $origin = $originalBlocks[$block['id']]['sourceOrigin'] ?? null;
            if ($origin !== null) $block['sourceOrigin'] ??= $origin;
        }
        unset($block);
    }
    return trailDraftKeyOrder($document);
}

function trailSaveDraft(PDO $db, string $teacher, ?string $id, string $revision, array $document): string {
    $draft = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $next = trailId();
    if ($id === null) {
        $id = trailId();
        trailQuery($db, 'INSERT INTO trails (id,teacher,draft,draft_revision,created_at) VALUES (?,?,?,?,?)',
            [$id,$teacher,$draft,$next,time()]);
        return $id;
    }
    $current = trailGet($db,$id,$teacher);
    $previous = json_decode($current['draft'],true,flags:JSON_THROW_ON_ERROR);
    $originalBlocks = array_column(trailBlocks($previous),null,'id');
    if (trailComparableDraft($document,$originalBlocks) === trailComparableDraft($previous)) {
        $draft = $current['draft'];
        $next = $revision;
    }
    $updated = trailQuery($db, 'UPDATE trails SET updated_at=CASE WHEN draft<>? THEN ? ELSE updated_at END,
        draft=?, draft_revision=? WHERE id=? AND teacher=? AND draft_revision=? AND archived=0',
        [$draft,time(),$draft,$next,$id,$teacher,$revision]);
    if (!$updated->rowCount()) throw new QuizAiError('Utkastet har ändrats. Ladda om och granska igen.',409);
    return $id;
}

function trailRecordReview(PDO $db, string $id, string $teacher, string $revision): void {
    // Review receipts are optional for the player and do not change the core schema version.
    // Older builds can still open the database after a code rollback.
    $db->exec('CREATE TABLE IF NOT EXISTS trail_reviews (
        trail TEXT PRIMARY KEY REFERENCES trails(id), revision TEXT NOT NULL
    )');
    trailQuery($db, 'INSERT INTO trail_reviews (trail,revision)
        SELECT id,draft_revision FROM trails WHERE id=? AND teacher=? AND draft_revision=? AND archived=0
        ON CONFLICT(trail) DO UPDATE SET revision=excluded.revision', [$id,$teacher,$revision]);
}

/** Har läraren gått igenom just den här revisionen som elev? */
function trailReviewed(PDO $db, string $id, string $revision): bool {
    return ($_SESSION['trail_preview_complete'][$id] ?? null) === $revision || trailIsReviewed($db,$id,$revision);
}

function trailIsReviewed(PDO $db, string $id, string $revision): bool {
    if (!trailRow($db,"SELECT 1 FROM sqlite_master WHERE type='table' AND name='trail_reviews'",[])) return false;
    return trailRow($db,'SELECT 1 FROM trail_reviews WHERE trail=? AND revision=?',[$id,$revision]) !== null;
}

// The teacher-facing version number: how many versions have been published so far.
function trailVersionNumber(PDO $db, string $id): int {
    return (int)trailRow($db,'SELECT COUNT(*) AS n FROM trail_versions WHERE trail=?',[$id])['n'];
}

// Genomgången som elev är ett råd, inte en spärr: läraren kan alltid publicera
// genom att bekräfta att versionen inte är provad. Varje publiceringsväg måste
// därför säga uttryckligen att läraren bekräftat det. Se D30.
function trailPublish(PDO $db, string $teacher, string $id, string $revision,
    bool $sessionReviewed = false, bool $confirmedUnreviewed = false): void {
    trailTransaction($db, static function () use ($db,$teacher,$id,$revision,$sessionReviewed,$confirmedUnreviewed) {
        trailPublishLocked($db,trailGet($db,$id,$teacher),$revision,$sessionReviewed,$confirmedUnreviewed);
    });
}

function trailPublishLocked(PDO $db, array $row, string $revision,
    bool $sessionReviewed = false, bool $confirmedUnreviewed = false): void {
    if ($row['archived']) throw new QuizAiError('Lärstigen är arkiverad.',409);
    if (!hash_equals($row['draft_revision'],$revision)) {
        throw new QuizAiError('Utkastet har ändrats. Ladda om och granska igen.',409);
    }
    if (!$sessionReviewed && !$confirmedUnreviewed && !trailIsReviewed($db,$row['id'],$revision)) {
        throw new QuizAiError('Genomför förhandsgranskningen av aktuellt utkast före publicering.',409);
    }
    $document = json_decode($row['draft'],true,flags:JSON_THROW_ON_ERROR);
    foreach (trailBlocks($document) as $block) {
        if (($block['resource']['kind'] ?? null) === 'placeholder') {
            throw new QuizAiError('Byt ut resursplatshållarna före publicering.');
        }
    }
    trailQuery($db, 'INSERT OR IGNORE INTO trail_versions (id,trail,document) VALUES (?,?,?)', [$revision,$row['id'],$row['draft']]);
    trailQuery($db, 'UPDATE trails SET published=? WHERE id=? AND teacher=?', [$revision,$row['id'],$row['teacher']]);
}

// Avpublicering tar tillbaka lärstigen från eleverna. Arkivering är lärarens
// egen undanläggning och rör inte publiceringen: eleverna når lärstigen kvar,
// under Tidigare, precis som ett arkiverat quiz. Se D21.
function trailHide(PDO $db, string $teacher, string $id, bool $archive): void {
    if ($archive) { trailArchive($db,$teacher,$id,true); return; }
    trailGet($db,$id,$teacher);
    trailQuery($db,'UPDATE trails SET published=NULL WHERE id=? AND teacher=?',[$id,$teacher]);
}

function trailArchive(PDO $db, string $teacher, string $id, bool $archived): void {
    trailGet($db,$id,$teacher);
    trailQuery($db,'UPDATE trails SET archived=? WHERE id=? AND teacher=?',[(int)$archived,$id,$teacher]);
}

function trailRestore(PDO $db, string $teacher, string $id): void {
    trailArchive($db,$teacher,$id,false);
}

function trailDelete(PDO $db, string $teacher, string $id, string $revision): void {
    trailTransaction($db, static function () use ($db,$teacher,$id,$revision) {
        $trail = trailGet($db,$id,$teacher);
        if (!hash_equals($trail['draft_revision'],$revision)) {
            throw new QuizAiError('Utkastet har ändrats. Ladda om sidan och kontrollera lärstigen före radering.',409);
        }
        if (trailRow($db,'SELECT 1 FROM trail_sessions WHERE trail=? LIMIT 1',[$id])) {
            throw new QuizAiError('En eller flera elever har startat lärstigen. Arkivera den för att bevara deras arbete.',409);
        }
        if (trailRow($db,"SELECT 1 FROM sqlite_master WHERE type='table' AND name='trail_reviews'",[])) {
            trailQuery($db,'DELETE FROM trail_reviews WHERE trail=?',[$id]);
        }
        trailQuery($db,'DELETE FROM trail_versions WHERE trail=?',[$id]);
        trailQuery($db,'DELETE FROM trails WHERE id=? AND teacher=?',[$id,$teacher]);
    });
}

function trailEmptyState(): array {
    return ['position'=>0,'finished'=>false,'feedback'=>null,'attempts'=>0,'results'=>[],'queue'=>[],'completed'=>[],'checks'=>[],
        'supportSeen'=>false];
}

function trailBlocks(array $document): array {
    return array_merge(...array_column($document['moments'],'blocks'));
}

function trailOptions(array $block): array {
    $item = $block['source']['item'];
    $options = [];
    foreach ([$item['description'] ?? $item['translation'], ...$item['wrong_options']] as $label) {
        $id = substr(hash('sha256', $block['choiceSalt'].'|'.$label), 0, 32);
        $options[$id] = $label;
    }
    ksort($options);
    return $options;
}

function trailQuestionProjection(array $block): array {
    $source = $block['source'];
    $item = $source['item'];
    $type = $source['quizType'];
    $question = ['type'=>$type,'prompt'=>$item['question'] ?? $item['concept'] ??
        ($item['sentence'].' — Vad betyder '.$item['word'].'?'),'image'=>$item['image']];
    $shuffle = static function (array $entries) use ($block): array {
        usort($entries,static fn($a,$b)=>strcmp(hash('sha256',$block['choiceSalt'].$a['id']),hash('sha256',$block['choiceSalt'].$b['id'])));
        return $entries;
    };
    if ($type === 'sort') {
        $objects = array_map(static function (array $object): array {
            unset($object['field']);
            return $object;
        },$item['objects']);
        // When no object is meant to stay outside, the pupil is told how many remain instead of being graded early.
        return $question+['objects'=>$shuffle($objects),'fields'=>$item['fields'],
            'placeAll'=>!in_array(null,array_map(static fn($o)=>$o['field'] ?? null,$item['objects']),true)];
    }
    if ($type === 'order') {
        $objects = $shuffle($item['objects']);
        if (array_column($objects,'id') === array_column($item['objects'],'id')) $objects = array_reverse($objects);
        return $question+['objects'=>$objects,'orientation'=>$item['orientation'],'labels'=>$item['labels']];
    }
    if ($type === 'image_choice') {
        $choices = array_map(static fn($choice)=>['id'=>$choice['id'],'image'=>$choice['image']],$item['choices']);
        return $question+['choices'=>$choices,'multiple'=>count(array_filter($item['choices'],static fn($c)=>$c['correct']))>1];
    }
    if ($type === 'image_hotspot') return $question+['areas'=>$item['areas']];
    $options = trailOptions($block);
    return $question+['options'=>array_map(static fn($id,$label)=>['id'=>$id,'label'=>$label],array_keys($options),array_values($options))];
}

function trailSelectedIds(array $values, array $allowed): array {
    if (!array_is_list($values) || count($values) !== count(array_unique(array_filter($values,'is_string'))) ||
        array_filter($values,static fn($id)=>!in_array($id,$allowed,true))) {
        throw new QuizAiError('Svaret innehåller okända eller dubbla objekt.');
    }
    return $values;
}

function trailGrade(array $block, string $choice): array {
    $source = $block['source'];
    $type = $source['quizType'];
    $item = $source['item'];
    if ($type === 'image_hotspot') {
        if (!in_array($choice,array_column($item['areas'],'id'),true)) throw new QuizAiError('Välj ett område på bilden.');
        return ['selectedId'=>$choice,'correct'=>$choice === $item['correctAreaId']];
    }
    if (in_array($type,['fact','glossary'],true)) {
        $options = trailOptions($block);
        if (!isset($options[$choice])) throw new QuizAiError('Välj ett av frågans svar.');
        return ['selectedId'=>$choice,'correct'=>$options[$choice] === ($item['description'] ?? $item['translation'])];
    }
    try { $moves = json_decode($choice,true,8,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new QuizAiError('Svaret kunde inte läsas.'); }
    if (!is_array($moves)) throw new QuizAiError('Välj frågans objekt.');
    if ($type === 'image_choice') {
        $selected = trailSelectedIds($moves,array_column($item['choices'],'id'));
        if (!$selected) throw new QuizAiError('Välj minst en bild.');
        $key = array_column(array_filter($item['choices'],static fn($entry)=>$entry['correct']),'id');
        if (count($key) === 1 && count($selected) !== 1) throw new QuizAiError('Välj en bild.');
        $right = count(array_intersect($key,$selected));
        $wrong = count($selected)-$right;
        $missed = count($key)-$right;
        return ['correct'=>$wrong === 0 && $missed === 0,'right'=>$right,'wrong'=>$wrong,'missed'=>$missed,'selected'=>$selected];
    }
    if ($type === 'order') {
        $key = array_column($item['objects'],'id');
        $selected = trailSelectedIds($moves,$key);
        $ranks = array_flip($key);
        // Same longest correctly ordered subsequence count as the Quiz player.
        $lengths = [];
        $previous = [];
        foreach ($selected as $i=>$id) {
            $lengths[$i] = 1;
            $previous[$i] = -1;
            for ($j=0; $j<$i; $j++) {
                if ($ranks[$selected[$j]] < $ranks[$id] && $lengths[$j]+1 > $lengths[$i]) {
                    $lengths[$i] = $lengths[$j]+1;
                    $previous[$i] = $j;
                }
            }
        }
        $right = max([0,...$lengths]);
        // Same objects kept as the Quiz engine keeps: everything outside the
        // longest correctly ordered run is wrong, and so is anything left off.
        $best = -1;
        foreach ($selected as $i=>$id) if ($best < 0 || $lengths[$i] > $lengths[$best]) $best = $i;
        $keep = [];
        for ($i = $best; $i >= 0; $i = $previous[$i]) $keep[$selected[$i]] = true;
        $statuses = [];
        foreach ($key as $id) $statuses[$id] = isset($keep[$id]) ? 'correct' : 'wrong';
        return ['correct'=>$right === count($key),'right'=>$right,'total'=>count($key),
            'order'=>$selected,'statuses'=>$statuses];
    }
    $objects = array_column($source['item']['objects'],null,'id');
    $fields = array_column($source['item']['fields'],'id');
    if (!is_array($moves) || !array_is_list($moves) || count($moves) !== count($objects)) {
        throw new QuizAiError('Placera frågans föremål.');
    }
    $seen = [];
    $right = 0;
    $statuses = [];
    foreach ($moves as $move) {
        if (!is_array($move) || !array_is_list($move) || count($move) !== 2 ||
            !is_string($move[0]) || !isset($objects[$move[0]]) || isset($seen[$move[0]]) ||
            ($move[1] !== null && !in_array($move[1],$fields,true))) {
            throw new QuizAiError('Sorteringen innehåller ett okänt föremål eller fält.');
        }
        [$id,$field] = $move;
        $seen[$id] = true;
        $right += (int)($objects[$id]['field'] === $field);
        $statuses[$id] = $objects[$id]['field'] === $field ? 'correct' : 'wrong';
    }
    return ['correct'=>$right === count($objects),'right'=>$right,'total'=>count($objects),
        'placements'=>$moves,'statuses'=>$statuses];
}

/**
 * What the right answer looks like. The page adds this to the feedback only
 * when the pupil has no attempt left, so a retry never carries the answer in
 * the page source.
 */
function trailSolution(array $block): array {
    $item = $block['source']['item'];
    return match ($block['source']['quizType']) {
        'sort' => ['rightPlacements'=>array_map(static fn($o)=>[$o['id'],$o['field'] ?? null],$item['objects'])],
        'order' => ['rightOrder'=>array_column($item['objects'],'id')],
        'fact', 'glossary' => ['correctId'=>(string)array_search($item['description'] ?? $item['translation'],
            trailOptions($block),true)],
        default => [],
    };
}

function trailRepeating(array $blocks, array $state): bool {
    return $state['position'] === count($blocks)-1 && !empty($state['queue']);
}

function trailCurrentBlock(array $blocks, array $state): array {
    if (!trailRepeating($blocks,$state)) return $blocks[$state['position']];
    $byId = array_column($blocks,null,'id');
    return $byId[$state['queue'][0]];
}

function trailMayRetry(array $document, array $state): bool {
    return $state['feedback'] && !$state['feedback']['correct'] &&
        $state['attempts'] <= $document['settings']['maxImmediateRetries'];
}

// Only work checklists set maxVisible. Material lists remain freely checkable.
function trailChecklistWindow(array $block, array $checked): array {
    $items = array_values(array_filter($block['items'],static fn($item)=>$item['required']));
    $required = array_filter($items,static fn($item)=>$item['required'] && !in_array($item['id'],$checked,true));
    $current = array_key_first($required);
    $limit = $block['maxVisible'];
    $lastRequired = array_key_last(array_filter($items,static fn($item)=>$item['required']));
    $selected = $current ?? $lastRequired ?? 0;
    $start = intdiv($selected,$limit)*$limit;
    return ['current'=>$current,'items'=>array_slice($items,$start,$limit,true)];
}

function trailSupportContent(array $document, string $textId): array {
    foreach ($document['moments'] as $moment) {
        $blocks = $moment['blocks'];
        foreach ($blocks as $index => $block) {
            if ($block['id'] !== $textId || $block['type'] !== 'text') continue;
            $image = $blocks[$index+1] ?? null;
            if (($moment['label'] ?? null) === 'purpose') {
                $image = array_column($blocks,null,'type')['image'] ?? null;
            }
            return [$block, ($image['type'] ?? null) === 'image' ? $image : null];
        }
    }
    return [null,null];
}

function trailSharesTextPage(array $question, string $textId): bool {
    return ($question['type'] ?? null) === 'question' &&
        ($question['supportTextBlockId'] ?? null) === $textId &&
        ($question['supportMode'] ?? null) !== 'on_request';
}

// Keep the stored position in the original block list, including for older sessions.
function trailLessonPage(array $document, int $position): array {
    $offset = 0;
    foreach ($document['moments'] as $moment) {
        $blocks = $moment['blocks'];
        $count = count($blocks);
        if ($position < $offset + $count) {
            if ($moment['label'] === 'purpose') {
                $content = array_column($blocks,null,'type');
                return [$offset,$offset+$count-1,$content['text'] ?? null,$content['image'] ?? null];
            }
            for ($i = max(0,$position-$offset-2); $i <= $position-$offset; $i++) {
                if ($blocks[$i]['type'] !== 'text') continue;
                $next = $blocks[$i+1] ?? [];
                // D28: a question that refers to the text right before it shares its page, image or not.
                if (trailSharesTextPage($next,$blocks[$i]['id'])) {
                    if ($position <= $offset+$i+1) return [$offset+$i,$offset+$i+1,$blocks[$i],null];
                    continue;
                }
                if (($next['type'] ?? null) !== 'image') continue;
                $question = $blocks[$i+2] ?? [];
                $end = $i + (trailSharesTextPage($question,$blocks[$i]['id']) ? 2 : 1);
                if ($position <= $offset+$end) return [$offset+$i,$offset+$end,$blocks[$i],$blocks[$i+1]];
            }
            $question = $blocks[$position-$offset];
            if (($question['supportMode'] ?? null) === 'inline' && isset($question['supportTextBlockId'])) {
                [$text,$image] = trailSupportContent($document,$question['supportTextBlockId']);
                return [$position,$position,$text,$image];
            }
            break;
        }
        $offset += $count;
    }
    return [$position,$position,null,null];
}

// D28: a pupil may continue with a question unsolved after this many wrong answers,
// or earlier when the retries run out. With requireCorrect only the latter applies.
const TRAIL_UNSOLVED_AFTER = 3;

function trailMayAdvance(array $document, array $block, array $state, bool $repeating): bool {
    if ($block['type'] === 'question') {
        return $state['feedback'] && ($state['feedback']['correct'] || !trailMayRetry($document,$state) ||
            (!$document['settings']['requireCorrect'] && $state['attempts'] >= TRAIL_UNSOLVED_AFTER));
    }
    if ($block['type'] === 'checklist') {
        $required = array_column(array_filter($block['items'],static fn($item)=>$item['required']),'id');
        return !array_diff($required,$state['checks'][$block['id']] ?? []);
    }
    return true;
}

function trailApply(array $document, array $state, string $action, string $choice, array $checked = [], bool $usedSupport = false): array {
    if ($state['finished']) throw new QuizAiError('Lärstigen är redan genomförd.',409);
    $state += trailEmptyState();
    $blocks = trailBlocks($document);
    $repeating = trailRepeating($blocks,$state);
    [$pageStart, $pageEnd, $lessonText] = $repeating ? [$state['position'],$state['position'],null] :
        trailLessonPage($document,$state['position']);
    $block = $repeating ? trailCurrentBlock($blocks,$state) : $blocks[$pageEnd];
    $id = $block['id'];
    $feedback = $state['feedback'];
    $attempt = null;
    $hasSupport = $block['type'] === 'question' && isset($block['supportTextBlockId']);
    if ($hasSupport && ($usedSupport || $lessonText !== null || $action === 'support')) {
        $state['supportSeen'] = true;
    }
    if ($action === 'support' && $hasSupport) {
        return [$state,null];
    }
    if ($action === 'answer' && $block['type'] === 'question' && !$feedback) {
        $state['feedback'] = trailGrade($block,$choice);
        $correct = $state['feedback']['correct'];
        $state['attempts']++;
        $attempt = [$id,$choice,(int)$correct,time(),$repeating ? 'review' : 'work',(int)($hasSupport && $state['supportSeen'])];
    } elseif ($action === 'retry' && trailMayRetry($document,$state)) {
        $state['feedback'] = null;
    } elseif ($action === 'checklist' && $block['type'] === 'checklist') {
        $selected = array_values(array_intersect(array_column($block['items'],'id'),$checked));
        if (isset($block['maxVisible'])) {
            $previous = $state['checks'][$id] ?? [];
            $window = trailChecklistWindow($block,$previous);
            $allowed = array_column(array_filter($block['items'],static fn($item)=>!$item['required']),'id');
            if ($window['current'] !== null) $allowed[] = $window['items'][$window['current']]['id'];
            if (array_diff($previous,$selected) || array_diff($selected,$previous,$allowed)) {
                throw new QuizAiError('Markera den aktuella punkten först.',409);
            }
        }
        $state['checks'][$id] = $selected;
    } elseif ($action === 'next' && trailMayAdvance($document,$block,$state,$repeating)) {
        if ($feedback) {
            $state['results'][$id] = $feedback['correct'] ? 'correct' : 'unresolved';
            if (!$repeating && !$feedback['correct'] && $document['settings']['repeatWrongAtEnd']) $state['queue'][] = $id;
        }
        $isPurpose = ($document['moments'][0]['label'] ?? null) === 'purpose' && $pageStart === 0;
        if (!$isPurpose && in_array($block['type'],['video','practical'],true)) $state['completed'][$id] = 'self_reported';
        if ($repeating) {
            array_shift($state['queue']);
        } else {
            $state['finished'] = $pageEnd === count($blocks)-1;
            if (!$state['finished']) $state['position'] = $pageEnd+1;
        }
        $state['feedback'] = null;
        $state['attempts'] = 0;
        $state['supportSeen'] = false;
    } else {
        throw new QuizAiError('Den handlingen är inte möjlig i det aktuella steget.',409);
    }
    return [$state,$attempt];
}

function trailSession(PDO $db, string $id, array $student): array {
    trailGet($db,$id,$student['teacher_id']);
    $key = [$id,$student['id']];
    $sql = 'SELECT s.revision, s.state, v.id AS version, v.document FROM trail_sessions s
        JOIN trail_versions v ON v.id=s.version WHERE s.trail=? AND s.student=?';
    $session = trailRow($db,$sql,$key);
    if ($session) return $session;
    return trailTransaction($db, static function () use ($db,$id,$student,$key,$sql) {
        $trail = trailGet($db,$id,$student['teacher_id']);
        if (!$trail['published']) throw new QuizAiError('Lärstigen är inte tillgänglig.',404);
        trailQuery($db,'INSERT OR IGNORE INTO trail_sessions VALUES (?,?,?,0,?)',
            [...$key,$trail['published'],json_encode(trailEmptyState(),JSON_THROW_ON_ERROR)]);
        return trailRow($db,$sql,$key);
    });
}

function trailProgress(PDO $db, string $id, array $student, int $revision, string $request, string $action, string $choice, array $checked = [], bool $usedSupport = false): void {
    trailTransaction($db, static function () use ($db,$id,$student,$revision,$request,$action,$choice,$checked,$usedSupport) {
        trailGet($db,$id,$student['teacher_id']);
        $key = [$id,$student['id']];
        $fingerprint = hash('sha256',json_encode([$revision,$action,$choice,...($action === 'checklist' ? [$checked] : ($usedSupport ? [true] : []))],JSON_THROW_ON_ERROR));
        $receipt = trailRow($db,'SELECT fingerprint FROM trail_receipts WHERE trail=? AND student=? AND request=?',[...$key,$request]);
        if ($receipt) {
            if (!hash_equals($receipt['fingerprint'],$fingerprint)) throw new QuizAiError('Försöket matchar inte den sparade handlingen.',409);
            return;
        }
        $session = trailRow($db,'SELECT s.revision,s.state,v.document FROM trail_sessions s
            JOIN trail_versions v ON v.id=s.version WHERE s.trail=? AND s.student=?',$key);
        if (!$session || (int)$session['revision'] !== $revision) throw new QuizAiError('Lärstigen har ändrats i en annan flik. Öppna den sparade positionen.',409);
        [$state,$attempt] = trailApply(json_decode($session['document'],true,flags:JSON_THROW_ON_ERROR),
            json_decode($session['state'],true,flags:JSON_THROW_ON_ERROR),$action,$choice,$checked,$usedSupport);
        if ($attempt) {
            $number = (int)trailQuery($db,'SELECT COALESCE(MAX(number),0)+1 FROM trail_attempts WHERE trail=? AND student=? AND block=?',
                [...$key,$attempt[0]])->fetchColumn();
            [$block,$option,$correct,$created,$phase,$support] = $attempt;
            trailQuery($db,'INSERT INTO trail_attempts (trail,student,block,number,choice,correct,created,phase,support)
                VALUES (?,?,?,?,?,?,?,?,?)',[...$key,$block,$number,$option,$correct,$created,$phase,$support]);
        }
        // Opening support only adds evidence for the current question. The answer form stays valid.
        trailQuery($db,'UPDATE trail_sessions SET revision=revision+?,state=? WHERE trail=? AND student=?',
            [(int)($action !== 'support'),json_encode($state,JSON_THROW_ON_ERROR),...$key]);
        trailQuery($db,'INSERT INTO trail_receipts VALUES (?,?,?,?)',[...$key,$request,$fingerprint]);
    });
}
