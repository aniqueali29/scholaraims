<?php
/**
 * Step 21 Comprehensive Subsystem Quality Gate & Verification Suite
 * Domain: Admissions, Student Directory, Registration Builder, ID Card Studio & Student Tooling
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

echo "=== STEP 21: ADMISSIONS & STUDENT MANAGEMENT SUBSYSTEM QUALITY GATE ===\n\n";

// 1. Controllers & Endpoints Inventory
$controllers = [
    'student_management/student_admissions.php' => 'Admissions Management Controller',
    'student_management/students.php' => 'Student Directory Controller',
    'student_management/admin_view_student_modal.php' => 'Student 360 Profile AJAX Controller',
    'student_management/registration_builder.php' => 'Public Registration Form Builder Controller',
    'student_management/id_card_builder.php' => 'Student ID Card Studio Controller',
    'student_management/id_card_print.php' => 'ID Card Print Engine & Document Generator',
    'student_management/admit_card_builder.php' => 'Examination Admit Card Builder Controller',
    'student_management/qr_generator.php' => 'Bulk QR / Barcode Generator Controller'
];

foreach ($controllers as $relPath => $desc) {
    $fullPath = 'c:/xampp/htdocs/scholaraims/' . $relPath;
    assertTest("Controller exists: $desc", file_exists($fullPath), $relPath);
}

// 2. Services & Security Helpers Inventory
$services = [
    'includes/AdmissionsService.php' => 'Admissions Domain Service',
    'includes/StudentService.php' => 'Student Management Domain Service',
    'includes/RegistrationService.php' => 'Registration Builder Domain Service',
    'includes/IdCardService.php' => 'ID Card Studio Domain Service',
    'includes/AdmitCardService.php' => 'Admit Card Domain Service',
    'includes/QrService.php' => 'QR Code Domain Service',
    'includes/student_security_helpers.php' => 'Student Security & Validation Helpers'
];

foreach ($services as $relPath => $desc) {
    $fullPath = 'c:/xampp/htdocs/scholaraims/' . $relPath;
    assertTest("Service/Helper exists: $desc", file_exists($fullPath), $relPath);
}

// 3. View Partials Sub-Namespaces Inventory
$viewDirectories = [
    'c:/xampp/htdocs/scholaraims/student_management/views/admissions' => 6,
    'c:/xampp/htdocs/scholaraims/student_management/views/students' => 3,
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal' => 6,
    'c:/xampp/htdocs/scholaraims/student_management/views/students/modals' => 9,
    'c:/xampp/htdocs/scholaraims/student_management/views/students/id_card' => 4,
    'c:/xampp/htdocs/scholaraims/student_management/views/registration' => 4,
    'c:/xampp/htdocs/scholaraims/student_management/views/id_cards' => 4,
    'c:/xampp/htdocs/scholaraims/student_management/views/admit_cards' => 3,
    'c:/xampp/htdocs/scholaraims/student_management/views/tools/qr_generator' => 3
];

$allViewFiles = [];
foreach ($viewDirectories as $dir => $expectedMin) {
    $files = glob($dir . '/*.php');
    $count = count($files);
    assertTest("View directory exists & populated: " . basename($dir), $count >= $expectedMin, "Found $count partials");
    $allViewFiles = array_merge($allViewFiles, $files);
}

// 4. PHP Syntax Checks (php -l) across ALL Subsystem Files
$allPhpFiles = array_merge(
    array_map(function($f) { return 'c:/xampp/htdocs/scholaraims/' . $f; }, array_keys($controllers)),
    array_map(function($f) { return 'c:/xampp/htdocs/scholaraims/' . $f; }, array_keys($services)),
    $allViewFiles
);

$syntaxFailures = 0;
foreach ($allPhpFiles as $file) {
    $output = [];
    $ret = 0;
    exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $ret);
    if ($ret !== 0) {
        $syntaxFailures++;
        assertTest("Syntax check: " . basename($file), false, implode(' ', $output));
    }
}
if ($syntaxFailures === 0) {
    assertTest("All " . count($allPhpFiles) . " PHP files passed syntax linting (php -l)", true, "0 syntax errors");
}

// 5. Security & Isolation Audit across Controllers
foreach ($controllers as $relPath => $desc) {
    $fullPath = 'c:/xampp/htdocs/scholaraims/' . $relPath;
    $content = file_get_contents($fullPath);
    
    // Auth check
    assertTest("Auth check present in " . basename($relPath), strpos($content, "\$_SESSION['user_id']") !== false);
    
    // Institution approval / tenant scoping
    $hasInstScoping = preg_match('/(requireInstitutionApproval|checkInstitutionApproval)/', $content);
    assertTest("Institution scoping present in " . basename($relPath), (bool)$hasInstScoping);
    
    // Dynamic RBAC Permission check
    $hasRbac = preg_match('/checkPermission\([\'"][a-zA-Z0-9_]+[\'"]\)/', $content);
    assertTest("RBAC permission check present in " . basename($relPath), (bool)$hasRbac);
}

// 6. Client Assets Verification
$clientAssets = [
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/student_admissions.js',
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js',
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/registration_builder.js',
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/id_card_builder.js',
    'c:/xampp/htdocs/scholaraims/student_management/assets/css/id_card_print.css'
];

foreach ($clientAssets as $asset) {
    assertTest("Client Asset exists: " . basename($asset), file_exists($asset), filesize($asset) . " bytes");
}

echo "\n--- VERIFICATION SUMMARY ---\n";
foreach ($results as $res) {
    echo "$res\n";
}

echo "\nTOTAL TESTS: " . ($passed + $failed) . " | PASSED: $passed | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 21 SUBSYSTEM QUALITY GATE CHECKS PASSED (100%) <<<\n";
    exit(0);
} else {
    echo "\n>>> QUALITY GATE FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
