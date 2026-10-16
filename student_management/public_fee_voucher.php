<?php
/**
 * Public fee voucher finder controller.
 * Students verify two identity attributes before receiving the existing
 * unguessable, token-protected challan URL.
 */
ob_start();
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/database_rate_limiter.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/registration_context.php';

header('Cache-Control: no-store, private');
header('Pragma: no-cache');

$errorMessage = '';
$rollNumber = '';
$verification = '';
$voucherLookup = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rollNumber = trim((string)($_POST['roll_number'] ?? ''));
    $verification = trim((string)($_POST['verification'] ?? ''));
    $captcha = trim((string)($_POST['captcha'] ?? ''));

    if (!verifyCSRFToken()) {
        $errorMessage = 'Your request expired. Please refresh the page and try again.';
    } elseif ($captcha === '' || !isset($_SESSION['captcha_answer']) || (int)$captcha !== (int)$_SESSION['captcha_answer']) {
        $errorMessage = 'The security answer was incorrect. Please try again.';
    } else {
        unset($_SESSION['captcha_answer']);
        $rateLimiter = new DatabaseRateLimiter($conn);
        $ipAddress = getUserIP();
        $rateCheck = $rateLimiter->check(hash('sha256', $ipAddress), 'public_fee_voucher_lookup', 10, 900);
        if (empty($rateCheck['allowed'])) {
            http_response_code(429);
            $errorMessage = 'Too many attempts. Please wait before trying again.';
        } else {
            $voucherLookup = FeePrintService::findPublicStudentVouchers($conn, $rollNumber, $verification);
            if ($voucherLookup !== null) {
                $verification = '';
            } else {
                $errorMessage = 'The details did not match a student record.';
            }
        }
    }
}

$appBase = getAppBaseUrl();
$voucherInstitution = resolveRegistrationInstitution($conn);
$voucherInstitutionId = (int)($voucherInstitution['id'] ?? 0);
$voucherLogo = AuthService::getAuthLogoPath($conn, $appBase, $voucherInstitutionId ?: null);
$voucherBrandName = AuthService::getAuthBrandName($conn, $voucherInstitutionId ?: null);
require __DIR__ . '/views/public_fee_voucher/layout.php';
