<?php
/**
 * ScholarAIMS - Role & Designation Management Tab Persistence Test Suite
 *
 * Verifies:
 * 1. Default load with no $_GET['tab'] -> Authority Roles is active (SSR).
 * 2. Load with $_GET['tab'] = 'designations' -> Staff Designation Master is active (SSR).
 * 3. Load with $_GET['tab'] = 'roles' -> Authority Roles is active (SSR).
 * 4. Load with invalid $_GET['tab'] = 'abc' -> falls back to Authority Roles active (SSR).
 * 5. role_management.js contains all required persistence handlers and contracts:
 *    - Allowed tabs array ['roles', 'designations']
 *    - localStorage key 'scholaraims.roleManagement.activeTab'
 *    - URL parameter synchronization via replaceState and pushState
 *    - browser popstate listener for back/forward navigation
 *    - shown.bs.tab and click handlers for user tab transitions
 *    - auto-initialization via initRoleManagementTabs
 */

echo "========================================================================" . PHP_EOL;
echo "   ScholarAIMS Role Management Tab Persistence Verification Suite       " . PHP_EOL;
echo "========================================================================" . PHP_EOL;

$errors = [];

function assertTest(bool $condition, string $message): void {
    global $errors;
    if (!$condition) {
        $errors[] = $message;
        echo "  [FAIL] $message" . PHP_EOL;
    } else {
        echo "  [PASS] $message" . PHP_EOL;
    }
}

// -----------------------------------------------------------------------------
// Test Case 1: SSR Render with NO query parameter (Default should be 'roles')
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Test Group 1: Server-Side Rendering (SSR) Active States ---" . PHP_EOL;

$_GET = [];
$roles = [
    ['id' => 1, 'role_name' => 'Teacher', 'role_slug' => 'teacher', 'is_system' => 1, 'default_designation' => 'Teacher', 'permissions' => '[]', 'module_permissions' => '[]']
];
$staff_counts = ['teacher' => 2];
$full_modules_list = [];
$total_roles = 1;
$system_roles_count = 1;
$custom_roles_count = 0;
$total_staff_assigned = 2;
$total_designations = 5;
$active_designations_count = 5;
$designations = [];

ob_start();
include __DIR__ . '/../student_management/views/settings/roles/role_cards.php';
$htmlDefault = ob_get_clean();

$docDefault = new DOMDocument();
@$docDefault->loadHTML($htmlDefault);
$xpathDefault = new DOMXPath($docDefault);

$rolesBtn = $xpathDefault->query("//button[@id='tab-roles-btn']")->item(0);
$desigBtn = $xpathDefault->query("//button[@id='tab-designations-btn']")->item(0);
$rolesPane = $xpathDefault->query("//div[@id='tab-roles-pane']")->item(0);
$desigPane = $xpathDefault->query("//div[@id='tab-designations-pane']")->item(0);

assertTest($rolesBtn !== null, "Roles tab button (#tab-roles-btn) exists in DOM");
assertTest($desigBtn !== null, "Designations tab button (#tab-designations-btn) exists in DOM");
assertTest($rolesBtn && str_contains($rolesBtn->getAttribute('class'), 'active'), "Default: #tab-roles-btn has 'active' class");
assertTest($rolesBtn && $rolesBtn->getAttribute('aria-selected') === 'true', "Default: #tab-roles-btn has aria-selected='true'");
assertTest($rolesPane && str_contains($rolesPane->getAttribute('class'), 'show active'), "Default: #tab-roles-pane has 'show active' class");
assertTest($desigBtn && !str_contains($desigBtn->getAttribute('class'), 'active'), "Default: #tab-designations-btn does NOT have 'active' class");
assertTest($desigBtn && $desigBtn->getAttribute('aria-selected') === 'false', "Default: #tab-designations-btn has aria-selected='false'");
assertTest($desigPane && !str_contains($desigPane->getAttribute('class'), 'show active'), "Default: #tab-designations-pane does NOT have 'show active' class");

// -----------------------------------------------------------------------------
// Test Case 2: SSR Render with ?tab=designations
// -----------------------------------------------------------------------------
$_GET = ['tab' => 'designations'];
ob_start();
include __DIR__ . '/../student_management/views/settings/roles/role_cards.php';
$htmlDesig = ob_get_clean();

$docDesig = new DOMDocument();
@$docDesig->loadHTML($htmlDesig);
$xpathDesig = new DOMXPath($docDesig);

$rolesBtn2 = $xpathDesig->query("//button[@id='tab-roles-btn']")->item(0);
$desigBtn2 = $xpathDesig->query("//button[@id='tab-designations-btn']")->item(0);
$rolesPane2 = $xpathDesig->query("//div[@id='tab-roles-pane']")->item(0);
$desigPane2 = $xpathDesig->query("//div[@id='tab-designations-pane']")->item(0);

