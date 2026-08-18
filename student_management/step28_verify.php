<?php
/**
 * Step 28 Verification Suite — Module Management (settings/module_management.php)
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates deliverable files, controller slimming, service layer delegation (ModuleService),
 * CSS/JS extraction, view partials, DOM contracts, PHP syntax, and protected files.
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

echo "=== STEP 28: MODULE MANAGEMENT POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$mainFile      = "$BASE/settings/module_management.php";
$saveFile      = "$BASE/settings/save_modules.php";
$installFile   = "$BASE/settings/install_addon.php";
$removeFile    = "$BASE/settings/remove_addon.php";
$serviceFile   = dirname($BASE) . '/includes/ModuleService.php';
$cssFile       = "$BASE/assets/css/module_management.css";
$jsFile        = "$BASE/assets/js/module_management.js";
$headerPartial = "$BASE/views/settings/modules/header.php";
$gridPartial   = "$BASE/views/settings/modules/catalog_grid.php";
$addonPartial  = "$BASE/views/settings/modules/premium_addons.php";

$content       = file_exists($mainFile) ? file_get_contents($mainFile) : '';
$serviceCode   = file_exists($serviceFile) ? file_get_contents($serviceFile) : '';
$cssCode       = file_exists($cssFile) ? file_get_contents($cssFile) : '';
$jsCode        = file_exists($jsFile) ? file_get_contents($jsFile) : '';
$gridCode      = file_exists($gridPartial) ? file_get_contents($gridPartial) : '';
$addonCode     = file_exists($addonPartial) ? file_get_contents($addonPartial) : '';

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: settings/module_management.php (controller)", file_exists($mainFile), 'Primary view controller');
assertTest("F01: includes/ModuleService.php (service)", file_exists($serviceFile), 'Domain service');
assertTest("F01: assets/css/module_management.css (stylesheet)", file_exists($cssFile), 'Extracted stylesheet');
assertTest("F01: assets/js/module_management.js (controller)", file_exists($jsFile), 'Extracted JS client');
assertTest("F01: views/settings/modules/header.php (partial)", file_exists($headerPartial), 'Header partial');
assertTest("F01: views/settings/modules/catalog_grid.php (partial)", file_exists($gridPartial), 'Catalog grid partial');
assertTest("F01: views/settings/modules/premium_addons.php (partial)", file_exists($addonPartial), 'Premium addons partial');
assertTest("F01: settings/save_modules.php (AJAX handler)", file_exists($saveFile), 'Save AJAX handler');
assertTest("F01: settings/remove_addon.php (AJAX handler)", file_exists($removeFile), 'Remove AJAX handler');
assertTest("F01: settings/install_addon.php (installer)", file_exists($installFile), 'Install handler');

// ─────────────────────────────────────────────────────────────
// F02 — Controller Slimming & Zero Raw SQL
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Slimming & Service Delegation ---\n";
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: module_management.php reduced below 60 lines", $lineCount <= 60, "Actual: $lineCount lines (was 549)");
assertTest("F02: module_management.php has zero inline <style> tags", strpos($content, '<style') === false, 'CSS decoupled');
assertTest("F02: module_management.php has zero inline <script> blocks", strpos($content, '<script nonce') === false, 'JS decoupled');
assertTest("F02: module_management.php has zero raw SQL queries", strpos($content, '$conn->query(') === false && strpos($content, '$conn->prepare(') === false, 'Zero SQL in controller');
assertTest("F02: ModuleService required in controller", strpos($content, 'ModuleService.php') !== false, 'Service loaded');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    $mainFile      => 'settings/module_management.php',
    $serviceFile   => 'includes/ModuleService.php',
    $saveFile      => 'settings/save_modules.php',
    $removeFile    => 'settings/remove_addon.php',
    $installFile   => 'settings/install_addon.php',
    $headerPartial => 'views/settings/modules/header.php',
    $gridPartial   => 'views/settings/modules/catalog_grid.php',
    $addonPartial  => 'views/settings/modules/premium_addons.php',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security & Tenant Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security & Tenant Contracts ---\n";
assertTest("F04: Session login required", strpos($content, "isset(\$_SESSION['user_id'])") !== false, 'Auth check');
assertTest("F04: checkPermission('module_management') enforced", strpos($content, "checkPermission('module_management')") !== false, 'Permission check');
assertTest("F04: requireInstitutionApproval() enforced", strpos($content, 'requireInstitutionApproval') !== false, 'Institution validation');
assertTest("F04: CSRF token input field rendered in partial", strpos($addonCode, 'id="csrf_token_val"') !== false, 'CSRF hidden field');
assertTest("F04: SPA / AJAX routing check present", strpos($content, "defined('APP_SHELL_LOADED')") !== false, 'SPA check');
assertTest("F04: Anti-lockout rule enforced in ModuleService (students retained)", strpos($serviceCode, "!in_array('students', \$validated, true)") !== false, 'Anti-lockout invariant');

// ─────────────────────────────────────────────────────────────
// F05 — ModuleService Domain Methods & Catalog (13 Core Modules)
// ─────────────────────────────────────────────────────────────
echo "--- F05: ModuleService Methods & Catalog ---\n";
$methods = [
    'getModuleCatalog'      => 'Returns 13-module catalog',
    'getParentModuleMap'    => 'Returns sub-module parent mapping',
    'getAllowedModuleSlugs' => 'Returns whitelist of 34 slugs',
    'getEnabledModules'     => 'Parses enabled modules string',
    'updateEnabledModules'  => 'Validates and persists module updates',
    'removeAddon'           => 'Removes addon package and resets flag'
];
foreach ($methods as $methodName => $methodDesc) {
    assertTest("F05: Method ModuleService::{$methodName}() declared", strpos($serviceCode, "function {$methodName}") !== false, $methodDesc);
}

$expectedModules = [
    'students', 'attendance', 'performance', 'finance', 'academics', 'registration', 
    'admit_cards', 'id_cards', 'qr_generator', 'announcements', 'core_setup', 'timetable', 'library'
];
foreach ($expectedModules as $modKey) {
    assertTest("F05: Catalog contains '$modKey'", strpos($serviceCode, "'$modKey' => [") !== false, "Module: $modKey");
}

// ─────────────────────────────────────────────────────────────
// F06 — DOM & UI Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F06: DOM & UI Contracts ---\n";
assertTest("F06: Save Settings button exists", strpos(file_get_contents($headerPartial), 'data-module-action="save-settings"') !== false, 'Save button');
assertTest("F06: Addon upload card trigger exists", strpos($addonCode, 'data-module-action="trigger-addon-upload"') !== false, 'Addon upload trigger');
assertTest("F06: File upload input exists (#addonZip)", strpos($addonCode, 'id="addonZip"') !== false, 'Upload input element');
assertTest("F06: Module toggle class present (.module-toggle)", strpos($gridCode, 'class="form-check-input module-toggle"') !== false, 'Toggle switch class');
assertTest("F06: Dynamic icon styling applied", strpos($gridCode, 'style="<?= $iconStyle ?>"') !== false, 'Dynamic icon colors');

// ─────────────────────────────────────────────────────────────
// F07 — Client JavaScript & CSS Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F07: JavaScript & CSS Contracts ---\n";
assertTest("F07: saveModuleSettings function in JS", strpos($jsCode, 'function saveModuleSettings') !== false, 'Save handler');
assertTest("F07: handlePluginUpload function in JS", strpos($jsCode, 'function handlePluginUpload') !== false, 'Upload handler');
assertTest("F07: updateDependencyUI function in JS", strpos($jsCode, 'function updateDependencyUI') !== false, 'Dependency handler');
assertTest("F07: removeAddon function in JS", strpos($jsCode, 'function removeAddon') !== false, 'Remove addon handler');
assertTest("F07: Delegated event binding guard in JS", strpos($jsCode, 'window.moduleManagementDelegatedEventsBound') !== false, 'SPA event guard');
assertTest("F07: CSS contains .module-card rules", strpos($cssCode, '.module-card') !== false, 'Card CSS rule');
assertTest("F07: CSS contains responsive mobile media query", strpos($cssCode, '@media (max-width: 576px)') !== false, 'Responsive CSS');

// ─────────────────────────────────────────────────────────────
// F08 — Protected Files Integrity (Steps 24–27)
// ─────────────────────────────────────────────────────────────
echo "--- F08: Protected Files Integrity ---\n";
$protectedFiles = [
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
echo "STEP 28 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 28 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
