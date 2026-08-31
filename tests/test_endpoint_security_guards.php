<?php

function endpoint_guard_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $performanceAjax = file_get_contents(__DIR__ . '/../student_management/performance_ajax.php');
    $payrollExport = file_get_contents(__DIR__ . '/../student_management/export_payroll.php');

    endpoint_guard_assert($performanceAjax !== false && str_contains($performanceAjax, '$stateChangingActions = [\'save_risk_settings\', \'reset_risk_settings\'];'), 'Performance state-changing actions are not explicitly listed.');
    endpoint_guard_assert(str_contains($performanceAjax, 'empty($_SESSION[\'csrf_token\']) || empty($csrf)'), 'Performance state-changing actions do not require a CSRF token.');
    endpoint_guard_assert($payrollExport !== false && str_contains($payrollExport, 'requireInstitutionApproval($conn)'), 'Payroll export does not resolve an approved institution.');
    endpoint_guard_assert(!str_contains($payrollExport, '$_SESSION[\'institution_id\'] ?? 1'), 'Payroll export still has a default institution fallback.');

    echo "Endpoint security guard checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    exit(1);
}
