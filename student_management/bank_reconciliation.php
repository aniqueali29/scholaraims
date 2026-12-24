<?php
/** ScholarAIMS - Bank Statement Reconciliation Controller */

declare(strict_types=1);

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';

$isAjax = isset($_GET['ajax'])
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['status' => 'error', 'message' => 'Session expired. Please sign in again.']);

require_once __DIR__ . '/../includes/BankReconciliationService.php';
require_once __DIR__ . '/../includes/EmergencyReceiptService.php';
require_once __DIR__ . '/../includes/BankDepositClaimService.php';

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = (string)($_SESSION['email'] ?? '');
$canView = checkPermission('bank_reconciliation_view');
$canUpload = checkPermission('bank_reconciliation_upload');
$canApprove = checkPermission('bank_reconciliation_approve');
$canPost = checkPermission('bank_reconciliation_post');
$canRefund = checkPermission('issue_refund');
$canReject = checkPermission('bank_reconciliation_reject');
$canReverse = checkPermission('fee_payment_reverse') && checkPermission('bank_reverse');
$canResolve = $canPost || $canRefund || $canReject;
$canExport = checkPermission('bank_reconciliation_export');

if (!$canView) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
        exit;
    }
    http_response_code(403);
    exit('Access denied.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$timezoneName = (string)($institution['timezone'] ?? 'Asia/Karachi');
try {
    $timezone = new DateTimeZone($timezoneName);
} catch (Throwable) {
    $timezone = new DateTimeZone('Asia/Karachi');
}
$service = new BankReconciliationService(
    $conn,
    $institutionId,
    !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null,
    $timezone
);
$creditService = new EmergencyReceiptService(
    $conn,
    $institutionId,
    !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null,
    $userId,
    $timezone
);
$claimService = new BankDepositClaimService($conn, $institutionId, !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null, $timezone);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
        header('HTTP/1.1 419 Page Expired', true, 419);
        echo json_encode(['status' => 'error', 'message' => 'Invalid or expired security token. Refresh the page and try again.']);
        exit;
    }

    $action = trim((string)($_POST['action'] ?? ''));
    try {
        switch ($action) {
            case 'upload_bank_scroll':
                if (!$canUpload) throw new DomainException('You do not have permission to upload bank statements.');
                $response = StaffTransfer::run($conn, 'Bank statement', fn() => $service->upload(
                    $_FILES['scroll_file'] ?? [],
                    $userId,
                    $userEmail,
                    $_POST['bank_name'] ?? null,
                    $_POST['statement_date'] ?? null
                ));
                break;
            case 'stage_manual_bank_transaction':
                if (!$canUpload) throw new DomainException('You do not have permission to add bank transactions.');
                $response = $service->stageManual([
                    'reference' => $_POST['reference_no'] ?? '',
                    'amount' => $_POST['paid_amount'] ?? '',
                    'date' => $_POST['paid_date'] ?? '',
                    'transaction_id' => $_POST['bank_transaction_id'] ?? '',
                    'notes' => mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 255),
                ], $userId, $userEmail, $_POST['bank_name'] ?? null);
                break;
            case 'stage_pasted_bank_transactions':
                if (!$canUpload) throw new DomainException('You do not have permission to add bank transactions.');
                $response = StaffTransfer::run($conn, 'Pasted bank transactions', fn() => $service->stagePasted(
                    (string)($_POST['statement_rows'] ?? ''),
                    $userId,
                    $userEmail,
                    $_POST['bank_name'] ?? null,
                    $_POST['statement_date'] ?? null
                ));
                break;
            case 'get_bank_scroll_batches':
                $response = ['status' => 'success'] + $service->listBatches(
                    (int)($_POST['limit'] ?? 20),
                    (int)($_POST['offset'] ?? 0),
                    trim((string)($_POST['search'] ?? '')) ?: null,
                    trim((string)($_POST['status_filter'] ?? '')) ?: null
                );
                break;
            case 'get_bank_scroll_batch_rows':
                $batchId = (int)($_POST['batch_id'] ?? 0);
                $batch = $service->getBatch($batchId);
                if (!$batch) throw new DomainException('Statement batch not found or access denied.');
                $response = [
                    'status' => 'success',
                    'batch' => $batch,
                    'rows' => $service->getRows($batchId, trim((string)($_POST['status_filter'] ?? '')) ?: null),
                ];
                break;
            case 'get_bank_suspense':
                $response = ['status' => 'success'] + $service->listSuspense(
                    trim((string)($_POST['status_filter'] ?? '')) ?: null,
                    (int)($_POST['limit'] ?? 25),
                    (int)($_POST['offset'] ?? 0),
                    trim((string)($_POST['search'] ?? '')) ?: null
                );
                break;
            case 'get_bank_deposit_claims':
                $claimSearch = trim((string)($_POST['search'] ?? '')) ?: null;
                $claimStatus = trim((string)($_POST['status_filter'] ?? '')) ?: null;
                $claimLimit = max(1, min(100, (int)($_POST['limit'] ?? 25)));
                $claimOffset = max(0, (int)($_POST['offset'] ?? 0));
                if ($claimStatus !== null) {
                    $response = ['status' => 'success'] + $claimService->list($claimStatus, $claimLimit, $claimOffset, $claimSearch);
                    $response['legacy_rows'] = [];
                    $response['legacy_total'] = 0;
                    break;
                }
                $legacyCount = $claimService->listUnverifiedCapturedPayments($claimSearch, 1, 0)['total'];
                $legacyRows = [];
                $remaining = $claimLimit;
                if ($claimOffset < $legacyCount) {
                    $legacyPage = $claimService->listUnverifiedCapturedPayments($claimSearch, min($remaining, $legacyCount - $claimOffset), $claimOffset);
                    $legacyRows = $legacyPage['rows'];
                    $remaining -= count($legacyRows);
                }
                $normalOffset = max(0, $claimOffset - $legacyCount);
                $claims = $claimService->list(null, max(1, $remaining), $normalOffset, $claimSearch);
                if ($remaining === 0) $claims['rows'] = [];
                $response = ['status' => 'success'] + $claims;
                $response['legacy_rows'] = $legacyRows;
                $response['legacy_total'] = $legacyCount;
                $response['combined_total'] = $legacyCount + (int)$claims['total'];
                break;
            case 'reject_bank_deposit_claim':
                if (!$canReject) throw new DomainException('You do not have permission to reject unverified deposit claims.');
                $response = $claimService->reject(
                    (int)($_POST['claim_id'] ?? 0),
                    (string)($_POST['reason'] ?? ''),
                    $userId,
                    $userEmail
                );
                break;
            case 'reverse_unverified_bank_payment':
                if (!$canReverse) throw new DomainException('You do not have permission to reverse an unverified payment.');
                $response = $claimService->reverseUnverifiedCapturedPayment(
                    (int)($_POST['payment_id'] ?? 0),
                    (string)($_POST['reason'] ?? ''),
                    $userId,
                    $userEmail
                );
                break;
            case 'get_bank_suspense_payment_options':
                if (!$canPost) throw new DomainException('You do not have permission to link reconciled payments.');
                $response = $service->existingPaymentOptionsForSuspense((int)($_POST['suspense_id'] ?? 0));
                break;
            case 'approve_bank_statement':
                if (!$canApprove) throw new DomainException('Statement approval permission required.');
                $response = $service->approveStatement((int)($_POST['batch_id'] ?? 0), $userId, $userEmail);
                break;
            case 'reverse_bank_statement_row':
                if (!$canReverse) throw new DomainException('Payment reversal permission required.');
                $response = $service->reverseStatementRow((int)($_POST['batch_id'] ?? 0), (int)($_POST['row_id'] ?? 0), $userId, $userEmail, trim((string)($_POST['reason'] ?? '')));
                break;
            case 'post_bank_scroll_rows':
                if (!$canPost) throw new DomainException('You do not have permission to post reconciled payments.');
                $rowIds = $_POST['row_ids'] ?? null;
                if ($rowIds === null && ($_POST['post_all'] ?? '') === '1') {
                    $rowIds = [];
                } else {
                    if (is_string($rowIds)) $rowIds = json_decode($rowIds);
                    if (!is_array($rowIds) || !$rowIds || !array_is_list($rowIds)) throw new DomainException('Select valid statement rows.');
                }
                $response = $service->post(
                    (int)($_POST['batch_id'] ?? 0), $rowIds, $userId, $userEmail, $institution,
                    checkPermission('fee_payment_date_adjust')
                );
                break;
            case 'close_manual_daily_batch':
                if (!$canPost) throw new DomainException('You do not have permission to close daily reconciliation batches.');
                $response = $service->closeManualDailyBatch((int)($_POST['batch_id'] ?? 0), $userId, $userEmail);
                break;
            case 'resolve_bank_suspense':
                $resolutionType = (string)($_POST['resolution_type'] ?? 'invoice');
                if ($resolutionType === 'invoice') {
                    if (!$canPost) throw new DomainException('You do not have permission to post reconciled payments.');
                    $response = $service->resolveSuspenseToInvoice(
                        (int)($_POST['suspense_id'] ?? 0),
                        (string)($_POST['target_reference'] ?? ''),
                        (string)($_POST['ledger_posting_date'] ?? ''),
                        (string)($_POST['reason'] ?? ''),
                        $userId,
                        $userEmail,
                        $institution
                    );
                } elseif ($resolutionType === 'existing_payment') {
                    if (!$canPost) throw new DomainException('You do not have permission to link reconciled payments.');
                    $response = $service->resolveSuspenseToExistingPayment(
                        (int)($_POST['suspense_id'] ?? 0),
                        (int)($_POST['existing_payment_id'] ?? 0),
                        (string)($_POST['reason'] ?? ''),
                        $userId,
                        $userEmail
                    );
                } elseif ($resolutionType === 'split') {
                    if (!$canPost) throw new DomainException('You do not have permission to split reconciled bank credits.');
                    $response = $service->resolveSuspenseSplit(
                        (int)($_POST['suspense_id'] ?? 0),
                        (string)($_POST['target_reference'] ?? ''),
                        (string)($_POST['ledger_posting_date'] ?? ''),
                        (string)($_POST['reason'] ?? ''),
                        $userId,
                        $userEmail,
                        $institution
                    );
                } elseif ($resolutionType === 'student_credit') {
                    if (!$canPost) throw new DomainException('You do not have permission to create or allocate bank student credits.');
                    $response = $service->resolveSuspenseToStudentCredit(
                        (int)($_POST['suspense_id'] ?? 0),
                        (string)($_POST['target_reference'] ?? ''),
                        (string)($_POST['reason'] ?? ''),
                        $userId,
                        $userEmail
                    );
                } else {
                    if ($resolutionType === 'refund' && !$canRefund) throw new DomainException('You do not have permission to record bank refunds.');
                    if ($resolutionType === 'rejected' && !$canReject) throw new DomainException('You do not have permission to reject bank credits.');
                    $response = $service->resolveSuspenseExternally(
                        (int)($_POST['suspense_id'] ?? 0),
                        $resolutionType,
                        (string)($_POST['resolution_date'] ?? ''),
                        (string)($_POST['resolution_method'] ?? ''),
                        (string)($_POST['resolution_reference'] ?? ''),
                        (string)($_POST['reason'] ?? ''),
                        $userId,
                        $userEmail
                    );
                }
                break;
            case 'get_bank_credit_options':
                if (!$canPost) throw new DomainException('You do not have permission to allocate bank student credits.');
                $response = $creditService->creditOptions((int)($_POST['student_credit_id'] ?? 0));
                break;
            case 'apply_bank_credit':
                if (!$canPost) throw new DomainException('You do not have permission to allocate bank student credits.');
                $response = $creditService->applyCreditToInvoice(
                    (int)($_POST['student_credit_id'] ?? 0),
                    (int)($_POST['invoice_id'] ?? 0),
                    (float)($_POST['amount'] ?? 0),
                    $institution,
                    $userEmail
                );
                break;
            case 'export_bank_scroll_exceptions':
                if (!$canExport) throw new DomainException('You do not have permission to export reconciliation exceptions.');
                $batchId = (int)($_POST['batch_id'] ?? 0);
                $csv = $service->exportExceptions($batchId, $userEmail);
                if ($csv === null) throw new DomainException('Statement batch not found or access denied.');
                echo json_encode(['status' => 'success', 'filename' => "bank-reconciliation-exceptions-{$batchId}.csv", 'csv' => $csv]);
                exit;
            default:
                throw new DomainException('Invalid reconciliation action.');
        }
    } catch (DomainException $e) {
        $response = ['status' => 'error', 'message' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('[bank_reconciliation.php] ' . $e->getMessage());
        $response = ['status' => 'error', 'message' => 'The reconciliation request could not be completed.'];
    }
    echo json_encode($response, JSON_UNESCAPED_SLASHES);
    exit;
}

