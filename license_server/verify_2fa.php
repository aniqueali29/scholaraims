<?php
require_once __DIR__ . '/config.php';
secure_session_start();

if (!empty($_SESSION['l_admin_logged_in'])) {
    header('Location: index.php');
    exit;
}

$pendingId = (int)($_SESSION['l_2fa_pending_admin_id'] ?? 0);
$pendingStartedAt = (int)($_SESSION['l_2fa_pending_started_at'] ?? 0);
if ($pendingId <= 0 || $pendingStartedAt <= 0 || time() - $pendingStartedAt > 600) {
    unset($_SESSION['l_2fa_pending_admin_id'], $_SESSION['l_2fa_pending_started_at']);
    license_server_redirect_with_flash('login.php', 'Your two-factor verification session expired. Please sign in again.', 'error');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = license_server_take_flash('verify_2fa.php');
$error = (string)($flash['message'] ?? '');

$stmt = $l_conn->prepare('SELECT id, email, role, is_active, two_factor_secret, two_factor_recovery_codes, two_factor_enabled FROM admins WHERE id = ?');
$stmt->bind_param('i', $pendingId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin || (int)$admin['is_active'] !== 1 || (int)$admin['two_factor_enabled'] !== 1) {
    unset($_SESSION['l_2fa_pending_admin_id'], $_SESSION['l_2fa_pending_started_at']);
    license_server_redirect_with_flash('login.php', 'Your sign-in session is no longer valid. Please sign in again.', 'error');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = 'Your session expired. Please sign in again.';
    } elseif (is_rate_limited($l_conn, 'ip:' . $ip, 'login_2fa_ip', 8)
        || is_rate_limited($l_conn, 'admin:' . $pendingId, 'login_2fa_admin', 8)) {
        $error = 'Too many verification attempts. Please wait a minute and try again.';
    } else {
        $result = license_server_verify_admin_two_factor($admin, (string)($_POST['code'] ?? ''));
        if ($result === null) {
            $error = 'That authentication code is not valid. Please try again.';
        } else {
            if ($result['method'] === 'recovery_code') {
                license_server_consume_recovery_code($l_conn, $pendingId, $result['recovery_hashes'], $result['recovery_index']);
            }
            license_server_complete_login($l_conn, $admin, $result['method']);
            header('Location: index.php');
            exit;
        }
    }
    license_server_redirect_with_flash('verify_2fa.php', $error, 'error');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Sign-in | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body class="login-wrap">
    <div class="login-card">
        <div class="login-brand">Scholar Aims</div>
        <h1 class="login-title">Verify Your Sign-in</h1>
        <p class="login-help">Enter the six-digit code from your authenticator app, or one of your recovery codes.</p>
        <?php if ($error): ?><div class="login-alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <label for="code">Authenticator or Recovery Code</label>
            <input type="text" id="code" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="16" pattern="[A-Za-z0-9-]{6,16}" placeholder="123456 or ABCDE-12345">
            <button type="submit" class="btn-primary">Verify and Continue</button>
        </form>
        <p class="login-help"><a href="login.php">Back to sign-in</a></p>
    </div>
</body>
</html>
