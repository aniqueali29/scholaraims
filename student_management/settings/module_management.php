<?php
/**
 * ScholarAIMS - Module Management Controller
 * Thin view assembler delegating catalog retrieval to ModuleService and rendering modular partials.
 */

require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../includes/app_context.php');
require_once('../../includes/ModuleService.php');

// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// ACCESS CONTROL: Allow authorized staff with 'module_management' permission.
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
if (!checkPermission('module_management')) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['status' => 'error', 'message' => 'You do not have permission to access Module Configuration.']));
    }
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

// Get enabled modules and catalog via ModuleService
$enabled_modules = ModuleService::getEnabledModules($institution);
$all_modules = ModuleService::getModuleCatalog();
$student_portal_modules = ModuleService::getStudentPortalModuleCatalog();
$enabled_student_portal_modules = ModuleService::getEnabledStudentPortalModules($institution);

if (!$isAjax && !isset($_SERVER['HTTP_X_REQUESTED_WITH']) && !defined('APP_SHELL_LOADED')) {
    header("Location: ../index.php?module=settings/module_management.php");
    exit();
}
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists(__DIR__ . '/../assets/css/page_header.css') ? filemtime(__DIR__ . '/../assets/css/page_header.css') : time() ?>">
<link rel="stylesheet" href="assets/css/module_management.css?v=<?= filemtime(__DIR__ . '/../assets/css/module_management.css') ?>">

<div class="sa-module-page">
    <?php require_once(__DIR__ . '/../views/settings/modules/header.php'); ?>
    <?php require_once(__DIR__ . '/../views/settings/modules/catalog_grid.php'); ?>
    <?php require_once(__DIR__ . '/../views/settings/modules/student_portal_access.php'); ?>
    <div class="module-save-actions">
        <button type="button" class="btn btn-primary rounded-pill btn-save-settings" data-module-action="save-all-settings">
            <i class="ti ti-device-floppy"></i> Save Module Configuration
        </button>
    </div>
    <?php require_once(__DIR__ . '/../views/settings/modules/premium_addons.php'); ?>
</div>

<script src="assets/js/module_management.js?v=<?= filemtime(__DIR__ . '/../assets/js/module_management.js') ?>"></script>
