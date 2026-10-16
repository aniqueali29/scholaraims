<?php

$controller = file_get_contents(__DIR__ . '/../student_management/settings/module_management.php');
$catalog = file_get_contents(__DIR__ . '/../student_management/views/settings/modules/catalog_grid.php');
$portal = file_get_contents(__DIR__ . '/../student_management/views/settings/modules/student_portal_access.php');
$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/module_management.css');
$script = file_get_contents(__DIR__ . '/../student_management/assets/js/module_management.js');
$endpoint = file_get_contents(__DIR__ . '/../student_management/settings/save_modules.php');
$service = file_get_contents(__DIR__ . '/../includes/ModuleService.php');

$checks = [
    str_contains($catalog, 'module-config-table'),
    str_contains($catalog, 'id="moduleDetailsModal"'),
    str_contains($portal, 'portal-module-table'),
    str_contains($styles, ".portal-module-table-shell {\n    width: 100%;"),
    str_contains($styles, '.module-table-shell .table-responsive'),
    str_contains($styles, ".module-save-actions .btn-save-settings {\n        width: 100%;"),
    substr_count($controller, 'data-module-action="save-all-settings"') === 1,
    !str_contains($catalog, 'data-module-action="save-settings"'),
    !str_contains($portal, 'data-module-action="save-portal-settings"'),
    str_contains($script, "formData.append('action', 'update_all_modules')"),
    str_contains($endpoint, "\$action === 'update_all_modules'"),
    str_contains($service, 'public function updateAllModules('),
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Module configuration table redesign is incomplete.\n");
    exit(1);
}

echo "Module configuration table redesign check passed.\n";
