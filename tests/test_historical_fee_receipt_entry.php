<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) $failures++;
};
$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = $sessionId = $userId = $studentId = $invoiceId = 0;

try {
    $institutionName = "DEV_TEST_Historical_{$suffix}";
    $actorEmail = strtolower($institutionName) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name,email,approval_status) VALUES (?,?,'approved')");
    $stmt->bind_param('ss', $institutionName, $actorEmail); $stmt->execute(); $institutionId = (int)$stmt->insert_id; $stmt->close();

    $sessionName = "DEV_TEST_Session_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id,name,session_name,is_active) VALUES (?,?,?,1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName); $stmt->execute(); $sessionId = (int)$stmt->insert_id; $stmt->close();

    $username = "dev_hist_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO users (institution_id,username,email,password,role) VALUES (?,?,?,'hash','admin')");
    $stmt->bind_param('iss', $institutionId, $username, $actorEmail); $stmt->execute(); $userId = (int)$stmt->insert_id; $stmt->close();

    $conn->query("INSERT INTO academic_classes (institution_id,class_name,sequence_no,is_active) VALUES ({$institutionId},'DEV_TEST Class',1,1)");
    $conn->query("INSERT INTO academic_class_sections (institution_id,class_name,section,is_active) VALUES ({$institutionId},'DEV_TEST Class','A',1)");

    $roll = "DEV-HIST-{$suffix}";
    $studentName = "DEV_TEST Historical Student {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,gender,class_name,section,shift,status) VALUES (?,?,?,?,'Other','DEV_TEST Class','A','Morning','active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $roll, $studentName);
    if (!$stmt->execute()) throw new RuntimeException('Fixture student failed: ' . $stmt->error);
    $studentId = (int)$stmt->insert_id; $stmt->close();

    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi'));
    $receivedDate = $today->modify('-60 days')->format('Y-m-d');
    $expectedIssueDate = $today->modify('-67 days')->format('Y-m-d');
    $dueDate = $today->modify('+10 days')->format('Y-m-d');
    $consumer = "DEV-HIST-{$suffix}";
    $token = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,issued_at,issued_by,total_amount,status,consumer_number,token) VALUES (?,?,?,'DEV_TEST Historical File Fee',?,NOW(),?,75.00,'unpaid',?,?)");
    $stmt->bind_param('iiisiss', $institutionId, $sessionId, $studentId, $dueDate, $userId, $consumer, $token);
    if (!$stmt->execute()) throw new RuntimeException('Fixture invoice failed: ' . $stmt->error);
    $invoiceId = (int)$stmt->insert_id; $stmt->close();

    $conn->query("INSERT INTO global_attendance_settings (institution_id,allow_historical_fee_receipts) VALUES ({$institutionId},0)");
    $service = new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
    $blocked = $service->recordPayment($invoiceId, 75.00, 'cash', $userId, $actorEmail, ['institution_name' => $institutionName], $receivedDate);
    $check(($blocked['status'] ?? '') === 'error', 'historical received date is blocked while the finance toggle is disabled');

    $conn->query("UPDATE global_attendance_settings SET allow_historical_fee_receipts=1 WHERE institution_id={$institutionId}");
    $paid = $service->recordPayment($invoiceId, 75.00, 'cash', $userId, $actorEmail, ['institution_name' => $institutionName], $receivedDate);
    $check(($paid['status'] ?? '') === 'success', 'historical received date is accepted after enabling the finance toggle: ' . ($paid['message'] ?? 'no response message'));
    $state = $conn->query("SELECT DATE(issued_at) issue_date,paid_amount,status FROM fee_invoices WHERE id={$invoiceId} AND institution_id={$institutionId}")->fetch_assoc();
    $check(($state['issue_date'] ?? '') === $expectedIssueDate, 'invoice issue date is seven days before the selected received date');
    $check(abs((float)($state['paid_amount'] ?? 0) - 75.00) < 0.01 && ($state['status'] ?? '') === 'paid', 'payment closes the official invoice');
    $auditCount = (int)$conn->query("SELECT COUNT(*) FROM admin_logs WHERE institution_id={$institutionId} AND action='FEE_INVOICE_ISSUE_DATE_CORRECTED' AND details LIKE '%invoice #{$invoiceId}%'")->fetch_column();
    $check($auditCount === 1, 'automatic issue-date correction is audited exactly once');
} finally {
    if ($institutionId > 0) {
        foreach (['accounting_ledger_entries','accounting_vouchers','accounting_account_mappings','accounting_voucher_sequences','accounting_voucher_types','accounting_accounts','fee_payments','fee_invoices','global_attendance_settings','admin_logs','audit_events','students','academic_class_sections','academic_classes','academic_sessions','users'] as $table) {
            $conn->query("DELETE FROM {$table} WHERE institution_id={$institutionId}");
        }
        $conn->query("DELETE FROM institutions WHERE id={$institutionId}");
    }
}

exit($failures === 0 ? 0 : 1);
