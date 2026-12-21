<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Lifecycle Test Suite
 * Tests 63/17/10/5/5 gross salary breakdown, EOBI dual contribution tiers,
 * monthly compilation, bank transfer list, pay slips, and EOBI schedules.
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
$institutionId2 = 0;
$staffId1 = 0;
$staffId2 = 0;
$runId = 0;
$hadFailure = false;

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

    $savedSettings = $payrollService->savePayrollSettings($institutionId, [
        'basic_rate_percent' => 60,
        'house_rate_percent' => 20,
        'medical_rate_percent' => 10,
        'conveyance_rate_percent' => 5,
        'default_bank_name' => 'Test Default Bank'
    ]);
    payroll_assert($savedSettings, "Payroll settings saved.");
    $settings = $payrollService->getPayrollSettings($institutionId);
    payroll_assert($settings['default_bank_name'] === 'Test Default Bank', "Default bank setting saved.");

    $rejectedBadSettings = false;
    try {
        $payrollService->savePayrollSettings($institutionId, [
            'basic_rate_percent' => 70,
            'house_rate_percent' => 20,
            'medical_rate_percent' => 10,
            'conveyance_rate_percent' => 10
        ]);
    } catch (InvalidArgumentException $e) {
        $rejectedBadSettings = true;
    }
    payroll_assert($rejectedBadSettings, "Payroll settings totaling more than 100% must be rejected.");
    echo "[PASS] Invalid payroll percentage totals are rejected\n";

    $instName2 = 'DEV_TEST Payroll Inst B ' . $suffix;
    $instEmail2 = 'dev_test_payroll_b_' . strtolower($suffix) . '@example.invalid';
    $instStmt2 = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instStmt2->bind_param('ss', $instName2, $instEmail2);
    $instStmt2->execute();
    $institutionId2 = (int)$conn->insert_id;
    $instStmt2->close();

    $savedSettings2 = $payrollService->savePayrollSettings($institutionId2, [
        'basic_rate_percent' => 50,
        'house_rate_percent' => 25,
        'medical_rate_percent' => 15,
        'conveyance_rate_percent' => 5,
        'default_bank_name' => 'Second Test Bank'
    ]);
    payroll_assert($savedSettings2, "Second institution payroll settings saved.");
    $settings2 = $payrollService->getPayrollSettings($institutionId2);
    payroll_assert($settings2['basic_rate_percent'] == 50.00 && $settings['basic_rate_percent'] == 60.00, "Payroll settings stay isolated by institution.");

    $customSlabSaved = $payrollService->saveEobiSlab($institutionId, [
        'slab_name' => 'DEV_TEST Custom Policy',
        'minimum_wage' => 55000,
        'contribution_basis' => 'gross_salary',
        'employee_rate_percent' => 2,
        'employer_rate_percent' => 3,
        'employee_fixed_amount' => 550,
        'employer_fixed_amount' => 2750,
        'effective_from' => '2027-01-01',
        'is_active' => 1
    ]);
    payroll_assert($customSlabSaved, "Custom EOBI policy saved.");

    $customSlabSaved2 = $payrollService->saveEobiSlab($institutionId2, [
        'slab_name' => 'DEV_TEST Second Institution Policy',
        'minimum_wage' => 70000,
        'contribution_basis' => 'minimum_wage',
        'employee_rate_percent' => 1,
        'employer_rate_percent' => 4,
        'employee_fixed_amount' => 0,
        'employer_fixed_amount' => 0,
        'effective_from' => '2026-01-01',
        'is_active' => 1
    ]);
    payroll_assert($customSlabSaved2, "Second institution EOBI policy saved.");

    foreach ([
        ['employee_rate_percent' => -10, 'effective_from' => '2026-01-01'],
        ['employee_rate_percent' => 1, 'effective_from' => '2026-05-01', 'effective_to' => '2026-04-30']
    ] as $badSlab) {
        $rejectedBadSlab = false;
        try {
            $payrollService->saveEobiSlab($institutionId, array_merge([
                'slab_name' => 'DEV_TEST Bad Policy',
                'minimum_wage' => 10000,
                'contribution_basis' => 'minimum_wage',
                'employer_rate_percent' => 5,
                'employee_fixed_amount' => 0,
                'employer_fixed_amount' => 0,
                'is_active' => 1
            ], $badSlab));
        } catch (InvalidArgumentException $e) {
            $rejectedBadSlab = true;
        }
        payroll_assert($rejectedBadSlab, "Invalid EOBI slab payload must be rejected.");
    }

    echo "[PASS] Invalid EOBI slab rates and date windows are rejected\n";

    // 3. Test configurable Gross Salary Decomposition
    $breakdown = $payrollService->calculateSalaryBreakdown(100000.00, $settings);
    payroll_assert($breakdown['basic'] == 60000.00, "Basic should be 60% (Rs. 60,000), got {$breakdown['basic']}");
    payroll_assert($breakdown['house'] == 20000.00, "House Rent should be 20% (Rs. 20,000), got {$breakdown['house']}");
    payroll_assert($breakdown['medical'] == 10000.00, "Medical should be 10% (Rs. 10,000), got {$breakdown['medical']}");
    payroll_assert($breakdown['conveyance'] == 5000.00, "Conveyance should be 5% (Rs. 5,000), got {$breakdown['conveyance']}");
    payroll_assert($breakdown['utility'] == 5000.00, "Utility should be remainder (Rs. 5,000), got {$breakdown['utility']}");
    $sumCheck = $breakdown['basic'] + $breakdown['house'] + $breakdown['medical'] + $breakdown['conveyance'] + $breakdown['utility'];
    payroll_assert($sumCheck == 100000.00, "Total allowances sum must equal gross pay exactly.");
    echo "[PASS] Configurable gross breakdown formula verified\n";

    // 4. Test EOBI Slabs Calculation
    $slabs = $payrollService->getEobiSlabs($institutionId);
    payroll_assert(count($slabs) >= 2, "Expected at least 2 EOBI slabs.");
    $tier1Id = $slabs[0]['id'];
    $tier5Id = $slabs[1]['id'];

    // Inactive explicit slab must not apply; it falls through to active tenant policy.
    $inactiveExplicit = $payrollService->calculateEobi(50000.00, $tier1Id, false, $institutionId, '2026-09-28');
    payroll_assert($inactiveExplicit['employee_share'] == 407.00, "Inactive explicit EOBI slab should fall back to active policy.");
    payroll_assert($inactiveExplicit['employer_share'] == 2035.00, "Inactive explicit EOBI slab employer share should fall back to active policy.");

    // Tier 5 calculation
    $eobiTier5 = $payrollService->calculateEobi(80000.00, $tier5Id, false, $institutionId);
    payroll_assert($eobiTier5['employee_share'] == 407.00, "Tier 5 employee share should be Rs. 407");
    payroll_assert($eobiTier5['employer_share'] == 2035.00, "Tier 5 employer share should be Rs. 2035");
    payroll_assert($eobiTier5['total_eobi'] == 2442.00, "Tier 5 total should be Rs. 2442");

    $futurePolicy = $payrollService->calculateEobi(100000.00, null, false, $institutionId, '2027-02-28');
    payroll_assert($futurePolicy['employee_share'] == 2000.00, "Gross-basis employee share should be 2% of gross.");
    payroll_assert($futurePolicy['employer_share'] == 3000.00, "Gross-basis employer share should be 3% of gross.");

    $oldPolicy = $payrollService->calculateEobi(100000.00, null, false, $institutionId, '2026-09-28');
    payroll_assert($oldPolicy['employee_share'] == 407.00, "Future EOBI policy must not affect earlier payroll dates.");

    $secondPolicy = $payrollService->calculateEobi(100000.00, null, false, $institutionId2, '2026-09-28');
    payroll_assert($secondPolicy['employee_share'] == 700.00, "Second institution EOBI employee share uses its own wage policy.");
    payroll_assert($secondPolicy['employer_share'] == 2800.00, "Second institution EOBI employer share uses its own wage policy.");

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
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, designation, cnic) VALUES (?, ?, ?, 'hash', 'teacher', 'Senior Instructor', '42101-1234567-1')");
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
    // Staff 1: Rs. 100,000 Gross, bank transfer, Tier 5 EOBI
    $saved1 = $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'employee_code'     => 'EMP-001',
        'gross_salary'      => 100000.00,
        'evening_allowance' => 15000.00,
        'eobi_slab_id'      => $tier5Id,
        'is_eobi_exempt'    => 0,
        'disbursement_mode' => 'Bank',
        'bank_account_no'   => 'PK12ALFH000123456789'
    ]);
    payroll_assert($saved1, "Failed to save staff 1 salary structure.");

    // Staff 2: Rs. 50,000 Gross, Cash, active EOBI policy
    $saved2 = $payrollService->configureStaffSalary($institutionId, $staffId2, [
        'employee_code'     => 'EMP-002',
        'gross_salary'      => 50000.00,
        'eobi_slab_id'      => $tier5Id,
        'is_eobi_exempt'    => 0,
        'disbursement_mode' => 'Cash'
    ]);
    payroll_assert($saved2, "Failed to save staff 2 salary structure.");
    echo "[PASS] Staff salary structures configured\n";

    $augustResult = $payrollService->generateMonthlyPayroll($institutionId, 'August', 2026, $staffId1);
    payroll_assert($augustResult['success'], "Backdated August payroll compilation failed.");
    $augustRunId = (int)$augustResult['payroll_run_id'];
    $augustRecompile = $payrollService->generateMonthlyPayroll($institutionId, 'August', 2026, $staffId1);
    payroll_assert((int)$augustRecompile['payroll_run_id'] === $augustRunId, "Draft recompilation should reuse the existing August payroll run.");
    $dateStmt = $conn->prepare("SELECT run_date FROM staff_payroll_runs WHERE id = ? AND institution_id = ?");
    $dateStmt->bind_param('ii', $augustRunId, $institutionId);
    $dateStmt->execute();
    $augustRunDate = $dateStmt->get_result()->fetch_assoc()['run_date'] ?? '';
    $dateStmt->close();
    payroll_assert($augustRunDate === '2026-08-28', "Backdated payroll run_date should use the target period, got {$augustRunDate}.");
    echo "[PASS] Backdated draft recompilation preserves target payroll period date\n";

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
    $payrollResult = $payrollService->generateMonthlyPayroll($institutionId, $monthName, $yearInt, $staffId1, $adjustments);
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

    // 10. Verify bank transfer list
    $summary = $payrollService->getPayrollSummaryByMode($institutionId, $runId);
    payroll_assert(isset($summary['modes']['Bank']), "Expected Bank mode in summary.");
    payroll_assert(isset($summary['modes']['Cash']), "Expected Cash mode in summary.");
    payroll_assert(count($summary['bank_items']) == 1, "Expected 1 staff member on bank transfer list.");
    payroll_assert($summary['bank_items'][0]['bank_account_no'] === 'PK12ALFH000123456789', "Bank account number mismatch.");
    payroll_assert($summary['bank_items'][0]['net_salary'] == 123093.00, "Bank transfer amount mismatch.");
    echo "[PASS] Bank transfer schedule verified\n";

    // 11. Verify Monthly EOBI Schedule
    $eobiSchedule = $payrollService->getMonthlyEobiSchedule($institutionId, $runId);
    payroll_assert($eobiSchedule['staff_count'] == 2, "Expected 2 staff members on EOBI schedule.");
    // Staff 1 and Staff 2 use active Tier 5 policy: Emp 407, Col 2035 each.
    payroll_assert($eobiSchedule['total_employee'] == 814.00, "EOBI total employee share mismatch.");
    payroll_assert($eobiSchedule['total_employer'] == 4070.00, "EOBI total employer share mismatch.");
    payroll_assert($eobiSchedule['grand_total'] == 4884.00, "EOBI grand total remittance mismatch.");
    echo "[PASS] Monthly EOBI statutory deposit schedule verified (Grand Total: Rs. {$eobiSchedule['grand_total']})\n";

    // 12. Finalize Payroll Run
    $finalized = $payrollService->finalizePayrollRun($institutionId, $runId, $staffId1);
    payroll_assert($finalized, "Finalization failed.");
    $slipAfterFinalize = $payrollService->getStaffPaySlip($institutionId, $runId, $staffId1);
    payroll_assert($slipAfterFinalize['run_status'] === 'finalized', "Run status should be finalized.");
    echo "[PASS] Payroll run finalized and locked successfully\n";

    // 13. Re-finalization prevention
    $reFinalize = $payrollService->finalizePayrollRun($institutionId, $runId, null, true);
    payroll_assert(is_array($reFinalize) && $reFinalize['success'] === false, "Re-finalizing already finalized run should fail.");
    payroll_assert(str_contains($reFinalize['message'], 'already finalized'), "Expected 'already finalized' message.");
    echo "[PASS] Re-finalizing an already finalized run is rejected with structured message\n";

    // 14. Duplicate generation protection on finalized run
    $lockedThrown = false;
    try {
        $payrollService->generateMonthlyPayroll($institutionId, 'September', 2026, $staffId1);
    } catch (RuntimeException $e) {
        if (str_contains($e->getMessage(), 'already finalized and locked')) {
            $lockedThrown = true;
        }
    }
    payroll_assert($lockedThrown, "Generating monthly payroll for a finalized period must throw locked exception.");
    echo "[PASS] Duplicate generation on finalized payroll run blocked\n";

    // 15. Graceful draft recalculation and race fallback
    $resOct1 = $payrollService->generateMonthlyPayroll($institutionId, 'October', 2026, $staffId1);
    $draftRunId2 = (int)($resOct1['payroll_run_id'] ?? 0);
    payroll_assert($draftRunId2 > 0 && $draftRunId2 !== $runId, "Draft run for new period created.");
    $resOct2 = $payrollService->generateMonthlyPayroll($institutionId, 'October', 2026, $staffId1);
    $recompDraftId = (int)($resOct2['payroll_run_id'] ?? 0);
    payroll_assert($recompDraftId === $draftRunId2, "Recalculating draft run preserved run ID: {$recompDraftId}");
    echo "[PASS] Draft payroll recalculation gracefully handles existing draft run without duplicate key crash\n";

    // 16. Hard accounting failure atomic rollback
    // Seed standard chart of accounts and voucher types
    $daybook = new DaybookService($conn, $institutionId);
    $daybook->ensureDefaultVoucherTypes();
    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_active)
                  VALUES ($institutionId, '5001', 'Staff Salaries', 'Expense', 1)");
    $expAccId = (int)$conn->insert_id;
    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_cash_account, is_active)
                  VALUES ($institutionId, '1001', 'Petty Cash', 'Asset', 1, 1)");
    $cashAccId = (int)$conn->insert_id;
    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_bank_account, is_active)
                  VALUES ($institutionId, '1002', 'Bank Account', 'Asset', 1, 1)");
    $bankAccId = (int)$conn->insert_id;

    $conn->query("INSERT INTO accounting_account_mappings (institution_id, mapping_key, account_id) VALUES ($institutionId, 'payroll_expense', $expAccId)");
    $conn->query("INSERT INTO accounting_account_mappings (institution_id, mapping_key, account_id) VALUES ($institutionId, 'payroll_cash', $cashAccId)");
    $conn->query("INSERT INTO accounting_account_mappings (institution_id, mapping_key, account_id) VALUES ($institutionId, 'payroll_bank', $bankAccId)");

    // Deactivate CPV voucher type so Daybook voucher posting encounters a hard error
    $conn->query("UPDATE accounting_voucher_types SET is_active = 0 WHERE institution_id = $institutionId AND type_code = 'CPV'");

    $hardFailResult = $payrollService->finalizePayrollRun($institutionId, $draftRunId2, $staffId1, true);
    payroll_assert(is_array($hardFailResult) && $hardFailResult['success'] === false, "Finalization must fail when Daybook voucher posting encounters hard failure.");
    payroll_assert(str_contains($hardFailResult['message'], 'accounting vouchers were not posted'), "Expected accounting vouchers error message.");

    // Verify DB run status is still 'draft' and finalized_at is NULL
    $checkRunStmt = $conn->prepare("SELECT status, finalized_at FROM staff_payroll_runs WHERE id = ?");
    $checkRunStmt->bind_param("i", $draftRunId2);
    $checkRunStmt->execute();
    $runRow = $checkRunStmt->get_result()->fetch_assoc();
    $checkRunStmt->close();

    payroll_assert($runRow['status'] === 'draft', "Run status must remain/revert to 'draft' on hard accounting failure.");
    payroll_assert(empty($runRow['finalized_at']), "finalized_at must be NULL after rollback.");

    // Verify no orphaned vouchers were left
    $checkVStmt = $conn->prepare("SELECT COUNT(*) as v_count FROM accounting_vouchers WHERE institution_id = ? AND source_id = ?");
    $checkVStmt->bind_param("ii", $institutionId, $draftRunId2);
    $checkVStmt->execute();
    $vCount = (int)$checkVStmt->get_result()->fetch_assoc()['v_count'];
    $checkVStmt->close();
    payroll_assert($vCount === 0, "No vouchers should remain after atomic rollback on hard posting failure.");
    echo "[PASS] Atomic rollback on hard accounting failure verified (run reverted to draft, 0 vouchers left)\n";

    // Reactivate CPV and verify successful finalization with posted vouchers
    $conn->query("UPDATE accounting_voucher_types SET is_active = 1 WHERE institution_id = $institutionId AND type_code = 'CPV'");
    $cleanFinResult = $payrollService->finalizePayrollRun($institutionId, $draftRunId2, $staffId1, true);
    payroll_assert(is_array($cleanFinResult) && $cleanFinResult['success'] === true, "Finalization succeeds when voucher posting succeeds.");
    payroll_assert(str_contains($cleanFinResult['message'], 'finalized successfully'), "Message confirms successful finalization.");
    echo "[PASS] Successful finalization with accounting vouchers verified\n";

    // =========================================================================
    // 17. PHASE 2: AUTOMATIC STAFF LOAN RECOVERY DURING PAYROLL
    // =========================================================================
    echo "\n--- Phase 2: Staff Loan Auto-Recovery Lifecycle Tests ---\n";

    // Setup:
    // Loan A: Staff 1, Principal 20,000, Installment 5,000, Balance 20,000, Status 'active'
    $loanA = $payrollService->saveStaffLoanAccount($institutionId, [
        'staff_id'            => $staffId1,
        'loan_type'           => 'loan',
        'reference_no'        => 'LN-TEST-A-' . $suffix,
        'principal_amount'    => 20000.00,
        'monthly_installment' => 5000.00,
        'issued_date'         => '2026-09-01',
        'status'              => 'active'
    ], $staffId1);
    payroll_assert(!empty($loanA['success']), "Loan A creation failed: " . ($loanA['message'] ?? ''));
    $loanAId = (int)$loanA['loan_id'];

    // Loan B (Paused): Staff 1, Principal 10,000, Installment 2,000, Balance 10,000, Status 'paused'
    $loanB = $payrollService->saveStaffLoanAccount($institutionId, [
        'staff_id'            => $staffId1,
        'loan_type'           => 'loan',
        'reference_no'        => 'LN-TEST-B-' . $suffix,
        'principal_amount'    => 10000.00,
        'monthly_installment' => 2000.00,
        'issued_date'         => '2026-09-01',
        'status'              => 'paused'
    ], $staffId1);
    payroll_assert(!empty($loanB['success']), "Loan B creation failed: " . ($loanB['message'] ?? ''));
    $loanBId = (int)$loanB['loan_id'];

    // Loan C (Capped): Staff 2, Principal 10,000, Installment 5,000, Prior recovery 7,000 => Remaining balance 3,000 (balance < installment)
    $loanC = $payrollService->saveStaffLoanAccount($institutionId, [
        'staff_id'            => $staffId2,
        'loan_type'           => 'advance',
        'reference_no'        => 'LN-TEST-C-' . $suffix,
        'principal_amount'    => 10000.00,
        'monthly_installment' => 5000.00,
        'issued_date'         => '2026-08-01',
        'status'              => 'active'
    ], $staffId1);
    payroll_assert(!empty($loanC['success']), "Loan C creation failed: " . ($loanC['message'] ?? ''));
    $loanCId = (int)$loanC['loan_id'];

    $priorRec = $payrollService->recordStaffLoanRecovery($institutionId, $loanCId, 7000.00, '2026-08-15', $staffId1, 'Prior partial recovery');
    payroll_assert(!empty($priorRec['success']), "Prior recovery failed: " . ($priorRec['message'] ?? ''));

    // Loan D: Another tenant (institutionId2), Staff of tenant 2
    $uStmt2 = $conn->prepare("INSERT INTO users (institution_id, name, email, role, password) VALUES (?, 'Tenant B Staff', ?, 'staff', 'hash')");
    $emailB = 'staff_b_' . strtolower($suffix) . '@example.invalid';
    $uStmt2->bind_param('is', $institutionId2, $emailB);
    $uStmt2->execute();
    $tenant2StaffId = (int)$conn->insert_id;
    $uStmt2->close();

    $loanD = $payrollService->saveStaffLoanAccount($institutionId2, [
        'staff_id'            => $tenant2StaffId,
        'loan_type'           => 'loan',
        'reference_no'        => 'LN-TEST-D-' . $suffix,
        'principal_amount'    => 50000.00,
        'monthly_installment' => 10000.00,
        'issued_date'         => '2026-09-01',
        'status'              => 'active'
    ], $tenant2StaffId);
    payroll_assert(!empty($loanD['success']), "Loan D (Tenant B) creation failed: " . ($loanD['message'] ?? ''));
    $loanDId = (int)$loanD['loan_id'];

    // Test 1: Active loan included in payroll item loan_deduction
    // Test 2: Paused loan excluded
    // Test 3: Recovery amount capped at outstanding balance
    // Test 4: Draft payroll generation does not mutate loan balances
    $novResult = $payrollService->generateMonthlyPayroll($institutionId, 'November', 2026, $staffId1);
    payroll_assert(!empty($novResult['success']), "November payroll generation failed.");
    $novRunId = (int)$novResult['payroll_run_id'];

    // Fetch items for November run
    $itemsStmt = $conn->prepare("SELECT staff_id, loan_deduction, total_deductions, net_salary FROM staff_payroll_items WHERE payroll_run_id = ? AND institution_id = ?");
    $itemsStmt->bind_param('ii', $novRunId, $institutionId);
    $itemsStmt->execute();
    $novItems = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemsStmt->close();

    $staff1Item = null;
    $staff2Item = null;
    foreach ($novItems as $item) {
        if ((int)$item['staff_id'] === $staffId1) $staff1Item = $item;
        if ((int)$item['staff_id'] === $staffId2) $staff2Item = $item;
    }

    payroll_assert($staff1Item !== null, "Staff 1 payroll item missing.");
    payroll_assert($staff2Item !== null, "Staff 2 payroll item missing.");

    // Assertion 1 & 2: Staff 1 has active loan A (5,000) and paused loan B (2,000). loan_deduction must be exactly 5,000 (paused excluded)
    payroll_assert((float)$staff1Item['loan_deduction'] == 5000.00, "Active loan A (5000) should be included, paused loan B (2000) excluded. Got: {$staff1Item['loan_deduction']}");
    echo "[PASS] Active loan included in payroll item loan_deduction and paused loan excluded\n";

    // Assertion 3: Staff 2 has active loan C with installment 5000 but balance 3000. loan_deduction must be capped at 3000
    payroll_assert((float)$staff2Item['loan_deduction'] == 3000.00, "Recovery amount must be capped at outstanding balance (3000). Got: {$staff2Item['loan_deduction']}");
    echo "[PASS] Recovery amount capped at outstanding balance (3000 vs 5000 installment)\n";

    // Assertion 4: Draft payroll generation does not mutate loan balances
    $checkLoanA = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanAId")->fetch_assoc();
    $checkLoanC = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanCId")->fetch_assoc();
    payroll_assert((float)$checkLoanA['balance_amount'] == 20000.00 && (float)$checkLoanA['recovered_amount'] == 0.00, "Draft payroll generation must not mutate Loan A balance.");
    payroll_assert((float)$checkLoanC['balance_amount'] == 3000.00 && (float)$checkLoanC['recovered_amount'] == 7000.00, "Draft payroll generation must not mutate Loan C balance.");

    // And verify 0 payroll recovery rows exist
    $recCountDraft = (int)$conn->query("SELECT COUNT(*) as c FROM staff_loan_recoveries WHERE institution_id = $institutionId AND recovery_type = 'payroll'")->fetch_assoc()['c'];
    payroll_assert($recCountDraft === 0, "Draft payroll generation must not create recovery rows.");
    echo "[PASS] Draft payroll generation does not mutate loan balances or insert recovery rows\n";

    // Test 9: Rollback on finalization/accounting failure also rolls back loan recovery
    // Temporarily deactivate CPV so finalization Daybook hook fails
    $conn->query("UPDATE accounting_voucher_types SET is_active = 0 WHERE institution_id = $institutionId AND type_code = 'CPV'");
    $failFin = $payrollService->finalizePayrollRun($institutionId, $novRunId, $staffId1, true);
    payroll_assert(is_array($failFin) && $failFin['success'] === false, "Finalization must fail when Daybook hook fails.");

    // Verify run reverted to draft
    $runStatusAfterFail = $conn->query("SELECT status FROM staff_payroll_runs WHERE id = $novRunId")->fetch_assoc()['status'];
    payroll_assert($runStatusAfterFail === 'draft', "Run must revert to 'draft' after accounting failure.");

    // Verify loan accounts were rolled back
    $checkRollbackA = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanAId")->fetch_assoc();
    $checkRollbackC = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanCId")->fetch_assoc();
    payroll_assert((float)$checkRollbackA['balance_amount'] == 20000.00 && (float)$checkRollbackA['recovered_amount'] == 0.00, "Loan A balance must remain 20,000 after rollback.");
    payroll_assert((float)$checkRollbackC['balance_amount'] == 3000.00 && (float)$checkRollbackC['recovered_amount'] == 7000.00 && $checkRollbackC['status'] === 'active', "Loan C balance must remain 3,000 and active after rollback.");

    // Verify recovery rows deleted on rollback
    $recCountRollback = (int)$conn->query("SELECT COUNT(*) as c FROM staff_loan_recoveries WHERE payroll_run_id = $novRunId")->fetch_assoc()['c'];
    payroll_assert($recCountRollback === 0, "All recovery rows must be deleted on finalization failure rollback.");
    echo "[PASS] Rollback on accounting failure also rolls back loan recovery updates and rows\n";

    // Reactivate CPV for successful finalization
    $conn->query("UPDATE accounting_voucher_types SET is_active = 1 WHERE institution_id = $institutionId AND type_code = 'CPV'");

    // Test 5: Finalization creates exactly one payroll recovery row per loan
    // Test 6: Finalization updates recovered/balance amounts
    // Test 7: Loan auto-settles when fully recovered
    $cleanFin = $payrollService->finalizePayrollRun($institutionId, $novRunId, $staffId1, true);
    payroll_assert(is_array($cleanFin) && $cleanFin['success'] === true, "Payroll finalization failed: " . ($cleanFin['message'] ?? ''));

    // Verify recovery rows
    $recRows = $conn->query("SELECT * FROM staff_loan_recoveries WHERE payroll_run_id = $novRunId ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
    payroll_assert(count($recRows) === 2, "Expected exactly 2 recovery rows (1 for Loan A, 1 for Loan C), got " . count($recRows));

    $recA = null;
    $recC = null;
    foreach ($recRows as $r) {
        if ((int)$r['loan_account_id'] === $loanAId) $recA = $r;
        if ((int)$r['loan_account_id'] === $loanCId) $recC = $r;
    }
    payroll_assert($recA !== null, "Recovery row for Loan A missing.");
    payroll_assert($recC !== null, "Recovery row for Loan C missing.");
    payroll_assert((float)$recA['amount'] == 5000.00, "Loan A recovery amount should be 5000. Got {$recA['amount']}");
    payroll_assert($recA['recovery_type'] === 'payroll', "Loan A recovery type must be 'payroll'.");
    payroll_assert((float)$recC['amount'] == 3000.00, "Loan C recovery amount should be 3000. Got {$recC['amount']}");
    payroll_assert($recC['recovery_type'] === 'payroll', "Loan C recovery type must be 'payroll'.");
    echo "[PASS] Finalization creates exactly one payroll recovery row per loan\n";

    // Assertion 6: Finalization updates recovered/balance amounts
    $finalLoanA = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanAId")->fetch_assoc();
    payroll_assert((float)$finalLoanA['recovered_amount'] == 5000.00, "Loan A recovered amount should be 5000, got {$finalLoanA['recovered_amount']}");
    payroll_assert((float)$finalLoanA['balance_amount'] == 15000.00, "Loan A balance should be 15000, got {$finalLoanA['balance_amount']}");
    payroll_assert($finalLoanA['status'] === 'active', "Loan A status should remain 'active'.");
    echo "[PASS] Finalization updates recovered and balance amounts correctly\n";

    // Assertion 7: Loan auto-settles when fully recovered
    $finalLoanC = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanCId")->fetch_assoc();
    payroll_assert((float)$finalLoanC['recovered_amount'] == 10000.00, "Loan C recovered amount should be 10000 (7000 prior + 3000 payroll), got {$finalLoanC['recovered_amount']}");
    payroll_assert((float)$finalLoanC['balance_amount'] == 0.00, "Loan C balance should be 0, got {$finalLoanC['balance_amount']}");
    payroll_assert($finalLoanC['status'] === 'settled', "Loan C should auto-settle to 'settled' status, got {$finalLoanC['status']}");
    echo "[PASS] Loan auto-settles to 'settled' when fully recovered\n";

    // Test 8: Re-finalizing does not duplicate recovery
    $reFin = $payrollService->finalizePayrollRun($institutionId, $novRunId, $staffId1, true);
    payroll_assert(is_array($reFin) && $reFin['success'] === false, "Re-finalizing should be rejected.");
    $recCountAfterReFin = (int)$conn->query("SELECT COUNT(*) as c FROM staff_loan_recoveries WHERE payroll_run_id = $novRunId")->fetch_assoc()['c'];
    payroll_assert($recCountAfterReFin === 2, "Re-finalizing must not duplicate recovery rows. Got {$recCountAfterReFin}");
    echo "[PASS] Re-finalizing does not duplicate recovery rows\n";

    // Test 10: Tenant isolation: another institution's loan is never touched
    $checkLoanD = $conn->query("SELECT balance_amount, recovered_amount, status FROM staff_loan_accounts WHERE id = $loanDId")->fetch_assoc();
    payroll_assert((float)$checkLoanD['balance_amount'] == 50000.00 && (float)$checkLoanD['recovered_amount'] == 0.00, "Tenant B loan must never be touched by Tenant A payroll.");
    $recCountTenantB = (int)$conn->query("SELECT COUNT(*) as c FROM staff_loan_recoveries WHERE institution_id = $institutionId2")->fetch_assoc()['c'];
    payroll_assert($recCountTenantB === 0, "Tenant B must have 0 recoveries from Tenant A payroll.");
    echo "[PASS] Tenant isolation verified: another institution's loan is never touched\n";

    echo "\n--- Phase 3: Attendance & Late Joining Payroll Deduction Tests ---\n";

    // Set joining dates for staff members
    // Staff 1 joined Jan 2025 (pre-existing)
    $conn->query("UPDATE users SET joining_date = '2025-01-01' WHERE id = $staffId1");
    // Staff 2 joined Dec 11, 2026 (day 11 of December 2026 -> 10 non-worked days)
    $conn->query("UPDATE users SET joining_date = '2026-12-11' WHERE id = $staffId2");

    // Assertion 1: Policy disabled means no deduction
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 0,
        'enable_late_joining_deduction' => 0,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'gross_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 5.0,
        'notes'             => '5 excess leave days with policy disabled'
    ]);
    $decRun1 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $decRun1Id = (int)$decRun1['payroll_run_id'];

    $itemStaff1_1 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    $itemStaff2_1 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId2")->fetch_assoc();
    payroll_assert((float)$itemStaff1_1['excess_leave_deduction'] === 0.00, "Excess leave deduction must be 0 when policy is disabled. Got {$itemStaff1_1['excess_leave_deduction']}");
    payroll_assert((float)$itemStaff2_1['excess_leave_deduction'] === 0.00, "Late joining deduction must be 0 when policy is disabled. Got {$itemStaff2_1['excess_leave_deduction']}");
    echo "[PASS] Policy disabled: both excess leave and late joining deductions are 0.00\n";

    // Assertion 2: Gross-basis deduction uses gross / 30 & Excess leave days deduct correctly
    // Staff 1 gross = 100,000. Divisor = 30. Per-day = 3333.3333.
    // 3 excess leave days * (100000 / 30) = 10000.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 1,
        'enable_late_joining_deduction' => 0,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'gross_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 3.0,
        'notes'             => '3 excess leave days'
    ]);
    $decRun2 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff1_2 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$itemStaff1_2['excess_leave_deduction'] === 10000.00, "Gross-basis deduction for 3 days on 100k gross must be 10000.00. Got {$itemStaff1_2['excess_leave_deduction']}");
    echo "[PASS] Gross-basis deduction uses gross / 30: 3 days * 3333.33 = 10000.00\n";

    // Assertion 3: Basic-basis deduction uses basic / 30
    // Staff 1 basic = 63,000. Divisor = 30. Per-day = 2100.00.
    // 3 excess leave days * (63000 / 30) = 6300.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 1,
        'enable_late_joining_deduction' => 0,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'basic_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $decRun3 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff1_3 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$itemStaff1_3['excess_leave_deduction'] === 6300.00, "Basic-basis deduction for 3 days on 63k basic must be 6300.00. Got {$itemStaff1_3['excess_leave_deduction']}");
    echo "[PASS] Basic-basis deduction uses basic / 30: 3 days * 2100.00 = 6300.00\n";

    // Assertion 4: Paid leave allowance reduces chargeable leave days
    // Allowance = 2.0 days. Excess leave = 5.0 days -> Chargeable = 3.0 days.
    // 3 days * 2100.00 = 6300.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 1,
        'enable_late_joining_deduction' => 0,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 2.00,
        'deduction_basis'               => 'basic_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 5.0,
        'notes'             => '5 leave days with 2 paid allowance'
    ]);
    $decRun4 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff1_4 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$itemStaff1_4['excess_leave_deduction'] === 6300.00, "Chargeable days (5 - 2 = 3) * 2100 must be 6300.00. Got {$itemStaff1_4['excess_leave_deduction']}");

    // Also verify when excess leave days <= allowance (e.g. 1.5 days <= 2.0 allowance -> 0 deduction)
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 1.5,
        'notes'             => '1.5 leave days under 2 paid allowance'
    ]);
    $decRun4b = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff1_4b = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$itemStaff1_4b['excess_leave_deduction'] === 0.00, "Leave days <= allowance must yield 0.00 deduction. Got {$itemStaff1_4b['excess_leave_deduction']}");
    echo "[PASS] Paid leave allowance reduces chargeable leave days correctly\n";

    // Assertion 5: Late joining deduction calculates from join date
    // Staff 2 gross = 50,000. Joined 2026-12-11 -> 10 non-worked days before joining.
    // 10 days * (50000 / 30) = 16666.67
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 0,
        'enable_late_joining_deduction' => 1,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'gross_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $decRun5 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff2_5 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId2")->fetch_assoc();
    $itemStaff1_5 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$itemStaff2_5['excess_leave_deduction'] === 16666.67, "Late joining for Staff 2 (10 days * 1666.67) must be 16666.67. Got {$itemStaff2_5['excess_leave_deduction']}");
    payroll_assert((float)$itemStaff1_5['excess_leave_deduction'] === 0.00, "Pre-existing Staff 1 must have 0 late joining deduction. Got {$itemStaff1_5['excess_leave_deduction']}");
    echo "[PASS] Late joining deduction calculates correctly from join date (10 days = 16666.67)\n";

    // Assertion 6: Combined Excess Leave + Late Joining in same run
    // Staff 2: Excess leave days = 2.0 -> round(2 * (50000/30), 2) = 3333.33
    // Late joining = 16666.67
    // Total = round(3333.33 + 16666.67, 2) = 20000.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 1,
        'enable_late_joining_deduction' => 1,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'gross_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId2,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 2.0,
        'notes'             => '2 excess leave days'
    ]);
    $decRun6 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff2_6 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId2")->fetch_assoc();
    payroll_assert((float)$itemStaff2_6['excess_leave_deduction'] === 20000.00, "Combined excess leave (3333.33) and late joining (16666.67) must equal 20000.00. Got {$itemStaff2_6['excess_leave_deduction']}");
    echo "[PASS] Combined excess leave and late joining sum correctly to 20000.00\n";

    // Assertion 7: Manual override works only if policy allows it
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'                      => $staffId2,
        'payroll_month'                 => 'December',
        'payroll_year'                  => 2026,
        'excess_leave_days'             => 2.0,
        'manual_excess_leave_deduction' => 4500.00,
        'notes'                         => 'Manual override agreed with management'
    ]);
    $decRun7 = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $itemStaff2_7 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = $decRun1Id AND staff_id = $staffId2")->fetch_assoc();
    payroll_assert((float)$itemStaff2_7['excess_leave_deduction'] === 4500.00, "Manual override must replace automated calculation. Expected 4500.00, got {$itemStaff2_7['excess_leave_deduction']}");
    echo "[PASS] Manual override works when policy allows it (4500.00 applied)\n";

    // Assertion 8: Manual override is rejected if policy disallows it
    $payrollService->savePayrollSettings($institutionId, [
        'allow_manual_override'      => 0,
        'deduction_policy_submitted' => 1
    ]);
    // 8a: Month adjustment rejected
    $caughtMonthAdjException = false;
    try {
        $payrollService->saveStaffMonthAdjustment($institutionId, [
            'staff_id'                      => $staffId2,
            'payroll_month'                 => 'December',
            'payroll_year'                  => 2026,
            'excess_leave_days'             => 2.0,
            'manual_excess_leave_deduction' => 4500.00
        ]);
    } catch (InvalidArgumentException $e) {
        $caughtMonthAdjException = true;
    }
    payroll_assert($caughtMonthAdjException, "saveStaffMonthAdjustment must reject manual override when policy disallows it.");

    // 8b: Payroll run generation rejected when manual override passed in adjustments array
    $caughtGenException = false;
    try {
        $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1, [
            $staffId2 => ['excess_leave_deduction' => 4500.00]
        ]);
    } catch (InvalidArgumentException $e) {
        $caughtGenException = true;
    }
    payroll_assert($caughtGenException, "generateMonthlyPayroll must reject manual override when policy disallows it.");
    echo "[PASS] Manual override is rejected when policy disallows it (both in month adjustment and generation)\n";

    // Assertion 9: Tenant isolation verified
    // Tenant A adjustments and policy do not bleed into Tenant B
    $payrollService->configureStaffSalary($institutionId2, $tenant2StaffId, [
        'gross_salary'      => 50000.00,
        'evening_allowance' => 0.00,
        'special_allowance' => 0.00,
        'eobi_slab_id'      => null,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 0,
        'is_pf_active'      => 0,
        'disbursement_mode' => 'Bank',
        'status'            => 'active'
    ]);

    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 10.0
    ]);
    $tenantBAdj = $payrollService->getMonthAdjustments($institutionId2, 'December', 2026);
    payroll_assert(empty($tenantBAdj), "Tenant B must have 0 month adjustments. Got " . count($tenantBAdj));

    $runTenantB = $payrollService->generateMonthlyPayroll($institutionId2, 'December', 2026, $tenant2StaffId);
    $itemTenantB = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$runTenantB['payroll_run_id']} AND staff_id = $tenant2StaffId")->fetch_assoc();
    payroll_assert((float)$itemTenantB['excess_leave_deduction'] === 0.00, "Tenant B employee must not receive Tenant A deductions.");
    echo "[PASS] Tenant isolation verified: Tenant A adjustments do not leak to Tenant B\n";

    // Assertion 10: Payroll totals and net salary include deductions correctly
    // Restore allowable settings and run
    $payrollService->savePayrollSettings($institutionId, [
        'enable_excess_leave_deduction' => 1,
        'enable_late_joining_deduction' => 1,
        'salary_day_divisor'            => 30,
        'paid_leave_allowance_per_month' => 0.00,
        'deduction_basis'               => 'gross_salary',
        'allow_manual_override'         => 1,
        'deduction_policy_submitted'    => 1
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId1,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 3.0,
        'manual_excess_leave_deduction' => null
    ]);
    $payrollService->saveStaffMonthAdjustment($institutionId, [
        'staff_id'          => $staffId2,
        'payroll_month'     => 'December',
        'payroll_year'      => 2026,
        'excess_leave_days' => 0.0,
        'manual_excess_leave_deduction' => null
    ]);
    $decRunFinal = $payrollService->generateMonthlyPayroll($institutionId, 'December', 2026, $staffId1);
    $finalItems = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$decRunFinal['payroll_run_id']}")->fetch_all(MYSQLI_ASSOC);

    $calcSumGross = 0.0;
    $calcSumDeduct = 0.0;
    $calcSumNet = 0.0;
    foreach ($finalItems as $fi) {
        $expectedTotalDeduct = round(
            (float)$fi['eobi_employee'] + (float)$fi['sessi_amount'] + (float)$fi['income_tax'] +
            (float)$fi['provident_fund'] + (float)$fi['loan_deduction'] + (float)$fi['excess_leave_deduction'] +
            (float)$fi['other_deductions'],
            2
        );
        payroll_assert((float)$fi['total_deductions'] === $expectedTotalDeduct, "Item total_deductions ({$fi['total_deductions']}) must match sum of deduction columns ($expectedTotalDeduct).");
        $expectedNet = max(0.0, round((float)$fi['total_gross'] - $expectedTotalDeduct, 2));
        payroll_assert((float)$fi['net_salary'] === $expectedNet, "Item net_salary ({$fi['net_salary']}) must match total_gross - total_deductions ($expectedNet).");

        $calcSumGross += (float)$fi['total_gross'];
        $calcSumDeduct += (float)$fi['total_deductions'];
        $calcSumNet += (float)$fi['net_salary'];
    }

    $runHeader = $conn->query("SELECT * FROM staff_payroll_runs WHERE id = {$decRunFinal['payroll_run_id']}")->fetch_assoc();
    payroll_assert((float)$runHeader['total_gross_amount'] === round($calcSumGross, 2), "Run header total_gross must match items sum.");
    payroll_assert((float)$runHeader['total_deductions_amount'] === round($calcSumDeduct, 2), "Run header total_deductions must match items sum.");
    payroll_assert((float)$runHeader['total_net_payable'] === round($calcSumNet, 2), "Run header total_net_payable must match items sum.");
    echo "[PASS] Payroll totals and net salary include deductions correctly\n";

    // =========================================================================
    // SECTION 19: PHASE 4 — INCOME TAX WITHHOLDING ENGINE
    // =========================================================================
    echo "\n--- Section 19: Phase 4 — Income Tax Withholding Engine ---\n";

    // Setup 4 Income Tax Slabs for Tenant 1 (FY 2026-2027)
    // Slab 1: 0 - 600k (0%)
    $payrollService->saveIncomeTaxSlab($institutionId, [
        'fiscal_year'        => '2026-2027',
        'slab_name'          => 'Slab 1 (0 to 600k)',
        'annual_income_from' => 0.00,
        'annual_income_to'   => 600000.00,
        'fixed_tax_amount'   => 0.00,
        'rate_percent'       => 0.00,
        'excess_over_amount' => 0.00,
        'effective_from'     => '2026-07-01',
        'is_active'          => 1
    ]);

    // Slab 2: 600k+ to 1.2M (5% of excess over 600k)
    $payrollService->saveIncomeTaxSlab($institutionId, [
        'fiscal_year'        => '2026-2027',
        'slab_name'          => 'Slab 2 (600k to 1.2M)',
        'annual_income_from' => 600000.01,
        'annual_income_to'   => 1200000.00,
        'fixed_tax_amount'   => 0.00,
        'rate_percent'       => 5.00,
        'excess_over_amount' => 600000.00,
        'effective_from'     => '2026-07-01',
        'is_active'          => 1
    ]);

    // Slab 3: 1.2M+ to 2.4M (30,000 + 12.5% of excess over 1.2M)
    $payrollService->saveIncomeTaxSlab($institutionId, [
        'fiscal_year'        => '2026-2027',
        'slab_name'          => 'Slab 3 (1.2M to 2.4M)',
        'annual_income_from' => 1200000.01,
        'annual_income_to'   => 2400000.00,
        'fixed_tax_amount'   => 30000.00,
        'rate_percent'       => 12.50,
        'excess_over_amount' => 1200000.00,
        'effective_from'     => '2026-07-01',
        'is_active'          => 1
    ]);

    // Slab 4: Above 2.4M (Open-ended top slab: 180,000 + 22.5% of excess over 2.4M)
    $payrollService->saveIncomeTaxSlab($institutionId, [
        'fiscal_year'        => '2026-2027',
        'slab_name'          => 'Slab 4 (Above 2.4M)',
        'annual_income_from' => 2400000.01,
        'annual_income_to'   => null,
        'fixed_tax_amount'   => 180000.00,
        'rate_percent'       => 22.50,
        'excess_over_amount' => 2400000.00,
        'effective_from'     => '2026-07-01',
        'is_active'          => 1
    ]);

    // Assertion 1: getIncomeTaxSlabs retrieves slabs in ascending order
    $tenant1Slabs = $payrollService->getIncomeTaxSlabs($institutionId, true, '2026-2027');
    payroll_assert(count($tenant1Slabs) === 4, "Tenant 1 must have 4 tax slabs. Got " . count($tenant1Slabs));
    payroll_assert($tenant1Slabs[0]['slab_name'] === 'Slab 1 (0 to 600k)', "First slab must be Slab 1");
    payroll_assert($tenant1Slabs[3]['annual_income_to'] === null, "Top slab must have null annual_income_to (open-ended)");
    echo "[PASS] Income tax slabs configured and retrieved in ascending order (including open-ended top slab)\n";

    // Assertion 2: Unit Tax Formula & Boundary Verification
    // 2a: Slab 1 lower/upper boundary (Annual 480k -> 0 tax, 600k -> 0 tax)
    $calc40k = $payrollService->calculateIncomeTax(40000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc40k['annual_taxable'] === 480000.00, "Annual taxable for 40k must be 480k");
    payroll_assert((float)$calc40k['monthly_tax'] === 0.00, "Monthly tax for 40k/mo must be 0.00");

    $calc50k = $payrollService->calculateIncomeTax(50000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc50k['annual_taxable'] === 600000.00, "Annual taxable for 50k must be 600k");
    payroll_assert((float)$calc50k['monthly_tax'] === 0.00, "Monthly tax for 50k/mo (Slab 1 upper bound) must be 0.00");

    // 2b: Slab 2 (70k/mo -> annual 840k -> excess 240k * 5% = 12,000 -> monthly 1,000.00)
    $calc70k = $payrollService->calculateIncomeTax(70000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc70k['annual_taxable'] === 840000.00, "Annual taxable for 70k must be 840k");
    payroll_assert((float)$calc70k['excess_amount'] === 240000.00, "Excess over 600k must be 240k");
    payroll_assert((float)$calc70k['annual_tax'] === 12000.00, "Annual tax for 840k must be 12,000.00");
    payroll_assert((float)$calc70k['monthly_tax'] === 1000.00, "Monthly tax for 70k/mo must be 1,000.00");

    // 2c: Slab 2 upper boundary (100k/mo -> annual 1.2M -> excess 600k * 5% = 30,000 -> monthly 2,500.00)
    $calc100k = $payrollService->calculateIncomeTax(100000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc100k['annual_taxable'] === 1200000.00, "Annual taxable for 100k must be 1.2M");
    payroll_assert((float)$calc100k['annual_tax'] === 30000.00, "Annual tax for 1.2M must be 30,000.00");
    payroll_assert((float)$calc100k['monthly_tax'] === 2500.00, "Monthly tax for 100k/mo must be 2,500.00");

    // 2d: Slab 3 (150k/mo -> annual 1.8M -> 30,000 fixed + (600k * 12.5% = 75k) = 105,000 -> monthly 8,750.00)
    $calc150k = $payrollService->calculateIncomeTax(150000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc150k['annual_taxable'] === 1800000.00, "Annual taxable for 150k must be 1.8M");
    payroll_assert((float)$calc150k['annual_tax'] === 105000.00, "Annual tax for 1.8M must be 105,000.00");
    payroll_assert((float)$calc150k['monthly_tax'] === 8750.00, "Monthly tax for 150k/mo must be 8,750.00");

    // 2e: Slab 4 open-ended top slab (250k/mo -> annual 3.0M -> 180,000 fixed + (600k * 22.5% = 135k) = 315,000 -> monthly 26,250.00)
    $calc250k = $payrollService->calculateIncomeTax(250000.00, $institutionId, '2026-10-15', '2026-2027');
    payroll_assert($calc250k['annual_taxable'] === 3000000.00, "Annual taxable for 250k must be 3.0M");
    payroll_assert($calc250k['matching_slab']['slab_name'] === 'Slab 4 (Above 2.4M)', "Matching slab must be Slab 4");
    payroll_assert((float)$calc250k['annual_tax'] === 315000.00, "Annual tax for 3.0M must be 315,000.00");
    payroll_assert((float)$calc250k['monthly_tax'] === 26250.00, "Monthly tax for 250k/mo must be 26,250.00");
    echo "[PASS] Tax formula, slab boundaries, fixed-plus-excess %, and open-ended top slab verified\n";

    // Assertion 3: Withholding Disabled => income_tax is 0.00 in payroll run
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 0,
        'tax_calculation_basis'         => 'taxable_gross',
        'allow_tax_manual_override'     => 1,
        'tax_policy_submitted'          => 1
    ]);
    // Generate January 2027 payroll
    $janRun1 = $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1);
    $janItem1 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRun1['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$janItem1['income_tax'] === 0.00, "When withholding disabled, income_tax must be 0.00. Got {$janItem1['income_tax']}");
    echo "[PASS] Withholding disabled policy results in 0.00 income_tax\n";

    // Assertion 4: Taxable Gross Basis Annualizes Correctly
    // Staff 1 total gross = 100,000 + 15,000 evening = 115,000 -> Annualized = 1,380,000 -> Slab 3: 30,000 + (180,000 * 12.5% = 22,500) = 52,500 / 12 = 4,375.00
    // Staff 2 total gross = 50,000 -> Annualized = 600,000 -> Slab 1 (0 to 600k) => 0.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 1,
        'tax_calculation_basis'         => 'taxable_gross',
        'allow_tax_manual_override'     => 1,
        'tax_policy_submitted'          => 1
    ]);
    $janRun2 = $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1);
    $janItem2 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRun2['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    $janItem2Staff2 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRun2['payroll_run_id']} AND staff_id = $staffId2")->fetch_assoc();
    payroll_assert((float)$janItem2['income_tax'] === 4375.00, "Staff 1 taxable_gross (115k/mo) income_tax must be 4375.00. Got {$janItem2['income_tax']}");
    payroll_assert((float)$janItem2Staff2['income_tax'] === 0.00, "Staff 2 taxable_gross (50k/mo => 600k/yr) income_tax must be 0.00. Got {$janItem2Staff2['income_tax']}");
    echo "[PASS] Taxable gross basis annualizes correctly (Staff 1: 115k/mo => 4,375.00; Staff 2: 50k/mo => 0.00)\n";

    // Assertion 5: Basic Salary Basis Annualizes Correctly
    // Staff 1 basic = 63,000 -> Annualized = 756,000 -> Slab 2 excess 156,000 * 5% = 7,800 / 12 = 650.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 1,
        'tax_calculation_basis'         => 'basic_salary',
        'allow_tax_manual_override'     => 1,
        'tax_policy_submitted'          => 1
    ]);
    $janRun3 = $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1);
    $janItem3 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRun3['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$janItem3['income_tax'] === 650.00, "Staff 1 basic_salary income_tax must be 650.00. Got {$janItem3['income_tax']}");
    echo "[PASS] Basic salary basis annualizes correctly (63,000 basic => 650.00 withholding)\n";

    // Assertion 6: Manual Tax Override when Allowed
    $janRun4 = $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1, [
        $staffId1 => ['income_tax' => 1875.50]
    ]);
    $janItem4 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRun4['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$janItem4['income_tax'] === 1875.50, "Manual tax override must be applied when allowed. Got {$janItem4['income_tax']}");
    echo "[PASS] Manual tax override works when allowed by policy (1,875.50 applied)\n";

    // Assertion 7: Manual Tax Override Rejected when Disallowed by Policy
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 1,
        'allow_tax_manual_override'     => 0,
        'tax_policy_submitted'          => 1
    ]);
    $caughtTaxOverrideDisallowed = false;
    try {
        $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1, [
            $staffId1 => ['income_tax' => 1875.50]
        ]);
    } catch (InvalidArgumentException $e) {
        $caughtTaxOverrideDisallowed = true;
    }
    payroll_assert($caughtTaxOverrideDisallowed, "generateMonthlyPayroll must reject manual tax override when allow_tax_manual_override = 0.");
    echo "[PASS] Manual tax override rejected when allow_tax_manual_override is 0\n";

    // Assertion 8: Negative Manual Tax Override Rejected
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 1,
        'allow_tax_manual_override'     => 1,
        'tax_policy_submitted'          => 1
    ]);
    $caughtNegativeTax = false;
    try {
        $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1, [
            $staffId1 => ['income_tax' => -250.00]
        ]);
    } catch (InvalidArgumentException $e) {
        $caughtNegativeTax = true;
    }
    payroll_assert($caughtNegativeTax, "generateMonthlyPayroll must reject negative manual tax override.");
    echo "[PASS] Negative manual tax override rejected with InvalidArgumentException\n";

    // Assertion 9: Tenant Isolation — Tenant B does not use Tenant A's tax slabs
    $janRunTenantB = $payrollService->generateMonthlyPayroll($institutionId2, 'January', 2027, $tenant2StaffId);
    $janItemTenantB = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$janRunTenantB['payroll_run_id']} AND staff_id = $tenant2StaffId")->fetch_assoc();
    payroll_assert((float)$janItemTenantB['income_tax'] === 0.00, "Tenant B employee must have 0.00 income tax because Tenant B has no tax slabs. Got {$janItemTenantB['income_tax']}");
    echo "[PASS] Multi-tenant isolation verified: Tenant B does not inherit Tenant A tax slabs (fail-closed)\n";

    // Assertion 10: Payroll Totals & Net Salary Include Tax Correctly
    // Re-run January with taxable_gross basis and verify math across items and run header
    $payrollService->savePayrollSettings($institutionId, [
        'enable_income_tax_withholding' => 1,
        'tax_calculation_basis'         => 'taxable_gross',
        'allow_tax_manual_override'     => 1,
        'tax_policy_submitted'          => 1
    ]);
    $finalJanRun = $payrollService->generateMonthlyPayroll($institutionId, 'January', 2027, $staffId1);
    $finalJanItems = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$finalJanRun['payroll_run_id']}")->fetch_all(MYSQLI_ASSOC);

    $finalCalcGross = 0.0;
    $finalCalcDeduct = 0.0;
    $finalCalcNet = 0.0;
    foreach ($finalJanItems as $fji) {
        $calcDeductions = round(
            (float)$fji['eobi_employee'] + (float)$fji['sessi_amount'] + (float)$fji['income_tax'] +
            (float)$fji['provident_fund'] + (float)$fji['loan_deduction'] + (float)$fji['excess_leave_deduction'] +
            (float)$fji['other_deductions'],
            2
        );
        payroll_assert((float)$fji['total_deductions'] === $calcDeductions, "Total deductions ({$fji['total_deductions']}) must match sum ($calcDeductions) including income_tax ({$fji['income_tax']}).");
        $calcNet = max(0.0, round((float)$fji['total_gross'] - $calcDeductions, 2));
        payroll_assert((float)$fji['net_salary'] === $calcNet, "Net salary ({$fji['net_salary']}) must match total_gross - total_deductions ($calcNet).");

        $finalCalcGross += (float)$fji['total_gross'];
        $finalCalcDeduct += (float)$fji['total_deductions'];
        $finalCalcNet += (float)$fji['net_salary'];
    }

    $finalJanHeader = $conn->query("SELECT * FROM staff_payroll_runs WHERE id = {$finalJanRun['payroll_run_id']}")->fetch_assoc();
    payroll_assert((float)$finalJanHeader['total_gross_amount'] === round($finalCalcGross, 2), "Run header total_gross must match items sum.");
    payroll_assert((float)$finalJanHeader['total_deductions_amount'] === round($finalCalcDeduct, 2), "Run header total_deductions must match items sum with tax.");
    payroll_assert((float)$finalJanHeader['total_net_payable'] === round($finalCalcNet, 2), "Run header total_net_payable must match items sum with tax deduction.");
    echo "[PASS] Payroll run totals and net salary include income tax deductions accurately\n";

    // =========================================================================
    // SECTION 20: SESSI STATUTORY WORKFLOW ENGINE & SCHEDULE (PHASE 5)
    // =========================================================================
    echo "\n=== Testing Section 20: SESSI Statutory Workflow Engine & Schedule (Phase 5) ===\n";

    // Setup base salary structure for Staff 1: gross 80,000, basic = 50,400 (63%)
    $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'gross_salary'      => 80000.00,
        'evening_allowance' => 0.00,
        'special_allowance' => 0.00,
        'eobi_slab_id'      => null,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 1,
        'sessi_amount'      => 0.00,
        'is_pf_active'      => 0,
        'pf_rate_percent'   => 0.00,
        'disbursement_mode' => 'Bank',
        'bank_account_no'   => 'PK99MEZN000123456789'
    ]);

    // Setup Staff 2: gross 50,000, basic = 31,500
    $payrollService->configureStaffSalary($institutionId, $staffId2, [
        'gross_salary'      => 50000.00,
        'evening_allowance' => 0.00,
        'special_allowance' => 0.00,
        'eobi_slab_id'      => null,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 1,
        'sessi_amount'      => 0.00,
        'is_pf_active'      => 0,
        'pf_rate_percent'   => 0.00,
        'disbursement_mode' => 'Bank',
        'bank_account_no'   => 'PK99MEZN000987654321'
    ]);

    // Clean up any old policies
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");

    // Assertion 1: Global SESSI disabled => payroll sessi_amount = 0.00 & sessi_employer = 0.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_sessi'                   => 0,
        'enable_income_tax_withholding'  => 0,
        'enable_excess_leave_deduction'  => 0,
        'enable_late_joining_deduction'  => 0,
        'sessi_policy_submitted'         => 1
    ]);
    $savedSessi1 = $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'Standard Fixed SESSI Policy',
        'contribution_basis'    => 'fixed',
        'employee_fixed_amount' => 350.00,
        'employer_fixed_amount' => 1200.00,
        'is_active'             => 1
    ]);
    payroll_assert($savedSessi1, "saveSessiPolicy must succeed for valid fixed policy.");

    $febRun1 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem1 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun1['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem1['sessi_amount'] === 0.00, "Global SESSI disabled must produce 0.00 sessi_amount. Got {$febItem1['sessi_amount']}");
    payroll_assert((float)$febItem1['sessi_employer'] === 0.00, "Global SESSI disabled must produce 0.00 sessi_employer. Got {$febItem1['sessi_employer']}");
    echo "[PASS] Global SESSI disabled produces 0.00 employee & employer contributions\n";

    // Assertion 2: Staff SESSI inactive => payroll sessi_amount = 0.00
    $payrollService->savePayrollSettings($institutionId, [
        'enable_sessi'           => 1,
        'sessi_policy_submitted' => 1
    ]);
    $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'gross_salary'      => 80000.00,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 0,
        'sessi_amount'      => 500.00 // Even if amount is entered, inactive flag must fail-closed
    ]);
    $febRun2 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem2 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun2['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem2['sessi_amount'] === 0.00, "Staff SESSI inactive must produce 0.00 sessi_amount. Got {$febItem2['sessi_amount']}");
    payroll_assert((float)$febItem2['sessi_employer'] === 0.00, "Staff SESSI inactive must produce 0.00 sessi_employer. Got {$febItem2['sessi_employer']}");
    echo "[PASS] Staff SESSI inactive produces 0.00 even if override amount was present\n";

    // Assertion 3: Staff-level fixed override applies
    $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'gross_salary'      => 80000.00,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 1,
        'sessi_amount'      => 275.50 // staff override
    ]);
    $febRun3 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem3 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun3['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem3['sessi_amount'] === 275.50, "Staff fixed override must apply (expected 275.50). Got {$febItem3['sessi_amount']}");
    payroll_assert((float)$febItem3['sessi_employer'] === 1200.00, "Employer contribution must match policy employer fixed (1200.00). Got {$febItem3['sessi_employer']}");
    echo "[PASS] Staff-level fixed override (275.50) applies correctly\n";

    // Assertion 4: Policy fixed basis applies when no staff-level override
    $payrollService->configureStaffSalary($institutionId, $staffId1, [
        'gross_salary'      => 80000.00,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 1,
        'sessi_amount'      => 0.00 // no override
    ]);
    $febRun4 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem4 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun4['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem4['sessi_amount'] === 350.00, "Policy fixed basis employee share must be 350.00. Got {$febItem4['sessi_amount']}");
    payroll_assert((float)$febItem4['sessi_employer'] === 1200.00, "Policy fixed basis employer share must be 1200.00. Got {$febItem4['sessi_employer']}");
    echo "[PASS] Policy fixed basis (350.00 employee / 1200.00 employer) applies\n";

    // Assertion 5: Gross salary basis applies
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");
    $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'SESSI Gross Salary Percentage',
        'contribution_basis'    => 'gross_salary',
        'employee_rate_percent' => 1.00,
        'employer_rate_percent' => 5.00,
        'is_active'             => 1
    ]);
    // Staff 1 gross = 80,000 -> 1% = 800.00, 5% = 4,000.00
    $febRun5 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem5 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun5['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem5['sessi_amount'] === 800.00, "Gross salary 1% employee share on 80,000 must be 800.00. Got {$febItem5['sessi_amount']}");
    payroll_assert((float)$febItem5['sessi_employer'] === 4000.00, "Gross salary 5% employer share on 80,000 must be 4000.00. Got {$febItem5['sessi_employer']}");
    echo "[PASS] Gross salary percentage basis applies (800.00 employee / 4000.00 employer on 80,000 gross)\n";

    // Assertion 6: Basic salary basis applies
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");
    $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'SESSI Basic Salary Percentage',
        'contribution_basis'    => 'basic_salary',
        'employee_rate_percent' => 2.00,
        'employer_rate_percent' => 6.00,
        'is_active'             => 1
    ]);
    // Staff 1 basic = 80,000 * 0.63 = 50,400.00
    // 2% = 1,008.00; 6% = 3,024.00
    $febRun6 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem6 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun6['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem6['sessi_amount'] === 1008.00, "Basic salary 2% on 50,400 must be 1008.00. Got {$febItem6['sessi_amount']}");
    payroll_assert((float)$febItem6['sessi_employer'] === 3024.00, "Basic salary 6% on 50,400 must be 3024.00. Got {$febItem6['sessi_employer']}");
    echo "[PASS] Basic salary percentage basis applies (1008.00 employee / 3024.00 employer on 50,400 basic)\n";

    // Assertion 7: Wage ceiling caps percentage basis
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");
    $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'SESSI Capped Gross Percentage',
        'contribution_basis'    => 'gross_salary',
        'employee_rate_percent' => 2.00,
        'employer_rate_percent' => 6.00,
        'wage_ceiling'          => 40000.00,
        'is_active'             => 1
    ]);
    // Staff 1 gross is 80,000, capped at 40,000
    // 2% on 40,000 = 800.00; 6% on 40,000 = 2,400.00
    $febRun7 = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $febItem7 = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRun7['payroll_run_id']} AND staff_id = $staffId1")->fetch_assoc();
    payroll_assert((float)$febItem7['sessi_amount'] === 800.00, "Wage ceiling capped 2% on 40,000 must be 800.00. Got {$febItem7['sessi_amount']}");
    payroll_assert((float)$febItem7['sessi_employer'] === 2400.00, "Wage ceiling capped 6% on 40,000 must be 2400.00. Got {$febItem7['sessi_employer']}");
    echo "[PASS] Wage ceiling (40,000.00) caps percentage basis correctly (800.00 / 2400.00 on 80k gross)\n";

    // Assertion 8: Effective dates select correct policy
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");
    $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'Old Tier Jan 2027',
        'contribution_basis'    => 'fixed',
        'employee_fixed_amount' => 300.00,
        'employer_fixed_amount' => 900.00,
        'effective_from'        => '2027-01-01',
        'effective_to'          => '2027-01-31',
        'is_active'             => 1
    ]);
    $payrollService->saveSessiPolicy($institutionId, [
        'policy_name'           => 'New Tier Feb 2027 Onward',
        'contribution_basis'    => 'fixed',
        'employee_fixed_amount' => 600.00,
        'employer_fixed_amount' => 1800.00,
        'effective_from'        => '2027-02-01',
        'effective_to'          => null,
        'is_active'             => 1
    ]);
    $calcJan = $payrollService->calculateSessi(80000.0, 50400.0, true, 0.0, $institutionId, '2027-01-15');
    payroll_assert((float)$calcJan['employee_share'] === 300.00, "January calculation must resolve Old Tier (300.00). Got {$calcJan['employee_share']}");
    $calcFeb = $payrollService->calculateSessi(80000.0, 50400.0, true, 0.0, $institutionId, '2027-02-15');
    payroll_assert((float)$calcFeb['employee_share'] === 600.00, "February calculation must resolve New Tier (600.00). Got {$calcFeb['employee_share']}");
    echo "[PASS] Effective date range correctly selects active policy by date\n";

    // Assertion 9: Schedule totals reconcile with payroll items
    // Re-run February with New Tier: Staff 1 (gross 80k -> 600 emp, 1800 empr), Staff 2 (gross 50k -> 600 emp, 1800 empr)
    $febRunReconcile = $payrollService->generateMonthlyPayroll($institutionId, 'February', 2027, $staffId1);
    $sessiSchedule = $payrollService->getMonthlySessiSchedule($institutionId, $febRunReconcile['payroll_run_id']);

    payroll_assert(count($sessiSchedule['schedule_items']) === 2, "Schedule items must contain 2 staff members. Got " . count($sessiSchedule['schedule_items']));
    payroll_assert((float)$sessiSchedule['total_employee'] === 1200.00, "Total employee schedule must be 1200.00. Got {$sessiSchedule['total_employee']}");
    payroll_assert((float)$sessiSchedule['total_employer'] === 3600.00, "Total employer schedule must be 3600.00. Got {$sessiSchedule['total_employer']}");
    payroll_assert((float)$sessiSchedule['grand_total'] === 4800.00, "Grand total schedule must be 4800.00. Got {$sessiSchedule['grand_total']}");
    payroll_assert((int)$sessiSchedule['staff_count'] === 2, "Staff count must be 2.");
    echo "[PASS] Monthly SESSI schedule totals (1,200 emp + 3,600 empr = 4,800 grand total) reconcile exactly\n";

    // Assertion 10: Multi-tenant isolation — Tenant B has no SESSI policies, does not leak from Tenant A
    $tenantBRun = $payrollService->generateMonthlyPayroll($institutionId2, 'February', 2027, $tenant2StaffId);
    $tenantBItem = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$tenantBRun['payroll_run_id']} AND staff_id = $tenant2StaffId")->fetch_assoc();
    payroll_assert((float)$tenantBItem['sessi_amount'] === 0.00, "Tenant B must have 0.00 sessi_amount (no policy). Got {$tenantBItem['sessi_amount']}");
    payroll_assert((float)$tenantBItem['sessi_employer'] === 0.00, "Tenant B must have 0.00 sessi_employer (no policy). Got {$tenantBItem['sessi_employer']}");
    echo "[PASS] Multi-tenant isolation verified: Tenant B does not inherit Tenant A SESSI policies (fail-closed)\n";

    // Assertion 11: Payroll total deductions and net salary include SESSI accurately
    $febItems = $conn->query("SELECT * FROM staff_payroll_items WHERE payroll_run_id = {$febRunReconcile['payroll_run_id']}")->fetch_all(MYSQLI_ASSOC);
    $totalCalcGross = 0.0;
    $totalCalcDeduct = 0.0;
    $totalCalcNet = 0.0;
    $totalCalcSessiEmp = 0.0;
    $totalCalcSessiEmpr = 0.0;

    foreach ($febItems as $it) {
        $expectedDeduct = round(
            (float)$it['eobi_employee'] + (float)$it['sessi_amount'] + (float)$it['income_tax'] +
            (float)$it['provident_fund'] + (float)$it['loan_deduction'] + (float)$it['excess_leave_deduction'] +
            (float)$it['other_deductions'],
            2
        );
        payroll_assert((float)$it['total_deductions'] === $expectedDeduct, "Item total deductions must include sessi_amount ({$it['sessi_amount']}).");
        $expectedNet = max(0.0, round((float)$it['total_gross'] - $expectedDeduct, 2));
        payroll_assert((float)$it['net_salary'] === $expectedNet, "Net salary must equal gross - total deductions.");

        $totalCalcGross += (float)$it['total_gross'];
        $totalCalcDeduct += (float)$it['total_deductions'];
        $totalCalcNet += (float)$it['net_salary'];
        $totalCalcSessiEmp += (float)$it['sessi_amount'];
        $totalCalcSessiEmpr += (float)$it['sessi_employer'];
    }

    $febRunHeader = $conn->query("SELECT * FROM staff_payroll_runs WHERE id = {$febRunReconcile['payroll_run_id']}")->fetch_assoc();
    payroll_assert((float)$febRunHeader['total_gross_amount'] === round($totalCalcGross, 2), "Run header total_gross must match items sum.");
    payroll_assert((float)$febRunHeader['total_deductions_amount'] === round($totalCalcDeduct, 2), "Run header total_deductions must match items sum with SESSI.");
    payroll_assert((float)$febRunHeader['total_net_payable'] === round($totalCalcNet, 2), "Run header total_net_payable must match items sum.");
    payroll_assert((float)$febRunHeader['total_sessi_employee'] === round($totalCalcSessiEmp, 2), "Run header total_sessi_employee must match items sum.");
    payroll_assert((float)$febRunHeader['total_sessi_employer'] === round($totalCalcSessiEmpr, 2), "Run header total_sessi_employer must match items sum.");
    echo "[PASS] Payroll run header and item totals include SESSI employee and employer contributions accurately\n";

    // === Section 21: FoxPro Parity — Cheque Payroll Register & Export (salary72.frx) ===
    echo "\n=== Testing Section 21: FoxPro Parity — Cheque Payroll Register & Export (salary72.frx) ===\n";

    // Create a staff user configured for Cheque disbursement
    $uStmt3 = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, designation, cnic) VALUES (?, ?, ?, 'hash', 'teacher', 'Senior Lecturer', '42101-9999999-9')");
    $name3 = 'DEV_TEST Staff 3 Cheque ' . $suffix;
    $email3 = 'staff3_cheque_' . strtolower($suffix) . '@example.invalid';
    $uStmt3->bind_param('iss', $institutionId, $name3, $email3);
    $uStmt3->execute();
    $staffId3 = (int)$conn->insert_id;
    $uStmt3->close();

    // Configure salary structure for Staff 3 with Cheque mode and designated bank
    $chequeBankName = 'Habib Metropolitan Bank';
    $chequeNo = 'CHQ-2026-0099';
    $confCheque = $payrollService->configureStaffSalary($institutionId, $staffId3, [
        'employee_code'     => 'EMP-CHQ-03',
        'gross_salary'      => 85000.00,
        'evening_allowance' => 0.00,
        'special_allowance' => 0.00,
        'eobi_slab_id'      => null,
        'is_eobi_exempt'    => 1,
        'is_sessi_active'   => 0,
        'sessi_amount'      => 0.00,
        'is_pf_active'      => 0,
        'pf_rate_percent'   => 0.00,
        'disbursement_mode' => 'Cheque',
        'bank_name'         => $chequeBankName,
        'bank_account_no'   => $chequeNo,
        'status'            => 'active'
    ]);
    payroll_assert($confCheque === true, "Staff 3 Cheque salary structure configured.");

    // Compile March 2026 payroll run
    $marchRunRes = $payrollService->generateMonthlyPayroll($institutionId, 'March', 2026, $staffId1);
    payroll_assert(!empty($marchRunRes['payroll_run_id']), "March payroll generated.");
    $marchRunId = (int)$marchRunRes['payroll_run_id'];

    // 1. Test getMonthlyChequeRegister
    $chequeRegister = $payrollService->getMonthlyChequeRegister($institutionId, $marchRunId);
    payroll_assert(!empty($chequeRegister['register_items']), "Cheque register must contain items.");
    payroll_assert(count($chequeRegister['register_items']) === 1, "Cheque register must only contain Staff 3 (got " . count($chequeRegister['register_items']) . ").");

    $chqItem = $chequeRegister['register_items'][0];
    payroll_assert((int)$chqItem['staff_id'] === $staffId3, "Cheque item staff_id must match Staff 3.");
    payroll_assert($chqItem['employee_code'] === 'EMP-CHQ-03', "Cheque item employee_code must match.");
    payroll_assert($chqItem['bank_name'] === $chequeBankName, "Cheque item bank_name must match '{$chequeBankName}'.");
    payroll_assert($chqItem['cheque_no'] === $chequeNo, "Cheque item cheque_no must match '{$chequeNo}'.");
    payroll_assert($chqItem['sr_no'] === 1, "Cheque item sr_no must be 1.");
    payroll_assert((float)$chequeRegister['total_net_salary'] === (float)$chqItem['net_salary'], "Register total_net_salary must equal item net salary.");
    payroll_assert($chequeRegister['staff_count'] === 1, "Register staff_count must be 1.");
    echo "[PASS] PayrollService::getMonthlyChequeRegister returns accurate salary72 items, bank, and totals\n";

    // 2. Test getPayrollSummaryByMode includes cheque_items and modes
    $summaryWithCheque = $payrollService->getPayrollSummaryByMode($institutionId, $marchRunId);
    payroll_assert(isset($summaryWithCheque['cheque_items']), "getPayrollSummaryByMode must include cheque_items key.");
    payroll_assert(count($summaryWithCheque['cheque_items']) === 1, "cheque_items in summary must contain Staff 3.");
    payroll_assert(isset($summaryWithCheque['modes']['Cheque']), "Summary modes must include 'Cheque'.");
    payroll_assert((int)$summaryWithCheque['modes']['Cheque']['staff_count'] === 1, "Summary Cheque staff count must be 1.");
    echo "[PASS] PayrollService::getPayrollSummaryByMode includes separate cheque_items and mode summary\n";

    // 3. Test StaffService::getChequeRegisterExportData
    require_once __DIR__ . '/../includes/StaffService.php';
    $exportData = StaffService::getChequeRegisterExportData($conn, $institutionId, $marchRunId);
    payroll_assert(count($exportData) === 1, "getChequeRegisterExportData must return exactly 1 item.");
    payroll_assert($exportData[0]['bank_drawn_on'] === $chequeBankName, "Export data bank_drawn_on must match.");
    echo "[PASS] StaffService::getChequeRegisterExportData returns matching FoxPro export rows\n";

    // 4. Test Multi-Tenant Isolation (Tenant B cannot access Tenant A cheque register)
    $tenantBRegister = $payrollService->getMonthlyChequeRegister($institutionId2, $marchRunId);
    payroll_assert(empty($tenantBRegister['register_items']), "Tenant B must NOT access Tenant A cheque register.");
    payroll_assert((float)$tenantBRegister['total_net_salary'] === 0.0, "Tenant B total_net_salary must be 0.0.");
    echo "[PASS] Multi-tenant isolation verified: cross-institution cheque register access denied (fail-closed)\n";

    // 5. Test Accounting Voucher Posting for Cheque Mode
    require_once __DIR__ . '/../includes/DaybookService.php';
    $daybookTest = new DaybookService($conn, $institutionId);
    $daybookTest->ensureDefaultVoucherTypes();
    $finMarch = $payrollService->finalizePayrollRun($institutionId, $marchRunId, $staffId1);
    payroll_assert($finMarch === true || (is_array($finMarch) && !empty($finMarch['success'])), "March payroll run finalized.");

    $chqVoucherStmt = $conn->prepare("SELECT id, voucher_no, voucher_type_id FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'payroll_run_cheque' AND source_id = ?");
    $chqVoucherStmt->bind_param('ii', $institutionId, $marchRunId);
    $chqVoucherStmt->execute();
    $chqVoucher = $chqVoucherStmt->get_result()->fetch_assoc();
    $chqVoucherStmt->close();
    payroll_assert(!empty($chqVoucher), "Automated hook created separate BPV voucher for cheque disbursement.");
    payroll_assert(str_starts_with($chqVoucher['voucher_no'], 'BPV-'), "Cheque disbursement voucher uses BPV prefix.");
    echo "[PASS] Automated accounting hook created dedicated BPV voucher for Cheque disbursement (payroll_run_cheque)\n";

    $auditStmt = $conn->prepare("SELECT DISTINCT action_code FROM audit_events WHERE institution_id = ? AND module = 'payroll'");
    $auditStmt->bind_param('i', $institutionId);
    $auditStmt->execute();
    $auditCodes = array_column($auditStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'action_code');
    $auditStmt->close();
    foreach (['STAFF_LOAN_CREATED', 'STAFF_LOAN_RECOVERY_RECORDED', 'PAYROLL_RUN_FINALIZED'] as $expectedCode) {
        payroll_assert(in_array($expectedCode, $auditCodes, true), "Canonical payroll audit contains {$expectedCode}.");
    }

    echo "\n>>> ALL PAYROLL, EOBI, LOAN RECOVERY, ATTENDANCE, INCOME TAX, SESSI & CHEQUE PARITY TESTS PASSED! <<<\n";

} catch (Throwable $e) {
    $hadFailure = true;
    echo "\n[FAIL] Test Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    // Teardown test data
    if ($institutionId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_tax_slabs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_month_adjustments WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_loan_recoveries WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_loan_accounts WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_settings WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM payroll_eobi_slabs WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM users WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM institutions WHERE id = $institutionId");
        echo "[TEARDOWN] Test records cleaned up.\n";
    }
    if ($institutionId2 > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM payroll_tax_slabs WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_payroll_month_adjustments WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_loan_recoveries WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_loan_accounts WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM payroll_settings WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM payroll_eobi_slabs WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM users WHERE institution_id = $institutionId2");
        $conn->query("DELETE FROM institutions WHERE id = $institutionId2");
    }
}

if ($hadFailure) {
    exit(1);
}
