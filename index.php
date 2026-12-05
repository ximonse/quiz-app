<?php
require_once 'config.php';

// Hantera inloggning
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    // Kolla super admin
    if ($username === 'superadmin' && $password === SUPER_ADMIN_PASSWORD) {
        session_regenerate_id(true);
        // Rensa de andra rollerna: ett kvarglömt teacher_id skulle annars följa med.
        unset($_SESSION['pupil'], $_SESSION['teacher_id'], $_SESSION['teacher_name']);
        $_SESSION['super_admin'] = true;
        header('Location: super-admin.php');
        exit;
    }

    // Kolla lärare
    $teachers = readJSON(TEACHERS_FILE);
    foreach ($teachers as $tid => $teacher) {
        if ($teacher['username'] === $username &&
            $teacher['active'] &&
            password_verify($password, $teacher['password_hash'])) {
            session_regenerate_id(true);
            // Rensa de andra rollerna. Ett kvarglömt super_admin skulle dessutom hindra
            // den långlivade lärarkakan, eftersom superadmin håller en sessionskaka.
            unset($_SESSION['pupil'], $_SESSION['super_admin']);
            $_SESSION['teacher_id'] = $tid;
            $_SESSION['teacher_name'] = $teacher['name'];
            // session_regenerate_id() ovan återutfärdade kakan utan livslängd.
            rememberTeacherSession();
            header('Location: admin/dashboard.php');
            exit;
        }
    }

    $error = "Felaktigt användarnamn eller lösenord";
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