$active_tab = 'bank_scroll';
$businessDate = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
$feesCssFile = __DIR__ . '/assets/css/fees.css';
$bankScrollJsFile = __DIR__ . '/assets/js/bank_scroll.js';
$feesCssVersion = getAssetVersion() . '_' . (is_file($feesCssFile) ? filemtime($feesCssFile) : '1');
$bankScrollJsVersion = getAssetVersion() . '_' . (is_file($bankScrollJsFile) ? filemtime($bankScrollJsFile) : '1');
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
    <title>Bank Reconciliation — ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= htmlspecialchars($feesCssVersion, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= htmlspecialchars($feesCssVersion, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>

<?php if (!$isAjax) include __DIR__ . '/../includes/layout/nav.php'; ?>

<link rel="stylesheet" href="assets/css/finance_workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/finance_workspace.css') ?>">
<div class="sa-module-page finance-workspace finance-container bank-reconciliation-page">
    <div class="bank-reconciliation-page-skeleton" id="bankReconciliationPageSkeleton" role="status" aria-live="polite" aria-label="Loading bank reconciliation">
        <div class="bank-reconciliation-skeleton-header">
            <div class="bank-reconciliation-skeleton-heading">
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-title"></span>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-subtitle"></span>
            </div>
            <div class="bank-reconciliation-skeleton-actions">
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-refresh"></span>
                <?php if ($canUpload): ?><span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-add"></span><?php endif; ?>
            </div>
        </div>
        <div class="bank-reconciliation-skeleton-kpis" aria-hidden="true">
            <?php for ($i = 0; $i < 4; $i++): ?>
            <div class="bank-reconciliation-skeleton-kpi">
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-kpi-label"></span>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-kpi-icon"></span>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-kpi-value"></span>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-kpi-copy"></span>
            </div>
            <?php endfor; ?>
        </div>
        <div class="bank-reconciliation-skeleton-panel" aria-hidden="true">
            <div class="bank-reconciliation-skeleton-panel-head">
                <div class="bank-reconciliation-skeleton-panel-copy">
                    <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-panel-title"></span>
                    <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-panel-subtitle"></span>
                </div>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-search"></span>
            </div>
            <div class="bank-reconciliation-skeleton-filters">
                <?php for ($i = 0; $i < 4; $i++): ?>
                <span class="bank-reconciliation-skeleton-block bank-reconciliation-skeleton-filter"></span>
                <?php endfor; ?>
            </div>
            <div class="bank-reconciliation-skeleton-table">
                <div class="bank-reconciliation-skeleton-table-row bank-reconciliation-skeleton-table-head">
                    <?php for ($i = 0; $i < 11; $i++): ?><span class="bank-reconciliation-skeleton-block"></span><?php endfor; ?>
                </div>
                <?php for ($row = 0; $row < 5; $row++): ?>
                <div class="bank-reconciliation-skeleton-table-row">
                    <?php for ($i = 0; $i < 11; $i++): ?><span class="bank-reconciliation-skeleton-block"></span><?php endfor; ?>
                </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>
    <div class="bank-reconciliation-page-content" id="bankReconciliationPageContent" hidden>
    <?php
    require_once __DIR__ . '/views/layout/page_header.php';
    ob_start();
    ?>
    <div class="bank-reconciliation-header-tools">
        <button type="button" class="btn btn-outline-secondary rounded-pill shadow-2xs btn-sm bank-header-refresh" id="btnRefreshScrollBatches">
            <i class="fas fa-sync-alt" aria-hidden="true"></i><span>Refresh</span>
        </button>
        <?php if ($canUpload): ?>
        <div class="dropdown">
            <button type="button" class="btn btn-primary rounded-pill px-3 dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-plus me-1" aria-hidden="true"></i>Add Transactions
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 p-2 bank-add-transaction-menu">
                <li><button type="button" class="dropdown-item rounded-2 py-2" data-bs-toggle="modal" data-bs-target="#manualBankTransactionModal"><i class="fas fa-pen-to-square text-primary me-2"></i>Manual Entry</button></li>
                <li><button type="button" class="dropdown-item rounded-2 py-2" data-bs-toggle="modal" data-bs-target="#pasteBankTransactionsModal"><i class="fas fa-table-cells text-success me-2"></i>Paste from Excel</button></li>
                <li><button type="button" class="dropdown-item rounded-2 py-2" data-bs-toggle="modal" data-bs-target="#uploadBankScrollModal"><i class="fas fa-file-arrow-up text-info me-2"></i>Upload CSV</button></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <?php
    $headerActions = ob_get_clean();
    renderPageHeader([
        'icon' => 'fas fa-building-columns',
        'title' => 'Bank reconciliation',
        'subtitle' => 'Import statements, check invoice matches and post verified payments.',
        'actions' => $headerActions,
    ]);
    ?>
    <?php require __DIR__ . '/views/fees/tab_bank_scroll.php'; ?>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
window.BANK_RECONCILIATION_ENDPOINT = 'bank_reconciliation.php?ajax=1';
window.currentCsrfToken = <?= json_encode((string)$_SESSION['csrf_token']) ?>;
window.BANK_RECONCILIATION_PERMISSIONS = <?= json_encode(['actor' => $userId, 'approve' => $canApprove, 'upload' => $canUpload, 'post' => $canPost, 'refund' => $canRefund, 'reject' => $canReject, 'reverse' => $canReverse, 'resolve' => $canResolve, 'export' => $canExport]) ?>;
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.') ?>;
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/bank_scroll.js?v=<?= htmlspecialchars($bankScrollJsVersion, ENT_QUOTES, 'UTF-8') ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
