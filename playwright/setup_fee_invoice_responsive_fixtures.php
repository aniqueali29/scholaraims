<?php

require_once __DIR__ . '/../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';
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

    $detailsLike = '%' . $prefix . '%';
    $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND details LIKE ?');
    $stmt->bind_param('is', $institutionId, $detailsLike);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$accountantEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true) || $accountantEmail === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_fee_invoice_responsive_fixtures.php setup|cleanup ACCOUNTANT_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? LIMIT 1');
$stmt->bind_param('s', $accountantEmail);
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

$stmt = $conn->prepare('SELECT id, class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY sequence_no, id LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$academicClass = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$academicClass) fail('The E2E institution needs an active academic class.');
$academicClassId = (int)$academicClass['id'];
$academicClassName = (string)$academicClass['class_name'];

cleanup($conn, $institutionId, $prefix);
if ($action === 'cleanup') {
    $like = $prefix . '%';
    $stmt = $conn->prepare('SELECT (SELECT COUNT(*) FROM fee_invoices WHERE institution_id = ? AND title LIKE ?) + (SELECT COUNT(*) FROM students WHERE institution_id = ? AND name LIKE ?) AS total');
    $stmt->bind_param('isis', $institutionId, $like, $institutionId, $like);
    $stmt->execute();
    $leaks = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    if ($leaks !== 0) fail("Fixture cleanup leaked $leaks records.");
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

$ids = [];
$studentIds = [];
$firstStudentId = 0;
$statuses = ['unpaid', 'partial', 'paid', 'overdue', 'unpaid', 'unpaid', 'partial', 'exempted', 'partial', 'unpaid', 'unpaid', 'paid', 'overdue'];
for ($i = 1; $i <= count($statuses); $i++) {
    $roll = 'E2E-' . substr(hash('sha256', $prefix . '_' . $i), 0, 12);
    $name = $prefix . sprintf('Student_%02d_With_A_Very_Long_Name', $i);
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, academic_class_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'A', 'active')");
    $stmt->bind_param('iiisss', $institutionId, $sessionId, $academicClassId, $roll, $name, $academicClassName);
    if (!$stmt->execute()) fail('Could not create invoice student fixture: ' . $stmt->error);
    $sId = (int)$stmt->insert_id;
    $studentIds[] = $sId;
    if ($i === 1) $firstStudentId = $sId;
    $stmt->close();

    $title = $prefix . sprintf('%02d_Long_Invoice_Title_For_Responsive_Pagination', $i);
    $dueDate = date('Y-m-d', strtotime('+' . $i . ' days'));
    $total = $statuses[$i - 1] === 'exempted' ? 0 : 9999990 + $i;
    $paid = $statuses[$i - 1] === 'paid' ? $total : ($statuses[$i - 1] === 'partial' ? 1000 : 0);
    $status = $statuses[$i - 1];
    $discountAmount = $status === 'exempted' ? 60000 : 0;
    $discountReason = $status === 'exempted'
        ? 'Exempted: Full fee waiver approved by the authorized approver due to documented financial hardship; this intentionally long audit note must not widen the invoice table.'
        : null;
    $consumer = 'E2E-RSP-' . strtoupper(substr(hash('sha256', $prefix), 0, 8)) . '-' . sprintf('%02d', $i);
    $token = hash('sha256', $prefix . $i);
    $stmt = $conn->prepare('INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, discount_reason, status, consumer_number, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iiissdddssss', $institutionId, $sessionId, $sId, $title, $dueDate, $total, $paid, $discountAmount, $discountReason, $status, $consumer, $token);
    if (!$stmt->execute()) fail('Could not create invoice fixture: ' . $stmt->error);
    $ids[] = (int)$stmt->insert_id;
    $stmt->close();
}

$paymentInvoiceId = $ids[2];
$paymentStudentId = $studentIds[2];
$paymentAmounts = [4999996.50, 4999996.50];
$paymentDates = [date('Y-m-d', strtotime('-2 days')), date('Y-m-d', strtotime('-1 day'))];
$paymentRefs = [$prefix . 'PAYMENT_1', $prefix . 'PAYMENT_2'];
$paymentStmt = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,payment_date,status,notes) VALUES (?,?,?,?,?,'cash',?,?,'captured','E2E invoice payment-history fixture')");
foreach ($paymentAmounts as $index => $paymentAmount) {
    $paymentStmt->bind_param('iiiidss', $institutionId, $sessionId, $paymentInvoiceId, $paymentStudentId, $paymentAmount, $paymentRefs[$index], $paymentDates[$index]);
    if (!$paymentStmt->execute()) fail('Could not create invoice payment fixture: ' . $paymentStmt->error);
}
$paymentStmt->close();

$studentId = $firstStudentId;

echo json_encode(['institutionId' => $institutionId, 'sessionId' => $sessionId, 'studentId' => $studentId, 'invoiceIds' => $ids]) . PHP_EOL;
