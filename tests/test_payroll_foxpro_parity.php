<?php
/**
 * ScholarAIMS - Comprehensive FoxPro Payroll Parity Test Suite
 * Validates all 8 domains requested:
 *   1. Annual returns and certificates (Section 149, EOBI, SESSI)
 *   2. Fiscal July-June annual reporting
 *   3. Provident Fund workflow and dual-matching schedules
 *   4. Detailed leave & attendance deductions (shift morning/evening, late joining)
 *   5. Bank letter advice register
 *   6. Loan balances & expense advances ledger
 *   7. Historical salary DBF import & search
 *   8. Salary slip & report formats (salary50-72 parity)
 *
 * Strict isolation: creates dedicated DEV_TEST_PARITY_ institution and tears down completely.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

echo "====================================================\n";
echo "ScholarAIMS - Payroll FoxPro Parity Verification Suite\n";
echo "====================================================\n\n";

$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $message): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] $message\n";
        $passed++;
    } else {
        echo "  [FAIL] $message\n";
        $failed++;
    }
}

$payrollService = new PayrollService($conn);

$suffix = strtoupper(bin2hex(random_bytes(4)));
$testInstName = 'DEV_TEST_PARITY_' . $suffix;
$testEmail = 'dev_test_parity_' . strtolower($suffix) . '@example.invalid';
$testInstId = 0;
$testStaffId = 0;
$testRunId = 0;

try {
    // ----------------------------------------------------
    // Fixture Setup: Create Isolated Test Tenant
    // ----------------------------------------------------
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, address, phone) VALUES (?, ?, 'approved', 'Test Parity Campus', '021-111-222')");
    $instStmt->bind_param("ss", $testInstName, $testEmail);
    $instStmt->execute();
    $testInstId = (int)$conn->insert_id;
    $instStmt->close();
    assertCondition($testInstId > 0, "Created isolated test institution (ID: $testInstId).");

    // Create Test Staff User
    $userStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, name, role, blocked, password) VALUES (?, ?, ?, 'DEV_TEST Parity Staff', 'teacher', 0, ?)");
    $uname = 'dev_test_user_' . strtolower($suffix);
    $uemail = 'dev_test_user_' . strtolower($suffix) . '@example.invalid';
    $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $userStmt->bind_param("isss", $testInstId, $uname, $uemail, $hash);
    if (!$userStmt->execute()) throw new RuntimeException('Unable to seed payroll staff.');
    $testStaffId = (int)$conn->insert_id;
    $userStmt->close();
    assertCondition($testStaffId > 0, "Created test staff user (ID: $testStaffId).");

    // Save tenant payroll settings
    $payrollService->savePayrollSettings($testInstId, [
        'basic_rate_percent' => 60,
        'house_rate_percent' => 20,
        'medical_rate_percent' => 10,
        'conveyance_rate_percent' => 5,
        'default_bank_name' => 'Habib Bank Limited'
    ]);

    // Save active EOBI slab
    $conn->query("INSERT INTO payroll_eobi_slabs 
        (institution_id, slab_name, minimum_wage, employee_rate_percent, employer_rate_percent, employee_fixed_amount, employer_fixed_amount, is_active)
        VALUES ($testInstId, 'Standard Slab', 40700.00, 1.00, 5.00, 407.00, 2035.00, 1)");

    // Configure Staff Salary Structure via service
    $salSaved = $payrollService->configureStaffSalary($testInstId, $testStaffId, [
        'employee_code'     => 'EMP-PARITY-01',
        'gross_salary'      => 75000.00,
        'disbursement_mode' => 'Bank',
        'bank_name'         => 'Habib Bank Limited',
        'bank_account_no'   => 'PK99HABB000123456789'
    ]);
    assertCondition($salSaved === true, "Configured staff salary structure with bank account details.");

    // Generate monthly payroll run via service
    $currentMonth = date('F');
    $currentYear = (int)date('Y');
    $genRes = $payrollService->generateMonthlyPayroll($testInstId, $currentMonth, $currentYear, $testStaffId);
    assertCondition(!empty($genRes['success']), "Generated monthly payroll run for test tenant.");
    $testRunId = (int)$genRes['payroll_run_id'];

    // Finalize the run
    $fin = $payrollService->finalizePayrollRun($testInstId, $testRunId);
    assertCondition($fin === true, "Finalized test payroll run.");

    // ----------------------------------------------------
    // Test Domain 1: Multi-tenant Scoping (Fail-closed)
    // ----------------------------------------------------
    echo "\n--- Domain 1: Multi-tenant Scoping ---\n";
    $lettersTestInst = $payrollService->getBankLetters($testInstId);
    $lettersInst999 = $payrollService->getBankLetters(999999);
    assertCondition(is_array($lettersTestInst), "Test institution returns array for bank letters.");
    assertCondition(empty($lettersInst999), "Non-existent tenant 999999 returns empty array (fail-closed).");

    $advancesInst999 = $payrollService->getExpenseAdvances(999999);
    assertCondition(empty($advancesInst999), "Non-existent tenant 999999 returns empty advances ledger.");

    // ----------------------------------------------------
    // Test Domain 2: Provident Fund Workflow (pf_rate.dbf parity)
    // ----------------------------------------------------
    echo "\n--- Domain 2: Provident Fund Workflow (pf_rate.dbf parity) ---\n";
    $polData = [
        'employee_rate_percent' => 10.0,
        'employer_rate_percent' => 10.0,
        'interest_rate_percent' => 2.5,
        'effective_date' => '2026-01-01',
        'is_active' => 1,
        'notes' => 'DEV_TEST Board Approved Dual Matching Rate'
    ];
    $polRes = $payrollService->savePfPolicy($testInstId, $polData);
    $polId = (int)($polRes['policy_id'] ?? 0);
    assertCondition($polId > 0, "Saved active PF policy with ID: $polId");

    $activePol = $payrollService->getActivePfPolicy($testInstId);
    assertCondition(!empty($activePol), "Retrieved active PF policy for test institution.");
    assertCondition((float)$activePol['employee_rate_percent'] === 10.0, "Employee PF rate is 10.0%");
    assertCondition((float)$activePol['employer_rate_percent'] === 10.0, "Employer matching PF rate is 10.0%");

    // ----------------------------------------------------
    // Test Domain 3: Shift-Wise Excess Days & Late Joining Deductions
    // ----------------------------------------------------
    echo "\n--- Domain 3: Attendance, Shift & Late Joining Deductions ---\n";
    $testMonth = 'October';
    $testYear = 2026;

    $savedAdj = $payrollService->saveStaffMonthAdjustment($testInstId, [
        'staff_id' => $testStaffId,
        'payroll_month' => $testMonth,
        'payroll_year' => $testYear,
        'excess_leave_days' => 3.0,
        'notes' => 'DEV_TEST Attendance Shift Adjustment',
        'morning_excess_days' => 1.5,
        'evening_excess_days' => 1.5,
        'casual_leave_days' => 1.0,
        'medical_leave_days' => 1.0,
        'earned_leave_days' => 0.0,
        'absent_days' => 1.0,
        'late_joining_days' => 5.0
    ]);
    assertCondition(!empty($savedAdj['success']), "Saved staff month adjustment with shift-wise and late joining days.");

    $adjList = $payrollService->getStaffMonthAdjustments($testInstId, $testMonth, $testYear);
    assertCondition(!empty($adjList), "Retrieved month adjustments for $testMonth $testYear.");
    $myAdj = null;
    foreach ($adjList as $a) {
        if ((int)$a['staff_id'] === $testStaffId) {
            $myAdj = $a;
            break;
        }
    }
    assertCondition(!empty($myAdj), "Found adjustment for test staff ID $testStaffId.");
    assertCondition((float)$myAdj['morning_excess_days'] === 1.5, "Morning excess days is 1.5.");
    assertCondition((float)$myAdj['evening_excess_days'] === 1.5, "Evening excess days is 1.5.");
    assertCondition((int)$myAdj['late_joining_days'] === 5, "Late joining days is 5.");

    // ----------------------------------------------------
    // Test Domain 4: Bank Advice Letters (bank_letter parity)
    // ----------------------------------------------------
    echo "\n--- Domain 4: Bank Advice Letters Register ---\n";
    $letterRes = $payrollService->generateBankLetter($testInstId, [
        'payroll_run_id' => $testRunId,
        'letter_no' => 'DEV_TEST_BL_' . time(),
        'letter_date' => date('Y-m-d'),
        'bank_name' => 'Habib Bank Limited',
        'branch_name' => 'Campus Branch',
        'account_no' => 'PK00HABB000123456789',
        'cheque_no' => 'CHQ-987654',
        'cheque_date' => date('Y-m-d'),
        'signatory_1' => 'Director Finance',
        'signatory_2' => 'Principal',
        'notes' => 'Generated during isolated parity verification'
    ], $testStaffId);

    assertCondition($letterRes['success'] === true, "Generated bank advice letter: " . ($letterRes['letter_no'] ?? ''));
    $genLetterId = (int)$letterRes['letter_id'];

    $printData = $payrollService->getBankLetterPrintData($testInstId, $genLetterId);
    assertCondition(!empty($printData['letter']), "Retrieved print data for bank advice letter.");
    assertCondition(isset($printData['items']) && count($printData['items']) >= 1, "Retrieved staff account schedule items for bank letter.");
    assertCondition($printData['letter']['account_no'] === 'PK00HABB000123456789', "Retrieved persisted institution account number.");
    assertCondition($printData['letter']['cheque_date'] === date('Y-m-d'), "Retrieved persisted cheque date.");
    assertCondition($printData['letter']['signatory_1'] === 'Director Finance', "Retrieved persisted signatory 1.");
    assertCondition($printData['letter']['signatory_2'] === 'Principal', "Retrieved persisted signatory 2.");

    // ----------------------------------------------------
    // Test Domain 5: Operational Advances & Loan Balances (loan_bal.frx parity)
    // ----------------------------------------------------
    echo "\n--- Domain 5: Staff Advances & Loan Balance Ledger ---\n";
    $loanRep = $payrollService->getLoanBalanceReport($testInstId);
    assertCondition(isset($loanRep['summary']), "Loan balance report returns summary KPIs.");
    assertCondition(isset($loanRep['accounts']), "Loan balance report returns accounts list.");

    $advRes = $payrollService->saveExpenseAdvance($testInstId, [
        'staff_id' => $testStaffId,
        'advance_date' => date('Y-m-d'),
        'amount' => 7500.0,
        'purpose' => 'DEV_TEST Annual Sports Gala Advance',
        'notes' => 'Parity test issuance'
    ], $testStaffId);
    assertCondition($advRes['success'] === true, "Issued operational advance with ID: " . ($advRes['advance_id'] ?? ''));
    $testAdvId = (int)$advRes['advance_id'];

    // Settle 3500 partially
    $settle1 = $payrollService->settleExpenseAdvance($testInstId, $testAdvId, 3500.0, 'expense_claim', null, 'RCPT-001', 'Bills verified');
    assertCondition($settle1['success'] === true, "Partially settled operational advance (3500.0).");
    assertCondition($settle1['status'] === 'partial', "Advance status updated to partial.");
    assertCondition((float)$settle1['remaining_balance'] === 4000.0, "Remaining balance accurately updated to 4000.0.");

    // Settle remaining 4000 fully
    $settle2 = $payrollService->settleExpenseAdvance($testInstId, $testAdvId, 4000.0, 'cash', null, 'CASH-RETURN-01', 'Cash return');
    assertCondition($settle2['success'] === true, "Fully settled remaining balance.");
    assertCondition($settle2['status'] === 'settled', "Advance status updated to settled.");

    // ----------------------------------------------------
    // Test Domain 6: Fiscal July-June Annual Reporting & Certificates
    // ----------------------------------------------------
    echo "\n--- Domain 6: Annual Reporting & Certificates (Section 149, EOBI, SESSI) ---\n";
    $annFiscal = $payrollService->getAnnualStatutoryReport($testInstId, $currentYear, 'fiscal');
    assertCondition($annFiscal['period_type'] === 'fiscal', "Annual statutory report generated for fiscal July-June period.");
    assertCondition(isset($annFiscal['summary']), "Fiscal report contains summary totals.");
    assertCondition(isset($annFiscal['staff_matrix']), "Fiscal report contains 12-month cross-tab matrix.");

    $taxCert = $payrollService->getStaffAnnualTaxCertificate($testInstId, $testStaffId, $currentYear, 'fiscal');
    assertCondition(!empty($taxCert['staff']), "Generated Section 149 Income Tax certificate.");

    $eobiCert = $payrollService->getStaffAnnualEobiCertificate($testInstId, $testStaffId, $currentYear, 'fiscal');
    assertCondition(!empty($eobiCert['staff']), "Generated EOBI statutory contribution certificate.");

    $sessiCert = $payrollService->getStaffAnnualSessiCertificate($testInstId, $testStaffId, $currentYear, 'fiscal');
    assertCondition(!empty($sessiCert['staff']), "Generated SESSI statutory contribution certificate.");

    // ----------------------------------------------------
    // Test Domain 7: Historical Legacy DBF Archive & Importer
    // ----------------------------------------------------
    echo "\n--- Domain 7: Historical Legacy DBF Archive & Importer ---\n";
    // Seed 5 sample historical records via importLegacyPayrollRecord
    $histSampleData = [
        [
            'source_table' => 'salary3',
            'supcode' => 'SP-01',
            'employee_code' => 'HIST-001',
            'staff_name' => 'Historical Professor A',
            'department' => 'Science',
            'designation' => 'Professor',
            'cnic_no' => '42201-1111111-1',
            'payroll_month' => 'May',
            'payroll_year' => 2018,
            'month_number' => 5,
            'basic_salary' => 60000.00,
            'total_gross' => 80000.00,
            'eobi_employee' => 130.00,
            'income_tax' => 2500.00,
            'provident_fund' => 6000.00,
            'total_deductions' => 8630.00,
            'net_salary' => 71370.00,
        ],
        [
            'source_table' => 'salary3',
            'supcode' => 'SP-02',
            'employee_code' => 'HIST-002',
            'staff_name' => 'Historical Lecturer B',
            'department' => 'Arts',
            'designation' => 'Lecturer',
            'cnic_no' => '42201-2222222-2',
            'payroll_month' => 'June',
            'payroll_year' => 2018,
            'month_number' => 6,
            'basic_salary' => 40000.00,
            'total_gross' => 55000.00,
            'eobi_employee' => 130.00,
            'income_tax' => 1000.00,
            'provident_fund' => 4000.00,
            'total_deductions' => 5130.00,
            'net_salary' => 49870.00,
        ],
        [
            'source_table' => 'salary3',
            'supcode' => 'SP-01',
            'employee_code' => 'HIST-001',
            'staff_name' => 'Historical Professor A',
            'department' => 'Science',
            'designation' => 'Professor',
            'cnic_no' => '42201-1111111-1',
            'payroll_month' => 'January',
            'payroll_year' => 2019,
            'month_number' => 1,
            'basic_salary' => 65000.00,
            'total_gross' => 85000.00,
            'eobi_employee' => 150.00,
            'income_tax' => 3000.00,
            'provident_fund' => 6500.00,
            'total_deductions' => 9650.00,
            'net_salary' => 75350.00,
        ],
        [
            'source_table' => 'salary.dbf',
            'supcode' => 'SP-03',
            'employee_code' => 'HIST-003',
            'staff_name' => 'Historical Admin C',
            'department' => 'Accounts',
            'designation' => 'Accountant',
            'cnic_no' => '42201-3333333-3',
            'payroll_month' => 'March',
            'payroll_year' => 2024,
            'month_number' => 3,
            'basic_salary' => 35000.00,
            'total_gross' => 45000.00,
            'eobi_employee' => 250.00,
            'income_tax' => 500.00,
            'provident_fund' => 3500.00,
            'total_deductions' => 4250.00,
            'net_salary' => 40750.00,
        ],
        [
            'source_table' => 'salary.dbf',
            'supcode' => 'SP-03',
            'employee_code' => 'HIST-003',
            'staff_name' => 'Historical Admin C',
            'department' => 'Accounts',
            'designation' => 'Accountant',
            'cnic_no' => '42201-3333333-3',
            'payroll_month' => 'April',
            'payroll_year' => 2024,
            'month_number' => 4,
            'basic_salary' => 35000.00,
            'total_gross' => 45000.00,
            'eobi_employee' => 250.00,
            'income_tax' => 500.00,
            'provident_fund' => 3500.00,
            'total_deductions' => 4250.00,
            'net_salary' => 40750.00,
        ]
    ];

    $importedCount = 0;
    foreach ($histSampleData as $hr) {
        if ($payrollService->importLegacyPayrollRecord($testInstId, $hr)) {
            $importedCount++;
        }
    }
    assertCondition($importedCount === 5, "Successfully imported 5 test records into legacy_payroll_archive via service method.");

    $histSum = $payrollService->getHistoricalPayrollSummary($testInstId);
    assertCondition((int)($histSum['total_records'] ?? 0) === 5, "Historical payroll summary accurately reports 5 archived records.");
    assertCondition((int)($histSum['unique_staff_count'] ?? 0) === 3, "Historical summary reports 3 unique staff codes.");
    assertCondition((int)($histSum['earliest_year'] ?? 0) === 2018, "Earliest archived year verified as 2018.");
    assertCondition((int)($histSum['latest_year'] ?? 0) === 2024, "Latest archived year verified as 2024.");

    $histSearch = $payrollService->searchHistoricalPayroll($testInstId, ['year' => 2018], 1, 10);
    assertCondition(count($histSearch['records']) === 2, "Historical search for year 2018 returns 2 records.");
    assertCondition($histSearch['records'][0]['payroll_year'] == 2018, "Year filter matched archived rows accurately.");
    assertCondition(in_array($histSearch['records'][0]['employee_code'], ['HIST-001', 'HIST-002'], true), "Archived employee code returned cleanly.");

    // ----------------------------------------------------
    // Test Domain 8: Print Sheet Presenters (salary50.frx - salary72.frx)
    // ----------------------------------------------------
    echo "\n--- Domain 8: Print Presentation Sheets ---\n";
    $masterSheet = $payrollService->getMonthlyPayrollMasterSheet($testInstId, $testRunId);
    assertCondition(isset($masterSheet['run']), "Master sheet data built (salary50.frx).");
    assertCondition(!empty($masterSheet['items']), "Master sheet contains staff items.");

    $cashSheet = $payrollService->getCashPaymentSheet($testInstId, $testRunId);
    assertCondition(isset($cashSheet['total_cash_amount']), "Cash payment register data built (salary71.frx).");

    $chequeSheet = $payrollService->getChequePaymentSheet($testInstId, $testRunId);
    assertCondition(isset($chequeSheet['total_cheque_amount']), "Cheque payment register data built (salary72.frx).");

    $bankSheet = $payrollService->getBankDirectCreditSheet($testInstId, $testRunId);
    assertCondition(isset($bankSheet['total_bank_amount']), "Bank direct credit advice data built (salary60.frx).");
    assertCondition((float)$bankSheet['total_bank_amount'] > 0, "Bank direct credit advice reflects non-zero disbursement.");

    $slipsBatch = $payrollService->getBatchPaySlips($testInstId, $testRunId);
    assertCondition(!empty($slipsBatch['slips']), "Batch pay slips built (salary_slips.frx).");

    // ----------------------------------------------------
    // Domain 9: FoxPro Staff Import & Deduplication Audit
    // ----------------------------------------------------
    echo "\n--- Domain 9: FoxPro Staff Import & Deduplication Audit ---\n";
    $empDbfPath = 'C:/Users/Administrator/Desktop/jinnah/employee.dbf';
    $syntheticDbfPath = null;

    if (file_exists($empDbfPath)) {
        $staffAudit = $payrollService->analyzeFoxProStaffImport($testInstId, $empDbfPath);
        assertCondition($staffAudit['total_dbf_records'] === 290, "FoxPro employee.dbf streaming reader reads exactly 290 records.");
        assertCondition($staffAudit['active_records'] === 263, "FoxPro employee audit isolates 263 active records.");
        assertCondition($staffAudit['unique_individuals'] === 253, "FoxPro employee contract renewal deduplication resolves 253 unique individuals.");
        assertCondition(count($staffAudit['duplicate_renewal_groups']) === 10, "FoxPro employee audit identifies exactly 10 contract renewal duplicate pairs.");
        assertCondition($staffAudit['salary_structures_to_sync'] === 253, "Salary structures sync target matches 253 unique individuals.");
        assertCondition(($staffAudit['legacy_aliases_to_persist'] ?? 0) > 0, "Audit counts legacy aliases to persist for contract renewals.");
    } else {
        // Construct synthetic FoxPro DBF with a contract renewal duplicate group to guarantee non-skipping audit
        $syntheticDbfPath = sys_get_temp_dir() . '/test_emp_parity_' . uniqid() . '.dbf';
        $synthFields = [
            ['name' => 'SUPCODE', 'type' => 'C', 'len' => 10, 'dec' => 0],
            ['name' => 'EMP_ID', 'type' => 'C', 'len' => 10, 'dec' => 0],
            ['name' => 'NAME', 'type' => 'C', 'len' => 30, 'dec' => 0],
            ['name' => 'CCNIC_NO', 'type' => 'C', 'len' => 20, 'dec' => 0],
            ['name' => 'CNIC_NO', 'type' => 'C', 'len' => 20, 'dec' => 0],
            ['name' => 'MOBILE_1', 'type' => 'C', 'len' => 15, 'dec' => 0],
            ['name' => 'DESIG', 'type' => 'C', 'len' => 20, 'dec' => 0],
            ['name' => 'DATE_J', 'type' => 'C', 'len' => 8, 'dec' => 0],
            ['name' => 'BASIC1', 'type' => 'N', 'len' => 10, 'dec' => 2],
            ['name' => 'TOTAL_SAL1', 'type' => 'N', 'len' => 10, 'dec' => 2],
            ['name' => 'STATUS', 'type' => 'C', 'len' => 1, 'dec' => 0],
        ];
        $synthRecords = [
            ['SUPCODE' => '005', 'EMP_ID' => 'EMP-905', 'NAME' => 'Dr Contract Renewal Test', 'CCNIC_NO' => '42201-9999999-1', 'CNIC_NO' => '42201-9999999-1', 'MOBILE_1' => '03001234567', 'DESIG' => 'Senior Lecturer', 'DATE_J' => '20220101', 'BASIC1' => '40000.00', 'TOTAL_SAL1' => '60000.00', 'STATUS' => 'L'],
            ['SUPCODE' => '085', 'EMP_ID' => 'EMP-905', 'NAME' => 'Dr Contract Renewal Test', 'CCNIC_NO' => '42201-9999999-1', 'CNIC_NO' => '42201-9999999-1', 'MOBILE_1' => '03001234567', 'DESIG' => 'Assistant Professor', 'DATE_J' => '20240101', 'BASIC1' => '55000.00', 'TOTAL_SAL1' => '85000.00', 'STATUS' => 'A']
        ];
        $hLen = 32 + (count($synthFields) * 32) + 1;
        $rLen = 1;
        foreach ($synthFields as $sf) $rLen += $sf['len'];
        $sFp = fopen($syntheticDbfPath, 'wb');
        fwrite($sFp, pack('CCCCVvv', 0x03, 24, 9, 18, count($synthRecords), $hLen, $rLen) . str_repeat("\x00", 20));
        foreach ($synthFields as $sf) {
            $fn = str_pad(substr($sf['name'], 0, 10), 11, "\x00");
            fwrite($sFp, $fn . $sf['type'] . pack('V', 0) . chr($sf['len']) . chr($sf['dec']) . str_repeat("\x00", 14));
        }
        fwrite($sFp, "\x0D");
        foreach ($synthRecords as $sr) {
            $line = ' ';
            foreach ($synthFields as $sf) $line .= str_pad(substr((string)$sr[$sf['name']], 0, $sf['len']), $sf['len'], ' ');
            fwrite($sFp, $line);
        }
        fwrite($sFp, "\x1A");
        fclose($sFp);

        $staffAudit = $payrollService->analyzeFoxProStaffImport($testInstId, $syntheticDbfPath);
        assertCondition($staffAudit['total_dbf_records'] === 2, "Synthetic DBF stream reader read exactly 2 records.");
        assertCondition($staffAudit['unique_individuals'] === 1, "Deduplication resolved renewal pair to 1 unique individual.");
        assertCondition(count($staffAudit['duplicate_renewal_groups']) === 1, "Detected contract renewal duplicate pair.");
        assertCondition(($staffAudit['legacy_aliases_to_persist'] ?? 0) === 3, "Computed exactly 3 legacy aliases to persist (2 SUPCODEs + 1 EMP_ID).");

        $execResult = $payrollService->executeFoxProStaffImport($testInstId, $syntheticDbfPath, ['execute' => true]);
        assertCondition($execResult['executed'] === true, "FoxPro staff import executed successfully.");
        assertCondition(($execResult['aliases_persisted_count'] ?? 0) === 3, "Import execution persisted 3 legacy aliases in database.");
    }

    // ----------------------------------------------------
    // Domain 10: Legacy Aliases and Historical Payroll Staff Linkage
    // ----------------------------------------------------
    echo "\n--- Domain 10: Legacy Aliases & Historical Linkage Verification ---\n";

    // 1. Alias table stores multiple SUPCODE aliases for one staff user
    $aliasCount = $payrollService->recordStaffLegacyAliases(
        $testInstId,
        $testStaffId,
        ['012', '077'],
        '077',
        'EMP-077',
        'foxpro'
    );
    assertCondition($aliasCount === 3, "Recorded 3 legacy aliases for test staff (2 SUPCODEs + 1 EMP_ID).");

    $savedAliases = $payrollService->getStaffLegacyAliases($testInstId, $testStaffId);
    assertCondition(count($savedAliases) === 3, "Alias table stores multiple SUPCODE aliases for one staff user.");

    $supcodesInDb = array_column(array_filter($savedAliases, fn($a) => $a['legacy_code_type'] === 'SUPCODE'), 'legacy_code');
    assertCondition(in_array('012', $supcodesInDb, true) && in_array('077', $supcodesInDb, true), "Both old renewal SUPCODE '012' and primary '077' persisted.");

    $primaryAlias = array_values(array_filter($savedAliases, fn($a) => $a['legacy_code'] === '077' && $a['legacy_code_type'] === 'SUPCODE'))[0] ?? null;
    assertCondition(!empty($primaryAlias['is_primary']), "Primary SUPCODE '077' marked as is_primary = 1.");

    // 2. Historical salary import resolves an old SUPCODE to that staff_id
    $histRecordOld = [
        'source_table'  => 'salary.dbf',
        'supcode'       => '012', // old contract renewal SUPCODE
        'employee_code' => 'OLD-012',
        'staff_name'    => 'Historical Professor A (Pre-Renewal)',
        'department'    => 'Science',
        'designation'   => 'Lecturer',
        'payroll_month' => 'February',
        'payroll_year'  => 2016,
        'basic_salary'  => 30000.00,
        'total_gross'   => 45000.00,
        'net_salary'    => 42000.00
    ];

    $importOldOk = $payrollService->importLegacyPayrollRecord($testInstId, $histRecordOld);
    assertCondition($importOldOk === true, "Imported historical salary row with old contract renewal SUPCODE '012'.");

    $chkStmt = $conn->prepare("SELECT id, staff_id, supcode FROM legacy_payroll_archive WHERE institution_id = ? AND supcode = '012' AND payroll_year = 2016 LIMIT 1");
    $chkStmt->bind_param("i", $testInstId);
    $chkStmt->execute();
    $archivedRow = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    assertCondition(!empty($archivedRow['staff_id']), "Historical payroll archive row contains resolved non-null staff_id.");
    assertCondition((int)$archivedRow['staff_id'] === $testStaffId, "Historical salary import successfully resolved old SUPCODE '012' to staff_id $testStaffId.");

    // Verify searchHistoricalPayroll can filter by staff_id
    $linkedSearch = $payrollService->searchHistoricalPayroll($testInstId, ['staff_id' => $testStaffId], 1, 10);
    assertCondition(count($linkedSearch['records']) >= 1, "searchHistoricalPayroll successfully filters historical archive by staff_id.");

    // Verify getHistoricalPayrollSummary reflects linked counts
    $linkedSummary = $payrollService->getHistoricalPayrollSummary($testInstId);
    assertCondition(($linkedSummary['linked_records_count'] ?? 0) >= 1, "Historical summary accurately reports linked_records_count >= 1.");

    $auditStmt = $conn->prepare("SELECT DISTINCT action_code FROM audit_events WHERE institution_id = ? AND module = 'payroll'");
    $auditStmt->bind_param('i', $testInstId);
    $auditStmt->execute();
    $auditCodes = array_column($auditStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'action_code');
    $auditStmt->close();
    foreach ([
        'SALARY_STRUCTURE_CREATED',
        'PAYROLL_RUN_CREATED',
        'PAYROLL_RUN_FINALIZED',
        'PAYROLL_PF_POLICY_CREATED',
        'PAYROLL_MONTH_ADJUSTMENT_SAVED',
        'PAYROLL_BANK_LETTER_CREATED',
        'STAFF_EXPENSE_ADVANCE_CREATED',
        'STAFF_EXPENSE_ADVANCE_SETTLED',
    ] as $expectedCode) {
        assertCondition(in_array($expectedCode, $auditCodes, true), "Canonical payroll audit contains {$expectedCode}.");
    }

} catch (Throwable $e) {
    echo "\n[ERROR] Test Exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // ----------------------------------------------------
    // Teardown: Complete Isolated Cleanup
    // ----------------------------------------------------
    echo "\n--- Cleaning up test fixtures ---\n";
    if (!empty($syntheticDbfPath) && file_exists($syntheticDbfPath)) {
        @unlink($syntheticDbfPath);
    }
    if ($testInstId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM payroll_staff_legacy_aliases WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM legacy_payroll_archive WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM staff_expense_advances WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM payroll_bank_letters WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM payroll_pf_policies WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM staff_payroll_month_adjustments WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM staff_salary_structures WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM payroll_eobi_slabs WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM payroll_settings WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM users WHERE institution_id = $testInstId");
        $conn->query("DELETE FROM institutions WHERE id = $testInstId");
        echo "  [TEARDOWN] All test tenant records and institution cleaned up.\n";
    }
}

echo "\n====================================================\n";
echo "Suite Execution Completed: $passed PASSED, $failed FAILED\n";
echo "====================================================\n";

exit($failed === 0 ? 0 : 1);
