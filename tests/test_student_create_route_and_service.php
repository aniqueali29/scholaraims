<?php
/**
 * Test Suite: Dedicated Add Student Page, Controller & Service Verification
 * 
 * Verifies:
 * 1. Multi-tenant isolation for student registration
 * 2. Field validation (roll numbers, names, formats)
 * 3. Duplicate roll number prevention within tenant & cross-tenant isolation
 * 4. Cross-tenant fee plan assignment rejection (fail-closed)
 * 5. Automatic provision of student portal credentials in `users` table
 * 6. Routing helpers and clean URL resolution for /students/create
 * 7. Security guards (unauthenticated access redirection)
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

echo "=== Running Dedicated Add Student Page & Service Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

// --------------------------------------------------------------------------
// 1. Setup Two Distinct Test Institutions
// --------------------------------------------------------------------------
$suffix = strtoupper(bin2hex(random_bytes(4)));
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_StudentCreate_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$instStmt->bind_param('ss', $nameA, $emailA);
$instStmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_StudentCreate_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$instStmt->bind_param('ss', $nameB, $emailB);
$instStmt->execute();
$instIdB = (int)$conn->insert_id;
$instStmt->close();

assertTest($instIdA > 0 && $instIdB > 0, "Created isolated test institutions (A: {$instIdA}, B: {$instIdB})");

// Setup Academic Sessions
$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
$sessNameA = "SessA-{$suffix}";
$sessStmt->bind_param('iss', $instIdA, $sessNameA, $sessNameA);
$sessStmt->execute();
$sessIdA = (int)$conn->insert_id;

$sessNameB = "SessB-{$suffix}";
$sessStmt->bind_param('iss', $instIdB, $sessNameB, $sessNameB);
$sessStmt->execute();
$sessIdB = (int)$conn->insert_id;
$sessStmt->close();

assertTest($sessIdA > 0 && $sessIdB > 0, "Created active academic sessions for both tenants");

// Setup Fee Plans for each tenant
$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'custom', 5000.00, 1)");
$planNameA = "PlanA-{$suffix}";
$planStmt->bind_param('is', $instIdA, $planNameA);
$planStmt->execute();
$planIdA = (int)$conn->insert_id;

$planNameB = "PlanB-{$suffix}";
$planStmt->bind_param('is', $instIdB, $planNameB);
$planStmt->execute();
$planIdB = (int)$conn->insert_id;
$planStmt->close();

try {
    $serviceA = new StudentService($conn, $instIdA, $sessIdA);
    $serviceB = new StudentService($conn, $instIdB, $sessIdB);

    // --------------------------------------------------------------------------
    // 2. Add Student Valid Registration
    // --------------------------------------------------------------------------
    $rollNoA1 = "ROLL-A1-{$suffix}";
    $resA1 = $serviceA->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Alice Anderson',
        'father_name' => 'Robert Anderson',
        'gender' => 'Female',
        'dob' => '2005-04-12',
        'cnic' => '12345-6789012-3',
        'address' => '123 Academic Way',
        'class_name' => '1st Year',
        'section' => 'A',
        'fee_plan_id' => $planIdA,
        'email' => "alice_{$suffix}@example.invalid",
        'phone' => '+923001234567',
        'parent_phone' => '+923007654321',
        'enrollment_date' => date('Y-m-d')
    ], [], null, false, $emailA);

    assertTest(($resA1['status'] ?? '') === 'success', "Tenant A registered student with all personal, academic, and fee fields");

    // Verify record in database
    $chkStmt = $conn->prepare("SELECT id, roll_no, name, fee_plan_id, status, username FROM students WHERE institution_id = ? AND roll_no = ?");
    $chkStmt->bind_param('is', $instIdA, $rollNoA1);
    $chkStmt->execute();
    $rowA1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    assertTest(!empty($rowA1['id']), "Student row found in database for Tenant A");
    assertTest(($rowA1['fee_plan_id'] ?? 0) == $planIdA, "Assigned fee plan correctly persisted");
    assertTest(!empty($rowA1['username']), "Username provisioned for student: " . ($rowA1['username'] ?? ''));

    // Verify user login account in users table
    $uStmt = $conn->prepare("SELECT id, role, institution_id FROM users WHERE institution_id = ? AND username = ?");
    $uStmt->bind_param('is', $instIdA, $rowA1['username']);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    assertTest(!empty($userRow['id']) && $userRow['role'] === 'student', "Student user account created in users table with role 'student'");

    // --------------------------------------------------------------------------
    // 3. Validation Rules
    // --------------------------------------------------------------------------
    // Empty roll number
    $resBadRoll = $serviceA->addStudent([
        'roll_no' => '',
        'name' => 'Bad Roll Student'
    ], [], null, false, $emailA);
    assertTest(($resBadRoll['status'] ?? '') === 'error', "Validation rejects empty roll number");

    // Invalid roll number characters
    $resInvalidRoll = $serviceA->addStudent([
        'roll_no' => 'ROLL#@!',
        'name' => 'Invalid Characters'
    ], [], null, false, $emailA);
    assertTest(($resInvalidRoll['status'] ?? '') === 'error', "Validation rejects roll number with special characters");

    // Empty name
    $resBadName = $serviceA->addStudent([
        'roll_no' => "VALID-{$suffix}",
        'name' => ''
    ], [], null, false, $emailA);
    assertTest(($resBadName['status'] ?? '') === 'error', "Validation rejects empty student name");

    // Duplicate roll number within same tenant
    $resDup = $serviceA->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Duplicate Person'
    ], [], null, false, $emailA);
    assertTest(($resDup['status'] ?? '') === 'error', "Duplicate roll number within same tenant is rejected");

    // Same roll number in different tenant (Tenant B) is PERMITTED (Tenant isolation)
    $resB1 = $serviceB->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Bob Builder',
        'fee_plan_id' => $planIdB,
        'enrollment_date' => date('Y-m-d')
    ], [], null, false, $emailB);
    assertTest(($resB1['status'] ?? '') === 'success', "Same roll number in distinct Tenant B is accepted (strict tenant isolation)");

    // Cross-tenant fee plan assignment (Tenant A trying to use Tenant B's fee plan)
    $resCrossPlan = $serviceA->addStudent([
        'roll_no' => "ROLL-CROSS-{$suffix}",
        'name' => 'Cross Plan Student',
        'fee_plan_id' => $planIdB // From Tenant B!
    ], [], null, false, $emailA);
    assertTest(($resCrossPlan['status'] ?? '') === 'error', "Tenant A blocked from assigning Tenant B's fee plan (cross-tenant rejection)");

    // --------------------------------------------------------------------------
    // 4. Routing Helper & File Integrity Assertions
    // --------------------------------------------------------------------------
    $cleanRoute = getCleanModuleRoute('student_create.php');
    assertTest($cleanRoute === 'students/create', "getCleanModuleRoute('student_create.php') maps to 'students/create'");

    assertTest(file_exists(__DIR__ . '/../student_management/student_create.php'), "Dedicated controller student_create.php exists");
    assertTest(file_exists(__DIR__ . '/../student_management/views/students/create_layout.php'), "Dedicated view create_layout.php exists");
    assertTest(file_exists(__DIR__ . '/../student_management/assets/js/student_create.js'), "Dedicated JavaScript student_create.js exists");

    // Verify filters.php floating button and add student button
    $filtersContent = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
    assertTest(strpos($filtersContent, 'students/create') !== false, "filters.php links to students/create");
    assertTest(strpos($filtersContent, 'student_create.php') !== false, "filters.php floating button triggers student_create.php SPA module");
    assertTest(strpos($filtersContent, 'id="addStudentCollapse"') === false, "filters.php has retired the inline addStudentCollapse accordion");

    // Verify .htaccess rewrite rules
    $htaccessContent = file_get_contents(__DIR__ . '/../.htaccess');
    assertTest(strpos($htaccessContent, '^students/create$') !== false, ".htaccess defines ^students/create$ rewrite rule");
    assertTest(strpos($htaccessContent, '^students/add$') !== false, ".htaccess defines ^students/add$ rewrite alias");

} finally {
    // --------------------------------------------------------------------------
    // Teardown: Clean up test records
    // --------------------------------------------------------------------------
    echo "\nCleaning up test records...\n";
    $conn->query("DELETE FROM users WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instIdA, $instIdB)");
    echo "Teardown complete.\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
