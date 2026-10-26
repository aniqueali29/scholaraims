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
$paymentIds = [];
if (!empty($_GET['payment_ids']) && preg_match('/^\d+(?:,\d+)*$/', (string)$_GET['payment_ids'])) {
    $paymentIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$_GET['payment_ids'])))));
}
if (!$paymentIds) $paymentIds = [(int)($_GET['payment_id'] ?? 0)];
if (count($paymentIds) > 50) { http_response_code(400); die('Too many payment records requested.'); }
$isStudent = strtolower((string)($_SESSION['role'] ?? '')) === 'student';
if (!$isStudent && !checkPermission('fee_invoice_view') && !checkPermission('fee_payment_collect') && !checkPermission('fee_reports')) {
    http_response_code(403);
    die('Access Denied.');
}

$studentId = $isStudent ? (getStudentIdForSession($conn) ?? (int)($_SESSION['student_id'] ?? 0)) : null;
$sessionId = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$feeService = new FeeService($conn, $institutionId, $sessionId, $tz);
$receipts = [];
foreach ($paymentIds as $paymentId) {
    $row = $feeService->getPaymentReceipt($paymentId, $studentId);
    if (!$row) { http_response_code(404); die('Payment receipt not found or access denied.'); }
    $receipts[] = $row;
}
$receipt = $receipts[0];
$isCombined = count($receipts) > 1;
if ($isCombined) {
    $scope = [(int)$receipt['student_id'], (string)$receipt['payment_date'], (string)$receipt['payment_method']];
    $collectionRef = preg_replace('/-A\d+$/', '', (string)$receipt['transaction_ref']);
    if (!preg_match('/^F-\d{5,}$/', $collectionRef)) { http_response_code(400); die('Combined receipts are available only for one emergency-voucher collection.'); }
    foreach ($receipts as $row) {
        $rowRef = preg_replace('/-A\d+$/', '', (string)$row['transaction_ref']);
        if ([(int)$row['student_id'], (string)$row['payment_date'], (string)$row['payment_method']] !== $scope || $rowRef !== $collectionRef) {
            http_response_code(400); die('These payments do not belong to one collection.');
        }
    }
    $receipt['amount'] = array_sum(array_map(static fn($row)=>(float)$row['amount'],$receipts));
}

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$currencyName = defined('INST_CURRENCY_NAME') ? INST_CURRENCY_NAME : 'Rupees';
$method = ucwords(str_replace('_', ' ', (string)$receipt['payment_method']));
$receiptCode = $isCombined
    ? 'COLL-' . str_pad((string)(int)$receipt['receipt_id'], 6, '0', STR_PAD_LEFT)
    : 'RCPT-' . str_pad((string)(int)$receipt['receipt_id'], 6, '0', STR_PAD_LEFT);
