<?php
/**
 * ScholarAIMS - Bulk Fee Voucher & Bank Challan Print Layout View Partial
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bulk Print Challans (<?= count($invoices) ?>)</title>
    <base href="<?= htmlspecialchars($portalBaseUrl ?? (getAppBaseUrl() . 'student_management/')) ?>">
    <?php include __DIR__ . '/../../../includes/favicons.php'; ?>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= function_exists('getAssetVersion') ? getAssetVersion() : time() ?>">
    <link rel="stylesheet" href="assets/css/print_challan.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/print_challan.css') ?>">
</head>
<body class="bulk-challan-print">
    <div class="bulk-print-actions">
        <button id="printBtn" type="button">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg>
            Print All (<?= count($invoices) ?>)
        </button>
        <?php foreach ($invoices as $data): ?>
            <?php if (!empty($data['token'])): ?>
                <a class="bulk-open-link" href="<?= htmlspecialchars(getAppBaseUrl() . 'print-challan?token=' . rawurlencode((string)$data['token']), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                    Open Voucher #<?= htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no'] ?? $data['invoice_id']), ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php foreach ($invoices as $data): ?>
    <?php $isPaidInvoice = strtolower((string)($data['status'] ?? '')) === 'paid' || (float)($data['paid_amount'] ?? 0) >= (float)($data['total_amount'] ?? 0); ?>
    <div class="page-container bulk-invoice-page">
        <?php foreach ($copies as $copy_name): 
            $safe_id = 'fb_' . str_replace([' ', '/'], '_', $copy_name);
        ?>
        <div class="voucher-column">
            <?php if ($isPaidInvoice): ?>
                <div class="paid-stamp">PAID</div>
            <?php endif; ?>
            <div class="header">
                <div class="copy-label"><?= strtoupper($copy_name) ?></div>
                <div class="inst-logo-section">
                    <div class="logo-box">
                        <?php if (!empty($data['resolved_logo_src'])): ?>
                            <img src="<?= htmlspecialchars($data['resolved_logo_src'], ENT_QUOTES, 'UTF-8') ?>" class="js-challan-logo" data-fallback-id="<?= $safe_id . '_' . $data['invoice_id'] ?>">
                        <?php endif; ?>
                        <div id="<?= $safe_id . '_' . $data['invoice_id'] ?>" class="fallback-logo <?= empty($data['resolved_logo_src']) ? '' : 'is-hidden' ?>">
                            <svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg>
                        </div>
                    </div>
                    <div class="inst-info">
                        <div class="inst-name"><?= htmlspecialchars((string)$data['inst_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="inst-sub">Software Generated Payment Challan</div>
                    </div>
                </div>
            </div>
            <div class="details-section">
                <div class="headings">
                    <div class="row-kv">Voucher #: <?= htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no'] ?? $data['invoice_id']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="row-kv">Acc #: <?= htmlspecialchars((string)$data['acc_num'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="row-kv"><b><?= htmlspecialchars((string)$data['bank_name'], ENT_QUOTES, 'UTF-8') ?></b></div>
                </div>
                <div class="row-kv"><span class="key">Session:</span> <span class="val"><b><?= htmlspecialchars((string)($institution['active_session'] ?? 'Active'), ENT_QUOTES, 'UTF-8') ?></b></span></div>
                <div class="row-kv"><span class="key">Issued Date:</span> <span class="val"><b><?= date('d-m-Y', strtotime($data['issue_date'])) ?></b></span></div>
                <div class="row-kv"><span class="key">Due Date:</span> <span class="val"><b><?= date('d-m-Y', strtotime($data['due_date'])) ?></b></span></div>
                <div class="row-kv row-payment"><span class="key">Payment:</span> <span class="val"><b>Cash at Bank</b></span></div>
                <div class="row-kv row-student-name"><span class="key">Name:</span> <span class="val"><b><?= htmlspecialchars((string)$data['student_name'], ENT_QUOTES, 'UTF-8') ?></b></span></div>
                <div class="row-kv"><span class="key">ID/Roll:</span> <span class="val"><b><?= htmlspecialchars((string)$data['roll_no'], ENT_QUOTES, 'UTF-8') ?></b></span></div>
            </div>
            <table class="fee-table">
                <thead><tr><th class="desc-col">Description</th><th class="amount-col">Amount</th></tr></thead>
                <tbody>
                    <?php $itemCount = !empty($data['items']) ? count($data['items']) : 1; ?>
                    <?php if (!empty($data['items'])): ?>
                        <?php foreach ($data['items'] as $itm): ?>
                            <tr>
                                <td class="fee-title-cell"><?= htmlspecialchars((string)$itm['fee_head_title'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fee-amount-cell"><?= defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR' ?> <?= number_format((float)$itm['amount']) ?>/=</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td class="fee-title-cell"><?= htmlspecialchars((string)$data['title'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fee-amount-cell"><?= defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR' ?> <?= number_format((float)$data['total_amount']) ?>/=</td>
                        </tr>
                    <?php endif; ?>
                    <?php for ($i = $itemCount; $i < 5; $i++): ?>
                        <tr>
                            <td class="fee-title-cell">&nbsp;</td>
                            <td class="fee-amount-cell">&nbsp;</td>
                        </tr>
                    <?php endfor; ?>
                    <tr class="total-row">
                        <td class="fee-title-cell">Total</td>
                        <td class="fee-amount-cell"><?= defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR' ?> <?= number_format((float)$data['total_amount']) ?>/=</td>
                    </tr>
                </tbody>
            </table>
            <div class="amt-words"><?= $data['amount_in_words'] ?></div>
            <?php if (!empty($data['challan_instructions'])): ?>
                <div class="challan-note">
                    <b>NOTE:</b> <?= nl2br(htmlspecialchars((string)$data['challan_instructions'], ENT_QUOTES, 'UTF-8')) ?>
                </div>
            <?php endif; ?>
            <div class="footer-sig">
                 <div class="sig-box">Cashier's Sign</div>
                 <div class="sig-box">Depositor's Sign</div>
            </div>
            <div class="meta-info">
                <?php if (!empty($data['voucher_no']) || !empty($data['consumer_number'])): ?>
                <strong>Ref ID: <?= htmlspecialchars((string)($data['consumer_number'] ?? $data['voucher_no']), ENT_QUOTES, 'UTF-8') ?></strong><br>
                <?php endif; ?>
                By: <?= htmlspecialchars((string)($_SESSION['username'] ?? 'User'), ENT_QUOTES, 'UTF-8') ?><br>
                For Bank related query / issue contact Administrator.<br>
                Generated via Students Portal.
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : '' ?>">
    document.getElementById('printBtn')?.addEventListener('click', () => window.print());
    document.addEventListener('error', function(e) {
        if (e.target && e.target.tagName === 'IMG' && e.target.classList.contains('js-challan-logo')) {
            e.target.classList.add('is-hidden');
            const fallbackId = e.target.dataset.fallbackId;
            if (fallbackId) {
                const fallbackEl = document.getElementById(fallbackId);
                if (fallbackEl) fallbackEl.classList.remove('is-hidden');
            }
        }
    }, true);
    </script>
</body>
</html>
