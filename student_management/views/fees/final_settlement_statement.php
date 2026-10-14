<?php
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : ($institution['currency_symbol'] ?? 'Rs.');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($documentTitle ?? 'Final Settlement Account Statements') ?></title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#eef2f7;color:#172033;font:12px Arial,sans-serif}.toolbar{position:sticky;top:0;padding:10px;text-align:center;background:#fff;border-bottom:1px solid #ccd5e1}.toolbar button{padding:8px 18px;border:0;border-radius:6px;background:#1268e8;color:#fff;font-weight:700;cursor:pointer}.sheet{width:210mm;min-height:297mm;margin:10px auto;padding:12mm;background:#fff;page-break-after:always}.sheet:last-child{page-break-after:auto}h1{margin:0;font-size:20px}.sub{color:#526078;margin:4px 0 12px}.student{display:flex;justify-content:space-between;border:1px solid #cbd5e1;padding:8px;margin-bottom:10px}.notice{padding:7px;background:#fff7dc;border:1px solid #ead27b;margin-bottom:10px;font-weight:700}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:6px;text-align:left;vertical-align:top}th{background:#edf3fb;font-size:10px;text-transform:uppercase}.num{text-align:right;white-space:nowrap}.new{background:#eaf8ef}.badge{display:inline-block;padding:2px 5px;border-radius:10px;background:#168b4b;color:#fff;font-size:9px}.totals{width:48%;margin:12px 0 0 auto}.totals td:first-child{font-weight:700}.grand{font-size:14px;font-weight:700;background:#e8f1ff}.foot{margin-top:12px;color:#5d687a;font-size:10px}@media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;padding:10mm;width:auto;min-height:auto}@page{size:A4 portrait;margin:0}}
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
<?php foreach ($statements as $statement): ?>
<section class="sheet">
    <h1><?= $e($institution['institution_name'] ?? 'Institution') ?></h1>
    <div class="sub">Final Settlement Account Statement</div>
    <div class="notice">Account summary only — this statement does not replace, merge, cancel, or alter any original challan.</div>
    <div class="student">
        <div><strong><?= $e($statement['student_name']) ?></strong><br>Roll No: <?= $e($statement['roll_no'] ?: 'N/A') ?></div>
        <div>Class: <?= $e($statement['class_name'] ?: 'N/A') ?><br>Session: <?= $e($statement['session_name'] ?: 'N/A') ?></div>
        <div>Printed: <?= $e(formatDisplayDateTime('now')) ?></div>
    </div>
    <table>
        <thead><tr><th>Voucher / Ref</th><th>Title</th><th>Due date</th><th class="num">Original</th><th class="num">Paid</th><th class="num">Open</th></tr></thead>
        <tbody>
        <?php foreach ($statement['invoices'] as $invoice): ?>
            <tr class="<?= !empty($invoice['is_new_settlement']) ? 'new' : '' ?>">
                <td><?= $e($invoice['consumer_number'] ?: ('#' . $invoice['invoice_id'])) ?><?php if (!empty($invoice['is_new_settlement'])): ?><br><span class="badge">NEW SETTLEMENT</span><?php endif; ?></td>
                <td><?= $e(formatDisplayPeriodText($invoice['title'] ?? '')) ?></td>
                <td><?= $e(formatDisplayDate($invoice['due_date'] ?? null, 'N/A')) ?></td>
                <td class="num"><?= $e($currency) ?> <?= number_format((float)$invoice['total_amount'], 2) ?></td>
                <td class="num"><?= $e($currency) ?> <?= number_format((float)$invoice['paid_amount'], 2) ?></td>
                <td class="num"><?= $e($currency) ?> <?= number_format((float)$invoice['open_amount'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Existing open challans</td><td class="num"><?= $e($currency) ?> <?= number_format((float)$statement['existing_open_total'], 2) ?></td></tr>
        <tr><td>New settlement charge</td><td class="num"><?= $e($currency) ?> <?= number_format((float)$statement['new_settlement_total'], 2) ?></td></tr>
        <tr class="grand"><td>Total account outstanding</td><td class="num"><?= $e($currency) ?> <?= number_format((float)$statement['account_outstanding_total'], 2) ?></td></tr>
    </table>
    <div class="foot">Pay against the individual voucher references above. Historical payments and invoice references remain authoritative.</div>
</section>
<?php endforeach; ?>
</body>
</html>
