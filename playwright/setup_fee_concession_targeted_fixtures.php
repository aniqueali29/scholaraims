<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

function fail_fixture(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$action = $argv[1] ?? 'setup';
$institutionId = 1;

$testEmails = [
    'requester' => 'e2e_fex_requester@scholaraims.test',
    'approver1' => 'e2e_fex_approver1@scholaraims.test',
    'approver2' => 'e2e_fex_approver2@scholaraims.test',
    'unassigned' => 'e2e_fex_unassigned@scholaraims.test',
];

$rawPassword = 'E2E_Test_Pass_Fex123!';
$hashedPassword = password_hash($rawPassword, PASSWORD_BCRYPT);

function cleanup_concession_fixtures(mysqli $conn, int $instId, array $emails): void {
    // Delete assignees
    $conn->query("DELETE fea FROM fee_exemption_assignees fea
                  INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id
                  WHERE fe.institution_id = {$instId} AND fe.authority_reference LIKE 'FEX-E2E-%'");

    // Delete exemptions
    $conn->query("DELETE FROM fee_exemptions WHERE institution_id = {$instId} AND authority_reference LIKE 'FEX-E2E-%'");

    // Delete student invoices
    $res = $conn->query("SELECT id FROM students WHERE institution_id = {$instId} AND roll_no IN ('E2E-FEX-STU-01', 'E2E-FEX-STU-02', 'E2E-FEX-STU-03')");
    $stuIds = [];
    while ($res && $row = $res->fetch_assoc()) {
        $stuIds[] = (int)$row['id'];
    }
    if (!empty($stuIds)) {
        $idList = implode(',', $stuIds);
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$instId} AND invoice_id IN (SELECT id FROM fee_invoices WHERE student_id IN ({$idList}))");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$instId} AND student_id IN ({$idList})");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$instId} AND student_id IN ({$idList})");
        $conn->query("DELETE FROM students WHERE id IN ({$idList})");
    }

    // Delete test users
    $emailList = "'" . implode("','", array_map([$conn, 'real_escape_string'], array_values($emails))) . "'";
    $conn->query("DELETE FROM users WHERE institution_id = {$instId} AND email IN ({$emailList})");
}

cleanup_concession_fixtures($conn, $institutionId, $testEmails);

if ($action === 'cleanup') {
    echo json_encode(['status' => 'success', 'message' => 'Cleaned up fee concession fixtures']) . PHP_EOL;
    exit(0);
}

// 1. Create or ensure test users
$userData = [
    'requester' => [
        'name' => 'E2E Concession Requester',
        'email' => $testEmails['requester'],
        'username' => 'e2e_fex_requester',
        'role' => 'staff',
        'permissions' => 'students,fee_invoices,approve_fee_exemption',
    ],
    'approver1' => [
        'name' => 'E2E Concession Approver 1',
        'email' => $testEmails['approver1'],
        'username' => 'e2e_fex_approver1',
        'role' => 'staff',
        'permissions' => 'approve_fee_exemption',
    ],
    'approver2' => [
        'name' => 'E2E Concession Approver 2',
        'email' => $testEmails['approver2'],
        'username' => 'e2e_fex_approver2',
        'role' => 'staff',
        'permissions' => 'approve_fee_exemption',
    ],
    'unassigned' => [
        'name' => 'E2E Concession Unassigned',
        'email' => $testEmails['unassigned'],
        'username' => 'e2e_fex_unassigned',
        'role' => 'staff',
        'permissions' => 'approve_fee_exemption',
    ],
];

$userIds = [];
foreach ($userData as $key => $u) {
    $stmt = $conn->prepare("INSERT INTO users (name, slug, email, username, password, role, permissions, institution_id, is_verified, blocked, two_factor_enabled, staff_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 0, 0, 'active')");
    $slug = $u['username'];
    $stmt->bind_param('sssssssi', $u['name'], $slug, $u['email'], $u['username'], $hashedPassword, $u['role'], $u['permissions'], $institutionId);
    if (!$stmt->execute()) {
        fail_fixture("Failed to create user {$u['email']}: " . $stmt->error);
    }
    $userIds[$key] = (int)$stmt->insert_id;
    $stmt->close();
}

// 2. Fetch or create active session
$sessRes = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} AND is_active = 1 LIMIT 1");
$sessionRow = $sessRes ? $sessRes->fetch_assoc() : null;
if (!$sessionRow) {
    $sessRes = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY id DESC LIMIT 1");
    $sessionRow = $sessRes ? $sessRes->fetch_assoc() : null;
}
if (!$sessionRow) {
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, '2026-2027', '2026-2027', 1)");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();
} else {
    $sessionId = (int)$sessionRow['id'];
}

// 3. Department and Class
$deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = {$institutionId} LIMIT 1");
$deptRow = $deptRes ? $deptRes->fetch_assoc() : null;
$departmentId = $deptRow ? (int)$deptRow['id'] : 1;

