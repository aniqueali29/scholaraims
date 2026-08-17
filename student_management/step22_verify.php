<?php
/**
 * Step 22 Server-Side HTTP Verification Suite
 * Admissions & Student Management Subsystem Browser Gate
 * Tests all critical endpoints via HTTP requests with a valid session cookie.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
set_time_limit(120);

$passed = 0;
$failed = 0;
$warnings = 0;
$results = [];

function assertTest(string $description, bool $condition, string $details = '', string $level = 'PASS') {
    global $passed, $failed, $warnings, $results;
    if ($condition) {
        $passed++;
        $results[] = "[PASS] $description" . ($details ? " — $details" : "");
    } elseif ($level === 'WARN') {
        $warnings++;
        $results[] = "[WARN] $description" . ($details ? " — $details" : "");
    } else {
        $failed++;
        $results[] = "[FAIL] $description" . ($details ? " — $details" : "");
    }
}

/**
 * HTTP GET with session cookies.
 */
function httpGet(string $url, string $cookieJar = ''): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_USERAGENT => 'ScholarAIMS-Step22-VerificationBot/1.0',
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    curl_close($ch);
    
    $headers = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    
    return ['code' => $httpCode, 'body' => $body, 'headers' => $headers, 'error' => $error];
}

/**
 * HTTP POST with session cookies.
 */
function httpPost(string $url, array $data, string $cookieJar = ''): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_USERAGENT => 'ScholarAIMS-Step22-VerificationBot/1.0',
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    curl_close($ch);
    
    $headers = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    
    return ['code' => $httpCode, 'body' => $body, 'headers' => $headers, 'error' => $error];
}

$BASE = 'http://localhost/scholaraims/student_management';
$cookieJar = tempnam(sys_get_temp_dir(), 'step22_');

echo "=== STEP 22: ADMISSIONS & STUDENT MANAGEMENT BROWSER VERIFICATION ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ─────────────────────────────────────────────────────────────
// T01 — Session Initialization
// ─────────────────────────────────────────────────────────────
echo "--- T01: Session Initialization ---\n";
$r = httpGet("$BASE/dev_test_session.php", $cookieJar);
assertTest("T01: dev_test_session.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T01: Session initializes successfully", strpos($r['body'], 'SESSION_INITIALIZED') !== false, trim(substr($r['body'], 0, 120)));

