<?php
/**
 * ScholarAIMS - Academic Programs Presentation Layout Shell
 * Extracted View Partial (Step 77)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

echo '<link rel="stylesheet" href="assets/css/page_header.css?v=' . (file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time()) . '">';
echo '<link rel="stylesheet" href="assets/css/email_center.css?v=' . getAssetVersion() . '">';
echo '<link rel="stylesheet" href="assets/css/departments.css?v=' . (file_exists('assets/css/departments.css') ? filemtime('assets/css/departments.css') : getAssetVersion()) . '">';

echo '<div class="sa-module-page academic-workspace programs-page">';
// Include Partial Views
include __DIR__ . '/header.php';
include __DIR__ . '/analytics_kpi.php';
include __DIR__ . '/department_cards.php';
include __DIR__ . '/modals.php';
echo '</div>';
?>
<script src="assets/js/departments.js?v=<?= file_exists('assets/js/departments.js') ? filemtime('assets/js/departments.js') : getAssetVersion() ?>" nonce="<?= CSP_NONCE ?>"></script>
