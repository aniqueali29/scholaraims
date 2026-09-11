<?php
/**
 * ScholarAIMS - Shared Direct-Entry Head Assets for Driver.js & Guided Tour
 * Included in direct non-AJAX page heads for finance workspaces.
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$tourAssetVer = function_exists('getAssetVersion') ? getAssetVersion() : time();
?>
<link rel="stylesheet" href="assets/vendors/driverjs/driver.css?v=<?= $tourAssetVer ?>">
<link rel="stylesheet" href="assets/css/finance_tour.css?v=<?= $tourAssetVer ?>">
