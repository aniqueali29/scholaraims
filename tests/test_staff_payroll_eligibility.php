<?php
/**
 * ScholarAIMS - Staff Lifecycle + Payroll Eligibility Test Suite
 *
 * Validates:
 * 1. Active staff appears in new payroll generation and configuration dropdowns.
 * 2. Inactive staff does NOT appear in payroll staff pickers or new payroll generation.
 * 3. Left (departed) staff does NOT appear in payroll staff pickers or new payroll generation.
 * 4. Inactive and left staff are blocked from new salary configs, loan accounts, advances, and month adjustments.
 * 5. Historical payroll records, pay slips, master sheets, and tax certificates for departed/inactive staff remain fully readable.
 * 6. Reactivating staff from 'left' or 'inactive' back to 'active' restores payroll eligibility immediately.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/PayrollService.php';
require_once __DIR__ . '/../includes/RoleService.php';

if (session_status() === PHP_SESSION_NONE) session_start();

function spe_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        throw new RuntimeException("Assertion failed: $message");
    }
    echo "  [PASS] $message\n";
}

echo "========================================================================\n";
echo "      Staff Lifecycle + Payroll Eligibility Verification Suite          \n";
echo "========================================================================\n\n";

$institutionId = 0;
$createdUserIds = [];
$adminEmail = 'dev_test_payroll_admin_' . time() . '@scholaraims.local';

try {
    // -------------------------------------------------------------------------
    // Setup: Create Isolated Test Institution & Services
    // -------------------------------------------------------------------------
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $instName = 'DEV_TEST_Payroll_Eligibility_' . $suffix;
    $instEmail = 'dev_test_payroll_' . strtolower($suffix) . '@example.invalid';
    $stmtInst = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, address, phone) VALUES (?, ?, 'approved', 'Test Payroll Eligibility Campus', '021-111-222')");
    $stmtInst->bind_param("ss", $instName, $instEmail);
    $stmtInst->execute();
    $institutionId = (int)$conn->insert_id;
    $stmtInst->close();
    spe_assert($institutionId > 0, "Created isolated test institution (ID: $institutionId)");

    spe_assert(RoleService::seedInitialRoles($conn, $institutionId), "Provisioned editable starter roles");
    $staffDeptStmt = $conn->prepare("SELECT id FROM staff_departments WHERE institution_id = ? AND source_role_id IS NOT NULL AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $staffDeptStmt->bind_param('i', $institutionId);
    $staffDeptStmt->execute();
    $staffDepartmentId = (int)($staffDeptStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $staffDeptStmt->close();
    spe_assert($staffDepartmentId > 0, "Provisioned an organizational staff department");

    $payrollService = new PayrollService($conn);
    $staffService = new StaffService($conn);

    // Seed basic payroll settings
    $payrollService->savePayrollSettings($institutionId, [
        'basic_rate_percent'            => 63,
        'house_rate_percent'            => 17,
        'medical_rate_percent'          => 10,
        'conveyance_rate_percent'       => 5,
        'allow_manual_override'         => 1,
        'enable_excess_leave_deduction' => 0,
        'enable_late_joining_deduction' => 0,
    ]);

    // Create Admin User for audit context
    $adminHash = password_hash('AdminPass123!', PASSWORD_DEFAULT);
    $stmtAdmin = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status, created_at) VALUES (?, 'DEV_TEST_Admin', ?, ?, 'admin', 'active', NOW())");
    $stmtAdmin->bind_param("iss", $institutionId, $adminEmail, $adminHash);
    $stmtAdmin->execute();
    $adminId = (int)$conn->insert_id;
    $createdUserIds[] = $adminId;
    $_SESSION['role'] = 'admin';
    $_SESSION['user_id'] = $adminId;
    $_SESSION['institution_id'] = $institutionId;
    $_SESSION['permissions'] = ['staff_status_manage'];
    $stmtAdmin->close();

    // -------------------------------------------------------------------------
    // Step 1: Create Staff Fixtures (Active, Inactive, Left)
    // -------------------------------------------------------------------------
    echo "--- Phase 1: Staff Fixtures & Initial Picker Scoping ---\n";

    // Staff A: Active
    $emailA = 'dev_test_active_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $resA = $staffService->createStaff($institutionId, [
        'name'         => 'DEV_TEST_Staff_Active',
        'email'        => $emailA,
        'role'         => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'staff_status' => 'active',
        'base_salary'  => 50000.00
    ], null, $adminEmail, ['id' => $institutionId, 'institution_name' => $instName]);
    $staffAId = (int)$resA['user_id'];
    $createdUserIds[] = $staffAId;
    spe_assert($staffAId > 0, "Created Active staff member (ID: $staffAId)");

    // Staff B: Inactive
    $emailB = 'dev_test_inactive_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $resB = $staffService->createStaff($institutionId, [
        'name'         => 'DEV_TEST_Staff_Inactive',
        'email'        => $emailB,
        'role'         => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'staff_status' => 'inactive',
        'base_salary'  => 45000.00
    ], null, $adminEmail, ['id' => $institutionId, 'institution_name' => $instName]);
    $staffBId = (int)$resB['user_id'];
    $createdUserIds[] = $staffBId;
    spe_assert($staffBId > 0, "Created Inactive staff member (ID: $staffBId)");

    // Staff C: Left (Departed)
    $emailC = 'dev_test_left_' . time() . '_' . mt_rand(100, 999) . '@scholaraims.local';
    $resC = $staffService->createStaff($institutionId, [
        'name'         => 'DEV_TEST_Staff_Left',
        'email'        => $emailC,
        'role'         => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'staff_status' => 'left',
        'base_salary'  => 40000.00
    ], null, $adminEmail, ['id' => $institutionId, 'institution_name' => $instName]);
    $staffCId = (int)$resC['user_id'];
    $createdUserIds[] = $staffCId;
    spe_assert($staffCId > 0, "Created Left (Departed) staff member (ID: $staffCId)");

    // Verify getEligibleStaffUsers() picker includes only Active staff
    $eligibleUsers = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleUserIds = array_column($eligibleUsers, 'id');

    spe_assert(in_array($staffAId, $eligibleUserIds, true), "Active staff member appears in payroll staff picker");
    spe_assert(!in_array($staffBId, $eligibleUserIds, true), "Inactive staff member is excluded from payroll staff picker");
    spe_assert(!in_array($staffCId, $eligibleUserIds, true), "Left staff member is excluded from payroll staff picker");

    // -------------------------------------------------------------------------
    // Step 2: Salary Configuration, Loan, Advance & Month Adjustment Guards
    // -------------------------------------------------------------------------
    echo "\n--- Phase 2: Salary, Loan, Advance & Month Adjustment Operational Guards ---\n";

    // A: Configure salary for active staff succeeds
    $salDataA = [
        'gross_salary'      => 50000.00,
        'disbursement_mode' => 'Bank',
        'bank_name'         => 'Habib Bank Limited',
        'bank_account_no'   => 'PK123456789012',
        'status'            => 'active'
    ];
    $confA = $payrollService->configureStaffSalary($institutionId, $staffAId, $salDataA);
    spe_assert($confA === true, "Salary structure configured successfully for Active staff");

    // B: Configure salary for inactive staff is blocked
    $salBlockedB = false;
    try {
        $payrollService->configureStaffSalary($institutionId, $staffBId, $salDataA);
    } catch (InvalidArgumentException $e) {
        $salBlockedB = true;
    }
    spe_assert($salBlockedB, "Configuring salary for Inactive staff is rejected with InvalidArgumentException");

    // C: Configure salary for left staff is blocked
    $salBlockedC = false;
    try {
        $payrollService->configureStaffSalary($institutionId, $staffCId, $salDataA);
    } catch (InvalidArgumentException $e) {
        $salBlockedC = true;
    }
    spe_assert($salBlockedC, "Configuring salary for Left staff is rejected with InvalidArgumentException");

    // D: Month adjustments guard
    $adjData = [
        'staff_id'          => $staffAId,
        'payroll_month'     => 'September',
        'payroll_year'      => (int)date('Y'),
        'excess_leave_days' => 1.0,
    ];
    $adjA = $payrollService->saveStaffMonthAdjustment($institutionId, $adjData, $adminId);
    spe_assert(!empty($adjA['success']), "Month adjustment saved for Active staff");

    $adjBlockedB = false;
    try {
        $adjDataB = $adjData;
        $adjDataB['staff_id'] = $staffBId;
        $payrollService->saveStaffMonthAdjustment($institutionId, $adjDataB, $adminId);
    } catch (InvalidArgumentException $e) {
        $adjBlockedB = true;
    }
    spe_assert($adjBlockedB, "Month adjustment for Inactive staff is rejected");

    $adjBlockedC = false;
    try {
        $adjDataC = $adjData;
        $adjDataC['staff_id'] = $staffCId;
        $payrollService->saveStaffMonthAdjustment($institutionId, $adjDataC, $adminId);
    } catch (InvalidArgumentException $e) {
        $adjBlockedC = true;
    }
    spe_assert($adjBlockedC, "Month adjustment for Left staff is rejected");

    // E: Loan account guard
    $loanData = [
        'staff_id'            => $staffAId,
        'principal_amount'    => 20000.00,
        'monthly_installment' => 2000.00,
        'issued_date'         => date('Y-m-d'),
        'status'              => 'active'
    ];
    $loanA = $payrollService->saveStaffLoanAccount($institutionId, $loanData, $adminId);
    spe_assert(!empty($loanA['success']), "Loan account successfully issued for Active staff");

    $loanDataB = $loanData;
    $loanDataB['staff_id'] = $staffBId;
    $loanB = $payrollService->saveStaffLoanAccount($institutionId, $loanDataB, $adminId);
    spe_assert(empty($loanB['success']), "Loan account for Inactive staff is rejected");
    spe_assert(stripos($loanB['message'] ?? '', 'active') !== false, "Rejection message notes staff is not currently active");

    $loanDataC = $loanData;
    $loanDataC['staff_id'] = $staffCId;
    $loanC = $payrollService->saveStaffLoanAccount($institutionId, $loanDataC, $adminId);
    spe_assert(empty($loanC['success']), "Loan account for Left staff is rejected");
    spe_assert(stripos($loanC['message'] ?? '', 'active') !== false, "Rejection message notes staff is not currently active");

    // F: Expense advance guard
    $advDataA = [
        'staff_id'     => $staffAId,
        'advance_date' => date('Y-m-d'),
        'amount'       => 5000.00,
        'purpose'      => 'Field travel allowance'
    ];
    $advA = $payrollService->saveExpenseAdvance($institutionId, $advDataA, $adminId);
    spe_assert(!empty($advA['advance_id']), "Expense advance recorded for Active staff");

    $advBlockedB = false;
    try {
        $advDataB = $advDataA;
        $advDataB['staff_id'] = $staffBId;
        $payrollService->saveExpenseAdvance($institutionId, $advDataB, $adminId);
    } catch (InvalidArgumentException $e) {
        $advBlockedB = true;
    }
    spe_assert($advBlockedB, "Expense advance for Inactive staff is rejected");

    $advBlockedC = false;
    try {
        $advDataC = $advDataA;
        $advDataC['staff_id'] = $staffCId;
        $payrollService->saveExpenseAdvance($institutionId, $advDataC, $adminId);
    } catch (InvalidArgumentException $e) {
        $advBlockedC = true;
    }
    spe_assert($advBlockedC, "Expense advance for Left staff is rejected");

    // -------------------------------------------------------------------------
    // Step 3: Payroll Generation Scoping (Pre-existing structures for inactive/left)
    // -------------------------------------------------------------------------
    echo "\n--- Phase 3: Monthly Payroll Compilation & Eligibility Enforcement ---\n";

    // Directly seed salary structures for B and C in DB to simulate staff who
    // configured salaries before going inactive / departing
    $insStr = $conn->prepare("INSERT INTO staff_salary_structures (institution_id, staff_id, gross_salary, basic_salary, disbursement_mode, status) VALUES (?, ?, 45000, 28350, 'Bank', 'active')");
    $insStr->bind_param("ii", $institutionId, $staffBId);
    $insStr->execute();
    $insStr->bind_param("ii", $institutionId, $staffCId);
    $insStr->execute();
    $insStr->close();

    // Verify getSalaryStructures() with default $activeOnly = true filters out B and C
    $structures = $payrollService->getSalaryStructures($institutionId);
    $structureStaffIds = array_column($structures, 'staff_id');
    spe_assert(in_array($staffAId, $structureStaffIds, true), "Active staff salary structure is listed");
    spe_assert(!in_array($staffBId, $structureStaffIds, true), "Inactive staff salary structure is excluded from active profiles view");
    spe_assert(!in_array($staffCId, $structureStaffIds, true), "Left staff salary structure is excluded from active profiles view");

    // Compile monthly payroll run
    $pMonth = 'September';
    $pYear = (int)date('Y');
    $runResult = $payrollService->generateMonthlyPayroll($institutionId, $pMonth, $pYear, $adminId);
    spe_assert(!empty($runResult['payroll_run_id']), "Monthly payroll run generated (Run ID: {$runResult['payroll_run_id']})");
    $runId = (int)$runResult['payroll_run_id'];

    // Verify items in the compiled payroll run
    $itemsStmt = $conn->prepare("SELECT staff_id FROM staff_payroll_items WHERE payroll_run_id = ? AND institution_id = ?");
    $itemsStmt->bind_param("ii", $runId, $institutionId);
    $itemsStmt->execute();
    $payrollItems = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemsStmt->close();

    $generatedStaffIds = array_column($payrollItems, 'staff_id');
    spe_assert(in_array($staffAId, $generatedStaffIds, true), "Active staff member was compiled into payroll items");
    spe_assert(!in_array($staffBId, $generatedStaffIds, true), "Inactive staff member was NOT compiled into payroll items");
    spe_assert(!in_array($staffCId, $generatedStaffIds, true), "Left staff member was NOT compiled into payroll items");
    spe_assert(count($generatedStaffIds) === 1, "Exactly 1 active staff member was processed (inactive & left excluded)");

    // -------------------------------------------------------------------------
    // Step 4: Historical Payroll Readability for Inactive & Left Staff
    // -------------------------------------------------------------------------
    echo "\n--- Phase 4: Historical Payroll Audit & Readability Retention ---\n";

    // Finalize the compiled payroll run
    $finalized = $payrollService->finalizePayrollRun($institutionId, $runId, $adminId);
    spe_assert(!empty($finalized), "Payroll run finalized and locked");

    // Now transition Staff A from 'active' to 'left' (simulating staff departure after payroll run)
    $staffService->updateStaff($institutionId, [
        'id'           => $staffAId,
        'name'         => 'DEV_TEST_Staff_Active (Departed)',
        'email'        => $emailA,
        'role'         => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'staff_status' => 'left'
    ], null, $adminEmail);

    // Verify staff_status is now 'left'
    $statusCheck = $conn->query("SELECT staff_status FROM users WHERE id = $staffAId")->fetch_assoc();
    spe_assert($statusCheck['staff_status'] === 'left', "Staff member status transitioned to 'left'");

    // 1. Pay slip for historical run remains readable
    $slip = $payrollService->getStaffPaySlip($institutionId, $runId, $staffAId);
    spe_assert($slip !== null, "Historical pay slip is readable for departed staff");
    spe_assert((int)$slip['staff_id'] === $staffAId, "Pay slip staff_id matches departed staff member");
    spe_assert((float)$slip['total_gross'] > 0.0, "Pay slip retains accurate gross salary ({$slip['total_gross']})");

    // 2. Master payroll sheet retains departed staff
    $master = $payrollService->getMonthlyPayrollMasterSheet($institutionId, $runId);
    $masterStaffIds = array_column($master['items'], 'staff_id');
    spe_assert(in_array($staffAId, $masterStaffIds, true), "Historical master sheet includes departed staff item");

    // 3. Tax withholding certificate retains departed staff
    $taxCert = $payrollService->getStaffAnnualTaxCertificate($institutionId, $staffAId, $pYear);
    spe_assert(!empty($taxCert['staff']), "Annual tax certificate is retrievable for departed staff member");
    spe_assert((int)$taxCert['staff']['id'] === $staffAId, "Tax certificate profile matches departed staff");
    spe_assert((float)($taxCert['totals']['total_gross'] ?? 0.0) > 0.0, "Tax certificate reports historical gross paid");

    // -------------------------------------------------------------------------
    // Step 5: Staff Reactivation Lifecycle (Left -> Active)
    // -------------------------------------------------------------------------
    echo "\n--- Phase 5: Staff Reactivation Lifecycle (Left -> Active) ---\n";

    // Staff C was created with status 'left'. Now reactivate to 'active' via updateStaff
    $updateC = $staffService->updateStaff($institutionId, [
        'id'           => $staffCId,
        'name'         => 'DEV_TEST_Staff_Left (Reactivated)',
        'email'        => $emailC,
        'role'         => 'staff',
        'staff_department_id' => $staffDepartmentId,
        'staff_status' => 'active'
    ], null, $adminEmail);
    spe_assert(!empty($updateC['success']), "Reactivated departed Staff C back to 'active'");

    // Verify Staff C now appears in eligible staff picker
    $eligibleAfter = $payrollService->getEligibleStaffUsers($institutionId);
    $eligibleIdsAfter = array_column($eligibleAfter, 'id');
    spe_assert(in_array($staffCId, $eligibleIdsAfter, true), "Reactivated staff immediately appears in eligible staff picker");

    // Verify Staff C now appears in getSalaryStructures()
    $structuresAfter = $payrollService->getSalaryStructures($institutionId);
    $strIdsAfter = array_column($structuresAfter, 'staff_id');
    spe_assert(in_array($staffCId, $strIdsAfter, true), "Reactivated staff salary structure is visible in active profiles");

    // Generate next month's payroll run (e.g. October)
    $runResult2 = $payrollService->generateMonthlyPayroll($institutionId, 'October', $pYear, $adminId);
    spe_assert(!empty($runResult2['payroll_run_id']), "Next monthly payroll run generated (Run ID: {$runResult2['payroll_run_id']})");
    $runId2 = (int)$runResult2['payroll_run_id'];

    $itemsStmt2 = $conn->prepare("SELECT staff_id FROM staff_payroll_items WHERE payroll_run_id = ? AND institution_id = ?");
    $itemsStmt2->bind_param("ii", $runId2, $institutionId);
    $itemsStmt2->execute();
    $payrollItems2 = $itemsStmt2->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemsStmt2->close();

    $genIds2 = array_column($payrollItems2, 'staff_id');
    spe_assert(in_array($staffCId, $genIds2, true), "Reactivated staff member was compiled into new payroll run");
    spe_assert(!in_array($staffAId, $genIds2, true), "Staff A (who is now 'left') was excluded from new payroll run");
    spe_assert(!in_array($staffBId, $genIds2, true), "Staff B (who is still 'inactive') was excluded from new payroll run");

    echo "\n========================================================================\n";
    echo "🎉 ALL STAFF LIFECYCLE & PAYROLL ELIGIBILITY TESTS PASSED!\n";
    echo "========================================================================\n\n";

} finally {
    // -------------------------------------------------------------------------
    // Teardown: Clean up isolated test tenant artifacts
    // -------------------------------------------------------------------------
    echo "Cleaning up test artifacts...\n";
    if ($institutionId > 0) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_loan_accounts WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_month_adjustments WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_operational_advances WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_settings WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM user_technologies WHERE user_id IN (" . implode(',', array_merge($createdUserIds, [0])) . ")");
        $conn->query("DELETE FROM users WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM institutions WHERE id = $institutionId");
    }
    echo "Teardown complete.\n";
}
