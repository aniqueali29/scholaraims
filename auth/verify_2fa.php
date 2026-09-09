<?php
// auth/verify_2fa.php
require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/security.php');

if (!isset($_SESSION['2fa_pending']) || !isset($_SESSION['2fa_user_id'])) {
    header("Location: login.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken()) {
        $error = "Invalid security token. Please refresh and try again.";
    } else {
        $code = trim($_POST['code'] ?? '');
    
    // Fetch Secret
    $userId = $_SESSION['2fa_user_id'];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $conn->prepare("SELECT two_factor_secret, email, username, name, institution_id, role, is_verified, technology_id, department_id FROM users WHERE id = ? AND blocked = 0 AND is_verified = 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($res) {
        $helper = new SecurityHelper($conn);
        $throttleEmail = '2fa:' . strtolower((string)$res['email']);
        if (!$helper->checkLoginThrottle($ip, $throttleEmail)) {
            unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id']);
            $helper->logActivity($userId, $res['email'], 'Login 2FA Locked', 'Too many invalid TOTP attempts');
            $error = "Too many invalid codes. Please sign in again.";
        } elseif ($helper->verifyTOTP($res['two_factor_secret'], $code)) {
            // Success - Set Session
            unset($_SESSION['2fa_pending']);
            unset($_SESSION['2fa_user_id']);
            
            $_SESSION['user_id'] = $userId;
            $_SESSION['email'] = $res['email'];
            $_SESSION['username'] = $res['username'];
            $_SESSION['name'] = $res['name'];
            $_SESSION['institution_id'] = $res['institution_id'];
            $_SESSION['role'] = $res['role'];
            $_SESSION['technology_id'] = $res['technology_id'];
            $_SESSION['department_id'] = $res['department_id'];
            
            // Student ID Resolution logic (Ported from login.php)
            $db_username = $res['username'];
            $db_email = $res['email'];
            $is_student = false;
            $resolved_student_id = null;
            
            // 1. Try finding in students table by Username
            $institution_id = (int)$res['institution_id'];
            if (!empty($db_username)) {
                $stu_q = $conn->prepare("SELECT id FROM students WHERE username = ? AND institution_id = ?");
                $stu_q->bind_param("si", $db_username, $institution_id);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }
            
            // 2. If not found, try by Email
            if (!$is_student && !empty($db_email)) {
                $stu_q = $conn->prepare("SELECT id FROM students WHERE email = ? AND institution_id = ?");
                $stu_q->bind_param("si", $db_email, $institution_id);
                $stu_q->execute();
                $stu_res = $stu_q->get_result();
                if ($stu_row = $stu_res->fetch_assoc()) {
                    $resolved_student_id = $stu_row['id'];
                    $is_student = true;
                }
                $stu_q->close();
            }

            $final_role = $res['role'];
            if ($is_student && !in_array($res['role'], ['admin', 'institution_admin', 'super_admin', 'teacher', 'staff'], true)) {
                $final_role = 'student';
                $_SESSION['role'] = $final_role;
                $_SESSION['student_id'] = $resolved_student_id;
            }
            
            // Log It
            $helper->logActivity($userId, $res['email'], 'Login 2FA', '2FA Verification Successful');
            
             $base = getAppBaseUrl();
             if ($final_role === 'student') {
                  header("Location: " . $base . "portal");
             } else {
                  header("Location: " . $base . "dashboard");
             }
            exit;
        } else {
            $error = "Invalid Code. Please try again.";
            $helper->logLogin($ip, $throttleEmail, 'failure');
            if (!$helper->checkLoginThrottle($ip, $throttleEmail)) {
                unset($_SESSION['2fa_pending'], $_SESSION['2fa_user_id']);
                $error = "Too many invalid codes. Please sign in again.";
            }
            $helper->logActivity($userId, $res['email'], 'Login 2FA Fail', 'Invalid TOTP Code entered');
        }
        } else {
            $error = "User not found.";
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
