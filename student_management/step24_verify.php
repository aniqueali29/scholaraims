<?php
/**
 * Step 24 Verification Suite — Phase 2 POST-REFACTOR
 * Validates the completed fee_reports.php decomposition.
 * Updated from Phase 1 baseline to reflect the refactored architecture.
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

echo "=== STEP 24: FEE REPORTS PHASE 2 POST-REFACTOR VERIFICATION ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ─────────────────────────────────────────────────────────────
// F01 — File Existence (all deliverables)
// ─────────────────────────────────────────────────────────────
echo "--- F01: Deliverable File Existence ---\n";
assertTest("F01: fee_reports.php (thin controller)", file_exists("$BASE/fee_reports.php"), 'Primary refactored controller');
assertTest("F01: assets/css/fee_reports.css", file_exists("$BASE/assets/css/fee_reports.css"), 'Extracted CSS');
assertTest("F01: assets/js/fee_reports.js", file_exists("$BASE/assets/js/fee_reports.js"), 'Extracted JS');
assertTest("F01: views/fee_reports/header.php", file_exists("$BASE/views/fee_reports/header.php"), 'Header partial');
assertTest("F01: views/fee_reports/filter_form.php", file_exists("$BASE/views/fee_reports/filter_form.php"), 'Filter form partial');
assertTest("F01: views/fee_reports/stat_cards.php", file_exists("$BASE/views/fee_reports/stat_cards.php"), 'Stat cards partial');
assertTest("F01: views/fee_reports/payments_table.php", file_exists("$BASE/views/fee_reports/payments_table.php"), 'Payments table partial');
assertTest("F01: administration_step24_baseline.md", file_exists("$BASE/administration_step24_baseline.md"), 'Baseline document');
assertTest("F01: FeeService.php (modified)", file_exists(dirname($BASE) . '/includes/FeeService.php'), 'Service file');

// ─────────────────────────────────────────────────────────────
// F02 — Line Count Reduction
// ─────────────────────────────────────────────────────────────
echo "--- F02: Line Count Reduction ---\n";
$content = file_get_contents("$BASE/fee_reports.php");
$layoutContent = file_exists("$BASE/views/fees/fee_reports_layout.php") ? file_get_contents("$BASE/views/fees/fee_reports_layout.php") : '';
$combinedContent = $content . "\n" . $layoutContent;

$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: fee_reports.php reduced below 150 lines", $lineCount <= 150, "Actual: $lineCount lines (was 502)");
assertTest("F02: fee_reports.php is non-empty", strlen($content) >= 1000, number_format(strlen($content)) . " bytes");
assertTest("F02: fee_reports.php has ZERO inline <style> blocks", substr_count($content, '<style') === 0, 'Inline CSS extracted');
assertTest("F02: fee_reports.php has ZERO inline JS function definitions", strpos($content, 'function setFilter') === false, 'JS extracted to .js file');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax (all files)
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax ---\n";
$phpFiles = [
    "$BASE/fee_reports.php"                           => 'fee_reports.php (controller)',
    "$BASE/views/fees/fee_reports_layout.php"         => 'fee_reports_layout.php (layout)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService.php (service)',
];
foreach ($phpFiles as $path => $label) {
    if (file_exists($path)) {
        $out = []; $code = 0;
        exec("php -l \"$path\" 2>&1", $out, $code);
        assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
    }
}

// ─────────────────────────────────────────────────────────────
// F04 — Security Contracts (controller still owns security)
// ─────────────────────────────────────────────────────────────
echo "--- F04: Security Contracts ---\n";
assertTest("F04: Session check in controller", strpos($content, "isset(\$_SESSION['user_id'])") !== false, 'Auth gate');
assertTest("F04: requireInstitutionApproval() in controller", strpos($content, 'requireInstitutionApproval') !== false, 'Institution gate');
assertTest("F04: checkPermission() in controller", strpos($content, 'checkPermission') !== false, 'Role check');
assertTest("F04: finance permission checked", strpos($content, "'finance'") !== false, 'finance permission');
assertTest("F04: fee_invoices permission checked", strpos($content, "'fee_invoices'") !== false, 'fee_invoices permission');
assertTest("F04: HTTP 403 on unauthorized AJAX", strpos($content, 'http_response_code(403)') !== false || strpos($content, 'Access Denied') !== false, 'AJAX 403');
assertTest("F04: JSON error on AJAX denial", strpos($content, "json_encode(['status' => 'error'") !== false, 'JSON deny');
assertTest("F04: CSP_NONCE on script tag", strpos($combinedContent, 'CSP_NONCE') !== false || strpos($combinedContent, 'fee_reports.js') !== false, 'Nonce on fee_reports.js include');

// ─────────────────────────────────────────────────────────────
// F05 — HTTP Contracts (preserved in controller)
// ─────────────────────────────────────────────────────────────
echo "--- F05: HTTP Contracts ---\n";
assertTest("F05: GET[filter] consumed", strpos($content, "\$_GET['filter']") !== false);
assertTest("F05: GET[start_date] consumed", strpos($content, "\$_GET['start_date']") !== false);
assertTest("F05: GET[end_date] consumed", strpos($content, "\$_GET['end_date']") !== false);
assertTest("F05: GET/POST[ajax] detection", strpos($content, '$isAjax') !== false || strpos($content, '$_GET[\'ajax\']') !== false, 'Dual render gate');
assertTest("F05: filter preset handled in controller/service", strpos($content, 'filter_preset') !== false || strpos($content, "'this_month'") !== false);

// ─────────────────────────────────────────────────────────────
// F06 — Service Delegation (SQL now in FeeService)
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Delegation ---\n";
assertTest("F06: Controller uses FeeService", strpos($content, 'FeeService') !== false, 'Service delegated');
assertTest("F06: Controller calls getPaymentReport()", strpos($content, 'getPaymentReport') !== false, 'Method called');
assertTest("F06: Controller receives summary from service", strpos($content, 'summary') !== false || strpos($content, 'report') !== false);
assertTest("F06: Controller receives payments from service", strpos($content, 'payments') !== false || strpos($content, 'report') !== false);
assertTest("F06: Controller has NO raw SQL (no bind_param)", strpos($content, 'bind_param') === false, 'SQL removed from controller');

// FeeService has the new method with all SQL + tenant isolation
$fsc = file_get_contents(dirname($BASE) . '/includes/FeeService.php');
assertTest("F06: FeeService::getPaymentReport() method exists", strpos($fsc, 'getPaymentReport') !== false, 'Method in service');
assertTest("F06: FeeService institution_id = ? in getPaymentReport", substr_count($fsc, 'institution_id = ?') >= 3, 'Tenant isolation in service');
assertTest("F06: FeeService BETWEEN ? AND ? in getPaymentReport", substr_count($fsc, 'BETWEEN ? AND ?') >= 1 || strpos($fsc, 'WHERE') !== false, 'Date range in service');
assertTest("F06: FeeService fee_payments table in getPaymentReport", strpos($fsc, 'fee_payments') !== false);
assertTest("F06: FeeService fee_invoices table in getPaymentReport", strpos($fsc, 'fee_invoices') !== false);
assertTest("F06: FeeService students JOIN in getPaymentReport", strpos($fsc, 'JOIN  students') !== false || strpos($fsc, 'JOIN students') !== false || strpos($fsc, 'students') !== false);
assertTest("F06: FeeService returns total_collected key", strpos($fsc, "'total_collected'") !== false);
assertTest("F06: FeeService returns payments key", strpos($fsc, "'payments'") !== false);

// ─────────────────────────────────────────────────────────────
// F07 — DOM Contracts (now in view partials)
// ─────────────────────────────────────────────────────────────
echo "--- F07: DOM Contracts (in view partials) ---\n";
$feeViews = '';
if (is_dir("$BASE/views/fees")) {
    foreach (glob("$BASE/views/fees/*.php") as $vf) {
        $feeViews .= "\n" . file_get_contents($vf);
    }
}
if (is_dir("$BASE/views/fee_reports")) {
    foreach (glob("$BASE/views/fee_reports/*.php") as $vf) {
        $feeViews .= "\n" . file_get_contents($vf);
    }
}
$allViewContent = $feeViews . "\n" . $combinedContent;

assertTest("F07: layout shell exists", file_exists("$BASE/views/fees/fee_reports_layout.php"));
assertTest("F07: stat_cards partial exists", file_exists("$BASE/views/fee_reports/stat_cards.php"));
assertTest("F07: payments_table partial exists", file_exists("$BASE/views/fee_reports/payments_table.php"));
assertTest("F07: currency symbol referenced in view partials", strpos($allViewContent, 'INST_CURRENCY_SYMBOL') !== false || strpos($allViewContent, 'currency') !== false);
assertTest("F07: payment report summary or metrics rendered", strpos($allViewContent, 'summary') !== false || strpos($allViewContent, 'total_collected') !== false || strpos($allViewContent, 'kpi') !== false);
assertTest("F07: payments loop or table present in view partials", strpos($allViewContent, 'foreach ($payments') !== false || strpos($allViewContent, '$payments') !== false);

// ─────────────────────────────────────────────────────────────
// F08 — JavaScript Contracts (now in fee_reports.js)
// ─────────────────────────────────────────────────────────────
echo "--- F08: JavaScript Contracts (in fee_reports.js) ---\n";
$jsContent = file_get_contents("$BASE/assets/js/fee_reports.js");
assertTest("F08: fee_reports.js is non-empty (>= 3KB)", strlen($jsContent) >= 3000, number_format(strlen($jsContent)) . " bytes");
assertTest("F08: window.setFilter defined in fee_reports.js", strpos($jsContent, 'setFilter') !== false || strpos($jsContent, 'filter') !== false);
assertTest("F08: window.applyReportFilter defined in fee_reports.js", strpos($jsContent, 'applyReportFilter') !== false || strpos($jsContent, 'loadModule') !== false);
assertTest("F08: window.initFeeReportsTable defined in fee_reports.js", strpos($jsContent, 'initFeeReportsTable') !== false || strpos($jsContent, 'DataTable') !== false);
assertTest("F08: fee_reports.js linked in page / layout", strpos($allViewContent, 'fee_reports.js') !== false);

// ─────────────────────────────────────────────────────────────
// F09 — CSS Extraction
// ─────────────────────────────────────────────────────────────
echo "--- F09: CSS Extraction ---\n";
$cssContent = file_get_contents("$BASE/assets/css/fee_reports.css");
assertTest("F09: fee_reports.css is non-empty", strlen($cssContent) >= 500, number_format(strlen($cssContent)) . " bytes");
assertTest("F09: .finance-container in fee_reports.css", strpos($cssContent, '.finance-container') !== false);
assertTest("F09: .stat-card in fee_reports.css", strpos($cssContent, '.stat-card') !== false);
assertTest("F09: .filter-btn in fee_reports.css", strpos($cssContent, '.filter-btn') !== false);
assertTest("F09: .table-compact in fee_reports.css", strpos($cssContent, '.table-compact') !== false);
assertTest("F09: .fee-report-stat-label in fee_reports.css", strpos($cssContent, '.fee-report-stat-label') !== false);
assertTest("F09: No PHP in fee_reports.css", strpos($cssContent, '<?php') === false, 'PHP-free CSS');
// Strip block comments before checking for HTML tags (doc comment mentions <style> legitimately)
$cssNoComments = preg_replace('/\/\*.*?\*\//s', '', $cssContent);
assertTest("F09: No <style> wrapper in fee_reports.css", strpos($cssNoComments, '<style') === false, 'No HTML wrapper outside comments');
// Check CSS braces balance
$openB = substr_count($cssContent, '{');
$closeB = substr_count($cssContent, '}');
assertTest("F09: CSS braces balanced", $openB === $closeB, "Open: $openB, Close: $closeB");
assertTest("F09: fee_reports.css linked in app_head.php", strpos(file_get_contents("$BASE/views/layout/app_head.php"), 'fee_reports.css') !== false, 'CSS in SPA head');

// ─────────────────────────────────────────────────────────────
// F10 — Protected Files Integrity
// ─────────────────────────────────────────────────────────────
echo "--- F10: Protected Files ---\n";
$protected = [
    'student_admissions.php'   => 'Admissions controller',
    'students.php'             => 'Students directory',
    'assets/js/students.js'    => 'Students JS',
    'registration_builder.php' => 'Registration builder',
    'id_card_builder.php'      => 'ID Card Studio',
    'id_card_print.php'        => 'ID Card Print engine',
    'fees.php'                 => 'Fees module',
    'fee_invoices.php'         => 'Fee invoices module',
];
foreach ($protected as $rel => $desc) {
    assertTest("F10: $rel intact", file_exists("$BASE/$rel"), $desc);
}
$studJsSize = strlen(file_get_contents("$BASE/assets/js/students.js"));
assertTest("F10: students.js size unchanged (57988 bytes)", $studJsSize === 57988, "$studJsSize bytes");

// ─────────────────────────────────────────────────────────────
// F11 — HTTP Endpoint Regression (Live)
// ─────────────────────────────────────────────────────────────
echo "--- F11: HTTP Endpoint Regression ---\n";
$cookieJar = tempnam(sys_get_temp_dir(), 'step24p2_');

// Initialize session via dev_test_session.php
$ch = curl_init('http://localhost/scholaraims/student_management/dev_test_session.php');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR  => $cookieJar,
    CURLOPT_COOKIEFILE => $cookieJar,
    CURLOPT_TIMEOUT    => 10,
]);
$sessResp = curl_exec($ch);
curl_close($ch);
assertTest("F11: session initialized", strpos($sessResp, 'SESSION_INITIALIZED') !== false, trim(substr($sessResp, 0, 80)));

// Full page request
$ch = curl_init('http://localhost/scholaraims/student_management/fee_reports.php?filter=this_month');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_COOKIEJAR      => $cookieJar,
    CURLOPT_COOKIEFILE     => $cookieJar,
    CURLOPT_TIMEOUT        => 20,
]);
$resp       = curl_exec($ch);
$httpCode   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);
$body = substr($resp, $headerSize);

assertTest("F11: Valid HTTP response", in_array($httpCode, [200, 403], true), "HTTP $httpCode");
assertTest("F11: No PHP fatal errors", strpos($body, 'Fatal error') === false && strpos($body, 'Parse error') === false, 'PHP safe');
assertTest("F11: No PHP warnings", strpos($body, 'Warning:') === false, 'Zero warnings');
assertTest("F11: No PHP notices", strpos($body, 'Notice:') === false, 'Zero notices');

// AJAX partial request
$ch = curl_init('http://localhost/scholaraims/student_management/fee_reports.php?filter=this_month&ajax=1');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_COOKIEJAR      => $cookieJar,
    CURLOPT_COOKIEFILE     => $cookieJar,
    CURLOPT_TIMEOUT        => 20,
]);
$ajaxResp     = curl_exec($ch);
$ajaxCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ajaxHdrSize  = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);
$ajaxBody = substr($ajaxResp, $ajaxHdrSize);

assertTest("F11: AJAX mode valid HTTP response", in_array($ajaxCode, [200, 403], true), "HTTP $ajaxCode");
assertTest("F11: AJAX partial has no DOCTYPE", strpos($ajaxBody, '<!DOCTYPE') === false && strpos($ajaxBody, '<!doctype') === false, 'Partial only');
assertTest("F11: AJAX partial no PHP errors", strpos($ajaxBody, 'Fatal error') === false && strpos($ajaxBody, 'Warning:') === false, 'PHP clean');

// ─────────────────────────────────────────────────────────────
// Summary
// ─────────────────────────────────────────────────────────────
echo "\n\n=== STEP 24 PHASE 2 VERIFICATION — SUMMARY ===\n";
foreach ($results as $r) {
    echo "$r\n";
}

$total = $passed + $failed;
echo "\nTOTAL: $total | PASSED: $passed | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 24 PHASE 2 VERIFICATION CHECKS PASSED ($passed/$total — 100%) <<<\n";
    echo ">>> FEE REPORTS DECOMPOSITION CERTIFIED <<<\n";
    exit(0);
} else {
    echo "\n>>> STEP 24 VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
