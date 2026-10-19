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
require_once('../includes/AuthSessionService.php');

enforceCleanPublicRoute('login.php', 'login');

$security    = new SecurityHelper($conn);
$authService = new AuthService($conn);
$appBase     = getAppBaseUrl();
ob_start();

$error_message = "";
$redirect_url = isset($_GET['redirect']) ? trim($_GET['redirect']) : '';

// --- SECURITY: Already Logged In Redirect ---
if (isset($_SESSION['user_id'])) {
    if (!empty($_SESSION['force_2fa_setup'])) {
        header("Location: " . $appBase . "auth/setup_2fa.php");
    } elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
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
                header("Location: " . $appBase . "auth/verify_2fa.php");
                exit();
            }

            $sessionResult = (new AuthSessionService($conn))->establish($loginResult, $security);
            if (empty($sessionResult['success'])) {
                AuthSessionService::clearLocalSession();
                $error_message = (string)($sessionResult['message'] ?? 'A secure login session could not be established.');
            } else {
                $authenticatedRole = (string)$loginResult['role'];
                $force2FASetup = !empty($loginResult['force_2fa_setup']);
                session_write_close();

                if (ob_get_level() > 0) ob_clean();

                if ($force2FASetup) {
                    header("Location: " . $appBase . "auth/setup_2fa.php");
                } elseif ($authenticatedRole === 'student') {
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
}

// Resolve Institution Logo
$loginLogo = AuthService::getAuthLogoPath($conn, $appBase);
$loginBrandName = AuthService::getAuthBrandName($conn);
$turnstileEnabled = AuthService::isTurnstileEnabled($conn);
$turnstileSiteKey = AuthService::getTurnstileSiteKey($conn);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/login_layout.php');
$conn->close();
