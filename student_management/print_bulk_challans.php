<?php
/**
 * ScholarAIMS - Bulk Fee Voucher & Bank Challan Print Controller
 * Thin controller managing authentication, authorization, token validation, FeeService delegation, and layout rendering.
 */

$isPublicTokenGet = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && isset($_GET['tokens']);
if ($isPublicTokenGet) {
    // Token print links are intentionally public. Avoid the authenticated PHP
    // session lock so another long-running portal request cannot block printing.
    define('SCHOLARAIMS_STATELESS_PUBLIC_REQUEST', true);
} else {
    require_once __DIR__ . '/../includes/session_config.php';
}
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    http_response_code(405);
    exit("Method not allowed.");
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
    http_response_code(403);
    exit("Access Denied: Invalid security token.");
}

$postedTokens = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['tokens'] ?? []) : ($_GET['tokens'] ?? []);
if (!is_array($postedTokens)) {
    $postedTokens = explode(',', (string)$postedTokens);
}
$tokens = array_values(array_filter(array_map('trim', $postedTokens), function($t) {
    return strlen($t) >= 32 && strlen($t) <= 64 && preg_match('/^[a-f0-9]{32,64}$/i', $t);
}));

if (empty($tokens)) {
    http_response_code(400);
    die("Invalid tokens provided.");
}

$isPublicTokenView = $isPublicTokenGet;
if ($isPublicTokenView) {
    $firstToken = $tokens[0];
    $institution = FeePrintService::resolvePublicInvoiceInstitution($conn, $firstToken);
    if (!$institution) {
        http_response_code(404);
        die("Invoice not found or institution unavailable.");
    }
    if (!defined('INST_CURRENCY_SYMBOL')) {
        define('INST_CURRENCY_SYMBOL', !empty($institution['currency_symbol']) ? $institution['currency_symbol'] : 'Rs.');
    }
    if (!defined('INST_CURRENCY_CODE')) {
        define('INST_CURRENCY_CODE', !empty($institution['currency_code']) ? $institution['currency_code'] : 'PKR');
    }
    if (!defined('INST_CURRENCY_NAME')) {
        define('INST_CURRENCY_NAME', !empty($institution['currency_name']) ? $institution['currency_name'] : 'Rupees');
    }
    $GLOBALS['institution'] = $institution;
} else {
    $institution = requireInstitutionApproval($conn);
}

if (!$isPublicTokenView) {
    requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
}

$user_role = $_SESSION['role'] ?? '';
$isStudentRole = ($user_role === 'student');

if (!$isPublicTokenView) {
    $can_manage_finance = $isStudentRole || checkPermission('fee_invoice_view');
    if (!$can_manage_finance) {
        http_response_code(403);
        exit("Access Denied: Permission 'fee_invoice_view' required.");
    }
}

$institution_id = (int)$institution['id'];
$student_id = $isStudentRole ? (getStudentIdForSession($conn) ?? (int)($_SESSION['student_id'] ?? 0)) : null;
$invoices = FeeService::getBulkVoucherData($conn, $institution_id, $tokens, $institution, $student_id, $isStudentRole);

if (empty($invoices)) die("No valid invoices found for the provided tokens.");

$copies = FeeService::parseChallanCopies($invoices[0]['challan_copy_labels'] ?? null);
$cleanBulkVoucherPath = rtrim(getAppBaseUrl(), '/') . '/bank-vouchers/' . count($invoices) . '-items';
$portalBaseUrl = getAppBaseUrl() . 'student_management/';

// Normalize and Render via Centralized Print Document
$is_bulk = true;
$documentTitle = 'Bulk Print Challans (' . count($invoices) . ')';
$vouchers = [];
foreach ($invoices as $invRow) {
    $vouchers[] = [
        'data' => $invRow,
        'bank_name' => $invRow['bank_name'] ?? 'Any Scheduled Bank',
        'acc_title' => $invRow['account_title'] ?? ($institution['institution_name'] ?? ''),
        'acc_num' => $invRow['acc_num'] ?? '-------------------',
        'logo_src' => $invRow['resolved_logo_src'] ?? ($invRow['logo_path'] ?? ''),
        'amount_in_words' => $invRow['amount_in_words'] ?? '',
        'copies' => $copies,
        'items' => $invRow['items'] ?? [],
        'line_item_padding' => max(1, (int)($invRow['challan_line_padding'] ?? 5)),
        'token' => $invRow['token'] ?? (count($tokens) === 1 ? $tokens[0] : '')
    ];
}

include __DIR__ . '/views/fees/voucher_print_document.php';
