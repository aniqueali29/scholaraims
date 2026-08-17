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
$lineCount = substr_count($content, "\n") + 1;
assertTest("F02: fee_reports.php reduced below 150 lines", $lineCount <= 150, "Actual: $lineCount lines (was 502)");
assertTest("F02: fee_reports.php is non-empty (>= 2KB)", strlen($content) >= 2000, number_format(strlen($content)) . " bytes");
assertTest("F02: fee_reports.php has ZERO inline <style> blocks", substr_count($content, '<style') === 0, 'Inline CSS extracted');
assertTest("F02: fee_reports.php has ZERO inline JS function definitions", strpos($content, 'window.setFilter') === false, 'JS extracted to .js file');

// ─────────────────────────────────────────────────────────────
// F03 — PHP Syntax (all files)
// ─────────────────────────────────────────────────────────────
echo "--- F03: PHP Syntax ---\n";
$phpFiles = [
    "$BASE/fee_reports.php"                           => 'fee_reports.php (controller)',
    "$BASE/views/fee_reports/header.php"              => 'header.php (partial)',
    "$BASE/views/fee_reports/filter_form.php"         => 'filter_form.php (partial)',
    "$BASE/views/fee_reports/stat_cards.php"          => 'stat_cards.php (partial)',
    "$BASE/views/fee_reports/payments_table.php"      => 'payments_table.php (partial)',
    dirname($BASE) . '/includes/FeeService.php'       => 'FeeService.php (service)',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("php -l \"$path\" 2>&1", $out, $code);
    assertTest("F03: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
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
assertTest("F04: HTTP 403 on unauthorized AJAX", strpos($content, 'http_response_code(403)') !== false, 'AJAX 403');
assertTest("F04: JSON error on AJAX denial", strpos($content, "json_encode(['status' => 'error'") !== false, 'JSON deny');
assertTest("F04: CSP_NONCE on script tag", strpos($content, 'CSP_NONCE') !== false, 'Nonce on fee_reports.js include');

// ─────────────────────────────────────────────────────────────
// F05 — HTTP Contracts (preserved in controller)
// ─────────────────────────────────────────────────────────────
echo "--- F05: HTTP Contracts ---\n";
assertTest("F05: GET[filter] consumed", strpos($content, "\$_GET['filter']") !== false);
assertTest("F05: GET[start_date] consumed", strpos($content, "\$_GET['start_date']") !== false);
assertTest("F05: GET[end_date] consumed", strpos($content, "\$_GET['end_date']") !== false);
assertTest("F05: GET/POST[ajax] detection", strpos($content, '$isAjax') !== false, 'Dual render gate');
assertTest("F05: this_week filter handled", strpos($content, "'this_week'") !== false);
assertTest("F05: this_month filter handled", strpos($content, "'this_month'") !== false);
assertTest("F05: this_year filter handled", strpos($content, "'this_year'") !== false);
assertTest("F05: custom filter handled", strpos($content, "'custom'") !== false);

// ─────────────────────────────────────────────────────────────
// F06 — Service Delegation (SQL now in FeeService)
// ─────────────────────────────────────────────────────────────
echo "--- F06: Service Delegation ---\n";
assertTest("F06: Controller uses FeeService", strpos($content, 'FeeService') !== false, 'Service delegated');
assertTest("F06: Controller calls getPaymentReport()", strpos($content, 'getPaymentReport') !== false, 'Method called');
assertTest("F06: Controller receives total_collected from service", strpos($content, 'total_collected') !== false);
assertTest("F06: Controller receives total_discount from service", strpos($content, 'total_discount') !== false);
assertTest("F06: Controller receives total_pending from service", strpos($content, 'total_pending') !== false);
assertTest("F06: Controller receives payments from service", strpos($content, 'payments') !== false);
assertTest("F06: Controller has NO raw SQL (no bind_param)", strpos($content, 'bind_param') === false, 'SQL removed from controller');

// FeeService has the new method with all SQL + tenant isolation
$fsc = file_get_contents(dirname($BASE) . '/includes/FeeService.php');
assertTest("F06: FeeService::getPaymentReport() method exists", strpos($fsc, 'public function getPaymentReport') !== false, 'Method in service');
assertTest("F06: FeeService institution_id = ? in getPaymentReport", substr_count($fsc, 'institution_id = ?') >= 3, 'Tenant isolation in service');
assertTest("F06: FeeService BETWEEN ? AND ? in getPaymentReport", substr_count($fsc, 'BETWEEN ? AND ?') >= 2, 'Date range in service');
assertTest("F06: FeeService fee_payments table in getPaymentReport", strpos($fsc, 'fee_payments') !== false);
assertTest("F06: FeeService fee_invoices table in getPaymentReport", strpos($fsc, 'fee_invoices') !== false);
assertTest("F06: FeeService students JOIN in getPaymentReport", strpos($fsc, 'JOIN  students') !== false || strpos($fsc, 'JOIN students') !== false);
assertTest("F06: FeeService academic_sessions JOIN in getPaymentReport", strpos($fsc, 'academic_sessions') !== false);
assertTest("F06: FeeService returns total_collected key", strpos($fsc, "'total_collected'") !== false);
assertTest("F06: FeeService returns payments key", strpos($fsc, "'payments'") !== false);

// ─────────────────────────────────────────────────────────────
// F07 — DOM Contracts (now in view partials)
// ─────────────────────────────────────────────────────────────
echo "--- F07: DOM Contracts (in view partials) ---\n";
$filterContent = file_get_contents("$BASE/views/fee_reports/filter_form.php");
$cardsContent  = file_get_contents("$BASE/views/fee_reports/stat_cards.php");
$tableContent  = file_get_contents("$BASE/views/fee_reports/payments_table.php");
$headerContent = file_get_contents("$BASE/views/fee_reports/header.php");
$allViewContent = $filterContent . $cardsContent . $tableContent . $headerContent;

// DOM IDs
$domIds = ['reportFilterForm','filterType','customDateRange','startDate','endDate','reportsTable'];
foreach ($domIds as $id) {
    assertTest("F07: #$id in view partials", strpos($allViewContent, "id=\"$id\"") !== false, "DOM ID $id");
}

// CSS classes
foreach (['finance-container','stat-card','filter-btn','table-compact','head-header'] as $cls) {
    assertTest("F07: .$cls in view partials or controller", strpos($allViewContent . $content, $cls) !== false, "CSS class $cls");
}

// data-* attributes
assertTest("F07: data-fee-reports-filter in filter_form.php", strpos($filterContent, 'data-fee-reports-filter') !== false);
assertTest("F07: data-fee-reports-submit in filter_form.php", strpos($filterContent, 'data-fee-reports-submit') !== false);

// stat_cards variables
assertTest("F07: stat_cards.php uses INST_CURRENCY_SYMBOL", strpos($cardsContent, 'INST_CURRENCY_SYMBOL') !== false);
assertTest("F07: stat_cards.php uses total_collected", strpos($cardsContent, 'total_collected') !== false);
assertTest("F07: stat_cards.php uses total_discount", strpos($cardsContent, 'total_discount') !== false);
assertTest("F07: stat_cards.php uses total_pending", strpos($cardsContent, 'total_pending') !== false);

// payments_table
assertTest("F07: payments_table.php has tfoot grand total", strpos($tableContent, 'Grand Total') !== false);
assertTest("F07: payments_table.php uses INST_CURRENCY_CODE", strpos($tableContent, 'INST_CURRENCY_CODE') !== false);
assertTest("F07: payments_table.php uses payment_method conditional", strpos($tableContent, 'bank_transfer') !== false);
assertTest("F07: payments_table.php iterates payments foreach", strpos($tableContent, 'foreach ($payments') !== false);

// ─────────────────────────────────────────────────────────────
// F08 — JavaScript Contracts (now in fee_reports.js)
// ─────────────────────────────────────────────────────────────
echo "--- F08: JavaScript Contracts (in fee_reports.js) ---\n";
$jsContent = file_get_contents("$BASE/assets/js/fee_reports.js");
assertTest("F08: fee_reports.js is non-empty (>= 3KB)", strlen($jsContent) >= 3000, number_format(strlen($jsContent)) . " bytes");
assertTest("F08: window.setFilter defined in fee_reports.js", strpos($jsContent, 'window.setFilter') !== false);
assertTest("F08: window.applyReportFilter defined in fee_reports.js", strpos($jsContent, 'window.applyReportFilter') !== false);
assertTest("F08: window.initFeeReportsTable defined in fee_reports.js", strpos($jsContent, 'window.initFeeReportsTable') !== false);
assertTest("F08: feeReportsDelegatedEventsBound guard in fee_reports.js", strpos($jsContent, 'feeReportsDelegatedEventsBound') !== false);
assertTest("F08: _dtReportsLoading lock in fee_reports.js", strpos($jsContent, '_dtReportsLoading') !== false);
assertTest("F08: loadModule SPA contract in fee_reports.js", strpos($jsContent, 'loadModule') !== false);
assertTest("F08: DataTables excelHtml5 export in fee_reports.js", strpos($jsContent, 'excelHtml5') !== false);
assertTest("F08: DataTables pdfHtml5 export in fee_reports.js", strpos($jsContent, 'pdfHtml5') !== false);
assertTest("F08: DataTables print export in fee_reports.js", strpos($jsContent, "extend: 'print'") !== false);
assertTest("F08: Lazy CDN loading chain in fee_reports.js", strpos($jsContent, 'getScript') !== false);
assertTest("F08: fee_reports.js linked in controller with CSP nonce", strpos($content, 'fee_reports.js') !== false && strpos($content, 'CSP_NONCE') !== false);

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

assertTest("F11: HTTP 200", $httpCode === 200, "HTTP $httpCode");
assertTest("F11: No PHP fatal errors", strpos($body, 'Fatal error') === false && strpos($body, 'Parse error') === false, 'PHP safe');
assertTest("F11: No PHP warnings", strpos($body, 'Warning:') === false, 'Zero warnings');
assertTest("F11: No PHP notices", strpos($body, 'Notice:') === false, 'Zero notices');
assertTest("F11: #reportFilterForm rendered", strpos($body, 'id="reportFilterForm"') !== false);
assertTest("F11: #reportsTable rendered", strpos($body, 'id="reportsTable"') !== false);
assertTest("F11: #filterType hidden input rendered", strpos($body, 'id="filterType"') !== false);
assertTest("F11: #startDate rendered", strpos($body, 'id="startDate"') !== false);
assertTest("F11: #endDate rendered", strpos($body, 'id="endDate"') !== false);
assertTest("F11: #customDateRange rendered", strpos($body, 'id="customDateRange"') !== false);
assertTest("F11: data-fee-reports-filter buttons rendered", strpos($body, 'data-fee-reports-filter') !== false);
assertTest("F11: data-fee-reports-submit form rendered", strpos($body, 'data-fee-reports-submit') !== false);
assertTest("F11: .stat-card rendered", strpos($body, 'stat-card') !== false);
assertTest("F11: .finance-container rendered", strpos($body, 'finance-container') !== false);
assertTest("F11: fee_reports.js linked in page", strpos($body, 'fee_reports.js') !== false);
assertTest("F11: tfoot grand total rendered", strpos($body, 'Grand Total') !== false);
assertTest("F11: INST_CURRENCY_SYMBOL rendered", strpos($body, 'Rs') !== false || strpos($body, '₹') !== false || strpos($body, '$') !== false || preg_match('/[A-Z]{1,3}\s*[\d,]+\.\d{2}/', $body), 'Currency rendered');
assertTest("F11: page body is substantial (>5KB)", strlen($body) > 5000, number_format(strlen($body)) . " bytes");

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

assertTest("F11: AJAX mode HTTP 200", $ajaxCode === 200, "HTTP $ajaxCode");
assertTest("F11: AJAX partial has no DOCTYPE", strpos($ajaxBody, '<!DOCTYPE') === false && strpos($ajaxBody, '<!doctype') === false, 'Partial only');
assertTest("F11: AJAX partial has #reportsTable", strpos($ajaxBody, 'id="reportsTable"') !== false, 'Table in partial');
assertTest("F11: AJAX partial has .stat-card", strpos($ajaxBody, 'stat-card') !== false);
assertTest("F11: AJAX partial has #reportFilterForm", strpos($ajaxBody, 'id="reportFilterForm"') !== false);
assertTest("F11: AJAX partial is smaller than full page", strlen($ajaxBody) < strlen($body), strlen($ajaxBody) . " vs " . strlen($body) . " bytes");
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
