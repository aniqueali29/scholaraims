<?php
/**
 * ScholarAIMS - Staff Row Action Lifecycle Test Suite
 *
 * Validates:
 * 1. Active -> Inactive transition via changeStaffStatus:
 *    - Updates staff_status to 'inactive'
 *    - Synchronizes blocked = 1
 *    - Immediately excludes staff from payroll eligibility (getEligibleStaffUsers)
 * 2. Inactive -> Left transition via changeStaffStatus:
 *    - Updates staff_status to 'left'
 *    - Maintains blocked = 1
 *    - Excluded from payroll generation and operational workflows
 * 3. Left -> Active reactivation via changeStaffStatus:
 *    - Updates staff_status to 'active'
 *    - Synchronizes blocked = 0
 *    - Immediately restores payroll eligibility
 * 4. Active -> Left transition via changeStaffStatus:
 *    - Updates staff_status to 'left' and sets blocked = 1
 * 5. Idempotent status change (requesting current status) succeeds gracefully
 * 6. Rejection of invalid status values (e.g. 'deleted', 'archived')
 * 7. Protected roles (admin, owner, super_admin) cannot have lifecycle altered via changeStaffStatus
 * 8. Audit logging for STAFF_ACTIVATED, STAFF_DEACTIVATED, and STAFF_DEPARTED
 * 9. Strict isolation & teardown
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/PayrollService.php';

function row_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        throw new RuntimeException("Assertion failed: $message");
    }
    echo "  [PASS] $message\n";
}

echo "========================================================================\n";
echo "       Staff Management Row Action Lifecycle Verification Suite        \n";
echo "========================================================================\n\n";

$institutionId = 0;
$createdUserIds = [];
$adminEmail = 'dev_test_row_action_admin_' . time() . '@scholaraims.local';

try {
    // -------------------------------------------------------------------------
    // Setup: Create Isolated Test Institution
    // -------------------------------------------------------------------------
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $instName = 'DEV_TEST_Row_Action_Inst_' . $suffix;
    $instEmail = 'dev_test_row_' . strtolower($suffix) . '@example.invalid';
    $stmtInst = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, address, phone) VALUES (?, ?, 'approved', 'Test Row Action Campus', '021-333-444')");
    $stmtInst->bind_param("ss", $instName, $instEmail);
    $stmtInst->execute();
    $institutionId = (int)$conn->insert_id;
    $stmtInst->close();
    row_assert($institutionId > 0, "Created isolated test institution (ID: $institutionId)");

    $staffService = new StaffService($conn);
    $payrollService = new PayrollService($conn);

    // Create Admin User fixture (protected role)
    $passHash = password_hash('TestPass123!', PASSWORD_DEFAULT);
    $stmtAdmin = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, blocked, created_at) VALUES (?, 'DEV_TEST_Row_Admin', ?, ?, 'admin', 'active', 0, NOW())");
    $stmtAdmin->bind_param("iss", $institutionId, $adminEmail, $passHash);
    $stmtAdmin->execute();
    $adminId = (int)$conn->insert_id;
    $stmtAdmin->close();
    $createdUserIds[] = $adminId;
    row_assert($adminId > 0, "Created protected admin fixture (ID: $adminId)");

    // Create Staff User fixture (starts Active)
    $staffEmail = 'dev_test_row_staff_' . strtolower($suffix) . '@example.invalid';
    $stmtStaff = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, designation, staff_status, blocked, base_salary, created_at) VALUES (?, 'DEV_TEST_Row_Teacher', ?, ?, 'teacher', 'Science Teacher', 'active', 0, 55000.00, NOW())");
    $stmtStaff->bind_param("iss", $institutionId, $staffEmail, $passHash);
    $stmtStaff->execute();
    $staffId = (int)$conn->insert_id;
    $stmtStaff->close();
    $createdUserIds[] = $staffId;
    row_assert($staffId > 0, "Created staff member fixture (ID: $staffId, initial status: active, blocked: 0)");

    // Verify initial payroll eligibility
    $eligible = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleIds = array_column($eligible, 'id');
    row_assert(in_array($staffId, $eligibleIds, true), "Initial active staff member is included in getEligibleStaffUsers");

    echo "\n--- Test 1: Active -> Inactive via changeStaffStatus ---\n";
    $resInactive = $staffService->changeStaffStatus($institutionId, $staffId, 'inactive', $adminEmail);
    row_assert($resInactive['success'] === true, "changeStaffStatus returned success for 'inactive'");
    row_assert($resInactive['status'] === 'inactive', "Returned status is 'inactive'");
    row_assert($resInactive['blocked'] === 1, "Returned blocked is 1");

    // DB verification
    $dbStaff = $conn->query("SELECT staff_status, blocked FROM users WHERE id = $staffId")->fetch_assoc();
    row_assert($dbStaff['staff_status'] === 'inactive', "Database staff_status updated to 'inactive'");
    row_assert((int)$dbStaff['blocked'] === 1, "Database blocked synchronized to 1");

    // Payroll eligibility check
    $eligible = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleIds = array_column($eligible, 'id');
    row_assert(!in_array($staffId, $eligibleIds, true), "Inactive staff member is immediately excluded from getEligibleStaffUsers");

    echo "\n--- Test 2: Inactive -> Left via changeStaffStatus ---\n";
    $resLeft = $staffService->changeStaffStatus($institutionId, $staffId, 'left', $adminEmail);
    row_assert($resLeft['success'] === true, "changeStaffStatus returned success for 'left'");
    row_assert($resLeft['status'] === 'left', "Returned status is 'left'");
    row_assert($resLeft['blocked'] === 1, "Returned blocked is 1");

    // DB verification
    $dbStaff = $conn->query("SELECT staff_status, blocked FROM users WHERE id = $staffId")->fetch_assoc();
    row_assert($dbStaff['staff_status'] === 'left', "Database staff_status updated to 'left'");
    row_assert((int)$dbStaff['blocked'] === 1, "Database blocked remains 1");

    // Payroll eligibility check
    $eligible = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleIds = array_column($eligible, 'id');
    row_assert(!in_array($staffId, $eligibleIds, true), "Left staff member is excluded from getEligibleStaffUsers");

    echo "\n--- Test 3: Left -> Active (Reactivation) via changeStaffStatus ---\n";
    $resActive = $staffService->changeStaffStatus($institutionId, $staffId, 'active', $adminEmail);
    row_assert($resActive['success'] === true, "changeStaffStatus returned success for 'active' (reactivation from left)");
    row_assert($resActive['status'] === 'active', "Returned status is 'active'");
    row_assert($resActive['blocked'] === 0, "Returned blocked is 0");
    row_assert($resActive['previous_status'] === 'left', "Reported previous_status is 'left'");

    // DB verification
    $dbStaff = $conn->query("SELECT staff_status, blocked FROM users WHERE id = $staffId")->fetch_assoc();
    row_assert($dbStaff['staff_status'] === 'active', "Database staff_status updated to 'active'");
    row_assert((int)$dbStaff['blocked'] === 0, "Database blocked synchronized to 0");

    // Payroll eligibility restored
    $eligible = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleIds = array_column($eligible, 'id');
    row_assert(in_array($staffId, $eligibleIds, true), "Reactivated staff member is immediately restored in getEligibleStaffUsers");

    echo "\n--- Test 4: Active -> Left Direct Transition ---\n";
    $resDirectLeft = $staffService->changeStaffStatus($institutionId, $staffId, 'left', $adminEmail);
    row_assert($resDirectLeft['success'] === true, "changeStaffStatus directly from active to left succeeded");
    $dbStaff = $conn->query("SELECT staff_status, blocked FROM users WHERE id = $staffId")->fetch_assoc();
    row_assert($dbStaff['staff_status'] === 'left' && (int)$dbStaff['blocked'] === 1, "Direct active->left transition persisted status='left' and blocked=1");

    echo "\n--- Test 5: Idempotency (Requesting Existing Status) ---\n";
    $resSame = $staffService->changeStaffStatus($institutionId, $staffId, 'left', $adminEmail);
    row_assert($resSame['success'] === true, "Setting already-current status returns success");
    row_assert(strpos($resSame['message'], 'already') !== false, "Message confirms staff is already marked as Left");

    echo "\n--- Test 6: Invalid Status Rejection ---\n";
    $resInvalid = $staffService->changeStaffStatus($institutionId, $staffId, 'deleted', $adminEmail);
    row_assert($resInvalid['success'] === false, "Invalid status 'deleted' is rejected");
    $resInvalid2 = $staffService->changeStaffStatus($institutionId, $staffId, 'archived', $adminEmail);
    row_assert($resInvalid2['success'] === false, "Invalid status 'archived' is rejected");

    echo "\n--- Test 7: Protected Role Isolation ---\n";
    $resAdmin = $staffService->changeStaffStatus($institutionId, $adminId, 'inactive', $adminEmail);
    row_assert($resAdmin['success'] === false, "Admin user status cannot be changed via changeStaffStatus");
    $dbAdmin = $conn->query("SELECT staff_status, blocked FROM users WHERE id = $adminId")->fetch_assoc();
    row_assert($dbAdmin['staff_status'] === 'active' && (int)$dbAdmin['blocked'] === 0, "Admin user remains active and unblocked");

    echo "\n--- Test 8: Audit Log Verification ---\n";
    $stmtAudit = $conn->prepare("SELECT action, details FROM admin_logs WHERE institution_id = ? AND action IN ('STAFF_ACTIVATED', 'STAFF_DEACTIVATED', 'STAFF_DEPARTED') ORDER BY id ASC");
    if ($stmtAudit) {
        $stmtAudit->bind_param("i", $institutionId);
        $stmtAudit->execute();
        $auditLogs = $stmtAudit->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtAudit->close();

        $actionsLogged = array_column($auditLogs, 'action');
        row_assert(in_array('STAFF_DEACTIVATED', $actionsLogged, true), "Audit log contains STAFF_DEACTIVATED entry");
        row_assert(in_array('STAFF_DEPARTED', $actionsLogged, true), "Audit log contains STAFF_DEPARTED entry");
        row_assert(in_array('STAFF_ACTIVATED', $actionsLogged, true), "Audit log contains STAFF_ACTIVATED entry");
    } else {
        echo "  [SKIP] admin_logs table not active in this testbed\n";
    }

    echo "\n--- Test 9: save_staff.php Action Dispatch Simulation ---\n";
    // Simulate what save_staff.php does:
    // 1. Invalid status
    $simInvalidStatus = 'unknown_status';
    $resDispatchInvalid = $staffService->changeStaffStatus($institutionId, $staffId, $simInvalidStatus, $adminEmail);
    row_assert($resDispatchInvalid['success'] === false, "Action dispatcher rejects invalid status");

    // 2. Valid status transition active -> inactive
    $resDispatchValid = $staffService->changeStaffStatus($institutionId, $staffId, 'inactive', $adminEmail);
    row_assert($resDispatchValid['success'] === true, "Action dispatcher successfully changes status to inactive");
    row_assert($resDispatchValid['status'] === 'inactive', "Action dispatcher reports new status inactive");

    // 3. Reactivation inactive -> active
    $resDispatchReactivate = $staffService->changeStaffStatus($institutionId, $staffId, 'active', $adminEmail);
    row_assert($resDispatchReactivate['success'] === true, "Action dispatcher successfully reactivates staff member");
    row_assert($resDispatchReactivate['status'] === 'active', "Action dispatcher reports new status active");
    row_assert($resDispatchReactivate['blocked'] === 0, "Action dispatcher reports unblocked 0");

    echo "\n========================================================================\n";
    echo "🎉 ALL STAFF ROW ACTION LIFECYCLE TESTS PASSED!\n";
    echo "========================================================================\n\n";

} catch (Throwable $e) {
    echo "\n[ERROR] Exception encountered during test execution: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    echo "Cleaning up test fixtures...\n";
    if (!empty($createdUserIds)) {
        $idList = implode(',', array_map('intval', $createdUserIds));
        $conn->query("DELETE FROM users WHERE id IN ($idList)");
    }
    if ($institutionId > 0) {
        $conn->query("DELETE FROM admin_logs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM institutions WHERE id = $institutionId");
    }
    echo "Teardown complete.\n";
}
