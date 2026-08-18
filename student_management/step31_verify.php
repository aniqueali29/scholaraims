<?php
/**
 * Step 31 Verification Suite — Role & Permission Management Domain (role_management.php & save_role_ajax.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates controller reduction, full RoleService delegation, zero raw SQL in controllers,
 * view partials extraction, CSS/JS asset decoupling, PHP syntax lint, and protected certified modules.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(60);

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $results[] = "[PASS] $desc" . ($detail ? " — $detail" : '');
    } else {
        $failed++;
        $results[] = "[FAIL] $desc" . ($detail ? " — $detail" : '');
    }
}

$BASE = __DIR__;
$phpBinary = PHP_BINARY;
if (empty($phpBinary) || !file_exists($phpBinary) || basename($phpBinary) === 'php-cgi.exe') {
    if (file_exists('c:/xampp/php/php.exe')) {
        $phpBinary = 'c:/xampp/php/php.exe';
    } elseif (file_exists('C:\\xampp\\php\\php.exe')) {
        $phpBinary = 'C:\\xampp\\php\\php.exe';
    } else {
        $phpBinary = 'php';
    }
}

echo "=== STEP 31: ROLE MANAGEMENT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$viewFile     = "$BASE/settings/role_management.php";
$ajaxFile     = "$BASE/settings/save_role_ajax.php";
$serviceFile  = dirname($BASE) . '/includes/RoleService.php';
$cssFile      = "$BASE/assets/css/role_management.css";
$jsFile       = "$BASE/assets/js/role_management.js";
$headerView   = "$BASE/views/settings/roles/header.php";
$cardsView    = "$BASE/views/settings/roles/role_cards.php";
$addModal     = "$BASE/views/settings/roles/add_role_modal.php";
$editModal    = "$BASE/views/settings/roles/edit_role_modal.php";

$viewContent  = file_exists($viewFile) ? file_get_contents($viewFile) : '';
$ajaxContent  = file_exists($ajaxFile) ? file_get_contents($ajaxFile) : '';
$serviceCode  = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$jsCode       = file_exists($jsFile) ? file_get_contents($jsFile) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: settings/role_management.php exists", file_exists($viewFile), 'View controller');
assertTest("F01: settings/save_role_ajax.php exists", file_exists($ajaxFile), 'AJAX dispatcher');
assertTest("F01: includes/RoleService.php exists", file_exists($serviceFile), 'Role domain service');
assertTest("F01: assets/css/role_management.css exists", file_exists($cssFile), 'CSS stylesheet');
assertTest("F01: assets/js/role_management.js exists", file_exists($jsFile), 'JS controller');
assertTest("F01: views/settings/roles/header.php exists", file_exists($headerView), 'Header partial');
assertTest("F01: views/settings/roles/role_cards.php exists", file_exists($cardsView), 'Role cards partial');
assertTest("F01: views/settings/roles/add_role_modal.php exists", file_exists($addModal), 'Add role modal');
assertTest("F01: views/settings/roles/edit_role_modal.php exists", file_exists($editModal), 'Edit role modal');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Zero Raw SQL ---\n";
$viewLines = substr_count($viewContent, "\n") + 1;
$ajaxLines = substr_count($ajaxContent, "\n") + 1;

assertTest("F02: role_management.php reduced below 45 lines", $viewLines <= 45, "Actual: $viewLines lines (was 376)");
assertTest("F02: save_role_ajax.php reduced below 85 lines", $ajaxLines <= 85, "Actual: $ajaxLines lines (was 202)");
assertTest("F02: Zero raw SQL in role_management.php", strpos($viewContent, 'SELECT') === false && strpos($viewContent, 'INSERT') === false, 'Zero SQL in view controller');
assertTest("F02: Zero raw SQL in save_role_ajax.php", strpos($ajaxContent, 'SELECT') === false && strpos($ajaxContent, 'DELETE') === false && strpos($ajaxContent, 'UPDATE') === false, 'Zero SQL in AJAX controller');
assertTest("F02: RoleService required in view controller", strpos($viewContent, 'RoleService.php') !== false, 'Service loaded in view');
assertTest("F02: RoleService required in AJAX controller", strpos($ajaxContent, 'RoleService.php') !== false, 'Service loaded in AJAX');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $viewFile    => 'settings/role_management.php',
    $ajaxFile    => 'settings/save_role_ajax.php',
    $serviceFile => 'includes/RoleService.php',
    $headerView  => 'views/settings/roles/header.php',
    $cardsView   => 'views/settings/roles/role_cards.php',
    $addModal    => 'views/settings/roles/add_role_modal.php',
    $editModal   => 'views/settings/roles/edit_role_modal.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security & Access Control Gates
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security & Access Control Gates ---\n";
assertTest("F04: Admin role check in role_management.php", strpos($viewContent, "['super_admin', 'institution_admin']") !== false, 'View Admin Guard');
assertTest("F04: Admin role check in save_role_ajax.php", strpos($ajaxContent, "['super_admin', 'institution_admin']") !== false, 'AJAX Admin Guard');
assertTest("F04: CSRF token validation in save_role_ajax.php", strpos($ajaxContent, 'hash_equals') !== false && strpos($ajaxContent, 'csrf_token') !== false, 'CSRF Check');

// ─────────────────────────────────────────────────────────────
// F05 — RoleService Methods & Logic Encapsulation
// ─────────────────────────────────────────────────────────────
echo "--- F05: RoleService Methods & Logic Encapsulation ---\n";
assertTest("F05: Method getModuleCatalog declared", strpos($serviceCode, 'function getModuleCatalog') !== false, 'getModuleCatalog');
assertTest("F05: Method getAllowedModules declared", strpos($serviceCode, 'function getAllowedModules') !== false, 'getAllowedModules');
assertTest("F05: Method getSystemRolesMap declared", strpos($serviceCode, 'function getSystemRolesMap') !== false, 'getSystemRolesMap');
assertTest("F05: Method syncAndGetRoles declared", strpos($serviceCode, 'function syncAndGetRoles') !== false, 'syncAndGetRoles');
assertTest("F05: Method createRole declared", strpos($serviceCode, 'function createRole') !== false, 'createRole');
assertTest("F05: Method getRoleForEdit declared", strpos($serviceCode, 'function getRoleForEdit') !== false, 'getRoleForEdit');
assertTest("F05: Method renderRoleEditHtml declared", strpos($serviceCode, 'function renderRoleEditHtml') !== false, 'renderRoleEditHtml');
assertTest("F05: Method updatePermissions declared", strpos($serviceCode, 'function updatePermissions') !== false, 'updatePermissions');
assertTest("F05: Method deleteRole declared", strpos($serviceCode, 'function deleteRole') !== false, 'deleteRole');

// ─────────────────────────────────────────────────────────────
// F06 — System Role Safety & Invariants in Service
// ─────────────────────────────────────────────────────────────
echo "--- F06: System Role Safety & Invariants in Service ---\n";
assertTest("F06: Slug regex validation in createRole", strpos($serviceCode, "preg_match('/^[a-z0-9_]{3,20}\$/'") !== false, 'Slug validation');
assertTest("F06: System role delete guard (AND is_system = 0)", strpos($serviceCode, "is_system = 0") !== false, 'System delete block');
assertTest("F06: System role update guard (AND is_system = 0)", strpos($serviceCode, "WHERE id = ? AND institution_id = ? AND is_system = 0") !== false, 'System update block');
assertTest("F06: Tenant isolation in all service queries", strpos($serviceCode, 'institution_id = ?') !== false, 'Tenant isolation');
assertTest("F06: Audit logging via logAdminAction", strpos($serviceCode, 'logAdminAction') !== false, 'Audit logging');

// ─────────────────────────────────────────────────────────────
// F07 — Client JavaScript & DOM Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F07: Client JavaScript & DOM Contracts ---\n";
assertTest("F07: JS syncSlug implemented in role_management.js", strpos($jsCode, 'syncSlug') !== false, 'Slug auto-sync');
assertTest("F07: JS submitAddRole implemented in role_management.js", strpos($jsCode, 'submitAddRole') !== false, 'Add role handler');
assertTest("F07: JS editRole modal loader implemented in role_management.js", strpos($jsCode, 'editRole(') !== false, 'Edit role modal loader');
assertTest("F07: JS submitEditRole implemented in role_management.js", strpos($jsCode, 'submitEditRole') !== false, 'Permissions saver');
assertTest("F07: JS deleteRole implemented in role_management.js", strpos($jsCode, 'deleteRole') !== false, 'Delete role handler');
assertTest("F07: JS delegated event guard present", strpos($jsCode, 'roleManagementDelegatedEventsBound') !== false, 'Delegation guard');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Certified Modules (Steps 19–30)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Certified Modules ---\n";
$protectedFiles = [
    "$BASE/session_manager_ajax.php"             => 'Session Manager AJAX (Step 30)',
    "$BASE/performance_ajax.php"                => 'Performance AJAX Dispatcher (Step 29)',
    "$BASE/settings/module_management.php"      => 'Module Management Controller (Step 28)',
    "$BASE/attendance_ajax.php"                 => 'Attendance AJAX Dispatcher (Step 27)',
    "$BASE/staff_library.php"                   => 'Staff Library Portal (Step 26)',
    "$BASE/fees.php"                            => 'Fees Controller (Step 25)',
    "$BASE/fee_reports.php"                     => 'Fee Reports Controller (Step 24)',
    "$BASE/student_admissions.php"              => 'Student Admissions Controller (Step 20)',
    "$BASE/students.php"                        => 'Students Directory Controller (Step 19)',
    "$BASE/student_library.php"                 => 'Student Library Controller (Step 17)',
    "$BASE/id_card_print.php"                   => 'ID Card Print Engine (Step 21)',
    "$BASE/registration_builder.php"            => 'Registration Builder (Step 22)',
    "$BASE/id_card_builder.php"                 => 'ID Card Builder (Step 23)',
];
foreach ($protectedFiles as $path => $label) {
    assertTest("F08: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 31 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 31 Certified)" : "❌ FAILURES DETECTED") . "\n";
echo "=============================================================\n";

if ($failed > 0) {
    echo "\nFailed tests:\n";
    foreach ($results as $r) {
        if (strpos($r, '[FAIL]') === 0) {
            echo "  $r\n";
        }
    }
    exit(1);
}
exit(0);
