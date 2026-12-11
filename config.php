<?php
// Starta output buffering FÖRST för att förhindra headers-problem
ob_start();

// Sessionshantering.
//
// Lärare loggades ut så fort de lämnade webbläsarfönstret. Ingen kod gjorde det:
// PHP:s standardkaka saknar livslängd och dör när webbläsaren avslutar sin session,
// och på delat webbhotell städar andra sajters skräpsamling sessionsfilerna i den
// gemensamma katalogen. Båda delarna åtgärdas här.
//
// Elever rörs inte: deras inloggning har en egen åtta timmars gräns i
// includes/classroom.php och behåller en kaka som dör med webbläsarsessionen, så att
// nästa elev på en delad surfplatta inte hamnar i föregående elevs konto.
define('TEACHER_SESSION_LIFETIME', 30 * 24 * 3600);

function sessionCookieOptions(int $lifetime = 0): array {
    return [
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off',
        'httponly' => true,
        // Lax, inte Strict: elevernas QR-länkar är toppnivåanrop från en annan sajt.
        'samesite' => 'Lax',
    ];
}

// Lärarens kaka sätts om vid varje anrop, så att 30 dagarna räknas från senaste besöket.
// session_regenerate_id() återutfärdar kakan med standardvärden, alltså utan livslängd,
// så den här måste köras efter varje sådant anrop i ett lärarflöde.
function rememberTeacherSession(): void {
    if (headers_sent()) return;
    // Superadmin är kontot med mest behörighet och behåller en kaka som dör med
    // webbläsarsessionen.
    if (!empty($_SESSION['super_admin'])) return;
    if (empty($_SESSION['teacher_id'])) return;
    $options = sessionCookieOptions();
    unset($options['lifetime']);
    $options['expires'] = time() + TEACHER_SESSION_LIFETIME;
    setcookie(session_name(), session_id(), $options);
}

if (session_status() === PHP_SESSION_NONE) {
    // Egen katalog, spärrad för webben, så att webbhotellets gemensamma städning inte
    // raderar inloggningarna. Faller tillbaka på PHP:s standard om katalogen saknas
    // eller inte går att skriva i, t.ex. i testmiljön som pekar ut en egen katalog.
    $sessionDir = __DIR__ . '/data/sessions';
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    ini_set('session.gc_maxlifetime', (string)TEACHER_SESSION_LIFETIME);
    // På värdar där sannolikheten är noll skulle filerna annars ligga kvar för alltid.
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(sessionCookieOptions());
    session_start();
}
rememberTeacherSession();

// Super admin password is loaded from env or config.local.php.
$super_admin_password = getenv('SUPER_ADMIN_PASSWORD');
if ($super_admin_password === false || $super_admin_password === '') {
    $local_config = __DIR__ . '/config.local.php';
    if (file_exists($local_config)) {
        // Stray output (blanksteg runt PHP-taggarna) i config.local.php får inte hamna i svaren,
        // t.ex. före PNG-signaturen i bilder.
        ob_start();
        require $local_config;
        ob_end_clean();
    }
}
if (!defined('SUPER_ADMIN_PASSWORD')) {
    define('SUPER_ADMIN_PASSWORD', $super_admin_password ?: 'CHANGE_ME');
}
// Utan konfigurerat lösenord går det inte att logga in som superadmin. Standardvärdet
// får aldrig fungera som lösenord.
function superAdminPasswordMatches(string $password): bool {
    $configured = (string)SUPER_ADMIN_PASSWORD;
    if ($configured === '' || $configured === 'CHANGE_ME') return false;
    return hash_equals($configured, $password);
}
// Filsökvägar
define('DATA_DIR', __DIR__ . '/data/');
// Opt in after verifying Apache protection and SQLite restore on this host.
if (!getenv('LARSTIG_DATA_DIR') && is_file(DATA_DIR.'larstig-private/.enabled')) {
    putenv('LARSTIG_DATA_DIR='.DATA_DIR.'larstig-private');
}
define('TEACHERS_FILE', DATA_DIR . 'teachers.json');
define('QUIZZES_FILE', DATA_DIR . 'quizzes.json');
define('STATS_FILE', DATA_DIR . 'stats.json');
define('IMAGE_DIR', DATA_DIR . 'images/');

// Fail safely for web requests; never expose server paths or silently claim success.
if (PHP_SAPI !== 'cli') set_exception_handler(function (Throwable $error): void {
    error_log(get_class($error).': '.$error->getMessage());
    http_response_code($error instanceof DomainException ? 409 : 503);
    $message = 'Kunde inte sparas eller läsas. Försök igen eller kontakta din lärare.';
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>$message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
});

// Hjälpfunktioner
function writeFileLocked($file, $contents) {
    return file_put_contents($file, $contents, LOCK_EX);
}

