<?php
require_once __DIR__.'/../ai/common.php';
require_once __DIR__.'/../ai/validation.php';

function trailId(): string { return bin2hex(random_bytes(16)); }

function trailDb(): PDO {
    $directory = getenv('LARSTIG_DATA_DIR');
    $dir = $directory ? realpath($directory) : false;
    $root = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__));
    if (!$dir || !$root || !is_dir($dir) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new QuizAiError('Lärstig behöver en konfigurerad databas.', 503);
    }
    $normalize = static fn(string $path): string => strtolower(str_replace('\\', '/', $path)).'/';
    $file = $dir.DIRECTORY_SEPARATOR.'larstig.sqlite3';
    if (str_starts_with($normalize($dir), $normalize($root)) || is_link($file)) {
        throw new QuizAiError('Lärstigs databas måste lagras utanför webbrot.', 503);
    }
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 0) {
        trailTransaction($db, static function () use ($db) {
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
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() !== 1) {
        throw new QuizAiError('Lärstigs databasversion stöds inte.', 503);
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

function trailSaveDraft(PDO $db, string $teacher, ?string $id, string $revision, array $document): string {
    $draft = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $next = trailId();
    if ($id === null) {
        $id = trailId();
        trailQuery($db, 'INSERT INTO trails (id,teacher,draft,draft_revision) VALUES (?,?,?,?)', [$id,$teacher,$draft,$next]);
        return $id;
    }
    trailGet($db,$id,$teacher);
    $updated = trailQuery($db, 'UPDATE trails SET draft=?, draft_revision=? WHERE id=? AND teacher=? AND draft_revision=?',
        [$draft,$next,$id,$teacher,$revision]);
    if (!$updated->rowCount()) throw new QuizAiError('Utkastet har ändrats. Ladda om och granska igen.',409);
    return $id;
}

function trailPublish(PDO $db, string $teacher, string $id, string $revision): void {
    trailTransaction($db, static function () use ($db,$teacher,$id,$revision) {
        $row = trailGet($db,$id,$teacher);
        if (!hash_equals($row['draft_revision'],$revision)) {
            throw new QuizAiError('Utkastet har ändrats. Ladda om och granska igen.',409);
        }
        trailQuery($db, 'INSERT OR IGNORE INTO trail_versions (id,trail,document) VALUES (?,?,?)', [$revision,$id,$row['draft']]);
        trailQuery($db, 'UPDATE trails SET published=? WHERE id=? AND teacher=?', [$revision,$id,$teacher]);
    });
}

function trailEmptyState(): array {
    return ['position'=>0,'finished'=>false,'feedback'=>null,'attempts'=>0,'results'=>[]];
}

function trailBlocks(array $document): array {
    return array_merge(...array_column($document['moments'],'blocks'));
}

function trailOptions(array $block): array {
    $item = $block['source']['item'];
    $options = [];
    foreach ([$item['description'], ...$item['wrong_options']] as $label) {
        $id = substr(hash('sha256', $block['choiceSalt'].'|'.$label), 0, 32);
        $options[$id] = $label;
    }
    ksort($options);
    return $options;
}

function trailApply(array $document, array $state, string $action, string $choice): array {
    if ($state['finished']) throw new QuizAiError('Lärstigen är redan genomförd.',409);
    $blocks = trailBlocks($document);
    $block = $blocks[$state['position']];
    $feedback = $state['feedback'];
    $canRetry = $feedback && !$feedback['correct'] && $state['attempts'] <= $document['settings']['maxImmediateRetries'];
    $attempt = null;
    if ($action === 'answer' && $block['type'] === 'question' && !$feedback) {
        $options = trailOptions($block);
        if (!isset($options[$choice])) throw new QuizAiError('Välj ett av frågans svar.');
        $correct = $options[$choice] === $block['source']['item']['description'];
        $state['feedback'] = ['selectedId'=>$choice,'correct'=>$correct];
        $state['attempts']++;
        $attempt = [$block['id'],$state['attempts'],$choice,(int)$correct,time()];
    } elseif ($action === 'retry' && $canRetry) {
        $state['feedback'] = null;
    } elseif ($action === 'next' && ($block['type'] !== 'question' ||
        ($feedback && ($feedback['correct'] || !$document['settings']['requireCorrect'] || !$canRetry)))) {
        if ($feedback) $state['results'][$block['id']] = $feedback['correct'] ? 'correct' : 'unresolved';
        $state['finished'] = $state['position'] === count($blocks)-1;
        if (!$state['finished']) $state['position']++;
        $state['feedback'] = null;
        $state['attempts'] = 0;
    } else {
        throw new QuizAiError('Den handlingen är inte möjlig i det aktuella steget.',409);
    }
    return [$state,$attempt];
}

function trailSession(PDO $db, string $id, array $student): array {
    $trail = trailGet($db,$id,$student['teacher_id']);
    if (!$trail['published']) throw new QuizAiError('Lärstigen är inte tillgänglig.',404);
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

function trailProgress(PDO $db, string $id, array $student, int $revision, string $request, string $action, string $choice): void {
    trailTransaction($db, static function () use ($db,$id,$student,$revision,$request,$action,$choice) {
        trailGet($db,$id,$student['teacher_id']);
        $key = [$id,$student['id']];
        $fingerprint = hash('sha256',json_encode([$revision,$action,$choice],JSON_THROW_ON_ERROR));
        $receipt = trailRow($db,'SELECT fingerprint FROM trail_receipts WHERE trail=? AND student=? AND request=?',[...$key,$request]);
        if ($receipt) {
            if (!hash_equals($receipt['fingerprint'],$fingerprint)) throw new QuizAiError('Försöket matchar inte den sparade handlingen.',409);
            return;
        }
        $session = trailRow($db,'SELECT s.revision,s.state,v.document FROM trail_sessions s
            JOIN trail_versions v ON v.id=s.version WHERE s.trail=? AND s.student=?',$key);
        if (!$session || (int)$session['revision'] !== $revision) throw new QuizAiError('Lärstigen har ändrats i en annan flik. Öppna den sparade positionen.',409);
        [$state,$attempt] = trailApply(json_decode($session['document'],true,flags:JSON_THROW_ON_ERROR),
            json_decode($session['state'],true,flags:JSON_THROW_ON_ERROR),$action,$choice);
        if ($attempt) trailQuery($db,'INSERT INTO trail_attempts VALUES (?,?,?,?,?,?,?)',[...$key,...$attempt]);
        trailQuery($db,'UPDATE trail_sessions SET revision=revision+1,state=? WHERE trail=? AND student=?',
            [json_encode($state,JSON_THROW_ON_ERROR),...$key]);
        trailQuery($db,'INSERT INTO trail_receipts VALUES (?,?,?,?)',[...$key,$request,$fingerprint]);
    });
}
