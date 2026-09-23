<?php
/**
 * ScholarAIMS - Bank Challan / Fee Slip Printout Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 582-line monolith into Service-Layer Architecture.
 */

ob_start();
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';

// 1. Resolve & Validate Secure Token
$token = '';
$invoiceId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die("Invalid security token.");
    }
    $token = trim($_POST['token'] ?? '');
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = trim($_GET['token'] ?? '');
    $invoiceId = (int)($_GET['invoice_id'] ?? 0);
} else {
    http_response_code(405);
    die("Invalid request method.");
}

if ($token !== '' && (strlen($token) < 32 || !preg_match('/^[a-f0-9]{32,64}$/i', $token))) {
    http_response_code(400);
    die("Invalid or Missing Secure Token");
}
if ($token === '' && $invoiceId <= 0) {
    http_response_code(400);
    die("Invalid or Missing Secure Token");
}

$isPublicTokenView = $_SERVER['REQUEST_METHOD'] === 'GET' && $token !== '' && !isLoggedIn();

if ($isPublicTokenView) {
    $institution = FeePrintService::resolvePublicInvoiceInstitution($conn, $token);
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
$institution_id = (int)$institution['id'];

// 2. Validate Login & Role Permissions unless this is an emailed token link.
if (!$isPublicTokenView) {
    requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
}

$user_role = $_SESSION['role'] ?? '';
$isStudentRole = ($user_role === 'student');

if (!$isPublicTokenView) {
    $can_manage_finance = $isStudentRole || checkPermission('finance') || checkPermission('fee_invoices') || in_array($user_role, ['admin', 'institution_admin', 'accountant'], true);
    if (!$can_manage_finance) {
        http_response_code(403);
        die("Access Denied: Permission 'finance' or 'fee_invoices' required.");
    }
}

// 3. Delegate Data Assembly & Auto-Penalty Engine to FeeService
$active_session_id = (int)($institution['active_session_id'] ?? getEffectiveSessionId($conn, $institution_id));
$instTz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$feeService = new FeeService($conn, $institution_id, $active_session_id, $instTz);

$student_id = null;
if ($isStudentRole) {
    $student_id = getStudentIdForSession($conn) ?? (int)($_SESSION['student_id'] ?? 0);
}

if ($token === '' && $invoiceId > 0) {
    if ($isStudentRole) {
        $tokenStmt = $conn->prepare("SELECT token FROM fee_invoices WHERE id = ? AND institution_id = ? AND student_id = ?");
        $tokenStmt->bind_param("iii", $invoiceId, $institution_id, $student_id);
    } else {
        $tokenStmt = $conn->prepare("SELECT token FROM fee_invoices WHERE id = ? AND institution_id = ?");
        $tokenStmt->bind_param("ii", $invoiceId, $institution_id);
    }
    $tokenStmt->execute();
    $token = (string)($tokenStmt->get_result()->fetch_assoc()['token'] ?? '');
    $tokenStmt->close();
    if ($token === '' || strlen($token) < 32 || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
        http_response_code(404);
        die("Invoice not found or access denied.");
    }
}

$challanData = $feeService->getPrintChallanData($token, $student_id, $isStudentRole, $institution);

if (!$challanData) {
    http_response_code(404);
    die("Invoice not found or access denied.");
}

$data            = $challanData['data'];
$bank_name       = $challanData['bank_name'];
$acc_title       = $challanData['acc_title'];
$acc_num         = $challanData['acc_num'];
$logo_src        = $challanData['logo_src'];
$amount_in_words = $challanData['amount_in_words'];
$copies          = $challanData['copies'];
$items           = $challanData['items'] ?? [];
$line_item_padding = (int)($challanData['line_item_padding'] ?? 5);

$portalBaseUrl   = getAppBaseUrl() . 'student_management/';
$printChallanJsVersion = (int)@filemtime(__DIR__ . '/assets/js/print_challan.js');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bank Voucher - <?php echo (int)$data['invoice_id']; ?></title>
    <meta name="challan-invoice-id" content="<?php echo (int)$data['invoice_id']; ?>">
    <base href="<?php echo htmlspecialchars($portalBaseUrl); ?>">
    <?php include __DIR__ . '/../includes/favicons.php'; ?>
    <link rel="stylesheet" href="assets/css/print_challan.css?v=<?php echo (int)@filemtime(__DIR__ . '/assets/css/print_challan.css'); ?>">
    <style nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
        @media print {
            body.single-challan-print .page-container {
                page-break-after: auto !important;
                break-after: auto !important;
            }
        }
    </style>
</head>
<body class="single-challan-print">
    <?php include(__DIR__ . '/views/fees/print_challan_template.php'); ?>
    <script src="assets/js/print_challan.js?v=<?php echo $printChallanJsVersion; ?>" nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>"></script>
</body>
</html>
