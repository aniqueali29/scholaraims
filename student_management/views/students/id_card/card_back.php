<?php
/**
 * Student ID Card Back Side Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Back Side -->
<div class="id-card-back">
    <h4 class="back-hdr"><?= htmlspecialchars($config['back_details_heading'] ?? 'IMPORTANT Details') ?></h4>
    <div class="back-info-box">
        <?php if ($show_b_dates): 
            $c_date = !empty($s['created_at']) ? $s['created_at'] : date('Y-m-d');
        ?>
            <div class="back-detail-group back-date-row">
                <div class="back-detail-pair">
                    <span class="back-info-lbl"><?= htmlspecialchars($config['issue_date_label'] ?? 'Date Issue') ?></span>
                    <span class="back-detail-value"><?= htmlspecialchars(date('m/Y', strtotime($c_date)), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="back-detail-pair">
                    <span class="back-info-lbl"><?= htmlspecialchars($config['validity_label'] ?? 'Valid up to') ?></span>
                    <span class="back-detail-value"><?= htmlspecialchars(date('m/Y', strtotime($c_date . " + $exp_m months")), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($show_student_phone || $show_parent_phone): ?>
        <div class="back-detail-group back-phone-row">
            <?php if ($show_student_phone): ?>
            <div class="back-detail-pair">
                <span class="back-info-lbl"><?= htmlspecialchars($config['student_phone_label'] ?? 'Phone Cell') ?></span>
                <span class="back-detail-value"><?= htmlspecialchars($s['phone'] ?: '—') ?></span>
            </div>
            <?php endif; ?>
            <?php if ($show_parent_phone): ?>
            <div class="back-detail-pair">
                <span class="back-info-lbl"><?= htmlspecialchars($config['parent_phone_label'] ?? 'Parent Cell') ?></span>
                <span class="back-detail-value"><?= htmlspecialchars($s['parent_phone'] ?: '—') ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="back-detail-pair back-admission-row">
            <span class="back-info-lbl">Enrollment Date</span>
            <span class="back-detail-value"><?php
                $enrollmentDate = (string)($s['enrollment_date'] ?? '');
                $enrollmentTime = $enrollmentDate !== '' && $enrollmentDate !== '0000-00-00' ? strtotime($enrollmentDate) : false;
                echo htmlspecialchars($enrollmentTime !== false ? date('d/m/Y', $enrollmentTime) : '—', ENT_QUOTES, 'UTF-8');
            ?></span>
        </div>
        <?php if ($show_b_addr): ?>
            <div class="back-detail-wide back-address-row">
                <span class="back-info-lbl"><?= htmlspecialchars($config['address_label'] ?? 'Address') ?></span>
                <span class="back-detail-value"><?= htmlspecialchars($s['address'] ?? 'N/A') ?></span>
            </div>
        <?php endif; ?>
    </div>

    <h4 class="back-section-hdr"><?= htmlspecialchars($config['terms_heading'] ?? 'Instructions / Terms') ?></h4>
    <div class="back-terms"><?= htmlspecialchars($b_terms) ?></div>

    <div class="back-links-row">
        <div class="back-link-item"><span><?= htmlspecialchars($config['website_label'] ?? 'Website') ?></span><strong><?= htmlspecialchars($website_text ?: '—') ?></strong></div>
        <div class="back-link-item"><span><?= htmlspecialchars($config['college_no_label'] ?? 'College Cell') ?></span><strong><?= htmlspecialchars($college_no_text ?: '—') ?></strong></div>
        <div class="back-link-item"><span><?= htmlspecialchars($config['college_whatsapp_label'] ?? 'College WhatsApp') ?></span><strong><?= htmlspecialchars(trim((string)($config['college_whatsapp_text'] ?? '')) ?: '—') ?></strong></div>
    </div>

    <div class="back-foot">
        <span class="back-foot-text"><?= htmlspecialchars($b_footer) ?></span>
    </div>

    <?php if ($logo_b64): ?>
        <img src="<?= $logo_b64 ?>" class="back-watermark" alt="">
    <?php endif; ?>
</div>
