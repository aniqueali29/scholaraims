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
        
        <?php if ($show_b_dates): ?>
            <div class="back-info-row"><span class="back-info-lbl">Issued:</span> <?= htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8') ?> | <span class="back-info-lbl">Expires:</span> <?= htmlspecialchars(date('M d, Y', strtotime($s['created_at'] . " + $exp_m months")), ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($show_b_addr): ?>
            <div class="back-info-row back-address-row"><span class="back-info-lbl">Resident Address:</span> <?= htmlspecialchars($s['address'] ?? 'N/A') ?></div>
        <?php endif; ?>
    </div>

    <?php 
    if ($show_b_fees): 
        // Real logic for fee status (can be filtered by specific fee title)
        $fSql = "SELECT SUM(total_amount - IFNULL(discount_amount, 0)) as total_payable, SUM(paid_amount) as total_paid
                 FROM fee_invoices WHERE student_id = ? AND institution_id = ?";
        
        if (!empty($fee_filter)) {
            $fSql .= " AND title = ?";
        }

        $fStmt = $conn->prepare($fSql);
        if (!empty($fee_filter)) {
            $fStmt->bind_param("iis", $s['id'], $inst_id, $fee_filter);
        } else {
            $fStmt->bind_param("ii", $s['id'], $inst_id);
        }
        $fStmt->execute();
        $fees = $fStmt->get_result()->fetch_assoc();
        
        $payable = (float)($fees['total_payable'] ?? 0);
        $paid    = (float)($fees['total_paid'] ?? 0);
        
        $fLabel = "Unpaid"; $fClass = "f-unpaid";
        if ($payable <= 0) {
            $fLabel = "N/A"; $fClass = "f-paid";
        } elseif ($paid >= $payable) {
            $fLabel = "Full Paid"; $fClass = "f-paid";
        } elseif ($paid > 0) {
            $fLabel = "Partial"; $fClass = "f-partial";
        }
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
