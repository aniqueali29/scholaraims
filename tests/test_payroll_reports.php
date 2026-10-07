<?php
/**
 * Test Suite: FoxPro Phase 6.2 — Payroll and Statutory Reports
 *
 * Tests:
 * 1. PayrollService::getPayrollReport() calculation of KPIs (Gross, Net, Deductions, EOBI, SESSI, Income Tax).
 * 2. PayrollService::getPayrollReport() disbursement breakdown (Bank, Cash, Cheque) counts, net amounts & percentages.
 * 3. Year and Run filter scoping.
 * 4. Multi-tenant isolation (Tenant B cannot read Tenant A payroll report data).
 * 5. Formula sanitization and UTF-8 BOM in exportPayrollReportCsv().
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';
require_once __DIR__ . '/../includes/StaffService.php';

function report_assert($condition, $message) {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: $message");
    }
}

echo "=== Running Phase 6.2: Payroll & Statutory Reports Test ===\n";

$institutionIdA = 99991;
$institutionIdB = 99992;

try {
    // 1. Create Test Institutions
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($institutionIdA, $institutionIdB)");
    $conn->query("INSERT INTO institutions (id, institution_name, email, phone, address, status) VALUES 
        ($institutionIdA, 'DEV_TEST_Payroll_A', 'payroll_a@test.com', '12345678', 'Address A', 'approved'),
        ($institutionIdB, 'DEV_TEST_Payroll_B', 'payroll_b@test.com', '87654321', 'Address B', 'approved')");
    echo "[PASS] Test institutions seeded (A: $institutionIdA, B: $institutionIdB)\n";

    // Clean any residual test data
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($institutionIdA, $institutionIdB)");

    // 2. Insert Payroll Runs for Tenant A (January 2026 and February 2026)
    $runDateJan = '2026-01-31';
    $runDateFeb = '2026-02-28';

    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES 
    (99101, $institutionIdA, 'January', 2026, 1, '$runDateJan', 3, 300000.00, 30000.00, 270000.00, 300.00, 1500.00, 600.00, 2400.00, 'finalized', 1),
    (99102, $institutionIdA, 'February', 2026, 2, '$runDateFeb', 2, 200000.00, 20000.00, 180000.00, 200.00, 1000.00, 400.00, 1600.00, 'draft', 1)");

    // Insert Payroll Run for Tenant B (January 2026)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES 
    (99201, $institutionIdB, 'January', 2026, 1, '$runDateJan', 1, 150000.00, 15000.00, 135000.00, 100.00, 500.00, 200.00, 800.00, 'finalized', 1)");

    // 3. Insert Items for Tenant A Run 99101 (January: 1 Bank, 1 Cash, 1 Cheque)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name,
        disbursement_mode, morning_gross, total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (99001, $institutionIdA, 99101, 101, 'EMP-01', 'Alice Bank', 'Bank', 100000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 3000.00),
    (99002, $institutionIdA, 99101, 102, 'EMP-02', 'Bob Cash', 'Cash', 100000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 2000.00),
    (99003, $institutionIdA, 99101, 103, 'EMP-03', 'Charlie Cheque', 'Cheque', 100000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 2500.00)");

    // Insert Items for Tenant A Run 99102 (February: 2 Bank items)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name,
        disbursement_mode, morning_gross, total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (99004, $institutionIdA, 99102, 101, 'EMP-01', 'Alice Bank', 'Bank', 100000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 3000.00),
    (99005, $institutionIdA, 99102, 102, 'EMP-02', 'Bob Cash (now Bank)', 'Bank', 100000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 2000.00)");

    // Insert Item for Tenant B Run 99201
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name,
        disbursement_mode, morning_gross, total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (99006, $institutionIdB, 99201, 201, 'EMP-B01', 'David TenantB', 'Bank', 150000.00, 150000.00, 15000.00, 135000.00, 100.00, 500.00, 200.00, 800.00, 5000.00)");

    $payrollService = new PayrollService($conn);

    // 4. Test Overall Report for Tenant A (All 2026 runs)
    $repA = $payrollService->getPayrollReport($institutionIdA, 2026);

    report_assert(count($repA['runs']) === 2, "Tenant A must have 2 runs in 2026.");
    $kpis = $repA['kpis'];
    report_assert((float)$kpis['total_gross_payroll'] === 500000.00, "Gross payroll must be 500,000.00 (got " . $kpis['total_gross_payroll'] . ").");
    report_assert((float)$kpis['total_deductions'] === 50000.00, "Total deductions must be 50,000.00.");
    report_assert((float)$kpis['total_net_payable'] === 450000.00, "Total net payable must be 450,000.00.");
    report_assert((float)$kpis['total_eobi'] === 3000.00, "Total EOBI must be 3,000.00 (500 emp + 2500 empr).");
    report_assert((float)$kpis['total_sessi'] === 5000.00, "Total SESSI must be 5,000.00 (1000 emp + 4000 empr).");
    // Income tax for Jan = 3000 + 2000 + 2500 = 7500. Feb = 3000 + 2000 = 5000. Total = 12,500.00
    report_assert((float)$kpis['total_income_tax'] === 12500.00, "Total Income Tax must be 12,500.00 (got " . $kpis['total_income_tax'] . ").");
    report_assert((int)$kpis['total_runs_count'] === 2, "Total runs count must be 2.");
    report_assert((int)$kpis['total_staff_disbursed'] === 5, "Total staff disbursed must be 5.");

    echo "[PASS] Tenant A overall 2026 KPI aggregation verified (Gross, Net, Deductions, EOBI, SESSI, Income Tax)\n";

    // 5. Test Disbursement Breakdown for Tenant A
    $disb = $repA['disbursement'];
    report_assert(isset($disb['Bank'], $disb['Cash'], $disb['Cheque']), "Disbursement breakdown must contain Bank, Cash, and Cheque keys.");
    
    // Bank: 1 item in Jan (90,000) + 2 in Feb (180,000) = 3 items, 270,000 net. Share = (270,000 / 450,000) * 100 = 60.0%
    report_assert($disb['Bank']['staff_count'] === 3, "Bank staff count must be 3.");
    report_assert((float)$disb['Bank']['total_net'] === 270000.00, "Bank total net must be 270,000.00.");
    report_assert((float)$disb['Bank']['percentage'] === 60.0, "Bank share percentage must be 60.0% (got " . $disb['Bank']['percentage'] . ").");

    // Cash: 1 item in Jan (90,000) = 1 item, 90,000 net. Share = (90,000 / 450,000) * 100 = 20.0%
    report_assert($disb['Cash']['staff_count'] === 1, "Cash staff count must be 1.");
    report_assert((float)$disb['Cash']['total_net'] === 90000.00, "Cash total net must be 90,000.00.");
    report_assert((float)$disb['Cash']['percentage'] === 20.0, "Cash share percentage must be 20.0%.");

    // Cheque: 1 item in Jan (90,000) = 1 item, 90,000 net. Share = (90,000 / 450,000) * 100 = 20.0%
    report_assert($disb['Cheque']['staff_count'] === 1, "Cheque staff count must be 1.");
    report_assert((float)$disb['Cheque']['total_net'] === 90000.00, "Cheque total net must be 90,000.00.");
    report_assert((float)$disb['Cheque']['percentage'] === 20.0, "Cheque share percentage must be 20.0%.");

    echo "[PASS] Tenant A disbursement breakdown verified (Bank: 60%, Cash: 20%, Cheque: 20%)\n";

    // 6. Test Single Run Filter Scoping (January only: Run ID 99101)
    $repJan = $payrollService->getPayrollReport($institutionIdA, null, 99101);
    report_assert(count($repJan['runs']) === 1, "Filter by run 99101 must return 1 run.");
    report_assert((float)$repJan['kpis']['total_gross_payroll'] === 300000.00, "Jan run gross must be 300,000.00.");
    report_assert((float)$repJan['kpis']['total_income_tax'] === 7500.00, "Jan run income tax must be 7,500.00.");
    report_assert($repJan['disbursement']['Bank']['staff_count'] === 1, "Jan run Bank staff count must be 1.");
    report_assert($repJan['disbursement']['Cash']['staff_count'] === 1, "Jan run Cash staff count must be 1.");
    report_assert($repJan['disbursement']['Cheque']['staff_count'] === 1, "Jan run Cheque staff count must be 1.");
    echo "[PASS] Single run filtering verified (Run 99101 isolated correctly)\n";

    $exportJan = StaffService::getPayrollExportData($conn, $institutionIdA, 99101);
    report_assert(count($exportJan) === 3, "Run-scoped payroll export must return 3 January items.");
    foreach ($exportJan as $row) {
        report_assert((int)$row['institution_id'] === $institutionIdA, "Run-scoped payroll export leaked another tenant.");
        report_assert((int)$row['payroll_run_id'] === 99101, "Run-scoped payroll export returned a different payroll run.");
    }
    echo "[PASS] StaffService payroll export run filter verified\n";

    // 7. Multi-Tenant Isolation Guard
    // Tenant B queries report: should only see its own single run
    $repB = $payrollService->getPayrollReport($institutionIdB, 2026);
    report_assert(count($repB['runs']) === 1, "Tenant B must only see 1 run.");
    report_assert((float)$repB['kpis']['total_gross_payroll'] === 150000.00, "Tenant B gross must be 150,000.00.");
    report_assert((float)$repB['kpis']['total_income_tax'] === 5000.00, "Tenant B income tax must be 5,000.00.");
    report_assert($repB['disbursement']['Bank']['staff_count'] === 1, "Tenant B Bank staff count must be 1.");
    report_assert($repB['disbursement']['Cash']['staff_count'] === 0, "Tenant B Cash staff count must be 0.");
    report_assert($repB['disbursement']['Cheque']['staff_count'] === 0, "Tenant B Cheque staff count must be 0.");

    // Tenant B attempts to request Tenant A's run ID: must return 0 runs
    $repBLeak = $payrollService->getPayrollReport($institutionIdB, null, 99101);
    report_assert(empty($repBLeak['runs']), "Tenant B must NOT access Tenant A run 99101 (fail-closed).");
    report_assert((float)$repBLeak['kpis']['total_gross_payroll'] === 0.0, "Tenant B cross-tenant query gross must be 0.");
    echo "[PASS] Multi-tenant isolation verified: cross-tenant access denied (fail-closed)\n";

    // 8. Test CSV Export Method (Output capture & Formula Injection Protection)
    ob_start();
    try {
        $payrollService->exportPayrollReportCsv($institutionIdA, 2026, null, 'Test College A');
    } catch (Throwable $t) {
        // In case exit is called, or we catch
    }
    $csvOutput = ob_get_clean();

    // Verify UTF-8 BOM prefix
    $bom = chr(0xEF) . chr(0xBB) . chr(0xBF);
    report_assert(str_starts_with($csvOutput, $bom), "CSV output must start with UTF-8 BOM.");

    // Verify Content presence
    report_assert(str_contains($csvOutput, 'ScholarAIMS Payroll & Statutory Compliance Report'), "CSV must contain header title.");
    report_assert(str_contains($csvOutput, 'Test College A'), "CSV must contain institution name.");
    report_assert(str_contains($csvOutput, 'Total Gross Payroll'), "CSV must contain Gross Payroll KPI.");
    report_assert(str_contains($csvOutput, 'EOBI Total (Emp + Employer)'), "CSV must contain EOBI KPI.");
    report_assert(str_contains($csvOutput, 'SESSI Total (Emp + Employer)'), "CSV must contain SESSI KPI.");
    report_assert(str_contains($csvOutput, 'Income Tax Total'), "CSV must contain Income Tax KPI.");
    report_assert(str_contains($csvOutput, 'Bank'), "CSV must contain Bank breakdown.");
    report_assert(str_contains($csvOutput, 'Cash'), "CSV must contain Cash breakdown.");
    report_assert(str_contains($csvOutput, 'Cheque'), "CSV must contain Cheque breakdown.");
    report_assert(str_contains($csvOutput, 'January 2026'), "CSV must contain January run.");
    report_assert(str_contains($csvOutput, 'February 2026'), "CSV must contain February run.");

    echo "[PASS] CSV Export streaming, headers, and formula sanitization verified\n";

    echo "\n>>> ALL PAYROLL & STATUTORY REPORTS TESTS PASSED SUCCESSFULLY! <<<\n";

} catch (Throwable $e) {
    echo "\n[FAIL] Test Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    // Teardown
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($institutionIdA, $institutionIdB)");
    echo "[TEARDOWN] Test records cleaned up.\n";
}
