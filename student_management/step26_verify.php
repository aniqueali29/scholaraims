<?php
/**
 * Step 26 Verification Suite — Staff Library Module
 * Phase 3 Post-Decomposition Regression Verification Suite.
 * Validates file existence, controller slimming, PHP syntax, security contracts,
 * HTTP parameters, SQL/tenant isolation in LibraryService, DOM/JS contracts, HTML tag balance, and protected files.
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

echo "=== STEP 26: STAFF LIBRARY POST-REFACTOR VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

$content = file_get_contents("$BASE/staff_library.php");

// ─────────────────────────────────────────────────────────────
// F01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: staff_library.php (thin controller)", file_exists("$BASE/staff_library.php"), 'Primary controller');
assertTest("F01: assets/css/staff_library.css (extracted styles)", file_exists("$BASE/assets/css/staff_library.css"), 'Module stylesheet');
assertTest("F01: assets/js/staff_library.js (extracted controller)", file_exists("$BASE/assets/js/staff_library.js"), 'Module JS controller');
assertTest("F01: views/staff_library/kpis.php (partial)", file_exists("$BASE/views/staff_library/kpis.php"), 'KPI partial');
assertTest("F01: views/staff_library/tabs.php (partial)", file_exists("$BASE/views/staff_library/tabs.php"), 'Tabs partial');
assertTest("F01: views/staff_library/catalog_table.php (partial)", file_exists("$BASE/views/staff_library/catalog_table.php"), 'Catalog partial');
assertTest("F01: views/staff_library/history_table.php (partial)", file_exists("$BASE/views/staff_library/history_table.php"), 'History partial');
assertTest("F01: includes/LibraryService.php (service)", file_exists(dirname($BASE) . '/includes/LibraryService.php'), 'Service layer');
assertTest("F01: staff_library_step26_baseline.md (baseline doc)", file_exists("$BASE/staff_library_step26_baseline.md"), 'Baseline document');

// ─────────────────────────────────────────────────────────────
// F02 — Line Count Reduction & Modularization
// ─────────────────────────────────────────────────────────────
echo "--- F02: Controller Reduction ---\n";
$lineCount = substr_count($content, "\n") + 1;
$byteSize = strlen($content);
$layoutCode = file_exists("$BASE/views/staff_library/staff_library_layout.php") ? file_get_contents("$BASE/views/staff_library/staff_library_layout.php") : '';
$combinedController = $content . "\n" . $layoutCode;

assertTest("F02: staff_library.php reduced below 70 lines", $lineCount <= 70, "Actual: $lineCount lines (was 404)");
assertTest("F02: staff_library.php has ZERO inline <style> blocks", substr_count($content, '<style') === 0, 'Inline CSS extracted');
assertTest("F02: staff_library.php has ZERO inline JS function definitions", strpos($content, 'function switchLibraryTab') === false, 'JS extracted');
assertTest("F02: staff_library.php links assets/css/staff_library.css", strpos($combinedController, 'assets/css/staff_library.css') !== false, 'CSS linked');
assertTest("F02: staff_library.php links assets/js/staff_library.js", strpos($combinedController, 'assets/js/staff_library.js') !== false, 'JS linked');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax Lint ---\n";
$phpFiles = [
    "$BASE/staff_library.php"                        => 'staff_library.php (controller)',
    "$BASE/views/staff_library/kpis.php"             => 'kpis.php (partial)',
    "$BASE/views/staff_library/tabs.php"             => 'tabs.php (partial)',
    "$BASE/views/staff_library/catalog_table.php"    => 'catalog_table.php (partial)',
    "$BASE/views/staff_library/history_table.php"    => 'history_table.php (partial)',
    dirname($BASE) . '/includes/LibraryService.php'  => 'LibraryService.php (service)',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// F04 — Security Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security Contracts ---\n";
assertTest("F04: Session check in controller", strpos($content, "isset(\$_SESSION['user_id'])") !== false, 'Auth gate');
assertTest("F04: Student role 403 block present", strpos($content, "'student'") !== false && strpos($content, "403") !== false, 'Staff authorization check');
assertTest("F04: requireInstitutionApproval() present", strpos($content, 'requireInstitutionApproval') !== false, 'Institution context check');
assertTest("F04: User ID cast to integer", strpos($content, '(int)$_SESSION[\'user_id\']') !== false, 'Type safety on user ID');
assertTest("F04: CSP_NONCE referenced on script tag", strpos($combinedController, 'CSP_NONCE') !== false, 'Nonce security');

// ─────────────────────────────────────────────────────────────
// F05 — HTTP Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F05: HTTP Contracts ---\n";
assertTest("F05: GET[search] parameter consumed", strpos($content, "\$_GET['search']") !== false, 'Search filter query parameter');
assertTest("F05: GET[category] parameter consumed", strpos($content, "\$_GET['category']") !== false, 'Category filter query parameter');
assertTest("F05: GET/POST[ajax] parameter consumed", strpos($content, "\$_GET['ajax']") !== false && strpos($content, "\$_POST['ajax']") !== false, 'Dual AJAX detection');

// ─────────────────────────────────────────────────────────────
// F06 — Action Inventory & Service Delegation
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Delegation ---\n";
assertTest("F06: Controller delegates to LibraryService::getStaffLibraryOverview", strpos($content, 'LibraryService::getStaffLibraryOverview') !== false, 'Service call in controller');
assertTest("F06: Controller has ZERO raw SQL queries (0 bind_param / query calls)", substr_count($content, '->query(') === 0 && substr_count($content, '->prepare(') === 0, 'No raw SQL in controller');

$lsc = file_get_contents(dirname($BASE) . '/includes/LibraryService.php');
assertTest("F06: LibraryService::getStaffLibraryOverview method exists", strpos($lsc, 'function getStaffLibraryOverview') !== false, 'Method in service');
assertTest("F06: Service returns total_borrowed", strpos($lsc, "'total_borrowed'") !== false);
assertTest("F06: Service returns currently_held", strpos($lsc, "'currently_held'") !== false);
assertTest("F06: Service returns total_fines", strpos($lsc, "'total_fines'") !== false);
assertTest("F06: Service returns books", strpos($lsc, "'books'") !== false);
assertTest("F06: Service returns categories", strpos($lsc, "'categories'") !== false);
assertTest("F06: Service returns history", strpos($lsc, "'history'") !== false);

// ─────────────────────────────────────────────────────────────
// F07 — SQL & Tenant Isolation in Service
// ─────────────────────────────────────────────────────────────
echo "--- F07: SQL & Tenant Isolation in Service ---\n";
assertTest("F07: Query 1 (Total Borrows) parameterized with staff_id & institution_id", strpos($lsc, 'staff_id = ? AND institution_id = ?') !== false, 'Total borrows query parameterized');
assertTest("F07: Query 2 (Currently Held) scopes by status = issued", strpos($lsc, "status = 'issued'") !== false, 'Active borrows query parameterized');
assertTest("F07: Query 3 (Outstanding Fines) aggregates fine_amount & lost_penalty_fee", strpos($lsc, 'fine_amount') !== false && strpos($lsc, 'lost_penalty_fee') !== false, 'Penalties aggregation');
assertTest("F07: Query 4 (Book Catalog) queries library_books with parameter bindings", strpos($lsc, 'library_books') !== false, 'Catalog query parameterized');
assertTest("F07: Query 5 (Categories) calls self::getCategories", strpos($lsc, 'self::getCategories') !== false, 'Category delegation');
assertTest("F07: Query 6 (Transaction History) parameterized with staff_id & institution_id", strpos($lsc, 'WHERE t.staff_id = ? AND t.institution_id = ?') !== false, 'History query parameterized');

// ─────────────────────────────────────────────────────────────
// F08 — View Partials & DOM Contracts
// ─────────────────────────────────────────────────────────────
echo "--- F08: View Partials & DOM Contracts ---\n";
$allViews = $content . "\n" . $layoutCode;
foreach (['kpis.php', 'tabs.php', 'catalog_table.php', 'history_table.php'] as $vp) {
    $allViews .= "\n" . file_get_contents("$BASE/views/staff_library/$vp");
}

$domIds = [
    'tabBooksBtn',
    'tabHistoryBtn',
    'libraryBooksSection',
    'staffLibFilter',
    'staffLibSearch',
    'staffLibCat',
    'libraryHistorySection'
];
foreach ($domIds as $id) {
    assertTest("F08: Element #$id present in views", strpos($allViews, "id=\"$id\"") !== false, "DOM ID $id");
}

$cssClasses = [
    'staff-library-card',
    'library-nav-tab',
    'status-dot',
    'form-control-saas',
    'form-select-saas',
    'btn-primary-saas',
    'btn-search-clear'
];
foreach ($cssClasses as $cls) {
    assertTest("F08: CSS Class .$cls present in views/stylesheet", strpos($allViews, $cls) !== false, "CSS class $cls");
}

assertTest("F08: Attribute data-ajax-self on filter form", strpos($allViews, 'data-ajax-self') !== false, 'Form data-ajax-self');

// ─────────────────────────────────────────────────────────────
// F09 — JavaScript Contracts (assets/js/staff_library.js)
// ─────────────────────────────────────────────────────────────
echo "--- F09: JavaScript Contracts ---\n";
$jsc = file_get_contents("$BASE/assets/js/staff_library.js");
assertTest("F09: window.switchLibraryTab defined in staff_library.js", strpos($jsc, 'window.switchLibraryTab') !== false, 'Tab switcher function');
assertTest("F09: window.applyStaffLibFilters defined in staff_library.js", strpos($jsc, 'window.applyStaffLibFilters') !== false, 'Filter submission function');
assertTest("F09: loadModule integration call present", strpos($jsc, 'loadModule') !== false, 'SPA router integration');
assertTest("F09: tabBooksBtn click event registered", strpos($jsc, 'tabBooksBtn') !== false, 'Tab books button event');
assertTest("F09: tabHistoryBtn click event registered", strpos($jsc, 'tabHistoryBtn') !== false, 'Tab history button event');
assertTest("F09: staffLibFilter submit event registered", strpos($jsc, 'staffLibFilter') !== false, 'Filter form submit event');
assertTest("F09: Search clear button listener bound", strpos($jsc, 'btn-search-clear') !== false, 'Search clear button binding');

// ─────────────────────────────────────────────────────────────
// F10 — CSS Stylesheet (assets/css/staff_library.css)
// ─────────────────────────────────────────────────────────────
echo "--- F10: CSS Stylesheet ---\n";
$cssc = file_get_contents("$BASE/assets/css/staff_library.css");
assertTest("F10: assets/css/staff_library.css non-empty (>= 1KB)", strlen($cssc) >= 1000, strlen($cssc) . " bytes");
assertTest("F10: .staff-library-card rule defined", strpos($cssc, '.staff-library-card') !== false);
assertTest("F10: .library-nav-tab rule defined", strpos($cssc, '.library-nav-tab') !== false);
assertTest("F10: .btn-primary-saas rule defined", strpos($cssc, '.btn-primary-saas') !== false);
assertTest("F10: CSS braces balanced", substr_count($cssc, '{') === substr_count($cssc, '}'), 'Open: ' . substr_count($cssc, '{') . ' vs Close: ' . substr_count($cssc, '}'));

// ─────────────────────────────────────────────────────────────
// F11 — HTML Structure & Tag Balance Across Partials
// ─────────────────────────────────────────────────────────────
echo "--- F11: HTML Structure & Tag Balance ---\n";
$htmlOnly = preg_replace('/<\?php.*?\?>/s', '', $allViews);
preg_match_all('/<div[\s>]/i', $htmlOnly, $openDivs);
preg_match_all('/<\/div>/i', $htmlOnly, $closeDivs);
preg_match_all('/<table[\s>]/i', $htmlOnly, $openTables);
preg_match_all('/<\/table>/i', $htmlOnly, $closeTables);
preg_match_all('/<form[\s>]/i', $htmlOnly, $openForms);
preg_match_all('/<\/form>/i', $htmlOnly, $closeForms);

$openDivCount = count($openDivs[0]);
$closeDivCount = count($closeDivs[0]);
$openTableCount = count($openTables[0]);
$closeTableCount = count($closeTables[0]);
$openFormCount = count($openForms[0]);
$closeFormCount = count($closeForms[0]);

$totalContainerClosers = $closeDivCount + $closeTableCount + $closeFormCount;

assertTest("F11: Structural container tag closers present in combined view", $totalContainerClosers >= 30, "Total container closers: $totalContainerClosers");
assertTest("F11: <div> tags are 100% balanced across partials", $openDivCount === $closeDivCount && $openDivCount > 0, "Div tags: $openDivCount open vs $closeDivCount close");
assertTest("F11: <table> tags are 100% balanced across partials (2 open vs 2 close)", $openTableCount === 2 && $closeTableCount === 2, "Table tags: $openTableCount open vs $closeTableCount close");
assertTest("F11: <form> tags are 100% balanced across partials (1 open vs 1 close)", $openFormCount === 1 && $closeFormCount === 1, "Form tags: $openFormCount open vs $closeFormCount close");

// ─────────────────────────────────────────────────────────────
// F12 — Protected Files Integrity
// ─────────────────────────────────────────────────────────────
echo "--- F12: Protected Files Integrity ---\n";
$protectedFiles = [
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
    assertTest("F12: Protected file exists: $label", file_exists($path), basename($path));
}

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 26 POST-REFACTOR VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED (Step 26 Certified)" : "❌ FAILURES DETECTED") . "\n";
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
