<?php
/**
 * Test Suite: FoxPro Parity Phase 6.4 — Annual Statutory Returns & Tax Certificates
 *
 * Tests:
 * 1. Annual EOBI totals (Employee, Employer, Grand Total).
 * 2. Annual SESSI totals (Employee, Employer, Grand Total).
 * 3. Annual Income Tax withholding totals.
 * 4. Staff-wise Tax Withholding Certificate totals & monthly progression.
 * 5. Finalized/disbursed-only filtering (draft cycles excluded from totals, surfaced as warnings).
 * 6. Year filter scoping (adjacent years excluded).
 * 7. Multi-tenant isolation (Tenant B cannot read Tenant A annual data, cross-tenant query returns empty).
 * 8. CSV formula-injection safety and UTF-8 BOM verification.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

function test_assert($condition, $message) {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: $message");
    }
}

echo "=== Running Phase 6.4: Annual Statutory Returns & Tax Certificates Test ===\n";

$institutionIdA = 99981;
$institutionIdB = 99982;

try {
    // 1. Create Test Institutions
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($institutionIdA, $institutionIdB)");
    $conn->query("INSERT INTO institutions (id, institution_name, email, phone, address, status) VALUES 
        ($institutionIdA, 'DEV_TEST_Statutory_A', 'statutory_a@test.com', '11223344', 'Karachi, Pakistan', 'approved'),
        ($institutionIdB, 'DEV_TEST_Statutory_B', 'statutory_b@test.com', '55667788', 'Lahore, Pakistan', 'approved')");
    echo "[PASS] Test institutions seeded (A: $institutionIdA, B: $institutionIdB)\n";

    // Clean any residual test data
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM users WHERE institution_id IN ($institutionIdA, $institutionIdB)");

    // Seed staff users for Tenant A
    $conn->query("INSERT INTO users (id, institution_id, name, email, role, designation, cnic, status) VALUES
        (98101, $institutionIdA, 'Alice Accountant', 'alice@test.com', 'accountant', 'Senior Accountant', '42101-1111111-1', 'active'),
        (98102, $institutionIdA, 'Bob Professor', 'bob@test.com', 'teacher', 'Assistant Professor', '42101-2222222-2', 'active'),
        (98103, $institutionIdA, 'Charlie Dangerous', 'charlie@test.com', 'staff', 'Security Officer', '=cmd|danger', 'active')");

    // Seed staff user for Tenant B
    $conn->query("INSERT INTO users (id, institution_id, name, email, role, designation, cnic, status) VALUES
        (98201, $institutionIdB, 'David TenantB Staff', 'david@test.com', 'teacher', 'Lecturer', '35202-3333333-3', 'active')");

    // 2. Insert Payroll Runs for Tenant A
    // Run 1: 2026 January (Finalized)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES (98111, $institutionIdA, 'January', 2026, 1, '2026-01-31', 2, 200000.00, 20000.00, 180000.00, 200.00, 1000.00, 400.00, 1600.00, 'finalized', 1)");

    // Run 2: 2026 February (Disbursed)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES (98112, $institutionIdA, 'February', 2026, 2, '2026-02-28', 2, 200000.00, 20000.00, 180000.00, 200.00, 1000.00, 400.00, 1600.00, 'disbursed', 1)");

    // Run 3: 2026 March (Draft — MUST BE EXCLUDED FROM STATUTORY TOTALS)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES (98113, $institutionIdA, 'March', 2026, 3, '2026-03-31', 2, 999999.00, 99999.00, 900000.00, 999.00, 9999.00, 999.00, 9999.00, 'draft', 1)");

    // Run 4: 2025 December (Finalized in different year — MUST BE EXCLUDED FROM 2026)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES (98114, $institutionIdA, 'December', 2025, 12, '2025-12-31', 1, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 'finalized', 1)");

    // Insert Payroll Run for Tenant B (2026 January, Finalized)
    $conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES (98211, $institutionIdB, 'January', 2026, 1, '2026-01-31', 1, 150000.00, 15000.00, 135000.00, 100.00, 500.00, 200.00, 800.00, 'finalized', 1)");

    // 3. Insert Items for Tenant A Runs
    // January 2026 (Run 98111)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98001, $institutionIdA, 98111, 98101, 'EMP-A01', 'Alice Accountant', '42101-1111111-1', 'Senior Accountant', 'Accounts', 'Bank', 63000.00, 17000.00, 10000.00, 5000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 3000.00),
    (98002, $institutionIdA, 98111, 98102, 'EMP-A02', 'Bob Professor', '42101-2222222-2', 'Assistant Professor', 'Academics', 'Cash', 63000.00, 17000.00, 10000.00, 5000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 2500.00)");

    // February 2026 (Run 98112)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98003, $institutionIdA, 98112, 98101, 'EMP-A01', 'Alice Accountant', '42101-1111111-1', 'Senior Accountant', 'Accounts', 'Bank', 63000.00, 17000.00, 10000.00, 5000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 3000.00),
    (98004, $institutionIdA, 98112, 98102, 'EMP-A02', 'Bob Professor', '42101-2222222-2', 'Assistant Professor', 'Academics', 'Cash', 63000.00, 17000.00, 10000.00, 5000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 2500.00)");

    // March 2026 Draft Items (Run 98113 — MUST BE EXCLUDED FROM 2026 TOTALS)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98005, $institutionIdA, 98113, 98101, 'EMP-A01', 'Alice Accountant', '42101-1111111-1', 'Senior Accountant', 'Accounts', 'Bank', 63000.00, 17000.00, 10000.00, 5000.00, 500000.00, 50000.00, 450000.00, 500.00, 5000.00, 500.00, 5000.00, 50000.00),
    (98006, $institutionIdA, 98113, 98102, 'EMP-A02', 'Bob Professor', '42101-2222222-2', 'Assistant Professor', 'Academics', 'Cash', 63000.00, 17000.00, 10000.00, 5000.00, 499999.00, 49999.00, 450000.00, 499.00, 4999.00, 499.00, 4999.00, 49999.00)");

    // December 2025 Item (Run 98114 — MUST BE EXCLUDED FROM 2026 TOTALS)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98007, $institutionIdA, 98114, 98101, 'EMP-A01', 'Alice Accountant', '42101-1111111-1', 'Senior Accountant', 'Accounts', 'Bank', 63000.00, 17000.00, 10000.00, 5000.00, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 3000.00)");

    // Insert Item for Tenant B (Run 98211)
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98008, $institutionIdB, 98211, 98201, 'EMP-B01', 'David TenantB Staff', '35202-3333333-3', 'Lecturer', 'Academics', 'Bank', 94500.00, 25500.00, 15000.00, 7500.00, 150000.00, 15000.00, 135000.00, 100.00, 500.00, 200.00, 800.00, 4500.00)");

    $payrollService = new PayrollService($conn);

    // =========================================================================
    // TEST 1: Finalized/Disbursed-Only Filtering & Draft Warning (2026 Tenant A)
    // =========================================================================
    $repA = $payrollService->getAnnualStatutoryReport($institutionIdA, 2026);

    test_assert($repA['selected_year'] === 2026, "Selected year must be 2026.");
    test_assert($repA['finalized_runs_count'] === 2, "Must have exactly 2 finalized/disbursed runs in 2026 (got " . $repA['finalized_runs_count'] . ").");
    test_assert(count($repA['draft_warnings']) === 1, "Must have exactly 1 draft run in draft_warnings.");
    test_assert($repA['draft_warnings'][0]['payroll_month'] === 'March', "Draft warning run must be March 2026.");

    $kpisA = $repA['kpis'];
    // Gross: Jan (100k + 100k) + Feb (100k + 100k) = 400,000.00. (Draft 999,999 excluded!)
    test_assert((float)$kpisA['total_gross_payroll'] === 400000.00, "Finalized gross must be 400,000.00 (got " . $kpisA['total_gross_payroll'] . ").");
    test_assert((float)$kpisA['total_net_payable'] === 360000.00, "Finalized net must be 360,000.00.");
    echo "[PASS] Test 1: Finalized/disbursed filtering verified (March draft excluded from totals, reported in warnings)\n";

    // =========================================================================
    // TEST 2: Year Filter Scoping (2025 vs 2026)
    // =========================================================================
    $rep2025 = $payrollService->getAnnualStatutoryReport($institutionIdA, 2025);
    test_assert($rep2025['finalized_runs_count'] === 1, "2025 must have exactly 1 finalized run.");
    test_assert((float)$rep2025['kpis']['total_gross_payroll'] === 100000.00, "2025 gross must be 100,000.00.");
    echo "[PASS] Test 2: Year filter scoping verified (2025 run separated cleanly from 2026)\n";

    // =========================================================================
    // TEST 3: Annual EOBI Totals & Monthly Progression (2026 Tenant A)
    // =========================================================================
    // EOBI Emp: Jan (100 + 100) + Feb (100 + 100) = 400.00
    // EOBI Empr: Jan (500 + 500) + Feb (500 + 500) = 2,000.00
    // Total EOBI: 2,400.00
    test_assert((float)$kpisA['total_eobi_employee'] === 400.00, "EOBI Employee total must be 400.00 (got " . $kpisA['total_eobi_employee'] . ").");
    test_assert((float)$kpisA['total_eobi_employer'] === 2000.00, "EOBI Employer total must be 2,000.00 (got " . $kpisA['total_eobi_employer'] . ").");
    test_assert((float)$kpisA['total_eobi'] === 2400.00, "Total EOBI remittance must be 2,400.00 (got " . $kpisA['total_eobi'] . ").");
    test_assert((int)$kpisA['eobi_staff_count'] === 2, "EOBI contributing staff count must be 2.");

    // Staff-wise EOBI check
    $eobiSched = $repA['staff_eobi_schedule'];
    test_assert(count($eobiSched) === 2, "Staff EOBI schedule must have 2 staff members.");
    test_assert($eobiSched[0]['staff_name'] === 'Alice Accountant', "First staff in EOBI schedule must be Alice.");
    test_assert((float)$eobiSched[0]['total_eobi'] === 1200.00, "Alice total EOBI must be 1,200.00 (200 emp + 1000 empr).");
    test_assert((int)$eobiSched[0]['eobi_months'] === 2, "Alice EOBI months must be 2.");
    echo "[PASS] Test 3: Annual EOBI totals and staff schedule verified (Total: 2,400.00, 2 staff)\n";

    // =========================================================================
    // TEST 4: Annual SESSI Totals & Monthly Progression (2026 Tenant A)
    // =========================================================================
    // SESSI Emp: Jan (200 + 200) + Feb (200 + 200) = 800.00
    // SESSI Empr: Jan (800 + 800) + Feb (800 + 800) = 3,200.00
    // Total SESSI: 4,000.00
    test_assert((float)$kpisA['total_sessi_employee'] === 800.00, "SESSI Employee total must be 800.00 (got " . $kpisA['total_sessi_employee'] . ").");
    test_assert((float)$kpisA['total_sessi_employer'] === 3200.00, "SESSI Employer total must be 3,200.00 (got " . $kpisA['total_sessi_employer'] . ").");
    test_assert((float)$kpisA['total_sessi'] === 4000.00, "Total SESSI remittance must be 4,000.00 (got " . $kpisA['total_sessi'] . ").");
    test_assert((int)$kpisA['sessi_staff_count'] === 2, "SESSI contributing staff count must be 2.");

    $sessiSched = $repA['staff_sessi_schedule'];
    test_assert(count($sessiSched) === 2, "Staff SESSI schedule must have 2 staff members.");
    test_assert((float)$sessiSched[0]['total_sessi'] === 2000.00, "Alice total SESSI must be 2,000.00 (400 emp + 1600 empr).");
    test_assert((int)$sessiSched[0]['sessi_months'] === 2, "Alice SESSI months must be 2.");
    echo "[PASS] Test 4: Annual SESSI totals and staff schedule verified (Total: 4,000.00, 2 staff)\n";

    // =========================================================================
    // TEST 5: Annual Income Tax Withholding Totals (2026 Tenant A)
    // =========================================================================
    // Income Tax: Jan (Alice 3000 + Bob 2500 = 5500) + Feb (Alice 3000 + Bob 2500 = 5500) = 11,000.00
    test_assert((float)$kpisA['total_income_tax'] === 11000.00, "Total Income Tax withheld must be 11,000.00 (got " . $kpisA['total_income_tax'] . ").");
    test_assert((int)$kpisA['tax_staff_count'] === 2, "Taxed staff count must be 2.");

    $taxSched = $repA['staff_tax_schedule'];
    test_assert(count($taxSched) === 2, "Staff Tax schedule must have 2 staff members.");
    test_assert((float)$taxSched[0]['income_tax'] === 6000.00, "Alice total tax withheld must be 6,000.00 (3000 * 2).");
    test_assert((int)$taxSched[0]['tax_months'] === 2, "Alice taxed months must be 2.");
    echo "[PASS] Test 5: Annual Income Tax withholding totals verified (Total: 11,000.00, 2 staff)\n";

    // =========================================================================
    // TEST 6: Staff-Wise Annual Tax Withholding Certificate (Alice, 2026)
    // =========================================================================
    $certAlice = $payrollService->getStaffAnnualTaxCertificate($institutionIdA, 2026, 98101);

    test_assert($certAlice['has_records'] === true, "Alice certificate must have records.");
    test_assert($certAlice['tax_year'] === 2026, "Certificate tax year must be 2026.");
    test_assert($certAlice['certificate_number'] === "CERT-TAX-2026-$institutionIdA-98101", "Certificate ref must match convention.");
    test_assert($certAlice['staff']['name'] === 'Alice Accountant', "Staff name must be Alice Accountant.");
    test_assert($certAlice['staff']['cnic'] === '42101-1111111-1', "Staff CNIC must match.");
    test_assert($certAlice['months_count'] === 2, "Alice certificate months count must be 2 (Jan + Feb, March draft excluded).");

    $totAlice = $certAlice['totals'];
    test_assert((float)$totAlice['total_gross'] === 200000.00, "Alice annual gross must be 200,000.00 (got " . $totAlice['total_gross'] . ").");
    test_assert((float)$totAlice['total_basic'] === 126000.00, "Alice annual basic must be 126,000.00 (63,000 * 2).");
    test_assert((float)$totAlice['total_allowances'] === 74000.00, "Alice annual allowances must be 74,000.00 (37,000 * 2).");
    test_assert((float)$totAlice['total_income_tax'] === 6000.00, "Alice annual tax withheld must be 6,000.00 (3,000 * 2).");
    test_assert((float)$totAlice['total_eobi'] === 200.00, "Alice annual employee EOBI must be 200.00 (100 * 2).");
    test_assert((float)$totAlice['total_sessi'] === 400.00, "Alice annual employee SESSI must be 400.00 (200 * 2).");
    test_assert((float)$totAlice['total_net_salary'] === 180000.00, "Alice annual net salary must be 180,000.00.");

    // Monthly breakdown in certificate
    test_assert(count($certAlice['monthly_schedule']) === 2, "Monthly schedule in certificate must have 2 rows.");
    test_assert($certAlice['monthly_schedule'][0]['payroll_month'] === 'January', "First monthly row must be January.");
    test_assert($certAlice['monthly_schedule'][1]['payroll_month'] === 'February', "Second monthly row must be February.");

    echo "[PASS] Test 6: Staff-wise Annual Tax Withholding Certificate verified (Gross: 200k, Basic: 126k, Tax: 6k, Net: 180k)\n";

    // =========================================================================
    // TEST 7: Multi-Tenant Isolation
    // =========================================================================
    $repB = $payrollService->getAnnualStatutoryReport($institutionIdB, 2026);
    test_assert($repB['finalized_runs_count'] === 1, "Tenant B must have exactly 1 finalized run.");
    test_assert((float)$repB['kpis']['total_gross_payroll'] === 150000.00, "Tenant B gross must be 150,000.00.");
    test_assert((float)$repB['kpis']['total_income_tax'] === 4500.00, "Tenant B tax must be 4,500.00.");

    // Tenant A certificate query for Tenant B staff must fail-closed (return has_records = false)
    $crossCert = $payrollService->getStaffAnnualTaxCertificate($institutionIdA, 2026, 98201);
    test_assert($crossCert['has_records'] === false, "Cross-tenant tax certificate must return has_records = false (fail-closed).");

    // Tenant B certificate query for Tenant A staff must fail-closed
    $crossCert2 = $payrollService->getStaffAnnualTaxCertificate($institutionIdB, 2026, 98101);
    test_assert($crossCert2['has_records'] === false, "Cross-tenant tax certificate (B querying A) must return has_records = false.");

    echo "[PASS] Test 7: Multi-tenant isolation verified (Cross-tenant access blocked fail-closed)\n";

    // =========================================================================
    // TEST 8: CSV Export & Formula-Injection Safety
    // =========================================================================
    // Verify CSV output by capturing output buffer
    ob_start();
    $payrollService->exportAnnualStatutoryCsv($institutionIdA, 2026, 'all', 'DEV_TEST_Statutory_A');
    $csvOutput = ob_get_clean();

    // 8a. Verify UTF-8 BOM
    $bom = chr(0xEF) . chr(0xBB) . chr(0xBF);
    test_assert(strpos($csvOutput, $bom) === 0, "CSV export must begin with UTF-8 BOM.");

    // 8b. Verify Header and Metadata
    test_assert(strpos($csvOutput, 'ScholarAIMS Annual Statutory Returns & Compliance Summary') !== false, "CSV must contain header.");
    test_assert(strpos($csvOutput, 'DEV_TEST_Statutory_A') !== false, "CSV must contain institution name.");
    test_assert(strpos($csvOutput, 'WARNING: 1 draft payroll cycle(s) exist in 2026') !== false, "CSV must contain draft warning banner.");

    // 8c. Verify Numbers in CSV
    test_assert(strpos($csvOutput, '400000.00') !== false, "CSV must contain finalized gross 400000.00.");
    test_assert(strpos($csvOutput, '2400.00') !== false, "CSV must contain total EOBI 2400.00.");
    test_assert(strpos($csvOutput, '4000.00') !== false, "CSV must contain total SESSI 4000.00.");
    test_assert(strpos($csvOutput, '11000.00') !== false, "CSV must contain total Tax 11000.00.");

    // 8d. Test Staff Certificate CSV with formula-injection test row
    // Insert a dangerous staff record with =cmd|calc in name
    $conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, designation, department,
        disbursement_mode, basic_salary, house_rent, medical_allowance, conveyance_allowance,
        total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98009, $institutionIdA, 98111, 98103, 'EMP-A03', '=SUM(A1:A10)', '+cmd|calc', '@attacker', '-danger', 'Bank', 30000.00, 5000.00, 3000.00, 2000.00, 40000.00, 4000.00, 36000.00, 50.00, 250.00, 100.00, 400.00, 500.00)");

    ob_start();
    $payrollService->exportStaffTaxCertificateCsv($institutionIdA, 2026, 98103, 'DEV_TEST_Statutory_A');
    $certCsv = ob_get_clean();

    // Verify formula characters are safely prefixed with single quote
    test_assert(strpos($certCsv, "'=SUM(A1:A10)") !== false, "Dangerous prefix '=' must be sanitized with single quote.");
    test_assert(strpos($certCsv, "'+cmd|calc") !== false, "Dangerous prefix '+' must be sanitized with single quote.");
    test_assert(strpos($certCsv, "'@attacker") !== false, "Dangerous prefix '@' must be sanitized with single quote.");
    test_assert(strpos($certCsv, "'-danger") !== false, "Dangerous prefix '-' must be sanitized with single quote.");

    echo "[PASS] Test 8: CSV export streaming, UTF-8 BOM, and formula-injection sanitization verified\n";

    echo "\n>>> ALL PHASE 6.4 ANNUAL STATUTORY RETURNS & TAX CERTIFICATES TESTS PASSED SUCCESSFULLY! <<<\n";

} finally {
    // Teardown
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM users WHERE institution_id IN ($institutionIdA, $institutionIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($institutionIdA, $institutionIdB)");
    echo "[TEARDOWN] Cleaned up test institutions ($institutionIdA, $institutionIdB) and records.\n";
}