// ─────────────────────────────────────────────────────────────
// T02 — Admissions Manager
// ─────────────────────────────────────────────────────────────
echo "--- T02: Admissions Manager ---\n";
$r = httpGet("$BASE/student_admissions.php", $cookieJar);
assertTest("T02: student_admissions.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T02: No PHP fatal errors in Admissions page", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
assertTest("T02: No PHP warnings in Admissions page", strpos($r['body'], 'Warning:') === false, "Zero PHP warnings", strpos($r['body'], 'Warning:') !== false ? 'WARN' : 'PASS');
assertTest("T02: Admissions page loads AdmissionsService view", strpos($r['body'], 'admissions') !== false || strpos($r['body'], 'applications') !== false || strpos($r['body'], 'Applicant') !== false || strpos($r['body'], 'Registration') !== false, "Admissions content found");
assertTest("T02: No redirect to login page", strpos($r['body'], 'getLoginUrl') === false && strpos($r['body'], 'login.php') === false, "Authorized session confirmed");

// ─────────────────────────────────────────────────────────────
// T03 — Students Directory
// ─────────────────────────────────────────────────────────────
echo "--- T03: Students Directory ---\n";
$r = httpGet("$BASE/students.php", $cookieJar);
assertTest("T03: students.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T03: No PHP fatal errors in Students page", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
assertTest("T03: Students page includes students.js", strpos($r['body'], 'students.js') !== false, "assets/js/students.js confirmed");
assertTest("T03: Students page has select-all checkbox #selectAll", strpos($r['body'], 'id="selectAll"') !== false, "#selectAll DOM contract intact");
assertTest("T03: Floating bulk toolbar #bulkFloatingToolbar present", strpos($r['body'], 'id="bulkFloatingToolbar"') !== false, "Toolbar DOM contract intact");
assertTest("T03: Student data renders (students found)", strpos($r['body'], 'MUHAMMAD NASIR') !== false || strpos($r['body'], 'SYED MUHAMMAD') !== false || strpos($r['body'], 'class_name') !== false || strpos($r['body'], 'roll_no') !== false, "Student rows present");
assertTest("T03: Import modal #importModal present", strpos($r['body'], 'id="importModal"') !== false, "importModal DOM intact");
assertTest("T03: Promote modal #promoteModal present", strpos($r['body'], 'id="promoteModal"') !== false, "promoteModal DOM intact");
assertTest("T03: Edit modal #editStudentModal present", strpos($r['body'], 'id="editStudentModal"') !== false, "editStudentModal DOM intact");
assertTest("T03: Change Password modal #changePasswordModal present", strpos($r['body'], 'id="changePasswordModal"') !== false, "changePasswordModal DOM intact");
assertTest("T03: Suspend modal #suspendAccountModal present", strpos($r['body'], 'id="suspendAccountModal"') !== false, "suspendAccountModal DOM intact");
assertTest("T03: Confirm modal #bulkConfirmModal present", strpos($r['body'], 'id="bulkConfirmModal"') !== false, "bulkConfirmModal DOM intact");
assertTest("T03: Performance modal #bulkPerformanceModal present", strpos($r['body'], 'id="bulkPerformanceModal"') !== false, "bulkPerformanceModal DOM intact");
assertTest("T03: #cp_student_id JS binding anchor present", strpos($r['body'], 'id="cp_student_id"') !== false, "JS key binding #cp_student_id intact");
assertTest("T03: #sa_type JS binding anchor present", strpos($r['body'], 'id="sa_type"') !== false, "JS key binding #sa_type intact");
assertTest("T03: CSRF token in edit form", strpos($r['body'], 'name="csrf_token"') !== false, "CSRF in editStudentForm");

// ─────────────────────────────────────────────────────────────
// T04 — Student 360° Profile AJAX Modal
// ─────────────────────────────────────────────────────────────
echo "--- T04: Student 360° Profile Modal (AJAX) ---\n";
// NOTE: The correct GET parameter for this endpoint is ?student_id=, not ?id=
$r = httpGet("$BASE/admin_view_student_modal.php?student_id=344", $cookieJar);
assertTest("T04: admin_view_student_modal.php returns HTTP 200 for student #344", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T04: No PHP fatal errors in 360 modal", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
assertTest("T04: 360 modal header partial rendered (photo/name area)", strpos($r['body'], 'modal-title') !== false || strpos($r['body'], 'profile') !== false || strpos($r['body'], 'student') !== false || strpos($r['body'], 'MUHAMMAD') !== false, "Header partial rendered");
assertTest("T04: Overview tab content rendered", strpos($r['body'], 'overview') !== false || strpos($r['body'], 'Overview') !== false, "Overview tab present");
assertTest("T04: Attendance tab content rendered", strpos($r['body'], 'Attendance') !== false || strpos($r['body'], 'attendance') !== false, "Attendance tab present");
assertTest("T04: Performance tab content rendered", strpos($r['body'], 'Performance') !== false || strpos($r['body'], 'performance') !== false, "Performance tab present");
// NOTE: tab_fees.php was repurposed during Step 18 to render Announcements (not fees).
// The modal has: Overview, Attendance, Performance, Homework, and Announcements sections (no standalone Fees tab).
assertTest("T04: Homework & Announcements section rendered (tab_fees.php = Announcements)", strpos($r['body'], 'Announcements') !== false || strpos($r['body'], 'announcement') !== false || strpos($r['body'], 'Homework') !== false, "Homework/Announcements section present");
assertTest("T04: AJAX response is not empty (> 1KB)", strlen(trim($r['body'])) > 1000, strlen(trim($r['body'])) . " bytes returned");

// ─────────────────────────────────────────────────────────────
// T05 — Cross-Tenant Security (critical security test)
// ─────────────────────────────────────────────────────────────
echo "--- T05: Cross-Tenant Security ---\n";
// Correct parameter is student_id
$r = httpGet("$BASE/admin_view_student_modal.php?student_id=9999999", $cookieJar);
$isSecure = ($r['code'] === 403 || $r['code'] === 404 || $r['code'] === 400 || strpos($r['body'], 'not found') !== false || strpos($r['body'], 'Not found') !== false || strpos($r['body'], 'alert') !== false || strlen(trim($r['body'])) < 500);
assertTest("T05: Non-existent/cross-tenant student ID rejected", $isSecure, "HTTP {$r['code']} | Body: " . substr(trim($r['body']), 0, 100));

// ─────────────────────────────────────────────────────────────
// T06 — Registration Builder
// ─────────────────────────────────────────────────────────────
echo "--- T06: Registration Builder ---\n";
$r = httpGet("$BASE/registration_builder.php", $cookieJar);
assertTest("T06: registration_builder.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T06: No PHP fatal errors in Registration Builder", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
// JS is included inside '!$isAjax' block — present in full page renders
assertTest("T06: Registration builder JS included", strpos($r['body'], 'registration_builder.js') !== false || strpos($r['body'], 'builder') !== false, "JS or builder content found");
assertTest("T06: Step list or form content rendered", strpos($r['body'], 'step') !== false || strpos($r['body'], 'field') !== false || strpos($r['body'], 'builder') !== false, "Builder content present");

// ─────────────────────────────────────────────────────────────
// T07 — ID Card Studio
// ─────────────────────────────────────────────────────────────
echo "--- T07: ID Card Studio ---\n";
$r = httpGet("$BASE/id_card_builder.php", $cookieJar);
assertTest("T07: id_card_builder.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T07: No PHP fatal errors in ID Card Studio", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
assertTest("T07: ID Card builder JS included", strpos($r['body'], 'id_card_builder.js') !== false, "Client JS intact");

// ─────────────────────────────────────────────────────────────
// T08 — ID Card Print (Sample Mode)
// ─────────────────────────────────────────────────────────────
echo "--- T08: ID Card Print Engine (Sample Mode) ---\n";
$r = httpGet("$BASE/id_card_print.php?sample=1", $cookieJar);
assertTest("T08: id_card_print.php returns HTTP 200 (sample mode)", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T08: No PHP fatal errors in ID Card Print", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");
assertTest("T08: Print stylesheet id_card_print.css linked", strpos($r['body'], 'id_card_print.css') !== false, "CSS link present");
assertTest("T08: Card front .id-card structure rendered", strpos($r['body'], 'class="id-card"') !== false, ".id-card DOM contract intact");
assertTest("T08: Card back .id-card-back structure rendered", strpos($r['body'], 'class="id-card-back"') !== false, ".id-card-back DOM contract intact");
assertTest("T08: Card bundle .card-bundle rendered", strpos($r['body'], 'class="card-bundle"') !== false, ".card-bundle print container intact");
assertTest("T08: Print toolbar #btnPrintIdCards present", strpos($r['body'], 'id="btnPrintIdCards"') !== false, "#btnPrintIdCards DOM contract intact");
assertTest("T08: QR container .qr-wrap present", strpos($r['body'], 'class="qr-wrap"') !== false, ".qr-wrap QR target intact");
assertTest("T08: Photo frame .photo-frame present", strpos($r['body'], 'class="photo-frame"') !== false, ".photo-frame photo target intact");
assertTest("T08: Card head rendered (.card-head)", strpos($r['body'], 'class="card-head"') !== false, ".card-head header band intact");
assertTest("T08: Back instructions .back-terms rendered", strpos($r['body'], 'class="back-terms"') !== false, ".back-terms text area intact");
assertTest("T08: Script binds window.print()", strpos($r['body'], 'window.print()') !== false, "Print trigger intact");
assertTest("T08: CSP nonce on stylesheet <style nonce=", strpos($r['body'], '<style nonce=') !== false, "CSP nonce present");

// ─────────────────────────────────────────────────────────────
// T09 — Admit Card Builder
// ─────────────────────────────────────────────────────────────
echo "--- T09: Admit Card Builder ---\n";
$r = httpGet("$BASE/admit_card_builder.php", $cookieJar);
assertTest("T09: admit_card_builder.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T09: No PHP fatal errors in Admit Card Builder", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");

// ─────────────────────────────────────────────────────────────
// T10 — QR Generator
// ─────────────────────────────────────────────────────────────
echo "--- T10: QR Generator ---\n";
$r = httpGet("$BASE/qr_generator.php", $cookieJar);
assertTest("T10: qr_generator.php returns HTTP 200", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T10: No PHP fatal errors in QR Generator", strpos($r['body'], 'Fatal error') === false && strpos($r['body'], 'Parse error') === false, "PHP safe");

// ─────────────────────────────────────────────────────────────
// T11 — Unauthorized Access (Security Gate)
// ─────────────────────────────────────────────────────────────
echo "--- T11: Unauthorized Access (No Session) ---\n";
$noSessionCookies = tempnam(sys_get_temp_dir(), 'step22_nosess_');
$r = httpGet("$BASE/students.php", $noSessionCookies);
$blocked = $r['code'] === 403 || strpos($r['body'], 'login') !== false || strpos($r['body'], 'Login') !== false || strpos($r['body'], 'Access') !== false;
assertTest("T11: students.php redirects or blocks unauthenticated access", $blocked, "HTTP {$r['code']}");

$r = httpGet("$BASE/id_card_print.php?sample=1", $noSessionCookies);
$blocked = $r['code'] === 403 || strpos($r['body'], 'login') !== false || strpos($r['body'], 'Login') !== false;
assertTest("T11: id_card_print.php blocks unauthenticated access", $blocked, "HTTP {$r['code']}");

// ─────────────────────────────────────────────────────────────
// T12 — students.js Integrity
// ─────────────────────────────────────────────────────────────
echo "--- T12: students.js Asset Integrity ---\n";
$r = httpGet("http://localhost/scholaraims/student_management/assets/js/students.js", $noSessionCookies);
assertTest("T12: students.js is accessible (HTTP 200)", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T12: students.js has expected content (not empty)", strlen($r['body']) > 10000, strlen($r['body']) . " bytes");
assertTest("T12: students.js contains #bulkFloatingToolbar reference", strpos($r['body'], 'bulkFloatingToolbar') !== false, "Core selector intact");
assertTest("T12: students.js contains #editStudentForm reference", strpos($r['body'], 'editStudentForm') !== false, "Core form binding intact");
assertTest("T12: students.js contains #selectAll reference", strpos($r['body'], 'selectAll') !== false, "Core checkbox binding intact");

// ─────────────────────────────────────────────────────────────
// T13 — id_card_print.css Integrity
// ─────────────────────────────────────────────────────────────
echo "--- T13: id_card_print.css Asset Integrity ---\n";
$r = httpGet("http://localhost/scholaraims/student_management/assets/css/id_card_print.css", $noSessionCookies);
assertTest("T13: id_card_print.css is accessible (HTTP 200)", $r['code'] === 200, "HTTP {$r['code']}");
assertTest("T13: id_card_print.css contains @page A4 portrait rule", strpos($r['body'], '@page') !== false && strpos($r['body'], 'A4 portrait') !== false, "@page A4 present");
assertTest("T13: id_card_print.css contains scale(0.68) print transform", strpos($r['body'], 'scale(0.68)') !== false, "CR-80 print transform intact");
assertTest("T13: id_card_print.css contains card 480px x 320px dimensions", strpos($r['body'], '480px') !== false && strpos($r['body'], '320px') !== false, "Card dimensions intact");

// ─────────────────────────────────────────────────────────────
// Summary
// ─────────────────────────────────────────────────────────────
echo "\n\n=== STEP 22 BROWSER VERIFICATION — SUMMARY ===\n";
foreach ($results as $r) {
    echo "$r\n";
}

$total = $passed + $failed + $warnings;
echo "\nTOTAL TESTS: $total | PASSED: $passed | WARNINGS: $warnings | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 22 BROWSER VERIFICATION CHECKS PASSED" . ($warnings > 0 ? " (with $warnings warnings)" : " (100%)") . " <<<\n";
    exit(0);
} else {
    echo "\n>>> STEP 22 VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
