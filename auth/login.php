<?php
/**
 * ScholarAIMS - Authentication Gateway Controller
 * Refactored Orchestrator Controller (Step 64)
 */

include('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/AuthService.php');

enforceCleanPublicRoute('login.php', 'login');

$security    = new SecurityHelper($conn);
$authService = new AuthService($conn);
$appBase     = getAppBaseUrl();
ob_start();

$error_message = "";
$redirect_url = isset($_GET['redirect']) ? trim($_GET['redirect']) : '';

// --- SECURITY: Already Logged In Redirect ---
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
        header("Location: " . $appBase . "portal");
    } else {
        header("Location: " . $appBase . "dashboard");
    }
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!verifyCSRFToken()) {
        $error_message = "Invalid security token. Please refresh the page and try again.";
    } else {
        $email         = trim($_POST['email'] ?? '');
        $password      = (string)($_POST['password'] ?? '');
        $redirect_url  = isset($_POST['redirect']) ? trim($_POST['redirect']) : '';
        $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';

        $loginResult = $authService->attemptLogin($email, $password, $captcha_input, $security);

        if (!$loginResult['success']) {
            $error_message = $loginResult['error'];
        } else {
            if (!empty($loginResult['require_2fa'])) {
                $_SESSION['2fa_pending'] = true;
                $_SESSION['2fa_user_id'] = $loginResult['user_id'];
                $_SESSION['2fa_login_payload'] = $loginResult;
                header("Location: verify_2fa.php");
                exit();
            }

            $_SESSION['user_id']        = $loginResult['user_id'];
            $_SESSION['email']          = $loginResult['email'];
            $_SESSION['username']       = $loginResult['username'];
            $_SESSION['name']           = $loginResult['name'];
            $_SESSION['institution_id'] = $loginResult['institution_id'];
            $_SESSION['technology_id']  = $loginResult['technology_id'];
            $_SESSION['department_id']  = $loginResult['department_id'];
            $_SESSION['role']           = $loginResult['role'];
            $_SESSION['permissions']    = $loginResult['permissions'];
            if (!empty($loginResult['is_student'])) {
                $_SESSION['student_id'] = $loginResult['student_id'];
            }
            $_SESSION['force_password_change'] = !empty($loginResult['force_password_change']);
            $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));

            session_regenerate_id(true);
            session_write_close();

            if (ob_get_level() > 0) ob_clean();

            if ($_SESSION['role'] === 'student') {
                header("Location: " . $appBase . "portal");
            } elseif (!empty($redirect_url) && strpos($redirect_url, '/') === 0 && strpos($redirect_url, '/dashboard') !== 0) {
                header("Location: " . $redirect_url);
            } else {
                header("Location: " . $appBase . "dashboard");
            }
            exit();
        }
    }
}

// Resolve Institution Logo
$loginLogo = AuthService::getAuthLogoPath($conn, $appBase);
$loginBrandName = AuthService::getAuthBrandName($conn);
$turnstileEnabled = AuthService::isTurnstileEnabled($conn);
$turnstileSiteKey = AuthService::getTurnstileSiteKey($conn);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/login_layout.php');
$conn->close();