$classRes = $conn->query("SELECT id, class_name FROM academic_classes WHERE institution_id = {$institutionId} AND is_active = 1 LIMIT 1");
$classRow = $classRes ? $classRes->fetch_assoc() : null;
$academicClassId = $classRow ? (int)$classRow['id'] : null;
$className = $classRow ? $classRow['class_name'] : '1st Year';

// 4. Create Student 1 (for Legacy Case)
$roll1 = 'E2E-FEX-STU-01';
$stmt = $conn->prepare("INSERT INTO students (institution_id, name, email, roll_no, status)
    VALUES (?, 'E2E Concession Student 1', 'e2e_fex_stu1@example.invalid', ?, 'active')");
$stmt->bind_param('is', $institutionId, $roll1);
if (!$stmt->execute()) {
    fail_fixture("Failed to create student 1: " . $stmt->error);
}
$student1Id = (int)$stmt->insert_id;
$stmt->close();

// Admission 1
$stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, academic_class_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, created_by_user_id, legacy_import_key)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), 'None', ?, UUID())");
$stmt->bind_param('iisiiisi', $institutionId, $student1Id, $roll1, $sessionId, $academicClassId, $departmentId, $className, $userIds['requester']);
if (!$stmt->execute()) {
    fail_fixture("Failed to create admission 1: " . $stmt->error);
}
$admission1Id = (int)$stmt->insert_id;
$stmt->close();

// Invoice 1
$tok1 = bin2hex(random_bytes(32));
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token)
    VALUES (?, ?, ?, 'Tuition Fees - Term 1', CURDATE(), 30000.00, 0, 0, 'unpaid', ?)");
$stmt->bind_param('iiis', $institutionId, $sessionId, $student1Id, $tok1);
$stmt->execute();
$invoice1Id = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
    VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 30000.00, 0, 0, 0)");
$stmt->bind_param('ii', $institutionId, $invoice1Id);
$stmt->execute();
$stmt->close();

// Legacy Case 1 (Assignment Required, no assignees)
$stmt = $conn->prepare("INSERT INTO fee_exemptions (institution_id, session_id, student_id, admission_id, requested_concession_type, requested_fee_scope, reason, authority_reference, requested_by_user_id, status)
    VALUES (?, ?, ?, ?, 'Quarter', 'tuition', 'Legacy case needing assignment recovery', 'FEX-E2E-LEGACY-001', ?, 'pending')");
$stmt->bind_param('iiiii', $institutionId, $sessionId, $student1Id, $admission1Id, $userIds['requester']);
if (!$stmt->execute()) {
    fail_fixture("Failed to create legacy exemption: " . $stmt->error);
}
$legacyCaseId = (int)$stmt->insert_id;
$stmt->close();

// 5. Create Student 2 (for Active Multi-Approver Case)
$roll2 = 'E2E-FEX-STU-02';
$stmt = $conn->prepare("INSERT INTO students (institution_id, name, email, roll_no, status)
    VALUES (?, 'E2E Concession Student 2', 'e2e_fex_stu2@example.invalid', ?, 'active')");
$stmt->bind_param('is', $institutionId, $roll2);
if (!$stmt->execute()) {
    fail_fixture("Failed to create student 2: " . $stmt->error);
}
$student2Id = (int)$stmt->insert_id;
$stmt->close();

// Admission 2
$stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, academic_class_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, created_by_user_id, legacy_import_key)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), 'None', ?, UUID())");
$stmt->bind_param('iisiiisi', $institutionId, $student2Id, $roll2, $sessionId, $academicClassId, $departmentId, $className, $userIds['requester']);
if (!$stmt->execute()) {
    fail_fixture("Failed to create admission 2: " . $stmt->error);
}
$admission2Id = (int)$stmt->insert_id;
$stmt->close();

// Invoice 2
$tok2 = bin2hex(random_bytes(32));
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token)
    VALUES (?, ?, ?, 'Tuition Fees - Term 2', CURDATE(), 40000.00, 0, 0, 'unpaid', ?)");
$stmt->bind_param('iiis', $institutionId, $sessionId, $student2Id, $tok2);
$stmt->execute();
$invoice2Id = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
    VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 40000.00, 0, 0, 0)");
$stmt->bind_param('ii', $institutionId, $invoice2Id);
$stmt->execute();
$stmt->close();

