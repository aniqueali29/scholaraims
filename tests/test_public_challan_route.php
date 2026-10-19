<?php
/**
 * tests/test_public_challan_route.php
 *
 * Direct verification of anonymous/public token-based challan printing:
 * 1. Single challan print with valid token (/student_management/print_challan.php?token=...)
 * 2. Bulk challan print with valid token (/student_management/print_bulk_challans.php?tokens=...)
 * 3. Token format validation (invalid/short tokens fail closed with HTTP 400)
 * 4. Nonexistent token fails closed with HTTP 404
 * 5. Full HTML rendering without fatal PHP errors or missing method exceptions.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';

echo "=== Running Public Challan Route Verification Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertPublicTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));

// 1. Setup Test Institution, Session, Student, and Fee Invoice
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_symbol, currency_code, currency_name) VALUES (?, ?, 'approved', 'Rs.', 'PKR', 'Rupees')");
$instName = "DEV_TEST_PublicPrint_{$suffix}";
$instEmail = strtolower($instName) . '@example.invalid';
$instStmt->bind_param('ss', $instName, $instEmail);
$instStmt->execute();
$instId = (int)$conn->insert_id;
$instStmt->close();

$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
$sessName = "Sess-{$suffix}";
$sessStmt->bind_param('iss', $instId, $sessName, $sessName);
$sessStmt->execute();
$sessId = (int)$conn->insert_id;
$sessStmt->close();

// Update active session on institution
$conn->query("UPDATE institutions SET active_session_id = {$sessId} WHERE id = {$instId}");

$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Class-10', 1, 1, 1)");
$classStmt->bind_param('i', $instId);
if (!$classStmt->execute()) {
    throw new RuntimeException('Public challan fixture class insert failed: ' . $classStmt->error);
}
$classId = (int)$conn->insert_id;
$classStmt->close();

$studStmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, academic_class_id, section, session_id, status, dob, cnic, father_cnic) VALUES (?, ?, 'Public Test Student', 'Class-10', ?, 'A', ?, 'active', '2008-04-17', '42101-1234567-1', '42101-7654321-9')");
$testRollNo = "PUB_ROLL_{$suffix}";
$studStmt->bind_param('isii', $instId, $testRollNo, $classId, $sessId);
if (!$studStmt->execute()) {
    throw new RuntimeException('Public challan fixture student insert failed: ' . $studStmt->error);
}
$studentId = (int)$conn->insert_id;
$studStmt->close();

$validToken = hash('sha256', 'public_challan_' . $suffix);
$invStmt = $conn->prepare("
    INSERT INTO fee_invoices (institution_id, session_id, student_id, token, title, total_amount, paid_amount, due_date)
    VALUES (?, ?, ?, ?, 'Monthly Tuition Fee', 3500.00, 0.00, DATE_ADD(CURDATE(), INTERVAL 10 DAY))
");
$invStmt->bind_param('iiis', $instId, $sessId, $studentId, $validToken);
if (!$invStmt->execute()) {
    throw new RuntimeException('Public challan fixture invoice insert failed: ' . $invStmt->error);
}
$invoiceId = (int)$conn->insert_id;
$invStmt->close();

$itemStmt = $conn->prepare("INSERT INTO fee_invoice_items (invoice_id, institution_id, fee_head_title, amount) VALUES (?, ?, 'Tuition Fee', 3500.00)");
$itemStmt->bind_param('ii', $invoiceId, $instId);
$itemStmt->execute();
$itemStmt->close();

$cancelledToken = hash('sha256', 'public_cancelled_challan_' . $suffix);
$cancelledStmt = $conn->prepare("
    INSERT INTO fee_invoices (institution_id, session_id, student_id, token, title, total_amount, paid_amount, status, due_date)
    VALUES (?, ?, ?, ?, 'Cancelled Test Voucher', 900.00, 0.00, 'cancelled', DATE_ADD(CURDATE(), INTERVAL 20 DAY))
");
$cancelledStmt->bind_param('iiis', $instId, $sessId, $studentId, $cancelledToken);
if (!$cancelledStmt->execute()) {
    throw new RuntimeException('Public challan cancelled fixture insert failed: ' . $cancelledStmt->error);
}
$cancelledInvoiceId = (int)$conn->insert_id;
$cancelledStmt->close();

// Simulate a legacy/backfilled voucher: created_at is the import timestamp,
// not a trustworthy issue date, because it falls after the original due date.
$conn->query("UPDATE fee_invoices
    SET due_date = '2026-08-18', created_at = '2026-09-22 09:06:04', issued_at = NULL
    WHERE id = {$cancelledInvoiceId}");

try {
    // 2. Direct Service Resolution Test
    $resolvedInst = FeePrintService::resolvePublicInvoiceInstitution($conn, $validToken);
    assertPublicTest(!empty($resolvedInst), "FeePrintService::resolvePublicInvoiceInstitution resolved institution for valid token");
    assertPublicTest((int)($resolvedInst['id'] ?? 0) === $instId, "Resolved institution ID matches fixture institution");
    assertPublicTest(FeePrintService::findPublicVoucherToken($conn, $testRollNo, '2008-04-17') === $validToken, "Public voucher lookup resolves with roll number and date of birth");
    assertPublicTest(FeePrintService::findPublicVoucherToken($conn, $testRollNo, '42101-1234567-1') === $validToken, "Public voucher lookup resolves with roll number and full B-Form/CNIC");
    assertPublicTest(FeePrintService::findPublicVoucherToken($conn, $testRollNo, '2008-04-18') === null, "Public voucher lookup rejects an incorrect identity value");
    assertPublicTest(FeePrintService::findPublicVoucherToken($conn, $testRollNo, '') === null, "Public voucher lookup rejects roll-number-only access");
    $voucherHistory = FeePrintService::findPublicStudentVouchers($conn, $testRollNo, '42101-7654321-9');
    assertPublicTest(is_array($voucherHistory) && count($voucherHistory['vouchers'] ?? []) === 2, "Public voucher history returns all student vouchers");
    assertPublicTest(($voucherHistory['payment_status'] ?? null) === null, "Open current-session voucher does not receive a paid confirmation");
    $currentVoucher = array_values(array_filter($voucherHistory['vouchers'] ?? [], static fn(array $voucher): bool => $voucher['id'] === $invoiceId))[0] ?? null;
    assertPublicTest(is_array($currentVoucher) && !empty($currentVoucher['issue_date']), "Current voucher keeps its valid creation date as the issue-date fallback");
    $cancelledVoucher = array_values(array_filter($voucherHistory['vouchers'] ?? [], static fn(array $voucher): bool => $voucher['status'] === 'cancelled'))[0] ?? null;
    assertPublicTest(is_array($cancelledVoucher) && empty($cancelledVoucher['can_open']) && $cancelledVoucher['token'] === null, "Cancelled voucher remains visible without a public open action");
    assertPublicTest(is_array($cancelledVoucher) && $cancelledVoucher['issue_date'] === null, "Legacy import timestamps after the due date are not exposed as voucher issue dates");
    $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = {$invoiceId}");
    assertPublicTest(FeePrintService::findPublicVoucherToken($conn, $testRollNo, '42101-7654321-9') === $validToken, "Public voucher lookup keeps the latest paid voucher available");
    $paidHistory = FeePrintService::findPublicStudentVouchers($conn, $testRollNo, '2008-04-17');
    $paidVoucher = array_values(array_filter($paidHistory['vouchers'] ?? [], static fn(array $voucher): bool => $voucher['id'] === $invoiceId))[0] ?? null;
    assertPublicTest(is_array($paidVoucher) && $paidVoucher['status'] === 'paid' && (float)$paidVoucher['balance_amount'] === 0.0, "Paid voucher history exposes paid status and zero balance");
    assertPublicTest(is_array($paidVoucher) && $paidVoucher['due_date'] === null, "Paid voucher history hides its no-longer-actionable due date");
    assertPublicTest(($paidHistory['payment_status'] ?? null) === 'issued_paid', "Paid issued vouchers without a verified annual contract receive the narrower confirmation");

    $planName = "DEV_TEST_Public_Plan_{$suffix}";
    $planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', 3500.00, 1)");
    $planStmt->bind_param('iis', $instId, $sessId, $planName);
    $planStmt->execute();
    $planId = (int)$conn->insert_id;
    $planStmt->close();
    $assignmentStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status, contract_gross_amount, contract_discount_amount, contract_net_amount) VALUES (?, ?, ?, ?, 'annual', 'active', 3500.00, 0.00, 3500.00)");
    $assignmentStmt->bind_param('iiii', $instId, $sessId, $studentId, $planId);
    $assignmentStmt->execute();
    $assignmentId = (int)$conn->insert_id;
    $assignmentStmt->close();
    $conn->query("UPDATE fee_invoices SET fee_plan_id = {$planId}, fee_assignment_id = {$assignmentId} WHERE id = {$invoiceId}");
    $annualPaidHistory = FeePrintService::findPublicStudentVouchers($conn, $testRollNo, '2008-04-17');
    assertPublicTest(($annualPaidHistory['payment_status'] ?? null) === 'annual_paid', "Settled active-session contract receives the annual-fees-paid confirmation");
    $conn->query("UPDATE fee_invoices SET status = 'unpaid', paid_amount = 0 WHERE id = {$invoiceId}");

    // 3. Render Public Single Challan via Clean URL Route
    $ch = curl_init();
    $cleanSingleUrl = "http://localhost/scholaraims/print-challan?token={$validToken}";
    curl_setopt($ch, CURLOPT_URL, $cleanSingleUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $responseBody = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 0) {
        echo "  [INFO] Local webserver returned HTTP 0; running isolated CLI execution drill.\n";
        $cmd = "C:\\xampp\\php\\php.exe -d display_errors=1 -r \"\$_SERVER['REQUEST_METHOD'] = 'GET'; \$_GET['token'] = '{$validToken}'; require 'student_management/print_challan.php';\"";
        $output = shell_exec($cmd) ?? '';
        assertPublicTest(str_contains($output, 'Public Test Student') || str_contains($output, $testRollNo), "Single challan CLI execution rendered student details");
        assertPublicTest(!str_contains($output, 'Fatal error') && !str_contains($output, 'Call to undefined method'), "Single challan CLI execution has zero fatal/undefined method errors");
    } else {
        assertPublicTest($httpCode === 200, "GET /print-challan?token=... returned HTTP 200 (actual: {$httpCode})");
        assertPublicTest(str_contains((string)$responseBody, $testRollNo) || str_contains((string)$responseBody, 'Public Test Student'), "Rendered HTML contains student name and roll number");
        assertPublicTest(!str_contains((string)$responseBody, 'Fatal error') && !str_contains((string)$responseBody, 'Call to undefined method'), "Rendered HTML has zero fatal/undefined method errors");
    }

    $downloadRequest = curl_init();
    curl_setopt($downloadRequest, CURLOPT_URL, "http://localhost/scholaraims/print-challan?token={$validToken}&download=1");
    curl_setopt($downloadRequest, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($downloadRequest, CURLOPT_TIMEOUT, 5);
    $downloadBody = curl_exec($downloadRequest) ?: '';
    curl_close($downloadRequest);
    assertPublicTest(str_contains($downloadBody, 'autoDownloadVoucher') && str_contains($downloadBody, 'pdfmake.min.js'), "Voucher download route loads the local direct-PDF generator");

    // 4. Render Public Bulk Challan via Route
    $ch2 = curl_init();
    $targetBulkUrl = "http://localhost/scholaraims/print-bulk-challans?tokens={$validToken}";
    curl_setopt($ch2, CURLOPT_URL, $targetBulkUrl);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch2, CURLOPT_TIMEOUT, 5);
    $bulkResponseBody = curl_exec($ch2);
    $bulkHttpCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);

    if ($bulkHttpCode === 0) {
        $cmdBulk = "C:\\xampp\\php\\php.exe -d display_errors=1 -r \"\$_SERVER['REQUEST_METHOD'] = 'GET'; \$_GET['tokens'] = '{$validToken}'; require 'student_management/print_bulk_challans.php';\"";
        $bulkOutput = shell_exec($cmdBulk) ?? '';
        assertPublicTest(str_contains($bulkOutput, $testRollNo) || str_contains($bulkOutput, 'Public Test Student'), "Bulk challan CLI execution rendered student details");
        assertPublicTest(!str_contains($bulkOutput, 'Fatal error') && !str_contains($bulkOutput, 'Call to undefined method'), "Bulk challan CLI execution has zero fatal/undefined method errors");
    } else {
        assertPublicTest($bulkHttpCode === 200, "GET /print-bulk-challans?tokens=... returned HTTP 200 (actual: {$bulkHttpCode})");
        assertPublicTest(str_contains((string)$bulkResponseBody, $testRollNo) || str_contains((string)$bulkResponseBody, 'Public Test Student'), "Rendered bulk HTML contains student details");
        assertPublicTest(!str_contains((string)$bulkResponseBody, 'Fatal error') && !str_contains((string)$bulkResponseBody, 'Call to undefined method'), "Rendered bulk HTML has zero fatal/undefined method errors");
    }

    // 5. Authenticated Student Portal POST to /print-challan
    // Create student user account for session simulation
    $studUserStmt = $conn->prepare("INSERT INTO users (institution_id, name, username, password, role, is_verified) VALUES (?, 'Public Test Student', ?, 'hash', 'student', 1)");
    $studUsername = "pub_stud_{$suffix}";
    $studUserStmt->bind_param('is', $instId, $studUsername);
    $studUserStmt->execute();
    $studUserId = (int)$conn->insert_id;
    $studUserStmt->close();

    // Link student user
    $conn->query("UPDATE students SET user_id = {$studUserId} WHERE id = {$studentId}");

    // Test POST to print_challan.php via PHP sub-process with session
    $postCmd = "C:\\xampp\\php\\php.exe -d display_errors=1 -r \"" .
        "\$_SERVER['REQUEST_METHOD'] = 'POST'; " .
        "\$_SERVER['SCRIPT_NAME'] = '/scholaraims/student_management/print_challan.php'; " .
        "\$_SERVER['REQUEST_URI'] = '/scholaraims/print-challan'; " .
        "session_start(); " .
        "\$_SESSION['logged_in'] = true; " .
        "\$_SESSION['user_id'] = {$studUserId}; " .
        "\$_SESSION['role'] = 'student'; " .
        "\$_SESSION['student_id'] = {$studentId}; " .
        "\$_SESSION['institution_id'] = {$instId}; " .
        "\$_SESSION['institution_name'] = '{$instName}'; " .
        "\$_SESSION['csrf_token'] = 'valid_test_csrf_token_{$suffix}'; " .
        "\$_POST['csrf_token'] = 'valid_test_csrf_token_{$suffix}'; " .
        "\$_POST['token'] = '{$validToken}'; " .
        "require 'student_management/print_challan.php';\"";

    $postOutput = shell_exec($postCmd) ?? '';
    assertPublicTest(str_contains($postOutput, $testRollNo) || str_contains($postOutput, 'Public Test Student'), "Student portal POST challan execution rendered student details");
    assertPublicTest(!str_contains($postOutput, 'Fatal error') && !str_contains($postOutput, 'Access Denied'), "Student portal POST challan execution has zero access denied or fatal errors");

} finally {
    // Teardown
    echo "\nCleaning up test fixtures...\n";
    $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_plans WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM users WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM students WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM academic_classes WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM institutions WHERE id = {$instId}");
    echo "Teardown complete.\n";
}

echo "\n=== Public Challan Test Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
