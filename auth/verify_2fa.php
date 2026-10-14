<?php
// auth/verify_2fa.php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

if (!isset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_login_payload'])
    || !is_array($_SESSION['2fa_login_payload'])) {
    header("Location: login.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = $_SESSION['2fa_login_payload'];
    $userId = (int)$_SESSION['2fa_user_id'];
    $institutionId = (int)($payload['institution_id'] ?? 0);
    $ip = getUserIP();
    $helper = new SecurityHelper($conn);
    $authContext = [
        'institution_id' => $institutionId,
        'actor_category' => ($payload['role'] ?? '') === 'student' ? 'student' : 'user_admin',
        'user_id' => $userId,
        'student_id' => !empty($payload['student_id']) ? (int)$payload['student_id'] : null,
        'role_snapshot' => (string)($payload['role'] ?? 'staff'),
        'identifier' => (string)($payload['email'] ?? 'unknown'),
        'ip_address' => $ip,
        'authentication_stage' => 'two_factor',
    ];

    if (!verifyCSRFToken()) {
        $helper->logAuthenticationEvent($authContext + [
            'event_type' => 'two_factor_failure',
            'outcome' => 'failure',
            'reason_code' => 'csrf_failed',
        ]);
        $error = "Invalid security token. Please refresh and try again.";
    } else {
        $code = trim((string)($_POST['code'] ?? ''));

        $stmt = $conn->prepare("SELECT two_factor_secret, email FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 LIMIT 1");
        $stmt->bind_param('ii', $userId, $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$res || !hash_equals((string)($payload['email'] ?? ''), (string)$res['email'])) {
            unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_login_payload']);
            $helper->logAuthenticationEvent($authContext + [
                'event_type' => 'two_factor_failure',
                'outcome' => 'revoked',
                'reason_code' => 'challenge_invalidated',
            ]);
            $error = "Your login session is no longer valid. Please sign in again.";
        } else {
            $throttleEmail = '2fa:' . strtolower((string)$res['email']);
            if (!$helper->checkLoginThrottle($ip, $throttleEmail)) {
                unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_login_payload']);
                $helper->logAuthenticationEvent($authContext + [
                    'event_type' => 'two_factor_blocked',
                    'outcome' => 'blocked',
                    'reason_code' => 'rate_limited',
                ]);
                $error = "Too many invalid codes. Please sign in again.";
            } elseif ($helper->verifyTOTP((string)$res['two_factor_secret'], $code)) {
                unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id'], $_SESSION['2fa_login_payload']);
                foreach (['user_id', 'email', 'username', 'name', 'institution_id', 'technology_id', 'department_id', 'role', 'permissions'] as $key) {
                    $_SESSION[$key] = $payload[$key] ?? null;
                }
                if (!empty($payload['is_student'])) {
                    $_SESSION['student_id'] = $payload['student_id'];
                }
                $_SESSION['force_password_change'] = !empty($payload['force_password_change']);
                $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));
                session_regenerate_id(true);
                $helper->logAuthenticationEvent($authContext + [
                    'event_type' => 'login_success',
                    'outcome' => 'success',
                    'reason_code' => 'two_factor_verified',
                    'session_id' => session_id(),
                ]);

                $base = getAppBaseUrl();
                header('Location: ' . $base . (($payload['role'] ?? '') === 'student' ? 'portal' : 'dashboard'));
                exit;
            } else {
                $error = "Invalid Code. Please try again.";
                $helper->logAuthenticationEvent($authContext + [
                    'event_type' => 'two_factor_failure',
                    'outcome' => 'failure',
                    'reason_code' => 'invalid_code',
                ]);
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
    <title>Two-Factor Verification</title>
    <?php include '../includes/favicons.php'; ?>
    <link rel="stylesheet" href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" />
    <style>
        body { background: #f4f6f9; display: flex; align-items: center; justify-content: center; height: 100vh; }
        .card { border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: 15px; }
        .otp-input { letter-spacing: 5px; text-align: center; font-size: 1.5rem; }
    </style>
</head>
<body>
    <div class="col-md-4">
        <div class="card p-4">
            <div class="text-center mb-4">
                <h4 class="fw-bold">Two-Factor Authentication</h4>
                <p class="text-muted">Enter the 6-digit code from your authenticator app.</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <?php echo getCSRFTokenField(); ?>
                <div class="mb-4">
                    <input type="text" name="code" class="form-control otp-input" placeholder="000000" maxlength="6" autofocus required>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2">Verify</button>
            </form>
            <div class="text-center mt-3">
                <a href="login.php" class="text-decoration-none text-muted small">Back to Login</a>
            </div>
        </div>
    </div>
</body>
</html>
