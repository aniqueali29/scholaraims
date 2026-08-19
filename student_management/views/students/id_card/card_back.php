<?php
/**
 * Student ID Card Back Side Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Back Side -->
<div class="id-card-back">
    <h4 class="back-hdr">Important Instructions</h4>
    <div class="back-terms"><?= htmlspecialchars($b_terms) ?></div>

    <div class="back-info-box">
        <?php if ($show_b_sess): ?>
            <div class="back-info-row"><span class="back-info-lbl">Academic Session:</span> <?= htmlspecialchars($s['session_name'] ?? 'N/A') ?></div>
        <?php endif; ?>
        
        <?php if ($show_b_dates): 
            $c_date = !empty($s['created_at']) ? $s['created_at'] : date('Y-m-d');
        ?>
            <div class="back-info-row"><span class="back-info-lbl">Issued:</span> <?= htmlspecialchars(date('M d, Y', strtotime($c_date)), ENT_QUOTES, 'UTF-8') ?> | <span class="back-info-lbl">Expires:</span> <?= htmlspecialchars(date('M d, Y', strtotime($c_date . " + $exp_m months")), ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($show_b_addr): ?>
            <div class="back-info-row back-address-row"><span class="back-info-lbl">Resident Address:</span> <?= htmlspecialchars($s['address'] ?? 'N/A') ?></div>
        <?php endif; ?>
    </div>

    <?php 
    if ($show_b_fees): 
        $feeStat = $s['fee_status'] ?? ['payable' => 0, 'paid' => 0, 'label' => 'N/A', 'class' => 'f-paid'];
        $payable = (float)($feeStat['payable'] ?? 0);
        $fLabel  = $feeStat['label'] ?? 'N/A';
        $fClass  = $feeStat['class'] ?? 'f-paid';
    ?>
    <div class="fee-status-row">
        <span class="back-info-lbl fee-status-label">Fee Status:</span>
        <span class="f-badge <?= $fClass ?>"><?= $fLabel ?></span>
        <span class="fee-payable-note">(Rs. <?= number_format($payable) ?>)</span>
    </div>
    <?php endif; ?>

    <div class="back-flex">
        <?php if ($show_b_phone): ?>
        <div class="back-contact-wrap">
            <div class="back-blood-lbl">Contact Number</div>
            <div class="back-phone-val"><?= htmlspecialchars($s['phone'] ?: '—') ?></div>
        </div>
        <?php endif; ?>
    </div>

    <div class="back-foot">
        <span class="back-foot-text"><?= htmlspecialchars($b_footer) ?></span>
    </div>

    <?php if ($logo_b64): ?>
        <img src="<?= $logo_b64 ?>" class="back-watermark" alt="">
    <?php endif; ?>
</div>
