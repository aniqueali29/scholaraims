<?php
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/EmergencyReceiptService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
$institution = requireInstitutionApproval($conn);
if (!isModuleEnabled('finance', $institution) || !checkPermission('emergency_receipt_issue')) {
    http_response_code(403);
    exit('Access denied.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the controlled Print action from Emergency Receipts.');
}
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    exit('Invalid or expired security token.');
}
try {
    $tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Throwable) {
    $tz = new DateTimeZone('Asia/Karachi');
}
$service = new EmergencyReceiptService(
    $conn,
    (int)$institution['id'],
    !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null,
    (int)($_SESSION['user_id'] ?? 0),
    $tz
);
$batchId = (int)($_POST['batch_id'] ?? 0);
$claim = $service->authorizeBatchPrint($batchId);
if (($claim['status'] ?? '') !== 'success') {
    http_response_code(409);
    exit(htmlspecialchars((string)($claim['message'] ?? 'This batch cannot be printed.'), ENT_QUOTES, 'UTF-8'));
}
$batch = $service->batchForPrint($batchId);
if (!$batch) {
    http_response_code(404);
    exit('Batch not found.');
}
if (empty($batch['receipts'])) {
    http_response_code(409);
    exit('No available vouchers remain in this batch. Reconciled, lost, and void vouchers cannot be reprinted.');
}

$bank_name = (string)(!empty($institution['bank_name']) ? $institution['bank_name'] : 'Any Scheduled Bank');
$acc_num = (string)(!empty($institution['account_number']) ? $institution['account_number'] : '-------------------');
$acc_title = (string)(!empty($institution['account_title']) ? $institution['account_title'] : ($institution['institution_name'] ?? ''));
$logo_src = trim((string)(!empty($institution['voucher_logo_url']) ? $institution['voucher_logo_url'] : ($institution['logo_path'] ?? '')));
if ($logo_src !== '' && !str_starts_with($logo_src, 'http')) {
    $logo_src = rtrim(getAppBaseUrl(), '/') . '/' . ltrim($logo_src, '/');
}
$copies = FeePrintService::parseChallanCopies($institution['challan_copy_labels'] ?? '');
$vouchers = [];
foreach ($batch['receipts'] as $receipt) {
    $vouchers[] = [
        'data' => [
            'is_emergency_blank' => true,
            'voucher_no' => $receipt['receipt_code'],
            'verification_code' => $receipt['verification_code'],
            'batch_code' => $batch['batch_code'],
            'inst_name' => $institution['institution_name'] ?? 'SCHOLARAIMS',
            'session_name' => $batch['session_name'] ?? 'Unassigned session',
        ],
        'bank_name' => $bank_name,
        'acc_title' => $acc_title,
        'acc_num' => $acc_num,
        'logo_src' => $logo_src,
        'copies' => $copies,
        'items' => [],
    ];
}

$documentTitle = 'Emergency Blank Vouchers - ' . $batch['batch_code'];
$portalBaseUrl = getAppBaseUrl() . 'student_management/';
$is_bulk = true;
include __DIR__ . '/views/fees/voucher_print_document.php';
