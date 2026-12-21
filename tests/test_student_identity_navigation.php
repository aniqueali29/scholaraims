<?php
require_once __DIR__ . '/../includes/RoleService.php';
require_once __DIR__ . '/../includes/GlobalSearchService.php';

function identityCheck(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function identitySidebar(array $grants, string $enabled): string {
    global $institution;
    $institution = ['enabled_modules' => $enabled];
    $_SESSION = ['role' => 'staff', 'permissions' => $grants];
    ob_start();
    require __DIR__ . '/../student_management/views/layout/sidebar.php';
    return ob_get_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$tools = [
    'roll_number_settings' => ['settings', 'Administration & Security', 'core_setup'],
    'id_card_builder' => ['academic', 'Academic Setup', 'id_cards'],
    'qr_generator' => ['academic', 'Academic Setup', 'qr_generator'],
    'admit_card_builder' => ['identity', 'Registration & Examinations', 'exam_results'],
];
$enabled = implode(',', array_column($tools, 2));
foreach ($tools as $key => [$group, $category, $module]) {
    $groups = array_filter(StaffService::PERMISSION_CATEGORIES, fn($keys) => in_array($key, $keys, true));
    identityCheck(array_keys($groups) === [$category], "Wrong staff category for $key");
    identityCheck(in_array($key, RoleService::getPermissionCategories()[$category], true), "Wrong role category for $key");
    $html = identitySidebar([$key], $enabled);
    $links = array_column(GlobalSearchService::searchModules('', $institution), 'url');
    foreach ($tools as $target => $_) {
        $route = "$target.php";
        $attr = 'data-module="' . $route . '"';
        identityCheck(substr_count($html, $attr) === (int)($target === $key), "Unexpected sidebar access to $target for $key");
        identityCheck(in_array($route, $links, true) === ($target === $key), "Unexpected search access to $target for $key");
    }
    $before = explode('data-module="' . $key . '.php"', $html)[0];
    preg_match_all('/data-group="([^"]+)"/', $before, $matches);
    identityCheck(end($matches[1]) === $group, "Wrong sidebar group for $key");
    $disabled = implode(',', array_diff(explode(',', $enabled), [$module]));
    $html = identitySidebar([$key], $disabled);
    identityCheck(!checkPermission($key) && !str_contains($html, "$key.php"), "Disabled module still visible for $key");
    identityCheck(!in_array("$key.php", array_column(GlobalSearchService::searchModules('', $institution), 'url'), true), "Disabled search result for $key");
}
identityCheck(!in_array('roll_number_settings', RoleService::getAssignablePermissions('admin', ['all']), true), 'Roll settings must be protected');
identityCheck(in_array('roll_number_settings', RoleService::getAssignablePermissions('super_admin', ['all']), true), 'Super admin must be able to delegate roll settings');
identityCheck(!RoleService::canManagePermissionSet('students,roll_number_settings', 'admin', ['all']), 'Protected access must survive delegated edits');
identityCheck(!isset(StaffService::assignableCategories('admin', ['all'])['Administration & Security']), 'Protected cards must be hidden');
identityCheck(StaffService::assignableCategories('staff', ['qr_generator']) === ['Academic Setup' => ['qr_generator']], 'Only assignable cards should appear');
$expectedCards = array_map(static fn($keys) => RolePermissionCatalog::canonicalGrants($keys), StaffService::PERMISSION_CATEGORIES);
identityCheck(StaffService::assignableCategories('super_admin', ['all']) === $expectedCards, 'Super admin must retain all canonical staff cards');
session_abort();
echo "Student identity navigation and permissions passed.\n";
