<?php
/**
 * Step 20 Automated Verification Suite — ID Card Print Template Extraction
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $description, bool $condition, string $details = '') {
    global $passed, $failed, $results;
    if ($condition) {
        $passed++;
        $results[] = "[PASS] $description" . ($details ? " ($details)" : "");
    } else {
        $failed++;
        $results[] = "[FAIL] $description" . ($details ? " ($details)" : "");
    }
}

echo "=== STEP 20 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. Check Required Files Exist
$requiredFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/id_card_print.php',
    'c:/xampp/htdocs/scholaraims/student_management/id_card_print_step20_baseline.md',
    'c:/xampp/htdocs/scholaraims/student_management/assets/css/id_card_print.css',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_toolbar.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_front.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_back.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_scripts.php'
];

foreach ($requiredFiles as $file) {
    assertTest("File exists: " . basename($file), file_exists($file), $file);
}

// 2. Syntax Check (php -l)
$phpFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/id_card_print.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_toolbar.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_front.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_back.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_scripts.php'
];

foreach ($phpFiles as $file) {
    $output = [];
    $ret = 0;
    exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $ret);
    assertTest("PHP Syntax: " . basename($file), $ret === 0, implode(' ', $output));
}

// 3. Controller Architecture Checks
$controllerContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/id_card_print.php');
$layoutFile = 'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/id_card_print_layout.php';
$layoutContent = file_exists($layoutFile) ? file_get_contents($layoutFile) : '';
$combinedContent = $controllerContent . "\n" . $layoutContent;

// Verify all 4 partials are included in controller / layout
$partials = [
    'print_toolbar.php',
    'card_front.php',
    'card_back.php',
    'print_scripts.php'
];

foreach ($partials as $p) {
    assertTest("Controller/Layout includes partial: $p", strpos($combinedContent, $p) !== false);
}

// Verify controller/layout references extracted stylesheet
assertTest("Controller/Layout references assets/css/id_card_print.css", strpos($combinedContent, 'assets/css/id_card_print.css') !== false);

// 4. Security & Tenant Isolation Checks
assertTest("Controller enforces session login check", strpos($controllerContent, "\$_SESSION['user_id']") !== false);
assertTest("Controller enforces checkPermission('id_card_builder')", strpos($controllerContent, "checkPermission('id_card_builder')") !== false);
assertTest("Controller enforces requireInstitutionApproval()", strpos($controllerContent, "requireInstitutionApproval") !== false);
assertTest("Controller enforces CSRF token validation", strpos($controllerContent, "hash_equals") !== false || strpos($controllerContent, "csrf") !== false);
assertTest("Controller/Service enforces tenant isolation", strpos($controllerContent, "inst_id") !== false || strpos($controllerContent, "institution") !== false);

// 5. Print CSS & Physical Dimension Contracts
$cssContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/assets/css/id_card_print.css');

assertTest("CSS defines @page A4 portrait with 5mm margin", strpos($cssContent, '@page') !== false && strpos($cssContent, 'size: A4 portrait') !== false && strpos($cssContent, 'margin: 5mm') !== false);
assertTest("CSS defines card print scale(0.68)", strpos($cssContent, 'scale(0.68)') !== false);
assertTest("CSS defines card dimensions (480px x 320px)", strpos($cssContent, 'width: 480px') !== false && strpos($cssContent, 'height: 320px') !== false);
assertTest("CSS defines photo frame dimensions (96px x 116px)", strpos($cssContent, 'width: 96px') !== false && strpos($cssContent, 'height: 116px') !== false);
assertTest("CSS defines QR box dimensions (100px x 100px)", strpos($cssContent, 'width: 100px') !== false && strpos($cssContent, 'height: 100px') !== false);
assertTest("CSS defines card-bundle page-break rules", strpos($cssContent, '.card-bundle') !== false && strpos($cssContent, 'page-break-inside: avoid') !== false);

// 6. DOM Contracts across Partials
$frontContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_front.php');
assertTest("Front card element .id-card present", strpos($frontContent, 'class="id-card"') !== false);
assertTest("Front card header .card-head present", strpos($frontContent, 'class="card-head"') !== false);
assertTest("Front card photo frame .photo-frame present", strpos($frontContent, 'class="photo-frame"') !== false);
assertTest("Front card QR container .qr-wrap present", strpos($frontContent, 'class="qr-wrap"') !== false);

$backContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/card_back.php');
assertTest("Back card element .id-card-back present", strpos($backContent, 'class="id-card-back"') !== false);
assertTest("Back card instructions .back-terms present", strpos($backContent, 'class="back-terms"') !== false);
assertTest("Back card footer .back-foot present", strpos($backContent, 'class="back-foot"') !== false);

$toolbarContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_toolbar.php');
assertTest("Print button #btnPrintIdCards present in toolbar", strpos($toolbarContent, 'id="btnPrintIdCards"') !== false);

$scriptsContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/id_card/print_scripts.php');
assertTest("Print script binds window.print() to button", strpos($scriptsContent, 'window.print()') !== false);

// 7. Protected Files Integrity
$protectedFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js',
    'c:/xampp/htdocs/scholaraims/student_management/students.php',
    'c:/xampp/htdocs/scholaraims/student_management/student_admissions.php',
    'c:/xampp/htdocs/scholaraims/student_management/registration_builder.php',
    'c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php',
    'c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php',
    'c:/xampp/htdocs/scholaraims/includes/RegistrationService.php',
    'c:/xampp/htdocs/scholaraims/includes/IdCardService.php'
];

foreach ($protectedFiles as $pf) {
    assertTest("Protected file exists: " . basename($pf), file_exists($pf), $pf);
}

echo "\n--- VERIFICATION SUMMARY ---\n";
foreach ($results as $res) {
    echo "$res\n";
}

echo "\nTOTAL TESTS: " . ($passed + $failed) . " | PASSED: $passed | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 20 VERIFICATION CHECKS PASSED (100%) <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