$amountWords = FeeService::numberToWords((float)$receipt['amount'], $currencyName);
$institutionContact = array_values(array_filter([
    trim((string)($institution['address'] ?? '')),
    trim((string)($institution['phone'] ?? '')),
    trim((string)($institution['email'] ?? '')),
]));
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
:root{--ink:#172033;--muted:#64748b;--line:#dbe3ee;--soft:#f4f7fb;--brand:#0b57d0;--success:#087f5b}
*{box-sizing:border-box}
body{margin:0;padding:32px;background:#edf2f8;color:var(--ink);font-family:Arial,"Helvetica Neue",sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.receipt{width:100%;max-width:820px;min-height:1040px;margin:0 auto;background:#fff;border:1px solid #d8e1ec;box-shadow:0 18px 50px rgba(15,23,42,.12)}
.accent{height:7px;background:var(--brand)}
.sheet{padding:36px 42px 30px}
.head{display:flex;align-items:flex-start;justify-content:space-between;gap:30px;padding-bottom:24px;border-bottom:1px solid var(--line)}
.brand{display:flex;align-items:center;gap:16px;min-width:0}
.brand img{width:70px;height:70px;object-fit:contain;flex:0 0 auto}
.brand h1{margin:0 0 6px;font-size:22px;line-height:1.2;letter-spacing:-.2px}
.contact{max-width:470px;color:var(--muted);font-size:11px;line-height:1.55}
.document{text-align:right;flex:0 0 auto}
.document-type{margin-bottom:8px;color:var(--brand);font-size:11px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase}
.receipt-number{font-size:19px;font-weight:800;letter-spacing:.3px}
.status{display:inline-block;margin-top:10px;padding:6px 10px;border:1px solid #b7e4d4;border-radius:999px;background:#ecfdf5;color:var(--success);font-size:10px;font-weight:800;letter-spacing:.8px;text-transform:uppercase}
.meta-strip{display:grid;grid-template-columns:repeat(3,1fr);margin:22px 0;border:1px solid var(--line);background:var(--soft)}
.meta-item{padding:13px 16px;border-right:1px solid var(--line)}
.meta-item:last-child{border-right:0}
.label{display:block;margin-bottom:5px;color:var(--muted);font-size:9px;font-weight:800;letter-spacing:.8px;text-transform:uppercase}
.value{font-size:13px;font-weight:700;line-height:1.35}
.section{margin-top:22px}
.section-title{margin:0 0 10px;color:#334155;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase}
.details{display:grid;grid-template-columns:1fr 1fr;border-top:1px solid var(--line);border-left:1px solid var(--line)}
.field{min-height:68px;padding:13px 15px;border-right:1px solid var(--line);border-bottom:1px solid var(--line)}
.field-wide{grid-column:1/-1}
.amount-panel{display:grid;grid-template-columns:1.4fr .9fr;align-items:stretch;margin-top:22px;border:1px solid #bcd0ed}
.amount-copy{padding:18px 20px;background:#f5f9ff}
.amount-copy p{margin:0;color:#475569;font-size:12px;line-height:1.55}
.amount-total{display:flex;flex-direction:column;justify-content:center;padding:18px 20px;background:var(--brand);color:#fff;text-align:right}
.amount-total .label{color:#dbeafe}
.amount-total strong{font-size:27px;line-height:1.15}
.remarks{min-height:70px;padding:14px 16px;border:1px solid var(--line);color:#334155;font-size:12px;line-height:1.55;white-space:pre-wrap}
.allocations{width:100%;border-collapse:collapse;font-size:12px}.allocations th,.allocations td{padding:10px 12px;border:1px solid var(--line);text-align:left}.allocations th{background:var(--soft);color:#475569;font-size:9px;letter-spacing:.7px;text-transform:uppercase}.allocations td:last-child,.allocations th:last-child{text-align:right}
.audit-line{display:flex;justify-content:space-between;gap:18px;margin-top:14px;padding:11px 14px;background:var(--soft);color:#475569;font-size:11px}
.signatures{display:grid;grid-template-columns:1fr 1fr;gap:90px;margin-top:72px;text-align:center;color:#475569;font-size:10px;font-weight:700;text-transform:uppercase}
.sig{padding-top:9px;border-top:1px solid #64748b}
.footer{margin-top:34px;padding-top:14px;border-top:1px solid var(--line);color:var(--muted);font-size:10px;line-height:1.5;text-align:center}
.actions{text-align:center;margin:22px 0 0}
.actions button{border:0;border-radius:8px;padding:11px 24px;background:var(--brand);color:#fff;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 5px 14px rgba(11,87,208,.22)}
@page{size:A4;margin:12mm}
@media print{
    body{padding:0;background:#fff}
    .receipt{min-height:0;border:0;box-shadow:none;break-inside:avoid;page-break-inside:avoid}
    .sheet{padding:18px 26px 14px}
    .head{padding-bottom:14px}
    .brand img{width:58px;height:58px}
    .meta-strip{margin:14px 0}
    .meta-item{padding:9px 12px}
    .section{margin-top:13px}
    .section-title{margin-bottom:7px}
    .field{min-height:52px;padding:9px 12px}
    .amount-panel{margin-top:14px}
    .amount-copy,.amount-total{padding:12px 14px}
    .amount-total strong{font-size:24px}
    .remarks{min-height:46px;padding:9px 12px}
    .audit-line{margin-top:8px;padding:7px 10px}
    .signatures{margin-top:42px}
    .footer{margin-top:18px;padding-top:9px}
    .actions{display:none}
}
@media(max-width:680px){body{padding:10px}.receipt{min-height:0}.sheet{padding:24px 20px}.head{display:block}.document{margin-top:22px;text-align:left}.meta-strip,.details,.amount-panel{grid-template-columns:1fr}.meta-item{border-right:0;border-bottom:1px solid var(--line)}.meta-item:last-child{border-bottom:0}.field-wide{grid-column:auto}.amount-total{text-align:left}.signatures{gap:30px}.brand img{width:58px;height:58px}.brand h1{font-size:18px}}
</style></head><body><main class="receipt">
<div class="accent"></div><div class="sheet">
<header class="head">
    <div class="brand">
        <?php if ($logo !== ''): ?><img src="<?= $h($logo) ?>" alt="Institution logo"><?php endif; ?>
        <div><h1><?= $h($institution['institution_name'] ?? 'ScholarAIMS') ?></h1><?php if ($institutionContact): ?><div class="contact"><?= $h(implode('  •  ', $institutionContact)) ?></div><?php endif; ?></div>
    </div>
    <div class="document"><div class="document-type">Official Payment Receipt</div><div class="receipt-number"><?= $h($receiptCode) ?></div><div class="status">Payment received</div></div>
</header>

<div class="meta-strip">
    <div class="meta-item"><span class="label">Payment date</span><span class="value"><?= $h(formatDisplayDate($receipt['payment_date'] ?? null)) ?></span></div>
    <div class="meta-item"><span class="label">Recorded at</span><span class="value"><?= $h(formatDisplayDateTime($receipt['recorded_at'] ?? null)) ?></span></div>
    <div class="meta-item"><span class="label">Payment method</span><span class="value"><?= $h($method) ?></span></div>
</div>

<section class="section"><h2 class="section-title">Received from</h2><div class="details">
    <div class="field"><span class="label">Payer / depositor</span><span class="value"><?= $h($receipt['payer_name'] ?: $receipt['student_name']) ?></span></div>
    <div class="field"><span class="label">Relationship</span><span class="value"><?= $h(ucwords(str_replace('_',' ',(string)($receipt['payer_relationship'] ?: 'student')))) ?></span></div>
    <div class="field"><span class="label">Student name</span><span class="value"><?= $h($receipt['student_name']) ?></span></div>
    <div class="field"><span class="label">Father name</span><span class="value"><?= $h($receipt['father_name'] ?: 'N/A') ?></span></div>
    <div class="field"><span class="label">Roll number</span><span class="value"><?= $h($receipt['roll_no']) ?></span></div>
    <div class="field"><span class="label">Program / Class</span><span class="value"><?= $h(trim(($receipt['program_name'] ?? '') . ' / ' . ($receipt['class_name'] ?? ''))) ?></span></div>
    <div class="field field-wide"><span class="label">Academic session / Shift</span><span class="value"><?= $h(trim(($receipt['session_name'] ?? '') . ' / ' . ($receipt['shift'] ?? ''))) ?></span></div>
    <?php if (!empty($receipt['payer_cnic']) || !empty($receipt['payer_phone']) || !empty($receipt['payer_signature_ref'])): ?><div class="field field-wide"><span class="label">Payer identification</span><span class="value"><?= $h(implode(' · ',array_filter([$receipt['payer_cnic'] ?? '',$receipt['payer_phone'] ?? '',$receipt['payer_signature_ref'] ?? '']))) ?></span></div><?php endif; ?>
</div></section>

<section class="section"><h2 class="section-title">Payment details</h2><?php if ($isCombined): ?><table class="allocations"><thead><tr><th>Official voucher</th><th>Fee / invoice</th><th>Receipt</th><th>Amount</th></tr></thead><tbody><?php foreach ($receipts as $allocation): ?><tr><td><?= $h($allocation['consumer_number'] ?: ('#'.(int)$allocation['invoice_id'])) ?></td><td><?= $h(formatDisplayPeriodText($allocation['invoice_title'] ?? '')) ?></td><td>#<?= (int)$allocation['receipt_id'] ?></td><td><?= $h($currency) ?> <?= number_format((float)$allocation['amount'],2) ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><div class="details">
    <div class="field field-wide"><span class="label">Against invoice</span><span class="value"><?= $h(formatDisplayPeriodText($receipt['invoice_title'] ?? '')) ?> &nbsp;·&nbsp; Invoice #<?= (int)$receipt['invoice_id'] ?></span></div>
    <div class="field"><span class="label">Fee category</span><span class="value"><?= $h($receipt['payment_source']) ?></span></div>
    <div class="field"><span class="label">Challan / Consumer number</span><span class="value"><?= $h($receipt['consumer_number'] ?: 'N/A') ?></span></div>
    <div class="field"><span class="label">Transaction reference</span><span class="value"><?= $h($receipt['transaction_ref'] ?: 'Not provided') ?></span></div>
    <div class="field"><span class="label">Received by</span><span class="value"><?= $h($receipt['cashier_name']) ?></span></div>
</div><?php endif; ?></section>

<div class="amount-panel"><div class="amount-copy"><span class="label">Amount in words</span><p><?= $h($amountWords) ?></p></div><div class="amount-total"><span class="label">Amount received</span><strong><?= $h($currency) ?> <?= number_format((float)$receipt['amount'], 2) ?></strong></div></div>

<section class="section"><h2 class="section-title">Remarks</h2><div class="remarks"><?= $h($receipt['payment_notes'] ?: 'No remarks recorded.') ?></div></section>
<div class="audit-line"><span>Receipt reference: <?= $h($receiptCode) ?></span><span>Invoice #<?= (int)$receipt['invoice_id'] ?></span></div>
<div class="signatures"><div class="sig">Cashier / Operator</div><div class="sig">Authorized Officer</div></div>
<footer class="footer">This computer-generated receipt confirms a captured payment in ScholarAIMS. Please retain it for your records.</footer>
<div class="actions"><button type="button" id="printReceiptButton">Print Receipt</button></div>
</div>
</main><script nonce="<?= CSP_NONCE ?>">document.getElementById('printReceiptButton').addEventListener('click',()=>window.print());</script></body></html>
