<?php
/**
 * ScholarAIMS - Shared Direct-Entry Footer Scripts for Driver.js & Guided Tour Runtime
 * Included in direct non-AJAX page footers before </body></html> for finance workspaces.
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$tourAssetVer = function_exists('getAssetVersion') ? getAssetVersion() : time();
$tourNonceAttr = defined('CSP_NONCE') && CSP_NONCE !== '' ? ' nonce="' . htmlspecialchars(CSP_NONCE, ENT_QUOTES, 'UTF-8') . '"' : '';
?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/vendors/driverjs/driver.js?v=<?= $tourAssetVer ?>"<?= $tourNonceAttr ?>></script>
<script src="assets/js/finance_tour.js?v=<?= $tourAssetVer ?>"<?= $tourNonceAttr ?>></script>
