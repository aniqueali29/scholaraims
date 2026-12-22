<?php
/**
 * ScholarAIMS - Institution Profile & Settings Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 1,943 lines into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/InstitutionService.php');
require_once('../includes/AcademicRiskService.php');
require_once('../includes/SmsService.php');
require_once('../includes/database_rate_limiter.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn, 'index.php');
$institution_id = (int)$institution['id'];
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';
$isInstallationOwner = strtolower((string)($_SESSION['role'] ?? '')) === 'super_admin';
$canManageGlobalSmtp = $isInstallationOwner && !MailConfig::isEnvironmentLocked();
$canManageMessagingTransport = $isInstallationOwner;
$canManageLoginSecurity = in_array(strtolower((string)($_SESSION['role'] ?? '')), ['super_admin'], true);

// ACCESS CONTROL: Authorized staff with 'institution_profile' permission
if (!checkPermission('institution_profile')) {
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'><i class='fas fa-lock fa-3x text-danger mb-3'></i><h3>Access Denied</h3><p class='text-muted'>You do not have permission to access the Institution Profile.</p></div>";
    exit;
}

$institutionService = new InstitutionService($conn);

// ── AJAX: Instant logo / favicon upload ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_brand_upload'])) {
    header('Content-Type: application/json');
    if (!verifyCSRFToken()) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token.']);
        exit;
    }
    $type = $_POST['ajax_brand_upload'];
    $fileKey = ($type === 'logo') ? 'logo' : (($type === 'logo_small') ? 'logo_small' : 'favicon');
    
    if (isset($_FILES[$fileKey])) {
        $result = $institutionService->handleBrandUpload($institution_id, $type, $_FILES[$fileKey], $userEmail);
    } else {
        $result = ['success' => false, 'message' => 'No file uploaded.'];
    }
    echo json_encode($result);
    exit;
}

// ── AJAX: Restore a branding asset to the ScholarAIMS default ────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_brand_remove'])) {
    header('Content-Type: application/json');
    if (!verifyCSRFToken()) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token.']);
        exit;
    }

    echo json_encode($institutionService->removeBrandAsset(
        $institution_id,
        (string)$_POST['ajax_brand_remove'],
        $userEmail
    ));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_mail_action'])) {
    header('Content-Type: application/json');
    if (!verifyCSRFToken()) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token.']);
        exit;
    }

    $action = $_POST['ajax_mail_action'];
    if ($action === 'test_smtp') {
        if (!$canManageGlobalSmtp) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Global SMTP testing requires super-administrator access.']);
            exit;
        }
        $identifier = $institution_id . ':' . (int)($_SESSION['user_id'] ?? 0);
        $limit = (new DatabaseRateLimiter($conn))->check($identifier, 'institution_profile_test_smtp', 3, 600);
        if (empty($limit['allowed'])) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'message' => 'Too many SMTP test requests. Please wait before trying again.',
                'retry_after' => (int)($limit['reset_in'] ?? 600),
            ]);
            exit;
        }
        echo json_encode($institutionService->sendSmtpTest($institution_id, $_POST['test_email'] ?? '', $userEmail));
        exit;
    }
    if ($action === 'connect_brevo_webhook') {
        if (!$canManageGlobalSmtp) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Brevo delivery tracking requires installation-owner access.']);
            exit;
        }
        echo json_encode($institutionService->connectBrevoWebhook(
            $institution_id,
            $_POST['brevo_api_key'] ?? '',
            $_POST['public_app_url'] ?? '',
            $userEmail
        ));
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown mail action.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_sms_action'])) {
    header('Content-Type: application/json');
    if (!verifyCSRFToken()) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token.']);
        exit;
    }

    $action = $_POST['ajax_sms_action'];
    if ($action === 'test_message') {
        if (!$canManageMessagingTransport) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Gateway testing requires installation-owner access.']);
            exit;
        }
        $identifier = $institution_id . ':' . (int)($_SESSION['user_id'] ?? 0);
        $limit = (new DatabaseRateLimiter($conn))->check($identifier, 'institution_profile_test_message', 3, 600);
        if (empty($limit['allowed'])) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'message' => 'Too many messaging test requests. Please wait before trying again.',
                'retry_after' => (int)($limit['reset_in'] ?? 600),
            ]);
            exit;
        }
        $settings = SmsService::getInstitutionSettings($conn, $institution_id) ?? [];
        $result = SmsService::runLiveTest($conn, $institution_id, $settings, $_POST['test_phone'] ?? '', $institution);
        $sent = !empty($result['success']) && ($result['status'] ?? '') === 'provider_accepted';
        $error = $result['error'] ?? null;
        $phone = MessagingQueueService::normalizePhoneForInstitution(
            $conn,
            $institution_id,
            trim((string)($_POST['test_phone'] ?? ''))
        );

        $result['success'] = $sent;
        $result['message'] = $sent
            ? 'Test message accepted by the provider for ' . $phone . '. Final delivery is confirmed separately.'
            : ($error ?: ($result['message'] ?? 'Test message failed. Check gateway settings and delivery logs.'));

        echo json_encode($result);
        exit;
    }
    if (in_array($action, ['save_recipient_policy', 'clear_recipient_suppression'], true)) {
        if (!$canManageMessagingTransport) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Recipient messaging policy requires installation-owner access.']);
            exit;
        }
        $phone = (string)($_POST['phone_number'] ?? '');
        $channel = (string)($_POST['channel'] ?? 'sms');
        if ($action === 'clear_recipient_suppression') {
            $result = SmsService::clearRecipientSuppression($conn, $institution_id, $phone, $channel, $userEmail);
            echo json_encode($result);
            exit;
        }
        $result = SmsService::updateRecipientPolicy($conn, $institution_id, $_POST, $userEmail);
        echo json_encode($result);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown message action.']);
    exit;
}

$message = '';
$messageType = '';
$hasProSmsAddon = !empty($institution['has_pro_sms_addon']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_section'])) {
    header('Content-Type: application/json');
    if (!verifyCSRFToken()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token. Please refresh.']);
        exit;
    }
    echo json_encode($institutionService->saveProfileSection($institution_id, $_POST, $userEmail));
    exit;
}

// Handle General Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_institution'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token. Please refresh.";
        $messageType = 'error';
    } else {
        $res = $institutionService->updateGeneralProfile($institution_id, $_POST, $_FILES ?? null, $userEmail);
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'error';
    }
}

// Handle SMS / WhatsApp Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_sms'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $res = $institutionService->updateSmsSettings($institution_id, $_POST, $userEmail, $hasProSmsAddon, $canManageMessagingTransport);
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'error';
    }
}

// Handle SMTP Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_smtp'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $res = $institutionService->updateSmtpSettings($institution_id, $_POST, $userEmail, $canManageGlobalSmtp);
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'error';
    }
}

// Handle CAPTCHA Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_captcha'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $res = $institutionService->updateCaptchaSettings($institution_id, $_POST, $userEmail);
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_login_security'])) {
    if (!verifyCSRFToken()) {
        $message = "Invalid or expired security token.";
        $messageType = 'error';
    } else {
        $res = $institutionService->updateLoginSecuritySettings($institution_id, $_POST, $userEmail, $canManageLoginSecurity);
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'error';
    }
}

$requestedTab = $_POST['active_tab'] ?? $_GET['tab'] ?? null;
$profileData = $institutionService->getProfileData($institution_id, $requestedTab);

$institution              = $profileData['institution'];
$global_active_session_id = $profileData['global_active_session_id'];
$enabled_modules          = $profileData['enabled_modules'];
$academic_sessions        = $profileData['academic_sessions'];
$dept_count               = $profileData['dept_count'];
$class_count              = $profileData['class_count'];
$student_count            = $profileData['student_count'];
$sms_settings             = $profileData['sms_settings'];
$messagingCredentialHealth = $canManageMessagingTransport
    ? SmsService::credentialHealth($conn, $institution_id)
    : ['configured' => false, 'label' => 'Restricted', 'message' => ''];
$messagingWorkerHealth    = SmsService::workerHealth($conn);
$messagingRecipientPolicies = $canManageMessagingTransport
    ? MessagingQueueService::listRecipientPolicies($conn, $institution_id)
    : [];
$captcha_settings         = $profileData['captcha_settings'];
$active_tab               = $profileData['active_tab'];
$login_security_settings  = $canManageLoginSecurity ? $institutionService->getLoginSecuritySettings($institution_id) : ['active' => false, 'until' => 0, 'reason' => ''];
$securityEmailSummary     = $canManageGlobalSmtp ? $institutionService->getSecurityEmailSummary($institution_id) : ['detected' => 0, 'attempted' => 0, 'delivered' => 0, 'attention' => 0];
if (!$canManageLoginSecurity && $active_tab === 'tab-security-testing') {
    $active_tab = 'tab-branding';
}
$displayLogo              = $profileData['displayLogo'];
$displaySmallLogo         = $profileData['displaySmallLogo'] ?? $displayLogo;
$displayFavicon           = $profileData['displayFavicon'];

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
?>

<link rel="stylesheet" href="assets/css/institution_profile.css?v=<?= filemtime(__DIR__ . '/assets/css/institution_profile.css') ?>">

<div class="sa-module-page iprofile-wrap">
    <?php if ($message): ?>
        <script nonce="<?php echo CSP_NONCE; ?>">
            (function() {
                const triggerToast = () => {
                    if (typeof window.showToast === 'function') {
                        window.showToast(<?php echo json_encode($message); ?>, <?php echo json_encode($messageType); ?>);
                    }
                };
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', triggerToast);
                } else {
                    triggerToast();
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Hero Header Partial -->
    <?php include(__DIR__ . '/views/settings/institution_profile/hero_header.php'); ?>

    <!-- Tab Navigation Partial -->
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_navigation.php'); ?>

    <?php include(__DIR__ . '/views/settings/institution_profile/tab_branding.php'); ?>
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_leadership.php'); ?>
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_academic.php'); ?>

    <!-- Tab 4: SMTP Configuration Partial -->
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_smtp.php'); ?>

    <!-- Tab 5: Messaging (SMS & WhatsApp) Configuration Partial -->
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_sms.php'); ?>

    <!-- Tab 6: Login CAPTCHA Configuration Partial -->
    <?php include(__DIR__ . '/views/settings/institution_profile/tab_captcha.php'); ?>

    <?php if ($canManageLoginSecurity): ?>
        <?php include(__DIR__ . '/views/settings/institution_profile/tab_security_testing.php'); ?>
    <?php endif; ?>
</div>

<script src="assets/js/institution_profile.js?v=<?= filemtime(__DIR__ . '/assets/js/institution_profile.js') ?>"></script>

<?php
ob_end_flush();
?>