assertTest($desigBtn2 && str_contains($desigBtn2->getAttribute('class'), 'active'), "?tab=designations: #tab-designations-btn has 'active' class");
assertTest($desigBtn2 && $desigBtn2->getAttribute('aria-selected') === 'true', "?tab=designations: #tab-designations-btn has aria-selected='true'");
assertTest($desigPane2 && str_contains($desigPane2->getAttribute('class'), 'show active'), "?tab=designations: #tab-designations-pane has 'show active' class");
assertTest($rolesBtn2 && !str_contains($rolesBtn2->getAttribute('class'), 'active'), "?tab=designations: #tab-roles-btn does NOT have 'active' class");
assertTest($rolesBtn2 && $rolesBtn2->getAttribute('aria-selected') === 'false', "?tab=designations: #tab-roles-btn has aria-selected='false'");
assertTest($rolesPane2 && !str_contains($rolesPane2->getAttribute('class'), 'show active'), "?tab=designations: #tab-roles-pane does NOT have 'show active' class");

// -----------------------------------------------------------------------------
// Test Case 3: SSR Render with ?tab=roles
// -----------------------------------------------------------------------------
$_GET = ['tab' => 'roles'];
ob_start();
include __DIR__ . '/../student_management/views/settings/roles/role_cards.php';
$htmlRoles = ob_get_clean();

$docRoles = new DOMDocument();
@$docRoles->loadHTML($htmlRoles);
$xpathRoles = new DOMXPath($docRoles);

$rolesBtn3 = $xpathRoles->query("//button[@id='tab-roles-btn']")->item(0);
$desigBtn3 = $xpathRoles->query("//button[@id='tab-designations-btn']")->item(0);
assertTest($rolesBtn3 && str_contains($rolesBtn3->getAttribute('class'), 'active'), "?tab=roles: #tab-roles-btn has 'active' class");
assertTest($desigBtn3 && !str_contains($desigBtn3->getAttribute('class'), 'active'), "?tab=roles: #tab-designations-btn is NOT active");

// -----------------------------------------------------------------------------
// Test Case 4: SSR Render with invalid ?tab=abc (falls back to 'roles')
// -----------------------------------------------------------------------------
$_GET = ['tab' => 'abc'];
ob_start();
include __DIR__ . '/../student_management/views/settings/roles/role_cards.php';
$htmlInvalid = ob_get_clean();

$docInvalid = new DOMDocument();
@$docInvalid->loadHTML($htmlInvalid);
$xpathInvalid = new DOMXPath($docInvalid);

$rolesBtn4 = $xpathInvalid->query("//button[@id='tab-roles-btn']")->item(0);
$desigBtn4 = $xpathInvalid->query("//button[@id='tab-designations-btn']")->item(0);
assertTest($rolesBtn4 && str_contains($rolesBtn4->getAttribute('class'), 'active'), "Invalid ?tab=abc: falls back to #tab-roles-btn active");
assertTest($desigBtn4 && !str_contains($desigBtn4->getAttribute('class'), 'active'), "Invalid ?tab=abc: #tab-designations-btn is NOT active");

// -----------------------------------------------------------------------------
// Test Group 2: JavaScript Contract & Implementation Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Test Group 2: Client JavaScript Contracts (role_management.js) ---" . PHP_EOL;

$jsContent = file_get_contents(__DIR__ . '/../student_management/assets/js/role_management.js');

assertTest(
    str_contains($jsContent, "const ROLE_MGMT_TAB_STORAGE_KEY = 'scholaraims.roleManagement.activeTab';"),
    "Defines scoped storage key 'scholaraims.roleManagement.activeTab'"
);

assertTest(
    str_contains($jsContent, "const ROLE_MGMT_ALLOWED_TABS = ['roles', 'designations'];"),
    "Restricts allowed tabs strictly to ['roles', 'designations']"
);

assertTest(
    str_contains($jsContent, "function getResolvedRoleTab()"),
    "Implements getResolvedRoleTab() query-param-first fallback function"
);

assertTest(
    str_contains($jsContent, "function updateRoleTabUrl("),
    "Implements updateRoleTabUrl() to update URL query param without full page reload"
);

assertTest(
    str_contains($jsContent, "window.history.pushState") && str_contains($jsContent, "window.history.replaceState"),
    "Uses both window.history.pushState and replaceState appropriately"
);

assertTest(
    str_contains($jsContent, "function handleRoleTabPopState("),
    "Implements handleRoleTabPopState() for browser back/forward history traversal"
);

assertTest(
    str_contains($jsContent, "window.addEventListener('popstate', handleRoleTabPopState, true);"),
    "Registers popstate listener with capture to manage in-module tab transitions"
);

assertTest(
    str_contains($jsContent, "document.addEventListener('shown.bs.tab',"),
    "Listens to Bootstrap shown.bs.tab event on #roleMgmtTabs"
);

assertTest(
    str_contains($jsContent, "function initRoleManagementTabs()"),
    "Implements initRoleManagementTabs() for initial mounting and loadModule lifecycle"
);

assertTest(
    str_contains($jsContent, "window.initRoleManagementTabs = initRoleManagementTabs;"),
    "Exposes initRoleManagementTabs on window for lifecycle re-entrancy"
);

// -----------------------------------------------------------------------------
// Summary
// -----------------------------------------------------------------------------
echo PHP_EOL . "========================================================================" . PHP_EOL;
if (empty($errors)) {
    echo "🎉 ALL TAB PERSISTENCE TEST CASES PASSED SUCCESSFULLY!" . PHP_EOL;
    exit(0);
} else {
    echo "❌ SOME TESTS FAILED (" . count($errors) . " failures):" . PHP_EOL;
    foreach ($errors as $err) {
        echo "  - " . $err . PHP_EOL;
    }
    exit(1);
}
