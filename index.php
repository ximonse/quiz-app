<?php
require_once 'config.php';
require_once __DIR__ . '/includes/login-limits.php';

// Hantera inloggning
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $teachers = readJSON(TEACHERS_FILE);
    $knownAccount = $username === 'superadmin' || in_array($username, array_column($teachers, 'username'), true);
    $login = loginWithLimit($username, $knownAccount, function () use ($username, $password, $teachers) {
        if ($username === 'superadmin' && superAdminPasswordMatches($password)) return ['super_admin' => true];
        foreach ($teachers as $tid => $teacher) {
            if ($teacher['username'] === $username && $teacher['active'] && password_verify($password, $teacher['password_hash']))
                return ['teacher_id' => $tid, 'name' => $teacher['name']];
        }
        return null;
    }, $blocked);

    // Kolla super admin
    if (!empty($login['super_admin'])) {
        session_regenerate_id(true);
        // Rensa de andra rollerna: ett kvarglömt teacher_id skulle annars följa med.
        unset($_SESSION['pupil'], $_SESSION['teacher_id'], $_SESSION['teacher_name']);
        $_SESSION['super_admin'] = true;
        header('Location: super-admin.php');
        exit;
    }

    // Kolla lärare
    if (!empty($login['teacher_id'])) {
        session_regenerate_id(true);
        // Rensa de andra rollerna. Ett kvarglömt super_admin skulle dessutom hindra
        // den långlivade lärarkakan, eftersom superadmin håller en sessionskaka.
        unset($_SESSION['pupil'], $_SESSION['super_admin']);
        $_SESSION['teacher_id'] = $login['teacher_id'];
        $_SESSION['teacher_name'] = $login['name'];
        // session_regenerate_id() ovan återutfärdade kakan utan livslängd.
        rememberTeacherSession();
        header('Location: admin/dashboard.php');
        exit;
    }

    $error = $blocked
        ? "För många felaktiga försök. Vänta en kvart och försök igen."
        : "Felaktigt användarnamn eller lösenord";
}

// Hantera utloggning
if (isset($_GET['logout'])) {
    $_SESSION = [];
    // Den långlivade lärarkakan måste tas bort aktivt, annars ligger ett dött
    // sessions-id kvar i webbläsaren i 30 dagar.
    if (!headers_sent()) {
        $expired = sessionCookieOptions();
        unset($expired['lifetime']);
        $expired['expires'] = time() - 3600;
        setcookie(session_name(), '', $expired);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lärarinloggning · Quiz App</title>
    <link rel="stylesheet" href="assets/larstig.css?v=<?= filemtime(__DIR__.'/assets/larstig.css') ?>">
    <link rel="stylesheet" href="assets/login.css?v=<?= filemtime(__DIR__.'/assets/login.css') ?>">
</head>
<body class="larstig login-page">
    <main class="ls-shell login-shell">
        <header class="ls-header login-brand"><p>Quiz App</p></header>
        <?php $isPupilLogin = false; require __DIR__.'/includes/login-tabs.php'; ?>
        <section class="ls-card login-panel" aria-labelledby="login-heading">
            <h1 id="login-heading">Lärarinloggning</h1>
            <?php if (isset($error)): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <form method="post" class="login-form">
                <?= csrfField() ?>
                <label class="login-field">Användarnamn
                    <input type="text" name="username" autocomplete="username" required>
                </label>
                <label class="login-field">Lösenord
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <div class="ls-nav login-actions">
                    <button type="submit" class="ls-button ls-button--primary login-submit login-submit--teacher">Logga in som lärare</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
