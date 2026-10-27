<?php
$copyCount = max(1, count($copies));
$activeSessionLabel = (string)($data['session_name'] ?? ($institution['active_session'] ?? 'Active'));
$receiptCode = (string)($data['voucher_no'] ?? '');
$verificationCode = (string)($data['verification_code'] ?? '');
$fallbackBase = 'erb_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $receiptCode) . '_' . (int)($voucher_index ?? 0);
?>
<div class="page-container emergency-voucher-page bulk-invoice-page" style="--voucher-copy-count: <?= (int)$copyCount ?>;">
    <?php foreach ($copies as $copyIndex => $copyName): $fallbackId = $fallbackBase . '_' . $copyIndex; ?>
    <div class="voucher-column emergency-voucher-column">
        <div class="header">
            <div class="copy-label"><?= htmlspecialchars(strtoupper((string)$copyName), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="inst-logo-section">
                <div class="logo-box">
                    <?php if ($logo_src !== ''): ?><img src="<?= htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8') ?>" class="js-challan-logo" data-fallback-id="<?= $fallbackId ?>" alt="Institution Logo"><?php endif; ?>
                    <div id="<?= $fallbackId ?>" class="fallback-logo<?= $logo_src === '' ? '' : ' is-hidden' ?>"><svg viewBox="0 0 24 24" width="35" height="35"><path fill="#004d40" d="M12,3L1,9L12,15L21,10.09V17H23V9M5,13.18V17.18L12,21L19,17.18V13.18L12,17L5,13.18Z" /></svg></div>
                </div>
                <div class="inst-info"><div class="inst-name"><?= htmlspecialchars((string)($data['inst_name'] ?? 'SCHOLARAIMS'), ENT_QUOTES, 'UTF-8') ?></div><div class="inst-sub">Emergency Blank Fee Voucher</div></div>
            </div>
        </div>
        <div class="details-section emergency-details">
            <div class="headings"><div class="row-kv">Voucher #: <?= htmlspecialchars($receiptCode, ENT_QUOTES, 'UTF-8') ?></div><div class="row-kv emergency-validation">Security Code: <?= htmlspecialchars($verificationCode, ENT_QUOTES, 'UTF-8') ?></div><div class="row-kv">Acc #: <?= htmlspecialchars((string)$acc_num, ENT_QUOTES, 'UTF-8') ?></div><div class="row-kv"><b><?= htmlspecialchars((string)$bank_name, ENT_QUOTES, 'UTF-8') ?></b></div></div>
            <div class="row-kv"><span class="key">Session:</span> <b><?= htmlspecialchars($activeSessionLabel, ENT_QUOTES, 'UTF-8') ?></b></div>
            <?php foreach (['Form No','Issued Date','Due Date','Payment','Name','Father Name','ID/Roll'] as $label): ?><div class="row-kv emergency-write-row"><span class="key"><?= $label ?>:</span><span class="emergency-write-line"></span></div><?php endforeach; ?>
        </div>
        <table class="fee-table emergency-fee-table"><thead><tr><th class="desc-col">Description / Fee Head</th><th class="amount-col">Amount</th></tr></thead><tbody>
            <?php for ($row = 0; $row < 5; $row++): ?><tr><td>&nbsp;</td><td>&nbsp;</td></tr><?php endfor; ?>
            <tr class="total-row"><td class="text-center-cell">Total</td><td class="emergency-total-cell"><span>Rs.</span></td></tr>
        </tbody></table>
        <div class="emergency-words"><b>Amount in words:</b><span class="emergency-write-line"></span><span class="emergency-write-line"></span></div>
        <div class="challan-note emergency-note"><b>CONTROLLED VOUCHER:</b> Enter the voucher number and security code in ScholarAIMS after service restoration. Do not accept an overwritten code.</div>
        <div class="footer-sig"><div class="sig-box">Cashier's Sign &amp; Stamp</div><div class="sig-box">Depositor's Sign</div></div>
        <div class="meta-info"><strong>Emergency Ref: <?= htmlspecialchars($receiptCode, ENT_QUOTES, 'UTF-8') ?></strong><br>Batch: <?= htmlspecialchars((string)($data['batch_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?><br>Generated via ScholarAIMS.</div>
    </div>
    <?php endforeach; ?>
</div>