function readJSON($file) {
    if (!file_exists($file)) return [];
    $content = @file_get_contents($file);
    if ($content === false) throw new RuntimeException('Data could not be read. No changes were saved.');
    try { $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new RuntimeException('Invalid JSON. No changes were saved.', 0, $e); }
    if (!is_array($data)) throw new RuntimeException('Invalid data file. No changes were saved.');
    return $data;
}

function writeJSON($file, $data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) return false;
    $temporary = $file . '.tmp.' . bin2hex(random_bytes(4));
    if (file_put_contents($temporary, $json) !== strlen($json)) {
        @unlink($temporary);
        return false;
    }
    // Windows readers can briefly deny replacement of an otherwise valid file.
    // Retry the atomic rename; never remove the existing destination first.
    $attempts = PHP_OS_FAMILY === 'Windows' ? 10 : 1;
    for ($attempt = 0; $attempt < $attempts; $attempt++) {
        if (@rename($temporary, $file)) return true;
        if ($attempt + 1 < $attempts) usleep(10000 * ($attempt + 1));
    }
    @unlink($temporary);
    return false;
}

function updateJSONLocked($file, callable $update) {
    $lock = fopen($file . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock data file');
    try {
        $data = readJSON($file);
        $result = $update($data);
        if (!writeJSON($file, $data)) throw new RuntimeException('Could not write data file');
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function generateID($prefix = '') {
    return $prefix . bin2hex(random_bytes(4));
}

function isLoggedInAsSuperAdmin() {
    return isset($_SESSION['super_admin']) && $_SESSION['super_admin'] === true;
}

function isLoggedInAsTeacher() {
    return isset($_SESSION['teacher_id']) && !empty($_SESSION['teacher_id']);
}

function getCurrentTeacherID() {
    return $_SESSION['teacher_id'] ?? null;
}

function teacherCanManageAiConnections(): bool {
    $id = getCurrentTeacherID();
    if ($id === null) return false;
    $teacher = readJSON(TEACHERS_FILE)[$id] ?? [];
    return !empty($teacher['active']) && ($teacher['manage_ai_connections'] ?? false) === true;
}

function requireSuperAdmin() {
    if (!isLoggedInAsSuperAdmin()) {
        header('Location: index.php');
        exit;
    }
}

function requireTeacher() {
    if (!isLoggedInAsTeacher()) {
        header('Location: index.php');
        exit;
    }
}

function getCsrfToken() {
    if (!isset($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField() {
    $token = htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function requireValidCsrf($expects_json = false) {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $is_valid = isset($_SESSION['csrf_token']) && $token !== '' && hash_equals($_SESSION['csrf_token'], $token);
    if ($is_valid) {
        return;
    }

    http_response_code(403);
    if ($expects_json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    } else {
        echo 'Invalid CSRF token';
    }
    exit;
}

// Utökad statistik - uppdatera när quiz skapas
function updateStatsOnQuizCreate($teacher_id, $quiz_type) {
    // Uppdatera teacher_stats.json
    $teacher_stats_file = DATA_DIR . 'teacher_stats.json';
    updateJSONLocked($teacher_stats_file, function (&$teacher_stats) use ($teacher_id, $quiz_type) {
        if (!isset($teacher_stats[$teacher_id])) {
            $teacher_stats[$teacher_id] = [
                'total_quizzes' => 0,
                'total_attempts' => 0,
                'total_completed' => 0,
                'last_activity' => null,
                'quiz_types' => ['fact' => 0, 'glossary' => 0]
            ];
        }

        $teacher_stats[$teacher_id]['total_quizzes']++;
        $teacher_stats[$teacher_id]['quiz_types'][$quiz_type] = ($teacher_stats[$teacher_id]['quiz_types'][$quiz_type] ?? 0) + 1;
        $teacher_stats[$teacher_id]['last_activity'] = date('Y-m-d H:i:s');

    });

    // Uppdatera system_stats.json
    $system_stats_file = DATA_DIR . 'system_stats.json';
    updateJSONLocked($system_stats_file, function (&$system_stats) use ($quiz_type) {
        $system_stats += [
            'total_teachers' => 0,
            'total_quizzes' => 0,
            'total_attempts' => 0,
            'total_completed' => 0,
            'quiz_types' => ['fact' => 0, 'glossary' => 0],
            'last_updated' => null
        ];

        $system_stats['total_quizzes']++;
        $system_stats['quiz_types'][$quiz_type] = ($system_stats['quiz_types'][$quiz_type] ?? 0) + 1;
        $system_stats['last_updated'] = date('Y-m-d H:i:s');

        // Uppdatera antal lärare
        $teachers = readJSON(TEACHERS_FILE);
        $system_stats['total_teachers'] = count($teachers);

    });
}

// Bilduppladdning
function uploadImage($file) {
    try {
        // Skapa images-mapp om den inte finns
        if (!file_exists(IMAGE_DIR)) {
            if (!mkdir(IMAGE_DIR, 0755, true)) {
                return ['success' => false, 'error' => 'Kunde inte skapa bildmapp. Kontrollera rättigheter på data/-mappen.'];
            }
        }

        // Kolla att mappen är skrivbar
        if (!is_writable(IMAGE_DIR)) {
            return ['success' => false, 'error' => 'Bildmappen är inte skrivbar. Kontrollera rättigheter (chmod 755 eller 777).'];
        }

        // Validera filtyp
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            return ['success' => false, 'error' => 'Ingen giltig bilduppladdning.'];
        }
        $allowed_types = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/gif'=>'gif', 'image/webp'=>'webp'];
        $info = @getimagesize($file['tmp_name']);
        $file_type = $info['mime'] ?? '';

        if (!isset($allowed_types[$file_type]) || $info[0] > 8000 || $info[1] > 8000 || $info[0] * $info[1] > 24000000) {
            return ['success' => false, 'error' => 'Ogiltig filtyp (' . $file_type . '). Endast JPG, PNG, GIF och WebP tillåts.'];
        }

        // Validera filstorlek (max 5MB)
        if (filesize($file['tmp_name']) > 5 * 1024 * 1024) {
            return ['success' => false, 'error' => 'Filen är för stor (' . round($file['size']/1024/1024, 2) . ' MB). Max 5MB tillåts.'];
        }

        // Generera unikt filnamn
        $extension = $allowed_types[$file_type];
        $filename = generateID('img_') . '.' . $extension;
        $filepath = IMAGE_DIR . $filename;

        // Flytta fil
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => true, 'filename' => $filename];
        } else {
            return ['success' => false, 'error' => 'Kunde inte spara bilden. Kontrollera rättigheter.'];
        }
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'PHP-fel: ' . $e->getMessage()];
    }
}

// Radera bild. Tar bara emot appens egna bildnamn, aldrig en sökväg: namnet kommer
// från formuläret, och "../quizzes.json" skulle annars radera hela quizdatan.
// Samma mönster som api/question-image.php.
function deleteImage($filename) {
    if (!is_string($filename) || !preg_match('/^(ai_[a-f0-9]{32}|img_[a-f0-9]{8})\.(png|jpg|jpeg|webp|gif)$/Di', $filename)) return false;
    $filepath = IMAGE_DIR . $filename;
    return is_file($filepath) && unlink($filepath);
}

// Tidslås anges i svensk tid. Formulärets datetime-local skickar "YYYY-MM-DDTHH:MM",
// AI-kopplingen "YYYY-MM-DD HH:MM". Båda lagras i det senare formatet. Jämförelsen sker
// mot svensk tid oavsett serverns tidszon; som text sorteras mellanslag före "T", så
// blandade format gjorde att quizet öppnade och stängde först vid midnatt.
function quizTimeLockValue($value): ?string {
    if (!is_string($value)) return null;
    $value = trim($value);
    foreach (['Y-m-d\TH:i', 'Y-m-d H:i'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
        if ($date && $date->format($format) === $value) return $date->format('Y-m-d H:i');
    }
    return null;
}

function quizTimeLockNow(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d H:i');
}

// 'not_yet' före öppning, 'training_only' efter stängning, annars 'open'.
function quizTimeLockState($lock, ?string $now = null): string {
    if (!is_array($lock)) return 'open';
    $now ??= quizTimeLockNow();
    $opens = quizTimeLockValue($lock['opens'] ?? null);
    $closes = quizTimeLockValue($lock['closes'] ?? null);
    if ($opens !== null && $now < $opens) return 'not_yet';
    if ($closes !== null && $now > $closes) return 'training_only';
    return 'open';
}

// Formulärets datetime-local vill ha "T" mellan datum och tid.
function quizTimeLockInput($value): string {
    $normalized = quizTimeLockValue($value);
    return $normalized === null ? '' : str_replace(' ', 'T', $normalized);
}

// Quiz types with their own player/editor. Text quizzes (fact/glossary) use the defaults.
function quizTypeRoute(?string $type): array {
    $routes = [
        'image_choice' => ['player' => 'image-quiz.php', 'editor' => 'image-edit.php', 'label' => 'bildvalsquiz'],
        'sort' => ['player' => 'sort-quiz.php', 'editor' => 'sort-edit.php', 'label' => 'sorteringsquiz'],
        'order' => ['player' => 'order-quiz.php', 'editor' => 'order-edit.php', 'label' => 'ordningsquiz'],
    ];
    return $routes[$type ?? ''] ?? ['player' => 'quiz.php', 'editor' => 'edit.php', 'label' => $type === 'glossary' ? 'glosquiz' : 'faktaquiz'];
}
