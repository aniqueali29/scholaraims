<?php
/**
 * ScholarAIMS - Registration Form Builder Controller
 * Part of ScholarAIMS Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/url_helpers.php');
require_once('../includes/qr_image_helper.php');
require_once('../includes/RegistrationService.php');

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

function registrationBuilderDeny(string $message = 'Access denied.', int $statusCode = 403): void {
    global $isAjax;
    http_response_code($statusCode);
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo "<div class='alert alert-danger m-4'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</div>";
    }
    exit;
}

requireLogin(
    $_SERVER['REQUEST_URI'] ?? null,
    $isAjax || $_SERVER['REQUEST_METHOD'] === 'POST',
    ['success' => false, 'message' => 'Please sign in with a staff account.'],
    "<div class='alert alert-danger m-4'>Please sign in with a staff account.</div>"
);

if (($_SESSION['role'] ?? '') === 'student') {
    registrationBuilderDeny('Please sign in with a staff account.', 401);
}

$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];
$userEmail = $_SESSION['email'] ?? 'Unknown Admin';

if (!checkPermission('registration_form')) {
    registrationBuilderDeny('You do not have permission to manage the registration form.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        registrationBuilderDeny('Invalid security token.');
    }
}

// Handle AJAX Actions via RegistrationService
if (isset($_POST['action'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    $action = $_POST['action'];
    requirePageAction('registration_builder', $action);

    if ($action === 'add_step') {
        echo json_encode(RegistrationService::addStep($conn, $inst_id, $_POST['title'] ?? '', $_POST['description'] ?? '', $userEmail));
        exit;
    }

    if ($action === 'rename_step') {
        echo json_encode(RegistrationService::renameStep($conn, $inst_id, (int)($_POST['id'] ?? 0), $_POST['title'] ?? '', $userEmail));
        exit;
    }

    if ($action === 'delete_step') {
        echo json_encode(RegistrationService::deleteStep($conn, $inst_id, (int)($_POST['id'] ?? 0), $userEmail));
        exit;
    }

    if ($action === 'reorder_steps') {
        $order = is_array($_POST['order'] ?? null) ? $_POST['order'] : [];
        echo json_encode(RegistrationService::reorderSteps($conn, $inst_id, $order, $userEmail));
        exit;
    }

    if ($action === 'add_field') {
        $stepId = (int)($_POST['step_id'] ?? 0);
        echo json_encode(RegistrationService::addField($conn, $inst_id, $stepId, $_POST, $userEmail));
        exit;
    }

    if ($action === 'update_field') {
        $fieldId = (int)($_POST['id'] ?? 0);
        echo json_encode(RegistrationService::updateField($conn, $inst_id, $fieldId, $_POST, $userEmail));
        exit;
    }

    if ($action === 'delete_field') {
        $fieldId = (int)($_POST['id'] ?? 0);
        echo json_encode(RegistrationService::deleteField($conn, $inst_id, $fieldId, $userEmail));
        exit;
    }

    if ($action === 'reorder_fields') {
        $order = is_array($_POST['order'] ?? null) ? $_POST['order'] : [];
        echo json_encode(RegistrationService::reorderFields($conn, $inst_id, $order, $userEmail));
        exit;
    }

    if ($action === 'toggle_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $status = !empty($_POST['status']) ? 1 : 0;
        echo json_encode(RegistrationService::toggleSessionRegistration($conn, $inst_id, $sessionId, $status, $userEmail));
        exit;
    }

    if ($action === 'toggle_global_registration') {
        $status = !empty($_POST['status']) ? 1 : 0;
        echo json_encode(RegistrationService::toggleGlobalRegistration($conn, $inst_id, $status, $userEmail));
        exit;
    }

    if ($action === 'save_payment_settings') {
        if (isset($_POST['section'])) {
            echo json_encode(RegistrationService::savePortalSection($conn, $inst_id, $_POST, $userEmail));
            exit;
        }
        $fee = (float)($_POST['registration_fee'] ?? 0);
        $bank = $_POST['bank_details'] ?? '';
        $support = $_POST['support_link'] ?? '';
        $enablePayment = isset($_POST['enable_registration_payment']) ? 1 : 0;
        echo json_encode(RegistrationService::savePaymentSettings($conn, $inst_id, $fee, $bank, $support, $enablePayment, $userEmail));
        exit;
    }

    if ($action === 'reset_to_default') {
        echo json_encode(RegistrationService::resetToDefault($conn, $inst_id, $userEmail));
        exit;
    }
}

// Fetch View Data
$data = RegistrationService::getRegistrationBuilderData($conn, $inst_id);
$instData       = $data['instData'];
$currencySymbol = $data['currencySymbol'];
$isRegActive    = $data['isRegActive'];
$enablePayment  = $data['enablePayment'];
$steps          = $data['steps'];
$sessions       = $data['sessions'];
$portalUrl      = getAbsoluteAppBaseUrl('registration-portal/') . '?inst_id=' . $inst_id;
$admissionQrUri = scholarAimsQrSvgUri($portalUrl);

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Registration Form Builder | Admin</title>
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/registration_builder.css?v=<?= filemtime(__DIR__ . '/assets/css/registration_builder.css') ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
    <link rel="stylesheet" href="assets/css/registration_builder.css?v=<?= filemtime(__DIR__ . '/assets/css/registration_builder.css') ?>">
<?php endif; ?>
    <div class="sa-module-page admission-builder" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <!-- Header Partial -->
        <?php include(__DIR__ . '/views/registration/header.php'); ?>

        <nav class="builder-tabs" aria-label="Admission form builder">
            <?php foreach (['form' => ['forms', 'Form builder'], 'settings' => ['adjustments', 'Portal settings'], 'share' => ['share', 'Share portal']] as $key => [$icon, $label]): ?>
                <button type="button" data-builder-tab="<?= $key ?>" aria-controls="builder-<?= $key ?>" aria-pressed="<?= $key === 'form' ? 'true' : 'false' ?>">
                    <i class="ti ti-<?= $icon ?>" aria-hidden="true"></i><?= $label ?>
                </button>
            <?php endforeach; ?>
        </nav>
        <section id="builder-form">
            <?php include __DIR__ . '/views/registration/step_list.php'; ?>
        </section>
        <?php include __DIR__ . '/views/registration/portal_controls.php'; ?>
        <?php include __DIR__ . '/views/registration/share.php'; ?>
    </div>

    <!-- Modals Partial -->
    <?php include(__DIR__ . '/views/registration/modals.php'); ?>

    <script src="assets/js/registration_builder.js?v=<?= filemtime(__DIR__ . '/assets/js/registration_builder.js') ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