// Active Case 2 (Approver 1 & Approver 2 assigned)
$stmt = $conn->prepare("INSERT INTO fee_exemptions (institution_id, session_id, student_id, admission_id, requested_concession_type, requested_fee_scope, reason, authority_reference, requested_by_user_id, status)
    VALUES (?, ?, ?, ?, 'Half', 'tuition', 'Multi-approver targeted case for decision tests', 'FEX-E2E-ACTIVE-002', ?, 'pending')");
$stmt->bind_param('iiiii', $institutionId, $sessionId, $student2Id, $admission2Id, $userIds['requester']);
if (!$stmt->execute()) {
    fail_fixture("Failed to create active exemption: " . $stmt->error);
}
$activeCaseId = (int)$stmt->insert_id;
$stmt->close();

// Assign approver1 and approver2 to activeCase
$stmt = $conn->prepare("INSERT INTO fee_exemption_assignees (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, assigned_at)
    VALUES (?, ?, ?, ?, 'pending', NOW()), (?, ?, ?, ?, 'pending', NOW())");
$reqId = $userIds['requester'];
$app1Id = $userIds['approver1'];
$app2Id = $userIds['approver2'];
$stmt->bind_param('iiiiiiii', $institutionId, $activeCaseId, $app1Id, $reqId, $institutionId, $activeCaseId, $app2Id, $reqId);
$stmt->execute();
$stmt->close();

// 6. Create Student 3 (for Admin's own unassigned request to verify exclusion in Assignment Required tab)
$adminEmail = getenv('E2E_ADMIN_EMAIL') ?: 'e2e_admin@scholaraims.test';
$adminRes = $conn->query("SELECT id FROM users WHERE institution_id = {$institutionId} AND email = '" . $conn->real_escape_string($adminEmail) . "' LIMIT 1");
$adminRow = $adminRes ? $adminRes->fetch_assoc() : null;
$adminUserId = $adminRow ? (int)$adminRow['id'] : null;
if (!$adminUserId) {
    $adminRes = $conn->query("SELECT id FROM users WHERE institution_id = {$institutionId} AND (role = 'admin' OR role = 'super_admin') LIMIT 1");
    $adminRow = $adminRes ? $adminRes->fetch_assoc() : null;
    $adminUserId = $adminRow ? (int)$adminRow['id'] : 1;
}

$roll3 = 'E2E-FEX-STU-03';
$stmt = $conn->prepare("INSERT INTO students (institution_id, name, email, roll_no, status)
    VALUES (?, 'E2E Concession Student 3', 'e2e_fex_stu3@example.invalid', ?, 'active')");
$stmt->bind_param('is', $institutionId, $roll3);
if (!$stmt->execute()) {
    fail_fixture("Failed to create student 3: " . $stmt->error);
}
$student3Id = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, academic_class_id, department_id, class_name, section, admission_type, shift, status, admission_date, concession_type, created_by_user_id, legacy_import_key)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), 'None', ?, UUID())");
$stmt->bind_param('iisiiisi', $institutionId, $student3Id, $roll3, $sessionId, $academicClassId, $departmentId, $className, $adminUserId);
$stmt->execute();
$admission3Id = (int)$stmt->insert_id;
$stmt->close();

$tok3 = bin2hex(random_bytes(32));
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token)
    VALUES (?, ?, ?, 'Tuition Fees - Term 3', CURDATE(), 25000.00, 0, 0, 'unpaid', ?)");
$stmt->bind_param('iiis', $institutionId, $sessionId, $student3Id, $tok3);
$stmt->execute();
$invoice3Id = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
    VALUES (?, ?, 'Tuition Fees', 'tuition_academic', 25000.00, 0, 0, 0)");
$stmt->bind_param('ii', $institutionId, $invoice3Id);
$stmt->execute();
$stmt->close();

$stmt = $conn->prepare("INSERT INTO fee_exemptions (institution_id, session_id, student_id, admission_id, requested_concession_type, requested_fee_scope, reason, authority_reference, requested_by_user_id, status)
    VALUES (?, ?, ?, ?, 'Quarter', 'tuition', 'Admin own case needing assignment recovery', 'FEX-E2E-ADMIN-OWN-003', ?, 'pending')");
$stmt->bind_param('iiiii', $institutionId, $sessionId, $student3Id, $admission3Id, $adminUserId);
$stmt->execute();
$adminOwnCaseId = (int)$stmt->insert_id;
$stmt->close();

echo json_encode([
    'status' => 'success',
    'institutionId' => $institutionId,
    'sessionId' => $sessionId,
    'password' => $rawPassword,
    'users' => [
        'admin' => ['id' => $adminUserId, 'email' => $adminEmail],
        'requester' => ['id' => $userIds['requester'], 'email' => $testEmails['requester']],
        'approver1' => ['id' => $userIds['approver1'], 'email' => $testEmails['approver1']],
        'approver2' => ['id' => $userIds['approver2'], 'email' => $testEmails['approver2']],
        'unassigned' => ['id' => $userIds['unassigned'], 'email' => $testEmails['unassigned']],
    ],
    'student' => ['id' => $student1Id, 'roll' => $roll1],
    'legacyCase' => ['id' => $legacyCaseId, 'ref' => 'FEX-E2E-LEGACY-001'],
    'activeCase' => ['id' => $activeCaseId, 'ref' => 'FEX-E2E-ACTIVE-002'],
    'adminOwnCase' => ['id' => $adminOwnCaseId, 'ref' => 'FEX-E2E-ADMIN-OWN-003'],
]) . PHP_EOL;

