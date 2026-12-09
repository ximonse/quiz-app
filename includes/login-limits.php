<?php
// Spärr mot gissning vid lärar- och superadmininloggning. Samma regler som
// elevinloggningen i includes/classroom.php: högst 8 felförsök per konto inom en
// kvart. IP-gränsen (60) gäller bara användarnamn som inte finns, eftersom den ska
// stoppa den som provar sig fram bland okända namn utan att låsa ute en hel skola
// bakom samma adress.
//
// Avvägning: den som känner ett användarnamn kan låsa kontot i en kvart genom att
// skriva fel lösenord åtta gånger. Det är priset för att ett lösenord inte ska gå
// att gissa.
define('LOGIN_LIMITS_FILE', DATA_DIR . 'login_limits.json');
const LOGIN_LIMIT_WINDOW = 900;
const LOGIN_LIMIT_ACCOUNT = 8;
const LOGIN_LIMIT_IP = 60;

// $verify körs bara när spärren tillåter ett försök och returnerar null vid fel.
// Returnerar $verify-resultatet, eller null. $blocked anger om spärren slog till.
function loginWithLimit(string $username, bool $knownAccount, callable $verify, ?bool &$blocked = null) {
    $blocked = false;
    $now = time();
    $account = hash('sha256', 'teacher-account:' . $username);
    $limits = [$account => LOGIN_LIMIT_ACCOUNT];
    if (!$knownAccount) $limits[hash('sha256', 'teacher-ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'local'))] = LOGIN_LIMIT_IP;
    return updateJSONLocked(LOGIN_LIMITS_FILE, function (&$rows) use ($now, $account, $limits, $verify, &$blocked) {
        $rows = array_filter($rows, fn($row) => is_array($row) && ($row['until'] ?? 0) > $now);
        foreach ($limits as $key => $limit) {
            if (($rows[$key]['count'] ?? 0) >= $limit) { $blocked = true; return null; }
        }
        $result = $verify();
        if ($result === null) {
            foreach (array_keys($limits) as $key) {
                $row = $rows[$key] ?? ['count' => 0, 'until' => $now + LOGIN_LIMIT_WINDOW];
                $row['count']++;
                $rows[$key] = $row;
            }
            return null;
        }
        unset($rows[$account]);
        return $result;
    });
}
