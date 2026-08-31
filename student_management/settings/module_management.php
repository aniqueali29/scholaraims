<?php
/**
 * ScholarAIMS - Module Management Controller
 * Thin view assembler delegating catalog retrieval to ModuleService and rendering modular partials.
 */

require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/ModuleService.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// ACCESS CONTROL: Allow authorized staff with 'module_management' permission.
if (!checkPermission('module_management')) {
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

// Get enabled modules and catalog via ModuleService
$enabled_modules = ModuleService::getEnabledModules($institution);
$all_modules = ModuleService::getModuleCatalog();

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);
if (!$isAjax && !isset($_SERVER['HTTP_X_REQUESTED_WITH']) && !defined('APP_SHELL_LOADED')) {
    header("Location: ../index.php?module=settings/module_management.php");
    exit();
}
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists(__DIR__ . '/../assets/css/page_header.css') ? filemtime(__DIR__ . '/../assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/module_management.css?v=<?= filemtime(__DIR__ . '/../assets/css/module_management.css') ?>">

<div class="container-fluid px-4 py-4">
    <?php require_once(__DIR__ . '/../views/settings/modules/header.php'); ?>
    <?php require_once(__DIR__ . '/../views/settings/modules/catalog_grid.php'); ?>
    <?php require_once(__DIR__ . '/../views/settings/modules/premium_addons.php'); ?>
</div>

<script src="assets/js/module_management.js?v=<?= filemtime(__DIR__ . '/../assets/js/module_management.js') ?>"></script>
