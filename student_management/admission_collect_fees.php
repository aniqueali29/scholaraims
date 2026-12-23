<?php
/**
 * Admission Collect Fees
 * Thin admission-side collection desk for configured voucher and invoice collections.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/FeeService.php');
require_once('../includes/AdmissionFormVoucherService.php');
require_once('../includes/AdmissionPaymentGateService.php');
require_once('../includes/AdmissionTransferService.php');
require_once('../includes/EmergencyReceiptService.php');
require_once('../includes/PaymentMethodService.php');
require_once('../includes/BankDepositClaimService.php');
require_once('../includes/PaymentChannelPolicyService.php');
require_once('../includes/url_helpers.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$userRole = strtolower((string)($_SESSION['role'] ?? ''));
$can_collect = checkPermission('admission_collect_fees')
    || checkPermission('fee_payment_collect')
    || checkPermission('admission_lifecycle');
if (!$can_collect) {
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
$institutionToday = (new DateTimeImmutable('today', $inst_tz))->format('Y-m-d');

$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);
$formVoucherService = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
$transferService = new AdmissionTransferService($conn, $institution_id, $active_session_id, $inst_tz);
$emergencyReceiptService = new EmergencyReceiptService($conn, $institution_id, $active_session_id, (int)($_SESSION['user_id'] ?? 0), $inst_tz);
$bankDepositClaimService = new BankDepositClaimService($conn, $institution_id, $active_session_id, $inst_tz);
$currentUserEmail = (string)($_SESSION['email'] ?? $_SESSION['username'] ?? 'system');
$userId = (int)($_SESSION['user_id'] ?? 0);
$paymentMethods = PaymentMethodService::all();
$paymentChannelPolicy = (new PaymentChannelPolicyService($conn, $institution_id))->current();
$bankReconciliationRequired = !empty($paymentChannelPolicy['bank_reconciliation_required']);
$financeSettings = $feeService->getFinanceSettings();
$allowAdmissionFormVoucherCollection = !empty($financeSettings['admission_collect_form_vouchers_enabled']);
$allowAdmissionShiftTransferCollection = !empty($financeSettings['admission_collect_shift_transfer_enabled']);
$allowStudentInvoiceCollection = !empty($financeSettings['admission_collect_student_invoices_enabled']);
$canCollectStudentInvoices = $allowStudentInvoiceCollection && checkPermission('fee_payment_collect');
$canCollectPaperFormFees = $allowAdmissionFormVoucherCollection && checkPermission('emergency_receipt_reconcile');
$notice = $_SESSION['admission_collect_fees_notice'] ?? null;
unset($_SESSION['admission_collect_fees_notice']);
$emergencyMatch = $_SESSION['admission_collect_emergency_match'] ?? null;
unset($_SESSION['admission_collect_emergency_match']);
$lookup = null;
$ref = trim((string)($_GET['ref'] ?? ''));

function admissionCollectInvoiceType(AdmissionTransferService $transferService, array $invoice): string {
    $invoiceId = (int)($invoice['id'] ?? 0);
    if ($invoiceId > 0 && $transferService->getTransferTypeForInvoice($invoiceId) !== null) {
        return 'transfer';
    }

    $title = strtolower(trim((string)($invoice['title'] ?? '')));
    return in_array($title, ['shift transfer fee', 'technology transfer fee'], true) ? 'transfer' : 'student_invoice';
}

function admissionCollectInvoiceDeniedMessage(string $type, bool $shiftTransferEnabled, bool $studentInvoiceEnabled, bool $canCollectStudentInvoices): string {
    if ($type === 'transfer' && !$shiftTransferEnabled) {
        return 'Transfer challan collection is disabled for the Admission desk in Finance Settings.';
    }
    if (!$studentInvoiceEnabled) {
        return 'Student invoice collection is disabled for the Admission desk in Finance Settings.';
    }
    if (!$canCollectStudentInvoices) {
        return 'You do not have permission to collect student invoice payments.';
    }
    return 'This invoice cannot be collected from the Admission desk.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenOk = !empty($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']);
    if (!$tokenOk) {
        $notice = ['status' => 'error', 'message' => 'Invalid security token. Please refresh and try again.'];
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        $ref = trim((string)($_POST['ref'] ?? $ref));
        if ($action === 'find_fee') {
            if (preg_match('/^F-\d{5,}$/i', $ref)) {
                $existingEmergencyLink = $feeService->findInvoiceByRef($ref, true);
                if (($existingEmergencyLink['status'] ?? '') !== 'success') {
                    if ((!$canCollectStudentInvoices && !$canCollectPaperFormFees) || !checkPermission('emergency_receipt_reconcile')) {
                        $notice = ['status' => 'error', 'message' => 'Student invoice collection and emergency credit reconciliation permissions are required to link this voucher.'];
                    } else {
                        $availableEmergencyVoucher = $emergencyReceiptService->prepareCollection($ref);
                        if (($availableEmergencyVoucher['status'] ?? '') !== 'success') {
                            $notice = $emergencyReceiptService->retryCreditByReceiptCode($ref, $institution, $currentUserEmail);
                        }
                    }
                }
            }
        } elseif ($action === 'lookup_emergency_voucher_student') {
            $isFormReference = preg_match('/^V-\d+$/i', trim((string)($_POST['student_reference'] ?? ''))) === 1;
            if (($isFormReference ? !$canCollectPaperFormFees : !$canCollectStudentInvoices) || !checkPermission('emergency_receipt_reconcile')) {
                $notice = ['status' => 'error', 'message' => 'Student invoice collection and emergency credit reconciliation permissions are required.'];
            } else {
                $matched = $isFormReference
                    ? $formVoucherService->lookupPaperFormPayment($ref, (string)($_POST['verification_code'] ?? ''), (string)($_POST['student_reference'] ?? ''))
                    : $emergencyReceiptService->lookupForCollection($ref, (string)($_POST['verification_code'] ?? ''), (string)($_POST['student_reference'] ?? ''));
                if (($matched['status'] ?? '') === 'success') {
                    $_SESSION['admission_collect_emergency_match'] = $matched + [
                        'receipt_code' => strtoupper($ref),
                        'verification_code' => strtoupper(trim((string)($_POST['verification_code'] ?? ''))),
                        'student_reference' => trim((string)($_POST['student_reference'] ?? '')),
                    ];
                    $notice = ['status' => 'success', 'message' => 'Student matched. Confirm the written payment details and official voucher below.'];
                } else {
                    $notice = $matched;
                }
            }
        } elseif ($action === 'collect_emergency_voucher') {
            $isFormReference = preg_match('/^V-\d+$/i', trim((string)($_POST['student_reference'] ?? ''))) === 1;
            if (($isFormReference ? !$canCollectPaperFormFees : !$canCollectStudentInvoices) || !checkPermission('emergency_receipt_reconcile')) {
                $notice = ['status' => 'error', 'message' => 'Student invoice collection and emergency credit reconciliation permissions are required.'];
            } else {
                $notice = $isFormReference
                    ? $formVoucherService->collectPaperFormPayment($ref, (string)($_POST['verification_code'] ?? ''), (string)($_POST['student_reference'] ?? ''), $currentUserEmail, $userId, (float)($_POST['amount'] ?? 0), $_POST['received_date'] ?? null)
                    : $emergencyReceiptService->collectForCollection(
                    $ref,
                    (string)($_POST['verification_code'] ?? ''),
                    (string)($_POST['student_reference'] ?? ''),
                    (float)($_POST['amount'] ?? 0),
                    (string)($_POST['received_date'] ?? ''),
                    (string)($_POST['notes'] ?? ''),
                    $institution,
                    $currentUserEmail,
                    (string)($_POST['target_kind'] ?? ''),
                    (int)($_POST['target_id'] ?? 0),
                    $_POST['fee_purposes'] ?? (string)($_POST['fee_purpose'] ?? ''),
                    (string)($_POST['fee_description'] ?? ''),
                    is_array($_POST['target_ids'] ?? null) ? $_POST['target_ids'] : []
                );
                if (($notice['status'] ?? '') !== 'success') {
                    $matched = $isFormReference
                        ? $formVoucherService->lookupPaperFormPayment($ref, (string)($_POST['verification_code'] ?? ''), (string)($_POST['student_reference'] ?? ''))
                        : $emergencyReceiptService->lookupForCollection($ref, (string)($_POST['verification_code'] ?? ''), (string)($_POST['student_reference'] ?? ''));
                    if (($matched['status'] ?? '') === 'success') {
                        $_SESSION['admission_collect_emergency_match'] = $matched + [
                            'receipt_code' => strtoupper($ref),
                            'verification_code' => strtoupper(trim((string)($_POST['verification_code'] ?? ''))),
                            'student_reference' => trim((string)($_POST['student_reference'] ?? '')),
                        ];
                    }
                }
            }
        } elseif ($action === 'collect_invoice') {
            $invoiceId = (int)($_POST['invoice_id'] ?? 0);
            $invoiceLookup = $feeService->findInvoiceByRef($ref, true);
            $invoice = ($invoiceLookup['status'] ?? '') === 'success' ? ($invoiceLookup['invoice'] ?? []) : [];
            if ((int)($invoice['id'] ?? 0) !== $invoiceId) {
                $invoice = [];
            }
            $invoiceType = $invoice ? admissionCollectInvoiceType($transferService, $invoice) : 'student_invoice';
            $invoiceCollectionAllowed = $invoiceType === 'transfer'
                ? ($allowAdmissionShiftTransferCollection)
                : $canCollectStudentInvoices;
            if (!$invoice || !$invoiceCollectionAllowed) {
                $notice = [
                    'status' => 'error',
                    'message' => $invoice
                        ? admissionCollectInvoiceDeniedMessage($invoiceType, $allowAdmissionShiftTransferCollection, $allowStudentInvoiceCollection, $canCollectStudentInvoices)
                        : 'Challan not found. Please check the reference and try again.',
                ];
            } else {
                $method=(string)($_POST['method']??'cash');
                $notice = PaymentMethodService::isBankMethod($method) && $bankReconciliationRequired
                    ? $bankDepositClaimService->create([
                        'invoice_id'=>$invoiceId,
                        'amount'=>round((float)($_POST['amount']??0),2),
                        'method'=>$method,
                        'reference'=>$_POST['transaction_ref']??'',
                        'claim_date'=>$_POST['payment_date']??null,
                        'request_key'=>$_POST['payment_request_key']??'',
                        'notes'=>$_POST['payment_notes']??'',
                    ],$userId,$currentUserEmail)
                    : $feeService->recordPayment(
                    $invoiceId,
                    round((float)($_POST['amount'] ?? 0), 2),
                    $method,
                    $userId,
                    $currentUserEmail,
                    $institution,
                    $_POST['payment_date'] ?? null,
                    $_POST['payment_notes'] ?? null,
                    false,
                    $_POST['transaction_ref'] ?? null,
                    null,
                    [],
                    [
                        'allow_payment_before_issue_date' => checkPermission('fee_payment_date_adjust'),
                        'idempotency_key' => $_POST['payment_request_key'] ?? '',
                    ]
                    );
            }
            if (($notice['status'] ?? '') === 'success' && empty($notice['claim_id']) && empty($notice['payment_id'])) {
                $notice = ['status' => 'error', 'message' => 'Payment not confirmed. Check payment history before retrying.'];
            }
            $notice['collection_ref'] = $ref;
        } elseif ($action === 'confirm_pending_admission_bank_claim_directly') {
            $notice = $allowAdmissionFormVoucherCollection
                ? $formVoucherService->confirmPendingBankClaimDirectly((int)($_POST['claim_id'] ?? 0), $userId, $currentUserEmail)
                : ['status' => 'error', 'message' => 'Admission form voucher collection is disabled for this desk.'];
        } elseif ($action === 'collect_admission_form_voucher') {
            $notice = $allowAdmissionFormVoucherCollection
                ? $formVoucherService->collectByRef($ref, $currentUserEmail, (string)($_POST['method'] ?? 'cash'), $_POST['payment_notes'] ?? null, $_POST['payment_date'] ?? null, $userId, (string)($_POST['transaction_ref'] ?? ''))
                : ['status' => 'error', 'message' => 'Admission form voucher collection is disabled for the Admission desk in Finance Settings.'];
        }
    }
    $_SESSION['admission_collect_fees_notice'] = $notice;
    $redirect = 'admission_collect_fees.php' . ($ref !== '' ? '?ref=' . rawurlencode($ref) : '');
    if (!empty($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'redirect', 'redirect' => $redirect]);
        exit;
    }
    header('Location: ' . $redirect);
    exit;
}

if ($ref !== '') {
    $invoiceLookup = $feeService->findInvoiceByRef($ref, true);
    if (($invoiceLookup['status'] ?? '') === 'success') {
        $invoice = $invoiceLookup['invoice'];
        $invoiceType = admissionCollectInvoiceType($transferService, $invoice);
        $invoiceDeskEnabled = $invoiceType === 'transfer'
            ? $allowAdmissionShiftTransferCollection
            : ($allowStudentInvoiceCollection && checkPermission('fee_payment_collect'));
        if ($invoiceDeskEnabled) {
            $lookup = ['type' => 'invoice', 'data' => $invoice];
        } elseif (!$notice) {
            $notice = ['status' => 'error', 'message' => admissionCollectInvoiceDeniedMessage($invoiceType, $allowAdmissionShiftTransferCollection, $allowStudentInvoiceCollection, $canCollectStudentInvoices)];
        }
    } else {
        if (preg_match('/^F-\d{5,}$/i', $ref) && ($canCollectStudentInvoices || $canCollectPaperFormFees) && checkPermission('emergency_receipt_reconcile')) {
            $emergencyVoucher = $emergencyReceiptService->prepareCollection($ref);
            if (($emergencyVoucher['status'] ?? '') === 'success') {
                $lookup = ['type' => 'emergency_voucher', 'data' => $emergencyVoucher['emergency_voucher']];
            }
        }
        if ($lookup) {
            // The Admission desk owns this collection flow; do not fall through to unrelated voucher types.
        } elseif ($allowAdmissionFormVoucherCollection) {
            $voucherLookup = $formVoucherService->findByRef($ref);
            if (($voucherLookup['status'] ?? '') === 'success') {
                $lookup = ['type' => 'admission_form_voucher', 'data' => $voucherLookup['voucher']];
                $form = $lookup['data'];
                if ($canCollectStudentInvoices && ($form['status'] ?? '') === 'paid'
                    && ($form['workflow_status'] ?? '') === 'provisional' && (int)($form['student_id'] ?? 0) > 0) {
                    $lookup['gate'] = (new AdmissionPaymentGateService($conn, $institution_id, $inst_tz))
                        ->getEligibility((int)$form['student_id']);
                }
            } elseif (!$notice) {
                $notice = $invoiceLookup['message'] !== 'Voucher not found. Please check the ID and try again.'
                    ? $invoiceLookup
                    : $voucherLookup;
            }
        } elseif (!$notice) {
            $notice = ['status' => 'error', 'message' => 'Admission form voucher collection is disabled for the Admission desk in Finance Settings.'];
        }
    }
}

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}
$admissionCollectJsFile = __DIR__ . '/assets/js/admission_collect_fees.js';
$admissionCollectJsVersion = getAssetVersion() . '_' . (file_exists($admissionCollectJsFile) ? filemtime($admissionCollectJsFile) : '1');

if (empty($_GET['ajax'])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Collect Fees - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<link rel="stylesheet" href="assets/css/admission_workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/admission_workspace.css') ?>">
<div class="sa-module-page adm-workspace adm-collect finance-container" data-admission-collect-fees data-controller-endpoint="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/admission_collect_fees.php', ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($lookup): ?>
    <div class="adm-page-head">
        <div>
            <h2>Collect fees</h2>
            <p>Look up a voucher, challan or invoice to review payment details.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mt-md-0">
            <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fas fa-clipboard-list me-1"></i> Admission Intake
            </a>
        </div>
    </div>


    <?php endif; ?>
    <section class="card adm-lookup mb-4 <?= $lookup ? 'adm-result-search' : 'adm-search-home' ?>" aria-label="Fee lookup">
        <div class="card-body">
            <?php if (!$lookup): ?>
            <header>
                <svg width="100" height="72" viewBox="0 0 100 72" aria-hidden="true">
                    <circle cx="50" cy="36" r="36" fill="#edf2ff"/>
                    <rect x="33" y="16" width="39" height="46" rx="6" transform="rotate(12 52 39)" fill="#93afff"/>
                    <path d="M27 57V15q0-5 5-5h30q5 0 5 5v42l-8-5-6 5-6-5-6 5-6-5z" fill="#365be5" stroke="white" stroke-width="2" stroke-linejoin="round"/>
                    <path d="M36 22h22m-22 8h22m-22 10h9" stroke="white" stroke-width="3" stroke-linecap="round"/>
                    <path d="M80 9v10m-5-5h10M9 44h6m-3-3v6" stroke="#789aff" stroke-width="3" stroke-linecap="round"/>
                </svg>
                <h2>Collect fees</h2>
                <p>Enter a voucher, challan or invoice number to review payment details.</p>
            </header>
            <?php endif; ?>
            <form method="post" action="admission_collect_fees.php" class="adm-lookup-form" data-ajax-self>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="find_fee">
                <div class="adm-ref">
                    <label class="visually-hidden" for="admReference">Voucher, challan or invoice number</label>
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="text" name="ref" id="admReference" class="form-control" value="<?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. F-00070 or AF-00013" required>
                </div>
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary rounded-pill fw-semibold">
                        Search
                    </button>
                </div>
            </form>
            <?php if (!$lookup): ?>
            <div class="adm-search-hint">Need a voucher? <a href="admission_form_vouchers.php" data-module="admission_form_vouchers.php">Open Admission Intake</a></div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($lookup && $lookup['type'] === 'emergency_voucher'): ?>
        <?php
            $emergencyCode = (string)($lookup['data']['receipt_code'] ?? $ref);
            $matchedEmergency = is_array($emergencyMatch)
                && strtoupper((string)($emergencyMatch['receipt_code'] ?? '')) === strtoupper($emergencyCode)
                ? $emergencyMatch
                : null;
        ?>
        <div class="card adm-paper">
            <div class="card-header d-flex flex-wrap align-items-center gap-3">
                <div class="adm-section-title">
                    <i class="ti ti-receipt" aria-hidden="true"></i>
                    <h3 class="mb-0">Emergency voucher <span><?= htmlspecialchars($emergencyCode, ENT_QUOTES, 'UTF-8') ?></span></h3>
                </div>
                <span class="adm-paper-status ms-auto"><i class="ti ti-shield-check" aria-hidden="true"></i> <?= $matchedEmergency ? 'Match found' : 'Validation required' ?></span>
            </div>
            <div class="card-body">
                <?php if (!$matchedEmergency): ?>
                    <form method="post" action="admission_collect_fees.php" class="adm-paper-match" data-ajax-self>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="lookup_emergency_voucher_student">
                        <input type="hidden" name="ref" value="<?php echo htmlspecialchars($emergencyCode, ENT_QUOTES, 'UTF-8'); ?>">
                        <div>
                            <label for="admPaperCode" class="form-label">Security code</label>
                            <input id="admPaperCode" type="text" name="verification_code" class="form-control" maxlength="12" autocomplete="off" placeholder="Code printed on the paper voucher" required>
                        </div>
                        <div>
                            <label for="admPaperRef" class="form-label">Student or voucher reference</label>
                            <input id="admPaperRef" type="text" name="student_reference" class="form-control" maxlength="64" placeholder="Roll, PA, invoice or V-number" aria-describedby="admPaperHelp" required>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="ti ti-user-check me-1" aria-hidden="true"></i> Match</button>
                        <p class="adm-paper-help" id="admPaperHelp"><i class="ti ti-info-circle" aria-hidden="true"></i><span>For an unpaid application form, use its V-number. For an admitted student, use their roll number, PA reference or official invoice number.</span></p>
                    </form>
                <?php elseif (($matchedEmergency['type'] ?? '') === 'form_voucher'): ?>
                    <?php $formVoucher = $matchedEmergency['form_voucher']; ?>
                    <div class="p-3 rounded-4 bg-light border mb-4"><div class="fw-bold"><?php echo htmlspecialchars((string)$formVoucher['candidate_name'], ENT_QUOTES, 'UTF-8'); ?></div><div class="small text-muted"><?php echo htmlspecialchars((string)$formVoucher['voucher_no'], ENT_QUOTES, 'UTF-8'); ?> &bull; Admission form fee: <?php echo INST_CURRENCY_SYMBOL . ' ' . number_format((float)$formVoucher['amount'], 2); ?></div></div>
                    <form method="post" action="admission_collect_fees.php" class="row g-3" data-ajax-self>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="collect_emergency_voucher">
                        <input type="hidden" name="ref" value="<?php echo htmlspecialchars($emergencyCode, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="verification_code" value="<?php echo htmlspecialchars((string)$matchedEmergency['verification_code'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="student_reference" value="<?php echo htmlspecialchars((string)$formVoucher['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="col-md-6"><label class="form-label small fw-bold text-muted">Amount written on paper voucher</label><input type="number" name="amount" class="form-control" min="0.01" step="0.01" required><div class="form-text">Enter the handwritten amount. It must equal the form fee of <?php echo INST_CURRENCY_SYMBOL . ' ' . number_format((float)$formVoucher['amount'], 2); ?>.</div></div>
                        <div class="col-md-6"><label class="form-label small fw-bold text-muted">Received date</label><input type="date" name="received_date" class="form-control" value="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" required></div>
                        <div class="col-12"><button type="submit" class="btn btn-success rounded-pill fw-semibold">Collect admission form fee</button></div>
                    </form>
                <?php else: ?>
                    <?php $student = $matchedEmergency['student']; $matchedInvoiceId = (int)($matchedEmergency['matched_invoice_id'] ?? 0); ?>
                    <div class="p-3 rounded-4 bg-light border mb-4">
                        <div class="fw-bold"><?php echo htmlspecialchars((string)$student['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted">
                            <?php echo htmlspecialchars((string)($student['roll_no'] ?: 'Official roll pending'), ENT_QUOTES, 'UTF-8'); ?>
                            &bull; <?php echo htmlspecialchars((string)($student['class_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                            &bull; <?php echo htmlspecialchars((string)($student['shift'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <form method="post" action="admission_collect_fees.php" class="row g-3" id="admissionEmergencyPaymentForm" data-ajax-self>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="collect_emergency_voucher">
                        <input type="hidden" name="ref" value="<?php echo htmlspecialchars($emergencyCode, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="verification_code" value="<?php echo htmlspecialchars((string)$matchedEmergency['verification_code'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="student_reference" value="<?php echo htmlspecialchars((string)$matchedEmergency['student_reference'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="col-12">
                            <fieldset>
                                <legend class="form-label small fw-bold text-muted mb-2">Official System Vouchers</legend>
                                <div class="border rounded-3 bg-white p-2">
                                    <?php foreach (($matchedEmergency['fee_targets'] ?? []) as $target): if (($target['kind'] ?? '') !== 'invoice') continue; ?>
                                        <label class="d-flex align-items-start gap-2 p-2 rounded cursor-pointer">
                                            <input class="form-check-input mt-1 flex-shrink-0 js-emergency-target" type="checkbox" name="target_ids[]" value="<?php echo (int)$target['id']; ?>" data-available-amount="<?php echo number_format((float)$target['available_amount'], 2, '.', ''); ?>" <?php echo $matchedInvoiceId === (int)$target['id'] ? 'checked' : ''; ?>>
                                            <span><?php echo htmlspecialchars((string)$target['label'] . ' — ' . INST_CURRENCY_SYMBOL . ' ' . number_format((float)$target['available_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                            <input type="hidden" name="target_kind" value="invoice">
                            <div class="form-text">Tick one or more vouchers. They are paid in the displayed order; true excess stays as student credit.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Amount Received</label>
                            <input type="number" name="amount" id="emergencyReceivedAmount" class="form-control" min="0.01" max="999999999.99" step="0.01" required>
                            <div class="form-text">Suggested from selected vouchers; editable before submission.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Received Date</label>
                            <input type="date" name="received_date" class="form-control" value="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Written Fee Description</label>
                            <input type="text" name="fee_description" class="form-control" maxlength="255" placeholder="As written on the paper voucher" required>
                        </div>
                        <div class="col-12">
                            <fieldset>
                                <legend class="form-label small fw-bold text-muted mb-2">Fee Purposes</legend>
                                <div class="border rounded-3 bg-white p-3 d-flex flex-wrap gap-3">
                                    <?php foreach (['admission'=>'Admission','tuition'=>'Tuition','examination'=>'Examination','transport'=>'Transport','library'=>'Library','other'=>'Other'] as $purposeValue=>$purposeLabel): ?>
                                        <label class="d-flex align-items-center gap-2 rounded cursor-pointer"><input class="form-check-input m-0" type="checkbox" name="fee_purposes[]" value="<?php echo $purposeValue; ?>"><span><?php echo $purposeLabel; ?></span></label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-muted">Remarks <span class="fw-normal">(optional)</span></label>
                            <textarea name="notes" class="form-control" rows="2" maxlength="500"></textarea>
                        </div>
                        <div class="col-md-4 d-grid ms-auto">
                            <button type="submit" class="btn btn-success rounded-pill fw-semibold"><i class="fas fa-check-circle me-1"></i> Apply Emergency Payment</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($lookup && $lookup['type'] === 'invoice'): ?>
        <?php
            $inv = $lookup['data'];
            $invoiceStatus = strtolower((string)($inv['status'] ?? ''));
            $outstanding = max(0.0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);
            $printUrl = !empty($inv['token']) ? getAppBaseUrl() . 'print-challan?token=' . rawurlencode((string)$inv['token']) : '';
            $invoiceBadgeClass = $invoiceStatus === 'paid' ? 'text-bg-success' : ($invoiceStatus === 'partial' ? 'text-bg-warning' : 'text-bg-danger');
        ?>
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
                    <div>
                        <div class="small text-muted fw-bold text-uppercase">Student Invoice</div>
                        <h5 class="fw-bold mb-1"><?php echo htmlspecialchars((string)$inv['student_name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                        <div class="text-muted small">
                            <?php echo htmlspecialchars((string)$inv['roll_no'], ENT_QUOTES, 'UTF-8'); ?>
                            &bull; <?php echo htmlspecialchars((string)$inv['title'], ENT_QUOTES, 'UTF-8'); ?>
                            &bull; <?php echo htmlspecialchars((string)$inv['consumer_number'], ENT_QUOTES, 'UTF-8'); ?>
                            <span class="badge rounded-pill <?php echo $invoiceBadgeClass; ?> ms-2 align-middle">
                                <?php echo strtoupper(htmlspecialchars($invoiceStatus, ENT_QUOTES, 'UTF-8')); ?>
                            </span>
                        </div>
                    </div>
                    <?php if ($printUrl !== ''): ?>
                        <a class="btn btn-outline-secondary rounded-pill px-4 align-self-start" href="<?php echo htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                            <i class="fas fa-print me-1"></i> Print Voucher
                        </a>
                    <?php endif; ?>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Total</div><div class="fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)$inv['total_amount'], 2); ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Paid</div><div class="fw-bold text-success"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float)$inv['paid_amount'], 2); ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Outstanding</div><div class="fw-bold text-danger"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($outstanding, 2); ?></div></div></div>
                </div>
                <?php if (($notice['collection_ref'] ?? null) === $ref): ?>
                    <?php if (!empty($notice['claim_id'])): ?>
                        <div class="alert alert-warning" role="status">Bank claim #<?php echo (int)$notice['claim_id']; ?> (<?php echo htmlspecialchars((string)($notice['claim_status'] ?? 'pending'), ENT_QUOTES, 'UTF-8'); ?>). Check bank reconciliation before collecting again.</div>
                    <?php elseif (($notice['status'] ?? '') === 'success' && (int)($notice['payment_id'] ?? 0) > 0): ?>
                        <div class="alert alert-success" role="status">Payment recorded. Receipt #<?php echo (int)$notice['payment_id']; ?>.</div>
                    <?php else: ?>
                        <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars((string)($notice['message'] ?? 'Payment not confirmed. Check payment history before retrying.'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($outstanding > 0): ?>
                    <form method="post" action="admission_collect_fees.php" class="row g-3 align-items-end" data-ajax-self>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="collect_invoice">
                        <input type="hidden" name="invoice_id" value="<?php echo (int)$inv['id']; ?>">
                        <input type="hidden" name="payment_request_key" value="<?php echo bin2hex(random_bytes(16)); ?>">
                        <input type="hidden" name="ref" value="<?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Amount</label>
                            <input type="number" name="amount" class="form-control rounded-pill" value="<?php echo htmlspecialchars(number_format($outstanding, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>" min="0.01" max="<?php echo htmlspecialchars(number_format($outstanding, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>" step="0.01" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Method</label>
                            <select name="method" class="form-select rounded-pill" data-payment-method>
                                <?php foreach ($paymentMethods as $methodKey => $methodMeta): ?>
                                    <option value="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Received Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control rounded-pill" value="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" required>
                            <div class="form-text">The actual date the institution received this payment. Future dates are not allowed.</div>
                        </div>
                        <div class="col-md-4" data-transaction-reference>
                            <label class="form-label small fw-bold text-muted">Transaction / Deposit Reference <span class="text-danger" data-reference-required>*</span></label>
                            <input type="text" name="transaction_ref" class="form-control rounded-pill" maxlength="90" autocomplete="off" placeholder="Voucher, deposit slip, or bank transaction number">
                            <div class="form-text">Required for voucher, deposit slip, and bank/online payments.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-muted">Payment Remarks <span class="fw-normal">(optional)</span></label>
                            <textarea name="payment_notes" class="form-control" rows="2" maxlength="500" placeholder="Example: Received against transfer request"></textarea>
                        </div>
                        <div class="col-md-4 d-grid ms-auto">
                            <button class="btn btn-success rounded-pill fw-semibold" type="submit">
                                <i class="fas fa-check-circle me-1"></i> Collect Payment
                            </button>
                        </div>
                    </form>
                <?php elseif ($outstanding > 0): ?>
                    <div class="p-3 rounded-4 bg-info-subtle border border-info-subtle text-info-emphasis fw-semibold"><i class="fas fa-bolt me-2"></i>This invoice is awaiting provider-confirmed online payment. Manual collection is disabled.</div>
                <?php else: ?>
                    <div class="p-3 rounded-4 bg-light border text-success fw-semibold">This invoice is fully paid.</div>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($lookup && $lookup['type'] === 'admission_form_voucher'): ?>
        <?php
            $voucher = $lookup['data'];
            $status = strtolower((string)($voucher['status'] ?? ''));
            $voucherTotal = (float)($voucher['amount'] ?? 0);
            $voucherPaid = (float)($voucher['paid_amount'] ?? 0);
            $voucherOutstanding = max(0.0, $voucherTotal - $voucherPaid);
            $printUrl = $status !== 'cancelled' && !empty($voucher['token'])
                ? getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$voucher['token'])
                : '';
        ?>
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
                    <div>
                        <div class="small text-muted fw-bold text-uppercase">Admission Form Voucher</div>
                        <h5 class="fw-bold mb-1"><?php echo htmlspecialchars((string)$voucher['candidate_name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                        <div class="text-muted small">
                            <?php echo htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>
                            &bull; <?php echo htmlspecialchars((string)($voucher['father_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                            <span class="badge rounded-pill <?php echo $status === 'paid' ? 'text-bg-success' : ($status === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning'); ?> ms-2 align-middle">
                                <?php echo strtoupper(htmlspecialchars($status, ENT_QUOTES, 'UTF-8')); ?>
                            </span>
                        </div>
                    </div>
                    <?php if ($printUrl !== ''): ?>
                        <a class="btn btn-outline-secondary rounded-pill px-4 align-self-start" href="<?php echo htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                            <i class="fas fa-print me-1"></i> Print Voucher
                        </a>
                    <?php endif; ?>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Total</div><div class="fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($voucherTotal, 2); ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Paid</div><div class="fw-bold text-success"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($voucherPaid, 2); ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Outstanding</div><div class="fw-bold text-danger"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format($voucherOutstanding, 2); ?></div></div></div>
                </div>
                <?php $pendingFormBankClaim = (($voucher['bank_claim']['status'] ?? '') === 'pending'); ?>
                <?php if ($status === 'unpaid' && $voucherOutstanding > 0 && !$pendingFormBankClaim): ?>
                    <form method="post" action="admission_collect_fees.php" class="row g-3 align-items-end" data-ajax-self>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="collect_admission_form_voucher">
                        <input type="hidden" name="ref" value="<?php echo htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Amount</label>
                            <input type="number" class="form-control rounded-pill" value="<?php echo htmlspecialchars(number_format($voucherOutstanding, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>" readonly aria-readonly="true">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Method</label>
                            <select name="method" class="form-select rounded-pill">
                                <?php foreach ($paymentMethods as $methodKey => $methodMeta): ?>
                                    <option value="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Received Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control rounded-pill" value="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($institutionToday, ENT_QUOTES, 'UTF-8'); ?>" required>
                            <div class="form-text">The actual date the institution received this payment. Future dates are not allowed.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-muted">Bank / Deposit Reference</label>
                            <input type="text" name="transaction_ref" class="form-control rounded-pill" maxlength="100" placeholder="Required for voucher or bank transfer">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-muted">Payment Remarks <span class="fw-normal">(optional)</span></label>
                            <textarea name="payment_notes" class="form-control" rows="2" maxlength="500" placeholder="Example: Form fee received at admission counter"></textarea>
                        </div>
                        <div class="col-md-4 d-grid ms-auto">
                            <button class="btn btn-success rounded-pill fw-semibold" type="submit">
                                <i class="fas fa-check-circle me-1"></i> Collect Payment
                            </button>
                        </div>
                    </form>
                <?php elseif ($pendingFormBankClaim && !$bankReconciliationRequired): ?>
                    <div class="p-3 rounded-4 bg-info-subtle border border-info-subtle text-info-emphasis">
                        <div class="fw-semibold mb-2"><i class="fas fa-user-check me-2"></i>This claim was created before Direct Staff Confirmation was enabled.</div>
                        <form method="post" action="admission_collect_fees.php" data-ajax-self class="d-flex flex-wrap align-items-center gap-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="confirm_pending_admission_bank_claim_directly">
                            <input type="hidden" name="claim_id" value="<?php echo (int)($voucher['bank_claim']['id'] ?? 0); ?>">
                            <input type="hidden" name="ref" value="<?php echo htmlspecialchars((string)$voucher['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="small flex-grow-1">Reference <?php echo htmlspecialchars((string)($voucher['bank_claim']['deposit_reference'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> can now be posted directly by authorized staff.</span>
                            <button class="btn btn-primary rounded-pill fw-semibold" type="submit"><i class="fas fa-check me-1"></i>Confirm Direct Payment</button>
                        </form>
                    </div>
                <?php elseif ($pendingFormBankClaim): ?>
                    <div class="p-3 rounded-4 bg-warning-subtle border border-warning-subtle text-warning-emphasis fw-semibold">
                        <i class="fas fa-clock me-2"></i>Bank verification pending for reference <?php echo htmlspecialchars((string)($voucher['bank_claim']['deposit_reference'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>. This form remains unpaid until the bank credit is reconciled.
                    </div>
                <?php elseif ($status === 'cancelled'): ?>
                    <div class="p-3 rounded-4 bg-light border text-muted fw-semibold">This voucher is cancelled and cannot be collected.</div>
                <?php elseif ($status === 'paid'): ?>
                    <div class="p-3 rounded-4 bg-light border">
                        <strong class="text-success">Application form fee paid.</strong> Admission and tuition payments are recorded separately.
                        <?php if (isset($lookup['gate'])):
                            $gate = $lookup['gate'];
                            $nextRef = trim((string)($gate['next_invoice']['consumer_number'] ?? ''));
                        ?>
                            <div class="mt-2"><?php echo htmlspecialchars((string)$gate['message'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php if (!empty($gate['requirements_configured'])): ?>
                                <div>Academic fees paid: <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$gate['fee_summary']['total_paid'], 2); ?>
                                    · Due now: <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8') . ' ' . number_format((float)$gate['fee_summary']['due_now'], 2); ?></div>
                            <?php endif; ?>
                            <?php if (empty($gate['eligible']) && empty($gate['concession_pending']) && $nextRef !== ''): ?>
                                <a class="btn btn-outline-primary rounded-pill mt-2" href="admission_collect_fees.php?ref=<?php echo rawurlencode($nextRef); ?>">Review academic challan <?php echo htmlspecialchars($nextRef, ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning">Form payment unconfirmed. Review the voucher before collecting again.</div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="assets/js/admission_collect_fees.js?v=<?php echo htmlspecialchars($admissionCollectJsVersion, ENT_QUOTES, 'UTF-8'); ?>"></script>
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
                <?php echo json_encode(!empty($notice['claim_id']) ? 'warning' : (($notice['status'] ?? '') === 'success' ? 'success' : 'danger')); ?>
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
