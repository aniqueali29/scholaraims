<?php

declare(strict_types=1);

$targetDb = (string)(getenv('LIFECYCLE_TEST_DB') ?: '');
if (!preg_match('/^scholaraims_lifecycle_test(?:_[A-Za-z0-9_]+)?$/', $targetDb)) {
    fwrite(STDERR, "Refusing to run outside an isolated lifecycle database.\n");
    exit(1);
}
putenv('DB_NAME=' . $targetDb);
$_ENV['DB_NAME'] = $targetDb;
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionRefundService.php';

if (($argv[1] ?? '') === '--worker') {
    $result = (new AdmissionRefundService($conn, (int)$argv[2]))->issueRefund((int)$argv[3], [
        'amount' => 700,
        'payment_id' => (int)$argv[4],
        'invoice_id' => (int)$argv[5],
        'reason' => 'DEV_TEST concurrent refund worker',
    ], (int)$argv[6]);
    echo json_encode($result);
    exit(empty($result['success']) ? 0 : 2);
}

function refundConcurrencyAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$studentId = $admissionId = $invoiceId = $paymentId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $sessionId = (int)($conn->query("SELECT id FROM academic_sessions WHERE institution_id = 1 ORDER BY id LIMIT 1")->fetch_row()[0] ?? 0);
    $departmentId = (int)($conn->query("SELECT id FROM departments WHERE institution_id = 1 ORDER BY id LIMIT 1")->fetch_row()[0] ?? 0);
    $technologyId = (int)($conn->query("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = 1 ORDER BY t.id LIMIT 1")->fetch_row()[0] ?? 0);
    $userId = (int)($conn->query("SELECT id FROM users WHERE institution_id = 1 ORDER BY id LIMIT 1")->fetch_row()[0] ?? 0);
    refundConcurrencyAssert($sessionId > 0 && $departmentId > 0 && $technologyId > 0 && $userId > 0, 'Concurrent refund prerequisites resolved');

    $roll = "DEV_TEST_REFUND_{$suffix}";
    $name = "DEV_TEST Refund {$suffix}";
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, class_name, section, shift, status) VALUES (1, ?, ?, ?, ?, ?, 'First Year', 'A', 'Morning', 'active')");
    $student->bind_param('iiiss', $sessionId, $departmentId, $technologyId, $roll, $name);
    refundConcurrencyAssert($student->execute(), 'Concurrent refund student fixture created');
    $studentId = (int)$student->insert_id;
    $student->close();

    $legacyKey = "DEV_TEST:refund:{$suffix}";
    $admission = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (1, ?, ?, ?, ?, ?, 'First Year', 'A', 'regular', 'Morning', 'active', CURDATE(), ?)");
    $admission->bind_param('isiiis', $studentId, $roll, $sessionId, $departmentId, $technologyId, $legacyKey);
    refundConcurrencyAssert($admission->execute(), 'Concurrent refund admission fixture created');
    $admissionId = (int)$admission->insert_id;
    $admission->close();

    $invoice = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES (1, ?, ?, 'DEV_TEST Concurrent Refund', CURDATE(), 1000, 1000, 'paid')");
    $invoice->bind_param('ii', $sessionId, $studentId);
    refundConcurrencyAssert($invoice->execute(), 'Concurrent refund invoice fixture created');
    $invoiceId = (int)$invoice->insert_id;
    $invoice->close();

    $payment = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_date, recorded_by, status) VALUES (1, ?, ?, ?, 1000, CURDATE(), ?, 'captured')");
    $payment->bind_param('iiii', $sessionId, $invoiceId, $studentId, $userId);
    refundConcurrencyAssert($payment->execute(), 'Concurrent refund payment fixture created');
    $paymentId = (int)$payment->insert_id;
    $payment->close();

    $conn->begin_transaction();
    $lock = $conn->prepare('SELECT id FROM student_admissions WHERE id = ? AND institution_id = 1 FOR UPDATE');
    $lock->bind_param('i', $admissionId);
    $lock->execute();
    $lock->get_result()->fetch_assoc();
    $lock->close();

    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " --worker 1 {$admissionId} {$paymentId} {$invoiceId} {$userId}";
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__);
    refundConcurrencyAssert(is_resource($process), 'Concurrent refund worker started');
    usleep(200000);

    $primary = (new AdmissionRefundService($conn, 1))->issueRefund($admissionId, [
        'amount' => 700,
        'payment_id' => $paymentId,
        'invoice_id' => $invoiceId,
        'reason' => 'DEV_TEST concurrent refund primary',
    ], $userId, true);
    refundConcurrencyAssert(!empty($primary['success']), 'First serialized refund succeeds');
    $conn->commit();

    $workerOutput = stream_get_contents($pipes[1]);
    $workerError = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $workerExit = proc_close($process);
    $worker = json_decode($workerOutput, true) ?: [];
    refundConcurrencyAssert($workerExit === 0 && empty($worker['success']), 'Second concurrent refund is rejected after the first commits' . ($workerError !== '' ? ': ' . trim($workerError) : ''));
    refundConcurrencyAssert(($worker['error'] ?? '') === 'EXCEEDS_PAYMENT_BALANCE', 'Concurrent rejection uses the payment-balance guard');

    $total = (float)($conn->query("SELECT COALESCE(SUM(amount), 0) FROM student_admission_refunds WHERE institution_id = 1 AND admission_id = {$admissionId}")->fetch_row()[0] ?? 0);
    refundConcurrencyAssert(abs($total - 700.0) < 0.001, 'Concurrent requests cannot over-refund the payment');

    $requestKey = 'DEV_TEST_REFUND_REPLAY_' . $suffix;
    $replayPayload = [
        'amount' => 100,
        'payment_id' => $paymentId,
        'invoice_id' => $invoiceId,
        'reason' => 'DEV_TEST refund replay',
        'request_key' => $requestKey,
    ];
    $firstReplay = (new AdmissionRefundService($conn, 1))->issueRefund($admissionId, $replayPayload, $userId);
    $secondReplay = (new AdmissionRefundService($conn, 1))->issueRefund($admissionId, $replayPayload, $userId);
    refundConcurrencyAssert(!empty($firstReplay['success']) && !empty($secondReplay['success']) && !empty($secondReplay['replayed']), 'Exact browser retry returns the original refund safely');
    refundConcurrencyAssert((int)$firstReplay['refund_id'] === (int)$secondReplay['refund_id'], 'Refund replay preserves the original refund identity');
    $replayCount = (int)($conn->query("SELECT COUNT(*) FROM student_admission_refunds WHERE institution_id = 1 AND admission_id = {$admissionId} AND legacy_import_key = 'refund-request:{$requestKey}'")->fetch_row()[0] ?? 0);
    refundConcurrencyAssert($replayCount === 1, 'Refund replay cannot create a duplicate financial record');
    $changedReplay = $replayPayload;
    $changedReplay['amount'] = 50;
    $reused = (new AdmissionRefundService($conn, 1))->issueRefund($admissionId, $changedReplay, $userId);
    refundConcurrencyAssert(empty($reused['success']) && ($reused['error'] ?? '') === 'REQUEST_KEY_REUSED', 'Reused refund key with changed details fails closed');
} finally {
    if ($conn->errno === 0) $conn->rollback();
    if ($admissionId > 0) $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = 1 AND admission_id = {$admissionId}");
    if ($admissionId > 0) $conn->query("DELETE FROM student_admission_refund_allocations WHERE institution_id = 1 AND refund_id IN (SELECT id FROM student_admission_refunds WHERE institution_id = 1 AND admission_id = {$admissionId})");
    if ($admissionId > 0) $conn->query("DELETE FROM student_admission_refunds WHERE institution_id = 1 AND admission_id = {$admissionId}");
    if ($paymentId > 0) $conn->query("DELETE FROM fee_payments WHERE institution_id = 1 AND id = {$paymentId}");
    if ($invoiceId > 0) $conn->query("DELETE FROM fee_invoices WHERE institution_id = 1 AND id = {$invoiceId}");
    if ($admissionId > 0) $conn->query("DELETE FROM student_admissions WHERE institution_id = 1 AND id = {$admissionId}");
    if ($studentId > 0) $conn->query("DELETE FROM students WHERE institution_id = 1 AND id = {$studentId}");
}

echo "Admission refund concurrency checks passed.\n";
