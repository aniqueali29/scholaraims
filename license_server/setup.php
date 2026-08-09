<?php
require_once __DIR__ . '/config.php';
secure_session_start();

// Already set up — nothing to do here.
if (!no_admins_exist($l_conn)) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Your session expired. Please reload and try again.";
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (strlen($password) < 10) {
            $error = "Password must be at least 10 characters.";
        } elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
        } elseif (!no_admins_exist($l_conn)) {
            // Race guard: someone else finished setup in the meantime.
            header("Location: login.php");
            exit;
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $l_conn->prepare("INSERT INTO admins (email, password_hash, is_active) VALUES (?, ?, 1)");
            $stmt->bind_param("ss", $email, $hash);

            if ($stmt->execute()) {
                $admin_id = $l_conn->insert_id;
                $stmt->close();

                session_regenerate_id(true);
                $_SESSION['l_admin_logged_in'] = true;
                $_SESSION['l_admin_id'] = (int)$admin_id;
                $_SESSION['l_admin_email'] = $email;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                log_admin_activity($l_conn, 'setup', 'First admin account created');

                header("Location: index.php");
                exit;
            } else {
                $error = "Could not create the account. Please try again.";
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup | Scholar Aims License Server</title>
    <link href="assets/style.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body class="login-wrap">
    <div class="login-card" style="max-width: 420px;">
        <div class="login-brand">Scholar Aims &middot; First-Run Setup</div>
        <h1 class="login-title">Create Your Admin Account</h1>
        <p class="text-muted" style="font-size:13px; margin-top:-14px; margin-bottom:22px; color:rgba(255,255,255,0.5);">
            No admin account exists yet. This screen only appears once — after this account is created, use the normal login page.
        </p>

        <?php if ($error): ?>
            <div class="login-alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required autofocus value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required minlength="10">
            <label for="confirm_password">Confirm Password</label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="10">
            <button type="submit" class="btn-primary">Create Admin Account</button>
        </form>
    </div>
</body>
</html>
