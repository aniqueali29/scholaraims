<?php
/**
 * ScholarAIMS - Student ID Card Print Document Presentation Layout Shell
 * Extracted View Partial (Step 56)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ID Cards | ScholarAims</title>
<?php include __DIR__ . '/../../../../includes/favicons.php'; ?>
<?php
$base_uri = (function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/') . 'student_management/';
$print_css_file = __DIR__ . '/../../../assets/css/id_card_print.css';
$print_css_version = (function_exists('getAssetVersion') ? getAssetVersion() : '1') . '-' . (file_exists($print_css_file) ? filemtime($print_css_file) : '1');
?>
<base href="<?= htmlspecialchars($base_uri, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
<link rel="stylesheet" href="assets/css/app_shell.css?v=<?= function_exists('getAssetVersion') ? getAssetVersion() : time() ?>">
<link rel="stylesheet" href="assets/css/id_card_print.css?v=<?= htmlspecialchars($print_css_version, ENT_QUOTES, 'UTF-8') ?>">
<style nonce="<?= CSP_NONCE ?>">
:root {
    --hdr-bg: <?= $hdr_bg ?>;
    --hdr-txt: <?= $hdr_txt ?>;
    --acc-color: <?= $acc ?>;
    --card-bg: <?= $card_bg ?>;
    --ftr-bg: <?= $ftr_bg ?>;
    --ftr-txt: <?= $ftr_txt ?>;
    --sig-h: <?= (int)$sig_h ?>px;
    --wm-size: <?= (int)$watermark_size ?>px;
    --wm-opacity: <?= number_format($watermark_opacity / 100, 2, '.', '') ?>;
    --card-height: <?= (int)$card_height ?>px;
    --card-width: <?= (int)$card_width ?>px;
    --card-print-scale: <?= number_format($card_print_scale, 4, '.', '') ?>;
    --card-print-width: <?= number_format($card_print_width, 1, '.', '') ?>px;
    --card-print-height: <?= number_format($card_print_height, 1, '.', '') ?>px;
    --card-print-bundle-width: <?= number_format($card_print_bundle_width, 1, '.', '') ?>px;
    --card-print-margin-right: <?= number_format($card_print_margin_right, 1, '.', '') ?>px;
    --card-print-margin-bottom: <?= number_format($card_print_margin_bottom, 1, '.', '') ?>px;
    --b-ftr-bg: <?= $b_ftr_bg ?>;
    --b-ftr-tx: <?= $b_ftr_tx ?>;
    --l-bg: <?= $l_bg ?>;
}
.head-logo {
    <?php if ($l_bg_s): ?>
    background: var(--l-bg, #ffffff); padding: 5px;
    box-shadow: 0 4px 12px rgba(0,0,0,.2);
    <?php else: ?>
    background: transparent; padding: 0; box-shadow: none;
    <?php endif; ?>
}
<?php if ($b_show): ?>
.id-card, .id-card-back {
    border: .1px <?= $b_color ?> solid !important;
}
<?php endif; ?>
</style>
</head>
<body>

<!-- 1. Print Toolbar Partial -->
<?php require __DIR__ . '/print_toolbar.php'; ?>

<!-- 2. Printable ID Card Canvas -->
<div class="canvas">
<?php foreach (array_chunk($students, 4) as $studentPage): ?>
<div class="id-grid">
<?php foreach ($studentPage as $s): ?>
<div class="card-bundle">
    <!-- Front Side Partial -->
    <?php require __DIR__ . '/card_front.php'; ?>

    <!-- Back Side Partial -->
    <?php require __DIR__ . '/card_back.php'; ?>
</div><!-- End bundle -->
<?php endforeach; ?>
</div>
<?php endforeach; ?>
</div>

<!-- 3. Print Scripts Partial -->
<?php require __DIR__ . '/print_scripts.php'; ?>
</body>
</html>
