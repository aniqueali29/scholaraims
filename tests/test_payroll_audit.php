<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

function payrollAuditExpect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$userId = 0;
$staffId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));
$bankName = 'DEV_TEST Secret Bank ' . $suffix;

try {
    $institutionName = 'DEV_TEST Payroll Audit ' . $suffix;
    $email = 'dev_test_payroll_audit_' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $email);
    payrollAuditExpect($stmt->execute(), 'Isolated institution was created.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $password = password_hash('DEV_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'admin';
    $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issss', $institutionId, $institutionName, $email, $password, $role);
    payrollAuditExpect($stmt->execute(), 'Isolated payroll actor was created.');
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $service = new PayrollService($conn, $userId);
    payrollAuditExpect($service->savePayrollSettings($institutionId, [
        'basic_rate_percent' => 60,
        'house_rate_percent' => 20,
        'medical_rate_percent' => 10,
        'conveyance_rate_percent' => 5,
        'default_bank_name' => $bankName,
    ]), 'Combined payroll settings were saved with audit evidence.');
    payrollAuditExpect($service->savePayrollPolicySettings($institutionId, [
        'basic_rate_percent' => 61,
        'house_rate_percent' => 19,
        'medical_rate_percent' => 10,
        'conveyance_rate_percent' => 5,
        'salary_day_divisor' => 26,
    ]), 'Payroll allocation policy was saved with audit evidence.');
    payrollAuditExpect($service->saveTaxPolicySettings($institutionId, [
        'tax_policy_submitted' => 1,
        'enable_income_tax_withholding' => 1,
        'sessi_policy_submitted' => 1,
        'enable_sessi' => 0,
        'tax_calculation_basis' => 'basic_salary',
        'tax_effective_from' => '2026-07-01',
    ]), 'Payroll tax policy was saved with audit evidence.');

    payrollAuditExpect($service->saveEobiSlab($institutionId, [
        'slab_name' => 'DEV_TEST EOBI',
        'contribution_basis' => 'fixed',
        'employee_fixed_amount' => 100,
        'employer_fixed_amount' => 500,
        'effective_from' => '2026-01-01',
    ]), 'EOBI policy was saved with audit evidence.');
    payrollAuditExpect($service->saveSessiPolicy($institutionId, [
        'policy_name' => 'DEV_TEST SESSI',
        'contribution_basis' => 'fixed',
        'employee_fixed_amount' => 100,
        'employer_fixed_amount' => 500,
        'effective_from' => '2026-01-01',
    ]), 'SESSI policy was saved with audit evidence.');
    payrollAuditExpect($service->saveIncomeTaxSlab($institutionId, [
        'fiscal_year' => '2026-2027',
        'slab_name' => 'DEV_TEST Tax',
        'annual_income_from' => 0,
        'rate_percent' => 1,
        'effective_from' => '2026-01-01',
    ]), 'Income-tax slab was saved with audit evidence.');
    payrollAuditExpect(($service->savePfPolicy($institutionId, [
        'policy_name' => 'DEV_TEST PF',
        'employee_rate_percent' => 5,
        'employer_rate_percent' => 5,
        'calculation_basis' => 'basic_salary',
        'effective_from' => '2026-01-01',
        'is_active' => 1,
    ])['success'] ?? false) === true, 'Provident-fund policy was saved with audit evidence.');

    $staffEmail = 'dev_test_payroll_staff_' . strtolower($suffix) . '@example.invalid';
    $staffName = 'DEV_TEST Payroll Staff ' . $suffix;
    $staffRole = 'teacher';
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, staff_status) VALUES (?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('issss', $institutionId, $staffName, $staffEmail, $password, $staffRole);
    payrollAuditExpect($stmt->execute(), 'Isolated payroll staff member was created.');
    $staffId = (int)$stmt->insert_id;
    $stmt->close();

    payrollAuditExpect($service->configureStaffSalary($institutionId, $staffId, [
        'employee_code' => 'DTP-' . $suffix,
        'gross_salary' => 50000,
        'is_pf_active' => 1,
        'pf_rate_percent' => 5,
        'disbursement_mode' => 'Bank',
        'bank_name' => $bankName,
        'bank_account_no' => 'DEV_TEST_ACCOUNT_' . $suffix,
    ]), 'Staff salary structure was saved with audit evidence.');

    $loan = $service->saveStaffLoanAccount($institutionId, [
        'staff_id' => $staffId,
        'reference_no' => 'DEV-LOAN-' . $suffix,
        'principal_amount' => 5000,
        'monthly_installment' => 1000,
        'issued_date' => '2026-10-01',
    ], $userId);
    payrollAuditExpect(($loan['success'] ?? false) === true, 'Staff loan was saved with audit evidence.');
    $loanId = (int)$loan['loan_id'];
    $recovery = $service->recordStaffLoanRecovery($institutionId, $loanId, 500, '2026-10-02', $userId);
    payrollAuditExpect(
        ($recovery['success'] ?? false) === true,
        'Manual loan recovery was saved with audit evidence: ' . ($recovery['message'] ?? 'no service message')
    );
    payrollAuditExpect(($service->updateStaffLoanStatus($institutionId, $loanId, 'paused')['success'] ?? false) === true, 'Loan status was saved with audit evidence.');

    $run = $service->generateMonthlyPayroll($institutionId, 'October', 2026, $userId);
    payrollAuditExpect(($run['success'] ?? false) === true, 'Payroll run was generated with audit evidence.');
    $runId = (int)$run['payroll_run_id'];
    payrollAuditExpect(($service->finalizePayrollRun($institutionId, $runId, $userId, true)['success'] ?? false) === true, 'Payroll run was finalized with audit evidence.');

    foreach ([0, PHP_INT_MAX] as $invalidRun) {
        try {
            $service->generateBankLetter($institutionId, [
                'payroll_run_id' => $invalidRun,
                'bank_name' => $bankName,
                'total_amount' => 500,
            ], $userId);
            throw new RuntimeException('Bank letter accepted without a valid payroll run.');
        } catch (InvalidArgumentException $e) {
            payrollAuditExpect(str_contains($e->getMessage(), 'payroll run'), 'Invalid payroll run rejected before creating a bank letter.');
        }
    }
    $letter = $service->generateBankLetter($institutionId, [
        'letter_no' => 'DEV-BL-' . $suffix,
        'payroll_run_id' => $runId,
        'bank_name' => $bankName,
        'account_no' => 'DEV_TEST_ACCOUNT_' . $suffix,
    ], $userId);
    payrollAuditExpect(($letter['success'] ?? false) === true, 'Bank letter was created with audit evidence.');
    $letterId = (int)$letter['letter_id'];

    $advance = $service->saveExpenseAdvance($institutionId, [
        'recipient_type' => 'outsider',
        'recipient_name' => 'DEV_TEST Recipient',
        'amount' => 1000,
        'advance_date' => '2026-10-03',
    ], $userId);
    payrollAuditExpect(($advance['success'] ?? false) === true, 'Expense advance was created with audit evidence.');
    $expectRejectedSettlement = static function (float $amount) use ($service, $institutionId, $advance): void {
        try {
            $service->settleExpenseAdvance($institutionId, (int)$advance['advance_id'], $amount);
        } catch (InvalidArgumentException $e) {
            return;
        }
        throw new RuntimeException('Unexpected settlement accepted for ' . $amount);
    };
    $expectRejectedSettlement(1000.01);
    $expectRejectedSettlement(0.001);
    payrollAuditExpect(($service->settleExpenseAdvance($institutionId, (int)$advance['advance_id'], 1000)['success'] ?? false) === true, 'Expense advance was settled with audit evidence.');
    $expectRejectedSettlement(1);

    $captureExport = static function (callable $exporter): void {
        $level = ob_get_level();
        ob_start();
        try {
            $exporter();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    };
    $captureExport(static fn() => $service->exportPayrollReportCsv($institutionId, 2026, $runId, $institutionName));
    $captureExport(static fn() => $service->exportAnnualStatutoryCsv($institutionId, 2026, 'all', $institutionName));
    $captureExport(static fn() => $service->exportStaffTaxCertificateCsv($institutionId, 2026, $staffId, $institutionName));
    $captureExport(static fn() => $service->exportBankLetterCsv($institutionId, $letterId, $institutionName));
    $captureExport(static fn() => $service->exportPfScheduleCsv($institutionId, $runId, $institutionName));
    $captureExport(static fn() => $service->exportLoanBalanceCsv($institutionId, $institutionName));
    payrollAuditExpect(true, 'Sensitive payroll exports completed with audit evidence.');

    $stmt = $conn->prepare("SELECT action_code, actor_user_id, retention_class, changes_json, metadata_json
        FROM audit_events WHERE institution_id = ? AND module = 'payroll' ORDER BY id");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $actionCodes = array_column($events, 'action_code');
    foreach ([
        'PAYROLL_SETTINGS_UPDATED',
        'PAYROLL_POLICY_UPDATED',
        'PAYROLL_TAX_POLICY_UPDATED',
        'PAYROLL_EOBI_POLICY_CREATED',
        'PAYROLL_SESSI_POLICY_CREATED',
        'PAYROLL_TAX_SLAB_CREATED',
        'PAYROLL_PF_POLICY_CREATED',
        'SALARY_STRUCTURE_CREATED',
        'STAFF_LOAN_CREATED',
        'STAFF_LOAN_RECOVERY_RECORDED',
        'STAFF_LOAN_STATUS_UPDATED',
        'PAYROLL_RUN_CREATED',
        'PAYROLL_RUN_FINALIZED',
        'PAYROLL_BANK_LETTER_CREATED',
        'STAFF_EXPENSE_ADVANCE_CREATED',
        'STAFF_EXPENSE_ADVANCE_SETTLED',
        'PAYROLL_REPORT_EXPORTED',
        'PAYROLL_STATUTORY_REPORT_EXPORTED',
        'STAFF_TAX_CERTIFICATE_EXPORTED',
        'PAYROLL_BANK_LETTER_EXPORTED',
        'PAYROLL_PF_SCHEDULE_EXPORTED',
        'STAFF_LOAN_BALANCES_EXPORTED',
    ] as $expectedCode) {
        payrollAuditExpect(in_array($expectedCode, $actionCodes, true), "Canonical payroll audit contains {$expectedCode}.");
    }
    payrollAuditExpect(count(array_filter($events, static fn(array $event): bool =>
        (int)$event['actor_user_id'] === $userId && $event['retention_class'] === 'critical'
    )) === count($events), 'Every event retained the human actor and critical retention class.');
    payrollAuditExpect(!str_contains(json_encode($events), $bankName), 'Audit evidence does not expose the configured bank name.');
} finally {
    if ($institutionId > 0) {
        foreach (['audit_events', 'payroll_bank_letters', 'staff_expense_advances', 'staff_loan_recoveries', 'staff_loan_accounts', 'staff_payroll_items', 'staff_payroll_runs', 'staff_salary_structures', 'payroll_pf_policies', 'payroll_tax_slabs', 'payroll_sessi_policies', 'payroll_eobi_slabs', 'payroll_settings'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
    }
    if ($userId > 0) $conn->query('DELETE FROM users WHERE id = ' . $userId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}

echo "Payroll audit tests completed.\n";
