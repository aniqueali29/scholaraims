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
<?php
$base_uri = (strpos($_SERVER['REQUEST_URI'] ?? '', '/scholaraims') !== false) ? '/scholaraims/student_management/' : '/student_management/';
?>
<base href="<?= htmlspecialchars($base_uri, ENT_QUOTES, 'UTF-8') ?>">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800;900&family=Raleway:wght@400;600;700;800;900&family=Nunito+Sans:wght@300;400;600;700;800&family=Dancing+Script:wght@700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="assets/css/id_card_print.css?v=<?= function_exists('getAssetVersion') ? getAssetVersion() : time() ?>">
<style nonce="<?= CSP_NONCE ?>">
:root {
    --hdr-bg: <?= $hdr_bg ?>;
    --hdr-txt: <?= $hdr_txt ?>;
    --acc-color: <?= $acc ?>;
    --card-bg: <?= $card_bg ?>;
    --ftr-bg: <?= $ftr_bg ?>;
    --ftr-txt: <?= $ftr_txt ?>;
    --sig-h: <?= (int)$sig_h ?>px;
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
<div class="id-grid">
<?php foreach ($students as $s): ?>
<div class="card-bundle">
    <!-- Front Side Partial -->
    <?php require __DIR__ . '/card_front.php'; ?>

    <!-- Back Side Partial -->
    <?php require __DIR__ . '/card_back.php'; ?>
</div><!-- End bundle -->
<?php endforeach; ?>
</div>
</div>

<!-- 3. Print Scripts Partial -->
<?php require __DIR__ . '/print_scripts.php'; ?>
</body>
</html>
