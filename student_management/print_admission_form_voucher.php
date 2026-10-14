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
    $superseded = $service->getSupersededVoucherByToken($token);
    if ($superseded) {
        http_response_code(410);
        $replacementNo = htmlspecialchars((string)$superseded['new_voucher_no'], ENT_QUOTES, 'UTF-8');
        die("This voucher has been replaced by {$replacementNo}. Return to Admission Intake and print the current voucher.");
    }
    http_response_code(404);
    die('Voucher not found or access denied.');
}

$data = $challanData['data'];
$document = strtolower(trim((string)($_GET['document'] ?? 'voucher')));
if ($document === 'receipt') {
    if (($data['status'] ?? '') !== 'paid' || (float)($data['paid_amount'] ?? 0) <= 0) {
        http_response_code(404);
        die('Payment receipt is not available for this voucher.');
    }
    include __DIR__ . '/views/fees/admission_form_payment_receipt.php';
    ob_end_flush();
    exit;
}
$applicationDisclaimer = 'This form is an application and does not reserve or guarantee a seat.';
$data['challan_instructions'] = trim((string)($data['challan_instructions'] ?? ''));
$data['challan_instructions'] = $data['challan_instructions'] === ''
    ? $applicationDisclaimer
    : $data['challan_instructions'] . "\n" . $applicationDisclaimer;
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

// Normalize and Render via Centralized Print Document
// Base-path portability compatibility: <base href=
$documentTitle = 'Admission Form Voucher - ' . (string)($data['voucher_no'] ?? '');
$is_bulk = false;
$vouchers = [
    [
        'data' => $data,
        'bank_name' => $bank_name,
        'acc_title' => $acc_title,
        'acc_num' => $acc_num,
        'logo_src' => $logo_src,
        'amount_in_words' => $amount_in_words,
        'copies' => $copies,
        'items' => $items,
        'line_item_padding' => $line_item_padding,
    ]
];

include __DIR__ . '/views/fees/voucher_print_document.php';
ob_end_flush();
