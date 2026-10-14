<?php
/**
 * Student ID Card Front Side Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */

$img_file = !empty($s['student_image']) ? basename($s['student_image']) : '';
$custom_photo = class_exists('AttachmentService') && $img_file !== '' ? AttachmentService::resolveFilePath($img_file) : null;
$default_photo = __DIR__ . '/../../assets/img/student_default.png';
$photo_path = (!empty($img_file) && $img_file !== 'student_default.png' && $custom_photo && file_exists($custom_photo))
    ? $custom_photo 
    : (file_exists($default_photo) ? $default_photo : 'assets/img/student_default.png');
$photo_data = b64img($photo_path);
?>
<div class="id-card">

    <!-- ① Header Band -->
    <div class="card-head">
        <?php if ($config['show_logo']): ?>
        <div class="head-logo">
            <?php if ($logo_b64): ?>
                <img src="<?= $logo_b64 ?>" alt="Logo">
            <?php else: ?>
                <i class="fas fa-university default-institution-icon"></i>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="head-text">
            <div class="head-inst"><?= htmlspecialchars($institution['institution_name']) ?></div>
            <div class="head-sub"><?= htmlspecialchars($config['card_title'] ?? 'Student ID Card (Verified)') ?></div>
        </div>
    </div>

    <!-- ② Body -->
    <div class="card-body">

        <!-- Watermark -->
        <?php if ($logo_b64 && $config['show_logo'] && $show_watermark): ?>
        <div class="watermark">
            <img src="<?= $logo_b64 ?>" alt="">
        </div>
        <?php endif; ?>

        <!-- Photo column -->
        <?php if ($config['show_photo']): ?>
        <div class="col-photo">
            <div class="photo-frame">
                <?php if ($photo_data): ?>
                    <img src="<?= htmlspecialchars($photo_data, ENT_QUOTES, 'UTF-8') ?>" alt="">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>
            <span class="active-chip">Active</span>
        </div>
        <?php endif; ?>

        <!-- Info column -->
        <div class="col-info">
            <div class="info-name"><?= htmlspecialchars($s['name']) ?></div>

            <?php if ($config['show_roll']): ?>
            <div class="info-row">
                <span class="info-lbl"><?= htmlspecialchars($config['roll_label'] ?? 'Roll No.') ?></span>
                <span class="info-val"><?= htmlspecialchars($s['roll_no'] ?: '—') ?></span>
            </div>
            <?php endif; ?>

            <?php if (($config['show_father_name'] ?? 1)): ?>
            <div class="info-row">
                <span class="info-lbl"><?= htmlspecialchars($config['father_label'] ?? 'Father Name') ?></span>
                <span class="info-val"><?= htmlspecialchars($s['father_name'] ?: '—') ?></span>
            </div>
            <?php endif; ?>

            <?php if ($config['show_department']): ?>
            <div class="info-row">
                <span class="info-lbl"><?= htmlspecialchars($config['program_group_label'] ?? 'Program Group') ?></span>
                <span class="info-val"><?= htmlspecialchars($s['dept_name'] ?? 'N/A') ?></span>
            </div>
            <?php endif; ?>

            <?php if ($config['show_program']): ?>
            <div class="info-row">
                <span class="info-lbl"><?= htmlspecialchars($config['technology_label'] ?? 'Technology') ?></span>
                <span class="info-val"><?= htmlspecialchars($s['tech_name'] ?? 'N/A') ?></span>
            </div>
            <?php endif; ?>

            <?php if (($config['show_front_session'] ?? 1)): ?>
            <div class="info-row">
                <span class="info-lbl"><?= htmlspecialchars($config['session_label'] ?? 'Session') ?></span>
                <span class="info-val"><?= htmlspecialchars($s['session_name'] ?? 'N/A') ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- QR + Signature -->
        <?php if ($config['show_qr']): 
            $qr_b64 = qrBase64($s['roll_no'] ?: $s['id']);
        ?>
        <div class="col-right">
            <div class="qr-wrap">
                <?php if (!empty($qr_b64)): ?>
                    <img src="<?= $qr_b64 ?>" class="js-qr-img" alt="QR">
                <?php else: ?>
                    <i class="fas fa-qrcode"></i>
                <?php endif; ?>
            </div>
            <div class="sig-area">
                <div class="sig-inner">
                    <?php if ($sig_b64): ?>
                        <img src="<?= $sig_b64 ?>" class="sig-img">
                    <?php else: ?>
                        <div class="sig-text">Signature.</div>
                    <?php endif; ?>
                </div>
                <div class="sig-line"></div>
                <!-- Principal/Controller BELOW signature line -->
                <div class="sig-auth-label"><?= htmlspecialchars($config['signature_label']) ?></div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- ③ Footer — address centered full width -->
    <div class="card-foot">
        <div class="foot-address">
            <?php
                $addr = !empty($config['footer_text'])
                    ? $config['footer_text']
                    : htmlspecialchars($institution['institution_name']);
            ?>
            <?= htmlspecialchars($addr) ?>
        </div>
    </div>

</div>
