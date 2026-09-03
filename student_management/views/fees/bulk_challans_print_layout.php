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
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= function_exists('getAssetVersion') ? getAssetVersion() : time() ?>">
    <style nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : '' ?>">
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { margin: 0; padding: 0; background: #fff; font-family: 'Inter', -apple-system, sans-serif; font-size: 13px; color: #333; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        .page-container { width: 325mm; height: 180mm; background: white; margin: 0 auto; padding: 8mm; display: flex; justify-content: space-between; overflow: hidden; }
        .voucher-column { width: 24%; height: 100%; border-right: 1px dashed #d1d1d1; padding: 20px 10px; display: flex; flex-direction: column; position: relative; }
        .voucher-column:last-child { border-right: none; }
        .header { display: flex; align-items: center; margin-bottom: 12px; min-height: 55px; position: relative; }
        .inst-logo-section { display: flex; align-items: center; flex: 1; }
        .logo-box { width: 42px; margin-right: 10px; flex-shrink: 0; }
        .logo-box img { max-width: 100%; max-height: 42px; display: block; filter: saturate(1.2); }
        .inst-info { flex: 1; }
        .inst-name { font-weight: 600; font-size: 12px; line-height: 1.2; text-transform: uppercase; margin-bottom: 2px; color: #212121; letter-spacing: -0.1px; }
        .inst-sub { font-size: 10px; color: #555; font-weight: 400; }
        .copy-label { position: absolute; top: -16px; right: 0; font-weight: 600; font-size: 12px; text-transform: uppercase; line-height: 1.2; color: #222; }
        .details-section { margin-bottom: 12px; line-height: 1.7; color: #555; letter-spacing: -0.1px; }
        .headings { font-weight: 600; font-size: 14px; line-height: 1.8; margin-bottom: 5px; }
        .row-kv { }
        .key { font-weight: 500; width: 95px; flex-shrink: 0; color: #666; font-size: 12.5px; }
        .val { flex: 1; font-weight: 600; color: #111; font-size: 13.5px; letter-spacing: 0.2px; }
        .fee-table { width: 100%; border-collapse: collapse; margin: 15px 0; table-layout: fixed; }
        .fee-table th { border: 1px solid #dcdcdc; padding: 4px 8px; background: #f8f9fa; text-align: left; font-weight: 700; font-size: 12px; color: #004d40; }
        .fee-table td { border: 1px solid #dcdcdc; padding: 4px 8px; vertical-align: top; color: #004d40; }
        .fallback-logo { display: block; }
        .fallback-logo.is-hidden { display: none; }
        .row-payment { margin-top: 2px; }
        .row-student-name { margin-top: 4px; }
        .desc-col { width: 70%; }
        .amount-col { text-align: right; }
        .fee-title-cell { height: 40px; line-height: 1.4; }
        .fee-amount-cell { text-align: center; }
        .challan-note { font-size: 10px; color: #444; margin-bottom: 15px; border: 1px dashed #ccc; padding: 5px; background: #fafafa; }
        .is-hidden { display: none !important; }
        .amt-words { font-size: 13.5px; margin-bottom: 25px; min-height: 35px; font-weight: 500; border-bottom: 1px solid #f0f0f0; padding-bottom: 8px; color: #444; letter-spacing: -0.1px; }
        .footer-sig { margin-top: auto; display: flex; justify-content: space-between; padding: 20px 5px 30px 5px; }
        .sig-box { text-align: center; border-top: 1.2px solid #666; width: 44%; font-size: 10px; padding-top: 8px; font-weight: 500; color: #555; }
        .meta-info { font-size: 9px; color: #888; margin-top: 5px; line-height: 1.5; border-top: 1px solid #f2f2f2; padding-top: 10px; }
        #printBtn { position: fixed; top: 20px; right: 20px; background: #0d6efd; color: white; border: none; padding: 12px 24px; border-radius: 50px; font-weight: 600; cursor: pointer; box-shadow: 0 4px 15px rgba(0,0,0,0.2); z-index: 10000; display: flex; align-items: center; gap: 8px; }
        @media print {
            body { background: white; }
            .page-container { margin: 0; padding: 5mm; height: 180mm !important; width: 297mm !important; box-shadow: none; page-break-after: always; }
            #printBtn { display: none; }
            @page { size: A4 landscape; margin: 0; }
        }
    </style>
</head>
<body>
    <button id="printBtn">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg>
        Print All (<?= count($invoices) ?>)
    </button>
    <?php foreach ($invoices as $data): ?>
    <div class="page-container">
        <?php foreach ($copies as $copy_name): 
            $safe_id = 'fb_' . str_replace([' ', '/'], '_', $copy_name);
        ?>
        <div class="voucher-column">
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
                    <div class="row-kv">Voucher #: <?= $data['invoice_id'] ?></div>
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
                    <tr>
                        <td class="fee-title-cell"><?= htmlspecialchars((string)$data['title'], ENT_QUOTES, 'UTF-8') ?></td>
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
                <?php if (!empty($data['consumer_number'])): ?>
                    <strong>Ref ID: <?= htmlspecialchars((string)$data['consumer_number'], ENT_QUOTES, 'UTF-8') ?></strong><br>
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
    if (window.history && window.history.replaceState) {
        window.history.replaceState(
            null,
            document.title,
            <?= json_encode($cleanBulkVoucherPath, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
        );
    }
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
