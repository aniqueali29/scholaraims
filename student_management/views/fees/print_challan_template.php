<?php
/**
 * ScholarAIMS - Bank Challan: 4-Copy Printable Template Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<div class="page-container">
    <?php $isPaidInvoice = strtolower((string)($data['status'] ?? '')) === 'paid' || (float)($data['paid_amount'] ?? 0) >= (float)($data['total_amount'] ?? 0); ?>
    <?php foreach ($copies as $copy_name):
        $safe_id = 'fb_' . str_replace([' ', '/'], '_', $copy_name);
        $display_name = strtoupper($copy_name);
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
                        <img src="<?php echo htmlspecialchars($logo_src); ?>" class="js-challan-logo" data-fallback-id="<?php echo $safe_id; ?>" alt="Institution Logo">
                    <?php endif; ?>
                    <div id="<?php echo $safe_id; ?>" class="fallback-logo<?php echo empty($logo_src) ? '' : ' is-hidden'; ?>">
                        <svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg>
                    </div>
                </div>
                <div class="inst-info">
                    <div class="inst-name"><?php echo htmlspecialchars($data['inst_name'] ?? 'SCHOLARAIMS'); ?></div>
                    <div class="inst-sub">Software Generated Payment Challan</div>
                </div>
            </div>
        </div>

        <div class="details-section">
            <div class="headings">
                <div class="row-kv">Voucher #: <?php echo htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no'] ?? $data['invoice_id'])); ?></div>
                <div class="row-kv">Acc #: <?php echo htmlspecialchars($acc_num); ?></div>
                <div class="row-kv"><b><?php echo htmlspecialchars($bank_name); ?></b></div>
            </div>
            <div class="row-kv"><span class="key">Session:</span> <span class="val"><b><?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?></b></span></div>
            <div class="row-kv"><span class="key">Issued Date:</span> <span class="val"><b><?php echo date('d-m-Y', strtotime($data['issue_date'])); ?></b></span></div>
            <div class="row-kv"><span class="key">Due Date:</span> <span class="val"><b><?php echo date('d-m-Y', strtotime($data['due_date'])); ?></b></span></div>
            <div class="row-kv row-payment"><span class="key">Payment:</span> <span class="val"><b>Cash at Bank</b></span></div>
            <div class="row-kv row-student-name"><span class="key">Name:</span> <span class="val"><b><?php echo htmlspecialchars($data['student_name'] ?? ''); ?></b></span></div>
            <div class="row-kv"><span class="key">ID/Roll:</span> <span class="val"><b><?php echo htmlspecialchars($data['roll_no'] ?? ''); ?></b></span></div>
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
                <?php if (!empty($items)): ?>
                    <?php foreach ($items as $itm): ?>
                        <tr>
                            <td class="desc-cell">
                                <?php echo htmlspecialchars($itm['fee_head_title']); ?>
                            </td>
                            <td class="text-center-cell">
                                <?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($itm['amount']); ?>/=
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php for ($i = count($items); $i < $linePadding; $i++): ?>
                        <tr>
                            <td class="desc-cell">&nbsp;</td>
                            <td class="text-center-cell">&nbsp;</td>
                        </tr>
                    <?php endfor; ?>
                <?php else: ?>
                    <tr>
                        <td class="desc-cell">
                            <?php echo htmlspecialchars($data['title']); ?>
                        </td>
                        <td class="text-center-cell">
                            <?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($data['total_amount']); ?>/=
                        </td>
                    </tr>
                    <?php for ($i = 1; $i < $linePadding; $i++): ?>
                        <tr>
                            <td class="desc-cell">&nbsp;</td>
                            <td class="text-center-cell">&nbsp;</td>
                        </tr>
                    <?php endfor; ?>
                <?php endif; ?>
                <tr class="total-row">
                    <td class="text-center-cell">Total:</td>
                    <td class="text-center-cell"><?php echo defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.'; ?> <?php echo number_format($data['total_amount']); ?>/=</td>
                </tr>
            </tbody>
        </table>

        <div class="amt-words">
            <?php echo $amount_in_words; ?>
        </div>

        <?php if (!empty($data['challan_instructions'])): ?>
            <div class="challan-note">
                <b>NOTE:</b> <?php echo nl2br(htmlspecialchars($data['challan_instructions'])); ?>
            </div>
        <?php endif; ?>

        <div class="footer-sig">
             <div class="sig-box">Cashier's Sign</div>
             <div class="sig-box">Depositor's Sign</div>
        </div>
        
        <div class="meta-info">
            <?php if (!empty($data['voucher_no']) || !empty($data['consumer_number'])): ?>
                <strong>Ref ID: <?php echo htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no'])); ?></strong><br>
            <?php endif; ?>
            By: <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?><br>
            For Bank related query / issue contact Administrator.<br>
            Generated via Students Portal.
        </div>

    </div>
    <?php endforeach; ?>
</div>

<!-- Floating Print Trigger Button -->
<button id="downloadBtn" type="button">
    <svg class="print-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
        <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
        <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
    </svg>
    Download PDF
</button>
