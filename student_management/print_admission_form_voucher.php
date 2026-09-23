<?php
/**
 * Printable Admission Form Fee Voucher
 */

ob_start();
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
if ($token === '' || strlen($token) < 32 || strlen($token) > 64 || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
    http_response_code(400);
    die('Invalid or missing voucher token.');
}

$isPublicTokenView = $_SERVER['REQUEST_METHOD'] === 'GET' && !isLoggedIn();
if ($isPublicTokenView) {
    $institution = AdmissionFormVoucherService::resolvePublicInstitution($conn, $token);
    if (!$institution) {
        http_response_code(404);
        die('Voucher not found.');
    }
    if (!defined('INST_CURRENCY_SYMBOL')) {
        define('INST_CURRENCY_SYMBOL', !empty($institution['currency_symbol']) ? $institution['currency_symbol'] : 'Rs.');
    }
    if (!defined('INST_CURRENCY_NAME')) {
        define('INST_CURRENCY_NAME', !empty($institution['currency_name']) ? $institution['currency_name'] : 'Rupees');
    }
    $GLOBALS['institution'] = $institution;
} else {
    requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
    $institution = requireInstitutionApproval($conn);
}

$institution_id = (int)$institution['id'];
$instTz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$service = new AdmissionFormVoucherService($conn, $institution_id, (int)($institution['active_session_id'] ?? 0), $instTz);
$challanData = $service->getPrintableByToken($token);

if (!$challanData) {
    http_response_code(404);
    die('Voucher not found or access denied.');
}

$data = $challanData['data'];
if (!empty($data['session_name'])) {
    $institution['active_session'] = $data['session_name'];
}
$bank_name = $challanData['bank_name'];
$acc_title = $challanData['acc_title'];
$acc_num = $challanData['acc_num'];
$logo_src = $challanData['logo_src'];
$amount_in_words = $challanData['amount_in_words'];
$copies = $challanData['copies'];
$items = $challanData['items'] ?? [];
$line_item_padding = (int)($challanData['line_item_padding'] ?? 1);

$portalBaseUrl = getAppBaseUrl() . 'student_management/';
$printChallanJsVersion = (int)@filemtime(__DIR__ . '/assets/js/print_challan.js');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admission Form Voucher - <?php echo htmlspecialchars((string)$data['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></title>
    <base href="<?php echo htmlspecialchars($portalBaseUrl, ENT_QUOTES, 'UTF-8'); ?>">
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
<?php ob_end_flush(); ?>
