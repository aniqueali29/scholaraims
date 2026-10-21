<?php

require_once __DIR__ . '/../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';
    $stmt = $conn->prepare('DELETE e FROM finance_follow_up_events e JOIN finance_follow_up_cases c ON c.id = e.case_id WHERE c.institution_id = ? AND c.student_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE FROM finance_follow_up_cases WHERE institution_id = ? AND student_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE fp FROM fee_payments fp JOIN fee_invoices fi ON fi.id = fp.invoice_id WHERE fi.institution_id = ? AND fi.title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE FROM fee_invoices WHERE institution_id = ? AND title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
}

function findUnusedReportDate(mysqli $conn, int $institutionId, array $excluded = []): string {
    $stmt = $conn->prepare("SELECT
        (SELECT COUNT(*) FROM fee_payments WHERE institution_id = ? AND DATE(created_at) = ?) +
        (SELECT COUNT(*) FROM fee_invoices WHERE institution_id = ? AND DATE(created_at) = ?) AS total");
    for ($offset = 0; $offset < 366; $offset++) {
        $candidate = date('Y-m-d', strtotime('2001-01-01 +' . $offset . ' days'));
        if (in_array($candidate, $excluded, true)) continue;
        $stmt->bind_param('isis', $institutionId, $candidate, $institutionId, $candidate);
        $stmt->execute();
        if ((int)$stmt->get_result()->fetch_assoc()['total'] === 0) {
            $stmt->close();
            return $candidate;
        }
    }
    $stmt->close();
    fail('Could not find an unused report date for isolated fixtures.');
}

$action = $argv[1] ?? '';
$email = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true) || $email === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_fee_report_fixtures.php setup|cleanup ACCOUNTANT_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account) fail('Configured E2E accountant was not found.');
$institutionId = (int)$account['institution_id'];
$sessionId = (int)($account['active_session_id'] ?? 0);
if ($sessionId < 1) {
    $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $sessionId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
}
if ($sessionId < 1) fail('The E2E institution needs an academic session.');

cleanup($conn, $institutionId, $prefix);
if ($action === 'cleanup') {
    $like = $prefix . '%';
    $stmt = $conn->prepare('SELECT (SELECT COUNT(*) FROM fee_invoices WHERE institution_id = ? AND title LIKE ?) + (SELECT COUNT(*) FROM students WHERE institution_id = ? AND name LIKE ?) AS total');
    $stmt->bind_param('isis', $institutionId, $like, $institutionId, $like);
    $stmt->execute();
    $leaks = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    if ($leaks) fail("Fixture cleanup leaked $leaks records.");
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

$reportDate = findUnusedReportDate($conn, $institutionId);
$emptyDate = findUnusedReportDate($conn, $institutionId, [$reportDate]);
$createdAt = $reportDate . ' 10:00:00';
$roll = 'RPT-' . substr(hash('sha256', $prefix), 0, 12);
$studentName = $prefix . 'Student_With_An_Exceptionally_Long_Display_Name';
$className = $prefix . 'Report_Class';
$stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
$stmt->bind_param('is', $institutionId, $className);
if (!$stmt->execute()) fail('Could not create report class fixture: ' . $stmt->error);
$academicClassId = (int)$stmt->insert_id;
$stmt->close();
$stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, ?, ?, 'A', 'active')");
$stmt->bind_param('iisssi', $institutionId, $sessionId, $roll, $studentName, $className, $academicClassId);
if (!$stmt->execute()) fail('Could not create report student fixture: ' . $stmt->error);
$studentId = (int)$stmt->insert_id;
$stmt->close();

for ($i = 1; $i <= 55; $i++) {
    $title = $prefix . sprintf('%02d_Long_Collection_Record_For_Responsive_Table', $i);
    $consumer = 'RPT-' . sprintf('%02d', $i) . '-' . substr(hash('sha256', $prefix), 0, 6);
    $token = hash('sha256', $title);
    $stmt = $conn->prepare('INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 100000, 100000, \'paid\', ?, ?, ?)');
    $stmt->bind_param('iiisssss', $institutionId, $sessionId, $studentId, $title, $reportDate, $consumer, $token, $createdAt);
    if (!$stmt->execute()) fail('Could not create report invoice fixture.');
    $invoiceId = (int)$stmt->insert_id;
    $stmt->close();

    $ref = $prefix . 'PAY_' . sprintf('%02d', $i);
    $method = $i % 2 ? 'cash' : 'bank_transfer';
    $stmt = $conn->prepare('INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 100000, ?, ?, ?, \'captured\', ?)');
    $stmt->bind_param('iiiissss', $institutionId, $sessionId, $invoiceId, $studentId, $method, $ref, $reportDate, $createdAt);
    if (!$stmt->execute()) fail('Could not create report payment fixture.');
    $stmt->close();
}

$pendingTitle = $prefix . 'Pending_With_Large_Balance';
$pendingToken = hash('sha256', $pendingTitle);
$pendingConsumer = 'RPT-PENDING-' . substr(hash('sha256', $prefix), 0, 6);
$stmt = $conn->prepare('INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, consumer_number, token, created_at) VALUES (?, ?, ?, ?, ?, 9000000, 0, 1000000, \'unpaid\', ?, ?, ?)');
$stmt->bind_param('iiisssss', $institutionId, $sessionId, $studentId, $pendingTitle, $reportDate, $pendingConsumer, $pendingToken, $createdAt);
if (!$stmt->execute()) fail('Could not create pending report fixture.');
$stmt->close();

echo json_encode(['reportDate' => $reportDate, 'emptyDate' => $emptyDate, 'studentId' => $studentId, 'sessionId' => $sessionId, 'collected' => 5500000, 'discount' => 1000000, 'pending' => 8000000, 'payments' => 55]) . PHP_EOL;
