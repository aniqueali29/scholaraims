<?php
/**
 * ScholarAIMS - Bulk Fee Voucher & Bank Challan Print Controller
 * Thin controller managing authentication, authorization, token validation, FeeService delegation, and layout rendering.
 */

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/FeeService.php');

$institution = requireInstitutionApproval($conn);

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit("Access Denied");
}
if (($_SESSION['role'] ?? '') !== 'student' && !checkPermission('finance')) {
    http_response_code(403);
    exit("Access Denied: Permission 'finance' required.");
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}
if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Access Denied: Invalid security token.");
}

$postedTokens = $_POST['tokens'] ?? [];
if (!is_array($postedTokens)) {
    $postedTokens = explode(',', (string)$postedTokens);
}
$tokens = array_values(array_filter(array_map('trim', $postedTokens), function($t) {
    return preg_match('/^[a-zA-Z0-9_\-]+$/', $t);
}));

if (empty($tokens)) die("Invalid tokens provided.");

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$invoices = FeeService::getBulkVoucherData($conn, $institution_id, $tokens, $institution);

if (empty($invoices)) die("No valid invoices found for the provided tokens.");

$copies = ['Bank Copy', 'Office Copy', 'Student/Cust File Copy', 'Student/Customer Copy'];
$cleanBulkVoucherPath = rtrim(str_replace('/student_management', '', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/') . '/bank-vouchers/' . count($invoices) . '-items';

include(__DIR__ . '/views/fees/bulk_challans_print_layout.php');
