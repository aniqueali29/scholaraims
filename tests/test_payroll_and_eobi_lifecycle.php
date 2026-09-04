<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Lifecycle Test Suite
 * Tests 63/17/10/5/5 gross salary breakdown, EOBI dual contribution tiers,
 * monthly compilation, Bank Alfalah transfer list, pay slips, and EOBI schedules.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

function payroll_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: $message");
    }
}

echo "=== Running Staff Payroll & EOBI Lifecycle Test ===\n";

$suffix = strtoupper(bin2hex(random_bytes(4)));
$testEmail = 'DEV_TEST_payroll_' . strtolower($suffix) . '@example.invalid';
$institutionId = 0;
$staffId1 = 0;
$staffId2 = 0;
$runId = 0;

try {
    // 1. Setup Test Institution
    $instName = 'DEV_TEST Payroll Inst ' . $suffix;
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instStmt->bind_param('ss', $instName, $testEmail);
    $instStmt->execute();
    $institutionId = (int)$conn->insert_id;
    $instStmt->close();
    payroll_assert($institutionId > 0, "Failed to create test institution.");
    echo "[PASS] Test institution created (ID: $institutionId)\n";

    // 2. Setup Test Slabs for Institution
    $seedStmt = $conn->prepare("INSERT INTO payroll_eobi_slabs 
        (institution_id, slab_name, minimum_wage, employee_rate_percent, employer_rate_percent, employee_fixed_amount, employer_fixed_amount, is_active)
        VALUES (?, 'Tier 1 - Base', 13000.00, 1.00, 5.00, 130.00, 650.00, 0),
               (?, 'Tier 5 - Ceiling', 40700.00, 1.00, 5.00, 407.00, 2035.00, 1)");
    $seedStmt->bind_param('ii', $institutionId, $institutionId);
    $seedStmt->execute();
    $seedStmt->close();
    echo "[PASS] Test EOBI slabs seeded for tenant\n";

    $payrollService = new PayrollService($conn);

    // 3. Test 63/17/10/5/5 Gross Salary Decomposition
    $breakdown = $payrollService->calculateSalaryBreakdown(100000.00);
    payroll_assert($breakdown['basic'] == 63000.00, "Basic should be 63% (Rs. 63,000), got {$breakdown['basic']}");
    payroll_assert($breakdown['house'] == 17000.00, "House Rent should be 17% (Rs. 17,000), got {$breakdown['house']}");
    payroll_assert($breakdown['medical'] == 10000.00, "Medical should be 10% (Rs. 10,000), got {$breakdown['medical']}");
    payroll_assert($breakdown['conveyance'] == 5000.00, "Conveyance should be 5% (Rs. 5,000), got {$breakdown['conveyance']}");
    payroll_assert($breakdown['utility'] == 5000.00, "Utility should be remainder (Rs. 5,000), got {$breakdown['utility']}");
    $sumCheck = $breakdown['basic'] + $breakdown['house'] + $breakdown['medical'] + $breakdown['conveyance'] + $breakdown['utility'];
    payroll_assert($sumCheck == 100000.00, "Total allowances sum must equal gross pay exactly.");
    echo "[PASS] 63/17/10/5/5 Gross breakdown formula verified\n";

    // 4. Test EOBI Slabs Calculation
    $slabs = $payrollService->getEobiSlabs($institutionId);
    payroll_assert(count($slabs) >= 2, "Expected at least 2 EOBI slabs.");
    $tier1Id = $slabs[0]['id'];
    $tier5Id = $slabs[1]['id'];

    // Tier 1 calculation
    $eobiTier1 = $payrollService->calculateEobi(50000.00, $tier1Id, false, $institutionId);
    payroll_assert($eobiTier1['employee_share'] == 130.00, "Tier 1 employee share should be Rs. 130");
    payroll_assert($eobiTier1['employer_share'] == 650.00, "Tier 1 employer share should be Rs. 650");
    payroll_assert($eobiTier1['total_eobi'] == 780.00, "Tier 1 total should be Rs. 780");

    // Tier 5 calculation
    $eobiTier5 = $payrollService->calculateEobi(80000.00, $tier5Id, false, $institutionId);
    payroll_assert($eobiTier5['employee_share'] == 407.00, "Tier 5 employee share should be Rs. 407");
    payroll_assert($eobiTier5['employer_share'] == 2035.00, "Tier 5 employer share should be Rs. 2035");
    payroll_assert($eobiTier5['total_eobi'] == 2442.00, "Tier 5 total should be Rs. 2442");

    // Exempt calculation
    $eobiExempt = $payrollService->calculateEobi(80000.00, null, true, $institutionId);
    payroll_assert($eobiExempt['employee_share'] == 0.00 && $eobiExempt['employer_share'] == 0.00, "Exempt staff must have 0 EOBI");
    echo "[PASS] EOBI dual calculation verified across tiers and exemptions\n";

    // 5. Test Number to Words Currency Formatter
    $words = $payrollService->numberToWords(75640.50);
    payroll_assert(strpos($words, 'RUPEES') !== false, "Number-to-words must include RUPEES");
    payroll_assert(strpos($words, 'AND PAISA FIFTY ONLY') !== false, "Number-to-words must include paise");
    echo "[PASS] Number-to-Words currency formatter verified: $words\n";

    // 6. Setup Test Staff Users
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, designation, phone) VALUES (?, ?, ?, 'hash', 'teacher', 'Senior Instructor', '42101-1234567-1')");
    $name1 = 'DEV_TEST Staff 1 ' . $suffix;
    $email1 = 'staff1_' . strtolower($suffix) . '@example.invalid';
    $uStmt->bind_param('iss', $institutionId, $name1, $email1);
    $uStmt->execute();
    $staffId1 = (int)$conn->insert_id;

    $name2 = 'DEV_TEST Staff 2 ' . $suffix;
    $email2 = 'staff2_' . strtolower($suffix) . '@example.invalid';
    $uStmt->bind_param('iss', $institutionId, $name2, $email2);
    $uStmt->execute();
    $staffId2 = (int)$conn->insert_id;
    $uStmt->close();

    // 7. Configure Staff Salary Structures
    // Staff 1: Rs. 100,000 Gross, Bank Alfalah, Tier 5 EOBI
    $saved1 = $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'employee_code'     => 'EMP-001',
        'gross_salary'      => 100000.00,
        'evening_allowance' => 15000.00,
        'eobi_slab_id'      => $tier5Id,
        'is_eobi_exempt'    => 0,
        'disbursement_mode' => 'Bank',
        'bank_name'         => 'Bank Alfalah',
        'bank_account_no'   => 'PK12ALFH000123456789'
    ]);
    payroll_assert($saved1, "Failed to save staff 1 salary structure.");

    // Staff 2: Rs. 50,000 Gross, Cash, Tier 1 EOBI
    $saved2 = $payrollService->configureStaffSalary($institutionId, $staffId2, [
        'employee_code'     => 'EMP-002',
        'gross_salary'      => 50000.00,
        'eobi_slab_id'      => $tier1Id,
        'is_eobi_exempt'    => 0,
        'disbursement_mode' => 'Cash'
    ]);
    payroll_assert($saved2, "Failed to save staff 2 salary structure.");
    echo "[PASS] Staff salary structures configured\n";

    // 8. Generate Monthly Payroll Run
    $adjustments = [
        $staffId1 => [
            'arrears'        => 5000.00,
            'bonus'          => 10000.00,
            'loan_deduction' => 4000.00,
            'income_tax'     => 2500.00
        ]
    ];
    $monthName = 'September';
    $yearInt = 2026;
    $payrollResult = $payrollService->generateMonthlyPayroll($institutionId, $monthName, $yearInt, 1, $adjustments);
    payroll_assert($payrollResult['success'], "Monthly payroll compilation failed.");
    $runId = (int)$payrollResult['payroll_run_id'];
    payroll_assert($runId > 0, "Payroll run ID must be returned.");
    payroll_assert($payrollResult['staff_count'] == 2, "Expected 2 staff members in payroll run.");
    echo "[PASS] Monthly payroll compiled successfully (Run ID: $runId)\n";

    // 9. Verify Individual Staff Pay Slip
    $slip1 = $payrollService->getStaffPaySlip($institutionId, $runId, $staffId1);
    payroll_assert($slip1 !== null, "Pay slip 1 not found.");
    // Staff 1 Total Gross = 100000 (mor) + 15000 (eve) + 5000 (arrear) + 10000 (bonus) = 130,000
    payroll_assert($slip1['total_gross'] == 130000.00, "Staff 1 total gross should be 130,000, got {$slip1['total_gross']}");
    // Staff 1 Deductions = 407 (eobi) + 2500 (tax) + 4000 (loan) = 6907
    payroll_assert($slip1['total_deductions'] == 6907.00, "Staff 1 total deductions should be 6907, got {$slip1['total_deductions']}");
    // Staff 1 Net = 130000 - 6907 = 123093
    payroll_assert($slip1['net_salary'] == 123093.00, "Staff 1 net salary should be 123093, got {$slip1['net_salary']}");
    payroll_assert(strpos($slip1['net_salary_in_words'], 'RUPEES ONE HUNDRED TWENTY THREE THOUSAND NINETY THREE') !== false, "Net salary in words mismatch: {$slip1['net_salary_in_words']}");
    echo "[PASS] Staff pay slip calculations and words verified\n";

    // 10. Verify Bank Alfalah Transfer List
    $summary = $payrollService->getPayrollSummaryByMode($institutionId, $runId);
    payroll_assert(isset($summary['modes']['Bank']), "Expected Bank mode in summary.");
    payroll_assert(isset($summary['modes']['Cash']), "Expected Cash mode in summary.");
    payroll_assert(count($summary['bank_items']) == 1, "Expected 1 staff member on Bank Alfalah transfer list.");
    payroll_assert($summary['bank_items'][0]['bank_account_no'] === 'PK12ALFH000123456789', "Bank account number mismatch.");
    payroll_assert($summary['bank_items'][0]['net_salary'] == 123093.00, "Bank transfer amount mismatch.");
    echo "[PASS] Bank Alfalah transfer schedule verified\n";

    // 11. Verify Monthly EOBI Schedule
    $eobiSchedule = $payrollService->getMonthlyEobiSchedule($institutionId, $runId);
    payroll_assert($eobiSchedule['staff_count'] == 2, "Expected 2 staff members on EOBI schedule.");
    // Staff 1 (Tier 5: Emp 407, Col 2035) + Staff 2 (Tier 1: Emp 130, Col 650)
    // Tot Emp = 407 + 130 = 537; Tot Col = 2035 + 650 = 2685; Grand = 3222
    payroll_assert($eobiSchedule['total_employee'] == 537.00, "EOBI total employee share mismatch.");
    payroll_assert($eobiSchedule['total_employer'] == 2685.00, "EOBI total employer share mismatch.");
    payroll_assert($eobiSchedule['grand_total'] == 3222.00, "EOBI grand total remittance mismatch.");
    echo "[PASS] Monthly EOBI statutory deposit schedule verified (Grand Total: Rs. {$eobiSchedule['grand_total']})\n";

    // 12. Finalize Payroll Run
    $finalized = $payrollService->finalizePayrollRun($institutionId, $runId);
    payroll_assert($finalized, "Finalization failed.");
    $slipAfterFinalize = $payrollService->getStaffPaySlip($institutionId, $runId, $staffId1);
    payroll_assert($slipAfterFinalize['run_status'] === 'finalized', "Run status should be finalized.");
    echo "[PASS] Payroll run finalized and locked successfully\n";

    echo "\n>>> ALL PAYROLL & EOBI TESTS PASSED! <<<\n";

} catch (Throwable $e) {
    echo "\n[FAIL] Test Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    // Teardown test data
    if ($institutionId > 0) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_eobi_slabs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM users WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM institutions WHERE id = $institutionId");
        echo "[TEARDOWN] Test records cleaned up.\n";
    }
}
