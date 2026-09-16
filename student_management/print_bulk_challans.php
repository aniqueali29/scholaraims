<?php
/**
 * ScholarAIMS - Bulk Fee Voucher & Bank Challan Print Controller
 * Thin controller managing authentication, authorization, token validation, FeeService delegation, and layout rendering.
 */

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/FeeService.php');

$institution = requireInstitutionApproval($conn);

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
$user_role = $_SESSION['role'] ?? '';
$isStudentRole = ($user_role === 'student');

$can_manage_finance = $isStudentRole || checkPermission('finance') || checkPermission('fee_invoices') || in_array($user_role, ['admin', 'institution_admin', 'accountant'], true);
if (!$can_manage_finance) {
    http_response_code(403);
    exit("Access Denied: Permission 'finance' or 'fee_invoices' required.");
}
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

if (empty($tokens)) die("Invalid tokens provided.");

$institution_id = (int)$institution['id'];
$student_id = $isStudentRole ? (getStudentIdForSession($conn) ?? (int)($_SESSION['student_id'] ?? 0)) : null;
$invoices = FeeService::getBulkVoucherData($conn, $institution_id, $tokens, $institution, $student_id, $isStudentRole);

if (empty($invoices)) die("No valid invoices found for the provided tokens.");

$copies = FeeService::parseChallanCopies($invoices[0]['challan_copy_labels'] ?? null);
$cleanBulkVoucherPath = rtrim(getAppBaseUrl(), '/') . '/bank-vouchers/' . count($invoices) . '-items';
$portalBaseUrl = getAppBaseUrl() . 'student_management/';

include(__DIR__ . '/views/fees/bulk_challans_print_layout.php');
