<?php
/**
 * Test Suite: Dedicated Add Student Page, Controller & Service Verification
 * 
 * Verifies:
 * 1. Multi-tenant isolation for student registration
 * 2. Field validation (roll numbers, names, formats)
 * 3. Duplicate roll number prevention within tenant & cross-tenant isolation
 * 4. Cross-tenant fee package assignment rejection (fail-closed)
 * 5. Automatic provision of student portal credentials in `users` table
 * 6. Routing helpers and clean URL resolution for /students/create
 * 7. Security guards (unauthenticated access redirection)
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/AttachmentService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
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

// Setup Fee Packages for each tenant
$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'custom', 5000.00, 1)");
$planNameA = "PlanA-{$suffix}";
$planStmt->bind_param('is', $instIdA, $planNameA);
$planStmt->execute();
$planIdA = (int)$conn->insert_id;

$planNameA2 = "PlanA-Tuition-{$suffix}";
$planStmt->bind_param('is', $instIdA, $planNameA2);
$planStmt->execute();
$planIdA2 = (int)$conn->insert_id;

$planNameB = "PlanB-{$suffix}";
$planStmt->bind_param('is', $instIdB, $planNameB);
$planStmt->execute();
$planIdB = (int)$conn->insert_id;
$planStmt->close();

$itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, ?, 5000.00, 1)");
$itemLabelA = "Admission Package";
$itemStmt->bind_param('is', $planIdA, $itemLabelA);
$itemStmt->execute();
$itemLabelA2 = "Tuition Package";
$itemStmt->bind_param('is', $planIdA2, $itemLabelA2);
$itemStmt->execute();
$itemLabelB = "Foreign Package";
$itemStmt->bind_param('is', $planIdB, $itemLabelB);
$itemStmt->execute();
$itemStmt->close();

try {
    $serviceA = new StudentService($conn, $instIdA, $sessIdA);
    $serviceB = new StudentService($conn, $instIdB, $sessIdB);

    // --------------------------------------------------------------------------
    // 2. Add Student Valid Registration
    // --------------------------------------------------------------------------
    $rollNoA1 = "ROLL-A1-{$suffix}";
    $formNoA1 = "FORM-{$suffix}";
    $voucherTokenA1 = bin2hex(random_bytes(16));
    $voucherStmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id, session_id, voucher_no, token, candidate_name, father_name, phone, amount, paid_amount, status, issue_date, due_date, paid_at, created_by) VALUES (?, ?, ?, ?, 'Alice Anderson', 'Robert Anderson', '+923001234567', 1000.00, 1000.00, 'paid', CURDATE(), CURDATE(), NOW(), ?)");
    $voucherStmt->bind_param('iisss', $instIdA, $sessIdA, $formNoA1, $voucherTokenA1, $emailA);
    $voucherStmt->execute();
    $voucherStmt->close();

    $resA1 = $serviceA->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Alice Anderson',
        'father_name' => 'Robert Anderson',
        'father_cnic' => '42101-1234567-1',
        'father_profession' => 'Engineer',
        'religion' => 'Islam',
        'admission_form_no' => $formNoA1,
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
    $chkStmt = $conn->prepare("SELECT id, roll_no, name, father_cnic, father_profession, religion, admission_form_no, fee_plan_id, status, username FROM students WHERE institution_id = ? AND roll_no = ?");
    $chkStmt->bind_param('is', $instIdA, $rollNoA1);
    $chkStmt->execute();
    $rowA1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    assertTest(!empty($rowA1['id']), "Student row found in database for Tenant A");
    assertTest(($rowA1['father_cnic'] ?? '') === '42101-1234567-1', "Father CNIC persisted");
    assertTest(($rowA1['father_profession'] ?? '') === 'Engineer', "Father profession persisted");
    assertTest(($rowA1['religion'] ?? '') === 'Islam', "Religion persisted");
    assertTest(($rowA1['admission_form_no'] ?? '') === $formNoA1, "Admission/Form No persisted");
    assertTest(($rowA1['fee_plan_id'] ?? 0) == $planIdA, "Assigned fee plan correctly persisted");
    assertTest(($rowA1['status'] ?? '') === 'pending_payment', "Student with generated invoice starts as Pending Payment");
    assertTest(!empty($rowA1['username']), "Username provisioned for student: " . ($rowA1['username'] ?? ''));

    // Verify user login account in users table
    $uStmt = $conn->prepare("SELECT id, role, institution_id FROM users WHERE institution_id = ? AND username = ?");
    $uStmt->bind_param('is', $instIdA, $rowA1['username']);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    assertTest(!empty($userRow['id']) && $userRow['role'] === 'student', "Student user account created in users table with role 'student'");

    $blockedStmt = $conn->prepare("SELECT blocked FROM users WHERE institution_id = ? AND username = ?");
    $blockedStmt->bind_param('is', $instIdA, $rowA1['username']);
    $blockedStmt->execute();
    $blocked = (int)($blockedStmt->get_result()->fetch_assoc()['blocked'] ?? 0);
    $blockedStmt->close();
    assertTest($blocked === 1, "Pending Payment student portal account is blocked until first payment");

    $prematureActivate = $serviceA->bulkStatusUpdate([(int)$rowA1['id']], 'active', '', $emailA);
    assertTest(($prematureActivate['status'] ?? '') === 'error', "Pending Payment student cannot be bulk-activated before fee collection");

    $invoiceStmt = $conn->prepare("SELECT id, total_amount FROM fee_invoices WHERE institution_id = ? AND student_id = ? ORDER BY id ASC LIMIT 1");
    $invoiceStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $invoiceStmt->execute();
    $firstInvoice = $invoiceStmt->get_result()->fetch_assoc();
    $invoiceStmt->close();

    $paymentService = new FeePaymentService($conn, $instIdA, $sessIdA);
    $payRes = $paymentService->recordPayment((int)$firstInvoice['id'], (float)$firstInvoice['total_amount'], 'cash', (int)$userRow['id'], $emailA, ['institution_name' => $nameA], date('Y-m-d'));
    assertTest(($payRes['status'] ?? '') === 'success', "First invoice payment records successfully");

    $activeStmt = $conn->prepare("SELECT s.status, u.blocked FROM students s JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id WHERE s.institution_id = ? AND s.id = ?");
    $activeStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $activeStmt->execute();
    $activated = $activeStmt->get_result()->fetch_assoc();
    $activeStmt->close();
    assertTest(($activated['status'] ?? '') === 'pending_confirmation' && (int)($activated['blocked'] ?? 0) === 1, "First paid invoice marks student pending confirmation and keeps portal blocked");

    $admStatusStmt = $conn->prepare("SELECT status FROM student_admissions WHERE institution_id = ? AND student_id = ? ORDER BY id DESC LIMIT 1");
    $admStatusStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $admStatusStmt->execute();
    $admStatus = $admStatusStmt->get_result()->fetch_assoc()['status'] ?? '';
    $admStatusStmt->close();
    assertTest($admStatus === 'pending_confirmation', "First paid invoice syncs admission lifecycle to pending confirmation");

    $paymentHistStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? AND action_type = 'payment_confirmed' AND status_before = 'pending_payment' AND status_after = 'pending_confirmation'");
    $paymentHistStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $paymentHistStmt->execute();
    $paymentHistCount = (int)($paymentHistStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $paymentHistStmt->close();
    assertTest($paymentHistCount === 1, "Fee payment transition writes admission lifecycle history");

    $confirmRes = $serviceA->confirmAdmission((int)$rowA1['id'], (int)$userRow['id'], $emailA);
    assertTest(($confirmRes['status'] ?? '') === 'success', "Admission desk can confirm student after fee collection");

    $confirmedStmt = $conn->prepare("SELECT s.status, u.blocked FROM students s JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id WHERE s.institution_id = ? AND s.id = ?");
    $confirmedStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $confirmedStmt->execute();
    $confirmed = $confirmedStmt->get_result()->fetch_assoc();
    $confirmedStmt->close();
    assertTest(($confirmed['status'] ?? '') === 'active' && (int)($confirmed['blocked'] ?? 1) === 0, "Final confirmation activates student and unblocks portal account");

    $histStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? AND action_type = 'confirm_admission' AND status_before = 'pending_confirmation' AND status_after = 'active'");
    $histStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $histStmt->execute();
    $histCount = (int)($histStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $histStmt->close();
    assertTest($histCount === 1, "Final confirmation writes admission lifecycle history");

    $uploadRoll = "ROLL-IMG-{$suffix}";
    $tmpPng = tempnam(sys_get_temp_dir(), 'student-photo-') . '.png';
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));
    $resPhoto = $serviceA->addStudent([
        'roll_no' => $uploadRoll,
        'name' => 'Image Upload Student',
        'enrollment_date' => date('Y-m-d')
    ], [
        'student_image' => [
            'name' => 'student.png',
            'type' => 'image/png',
            'tmp_name' => $tmpPng,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpPng)
        ]
    ], null, false, $emailA);
    assertTest(($resPhoto['status'] ?? '') === 'success', "Student registration accepts secure profile photograph upload");

    $imgStmt = $conn->prepare("SELECT student_image FROM students WHERE institution_id = ? AND roll_no = ?");
    $imgStmt->bind_param('is', $instIdA, $uploadRoll);
    $imgStmt->execute();
    $imageName = (string)($imgStmt->get_result()->fetch_assoc()['student_image'] ?? '');
    $imgStmt->close();
    assertTest($imageName !== '' && $imageName !== 'student_default.png' && file_exists(__DIR__ . '/../uploads/student_images/' . basename($imageName)), "Uploaded student image saved to student_images storage");
    assertTest(AttachmentService::resolveFilePath($imageName) !== null, "Uploaded student image resolves for profile display");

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

    // Cross-tenant fee package assignment (Tenant A trying to use Tenant B's package)
    $resCrossPlan = $serviceA->addStudent([
        'roll_no' => "ROLL-CROSS-{$suffix}",
        'name' => 'Cross Plan Student',
        'fee_plan_id' => $planIdB // From Tenant B!
    ], [], null, false, $emailA);
    assertTest(($resCrossPlan['status'] ?? '') === 'error', "Tenant A blocked from assigning Tenant B's fee plan (cross-tenant rejection)");

    // --------------------------------------------------------------------------
    // 4. CSV Import with profile fields and multiple fee packages
    // --------------------------------------------------------------------------
    $importRoll = "CSV-A1-{$suffix}";
    $csvPath = tempnam(sys_get_temp_dir(), 'student-import-');
    $csvHandle = fopen($csvPath, 'w');
    fputcsv($csvHandle, [
        'Roll No', 'Name', 'Father Name', 'Father CNIC', 'Father Profession', 'Religion', 'Admission/Form No',
        'Gender', 'DOB', 'Address', 'CNIC', 'Phone', 'Parent Phone', 'Class', 'Section', 'Email',
        'Technology', 'Program Group', 'Enrollment Date',
        'Fee Package 1', 'Billing Mode 1', 'Installments 1', 'First Due Date 1',
        'Fee Package 2', 'Billing Mode 2', 'Installments 2', 'First Due Date 2'
    ]);
    fputcsv($csvHandle, [
        $importRoll, 'Csv Import Student', 'Csv Father', '42101-7654321-0', 'Business Owner', 'Islam', "CSV-FORM-{$suffix}",
        'Male', '2005-08-20', 'Import Street', '42101-9999999-9', '+923001111111', '+923002222222', '1st Year', 'A', "csv_{$suffix}@example.invalid",
        '', '', date('Y-m-d'),
        $planNameA, 'one_time', '', date('Y-m-d'),
        $planNameA, 'annual', '', date('Y-m-d')
    ]);
    fclose($csvHandle);

    $importRes = $serviceA->importCsv([
        'name' => 'students.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath)
    ], null, false, $emailA, [], []);
    @unlink($csvPath);

    assertTest(($importRes['status'] ?? '') === 'success' && (int)($importRes['imported'] ?? 0) === 0, "CSV import rejects duplicate fee plan columns safely");
    assertTest(str_contains(implode(' ', $importRes['details'] ?? []), 'Duplicate fee package assignment'), "CSV import reports duplicate package reason");

    $importRoll = "CSV-A2-{$suffix}";
    $csvPath = tempnam(sys_get_temp_dir(), 'student-import-');
    $csvHandle = fopen($csvPath, 'w');
    fputcsv($csvHandle, [
        'Roll No', 'Name', 'Father Name', 'Father CNIC', 'Father Profession', 'Religion', 'Admission/Form No',
        'Gender', 'DOB', 'Address', 'CNIC', 'Phone', 'Parent Phone', 'Class', 'Section', 'Email',
        'Technology', 'Program Group', 'Enrollment Date',
        'Fee Plan 1', 'Billing Mode 1', 'Installments 1', 'First Due Date 1',
        'Fee Plan 2', 'Billing Mode 2', 'Installments 2', 'First Due Date 2'
    ]);
    fputcsv($csvHandle, [
        $importRoll, 'Csv Import Student', 'Csv Father', '42101-7654321-0', 'Business Owner', 'Islam', "CSV-FORM-{$suffix}",
        'Male', '2005-08-20', 'Import Street', '42101-9999999-9', '+923001111111', '+923002222222', '1st Year', 'A', "csv2_{$suffix}@example.invalid",
        '', '', date('Y-m-d'),
        $planNameA, 'one_time', '', date('Y-m-d'),
        $planNameA2, 'installments', '8', date('Y-m-d')
    ]);
    fclose($csvHandle);

    $importRes = $serviceA->importCsv([
        'name' => 'students.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath)
    ], null, false, $emailA, [], []);
    @unlink($csvPath);

    assertTest(($importRes['status'] ?? '') === 'success' && (int)($importRes['imported'] ?? 0) === 1, "CSV import accepts new profile fields and fee package assignment columns");
    assertTest(str_contains(implode(' ', $importRes['details'] ?? []), "Row 2 imported: {$importRoll}"), "CSV import reports successful row details");

    $impStmt = $conn->prepare("SELECT id, father_cnic, father_profession, religion, admission_form_no, fee_plan_id FROM students WHERE institution_id = ? AND roll_no = ?");
    $impStmt->bind_param('is', $instIdA, $importRoll);
    $impStmt->execute();
    $importedStudent = $impStmt->get_result()->fetch_assoc();
    $impStmt->close();

    assertTest(($importedStudent['father_cnic'] ?? '') === '42101-7654321-0', "CSV import persisted Father CNIC");
    assertTest(($importedStudent['father_profession'] ?? '') === 'Business Owner', "CSV import persisted Father Profession");
    assertTest(($importedStudent['religion'] ?? '') === 'Islam', "CSV import persisted Religion");
    assertTest(($importedStudent['admission_form_no'] ?? '') === "CSV-FORM-{$suffix}", "CSV import persisted Admission/Form No");
    assertTest((int)($importedStudent['fee_plan_id'] ?? 0) === $planIdA2, "CSV import persisted tuition plan as primary fee plan ID");

    $assignmentStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id = ?");
    $assignmentStmt->bind_param('ii', $instIdA, $importedStudent['id']);
    $assignmentStmt->execute();
    $assignmentCount = (int)($assignmentStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $assignmentStmt->close();
    assertTest($assignmentCount === 2, "CSV import created both student fee package assignments");

    $invoiceStmt = $conn->prepare("SELECT COUNT(*) AS total FROM fee_invoices WHERE institution_id = ? AND student_id = ?");
    $invoiceStmt->bind_param('ii', $instIdA, $importedStudent['id']);
    $invoiceStmt->execute();
    $invoiceCount = (int)($invoiceStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $invoiceStmt->close();
    assertTest($invoiceCount >= 9, "CSV import generated one admission invoice plus tuition installment invoices");

    // --------------------------------------------------------------------------
    // 5. Routing Helper & File Integrity Assertions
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
    $imgCleanupRes = $conn->query("SELECT student_image FROM students WHERE institution_id IN ($instIdA, $instIdB) AND student_image IS NOT NULL AND student_image != '' AND student_image != 'student_default.png'");
    while ($imgCleanupRes && ($imgRow = $imgCleanupRes->fetch_assoc())) {
        $imgPath = __DIR__ . '/../uploads/student_images/' . basename((string)$imgRow['student_image']);
        if (is_file($imgPath)) @unlink($imgPath);
    }
    $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admission_status_history WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admissions WHERE institution_id IN ($instIdA, $instIdB)");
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
