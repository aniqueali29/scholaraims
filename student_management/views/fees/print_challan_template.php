<?php
/**
 * ScholarAIMS - Bank Challan: 4-Copy Printable Template Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}

if (!empty($data['is_emergency_blank'])) {
    include __DIR__ . '/emergency_blank_voucher_template.php';
    return;
}

$printPayableAmount = (float)($data['print_payable_amount'] ?? max(0, (float)($data['total_amount'] ?? 0) - (float)($data['paid_amount'] ?? 0)));
$isPaidInvoice = $printPayableAmount <= 0.009;
$containerClasses = 'page-container' . (!empty($is_bulk) ? ' bulk-invoice-page' : '');
$invoiceSuffix = !empty($is_bulk) ? ('_' . (int)($data['invoice_id'] ?? ($voucher_index ?? 0))) : '';
$activeSessionLabel = !empty($data['session_name']) ? $data['session_name'] : ($institution['active_session'] ?? 'Active');
$copyCount = max(1, count($copies));
$itemDiscount = array_sum(array_map(static fn(array $item): float => (float)($item['discount_amount'] ?? 0), $items ?? []));
$discountAmount = max(0, (float)($data['discount_amount'] ?? $itemDiscount));
$discountReason = trim((string)($data['discount_reason'] ?? ''));
$billingModes = array_values(array_filter(array_unique(array_merge(
    [strtolower(trim((string)($data['billing_mode'] ?? '')))],
    array_map(static fn(array $item): string => strtolower(trim((string)($item['assignment_billing_mode'] ?? ''))), $items ?? [])
))));
$billingPeriodKey = strtolower(trim((string)($data['billing_period_key'] ?? '')));
$isInstallmentVoucher = (int)($data['installment_count'] ?? 0) > 1
    || str_starts_with($billingPeriodKey, 'installment')
    || (bool)array_intersect($billingModes, ['installments', 'deferred']);
$showDiscountBreakdown = $discountAmount > 0
    && !$isInstallmentVoucher
    && (bool)array_intersect($billingModes, ['one_time', 'annual']);
$grossAmount = (float)($data['total_amount'] ?? 0) + ($showDiscountBreakdown ? $discountAmount : 0);
$displayVoucherNumber = (string)($data['display_voucher_number'] ?? $data['consumer_number'] ?? $data['voucher_no'] ?? $data['invoice_id']);
$creditSourceReferences = (string)($data['credit_source_references'] ?? $data['emergency_voucher_numbers'] ?? '');
$creditSourceTypes = (string)($data['credit_source_types'] ?? (!empty($data['emergency_voucher_numbers']) ? 'emergency_receipt' : ''));
$isCreditPaid = $creditSourceReferences !== '';
$isEmergencyPaid = $isCreditPaid && $creditSourceTypes === 'emergency_receipt';
$paymentLabel = str_contains($creditSourceTypes, 'bank_suspense') ? 'Bank Student Credit' : ($isEmergencyPaid ? 'Emergency Voucher' : 'Cash at Bank');
$carriedInstallments = $data['carried_installments'] ?? [];
?>
<div class="<?php echo $containerClasses; ?>" style="--voucher-copy-count: <?php echo (int)$copyCount; ?>;">
    <?php foreach ($copies as $copy_name):
        $safe_id = 'fb_' . str_replace([' ', '/'], '_', $copy_name);
        $display_name = strtoupper($copy_name);
        $fallback_id = $safe_id . $invoiceSuffix;
    ?>
    <div class="voucher-column">
        <?php if ($isPaidInvoice): ?>
            <div class="paid-stamp">PAID</div>
        <?php endif; ?>
        <div class="header">
            <div class="copy-label"><?php echo $display_name; ?></div>

            <div class="inst-logo-section">
                <div class="logo-box">
                    <?php if (!empty($logo_src)): ?>
                        <img src="<?php echo htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8'); ?>" class="js-challan-logo" data-fallback-id="<?php echo $fallback_id; ?>" alt="Institution Logo">
                    <?php endif; ?>
                    <div id="<?php echo $fallback_id; ?>" class="fallback-logo<?php echo empty($logo_src) ? '' : ' is-hidden'; ?>">
                        <svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg>
                    </div>
                </div>
                <div class="inst-info">
                    <div class="inst-name"><?php echo htmlspecialchars($data['inst_name'] ?? 'SCHOLARAIMS', ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="inst-sub">Software Generated Payment Challan</div>
                </div>
            </div>
        </div>

        <div class="details-section">
            <div class="headings">
                <div class="row-kv">Voucher #: <?php echo htmlspecialchars($displayVoucherNumber, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="row-kv">Acc #: <?php echo htmlspecialchars((string)$acc_num, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="row-kv"><b><?php echo htmlspecialchars((string)$bank_name, ENT_QUOTES, 'UTF-8'); ?></b></div>
            </div>
            <div class="row-kv"><span class="key">Session:</span> <span class="val"><b><?php echo htmlspecialchars((string)$activeSessionLabel, ENT_QUOTES, 'UTF-8'); ?></b></span></div>
            <div class="row-kv"><span class="key">Issued Date:</span> <span class="val"><b><?php echo htmlspecialchars(formatDisplayDate($data['issue_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></b></span></div>
            <div class="row-kv"><span class="key">Due Date:</span> <span class="val"><b><?php echo htmlspecialchars(formatDisplayDate($data['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></b></span></div>
            <div class="row-kv row-payment"><span class="key">Payment:</span> <span class="val"><b><?php echo htmlspecialchars($paymentLabel, ENT_QUOTES, 'UTF-8'); ?></b></span></div>
            <div class="row-kv row-student-name"><span class="key">Name:</span> <span class="val"><b><?php echo htmlspecialchars((string)($data['student_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></b></span></div>
            <div class="row-kv"><span class="key">ID/Roll:</span> <span class="val"><b><?php echo htmlspecialchars((string)($data['roll_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></b></span></div>
        </div>

        <table class="fee-table">
            <thead>
                <tr>
                    <th class="desc-col">Description</th>
                    <th class="amount-col">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php $linePadding = max(1, (int)($line_item_padding ?? 1)); ?>
                <?php if ($carriedInstallments): ?>
                    <?php foreach ($carriedInstallments as $older): ?>
                        <tr><td class="desc-cell fee-title-cell"><?php echo htmlspecialchars(date('F Y', strtotime((string)($older['invoice_issue_date'] ?? $older['due_date']))) . ' — ' . formatDisplayPeriodText($older['title'] ?? '') . ' (previous unpaid balance)', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-center-cell fee-amount-cell"><?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format((float)$older['balance_amount']); ?>/=</td></tr>
                    <?php endforeach; ?>
                    <tr><td class="desc-cell fee-title-cell"><?php echo htmlspecialchars(date('F Y', strtotime((string)($data['issue_date'] ?? $data['due_date']))) . ' — ' . formatDisplayPeriodText($data['title'] ?? '') . ' (current balance)', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="text-center-cell fee-amount-cell"><?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format(max(0, (float)$data['total_amount'] - (float)$data['paid_amount'])); ?>/=</td></tr>
                <?php elseif (!empty($items)): ?>
                    <?php foreach ($items as $itm): ?>
                        <tr>
                            <td class="desc-cell fee-title-cell">
                                <?php echo htmlspecialchars((string)$itm['fee_head_title'], ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td class="text-center-cell fee-amount-cell">
                                <?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format(max(0, (float)$itm['amount'] - ($showDiscountBreakdown ? 0 : (float)($itm['discount_amount'] ?? 0)))); ?>/=
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($showDiscountBreakdown): ?>
                        <tr class="discount-row">
                            <td class="desc-cell fee-title-cell">
                                Discount<?php echo $discountReason !== '' ? ': ' . htmlspecialchars($discountReason, ENT_QUOTES, 'UTF-8') : ''; ?>
                            </td>
                            <td class="text-center-cell fee-amount-cell">-<?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($discountAmount); ?>/=</td>
                        </tr>
                    <?php endif; ?>
                    <?php for ($i = count($items) + ($showDiscountBreakdown ? 1 : 0); $i < $linePadding; $i++): ?>
                        <tr>
                            <td class="desc-cell fee-title-cell">&nbsp;</td>
                            <td class="text-center-cell fee-amount-cell">&nbsp;</td>
                        </tr>
                    <?php endfor; ?>
                <?php else: ?>
                    <tr>
                        <td class="desc-cell fee-title-cell">
                            <?php echo htmlspecialchars(formatDisplayPeriodText($data['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </td>
                        <td class="text-center-cell fee-amount-cell">
                            <?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($grossAmount); ?>/=
                        </td>
                    </tr>
                    <?php if ($showDiscountBreakdown): ?>
                        <tr class="discount-row">
                            <td class="desc-cell fee-title-cell">
                                Discount<?php echo $discountReason !== '' ? ': ' . htmlspecialchars($discountReason, ENT_QUOTES, 'UTF-8') : ''; ?>
                            </td>
                            <td class="text-center-cell fee-amount-cell">-<?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($discountAmount); ?>/=</td>
                        </tr>
                    <?php endif; ?>
                    <?php for ($i = 1 + ($showDiscountBreakdown ? 1 : 0); $i < $linePadding; $i++): ?>
                        <tr>
                            <td class="desc-cell fee-title-cell">&nbsp;</td>
                            <td class="text-center-cell fee-amount-cell">&nbsp;</td>
                        </tr>
                    <?php endfor; ?>
                <?php endif; ?>
                <tr class="total-row">
                    <td class="text-center-cell fee-title-cell">Total:</td>
                    <td class="text-center-cell fee-amount-cell"><?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($printPayableAmount); ?>/=</td>
                </tr>
            </tbody>
        </table>

        <div class="amt-words">
            <?php echo $amount_in_words; ?>
        </div>

        <?php if (!empty($data['challan_instructions'])): ?>
            <div class="challan-note">
                <b>NOTE:</b> <?php echo nl2br(htmlspecialchars((string)$data['challan_instructions'], ENT_QUOTES, 'UTF-8')); ?>
            </div>
        <?php endif; ?>

        <?php if ($isPaidInvoice && !empty($data['payment_notes'])): ?>
            <div class="challan-note">
                <b>PAYMENT REMARKS:</b> <?php echo nl2br(htmlspecialchars((string)$data['payment_notes'], ENT_QUOTES, 'UTF-8')); ?>
            </div>
        <?php endif; ?>

        <div class="footer-sig">
             <div class="sig-box">Cashier's Sign</div>
             <div class="sig-box">Depositor's Sign</div>
        </div>
        
        <div class="meta-info">
            <?php if (!empty($data['voucher_no']) || !empty($data['consumer_number'])): ?>
                <strong><?php echo $isCreditPaid ? 'System Ref' : 'Ref ID'; ?>: <?php echo htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no']), ENT_QUOTES, 'UTF-8'); ?></strong><br>
            <?php endif; ?>
            By: <?php echo htmlspecialchars((string)($_SESSION['username'] ?? 'User'), ENT_QUOTES, 'UTF-8'); ?><br>
            For Bank related query / issue contact Administrator.<br>
            Generated via Students Portal.
        </div>

    </div>
    <?php endforeach; ?>
</div>

<?php if (!empty($show_legacy_download_btn)): ?>
<!-- Floating Print Trigger Button -->
<button id="downloadBtn" type="button">
    <svg class="print-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
        <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
        <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
    </svg>
    Download PDF
</button>
<?php endif; ?>
