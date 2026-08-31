<?php
require_once __DIR__ . '/config.php';
secure_session_start();

if (isset($_SESSION['l_admin_logged_in']) && $_SESSION['l_admin_logged_in'] === true) {
    header("Location: index.php");
    exit;
}

// First run: no admin accounts exist yet — go create one.
if (no_admins_exist($l_conn)) {
    header("Location: setup.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = license_server_take_flash('login.php');
$error = (string)($flash['message'] ?? '');
if (isset($_GET['deactivated'])) {
    $error = "Your admin account has been deactivated. Contact another admin for access.";
} elseif (isset($_GET['expired'])) {
    $error = 'Your session expired due to inactivity. Please sign in again.';
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['username'] ?? ''));
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Your session expired. Please try again.";
    } elseif (is_rate_limited($l_conn, 'ip:' . $ip, 'login_ip', 5)
        || is_rate_limited($l_conn, 'email:' . $email, 'login_email', 10)) {
        // Limit both a source IP and a targeted account within the same minute.
        $error = "Too many login attempts. Please wait a minute and try again.";
    } else {
        $pass = $_POST['password'] ?? '';

        usleep(400000); // flatten timing differences regardless of outcome

        $stmt = $l_conn->prepare("SELECT * FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($admin && (int)$admin['is_active'] === 1 && password_verify($pass, $admin['password_hash'])) {
            if ((int)($admin['two_factor_enabled'] ?? 0) === 1) {
                session_regenerate_id(true);
                $_SESSION['l_2fa_pending_admin_id'] = (int)$admin['id'];
                $_SESSION['l_2fa_pending_started_at'] = time();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: verify_2fa.php');
                exit;
            }

            license_server_complete_login($l_conn, $admin, 'password');
            header('Location: index.php');
            exit;
        } else {
            $error = "Incorrect email or password. Please try again.";
        }
    }

    license_server_redirect_with_flash('login.php', $error ?: 'Login could not be completed.', 'error');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body class="login-wrap">
    <div class="login-card">
        <div class="login-brand">Scholar Aims</div>
        <h1 class="login-title">License Server Login</h1>

        <?php if ($error): ?>
            <div class="login-alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <label for="username">Email</label>
            <input type="email" id="username" name="username" required autofocus>
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
            <button type="submit" class="btn-primary">Access Portal</button>
        </form>
    </div>
</body>
</html>
