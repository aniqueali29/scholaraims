<?php
/**
 * Admission Intake
 * Pre-admission form fee vouchers created before student registration.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/AdmissionFormVoucherService.php');
require_once('../includes/FeeSettingsService.php');
require_once('../includes/ProvisionalAdmissionService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

$can_manage_finance = checkPermission('fee_invoice_view') || checkPermission('fee_invoices');
$can_view_intake = checkPermission('admission_intake');
$can_issue_form_voucher = checkPermission('issue_admission_form_voucher') || checkPermission('fee_invoice_issue');
$can_delete_form_voucher = checkPermission('delete_admission_form_voucher') || checkPermission('fee_invoice_delete');
$can_cancel_form_voucher = checkPermission('delete_admission_form_voucher') || checkPermission('fee_invoice_adjust');
$can_collect_admission_fees = checkPermission('admission_collect_fees')
    || checkPermission('admission_lifecycle')
    || checkPermission('fee_payment_collect');
$userRole = strtolower((string)($_SESSION['role'] ?? ''));
$can_manage_admissions = checkPermission('admission_lifecycle');
$can_correct_candidate_name = $can_view_intake && $can_manage_admissions;
$can_revert_paid_vouchers = checkPermission('fee_payment_reverse');
$can_repair_form_accounting = checkPermission('fee_invoice_adjust');
$can_restore_expired_admission = $userRole === 'super_admin' && $can_manage_admissions;
$can_recover_deleted_voucher = $userRole === 'super_admin' && $can_view_intake
    && $can_issue_form_voucher && $can_delete_form_voucher && checkPermission('fee_invoice_adjust');
$can_reconcile_recovered_payment = $can_recover_deleted_voucher && checkPermission('fee_payment_reverse');
$can_reset_provisional_admission = $userRole === 'super_admin' && $can_manage_admissions && checkPermission('fee_invoice_adjust');
$can_access_page = $can_view_intake || $can_manage_finance || $can_manage_admissions
    || $can_issue_form_voucher || $can_delete_form_voucher || $can_collect_admission_fees
    || $can_revert_paid_vouchers || $can_repair_form_accounting || $can_reset_provisional_admission;
if (!$can_access_page) {
    http_response_code(403);
    die('Access Denied.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$service = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
$provisionalService = new ProvisionalAdmissionService($conn, $institution_id, $active_session_id, $inst_tz);
$notice = $_SESSION['admission_form_voucher_notice'] ?? null;
unset($_SESSION['admission_form_voucher_notice']);
$currentUserEmail = (string)($_SESSION['email'] ?? $_SESSION['username'] ?? 'system');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wantsJson = (string)($_POST['response_format'] ?? '') === 'json';
    $tokenOk = !empty($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']);
    if (!$tokenOk) {
        $notice = ['status' => 'error', 'message' => 'Invalid security token. Please refresh and try again.'];
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'create_voucher' && !$can_issue_form_voucher) {
            $notice = ['status' => 'error', 'message' => 'Issue Admission Form Voucher permission is required for this action.'];
        } elseif ($action === 'reissue_voucher' && !$can_cancel_form_voucher) {
            $notice = ['status' => 'error', 'message' => 'Voucher adjustment permission is required for this action.'];
        } elseif ($action === 'cancel_voucher' && !$can_cancel_form_voucher) {
            $notice = ['status' => 'error', 'message' => 'Voucher adjustment permission is required for this action.'];
        } elseif ($action === 'delete_unpaid_voucher' && !$can_delete_form_voucher) {
            $notice = ['status' => 'error', 'message' => 'Delete Admission Form Voucher permission is required for this action.'];
        } elseif ($action === 'restore_expired_admission' && !$can_restore_expired_admission) {
            $notice = ['status' => 'error', 'message' => 'Super Admin admission permission is required for this action.'];
        } elseif ($action === 'recover_deleted_voucher' && !$can_recover_deleted_voucher) {
            $notice = ['status' => 'error', 'message' => 'Super Admin admission and fee correction permissions are required.'];
        } elseif ($action === 'recover_deleted_voucher' && (string)($_POST['payment_state'] ?? 'unverified') === 'paid' && !$can_reconcile_recovered_payment) {
            $notice = ['status' => 'error', 'message' => 'Fee reversal permission is required to reconcile a historical paid receipt.'];
        } elseif ($action === 'recover_deleted_voucher' && (string)($_POST['recovery_mode'] ?? 'deleted_audit') === 'database_restore_paid' && !$can_reconcile_recovered_payment) {
            $notice = ['status' => 'error', 'message' => 'Super Admin and fee reversal permissions are required for database-restore recovery.'];
        } elseif ($action === 'reconcile_recovered_payment' && !$can_reconcile_recovered_payment) {
            $notice = ['status' => 'error', 'message' => 'Super Admin and fee reversal permissions are required.'];
        } elseif ($action === 'reset_provisional_admission' && !$can_reset_provisional_admission) {
            $notice = ['status' => 'error', 'message' => 'Super Admin admission and fee adjustment permissions are required for this action.'];
        } elseif ($action === 'retry_form_accounting' && !$can_repair_form_accounting) {
            $notice = ['status' => 'error', 'message' => 'Fee adjustment permission is required to repair accounting.'];
        } elseif ($action === 'correct_candidate_name' && !$can_correct_candidate_name) {
            $notice = ['status' => 'error', 'message' => 'Admission Intake and Admission Lifecycle permissions are required to correct a candidate name.'];
        } elseif ($action === 'create_voucher') {
            $notice = $service->create($_POST, $currentUserEmail);
        } elseif ($action === 'recover_deleted_voucher') {
            $notice = (string)($_POST['recovery_mode'] ?? 'deleted_audit') === 'database_restore_paid'
                ? $service->recoverDatabaseRestorePaid($_POST, $currentUserEmail, (int)($_SESSION['user_id'] ?? 0))
                : $service->recoverDeletedWithPayment($_POST, $currentUserEmail, (int)($_SESSION['user_id'] ?? 0));
        } elseif ($action === 'reconcile_recovered_payment') {
            $notice = $service->reconcileRecoveredPayment((int)($_POST['id'] ?? 0), $_POST,
                $currentUserEmail, (int)($_SESSION['user_id'] ?? 0));
        } elseif ($action === 'correct_candidate_name') {
            $notice = $service->correctCandidateName(
                (int)($_POST['id'] ?? 0),
                (string)($_POST['candidate_name'] ?? ''),
                (string)($_POST['verified_against'] ?? ''),
                (string)($_POST['reason'] ?? ''),
                $currentUserEmail
            );
        } elseif ($action === 'reissue_voucher') {
            $notice = $service->reissue(
                (int)($_POST['id'] ?? 0),
                trim((string)($_POST['due_date'] ?? '')),
                trim((string)($_POST['reason'] ?? '')),
                $currentUserEmail,
                (int)($_SESSION['user_id'] ?? 0)
            );
        } elseif ($action === 'cancel_voucher') {
            $notice = $service->cancel((int)($_POST['id'] ?? 0), $currentUserEmail);
        } elseif ($action === 'retry_form_accounting') {
            $notice = $service->retryAccountingPosting((int)($_POST['id'] ?? 0), $currentUserEmail);
        } elseif ($action === 'delete_unpaid_voucher') {
            $notice = $service->deleteUnpaid((int)($_POST['id'] ?? 0), $currentUserEmail);
        } elseif ($action === 'restore_expired_admission') {
            $notice = $provisionalService->restoreExpiredReservation(
                (int)($_POST['id'] ?? 0),
                (string)($_POST['reason'] ?? ''),
                $currentUserEmail,
                (int)($_SESSION['user_id'] ?? 0)
            );
        } elseif ($action === 'reset_provisional_admission') {
            $notice = $provisionalService->resetUnpaidReservation(
                (int)($_POST['id'] ?? 0),
                (string)($_POST['reason'] ?? ''),
                $currentUserEmail,
                (int)($_SESSION['user_id'] ?? 0)
            );
        } elseif ($action === 'revert_paid_voucher') {
            if (!$can_revert_paid_vouchers) {
                $notice = ['status' => 'error', 'message' => 'You do not have permission to revert paid vouchers.'];
            } else {
                $notice = $service->revertPaid(
                    (int)($_POST['id'] ?? 0),
                    (string)($_POST['confirm_voucher_no'] ?? ''),
                    (string)($_POST['reason'] ?? ''),
                    $currentUserEmail,
                    (int)($_SESSION['user_id'] ?? 0)
                );
            }
        } elseif ($action === 'mark_paid') {
            $notice = ['status' => 'error', 'message' => 'Please collect admission form fees from Admission > Collect Fees.'];
        }
    }
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode($notice ?: ['status' => 'error', 'message' => 'No action was performed.']);
        exit;
    }
    $_SESSION['admission_form_voucher_notice'] = $notice;
    header('Location: admission_form_vouchers.php');
    exit;
}

$filters = [
    'q' => $_GET['q'] ?? '',
    'status' => $_GET['status'] ?? 'all',
    'admission_stage' => $_GET['admission_stage'] ?? 'all',
    'lifecycle_status' => $_GET['lifecycle_status'] ?? 'all',
    'origin' => $_GET['origin'] ?? 'all',
    'session_id' => array_key_exists('session_id', $_GET)
        ? $_GET['session_id']
        : ($active_session_id ?: ''),
    'technology_id' => $_GET['technology_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
];
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(10, min(100, (int)($_GET['limit'] ?? 25)));
$totalRows = $service->count($filters);
$stageSummary = $service->getStageSummary($filters);
$formAccountingExceptions = $service->countAccountingExceptions();
$totalPages = max(1, (int)ceil($totalRows / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
}
$rows = $service->list($filters, $page, $limit);
$options = $service->getFilterOptions();
$today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$feeSettingsService = new FeeSettingsService($conn, $institution_id);
$formVoucherDueDate = $feeSettingsService->getDueDateDefaults($inst_tz)['admission_form_voucher_due_date'];
$formVoucherDueDays = $feeSettingsService->getDuePeriodDefaults()['small_payment_due_days'];
$admission_form_fee_default = $service->getDefaultFormFee();
$buildPageUrl = function (int $targetPage) use ($filters, $limit): string {
    $query = array_filter([
        'q' => trim((string)($filters['q'] ?? '')),
        'session_id' => trim((string)($filters['session_id'] ?? '')),
        'technology_id' => trim((string)($filters['technology_id'] ?? '')),
        'status' => trim((string)($filters['status'] ?? 'all')),
        'admission_stage' => trim((string)($filters['admission_stage'] ?? 'all')),
        'lifecycle_status' => trim((string)($filters['lifecycle_status'] ?? 'all')),
        'origin' => trim((string)($filters['origin'] ?? 'all')),
        'date_from' => trim((string)($filters['date_from'] ?? '')),
        'date_to' => trim((string)($filters['date_to'] ?? '')),
        'limit' => $limit,
        'page' => $targetPage,
    ], static fn($v) => $v !== '' && $v !== null);
    return 'admission_form_vouchers.php?' . http_build_query($query);
};
$buildStageUrl = function (string $stage) use ($filters, $limit): string {
    $query = array_filter([
        'q' => trim((string)($filters['q'] ?? '')),
        'session_id' => trim((string)($filters['session_id'] ?? '')),
        'technology_id' => trim((string)($filters['technology_id'] ?? '')),
        'status' => trim((string)($filters['status'] ?? 'all')),
        'admission_stage' => $stage,
        'lifecycle_status' => trim((string)($filters['lifecycle_status'] ?? 'all')),
        'origin' => trim((string)($filters['origin'] ?? 'all')),
        'date_from' => trim((string)($filters['date_from'] ?? '')),
        'date_to' => trim((string)($filters['date_to'] ?? '')),
        'limit' => $limit,
    ], static fn($v) => $v !== '' && $v !== null);
    return 'admission_form_vouchers.php?' . http_build_query($query);
};
$stageCards = [
    'all' => ['label' => 'All Records', 'icon' => 'fa-layer-group', 'count' => $stageSummary['total'] ?? 0],
    'ready_fee_setup' => ['label' => 'Ready for Fee Setup', 'icon' => 'fa-user-plus', 'count' => $stageSummary['ready_fee_setup'] ?? 0],
    'pending_payment' => ['label' => 'Admission Fees Pending', 'icon' => 'fa-file-invoice-dollar', 'count' => $stageSummary['pending_payment'] ?? 0],
    'pending_confirmation' => ['label' => 'Ready to Confirm', 'icon' => 'fa-circle-check', 'count' => $stageSummary['pending_confirmation'] ?? 0],
    'converted' => ['label' => 'Confirmed Admissions', 'icon' => 'fa-user-check', 'count' => $stageSummary['converted'] ?? 0],
];
$exportParams = [
    'source' => 'admission_form_vouchers',
    'q' => trim((string)($filters['q'] ?? '')),
    'session_id' => trim((string)($filters['session_id'] ?? '')),
    'technology_id' => trim((string)($filters['technology_id'] ?? '')),
    'status' => trim((string)($filters['status'] ?? 'all')),
    'admission_stage' => trim((string)($filters['admission_stage'] ?? 'all')),
    'lifecycle_status' => trim((string)($filters['lifecycle_status'] ?? 'all')),
    'origin' => trim((string)($filters['origin'] ?? 'all')),
    'date_from' => trim((string)($filters['date_from'] ?? '')),
    'date_to' => trim((string)($filters['date_to'] ?? '')),
];
$exportParams = array_filter($exportParams, static fn($v) => $v !== '' && $v !== null);

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}
require_once __DIR__ . '/views/layout/page_header.php';
require_once __DIR__ . '/views/layout/responsive_filter_drawer.php';

$admissionIntakeActiveFilterCount = (int)(trim((string)($filters['q'] ?? '')) !== '')
    + (int)(trim((string)($filters['session_id'] ?? '')) !== (string)($active_session_id ?: ''))
    + (int)(trim((string)($filters['technology_id'] ?? '')) !== '')
    + (int)((string)($filters['status'] ?? 'all') !== 'all')
    + (int)((string)($filters['admission_stage'] ?? 'all') !== 'all')
    + (int)((string)($filters['lifecycle_status'] ?? 'all') !== 'all')
    + (int)((string)($filters['origin'] ?? 'all') !== 'all')
    + (int)(trim((string)($filters['date_from'] ?? '')) !== '')
    + (int)(trim((string)($filters['date_to'] ?? '')) !== '')
    + (int)($limit !== 25);

$admissionVoucherJsFile = __DIR__ . '/assets/js/admission_form_vouchers.js';
$admissionVoucherJsVersion = getAssetVersion() . '_' . (file_exists($admissionVoucherJsFile) ? filemtime($admissionVoucherJsFile) : '1');

if (empty($_GET['ajax'])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admission Intake - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo filemtime(__DIR__ . '/assets/css/student_owner_portal.css') ?: getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
</head>
<body>
<?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<?php if (!empty($_GET['ajax'])): ?>
<link rel="stylesheet" href="assets/vendors/intl-tel-input/css/intlTelInput.css">
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/responsive_filter_drawer.css?v=<?php echo file_exists('assets/css/responsive_filter_drawer.css') ? filemtime('assets/css/responsive_filter_drawer.css') : getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page finance-container admission-intake-page-wrap">
    <?php ob_start(); ?>
        <div class="d-flex align-items-center gap-2 admission-intake-page-actions">
            <?php if ($can_issue_form_voucher): ?>
                <button type="button" class="btn btn-primary rounded-pill px-4 d-none d-md-inline-flex align-items-center admission-intake-desktop-issue" data-bs-toggle="modal" data-bs-target="#issueFormVoucherModal">
                    <i class="fas fa-file-circle-plus me-1"></i><span>Issue Form Voucher</span>
                </button>
            <?php endif; ?>
            <?php if ($can_recover_deleted_voucher): ?>
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#recoverDeletedVoucherModal" title="Recover a deleted printed voucher from the audit trail">
                    <i class="fas fa-clock-rotate-left me-1"></i><span class="d-none d-lg-inline">Recover Deleted</span>
                </button>
            <?php endif; ?>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle admission-intake-export-btn" type="button" id="btnVoucherExport" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Export admission intake" title="Export admission intake">
                    <i class="fas fa-file-export" aria-hidden="true"></i><span>Export</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnVoucherExport">
                    <li>
                        <a href="preview?<?php echo htmlspecialchars(http_build_query($exportParams + ['doc_type' => 'pdf']), ENT_QUOTES, 'UTF-8'); ?>" target="scholaraims_voucher_preview" class="dropdown-item">
                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview
                        </a>
                    </li>
                    <li>
                        <a href="preview?<?php echo htmlspecialchars(http_build_query($exportParams + ['doc_type' => 'csv']), ENT_QUOTES, 'UTF-8'); ?>" target="scholaraims_voucher_preview" class="dropdown-item">
                            <i class="fas fa-file-csv me-2 text-success"></i> CSV Preview
                        </a>
                    </li>
                </ul>
            </div>
            <?php $refreshUrl = $buildPageUrl($page); ?>
            <a href="<?php echo htmlspecialchars($refreshUrl, ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($refreshUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary rounded-pill px-3 admission-intake-refresh-btn" title="Refresh Admission Intake" aria-label="Refresh Admission Intake">
                <i class="fas fa-rotate-right" aria-hidden="true"></i><span>Refresh</span>
            </a>
        </div>
    <?php
    $admissionIntakeHeaderActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-clipboard-list',
        'title' => 'Admission Intake',
        'subtitle' => 'Issue admission forms, track payments, reserve seats, and start provisional admissions.',
        'actions' => $admissionIntakeHeaderActions,
    ]);
    ?>

    <?php if ($can_issue_form_voucher): ?>
        <button type="button" class="admission-intake-issue-fab sa-mobile-fab d-md-none" data-bs-toggle="modal" data-bs-target="#issueFormVoucherModal" aria-label="Issue form voucher" title="Issue form voucher">
            <i class="fas fa-plus" aria-hidden="true"></i>
        </button>
    <?php endif; ?>

    <nav class="admission-intake-stage-nav" aria-label="Admission workflow stages">
        <?php foreach ($stageCards as $stageKey => $stageCard): ?>
            <?php $stageUrl = $buildStageUrl($stageKey); ?>
            <a href="<?php echo htmlspecialchars($stageUrl, ENT_QUOTES, 'UTF-8'); ?>"
               data-module="<?php echo htmlspecialchars($stageUrl, ENT_QUOTES, 'UTF-8'); ?>"
               class="admission-intake-stage-card <?php echo (string)$filters['admission_stage'] === $stageKey ? 'is-active' : ''; ?>"
               <?php echo (string)$filters['admission_stage'] === $stageKey ? 'aria-current="page"' : ''; ?>>
                <span class="admission-intake-stage-card-icon"><i class="fas <?php echo htmlspecialchars($stageCard['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i></span>
                <span class="admission-intake-stage-card-label"><?php echo htmlspecialchars($stageCard['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                <strong><?php echo (int)$stageCard['count']; ?></strong>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($formAccountingExceptions > 0): ?>
    <div class="alert alert-warning mt-3 mb-2" role="alert">
        <strong><?php echo (int)$formAccountingExceptions; ?> paid form voucher<?php echo $formAccountingExceptions === 1 ? '' : 's'; ?> missing a posted accounting entry.</strong>
        Configure the Chart of Accounts, then use “Post Accounting Entry” on each affected voucher.
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-3 admission-intake-card">
        <div class="card-body admission-intake-filter-panel">
            <?php ob_start(); ?>
            <form method="get" action="admission_form_vouchers.php" class="admission-intake-filters">
                <div class="admission-intake-filter admission-intake-filter-search">
                    <label class="form-label small fw-bold text-muted">Search candidate or voucher</label>
                    <div class="position-relative">
                        <input type="text" name="q" value="<?php echo htmlspecialchars((string)$filters['q'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control search-input-clearable" placeholder="Voucher, PA reference, candidate, phone">
                    </div>
                </div>
                <div class="admission-intake-filter admission-intake-filter-session">
                    <label class="form-label small fw-bold text-muted">Session</label>
                    <select name="session_id" class="form-select">
                        <option value="">All Sessions</option>
                        <?php foreach ($options['sessions'] as $session): ?>
                            <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$filters['session_id'] === (int)$session['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($session['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-program">
                    <label class="form-label small fw-bold text-muted">Program</label>
                    <select name="technology_id" class="form-select">
                        <option value="">All Programs</option>
                        <?php foreach ($options['technologies'] as $tech): ?>
                            <option value="<?php echo (int)$tech['id']; ?>" <?php echo (int)$filters['technology_id'] === (int)$tech['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-status">
                    <label class="form-label small fw-bold text-muted">Form Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['all' => 'All Status', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (string)$filters['status'] === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-stage">
                    <label class="form-label small fw-bold text-muted">Admission Stage</label>
                    <select name="admission_stage" class="form-select">
                        <?php foreach ([
                            'all' => 'All Stages',
                            'ready_fee_setup' => 'Ready for Fee Setup',
                            'waitlisted' => 'Waitlisted',
                            'pending_payment' => 'Admission Fees Pending',
                            'pending_confirmation' => 'Ready to Confirm',
                            'converted' => 'Confirmed',
                            'expired' => 'Expired',
                        ] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (string)$filters['admission_stage'] === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-lifecycle">
                    <label class="form-label small fw-bold text-muted">Lifecycle</label>
                    <select name="lifecycle_status" class="form-select">
                        <?php foreach ([
                            'all' => 'All Lifecycles',
                            'active' => 'Active',
                            'completed' => 'Completed',
                            'cancelled' => 'Cancelled',
                            'dropped_out' => 'Dropped Out',
                            'transferred' => 'Transferred',
                            'frozen' => 'Frozen',
                        ] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (string)($filters['lifecycle_status'] ?? 'all') === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-origin">
                    <label class="form-label small fw-bold text-muted">Origin</label>
                    <select name="origin" class="form-select">
                        <?php foreach ([
                            'all' => 'All Origins',
                            'current' => 'Portal Issued',
                            'historical' => 'Historical Backfill',
                        ] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo (string)($filters['origin'] ?? 'all') === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter admission-intake-filter-date admission-intake-filter-from">
                    <label class="form-label small fw-bold text-muted">From</label>
                    <input type="date" name="date_from" value="<?php echo htmlspecialchars((string)$filters['date_from'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control">
                </div>
                <div class="admission-intake-filter admission-intake-filter-date admission-intake-filter-to">
                    <label class="form-label small fw-bold text-muted">To</label>
                    <input type="date" name="date_to" value="<?php echo htmlspecialchars((string)$filters['date_to'], ENT_QUOTES, 'UTF-8'); ?>" class="form-control">
                </div>
                <div class="admission-intake-filter admission-intake-filter-limit">
                    <label class="form-label small fw-bold text-muted">Rows</label>
                    <select name="limit" class="form-select">
                        <?php foreach ([25, 50, 100] as $limitOption): ?>
                            <option value="<?php echo $limitOption; ?>" <?php echo $limit === $limitOption ? 'selected' : ''; ?>><?php echo $limitOption; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admission-intake-filter-actions">
                    <button type="button" data-module="admission_form_vouchers.php" class="btn btn-light border fw-semibold js-btn-load-module" aria-label="Reset all admission intake filters">
                        <i class="fas fa-rotate-left me-1"></i> Reset
                    </button>
                    <button class="btn btn-primary fw-semibold" type="submit">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                </div>
            </form>
            <?php
            $admissionIntakeFilterControls = ob_get_clean();
            renderResponsiveFilterDrawer([
                'id' => 'admissionIntakeFilterDrawer',
                'title' => 'Filter admission intake',
                'content' => $admissionIntakeFilterControls,
                'active_count' => $admissionIntakeActiveFilterCount,
            ]);
            ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 admission-intake-results-meta small text-muted">
                <div>
                    Showing <?php echo empty($rows) ? 0 : (($page - 1) * $limit + 1); ?>-<?php echo min($totalRows, $page * $limit); ?>
                    of <?php echo (int)$totalRows; ?> vouchers
                </div>
                <?php if ($totalRows > 0): ?>
                    <div>Page <?php echo (int)$page; ?> of <?php echo (int)$totalPages; ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Voucher / Payment</th>
                        <th>Candidate</th>
                        <th>Session / Program</th>
                        <th>Admission Record</th>
                        <th class="text-end">Application Form Fee</th>
                        <th>Admission &amp; Tuition Fees</th>
                        <th>Admission Stage</th>
                        <th class="text-end admission-intake-action-column">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr class="admission-intake-empty-row"><td colspan="8" class="text-center text-muted py-5">No admission intake records found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $status = strtolower((string)$row['status']);
                            $hasReissueHistory = !empty($row['has_reissue_history']);
                            $workflowStatus = strtolower((string)($row['workflow_status'] ?? 'form_issued'));
                            $isExpired = $workflowStatus === 'expired' || strtolower((string)($row['linked_admission_status'] ?? '')) === 'expired';
                            $isProvisional = $workflowStatus === 'provisional' && !empty($row['student_id']) && !$isExpired;
                            $exemptionStatus = strtolower((string)($row['exemption_status'] ?? ''));
                            $exemptionPending = $isProvisional && $exemptionStatus === 'pending';
                            $exemptionRequestNumber = trim((string)($row['exemption_request_number'] ?? ''));
                            $concessionRequestType = trim((string)($row['concession_request_type'] ?? ''));
                            $concessionRequestScope = match ((string)($row['concession_request_scope'] ?? '')) {
                                'admission' => 'Admission fee',
                                'tuition' => 'Tuition fee',
                                'both' => 'Admission + tuition',
                                default => $concessionRequestType === 'Exempted' ? 'Admission + tuition' : 'Tuition fee',
                            };
                            $provisionalPaymentComplete = $isProvisional && !empty($row['provisional_payment_complete']);
                            $requirementsConfigured = $isProvisional && !empty($row['provisional_requirements_configured']);
                            $admissionFeePaid = $isProvisional && !empty($row['provisional_admission_paid']);
                            $admissionInstallments = $isProvisional && !empty($row['provisional_admission_installments']);
                            $tuitionDeferred = $admissionInstallments || ($isProvisional && !empty($row['provisional_tuition_held']));
                            $tuitionFirstPaid = $isProvisional && !empty($row['provisional_tuition_first_paid']);
                            $admissionFeeSummary = $isProvisional && is_array($row['provisional_fee_summary'] ?? null)
                                ? $row['provisional_fee_summary']
                                : [];
                            $tuitionNet = (float)($admissionFeeSummary['tuition_total'] ?? 0);
                            $tuitionGross = (float)($admissionFeeSummary['tuition_gross'] ?? 0);
                            $tuitionDiscount = (float)($admissionFeeSummary['tuition_discount'] ?? 0);
                            $tuitionWaived = $tuitionGross > 0.009 && $tuitionNet <= 0.009 && $tuitionDiscount + 0.009 >= $tuitionGross;
                            $tuitionNeedsReview = $admissionInstallments && $tuitionNet <= 0.009 && !$tuitionWaived;
                            $capturedAcademicPayment = (float)($admissionFeeSummary['total_paid'] ?? 0) > 0.009;
                            $confirmedFeeSummary = !$isProvisional && is_array($row['confirmed_fee_summary'] ?? null)
                                ? $row['confirmed_fee_summary']
                                : [];
                            $nextRequiredInvoice = $isProvisional && is_array($row['provisional_next_invoice'] ?? null)
                                ? $row['provisional_next_invoice']
                                : null;
                            $linkedStudentStatus = strtolower((string)($row['linked_student_status'] ?? ''));
                            $reservationUntil = trim((string)($row['seat_reserved_until'] ?? ''));
                            $reservationExpired = $isProvisional
                                && $linkedStudentStatus === 'pending_payment'
                                && $reservationUntil !== ''
                                && strtotime($reservationUntil) <= time();
                            $provisionalChallanTokens = $isProvisional && is_array($row['provisional_challan_tokens'] ?? null)
                                ? $row['provisional_challan_tokens']
                                : [];
                            $provisionalChallanUrl = $provisionalChallanTokens
                                ? getAppBaseUrl() . (count($provisionalChallanTokens) > 1
                                    ? 'print-bulk-challans?tokens=' . rawurlencode(implode(',', $provisionalChallanTokens))
                                    : 'print-challan?token=' . rawurlencode((string)$provisionalChallanTokens[0]))
                                : '';
                            $admissionRecordUrl = !empty($row['student_id'])
                                ? 'students.php?' . http_build_query([
                                    'context' => 'admission',
                                    'status' => 'all',
                                    'search_roll' => (string)($row['linked_roll_no'] ?? ''),
                                ])
                                : '';
                            $workflowLabels = [
                                'form_issued' => 'Form Issued',
                                'form_paid' => 'Ready for Fee Setup',
                                'waitlisted' => 'Waitlisted',
                                'provisional' => 'Seat Reserved - Payment Pending',
                                'converted' => 'Admission Confirmed',
                                'expired' => 'Seat Hold Expired',
                                'cancelled' => 'Cancelled',
                            ];
                        ?>
                        <tr class="admission-intake-record-card<?php echo $isExpired ? ' admission-intake-record-expired' : ''; ?>">
                            <td class="admission-intake-voucher-column" data-mobile-label="Voucher / payment">
                                <?php if (!empty($row['paper_receipt_code'])): ?>
                                    <strong class="d-block fw-bolder text-success font-monospace admission-intake-voucher-no">Paid with <?php echo htmlspecialchars((string)$row['paper_receipt_code'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <div class="small text-muted font-monospace">Form voucher <?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php else: ?>
                                    <div class="fw-bold font-monospace admission-intake-voucher-no"><?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($row['legacy_form_no']) && (string)$row['legacy_form_no'] !== (string)$row['voucher_no']): ?>
                                    <div class="small text-muted font-monospace">Orig Form: <?php echo htmlspecialchars((string)$row['legacy_form_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <?php if ((string)($row['legacy_source'] ?? '') === 'deleted_voucher_recovery'): ?>
                                    <span class="badge rounded-pill <?php echo $status === 'paid' ? 'text-bg-success' : 'text-bg-warning'; ?> small py-0 px-2 mt-1">Recovered record · <?php echo $status === 'paid' ? 'Receipt reconciled' : 'Payment unverified'; ?></span>
                                <?php elseif (!empty($row['is_historical'])): ?>
                                    <span class="badge rounded-pill text-bg-light border text-secondary small py-0 px-2 mt-1">Historical</span>
                                <?php endif; ?>
                                <div class="small text-muted mt-1">Issued <?php echo htmlspecialchars(formatDisplayDate($row['issue_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted">Due <?php echo htmlspecialchars(formatDisplayDate($row['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td class="admission-intake-candidate" data-mobile-label="Candidate">
                                <?php
                                    $formName = (string)$row['candidate_name'];
                                    $originalName = (string)($row['candidate_name_at_issue'] ?: $formName);
                                    $linkedName = trim((string)($row['linked_student_name'] ?? ''));
                                    $displayName = $linkedName !== '' ? $linkedName : $formName;
                                    $searchName = trim((string)($filters['q'] ?? ''));
                                    $similarSpelling = preg_match('/^[A-Za-z ]{5,60}$/D', $searchName)
                                        && mb_stripos($displayName, $searchName) === false
                                        && mb_stripos($formName, $searchName) === false
                                        && mb_stripos($originalName, $searchName) === false;
                                ?>
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if ($similarSpelling): ?><span class="badge rounded-pill text-bg-light border text-secondary">Possible spelling match</span><?php endif; ?>
                                <?php if ($linkedName !== '' && $linkedName !== $formName): ?>
                                    <div class="small text-muted">Form name: <?php echo htmlspecialchars($formName, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <?php if ($originalName !== $formName): ?>
                                    <div class="small text-muted">Name at issue: <?php echo htmlspecialchars($originalName, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <div class="small text-muted"><?php echo htmlspecialchars(trim((string)$row['father_name'] . ' ' . (string)$row['phone']), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td class="admission-intake-program" data-mobile-label="Session / program">
                                <div><?php echo htmlspecialchars((string)($row['session_name'] ?? 'No session'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars((string)($row['technology_name'] ?? 'Program not selected'), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td class="admission-intake-record" data-mobile-label="Admission record">
                                <?php if (!empty($row['student_id'])): ?>
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars((string)($row['linked_student_name'] ?? 'Linked student'), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted font-monospace"><?php echo htmlspecialchars((string)($row['linked_roll_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if ($isProvisional): ?>
                                    <span class="badge rounded-pill text-bg-light border text-primary mt-1">Provisional record</span>
                                    <?php endif; ?>
                                    <?php
                                        $admStatus = strtolower((string)($row['linked_admission_status'] ?? ''));
                                        if ($admStatus !== '' && !$isProvisional):
                                            $admBadgeClass = match($admStatus) {
                                                'active' => 'text-bg-success',
                                                'completed' => 'text-bg-secondary',
                                                'cancelled' => 'text-bg-danger',
                                                'dropped_out' => 'text-bg-warning',
                                                'transferred' => 'text-bg-info',
                                                'frozen' => 'text-bg-dark',
                                                'expired' => 'text-bg-danger',
                                                default => 'text-bg-light border text-dark',
                                            };
                                            $admLabel = match($admStatus) {
                                                'active' => 'Active Admission',
                                                'completed' => 'Completed',
                                                'cancelled' => 'Cancelled',
                                                'dropped_out' => 'Dropped Out',
                                                'transferred' => 'Transferred',
                                                'frozen' => 'Frozen',
                                                'expired' => 'Expired Admission',
                                                default => ucfirst(str_replace('_', ' ', $admStatus)),
                                            };
                                    ?>
                                    <div class="mt-1"><span class="badge rounded-pill <?php echo $admBadgeClass; ?> small py-0 px-2"><?php echo htmlspecialchars($admLabel, ENT_QUOTES, 'UTF-8'); ?></span></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge rounded-pill text-bg-light border text-muted">Pending admission</span>
                                <?php endif; ?>
                            </td>
                            <td class="admission-intake-form-fee text-end" data-mobile-label="Form fee">
                                <div class="fw-bold"><?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)$row['amount'], 2); ?></div>
                                <?php if (!empty($row['is_historical']) && empty($row['fee_verified'])): ?>
                                    <span class="badge rounded-pill mt-1 text-bg-secondary">FEE UNVERIFIED</span>
                                    <div class="small text-muted fst-italic">Fee unverified</div>
                                <?php else: ?>
                                    <span class="badge rounded-pill mt-1 <?php echo $status === 'paid' ? 'text-bg-success' : ($status === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning'); ?>">
                                        FORM FEE <?php echo strtoupper(htmlspecialchars($status, ENT_QUOTES, 'UTF-8')); ?>
                                    </span>
                                    <?php if ($status === 'paid' && !empty($row['paid_at'])): ?>
                                        <div class="small text-success">Paid <?php echo htmlspecialchars(formatDisplayDateTime($row['paid_at'] ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                    <?php if ($status === 'paid' && empty($row['is_historical']) && empty($row['accounting_posted'])): ?>
                                        <div class="small text-danger fw-semibold">Accounting entry pending</div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="admission-intake-fee-summary" data-mobile-label="Admission &amp; tuition fees">
                                <?php if ($isProvisional && $admissionFeeSummary): ?>
                                    <div class="small"><span class="text-muted">Admission:</span> <strong><?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($admissionFeeSummary['admission_total'] ?? 0), 2); ?></strong></div>
                                    <div class="small"><span class="text-muted">Tuition:</span> <strong><?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($tuitionNet, 2); ?></strong><?php if ($tuitionWaived): ?> <span class="text-success">(fully discounted)</span><?php elseif ($tuitionNeedsReview): ?> <span class="text-danger">(needs pricing review)</span><?php endif; ?></div>
                                    <div class="small <?php echo $capturedAcademicPayment ? 'text-success' : 'text-muted'; ?>">Academic fees paid: <?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($admissionFeeSummary['total_paid'] ?? 0), 2); ?></div>
                                    <div class="small mt-1 text-primary"><span class="fw-semibold">Due now:</span> <?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($admissionFeeSummary['due_now'] ?? 0), 2); ?></div>
                                    <div class="small text-muted">Total outstanding: <?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($admissionFeeSummary['total_outstanding'] ?? 0), 2); ?></div>
                                <?php elseif ($confirmedFeeSummary): ?>
                                    <div class="small"><span class="text-muted">Academic fees:</span> <strong><?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($confirmedFeeSummary['academic_total'] ?? 0), 2); ?></strong></div>
                                    <div class="small text-success"><span class="fw-semibold">Paid:</span> <?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($confirmedFeeSummary['paid_total'] ?? 0), 2); ?></div>
                                    <div class="small text-muted">Outstanding: <?php echo htmlspecialchars(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.', ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)($confirmedFeeSummary['outstanding_total'] ?? 0), 2); ?></div>
                                <?php else: ?>
                                    <span class="small text-muted">No academic fee record</span>
                                <?php endif; ?>
                            </td>
                            <td class="admission-intake-stage" data-mobile-label="Admission stage">
                                <?php if ($isProvisional): ?>
                                <span class="badge rounded-pill <?php echo $exemptionPending ? 'text-bg-info' : ($reservationExpired ? 'text-bg-danger' : ($provisionalPaymentComplete ? 'text-bg-success' : 'text-bg-warning')); ?>">
                                    <?php echo $exemptionPending ? 'CONCESSION APPROVAL PENDING' : ($reservationExpired ? 'HOLD EXPIRED - REVIEW' : ($provisionalPaymentComplete ? 'READY TO CONFIRM' : 'ADMISSION FEES PENDING')); ?>
                                </span>
                                <?php if ($exemptionPending): ?>
                                    <?php $assignedApproverNames = trim((string)($row['assigned_approver_names'] ?? '')); ?>
                                    <div class="small text-info fw-semibold mt-1"><?php echo htmlspecialchars(($concessionRequestType !== '' ? $concessionRequestType . ' · ' . $concessionRequestScope . ' · ' : '') . $exemptionRequestNumber, ENT_QUOTES, 'UTF-8'); ?> · <?php echo $assignedApproverNames !== '' ? 'Pending approval from: ' . htmlspecialchars($assignedApproverNames, ENT_QUOTES, 'UTF-8') : 'Assignment required'; ?></div>
                                <?php else: ?>
                                <div class="admission-intake-payment-checks mt-2" aria-label="Required admission payment progress">
                                    <span class="<?php echo $admissionFeePaid ? 'text-success' : 'text-danger'; ?>">
                                        <i class="fas <?php echo $admissionFeePaid ? 'fa-check-circle' : 'fa-circle-xmark'; ?>"></i> <?php echo $admissionInstallments ? 'Admission deposit' : 'Admission fee'; ?>
                                    </span>
                                    <span class="<?php echo $tuitionFirstPaid || $tuitionWaived ? 'text-success' : ($tuitionDeferred && !$tuitionNeedsReview ? 'text-muted' : 'text-danger'); ?>">
                                        <i class="fas <?php echo $tuitionFirstPaid || $tuitionWaived ? 'fa-check-circle' : ($tuitionDeferred && !$tuitionNeedsReview ? 'fa-clock' : 'fa-circle-xmark'); ?>"></i> <?php echo $tuitionWaived ? 'Tuition fully discounted' : ($tuitionNeedsReview ? 'Tuition pricing needs review' : ($tuitionDeferred && !$tuitionFirstPaid ? 'Tuition after admission fee' : ($nextRequiredInvoice && strtolower((string)($nextRequiredInvoice['billing_mode'] ?? '')) === 'one_time' ? 'Tuition fee' : 'First tuition installment'))); ?>
                                    </span>
                                </div>
                                <?php if (!$requirementsConfigured): ?>
                                    <div class="small text-danger mt-1">Required fee packages are incomplete.</div>
                                <?php elseif (!$provisionalPaymentComplete && $nextRequiredInvoice && !empty($nextRequiredInvoice['due_date'])): ?>
                                    <div class="small text-muted mt-1">Required fees due <?php echo htmlspecialchars(formatDisplayDate($nextRequiredInvoice['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <?php if ($linkedStudentStatus === 'pending_payment' && $reservationUntil !== ''): ?>
                                    <div class="small <?php echo $reservationExpired ? 'text-danger fw-semibold' : 'text-muted'; ?> mt-1">
                                        <i class="fas <?php echo $reservationExpired ? 'fa-triangle-exclamation' : 'fa-hourglass-half'; ?> me-1"></i>
                                        <?php echo $reservationExpired
                                            ? (($capturedAcademicPayment || $admissionFeePaid || $tuitionFirstPaid) ? 'Payment received; manual review required before expiry.' : 'Seat hold expired.')
                                            : 'Seat hold until ' . htmlspecialchars(formatDisplayDateTime($reservationUntil), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php elseif ($provisionalPaymentComplete): ?>
                                    <div class="small text-primary mt-1">Continue admission details and final confirmation.</div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="badge rounded-pill <?php echo $isExpired ? 'text-bg-danger' : ($status === 'paid' ? 'text-bg-success' : ($status === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning')); ?>">
                                    <?php if ($isExpired): ?><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i><?php endif; ?>
                                    <?php echo htmlspecialchars((string)($row['legacy_source'] ?? '') === 'deleted_voucher_recovery' ? 'Recovered · Locked' : ($isExpired ? $workflowLabels['expired'] : ($workflowLabels[$workflowStatus] ?? ucfirst($workflowStatus))), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <?php if ($workflowStatus === 'waitlisted' && !empty($row['waitlisted_at'])): ?>
                                    <div class="small text-warning">Queue #<?php echo (int)($row['waitlist_position'] ?? 0); ?> since <?php echo htmlspecialchars(formatDisplayDateTime($row['waitlisted_at'] ?? null), ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end admission-intake-action-column" data-mobile-label="Actions">
                                <div class="admission-intake-row-actions">
                                <?php if ($status === 'paid' && empty($row['student_id']) && empty($row['is_historical']) && $can_manage_admissions): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2 js-open-provisional-modal" data-voucher-ref="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>" title="Reserve a seat and prepare admission fee challans">
                                        <i class="fas fa-user-clock me-1"></i> <?php echo $workflowStatus === 'waitlisted' ? 'Offer Seat' : 'Create Admission'; ?>
                                    </button>
                                <?php elseif ($isProvisional && $provisionalPaymentComplete && $admissionRecordUrl !== '' && $can_manage_admissions): ?>
                                    <a class="btn btn-sm btn-primary rounded-pill px-3" href="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-arrow-right me-1"></i> Continue Admission
                                    </a>
                                <?php elseif ($isProvisional && !$exemptionPending && $provisionalChallanUrl !== ''): ?>
                                    <a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="<?php echo htmlspecialchars($provisionalChallanUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="View the required admission fee challans">
                                        <i class="fas fa-file-invoice-dollar me-1"></i> View Challans
                                    </a>
                                <?php elseif ($admissionRecordUrl !== '' && $can_manage_admissions): ?>
                                    <a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-arrow-up-right-from-square me-1"></i> View Admission
                                    </a>
                                <?php endif; ?>

                                <?php if ((string)($row['legacy_source'] ?? '') === 'deleted_voucher_recovery'): ?>
                                    <?php if ($status === 'cancelled' && $can_reconcile_recovered_payment): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary js-reconcile-recovered" data-bs-toggle="modal" data-bs-target="#reconcileRecoveredPaymentModal" data-id="<?php echo (int)$row['id']; ?>" data-voucher="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>" data-amount="<?php echo htmlspecialchars(number_format((float)$row['amount'], 2), ENT_QUOTES, 'UTF-8'); ?>">Reconcile receipt</button>
                                    <?php else: ?><span class="small text-muted">Locked</span><?php endif; ?>
                                <?php elseif ($status === 'cancelled'): ?>
                                    <span class="small text-muted">No actions</span>
                                <?php else: ?>
                                <div class="dropdown d-inline-block admission-intake-actions-dropdown">
                                    <button class="btn btn-sm btn-outline-secondary rounded-circle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' data-bs-auto-close="outside" aria-expanded="false" title="More actions" aria-label="More actions for <?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end shadow-sm admission-intake-actions-menu">
                                        <?php if ($provisionalChallanUrl !== '' && (!$isProvisional || $provisionalPaymentComplete)): ?>
                                            <a class="dropdown-item" href="<?php echo htmlspecialchars($provisionalChallanUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>View Fee Challans
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($admissionRecordUrl !== '' && $can_manage_admissions && !$provisionalPaymentComplete): ?>
                                            <a class="dropdown-item" href="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($admissionRecordUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-arrow-up-right-from-square me-2 text-primary"></i>Open Admission
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($workflowStatus === 'expired' && $status === 'paid' && $can_restore_expired_admission): ?>
                                            <div class="dropdown-divider"></div>
                                            <button type="button" class="dropdown-item text-primary js-open-admission-restore" data-id="<?php echo (int)$row['id']; ?>" data-candidate="<?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?>" data-voucher-no="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-rotate-left me-2"></i>Restore Admission
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($can_correct_candidate_name && $status === 'paid' && $workflowStatus === 'form_paid' && empty($row['student_id']) && empty($row['is_historical'])): ?>
                                            <button type="button" class="dropdown-item js-open-candidate-name-correction"
                                                data-id="<?php echo (int)$row['id']; ?>"
                                                data-candidate="<?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-voucher-no="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-user-pen me-2 text-primary"></i>Correct Candidate Name
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($isProvisional && $linkedStudentStatus === 'pending_payment' && !$capturedAcademicPayment && !$exemptionPending && $can_reset_provisional_admission): ?>
                                            <div class="dropdown-divider"></div>
                                            <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#provisionalAdmissionResetModal<?php echo (int)$row['id']; ?>">
                                                <i class="fas fa-trash-arrow-up me-2"></i>Delete Provisional Admission
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($status === 'unpaid' && (float)($row['paid_amount'] ?? 0) <= 0.009 && $can_cancel_form_voucher): ?>
                                            <button type="button" class="dropdown-item js-open-voucher-reissue" data-id="<?php echo (int)$row['id']; ?>" data-voucher-no="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>" data-candidate="<?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?>" data-due-date="<?php echo htmlspecialchars((string)$row['due_date'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-calendar-plus me-2 text-primary"></i>Reissue / Extend Voucher
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($status === 'paid' && empty($row['is_historical']) && empty($row['accounting_posted']) && $can_repair_form_accounting): ?>
                                            <form method="post" action="admission_form_vouchers.php" class="js-voucher-confirm" data-confirm-title="Post Accounting Entry" data-confirm-message="Post the missing accounting entry for this paid form voucher?">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="retry_form_accounting">
                                                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                                <button class="dropdown-item text-warning" type="submit"><i class="fas fa-book me-2"></i>Post Accounting Entry</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($status !== 'cancelled'): ?>
                                            <a class="dropdown-item" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$row['token']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                <i class="fas fa-print me-2 text-secondary"></i>Print Current Voucher
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($status === 'unpaid' && empty($row['student_id']) && $hasReissueHistory && $can_cancel_form_voucher): ?>
                                            <form method="post" action="admission_form_vouchers.php" class="js-voucher-confirm" data-confirm-title="Cancel Reissued Voucher" data-confirm-message="Cancel this reissued voucher? It will remain in the audit history and can no longer be collected.">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="cancel_voucher">
                                                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                                <button class="dropdown-item text-danger" type="submit">
                                                    <i class="fas fa-ban me-2"></i>Cancel Voucher
                                                </button>
                                            </form>
                                        <?php elseif ($status === 'unpaid' && empty($row['student_id']) && $can_delete_form_voucher): ?>
                                            <form method="post" action="admission_form_vouchers.php" class="js-voucher-confirm" data-confirm-title="Delete Unpaid Voucher" data-confirm-message="Delete this unpaid voucher permanently? Use this only for mistaken entries.">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="delete_unpaid_voucher">
                                                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                                <button class="dropdown-item text-danger" type="submit">
                                                    <i class="fas fa-trash-alt me-2"></i>Delete Unpaid Voucher
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($status === 'paid' && empty($row['student_id']) && $can_revert_paid_vouchers): ?>
                                            <div class="dropdown-divider"></div>
                                            <div class="p-3 admission-intake-correction-menu">
                                            <div class="small fw-bold text-muted mb-2">Admin correction</div>
                                            <form method="post" action="admission_form_vouchers.php" class="js-voucher-revert" data-voucher-no="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="revert_paid_voucher">
                                                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                                <input type="hidden" name="confirm_voucher_no" value="">
                                                <label class="form-label small text-muted mb-1">Reason</label>
                                                <input type="text" name="reason" class="form-control form-control-sm rounded-pill mb-2" maxlength="255" required placeholder="Required correction reason">
                                                <button class="btn btn-sm btn-outline-warning rounded-pill w-100" type="submit">
                                                    <i class="fas fa-undo me-1"></i> Revert to Unpaid
                                                </button>
                                            </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
            $rowsFrom = $totalRows > 0 ? (($page - 1) * $limit) + 1 : 0;
            $rowsTo = min((($page - 1) * $limit) + count($rows), $totalRows);
            $paginationStart = max(1, $page - 2);
            $paginationEnd = min($totalPages, $page + 2);
        ?>
        <div class="card-footer bg-white border-0">
            <div class="admission-intake-pagination-wrap d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
                <div class="text-muted small">
                    Showing <?php echo (int)$rowsFrom; ?>-<?php echo (int)$rowsTo; ?> of <?php echo (int)$totalRows; ?> forms
                </div>
                <?php if ($totalPages > 1): ?>
                <nav class="admission-intake-pagination-nav" aria-label="Admission voucher pages">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8'); ?>">Prev</a>
                        </li>
                        <?php for ($p = $paginationStart; $p <= $paginationEnd; $p++): ?>
                            <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8'); ?>"><?php echo (int)$p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo htmlspecialchars($buildPageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars($buildPageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8'); ?>">Next</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($can_recover_deleted_voucher): ?>
<div class="modal fade" id="recoverDeletedVoucherModal" tabindex="-1" aria-labelledby="recoverDeletedVoucherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form class="js-recovered-payment-form" method="post" action="admission_form_vouchers.php" data-ajax-self>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="recover_deleted_voucher">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="recoverDeletedVoucherModalLabel">Recover Deleted Form Voucher</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none js-recovered-form-error" role="alert"></div>
                    <div class="alert alert-warning small">Use database-restore recovery only when the original paid voucher and its audit were lost from a confirmed backup rollback. Finance must verify the printed receipt and retained money.</div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Recovery basis</label>
                            <?php if ($can_reconcile_recovered_payment): ?>
                                <select class="form-select js-recovery-mode" name="recovery_mode">
                                    <option value="deleted_audit">Normally deleted voucher — verify original audit trail</option>
                                    <option value="database_restore_paid">Database restore loss — reconstruct verified paid voucher</option>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="recovery_mode" value="deleted_audit">
                                <div class="form-control bg-light">Normally deleted voucher — verify original audit trail</div>
                            <?php endif; ?>
                            <div class="form-text js-recovery-mode-help">Ordinary recovery remains locked and requires the original create/delete audit.</div>
                        </div>
                        <div class="col-sm-4"><label class="form-label">Printed voucher number</label><input class="form-control" name="voucher_no" placeholder="V-26378" pattern="V-[0-9]+" required></div>
                        <div class="col-sm-5"><label class="form-label">Candidate name</label><input class="form-control" name="candidate_name" maxlength="150" required></div>
                        <div class="col-sm-3"><label class="form-label">Printed amount (Rs.)</label><input class="form-control" type="number" name="amount" min="0.01" step="0.01" required></div>
                        <div class="col-sm-6"><label class="form-label">Father / guardian (optional)</label><input class="form-control" name="father_name" maxlength="150"></div>
                        <div class="col-sm-3"><label class="form-label">Issue date</label><input class="form-control" type="date" name="issue_date" required></div>
                        <div class="col-sm-3"><label class="form-label">Due date</label><input class="form-control" type="date" name="due_date" required></div>
                        <div class="col-sm-6"><label class="form-label">Session</label><select class="form-select" name="session_id" required><option value="">Select session</option><?php foreach ($options['sessions'] as $session): ?><option value="<?php echo (int)$session['id']; ?>"><?php echo htmlspecialchars($session['session_name'], ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
                        <div class="col-sm-6"><label class="form-label">Program (only if verified)</label><select class="form-select" name="technology_id"><option value="">Unknown</option><?php foreach ($options['technologies'] as $tech): ?><option value="<?php echo (int)$tech['id']; ?>"><?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
                        <div class="col-12"><label class="form-label">Evidence reference</label><input class="form-control" name="evidence_reference" maxlength="100" placeholder="Paper voucher / receipt or bank deposit reference" required></div>
                        <div class="col-12"><label class="form-label">Reason for recovery</label><textarea class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required></textarea></div>
                        <div class="col-12"><label class="form-label">Original payment</label><select class="form-select js-recover-payment-state" name="payment_state"><option value="unverified">Unpaid / payment not verified</option><?php if ($can_reconcile_recovered_payment): ?><option value="paid">Paid — verify retained receipt</option><?php endif; ?></select></div>
                        <?php if ($can_reconcile_recovered_payment): ?>
                        <div class="col-12 js-recover-payment-evidence d-none">
                            <div class="row g-3">
                                <div class="col-12"><label class="form-label">Cashbook / bank deposit reference</label><input class="form-control" name="deposit_reference" minlength="5" maxlength="100" disabled></div>
                                <div class="col-sm-6"><label class="form-label">Original received date</label><input class="form-control" type="date" name="received_date" disabled></div>
                                <div class="col-sm-6"><label class="form-label">Original payment method</label><select class="form-select" name="payment_method" disabled><option value="">Select method</option><option value="voucher">Bank deposit slip</option><option value="bank_transfer">Bank / online transfer</option><option value="cash">Cash</option></select></div>
                                <div class="col-12"><label class="form-label">Reason for payment correction</label><textarea class="form-control" name="payment_reason" minlength="10" maxlength="500" rows="2" disabled></textarea></div>
                                <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="retained_confirmed" value="1" disabled><span class="form-check-label">Finance verified that the original amount was received and retained, and is not already posted to accounting.</span></label></div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Recover Historical Record</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_reconcile_recovered_payment): ?>
<div class="modal fade" id="reconcileRecoveredPaymentModal" tabindex="-1" aria-labelledby="reconcileRecoveredPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form class="js-recovered-payment-form" method="post" action="admission_form_vouchers.php" data-ajax-self>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="reconcile_recovered_payment">
                <input type="hidden" name="id" id="reconcileRecoveredPaymentId">
                <div class="modal-header"><h5 class="modal-title" id="reconcileRecoveredPaymentModalLabel">Reconcile original receipt</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none js-recovered-form-error" role="alert"></div>
                    <p id="reconcileRecoveredPaymentSummary" class="fw-semibold mb-2"></p>
                    <p class="small text-muted">Use this only after Finance matches the stamped paper voucher with retained cash or a bank deposit. This records the original receipt and posts a current accounting correction. It does not collect new money or reopen admission.</p>
                    <div class="mb-3"><label class="form-label" for="reconcileRecoveredReference">Cashbook / bank deposit reference</label><input class="form-control" id="reconcileRecoveredReference" name="deposit_reference" minlength="5" maxlength="100" required></div>
                    <div class="row g-3 mb-3"><div class="col-sm-6"><label class="form-label" for="reconcileRecoveredDate">Original received date</label><input class="form-control" type="date" id="reconcileRecoveredDate" name="received_date" required></div><div class="col-sm-6"><label class="form-label" for="reconcileRecoveredMethod">Original payment method</label><select class="form-select" id="reconcileRecoveredMethod" name="payment_method" required><option value="">Select method</option><option value="voucher">Bank deposit slip</option><option value="bank_transfer">Bank / online transfer</option><option value="cash">Cash</option></select></div></div>
                    <div class="mb-3"><label class="form-label" for="reconcileRecoveredReason">Reason for correction</label><textarea class="form-control" id="reconcileRecoveredReason" name="reason" minlength="10" maxlength="500" rows="2" required></textarea></div>
                    <label class="form-check"><input class="form-check-input" type="checkbox" name="retained_confirmed" value="1" required><span class="form-check-label">Finance verified that the original Rs. amount was received and retained, and is not already posted to accounting.</span></label>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Record reconciliation</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_issue_form_voucher): ?>
<div class="modal fade" id="issueFormVoucherModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="issueFormVoucherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form id="issueFormVoucherForm" method="post" action="admission_form_vouchers.php" data-ajax-self>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="create_voucher">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold" id="issueFormVoucherModalLabel">
                            <i class="fas fa-file-circle-plus text-primary me-2"></i>Issue Form Voucher
                        </h5>
                        <div class="small text-muted mt-1">Enter the candidate details to create an admission form voucher.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Candidate Name</label>
                            <input type="text" name="candidate_name" class="form-control rounded-pill" required placeholder="Student name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Father Name</label>
                            <input type="text" name="father_name" class="form-control rounded-pill" placeholder="Father / guardian">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Phone</label>
                            <input type="tel" id="issueVoucherPhone" name="phone" class="form-control rounded-pill phone-input" autocomplete="tel" inputmode="tel" placeholder="300 1234567">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Candidate Email <span class="fw-normal">(Optional)</span></label>
                            <input type="email" name="email" class="form-control rounded-pill" placeholder="student@example.com">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-muted">Amount</label>
                            <input type="number" class="form-control rounded-pill bg-light" value="<?php echo htmlspecialchars(number_format($admission_form_fee_default, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>" min="1" max="100000" step="0.01" readonly aria-readonly="true">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-muted">Due Date</label>
                            <input type="date" name="due_date" class="form-control rounded-pill bg-light" value="<?php echo htmlspecialchars($formVoucherDueDate, ENT_QUOTES, 'UTF-8'); ?>" min="<?php echo htmlspecialchars($formVoucherDueDate, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($formVoucherDueDate, ENT_QUOTES, 'UTF-8'); ?>" readonly aria-readonly="true">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Session</label>
                            <select name="session_id" class="form-select rounded-pill">
                                <?php foreach ($options['sessions'] as $session): ?>
                                    <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$session['id'] === (int)$active_session_id ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($session['session_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Technology / Program</label>
                            <select name="technology_id" class="form-select rounded-pill" required>
                                <option value="">Select technology/program</option>
                                <?php foreach ($options['technologies'] as $tech): ?>
                                    <option value="<?php echo (int)$tech['id']; ?>"><?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-muted">Note</label>
                            <input type="text" name="notes" class="form-control rounded-pill" placeholder="Optional">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary rounded-pill px-4 fw-semibold" type="submit">
                        <i class="fas fa-file-circle-plus me-1"></i> Issue Form Voucher
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_correct_candidate_name): ?>
<div class="modal fade" id="candidateNameCorrectionModal" tabindex="-1" aria-labelledby="candidateNameCorrectionTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="post" action="admission_form_vouchers.php" class="js-voucher-reissue">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="correct_candidate_name">
                <input type="hidden" name="id" id="candidateNameCorrectionId">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="candidateNameCorrectionTitle">Correct Candidate Name</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="candidateNameCorrectionSummary" class="small text-muted mb-3"></div>
                    <p class="small text-muted">Verify the document before creating the admission. The original name and correction reason remain in the audit history. The paid form fee stays linked to this voucher.</p>
                    <label class="form-label" for="candidateNameCorrectionValue">Verified student name</label>
                    <input class="form-control mb-3" id="candidateNameCorrectionValue" name="candidate_name" maxlength="150" required>
                    <label class="form-label" for="candidateNameCorrectionDocument">Verified against</label>
                    <select class="form-select mb-3" id="candidateNameCorrectionDocument" name="verified_against" required>
                        <option value="">Select document</option>
                        <option value="marksheet">Marksheet</option>
                        <option value="cnic_bform">CNIC / B-Form</option>
                        <option value="other_document">Other official document</option>
                    </select>
                    <label class="form-label" for="candidateNameCorrectionReason">Reason for correction</label>
                    <textarea class="form-control" id="candidateNameCorrectionReason" name="reason" minlength="10" maxlength="500" rows="3" required placeholder="Describe the mismatch and the verified spelling"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill">Save Verified Name</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_cancel_form_voucher): ?>
<div class="modal fade" id="admissionVoucherReissueModal" tabindex="-1" aria-labelledby="admissionVoucherReissueModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="post" action="admission_form_vouchers.php" class="js-voucher-reissue">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="reissue_voucher">
                <input type="hidden" name="id" id="admissionVoucherReissueId">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold" id="admissionVoucherReissueModalLabel"><i class="fas fa-calendar-plus text-primary me-2"></i>Reissue Form Voucher</h5>
                        <div class="small text-muted mt-1" id="admissionVoucherReissueSummary"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small">A new voucher number and print token will replace the expired voucher. The form fee amount remains unchanged.</div>
                    <label class="form-label small fw-bold text-muted" for="admissionVoucherReissueDueDate">New due date</label>
                    <input type="date" class="form-control rounded-pill mb-3" id="admissionVoucherReissueDueDate" name="due_date" required>
                    <label class="form-label small fw-bold text-muted" for="admissionVoucherReissueReason">Reason</label>
                    <textarea class="form-control" id="admissionVoucherReissueReason" name="reason" rows="2" minlength="5" maxlength="500" placeholder="Example: Bank declined expired voucher" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">Issue Replacement</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_reset_provisional_admission): ?>
<?php foreach ($rows as $resetRow): ?>
<?php if (($resetRow['workflow_status'] ?? '') !== 'provisional' || ($resetRow['linked_student_status'] ?? '') !== 'pending_payment'
    || (float)($resetRow['provisional_fee_summary']['total_paid'] ?? 0) > 0.009 || ($resetRow['exemption_status'] ?? '') === 'pending') continue; ?>
<div class="modal fade" id="provisionalAdmissionResetModal<?php echo (int)$resetRow['id']; ?>" tabindex="-1" aria-labelledby="provisionalAdmissionResetLabel<?php echo (int)$resetRow['id']; ?>" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="post" action="admission_form_vouchers.php" class="js-voucher-reissue">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="reset_provisional_admission">
                <input type="hidden" name="id" value="<?php echo (int)$resetRow['id']; ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="provisionalAdmissionResetLabel<?php echo (int)$resetRow['id']; ?>">Delete Provisional Admission</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="fw-semibold mb-2"><?php echo htmlspecialchars((string)$resetRow['candidate_name'] . ' · ' . (string)$resetRow['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <p class="small text-muted">Unpaid academic challans will be cancelled and the seat released. The paid form fee and its audit record stay intact. You can then create the admission again from this voucher.</p>
                    <label class="form-label" for="provisionalAdmissionResetReason<?php echo (int)$resetRow['id']; ?>">Reason for starting over</label>
                    <textarea class="form-control" id="provisionalAdmissionResetReason<?php echo (int)$resetRow['id']; ?>" name="reason" minlength="10" maxlength="255" rows="3" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Keep Admission</button>
                    <button type="submit" class="btn btn-danger rounded-pill">Delete &amp; Start Over</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($can_restore_expired_admission): ?>
<div class="modal fade" id="expiredAdmissionRestoreModal" tabindex="-1" aria-labelledby="expiredAdmissionRestoreLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="post" action="admission_form_vouchers.php" class="js-voucher-reissue">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="restore_expired_admission">
                <input type="hidden" name="id" id="expiredAdmissionRestoreId">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="expiredAdmissionRestoreLabel">Restore Expired Admission</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="expiredAdmissionRestoreSummary" class="fw-semibold mb-2"></div>
                    <p class="small text-muted">Check the payment receipts before continuing. The system will verify seat availability and restore the original fee records. It will not charge the form fee again.</p>
                    <label class="form-label" for="expiredAdmissionRestoreReason">Reason for restoration</label>
                    <textarea class="form-control" id="expiredAdmissionRestoreReason" name="reason" minlength="10" maxlength="255" rows="3" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill">Restore Admission</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="provisionalAdmissionModal" tabindex="-1" aria-labelledby="provisionalAdmissionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="provisionalAdmissionModalLabel">
                        <i class="fas fa-user-clock text-primary me-2"></i>Reserve Seat &amp; Generate Fee Challans
                    </h5>
                    <div class="small text-muted mt-1">Set the placement and fee plan for this paid admission form.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" data-provisional-modal-body></div>
        </div>
    </div>
</div>

<script src="assets/vendors/intl-tel-input/js/intlTelInput.min.js"></script>
<script src="assets/js/admission_form_vouchers.js?v=<?php echo htmlspecialchars($admissionVoucherJsVersion, ENT_QUOTES, 'UTF-8'); ?>"></script>

<?php if (empty($_GET['ajax'])): ?>
<?php include('../includes/toast_notifications.php'); ?>
<?php endif; ?>
<?php if ($notice): ?>
<script nonce="<?php echo CSP_NONCE; ?>">
(function () {
    function showAdmissionNotice() {
        if (typeof window.showToast === 'function') {
            window.showToast(
                <?php echo json_encode((string)($notice['message'] ?? ''), JSON_UNESCAPED_SLASHES); ?>,
                <?php echo json_encode(($notice['status'] ?? '') === 'success' ? 'success' : 'danger'); ?>
            );
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', showAdmissionNotice, { once: true });
    } else {
        showAdmissionNotice();
    }
})();
</script>
<?php endif; ?>
<?php if (empty($_GET['ajax'])): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
