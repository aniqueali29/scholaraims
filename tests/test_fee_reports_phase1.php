<?php
/**
 * ScholarAIMS - Phase 1 Finance Reports & Analytics Test Suite
 * Validates:
 * 1. Collection totals are filtered strictly by payment_date
 * 2. Outstanding totals are not incorrectly limited by invoice creation date
 * 3. Defaulter rows are institution-scoped and session-scoped
 * 4. Payment method breakdown totals match payment records
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_FR1_{$suffix}_";
$institutionIds = [];
$sessionIds = [];
$studentIds = [];
$invoiceIds = [];
$exitCode = 0;

$passCount = 0;
$failCount = 0;

function recordPass(string $desc): void {
    global $passCount;
    $passCount++;
    echo "  [PASS] {$desc}\n";
}

function recordFail(string $desc, string $error): void {
    global $failCount, $exitCode;
    $failCount++;
    $exitCode = 1;
    echo "  [FAIL] {$desc} - {$error}\n";
}

echo "=== Running ScholarAIMS Fee Reports Phase 1 Focused Test Suite ===\n";

try {
    // 1. Setup Tenant 1 and Tenant 2
    foreach ([1, 2] as $tIndex) {
        $instName = "{$prefix}Tenant_{$tIndex}";
        $instEmail = strtolower($prefix) . "tenant{$tIndex}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $instId = (int)$stmt->insert_id;
        $institutionIds[] = $instId;
        $stmt->close();

        $sessName = "{$prefix}Session_{$tIndex}";
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param('iss', $instId, $sessName, $sessName);
        $stmt->execute();
        $sessId = (int)$stmt->insert_id;
        $sessionIds[] = $sessId;
        $stmt->close();

        // Update institution active_session_id
        $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $stmt->bind_param('ii', $sessId, $instId);
        $stmt->execute();
        $stmt->close();
    }

    $inst1 = $institutionIds[0];
    $sess1 = $sessionIds[0];
    $inst2 = $institutionIds[1];
    $sess2 = $sessionIds[1];

    $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, ?, ?, 1)');
    foreach ([
        [$inst1, 'Class 10-A', 1, 1],
        [$inst1, 'Class 10-B', 2, 2],
        [$inst2, 'Foreign Class', 1, 1],
    ] as [$classInstId, $className, $yearNo, $sequenceNo]) {
        $classStmt->bind_param('isii', $classInstId, $className, $yearNo, $sequenceNo);
        $classStmt->execute();
    }
    $classStmt->close();

    // Create 2 students for Tenant 1
    $s1Name = "{$prefix}Student_Alpha";
    $s1Roll = "R1-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, 'Class 10-A', 'A', 'active')");
    $stmt->bind_param('iiss', $inst1, $sess1, $s1Roll, $s1Name);
    $stmt->execute();
    $student1 = (int)$stmt->insert_id;
    $studentIds[] = $student1;
    $stmt->close();

    $s2Name = "{$prefix}Student_Beta";
    $s2Roll = "R2-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, 'Class 10-B', 'B', 'active')");
    $stmt->bind_param('iiss', $inst1, $sess1, $s2Roll, $s2Name);
    $stmt->execute();
    $student2 = (int)$stmt->insert_id;
    $studentIds[] = $student2;
    $stmt->close();

    // Create 1 student for Tenant 2
    $s3Name = "{$prefix}Student_Gamma_Foreign";
    $s3Roll = "R3-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, 'Foreign Class', 'X', 'active')");
    $stmt->bind_param('iiss', $inst2, $sess2, $s3Roll, $s3Name);
    $stmt->execute();
    $student3 = (int)$stmt->insert_id;
    $studentIds[] = $student3;
    $stmt->close();

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $sixtyDaysAgo = date('Y-m-d', strtotime('-60 days'));
    $ninetyDaysAgo = date('Y-m-d', strtotime('-90 days'));
    $thirtyDaysAgo = date('Y-m-d', strtotime('-30 days'));

    // Tenant 1 Invoice A: Old invoice (created 60 days ago), total 5000.00, paid 2000.00, due 30 days ago (defaulter)
    $invATitle = "{$prefix}Tuition_Fee_Invoice_A";
    $invAConsumer = "CN-A-{$suffix}";
    $invAToken = hash('sha256', $invATitle);
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 5000.00, 2000.00, 0.00, 'partial', ?, ?, ?)");
    $invACreated = $sixtyDaysAgo . ' 09:00:00';
    $stmt->bind_param('iiisssss', $inst1, $sess1, $student1, $invATitle, $thirtyDaysAgo, $invAConsumer, $invAToken, $invACreated);
    $stmt->execute();
    $invA = (int)$stmt->insert_id;
    $invoiceIds[] = $invA;
    $stmt->close();

    // Tenant 1 Invoice B: Recent invoice (created today), total 10000.00, paid 10000.00, due today
    $invBTitle = "{$prefix}Lab_Fee_Invoice_B";
    $invBConsumer = "CN-B-{$suffix}";
    $invBToken = hash('sha256', $invBTitle);
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 10000.00, 10000.00, 0.00, 'paid', ?, ?, ?)");
    $invBCreated = $today . ' 09:00:00';
    $stmt->bind_param('iiisssss', $inst1, $sess1, $student2, $invBTitle, $today, $invBConsumer, $invBToken, $invBCreated);
    $stmt->execute();
    $invB = (int)$stmt->insert_id;
    $invoiceIds[] = $invB;
    $stmt->close();

    // Tenant 1 Invoice C: Old invoice (created 90 days ago), total 7000.00, paid 0.00, discount 1000.00, due 60 days ago (defaulter)
    $invCTitle = "{$prefix}Tuition_Fee_Invoice_C";
    $invCConsumer = "CN-C-{$suffix}";
    $invCToken = hash('sha256', $invCTitle);
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 7000.00, 0.00, 1000.00, 'unpaid', ?, ?, ?)");
    $invCCreated = $ninetyDaysAgo . ' 09:00:00';
    $stmt->bind_param('iiisssss', $inst1, $sess1, $student1, $invCTitle, $sixtyDaysAgo, $invCConsumer, $invCToken, $invCCreated);
    $stmt->execute();
    $invC = (int)$stmt->insert_id;
    $invoiceIds[] = $invC;
    $stmt->close();

    // Tenant 2 Foreign Invoice D: created 10 days ago, total 99999.00, unpaid
    $invDTitle = "{$prefix}Foreign_Invoice_D";
    $invDConsumer = "CN-D-{$suffix}";
    $invDToken = hash('sha256', $invDTitle);
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 99999.00, 0.00, 0.00, 'unpaid', ?, ?, ?)");
    $stmt->bind_param('iiisssss', $inst2, $sess2, $student3, $invDTitle, $yesterday, $invDConsumer, $invDToken, $today);
    $stmt->execute();
    $invD = (int)$stmt->insert_id;
    $invoiceIds[] = $invD;
    $stmt->close();

    // Payments for Tenant 1:
    // Pay 1: on Invoice A, 2000.00, method 'cash', payment_date = Today
    $ref1 = "PAY-1-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 2000.00, 'cash', ?, ?, 'captured', ?)");
    $todayTs = $today . ' 10:00:00';
    $stmt->bind_param('iiiisss', $inst1, $sess1, $invA, $student1, $ref1, $today, $todayTs);
    $stmt->execute();
    $stmt->close();

    // Pay 2: on Invoice B, 6000.00, method 'bank_transfer', payment_date = Today
    $ref2 = "PAY-2-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 6000.00, 'bank_transfer', ?, ?, 'captured', ?)");
    $stmt->bind_param('iiiisss', $inst1, $sess1, $invB, $student2, $ref2, $today, $todayTs);
    $stmt->execute();
    $stmt->close();

    // Pay 3: on Invoice B, 4000.00, method 'cash', payment_date = Yesterday (outside Today range)
    $ref3 = "PAY-3-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 4000.00, 'cash', ?, ?, 'captured', ?)");
    $yesterdayTs = $yesterday . ' 10:00:00';
    $stmt->bind_param('iiiisss', $inst1, $sess1, $invB, $student2, $ref3, $yesterday, $yesterdayTs);
    $stmt->execute();
    $stmt->close();

    // Payment for Tenant 2 (foreign payment): 99999.00 on Today
    $ref4 = "PAY-4-FOREIGN-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 99999.00, 'cash', ?, ?, 'captured', ?)");
    $stmt->bind_param('iiiisss', $inst2, $sess2, $invD, $student3, $ref4, $today, $todayTs);
    $stmt->execute();
    $stmt->close();

    // Voided payment for Tenant 1 on Today: 5555.00 (must NOT be counted)
    $refVoid = "PAY-VOID-{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 5555.00, 'cash', ?, ?, 'voided', ?)");
    $stmt->bind_param('iiiisss', $inst1, $sess1, $invA, $student1, $refVoid, $today, $todayTs);
    $stmt->execute();
    $stmt->close();

    echo "\n--- Test 1: Collection totals are filtered strictly by payment_date ---\n";
    // Query Tenant 1 for custom range: Today to Today
    $reportToday = FeeService::getPaymentReport($conn, $inst1, $sess1, 'custom', $today, $today, new DateTimeZone('UTC'));

    // Expected: Pay 1 (2000 cash) + Pay 2 (6000 bank_transfer) = 8000.00
    // Pay 3 (4000) was paid yesterday -> excluded
    // Pay 4 (99999) was Tenant 2 -> excluded
    // Voided payment (5555) -> excluded
    if (abs($reportToday['total_collected'] - 8000.00) < 0.01) {
        recordPass("Today's collected total matches 8000.00 (excludes yesterday, foreign, and voided payments)");
    } else {
        recordFail("Today's collected total filter", "Expected 8000.00, got {$reportToday['total_collected']}");
    }

    if (count($reportToday['payments']) === 2) {
        recordPass("Detailed collection records count is 2 (strictly matches today's captured payments)");
    } else {
        recordFail("Detailed collection records count", "Expected 2 payments, got " . count($reportToday['payments']));
    }

    echo "\n--- Test 2: Outstanding totals are not incorrectly limited by invoice creation date ---\n";
    // Old buggy behavior: total_pending was bounded by DATE(created_at) BETWEEN today AND today.
    // Invoices A and C were created 60 and 90 days ago, so old code would have returned 0.00 outstanding!
    // Correct behavior: Outstanding reflects open balances across the active session regardless of date range.
    // Invoice A balance: 5000.00 - 2000.00 = 3000.00
    // Invoice C balance: 7000.00 - 0.00 = 7000.00; discount_amount is audit metadata because total_amount is already net/payable.
    // Total expected outstanding: 10000.00
    if (abs($reportToday['total_outstanding'] - 10000.00) < 0.01) {
        recordPass("Outstanding balance is 10000.00 across historical invoices (not limited by today's date filter)");
    } else {
        recordFail("Outstanding balance calculation", "Expected 10000.00, got {$reportToday['total_outstanding']}");
    }

    if (abs($reportToday['total_pending'] - 10000.00) < 0.01) {
        recordPass("Backwards-compatible total_pending key also returns 10000.00");
    } else {
        recordFail("Backwards-compatible total_pending key", "Expected 10000.00, got {$reportToday['total_pending']}");
    }

    echo "\n--- Test 3: Defaulter rows are institution-scoped and session-scoped ---\n";
    $defaulters = $reportToday['defaulters'];
    // In Tenant 1, Invoices A and C are open and past their due dates
    $defaulterInvoiceIds = array_column($defaulters, 'invoice_id');

    if (in_array($invA, $defaulterInvoiceIds, true) && in_array($invC, $defaulterInvoiceIds, true)) {
        recordPass("Defaulters list contains Tenant 1 open overdue invoices (Invoice A and Invoice C)");
    } else {
        recordFail("Defaulter list membership", "Missing Invoice A or C from defaulters list");
    }

    // Tenant 2's Invoice D must NOT be present
    if (!in_array($invD, $defaulterInvoiceIds, true)) {
        recordPass("Multi-tenant isolation verified: Tenant 2's invoice D is NOT present in Tenant 1's defaulters");
    } else {
        recordFail("Multi-tenant isolation breach", "Tenant 2's invoice D was leaked into Tenant 1");
    }

    // Check overdue days and challan_no presence
    $invARow = null;
    $allDefaultersHaveChallan = true;
    foreach ($defaulters as $d) {
        if ($d['invoice_id'] === $invA) $invARow = $d;
        if (empty($d['challan_no'])) $allDefaultersHaveChallan = false;
    }
    if ($invARow && $invARow['days_overdue'] >= 29 && $invARow['balance'] == 3000.00) {
        recordPass("Invoice A overdue days ({$invARow['days_overdue']}d) and balance (3000.00) calculated accurately");
    } else {
        recordFail("Invoice A overdue calculation", "Unexpected row data: " . json_encode($invARow));
    }

    if ($allDefaultersHaveChallan) {
        recordPass("All defaulter records populate non-empty challan_no (no undefined index warnings)");
    } else {
        recordFail("Defaulter challan_no population", "One or more defaulter records had empty challan_no");
    }

    echo "\n--- Test 4: Payment method breakdown totals match payment records ---\n";
    $methods = $reportToday['payment_methods'];
    $methodTotals = [];
    $totalFromMethods = 0.0;
    foreach ($methods as $m) {
        $methodTotals[$m['method']] = $m['total'];
        $totalFromMethods += $m['total'];
    }

    if (abs(($methodTotals['cash'] ?? 0) - 2000.00) < 0.01) {
        recordPass("Payment method 'cash' total is exactly 2000.00");
    } else {
        recordFail("Cash method total", "Expected 2000.00, got " . ($methodTotals['cash'] ?? 'missing'));
    }

    if (abs(($methodTotals['bank_transfer'] ?? 0) - 6000.00) < 0.01) {
        recordPass("Payment method 'bank_transfer' total is exactly 6000.00");
    } else {
        recordFail("Bank transfer method total", "Expected 6000.00, got " . ($methodTotals['bank_transfer'] ?? 'missing'));
    }

    if (abs($totalFromMethods - $reportToday['total_collected']) < 0.01) {
        recordPass("Sum of payment method breakdown (8000.00) reconciles exactly with total_collected");
    } else {
        recordFail("Method reconciliation", "Method sum {$totalFromMethods} != total_collected {$reportToday['total_collected']}");
    }

    echo "\n--- Test 5: Fee Head / Invoice Title Breakdown & Collection Details ---\n";
    $titles = $reportToday['invoice_titles'];
    $titleKeys = array_column($titles, 'title');
    if (in_array($invBTitle, $titleKeys, true)) {
        recordPass("Invoice titles breakdown cleanly aggregates invoices generated in period");
    } else {
        recordFail("Invoice title breakdown", "Period invoice B title missing from titles breakdown");
    }

    // Check payment_date display vs created_at in detailed collection records
    $firstPayment = $reportToday['payments'][0] ?? [];
    if (!empty($firstPayment['payment_date']) && $firstPayment['payment_date'] === $today) {
        recordPass("Detailed collection record uses actual payment_date ({$firstPayment['payment_date']}) rather than created_at timestamp");
    } else {
        recordFail("Payment date selection", "Expected payment_date {$today}, got " . ($firstPayment['payment_date'] ?? 'empty'));
    }

    // Check Net Billed Collection Rate
    // Tenant 1 today: total_billed = 10000.00 (Invoice B), discount = 0.00, collected = 8000.00 -> 80.0%
    if (abs($reportToday['collection_rate'] - 80.0) < 0.1) {
        recordPass("Collection rate ({$reportToday['collection_rate']}%) correctly computed against net billed");
    } else {
        recordFail("Collection rate formula", "Expected 80.0%, got {$reportToday['collection_rate']}%");
    }

} catch (Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $exitCode = 1;
} finally {
    // Teardown
    foreach ($institutionIds as $instId) {
        foreach (['fee_payments', 'fee_invoices', 'students', 'academic_sessions', 'academic_classes'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $instId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare("DELETE FROM institutions WHERE id = ?");
        $stmt->bind_param('i', $instId);
        $stmt->execute();
        $stmt->close();
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($exitCode);
