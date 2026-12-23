<?php
/**
 * Provisional Admission
 * Thin controller for paid-form conversion and initial challan generation.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/url_helpers.php');
require_once('../includes/AdmissionFormVoucherService.php');
require_once('../includes/ProvisionalAdmissionService.php');
require_once('../includes/ProgramCapacityService.php');
require_once('../includes/StudentService.php');
require_once('../includes/FeeSettingsService.php');
require_once('../includes/RollNumberService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$canManageAdmissions = checkPermission('admission_lifecycle');
$canSetAdmissionInstallmentTerms = checkPermission('admission_installment_terms') || checkPermission('fee_invoice_adjust');
if (!$canManageAdmissions) {
    http_response_code(403);
    die('Access Denied.');
}

enforceCleanAppRoute('provisional_admission.php');
$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$activeSessionId = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = (string)($_SESSION['email'] ?? $_SESSION['username'] ?? 'system');
try {
    $instTz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Throwable $e) {
    $instTz = new DateTimeZone('Asia/Karachi');
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$voucherService = new AdmissionFormVoucherService($conn, $institutionId, $activeSessionId, $instTz);
$provisionalService = new ProvisionalAdmissionService($conn, $institutionId, $activeSessionId, $instTz);
$studentService = new StudentService($conn, $institutionId, $activeSessionId, $instTz);
$feeSettingsService = new FeeSettingsService($conn, $institutionId);
$feeExemptionService = new FeeExemptionService($conn, $institutionId, $activeSessionId);
$eligibleApprovers = $feeExemptionService->getEligibleApprovers($userId);
$settings = $feeSettingsService->getFinanceSettings();
$dueDateDefaults = $feeSettingsService->getDueDateDefaults($instTz);
$workflowEnabled = !empty($settings['provisional_admission_enabled']);
$seatHoldHours = max(1, min(720, (int)($settings['provisional_seat_hold_hours'] ?? 72)));
$provisionalDeadline = (new DateTimeImmutable('now', $instTz))->modify("+{$seatHoldHours} hours");
$provisionalDueDate = $provisionalDeadline->format('Y-m-d');
$admissionPackageDueDate = $dueDateDefaults['admission_package_due_date'];
$tuitionFirstDueDate = $dueDateDefaults['tuition_first_due_date'];
$provisionalDeadlineLabel = $provisionalDeadline->format('F j, Y g:i A T');
$voucherRef = substr(trim((string)($_POST['voucher_ref'] ?? $_GET['voucher_ref'] ?? '')), 0, 50);
$notice = null;
$result = null;

$feePlanService = new StudentFeePlanService($conn, $institutionId, $activeSessionId, $instTz);
$loadEligiblePlans = static function (int $sessionId, int $technologyId, string $className = '') use ($feePlanService): array {
    return $feePlanService->getEligiblePlansForPlacementContext($sessionId, $technologyId, $className);
};

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (string)($_GET['action'] ?? '') === 'capacity') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$workflowEnabled) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'The provisional admission workflow is disabled.']);
        exit;
    }

    $capacityVoucher = $voucherService->findByRef($voucherRef);
    if (($capacityVoucher['status'] ?? '') !== 'success') {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Admission form voucher not found.']);
        exit;
    }

    $capacityTechnologyId = (int)($_GET['technology_id'] ?? 0);
    $capacitySessionId = (int)($capacityVoucher['voucher']['session_id'] ?? 0);
    try {
        $capacityResult = (new ProgramCapacityService($conn, $institutionId, $activeSessionId))
            ->getProgramCapacity($capacityTechnologyId, $capacitySessionId);
        echo json_encode(['status' => 'success', 'capacity' => $capacityResult]);
    } catch (DomainException $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('Provisional capacity lookup failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Unable to load seat availability.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (string)($_GET['action'] ?? '') === 'roll_preview') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$workflowEnabled) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'The provisional admission workflow is disabled.']);
        exit;
    }

    $previewVoucher = $voucherService->findByRef($voucherRef);
    if (($previewVoucher['status'] ?? '') !== 'success') {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Admission form voucher not found.']);
        exit;
    }
    $previewVoucherRow = $previewVoucher['voucher'] ?? [];
    if (($previewVoucherRow['status'] ?? '') !== 'paid' || !empty($previewVoucherRow['student_id'])) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'This form is not available for a new provisional admission.']);
        exit;
    }

    $className = trim((string)($_GET['class_name'] ?? ''));
    $section = trim((string)($_GET['section'] ?? ''));
    $shift = trim((string)($_GET['shift'] ?? 'Morning'));
    $admissionType = trim((string)($_GET['admission_type'] ?? 'regular'));
    $technologyId = (int)($_GET['technology_id'] ?? 0);
    $sessionId = (int)($previewVoucherRow['session_id'] ?? 0);
    if ($technologyId <= 0 || $sessionId <= 0 || $className === '' || $section === '') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Select technology, class, and section to preview the roll number.']);
        exit;
    }

    try {
        $preview = (new RollNumberService($conn, $institutionId))->generateRollNumber([
            'technology_id' => $technologyId,
            'class_name' => $className,
            'section' => $section,
            'session_id' => $sessionId,
            'shift' => $shift,
            'admission_type' => $admissionType,
        ], null, false);
        if (empty($preview['success'])) {
            throw new DomainException($preview['message'] ?? 'Unable to preview the roll number.');
        }
        echo json_encode(['status' => 'success', 'roll_no' => (string)$preview['roll_no']]);
    } catch (DomainException $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('Provisional roll preview failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Unable to preview the roll number.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (string)($_GET['action'] ?? '') === 'eligible_plans') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$workflowEnabled) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'The provisional admission workflow is disabled.']);
        exit;
    }
    $planVoucher = $voucherService->findByRef($voucherRef);
    if (($planVoucher['status'] ?? '') !== 'success') {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Admission form voucher not found.']);
        exit;
    }
    try {
        $plans = $loadEligiblePlans(
            (int)($planVoucher['voucher']['session_id'] ?? 0),
            (int)($_GET['technology_id'] ?? 0),
            trim((string)($_GET['class_name'] ?? ''))
        );
        echo json_encode(['status' => 'success', 'plans' => $plans]);
    } catch (DomainException $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('Provisional eligible package lookup failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Unable to load eligible fee packages.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        $notice = ['status' => 'error', 'message' => 'Invalid security token. Please refresh and try again.'];
    } elseif (!$workflowEnabled) {
        $notice = ['status' => 'error', 'message' => 'The provisional admission workflow is disabled in Finance Settings.'];
    } else {
        $action = (string)($_POST['action'] ?? 'create_provisional');
        if ($action === 'join_waitlist') {
            $result = $provisionalService->joinWaitlist($voucherRef, $userEmail);
        } elseif ($action === 'create_provisional') {
            $discountChoice = (string)($_POST['tuition_discount_policy_id'] ?? '');
            $preset = str_starts_with($discountChoice, 'installment:');
            $result = $provisionalService->createFromPaidVoucher([
            'installment_discount_percent' => $preset ? (substr($discountChoice, strlen('installment:')) ?: 'invalid') : '',
            'voucher_ref' => $voucherRef,
            'technology_id' => (int)($_POST['technology_id'] ?? 0),
            'class_name' => (string)($_POST['class_name'] ?? ''),
            'section' => (string)($_POST['section'] ?? ''),
            'shift' => (string)($_POST['shift'] ?? ''),
            'admission_type' => (string)($_POST['admission_type'] ?? 'regular'),
            'concession_type' => (string)($_POST['concession_type'] ?? 'None'),
            'exemption_scope' => (string)($_POST['exemption_scope'] ?? ''),
            'exemption_reason' => (string)($_POST['exemption_reason'] ?? ''),
            'exemption_external_reference' => (string)($_POST['exemption_external_reference'] ?? ''),
            'approver_user_ids' => (array)($_POST['approver_user_ids'] ?? []),
            'enrollment_date' => (string)($_POST['enrollment_date'] ?? ''),
            'fee_plan_assignments' => [
                [
                    'fee_plan_id' => (int)($_POST['admission_plan_id'] ?? 0),
                    'billing_mode' => (string)($_POST['admission_billing_mode'] ?? '') === 'installments' ? 'installments' : 'one_time',
                    'installment_count' => $_POST['admission_installment_count'] ?? null,
                    'initial_installment_count' => $_POST['admission_initial_installment_count'] ?? 1,
                    'first_installment_amount' => $_POST['admission_first_amount'] ?? null,
                    'interval_months' => $_POST['admission_interval_months'] ?? 1,
                    'arrangement_notes' => $_POST['admission_arrangement_notes'] ?? '',
                    'first_due_date' => (string)($_POST['admission_due_date'] ?? $admissionPackageDueDate),
                ],
                [
                    'fee_plan_id' => (int)($_POST['tuition_plan_id'] ?? 0),
                    'discount_policy_id' => $preset ? 0 : (int)$discountChoice,
                    'billing_mode' => in_array((string)($_POST['tuition_billing_mode'] ?? ''), ['one_time', 'installments', 'deferred'], true)
                        ? (string)$_POST['tuition_billing_mode']
                        : 'installments',
                    'installment_count' => isset($_POST['installment_count']) && $_POST['installment_count'] !== ''
                        ? (int)$_POST['installment_count']
                        : null,
                    'initial_installment_count' => isset($_POST['initial_installment_count']) && $_POST['initial_installment_count'] !== ''
                        ? (int)$_POST['initial_installment_count']
                        : 1,
                    'first_installment_amount' => $_POST['first_installment_amount'] ?? null,
                    'second_installment_amount' => $_POST['second_installment_amount'] ?? null,
                    'recurring_amount' => $_POST['recurring_amount'] ?? null,
                    'interval_months' => (int)($_POST['interval_months'] ?? 1),
                    'first_due_date' => (string)($_POST['first_due_date'] ?? $tuitionFirstDueDate),
                    'promise_due_date' => (string)($_POST['promise_due_date'] ?? ''),
                    'arrangement_notes' => (string)($_POST['arrangement_notes'] ?? ''),
                ],
            ],
            'override_quota' => !empty($_POST['override_quota']),
            'override_quota_reason' => (string)($_POST['override_quota_reason'] ?? ''),
            ], $userEmail, $userId, $canSetAdmissionInstallmentTerms);
        } else {
            http_response_code(400);
            $result = ['status' => 'error', 'message' => 'Unknown provisional admission action.'];
        }
        $notice = $result;
        if (($result['status'] ?? '') === 'success' && empty($_GET['ajax'])) {
            $_SESSION['admission_form_voucher_notice'] = $result;
            header('Location: admission_form_vouchers.php');
            exit;
        }
    }
}

$voucherResult = $voucherRef !== '' ? $voucherService->findByRef($voucherRef) : ['status' => 'error', 'message' => 'Select a paid form voucher first.'];
$voucher = ($voucherResult['status'] ?? '') === 'success' ? ($voucherResult['voucher'] ?? null) : null;
if (!$notice && !$voucher) {
    $notice = $voucherResult;
}

$filterOptions = $studentService->getFilterOptions([], false);
$classes = $filterOptions['classes'] ?? [];
$classYears = $filterOptions['class_years'] ?? [];
$classSections = $filterOptions['class_sections'] ?? [];
$technologies = $filterOptions['technologies'] ?? [];
$voucherSessionId = (int)($voucher['session_id'] ?? 0);
$voucherTechnologyId = (int)($voucher['technology_id'] ?? 0);
try {
    $feePlans = ($voucherSessionId > 0 && $voucherTechnologyId > 0)
        ? $loadEligiblePlans($voucherSessionId, $voucherTechnologyId)
        : [];
} catch (Throwable $e) {
    $feePlans = [];
    $notice ??= ['status' => 'error', 'message' => $e->getMessage()];
}
$admissionPlans = array_values(array_filter($feePlans, static function(array $plan): bool {
    return strtolower((string)($plan['plan_type'] ?? '')) === 'admission';
}));
$tuitionPlans = array_values(array_filter($feePlans, static function(array $plan): bool {
    $type = strtolower((string)($plan['plan_type'] ?? ''));
    return in_array($type, ['tuition', 'monthly', 'regular'], true);
}));

$capacity = null;
$technologyId = (int)($voucher['technology_id'] ?? 0);
$sessionId = (int)($voucher['session_id'] ?? 0);
if ($technologyId > 0 && $sessionId > 0) {
    try {
        $capacity = (new ProgramCapacityService($conn, $institutionId, $activeSessionId))->getProgramCapacity($technologyId, $sessionId);
    } catch (Throwable $e) {
        $notice ??= ['status' => 'error', 'message' => $e->getMessage()];
    }
}
$today = (new DateTimeImmutable('now', $instTz))->format('Y-m-d');

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

if (empty($_GET['ajax'])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Provisional Admission - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php require __DIR__ . '/views/admissions/provisional_admission_layout.php'; ?>

<?php if (empty($_GET['ajax'])): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
