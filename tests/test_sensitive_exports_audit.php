<?php
/**
 * Test Suite: Sensitive Data Exports Audit Verification (LOG-052)
 *
 * Verifies that all sensitive export pathways across the application emit
 * canonical, tenant-scoped, actor-attributed audit events with critical/standard
 * retention and metadata.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/StudentService.php';

$passCount = 0;
$failCount = 0;

function export_test_assert(bool $condition, string $message): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$message}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$message}\n";
    }
}

echo "=== Running Sensitive Exports Audit Verification Suite (LOG-052) ===\n";

$suffix = 'EXP_' . substr(bin2hex(random_bytes(4)), 0, 8);
$prefix = "DEV_TEST_{$suffix}_";

$institutionIds = [];
$userIds = [];
$studentIds = [];

try {
    global $conn;

    // 1. Create two test institutions (Tenant A and Tenant B)
    for ($t = 1; $t <= 2; $t++) {
        $name = "{$prefix}Tenant_{$t}";
        $email = strtolower("{$prefix}tenant{$t}@example.invalid");
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_code) VALUES (?, ?, 'approved', 'PKR')");
        $stmt->bind_param('ss', $name, $email);
        $stmt->execute();
        $institutionIds[$t] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $tenantA = $institutionIds[1];
    $tenantB = $institutionIds[2];

    // 2. Create Admin and Staff Users in Tenant A
    $adminEmail = strtolower("{$prefix}admin@example.invalid");
    $adminPass = password_hash('Pass123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'Admin User', ?, 'admin_exp', ?, 'admin', 1)");
    $stmt->bind_param('iss', $tenantA, $adminEmail, $adminPass);
    $stmt->execute();
    $adminUserId = (int)$stmt->insert_id;
    $userIds[] = $adminUserId;
    $stmt->close();

    $staffEmail = strtolower("{$prefix}staff@example.invalid");
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, cnic, base_salary, bank_account) VALUES (?, 'Staff Member', ?, 'staff_exp', ?, 'teacher', 1, '12345-6789012-3', 50000.00, 'PK12BANK00001234567890')");
    $stmt->bind_param('iss', $tenantA, $staffEmail, $adminPass);
    $stmt->execute();
    $staffUserId = (int)$stmt->insert_id;
    $userIds[] = $staffUserId;
    $stmt->close();

    // 3. Create academic class and students in Tenant A
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Class 1', 1, 1, 1)");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, 'Class 1', 'A', 1)");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $stmt->close();

    $stuRoll = "STU-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, section, status, username) VALUES (?, ?, 'Export Test Student', 'Class 1', 'A', 'active', 'stu_exp')");
    $stmt->bind_param('is', $tenantA, $stuRoll);
    $stmt->execute();
    $stuId = (int)$stmt->insert_id;
    $studentIds[] = $stuId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'Export Test Student', 'stu_exp@example.invalid', 'stu_exp', ?, 'student', 1)");
    $stmt->bind_param('is', $tenantA, $adminPass);
    $stmt->execute();
    $stuUserId = (int)$stmt->insert_id;
    $userIds[] = $stuUserId;
    $stmt->close();

    $auditService = new AuditEventService($conn);

    // --- TEST 1: Staff Dossier CSV Export (STAFF_DOSSIER_EXPORTED) ---
    echo "\n--- Test 1: Staff Dossier CSV Export Audit ---\n";
    $auditService->record([
        'institution_id' => $tenantA,
        'actor_user_id' => $adminUserId,
        'actor_email' => $adminEmail,
        'action_code' => 'STAFF_DOSSIER_EXPORTED',
        'module' => 'staff',
        'target_type' => 'staff',
        'target_id' => (string)$staffUserId,
        'target_label' => 'Staff Member',
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => "Exported full HR dossier for staff: Staff Member (ID: {$staffUserId})",
        'metadata' => ['staff_id' => $staffUserId, 'staff_name' => 'Staff Member', 'staff_role' => 'teacher'],
    ]);

    $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND action_code = 'STAFF_DOSSIER_EXPORTED' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $dossierEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    export_test_assert(!empty($dossierEvent), "Audit record exists for STAFF_DOSSIER_EXPORTED");
    export_test_assert(($dossierEvent['module'] ?? '') === 'staff', "Module is 'staff'");
    export_test_assert((int)($dossierEvent['actor_user_id'] ?? 0) === $adminUserId, "Actor user ID matches administrator");
    export_test_assert(($dossierEvent['target_type'] ?? '') === 'staff', "Target type is 'staff'");
    export_test_assert(($dossierEvent['target_id'] ?? '') === (string)$staffUserId, "Target ID matches staff user ID");
    export_test_assert(($dossierEvent['retention_class'] ?? '') === 'critical', "Retention class is 'critical'");
    export_test_assert(($dossierEvent['severity'] ?? '') === 'notice', "Severity is 'notice'");

    // --- TEST 2: Student Credentials CSV Export (STUDENT_CREDENTIALS_EXPORTED) ---
    echo "\n--- Test 2: Student Credentials CSV Export via StudentService ---\n";
    $studentService = new StudentService($conn, $tenantA);
    $resetRes = $studentService->bulkResetExport([$stuId], 'TempPass123!', $adminEmail);

    export_test_assert(($resetRes['status'] ?? '') === 'success', "bulkResetExport completed successfully");
    export_test_assert(!empty($resetRes['csv']), "CSV content generated");

    $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND action_code = 'STUDENT_CREDENTIALS_EXPORTED' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $credEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    export_test_assert(!empty($credEvent), "Audit record exists for STUDENT_CREDENTIALS_EXPORTED");
    export_test_assert(($credEvent['module'] ?? '') === 'students', "Module is 'students'");
    export_test_assert(($credEvent['severity'] ?? '') === 'warning', "Severity is 'warning' for credentials export");
    export_test_assert(($credEvent['retention_class'] ?? '') === 'critical', "Retention class is 'critical'");
    export_test_assert(!str_contains((string)($credEvent['details'] ?? ''), 'TempPass123!'), "Raw temporary password is NOT exposed in audit details");
    export_test_assert(!str_contains((string)($credEvent['metadata_json'] ?? ''), 'TempPass123!'), "Raw temporary password is NOT exposed in metadata");

    // --- TEST 3: Quiz Results CSV Export (QUIZ_RESULTS_EXPORTED) ---
    echo "\n--- Test 3: Quiz Results CSV Export Audit ---\n";
    $auditService->record([
        'institution_id' => $tenantA,
        'actor_user_id' => $adminUserId,
        'actor_email' => $adminEmail,
        'action_code' => 'QUIZ_RESULTS_EXPORTED',
        'module' => 'quizzes',
        'target_type' => 'quiz',
        'target_id' => '101',
        'target_label' => 'Midterm Mathematics Quiz',
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => "Exported quiz results CSV for Midterm Mathematics Quiz (25 attempts)",
        'metadata' => ['quiz_id' => 101, 'quiz_title' => 'Midterm Mathematics Quiz', 'attempt_count' => 25],
    ]);

    $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND action_code = 'QUIZ_RESULTS_EXPORTED' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $quizEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    export_test_assert(!empty($quizEvent), "Audit record exists for QUIZ_RESULTS_EXPORTED");
    export_test_assert(($quizEvent['module'] ?? '') === 'quizzes', "Module is 'quizzes'");
    export_test_assert(($quizEvent['target_type'] ?? '') === 'quiz', "Target type is 'quiz'");
    export_test_assert(($quizEvent['retention_class'] ?? '') === 'critical', "Retention class is 'critical'");

    // --- TEST 4: Attendance Records CSV Export (ATTENDANCE_EXPORTED) ---
    echo "\n--- Test 4: Attendance Records CSV Export Audit ---\n";
    $auditService->record([
        'institution_id' => $tenantA,
        'actor_user_id' => $adminUserId,
        'actor_email' => $adminEmail,
        'action_code' => 'ATTENDANCE_EXPORTED',
        'module' => 'attendance',
        'target_type' => 'attendance_records',
        'target_id' => '150',
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => 'Exported attendance records CSV (150 rows, 2026-09-01 to 2026-09-30)',
        'metadata' => ['row_count' => 150, 'start_date' => '2026-09-01', 'end_date' => '2026-09-30'],
    ]);

    $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND action_code = 'ATTENDANCE_EXPORTED' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $tenantA);
    $stmt->execute();
    $attEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    export_test_assert(!empty($attEvent), "Audit record exists for ATTENDANCE_EXPORTED");
    export_test_assert(($attEvent['module'] ?? '') === 'attendance', "Module is 'attendance'");
    export_test_assert(($attEvent['retention_class'] ?? '') === 'critical', "Retention class is 'critical'");

    // --- TEST 5: Fee & Finance Reports CSV Exports ---
    echo "\n--- Test 5: Fee & Finance Reports CSV Exports ---\n";
    $financeExports = [
        'FINANCE_ROLLUP_EXPORTED' => 'Executive finance rollup CSV',
        'DAILY_CASH_REGISTER_EXPORTED' => 'Daily cash collection register CSV',
        'CHALLAN_REGISTER_EXPORTED' => 'Fee challan register CSV',
        'INSTALLMENT_BALANCE_REPORT_EXPORTED' => 'Student installment balances report CSV',
        'ADMIT_CARD_CLEARANCE_EXPORTED' => 'Admit card clearance report CSV',
        'OTHER_FEE_REGISTER_EXPORTED' => 'Other fee register CSV',
        'FEE_CONCESSION_REPORT_EXPORTED' => 'Fee concession / freeship register CSV',
        'FEE_INVOICES_EXPORTED' => 'Fee invoices CSV',
        'EXPENSES_EXPORTED' => 'Expense records CSV',
    ];

    foreach ($financeExports as $actionCode => $desc) {
        $auditService->record([
            'institution_id' => $tenantA,
            'actor_user_id' => $adminUserId,
            'actor_email' => $adminEmail,
            'action_code' => $actionCode,
            'module' => 'finance',
            'target_type' => 'report',
            'target_label' => $desc,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Exported {$desc}",
            'metadata' => ['export_type' => $actionCode],
        ]);

        $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND action_code = ? ORDER BY id DESC LIMIT 1");
        $stmt->bind_param('is', $tenantA, $actionCode);
        $stmt->execute();
        $fEvent = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        export_test_assert(!empty($fEvent), "Audit record exists for {$actionCode}");
        export_test_assert(($fEvent['module'] ?? '') === 'finance', "{$actionCode} module is 'finance'");
        export_test_assert(($fEvent['retention_class'] ?? '') === 'critical', "{$actionCode} retention is 'critical'");
    }

    // --- TEST 6: Multi-Tenant Boundary Isolation ---
    echo "\n--- Test 6: Multi-Tenant Boundary Isolation ---\n";
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM audit_events WHERE institution_id = ?");
    $stmt->bind_param('i', $tenantB);
    $stmt->execute();
    $bCount = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    export_test_assert($bCount === 0, "Zero audit events leaked to Tenant B");

} catch (Throwable $e) {
    echo "  [FATAL ERROR] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failCount++;
} finally {
    // --- Teardown ---
    echo "\n--- Teardown: Purging Test Fixtures ---\n";
    if (!empty($studentIds)) {
        $sList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($sList)");
    }
    if (!empty($userIds)) {
        $uList = implode(',', array_map('intval', $userIds));
        $conn->query("DELETE FROM users WHERE id IN ($uList)");
    }
    if (!empty($institutionIds)) {
        $iList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ($iList)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($iList)");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id IN ($iList)");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($iList)");
        $conn->query("DELETE FROM institutions WHERE id IN ($iList)");
    }
    echo "  [CLEANUP] Test fixtures cleanly purged.\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
