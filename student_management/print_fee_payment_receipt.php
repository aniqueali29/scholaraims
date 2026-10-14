<?php
ob_start();
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/FeeService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');
$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$paymentId = (int)($_GET['payment_id'] ?? 0);
$isStudent = strtolower((string)($_SESSION['role'] ?? '')) === 'student';
if (!$isStudent && !checkPermission('fee_invoice_view') && !checkPermission('fee_payment_collect') && !checkPermission('fee_reports')) {
    http_response_code(403);
    die('Access Denied.');
}

$studentId = $isStudent ? (getStudentIdForSession($conn) ?? (int)($_SESSION['student_id'] ?? 0)) : null;
$sessionId = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$receipt = (new FeeService($conn, $institutionId, $sessionId, $tz))->getPaymentReceipt($paymentId, $studentId);
if (!$receipt) {
    http_response_code(404);
    die('Payment receipt not found or access denied.');
}

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$method = ucwords(str_replace('_', ' ', (string)$receipt['payment_method']));
$logo = '';
foreach (['logo_small_path', 'logo_path'] as $key) {
    $path = ltrim(str_replace('\\', '/', trim((string)($institution[$key] ?? ''))), '/');
    if ($path !== '') { $logo = getAppBaseUrl() . $path; break; }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payment Receipt #<?= (int)$receipt['receipt_id'] ?></title>
<style nonce="<?= CSP_NONCE ?>">
body{font-family:Arial,sans-serif;background:#eef3fb;color:#14213d;margin:0;padding:28px}.receipt{max-width:760px;margin:auto;background:#fff;border:1px solid #d9e2f0;border-radius:16px;padding:30px;box-shadow:0 12px 35px rgba(20,33,61,.1)}.head{display:flex;align-items:center;justify-content:space-between;border-bottom:2px solid #1e66f5;padding-bottom:18px;margin-bottom:22px}.brand{display:flex;align-items:center;gap:14px}.brand img{width:58px;height:58px;object-fit:contain}.brand h1{font-size:21px;margin:0}.muted{color:#64748b;font-size:13px}.receipt-meta{margin-top:12px}.number{text-align:right;font-weight:700}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px 28px}.field{border-bottom:1px solid #e5eaf2;padding:9px 0}.label{display:block;color:#64748b;font-size:11px;text-transform:uppercase;font-weight:700;margin-bottom:5px}.value{font-weight:600}.amount{margin:24px 0;background:#eaf2ff;border:1px solid #bdd2ff;border-radius:12px;padding:18px;text-align:center;font-size:26px;font-weight:800;color:#0b57d0}.remarks{margin-top:18px;border:1px solid #d9e2f0;border-radius:10px;padding:14px;white-space:pre-wrap}.signatures{display:grid;grid-template-columns:1fr 1fr;gap:60px;margin-top:58px;text-align:center;font-size:12px}.sig{border-top:1px solid #334155;padding-top:8px}.actions{text-align:center;margin-top:24px}.actions button{border:0;border-radius:24px;padding:10px 24px;background:#1e66f5;color:#fff;font-weight:700;cursor:pointer}@media print{body{background:#fff;padding:0}.receipt{box-shadow:none;border:0;max-width:none}.actions{display:none}}@media(max-width:620px){body{padding:10px}.receipt{padding:20px}.grid{grid-template-columns:1fr}.head{align-items:flex-start}.brand h1{font-size:17px}}
</style></head><body><main class="receipt">
<div class="head"><div class="brand"><?php if ($logo !== ''): ?><img src="<?= $h($logo) ?>" alt="Institution logo"><?php endif; ?><div><h1><?= $h($institution['institution_name'] ?? 'ScholarAIMS') ?></h1><div class="muted">Official Fee Payment Receipt</div></div></div><div class="number">Receipt #<?= (int)$receipt['receipt_id'] ?><div class="muted"><?= $h(formatDisplayDateTime($receipt['recorded_at'] ?? null)) ?></div></div></div>
<div class="grid">
<div class="field"><span class="label">Student</span><span class="value"><?= $h($receipt['student_name']) ?></span></div>
<div class="field"><span class="label">Roll Number</span><span class="value"><?= $h($receipt['roll_no']) ?></span></div>
<div class="field"><span class="label">Program / Class</span><span class="value"><?= $h(trim(($receipt['program_name'] ?? '') . ' / ' . ($receipt['class_name'] ?? ''))) ?></span></div>
<div class="field"><span class="label">Session / Shift</span><span class="value"><?= $h(trim(($receipt['session_name'] ?? '') . ' / ' . ($receipt['shift'] ?? ''))) ?></span></div>
<div class="field"><span class="label">Invoice</span><span class="value"><?= $h(formatDisplayPeriodText($receipt['invoice_title'] ?? '')) ?> (#<?= (int)$receipt['invoice_id'] ?>)</span></div>
<div class="field"><span class="label">Challan / Consumer #</span><span class="value"><?= $h($receipt['consumer_number'] ?: 'N/A') ?></span></div>
<div class="field"><span class="label">Payment Source</span><span class="value"><?= $h($receipt['payment_source']) ?></span></div>
<div class="field"><span class="label">Method / Date</span><span class="value"><?= $h($method) ?> / <?= $h(formatDisplayDate($receipt['payment_date'] ?? null)) ?></span></div>
</div>
<div class="amount"><?= $h($currency) ?> <?= number_format((float)$receipt['amount'], 2) ?></div>
<div class="remarks"><span class="label">Payment Remarks</span><?= $h($receipt['payment_notes'] ?: 'No remarks recorded.') ?></div>
<div class="muted receipt-meta">Recorded by <?= $h($receipt['cashier_name']) ?><?= !empty($receipt['transaction_ref']) ? ' · Transaction ref: ' . $h($receipt['transaction_ref']) : '' ?></div>
<div class="signatures"><div class="sig">Cashier / Operator</div><div class="sig">Authorized Officer</div></div>
<div class="actions"><button type="button" id="printReceiptButton">Print Receipt</button></div>
</main><script nonce="<?= CSP_NONCE ?>">document.getElementById('printReceiptButton').addEventListener('click',()=>window.print());</script></body></html>
