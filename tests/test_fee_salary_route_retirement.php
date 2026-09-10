<?php
/**
 * Test: Fee & Expenses Salary Route Retirement Verification
 *
 * Verifies that:
 * 1. student_management/fees.php does not contain salary POST action handlers (record_salary, void_salary, get_staff_base_salary).
 * 2. student_management/fees.php does not include tab_payroll.php.
 * 3. FeeService::getDashboardData() does not query staff_payroll.
 * 4. Posting salary actions (record_salary, void_salary, get_staff_base_salary) to fees.php returns 'Invalid action' error.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';

function fs_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] " . $message . PHP_EOL);
        throw new RuntimeException($message);
    }
}

echo "=== Running Fee Salary Route Retirement Test ===\n";

try {
    // 1. Static AST/Content Guards on fees.php
    echo "[Check 1] Inspecting fees.php for retired salary actions...\n";
    $feesContent = file_get_contents(__DIR__ . '/../student_management/fees.php');
    fs_assert($feesContent !== false, "Unable to read fees.php");
    fs_assert(!str_contains($feesContent, "case 'record_salary':"), "fees.php still handles 'record_salary' action.");
    fs_assert(!str_contains($feesContent, "case 'void_salary':"), "fees.php still handles 'void_salary' action.");
    fs_assert(!str_contains($feesContent, "case 'get_staff_base_salary':"), "fees.php still handles 'get_staff_base_salary' action.");
    fs_assert(!str_contains($feesContent, "tab_payroll.php"), "fees.php still includes tab_payroll.php.");
    fs_assert(!str_contains($feesContent, 'data-bs-target="#salary"'), "fees.php still contains #salary tab trigger.");

    // 2. Static Guards on FeeService::getDashboardData() and getDashboardMetrics()
    echo "[Check 2] Inspecting FeeService.php dashboard queries...\n";
    $feeServiceContent = file_get_contents(__DIR__ . '/../includes/FeeService.php');
    fs_assert($feeServiceContent !== false, "Unable to read FeeService.php");

    // Ensure getDashboardData does not query staff_payroll
    $dashboardDataPos = strpos($feeServiceContent, 'function getDashboardData');
    fs_assert($dashboardDataPos !== false, "getDashboardData method not found in FeeService.php");
    $dashboardDataEnd = strpos($feeServiceContent, 'function getPaymentReport', $dashboardDataPos);
    if ($dashboardDataEnd === false) {
        $dashboardDataEnd = $dashboardDataPos + 5000;
    }
    $dashboardCode = substr($feeServiceContent, $dashboardDataPos, $dashboardDataEnd - $dashboardDataPos);
    fs_assert(!preg_match('/\bFROM\s+staff_payroll\b/i', $dashboardCode), "getDashboardData() still queries staff_payroll table.");

    // Ensure getDashboardMetrics does not query legacy staff_payroll table
    $dashboardMetricsPos = strpos($feeServiceContent, 'function getDashboardMetrics');
    fs_assert($dashboardMetricsPos !== false, "getDashboardMetrics method not found in FeeService.php");
    $dashboardMetricsEnd = strpos($feeServiceContent, 'function getFeeStructures', $dashboardMetricsPos);
    if ($dashboardMetricsEnd === false) {
        $dashboardMetricsEnd = $dashboardMetricsPos + 3000;
    }
    $dashboardMetricsCode = substr($feeServiceContent, $dashboardMetricsPos, $dashboardMetricsEnd - $dashboardMetricsPos);
    fs_assert(!preg_match('/\bFROM\s+staff_payroll\b/i', $dashboardMetricsCode), "getDashboardMetrics() still queries legacy staff_payroll table.");
    fs_assert(str_contains($dashboardMetricsCode, 'staff_payroll_items'), "getDashboardMetrics() should query staff_payroll_items.");
    fs_assert(str_contains($dashboardMetricsCode, 'staff_payroll_runs'), "getDashboardMetrics() should join staff_payroll_runs.");

    // 3. Functional Controller Simulation: Verify fees.php rejects salary POST actions
    echo "[Check 3] Functional verification: fees.php rejects salary POST actions with 'Invalid action'...\n";

    // Setup temporary test institution & user
    $suffix = strtoupper(bin2hex(random_bytes(3)));
    $prefix = "DEV_TEST_FEE_SAL_{$suffix}_";
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03001234567', 'approved', 'Test Road')");
    $instName = $prefix . 'College';
    $instEmail = strtolower($prefix) . 'admin@scholaraims.test';
    $stmt->bind_param('ss', $instName, $instEmail);
    $stmt->execute();
    $tenantId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, 'hash', 'admin')");
    $uName = $prefix . 'Admin';
    $stmt->bind_param('iss', $tenantId, $uName, $instEmail);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $phpExe = PHP_BINARY ?: 'c:\\xampp\\php\\php.exe';

    foreach (['record_salary', 'void_salary', 'get_staff_base_salary'] as $retiredAction) {
        $cmd = [
            $phpExe,
            '-r',
            '
            ini_set("display_errors", "0");
            error_reporting(0);
            $_SERVER["REQUEST_METHOD"] = "POST";
            $_SERVER["PHP_SELF"] = "/scholaraims/student_management/license_status.php";
            $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
            $_SERVER["HTTP_X_REQUESTED_WITH"] = "xmlhttprequest";
            $_POST["action"] = "' . $retiredAction . '";
            $_POST["csrf_token"] = "testcsrftoken123";
            $_POST["user_id"] = ' . $userId . ';
            $_POST["net_salary"] = 50000;
            $_POST["month"] = 9;
            $_POST["year"] = 2026;
            $_POST["id"] = 999;
            $_POST["remarks"] = "Should be rejected";

            chdir("' . addslashes(realpath(__DIR__ . '/../student_management')) . '");
            require_once "../includes/session_config.php";
            $_SERVER["PHP_SELF"] = "/scholaraims/student_management/fees.php";
            $_SESSION["user_id"] = ' . $userId . ';
            $_SESSION["email"] = "' . $instEmail . '";
            $_SESSION["role"] = "admin";
            $_SESSION["institution_id"] = ' . $tenantId . ';
            $_SESSION["csrf_token"] = "testcsrftoken123";

            include "fees.php";
            '
        ];

        $process = proc_open($cmd, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ], $pipes);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $json = json_decode(trim($stdout), true);
        fs_assert(is_array($json), "fees.php did not return valid JSON for action '{$retiredAction}'. Output: {$stdout}");
        fs_assert(($json['status'] ?? '') === 'error', "fees.php did not return error status for retired action '{$retiredAction}'.");
        fs_assert(($json['message'] ?? '') === 'Invalid action', "fees.php expected 'Invalid action' for '{$retiredAction}', got: " . ($json['message'] ?? ''));
        echo "  [PASS] Action '{$retiredAction}' safely rejected with 'Invalid action'.\n";
    }

    // 4. Functional Verification: FeeService::getDashboardMetrics() reads authoritative modern payroll only
    echo "[Check 4] Verifying FeeService::getDashboardMetrics() ignores legacy staff_payroll and draft runs...\n";
    require_once __DIR__ . '/../includes/FeeService.php';
    $feeService = new FeeService($conn, $tenantId);

    // 4a. Legacy staff_payroll row (should be completely ignored)
    $stmt = $conn->prepare("INSERT INTO staff_payroll (institution_id, user_id, month, year, base_salary, allowances, deductions, net_salary, status, payment_date, remarks) VALUES (?, ?, 9, 2026, 99999.00, 0.00, 0.00, 99999.00, 'paid', '2026-09-01', 'Legacy row')");
    $stmt->bind_param('ii', $tenantId, $userId);
    $stmt->execute();
    $stmt->close();

    // 4b. Modern draft payroll run (should be excluded)
    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, status, created_by) VALUES (?, 'September', 2026, 9, '2026-09-01', 1, 10000.00, 0.00, 10000.00, 'draft', ?)");
    $stmt->bind_param('ii', $tenantId, $userId);
    $stmt->execute();
    $draftRunId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, net_salary) VALUES (?, ?, ?, 'Test Staff Draft', 10000.00)");
    $stmt->bind_param('iii', $tenantId, $draftRunId, $userId);
    $stmt->execute();
    $stmt->close();

    // 4c. Modern finalized payroll run (must be included)
    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, status, created_by) VALUES (?, 'October', 2026, 10, '2026-10-01', 1, 25000.00, 0.00, 25000.00, 'finalized', ?)");
    $stmt->bind_param('ii', $tenantId, $userId);
    $stmt->execute();
    $finalizedRunId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, net_salary) VALUES (?, ?, ?, 'Test Staff Finalized', 25000.00)");
    $stmt->bind_param('iii', $tenantId, $finalizedRunId, $userId);
    $stmt->execute();
    $stmt->close();

    $metrics = $feeService->getDashboardMetrics();
    fs_assert(isset($metrics['total_payroll']), "getDashboardMetrics() did not return total_payroll key.");
    fs_assert(abs((float)$metrics['total_payroll'] - 25000.00) < 0.01, "getDashboardMetrics() total_payroll ({$metrics['total_payroll']}) did not match expected finalized total 25000.00.");
    echo "  [PASS] FeeService::getDashboardMetrics() correctly calculated total_payroll = 25000.00 from finalized run (ignored 99999.00 legacy and 10000.00 draft).\n";

    // 4d. Cross-tenant isolation check
    $foreignTenantId = null;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03007654321', 'approved', 'Foreign Road')");
    $foreignName = $prefix . 'Foreign';
    $foreignEmail = strtolower($prefix) . 'foreign@scholaraims.test';
    $stmt->bind_param('ss', $foreignName, $foreignEmail);
    $stmt->execute();
    $foreignTenantId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, status, created_by) VALUES (?, 'November', 2026, 11, '2026-11-01', 1, 50000.00, 0.00, 50000.00, 'finalized', 1)");
    $stmt->bind_param('i', $foreignTenantId);
    $stmt->execute();
    $foreignRunId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, net_salary) VALUES (?, ?, 1, 'Foreign Staff', 50000.00)");
    $stmt->bind_param('ii', $foreignTenantId, $foreignRunId);
    $stmt->execute();
    $stmt->close();

    $metricsTenantA = $feeService->getDashboardMetrics();
    fs_assert(abs((float)$metricsTenantA['total_payroll'] - 25000.00) < 0.01, "getDashboardMetrics() leaked foreign tenant payroll into tenant A metrics.");
    echo "  [PASS] Multi-tenant isolation verified: foreign tenant's 50000.00 payroll run did not leak into tenant A.\n";

    echo "\n>>> ALL FEE SALARY ROUTE RETIREMENT CHECKS PASSED! <<<\n";

} finally {
    if (!empty($tenantId)) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = {$tenantId}");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = {$tenantId}");
        $conn->query("DELETE FROM staff_payroll WHERE institution_id = {$tenantId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantId}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantId}");
    }
    if (!empty($foreignTenantId)) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = {$foreignTenantId}");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = {$foreignTenantId}");
        $conn->query("DELETE FROM institutions WHERE id = {$foreignTenantId}");
    }
}
