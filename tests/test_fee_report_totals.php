<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function report_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$academicClassIds = [];
$studentIds = [];
$invoiceIds = [];
$exitCode = 0;

try {
    foreach ([1, 2] as $tenant) {
        $name = "E2E_TEST_Fee_Report_{$tenant}_{$suffix}";
        $email = strtolower($name) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        report_assert($stmt->execute(), 'Could not create report institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $sessionName = "E2E_TEST_Report_Session_{$tenant}_{$suffix}";
        $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
        $stmt->bind_param('iss', $institutionIds[$tenant - 1], $sessionName, $sessionName);
        report_assert($stmt->execute(), 'Could not create report session.');
        $sessionIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $className = 'E2E Report';
        $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
        $stmt->bind_param('is', $institutionIds[$tenant - 1], $className);
        report_assert($stmt->execute(), 'Could not create report academic class: ' . $stmt->error);
        $academicClassIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $roll = "RPT-{$tenant}-{$suffix}";
        $studentName = "E2E_TEST_Report_Student_{$tenant}_{$suffix}";
        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, ?, ?, ?, 'E2E Report', 'active')");
        $stmt->bind_param('iiss', $institutionIds[$tenant - 1], $sessionIds[$tenant - 1], $roll, $studentName);
        report_assert($stmt->execute(), 'Could not create report student: ' . $stmt->error);
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $today = date('Y-m-d');
    $createdAt = $today . ' 10:00:00';
    $invoiceData = [
        ['Partial', 1000000.00, 400000.00, 100000.00, 'partial'],
        ['Paid', 2000000.00, 2000000.00, 0.00, 'paid'],
        ['Unpaid', 3000000.00, 0.00, 250000.00, 'unpaid'],
    ];
    foreach ($invoiceData as $index => [$label, $total, $paid, $discount, $status]) {
        $title = "E2E_TEST_Report_{$label}_{$suffix}";
        $consumer = "RPT-{$suffix}-{$index}";
        $token = hash('sha256', $title);
        $stmt = $conn->prepare('INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iiissdddssss', $institutionIds[0], $sessionIds[0], $studentIds[0], $title, $today, $total, $paid, $discount, $status, $consumer, $token, $createdAt);
        report_assert($stmt->execute(), 'Could not create report invoice.');
        $invoiceIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ([[$invoiceIds[0], 400000.00, 'captured'], [$invoiceIds[1], 2000000.00, 'captured'], [$invoiceIds[0], 999999.00, 'voided']] as [$invoiceId, $amount, $status]) {
        $ref = "E2E_TEST_RPT_{$status}_{$invoiceId}_{$suffix}";
        $stmt = $conn->prepare('INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, ?, \'cash\', ?, ?, ?, ?)');
        $stmt->bind_param('iiiidssss', $institutionIds[0], $sessionIds[0], $invoiceId, $studentIds[0], $amount, $ref, $today, $status, $createdAt);
        report_assert($stmt->execute(), 'Could not create report payment.');
        $stmt->close();
    }

    $foreignTitle = "E2E_TEST_Report_Foreign_{$suffix}";
    $foreignToken = hash('sha256', $foreignTitle);
    $stmt = $conn->prepare('INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 888888, 888888, \'paid\', ?, ?, ?)');
    $foreignConsumer = "FOREIGN-{$suffix}";
    $stmt->bind_param('iiisssss', $institutionIds[1], $sessionIds[1], $studentIds[1], $foreignTitle, $today, $foreignConsumer, $foreignToken, $createdAt);
    report_assert($stmt->execute(), 'Could not create foreign report invoice.');
    $foreignInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $foreignInvoiceId;
    $stmt->close();

    $foreignRef = "E2E_TEST_RPT_FOREIGN_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 888888, \'cash\', ?, ?, \'captured\', ?)');
    $stmt->bind_param('iiiisss', $institutionIds[1], $sessionIds[1], $foreignInvoiceId, $studentIds[1], $foreignRef, $today, $createdAt);
    report_assert($stmt->execute(), 'Could not create foreign report payment.');
    $stmt->close();

    $report = FeeService::getPaymentReport($conn, $institutionIds[0], $sessionIds[0], 'custom', $today, $today, new DateTimeZone('UTC'));
    report_assert(abs($report['total_collected'] - 2400000.00) < 0.01, 'Collected total included voided or foreign payments.');
    report_assert(abs($report['total_discount'] - 350000.00) < 0.01, 'Discount total did not match controlled invoices.');
    report_assert(abs($report['total_pending'] - 3600000.00) < 0.01, 'Pending total did not reconcile net invoice totals and payments.');
    report_assert(count($report['payments']) === 2, 'Detailed records included voided or foreign payments.');
    report_assert(abs(array_sum(array_column($report['payments'], 'amount')) - $report['total_collected']) < 0.01, 'Detailed payment total does not reconcile with collected KPI.');

    echo "Fee report total checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($institutionIds as $institutionId) {
        foreach (['fee_payments', 'fee_invoices', 'students', 'academic_sessions'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
