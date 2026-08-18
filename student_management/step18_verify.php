<?php
/**
 * Step 18 Automated Verification Suite — Student 360° Profile Modal Extraction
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

echo "=== STEP 18 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. Check Required Files Exist
$requiredFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php',
    'c:/xampp/htdocs/scholaraims/includes/StudentService.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/header_summary.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_overview.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_attendance.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_performance.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_homework.php',
    'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_fees.php'
];

foreach ($requiredFiles as $file) {
    assertTest("File exists: " . basename($file), file_exists($file), $file);
}

// 2. Syntax Check (php -l)
foreach ($requiredFiles as $file) {
    $output = [];
    $ret = 0;
    exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $ret);
    assertTest("PHP Syntax: " . basename($file), $ret === 0, implode(' ', $output));
}

// 3. Controller Architecture Checks
$controllerContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/admin_view_student_modal.php');

// Verify zero direct SQL calls in controller
$hasDirectSql = preg_match('/\b(SELECT\s|INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM|\$conn->query|\$conn->prepare)\b/i', $controllerContent);
assertTest("Controller has ZERO direct SQL queries", !$hasDirectSql);

// Verify controller calls getStudent360Profile
$callsServiceMethod = strpos($controllerContent, 'getStudent360Profile') !== false;
assertTest("Controller delegates to StudentService::getStudent360Profile()", $callsServiceMethod);

// Verify authentication and permission checks
assertTest("Controller enforces session login check", strpos($controllerContent, "\$_SESSION['user_id']") !== false);
assertTest("Controller enforces checkPermission('students')", strpos($controllerContent, "checkPermission('students')") !== false);
assertTest("Controller enforces requireInstitutionApproval()", strpos($controllerContent, "requireInstitutionApproval") !== false);

// Verify all 6 partials are included in controller / modal layout
$layoutFile = 'c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/modal_layout.php';
$layoutCode = file_exists($layoutFile) ? file_get_contents($layoutFile) : '';
$combinedModal = $controllerContent . "\n" . $layoutCode;

$partials = [
    'header_summary.php',
    'tab_overview.php',
    'tab_attendance.php',
    'tab_performance.php',
    'tab_homework.php',
    'tab_fees.php'
];

foreach ($partials as $p) {
    assertTest("Controller/Layout includes partial: $p", strpos($combinedModal, $p) !== false);
}

// 4. StudentService Verification
$serviceContent = file_get_contents('c:/xampp/htdocs/scholaraims/includes/StudentService.php');
assertTest("StudentService defines getStudent360Profile method", strpos($serviceContent, 'function getStudent360Profile(') !== false);
assertTest("getStudent360Profile enforces institution_id scoping", strpos($serviceContent, '$this->institutionId') !== false);

// 5. DOM & Interactive Hook Integrity
$headerContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/header_summary.php');
assertTest("Print report action selector exists", strpos($headerContent, 'data-student-modal-action="print"') !== false);

$attContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_attendance.php');
assertTest("Attendance chart canvas ID exists", strpos($attContent, 'id="attendanceChart_v2"') !== false);

$perfContent = file_get_contents('c:/xampp/htdocs/scholaraims/student_management/views/students/profile_modal/tab_performance.php');
assertTest("Performance chart canvas ID exists", strpos($perfContent, 'id="performanceChart_v2"') !== false);

// 6. Check Protected Files Integrity
$protectedFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js',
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
    echo "\n>>> ALL STEP 18 VERIFICATION CHECKS PASSED (100%) <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
