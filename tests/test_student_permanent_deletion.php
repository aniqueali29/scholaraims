<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentPermanentDeletionService.php';
require_once __DIR__ . '/../includes/StudentService.php';

function permanent_delete_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = $studentId = $actorUserId = $studentUserId = $sessionId = $departmentId = 0;
$createdArchives = [];
$guardTable = '';

try {
    $institutionName = "E2E_TEST Permanent Delete {$suffix}";
    $institutionEmail = 'e2e_delete_' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $institutionEmail);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = 'E2E_TEST-' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $stmt->close();

    $departmentName = 'E2E_TEST Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$conn->insert_id;
    $stmt->close();

    $studentRoll = 'E2E-DEL-' . $suffix;
    $studentUsername = 'e2e_student_' . strtolower($suffix);
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, username, name, father_name, phone, status, session_id) VALUES (?, ?, ?, 'E2E_TEST Normal Student', 'E2E_TEST Parent', '03001234567', 'active', ?)");
    $stmt->bind_param('issi', $institutionId, $studentRoll, $studentUsername, $sessionId);
    $stmt->execute();
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    $studentHash = password_hash('E2E_TEST_Student_42!', PASSWORD_DEFAULT);
    $studentEmail = 'student_' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'E2E_TEST Normal Student', ?, ?, ?, 'student', 1)");
    $stmt->bind_param('isss', $institutionId, $studentEmail, $studentUsername, $studentHash);
    $stmt->execute();
    $studentUserId = (int)$conn->insert_id;
    $stmt->close();

    $actorPassword = 'E2E_TEST_Strong_42!';
    $actorHash = password_hash($actorPassword, PASSWORD_DEFAULT);
    $actorEmail = 'actor_' . strtolower($suffix) . '@example.invalid';
    $actorUsername = 'e2e_actor_' . strtolower($suffix);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'E2E_TEST Delete Actor', ?, ?, ?, 'super_admin', 1)");
    $stmt->bind_param('isss', $institutionId, $actorEmail, $actorUsername, $actorHash);
    $stmt->execute();
    $actorUserId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, admission_date) VALUES (?, ?, ?, ?, ?, '1st Year', CURDATE())");
    $stmt->bind_param('iisii', $institutionId, $studentId, $studentRoll, $sessionId, $departmentId);
    $stmt->execute();
    $admissionId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, student_id, date, subject_id, status) VALUES (?, ?, ?, CURDATE(), 0, 'present')");
    $stmt->bind_param('iii', $institutionId, $sessionId, $studentId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO student_notifications (institution_id, student_id, source_type, source_id, title, message, route) VALUES (?, ?, 'test', 1, 'E2E_TEST', 'Permanent deletion fixture', 'students')");
    $stmt->bind_param('ii', $institutionId, $studentId);
    $stmt->execute();
    $stmt->close();

    $token = bin2hex(random_bytes(20));
    $consumer = 'E2E' . random_int(1000000, 9999999);
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, token, consumer_number) VALUES (?, ?, ?, 'E2E_TEST Fee', CURDATE(), 1000, 1000, 'paid', ?, ?)");
    $stmt->bind_param('iiiss', $institutionId, $sessionId, $studentId, $token, $consumer);
    $stmt->execute();
    $invoiceId = (int)$conn->insert_id;
    $stmt->close();

    $transactionRef = 'E2E-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_date, transaction_ref) VALUES (?, ?, ?, ?, 1000, CURDATE(), ?)");
    $stmt->bind_param('iiiis', $institutionId, $sessionId, $invoiceId, $studentId, $transactionRef);
    $stmt->execute();
    $paymentId = (int)$conn->insert_id;
    $stmt->close();

    $refundImportKey = 'E2E_TEST_REFUND_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO student_admission_refunds (institution_id, student_id, admission_id, payment_id, invoice_id, amount, refund_date, refund_method, reason, legacy_import_key, created_by_user_id) VALUES (?, ?, ?, ?, ?, 100, CURDATE(), 'cash', 'E2E_TEST allocated refund', ?, ?)");
    $stmt->bind_param('iiiiisi', $institutionId, $studentId, $admissionId, $paymentId, $invoiceId, $refundImportKey, $actorUserId);
    $stmt->execute();
    $refundId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO student_admission_refund_allocations (institution_id, refund_id, payment_id, invoice_id, amount) VALUES (?, ?, ?, ?, 100)');
    $stmt->bind_param('iiii', $institutionId, $refundId, $paymentId, $invoiceId);
    $stmt->execute();
    $refundAllocationId = (int)$conn->insert_id;
    $stmt->close();

    $accountCodeCash = 'E2E-CASH-' . $suffix;
    $accountCodeIncome = 'E2E-INCOME-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, normal_balance, is_cash_account) VALUES (?, ?, 'E2E_TEST Cash', 'asset', 'debit', 1), (?, ?, 'E2E_TEST Fee Income', 'income', 'credit', 0)");
    $stmt->bind_param('isis', $institutionId, $accountCodeCash, $institutionId, $accountCodeIncome);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('SELECT id, account_code FROM accounting_accounts WHERE institution_id = ? AND account_code IN (?, ?)');
    $stmt->bind_param('iss', $institutionId, $accountCodeCash, $accountCodeIncome);
    $stmt->execute();
    $accountIds = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id', 'account_code');
    $cashAccountId = (int)$accountIds[$accountCodeCash];
    $incomeAccountId = (int)$accountIds[$accountCodeIncome];
    $stmt->close();

    $voucherTypeCode = 'E2E' . substr($suffix, 0, 4);
    $stmt = $conn->prepare("INSERT INTO accounting_voucher_types (institution_id, type_code, label, prefix, affects_cashbook) VALUES (?, ?, 'E2E_TEST Receipt', 'E2E', 1)");
    $stmt->bind_param('is', $institutionId, $voucherTypeCode);
    $stmt->execute();
    $voucherTypeId = (int)$conn->insert_id;
    $stmt->close();

    $voucherNo = 'E2E-DEL-' . $suffix;
    $voucherDescription = "Fee payment for {$studentRoll} - E2E_TEST Normal Student";
    $stmt = $conn->prepare("INSERT INTO accounting_vouchers (institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, source_module, source_id, status, created_by) VALUES (?, ?, ?, CURDATE(), '2026-2027', ?, 'fee_payment', ?, 'posted', ?)");
    $stmt->bind_param('iissii', $institutionId, $voucherTypeId, $voucherNo, $voucherDescription, $paymentId, $actorUserId);
    $stmt->execute();
    $accountingVoucherId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO accounting_ledger_entries (institution_id, voucher_id, account_id, entry_date, description, debit, credit) VALUES (?, ?, ?, CURDATE(), 'E2E_TEST student receipt debit', 1000, 0), (?, ?, ?, CURDATE(), 'E2E_TEST student fee credit', 0, 1000)");
    $stmt->bind_param('iiiiii', $institutionId, $accountingVoucherId, $cashAccountId, $institutionId, $accountingVoucherId, $incomeAccountId);
    $stmt->execute();
    $stmt->close();

    $identifierHash = hash('sha256', $studentUsername);
    $requestId = 'E2E-' . bin2hex(random_bytes(8));
    $stmt = $conn->prepare("INSERT INTO authentication_events (institution_id, scope, actor_category, user_id, student_id, identifier_masked, identifier_hash, event_type, outcome, reason_code, ip_address, user_agent, request_id) VALUES (?, 'institution', 'student', ?, ?, 'e2e***', ?, 'login', 'success', 'authenticated', '127.0.0.1', 'E2E_TEST', ?)");
    $stmt->bind_param('iiiss', $institutionId, $studentUserId, $studentId, $identifierHash, $requestId);
    $stmt->execute();
    $authEventId = (int)$conn->insert_id;
    $stmt->close();

    $service = new StudentPermanentDeletionService($conn, $institutionId);
    $foreignService = new StudentPermanentDeletionService($conn, $institutionId + 1000000);
    permanent_delete_assert(
        ($foreignService->preview($studentId)['status'] ?? '') === 'error',
        'Permanent-deletion preview fails closed across tenant boundaries.'
    );
    $legacyService = new StudentService($conn, $institutionId, $sessionId);
    $legacySingle = $legacyService->deleteStudent($studentId, $actorEmail);
    permanent_delete_assert(
        ($legacySingle['status'] ?? '') === 'error' && str_contains((string)($legacySingle['message'] ?? ''), 'OTP-protected'),
        'Legacy single-student deletion is disabled inside the service layer.'
    );
    $legacyBulk = $legacyService->bulkDelete([$studentId], $actorEmail);
    permanent_delete_assert(
        ($legacyBulk['status'] ?? '') === 'error' && str_contains((string)($legacyBulk['message'] ?? ''), 'OTP verification'),
        'Legacy bulk deletion is disabled inside the service layer.'
    );
    $preview = $service->preview($studentId);
    permanent_delete_assert(($preview['status'] ?? '') === 'success', 'Preview accepts a normal student without requiring a duplicate match.');
    permanent_delete_assert(($preview['dependencies']['fee_payments'] ?? 0) === 1, 'Preview reports official finance activity without blocking deletion.');
    permanent_delete_assert(($preview['dependencies']['attendance'] ?? 0) === 1, 'Preview reports academic dependencies.');

    if (session_status() === PHP_SESSION_NONE) session_start();
    $otp = '654321';
    $_SESSION['student_permanent_delete_otp'] = [
        'institution_id' => $institutionId,
        'actor_user_id' => $actorUserId,
        'student_id' => $studentId,
        'hash' => password_hash($otp, PASSWORD_DEFAULT),
        'expires' => time() + 300,
        'attempts' => 0,
    ];

    $archivePattern = __DIR__ . '/../storage/student_deletion_archives/student_' . $studentId . '_*.sec';
    $beforeArchives = glob($archivePattern) ?: [];
    $wrongRoll = $service->execute($studentId, $actorUserId, $actorEmail, $actorPassword, $otp, 'WRONG-ROLL', 'E2E_TEST permanent student removal');
    permanent_delete_assert(($wrongRoll['status'] ?? '') === 'error', 'Exact roll-number confirmation is enforced.');

    $guardTable = 'e2e_delete_guard_' . strtolower($suffix);
    $guardConstraint = 'fk_' . $guardTable;
    if (!$conn->query("CREATE TABLE `{$guardTable}` (`id` INT NOT NULL AUTO_INCREMENT, `student_ref` INT NOT NULL, PRIMARY KEY (`id`), CONSTRAINT `{$guardConstraint}` FOREIGN KEY (`student_ref`) REFERENCES `students` (`id`) ON DELETE RESTRICT) ENGINE=InnoDB")) {
        throw new RuntimeException('Unable to create rollback guard: ' . $conn->error);
    }
    if (!$conn->query("INSERT INTO `{$guardTable}` (student_ref) VALUES ({$studentId})")) {
        throw new RuntimeException('Unable to populate rollback guard: ' . $conn->error);
    }
    $blockedDelete = $service->execute($studentId, $actorUserId, $actorEmail, $actorPassword, $otp, $studentRoll, 'E2E_TEST permanent student removal');
    permanent_delete_assert(($blockedDelete['status'] ?? '') === 'error', 'A mid-transaction dependency failure aborts permanent deletion.');
    $rollbackStudentCount = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_row()[0];
    $rollbackVoucherDescription = (string)$conn->query("SELECT description FROM accounting_vouchers WHERE institution_id = {$institutionId} AND id = {$accountingVoucherId}")->fetch_row()[0];
    permanent_delete_assert(
        $rollbackStudentCount === 1 && $rollbackVoucherDescription === $voucherDescription,
        'Failed permanent deletion rolls back student and accounting mutations together.'
    );
    $archivesAfterRollback = glob($archivePattern) ?: [];
    permanent_delete_assert($archivesAfterRollback === $beforeArchives, 'Failed deletion removes its uncommitted recovery archive.');
    $conn->query("DROP TABLE `{$guardTable}`");
    $guardTable = '';

    $deleted = $service->execute($studentId, $actorUserId, $actorEmail, $actorPassword, $otp, $studentRoll, 'E2E_TEST permanent student removal');
    permanent_delete_assert(($deleted['status'] ?? '') === 'success', 'OTP, password, permission route, and exact roll permit permanent removal.');

    $stmt = $conn->prepare('SELECT COUNT(*) count FROM students WHERE institution_id = ? AND id = ?');
    $stmt->bind_param('ii', $institutionId, $studentId);
    $stmt->execute();
    permanent_delete_assert((int)$stmt->get_result()->fetch_assoc()['count'] === 0, 'The student row is removed.');
    $stmt->close();

    $stmt = $conn->prepare('SELECT source_module, source_id, status, description FROM accounting_vouchers WHERE institution_id = ? AND id = ?');
    $stmt->bind_param('ii', $institutionId, $accountingVoucherId);
    $stmt->execute();
    $retainedVoucher = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    permanent_delete_assert(
        $retainedVoucher
            && $retainedVoucher['source_module'] === 'fee_payment'
            && (int)$retainedVoucher['source_id'] === $paymentId
            && $retainedVoucher['status'] === 'posted',
        'Posted accounting voucher identity and status survive permanent student deletion.'
    );
    permanent_delete_assert(
        !str_contains((string)$retainedVoucher['description'], $studentRoll)
            && !str_contains((string)$retainedVoucher['description'], 'E2E_TEST Normal Student'),
        'Retained voucher narration is pseudonymized.'
    );

    $stmt = $conn->prepare('SELECT COUNT(*) count, SUM(debit) debit_total, SUM(credit) credit_total, GROUP_CONCAT(description SEPARATOR " ") descriptions FROM accounting_ledger_entries WHERE institution_id = ? AND voucher_id = ?');
    $stmt->bind_param('ii', $institutionId, $accountingVoucherId);
    $stmt->execute();
    $retainedEntries = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    permanent_delete_assert(
        (int)$retainedEntries['count'] === 2
            && abs((float)$retainedEntries['debit_total'] - 1000.00) < 0.01
            && abs((float)$retainedEntries['credit_total'] - 1000.00) < 0.01,
        'Balanced debit and credit accounting evidence survives permanent deletion.'
    );
    permanent_delete_assert(
        !str_contains((string)$retainedEntries['descriptions'], $studentRoll),
        'Retained ledger entry narration contains no student roll number.'
    );

    $refundAllocationCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_refund_allocations WHERE institution_id = {$institutionId} AND id = {$refundAllocationId}")->fetch_row()[0];
    permanent_delete_assert($refundAllocationCount === 0, 'Restrictive refund-allocation rows are removed child-first.');

    foreach (['student_admissions', 'attendance', 'student_notifications', 'fee_invoices', 'fee_payments'] as $table) {
        $stmt = $conn->prepare("SELECT COUNT(*) count FROM `{$table}` WHERE institution_id = ? AND student_id = ?");
        $stmt->bind_param('ii', $institutionId, $studentId);
        $stmt->execute();
        permanent_delete_assert((int)$stmt->get_result()->fetch_assoc()['count'] === 0, "{$table} records are removed cleanly.");
        $stmt->close();
    }

    $stmt = $conn->prepare('SELECT student_id, user_id FROM authentication_events WHERE institution_id = ? AND id = ?');
    $stmt->bind_param('ii', $institutionId, $authEventId);
    $stmt->execute();
    $authRow = $stmt->get_result()->fetch_assoc();
    permanent_delete_assert($authRow && $authRow['student_id'] === null && $authRow['user_id'] === null, 'Immutable authentication evidence is retained with student and login links anonymized.');
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) count FROM users WHERE institution_id = ? AND username = ? AND role = 'student'");
    $stmt->bind_param('is', $institutionId, $studentUsername);
    $stmt->execute();
    permanent_delete_assert((int)$stmt->get_result()->fetch_assoc()['count'] === 0, 'The unreferenced student login account is removed.');
    $stmt->close();

    $afterArchives = glob($archivePattern) ?: [];
    $createdArchives = array_values(array_diff($afterArchives, $beforeArchives));
    permanent_delete_assert(count($createdArchives) === 1, 'An encrypted recovery snapshot is written before deletion.');
    $snapshot = json_decode(SecurityHelper::decrypt((string)file_get_contents($createdArchives[0])), true, 512, JSON_THROW_ON_ERROR);
    permanent_delete_assert(
        count($snapshot['tables']['accounting_vouchers'] ?? []) === 1
            && count($snapshot['tables']['accounting_ledger_entries'] ?? []) === 2
            && count($snapshot['tables']['student_admission_refund_allocations'] ?? []) === 1
            && ($snapshot['tables']['accounting_vouchers'][0]['description'] ?? '') === $voucherDescription,
        'Encrypted recovery snapshot contains original accounting narration, entries, and refund allocation evidence.'
    );

    $auditStmt = $conn->prepare("SELECT details FROM admin_logs WHERE institution_id = ? AND action = 'STUDENT_PERMANENTLY_DELETED' ORDER BY id DESC LIMIT 1");
    $auditStmt->bind_param('i', $institutionId);
    $auditStmt->execute();
    $auditDetails = (string)($auditStmt->get_result()->fetch_assoc()['details'] ?? '');
    $auditStmt->close();
    permanent_delete_assert(
        $auditDetails !== ''
            && !str_contains($auditDetails, $studentRoll)
            && str_contains($auditDetails, 'accounting_evidence_retained'),
        'Deletion audit retains the accounting decision without exposing the full roll number.'
    );

    $replay = $service->execute($studentId, $actorUserId, $actorEmail, $actorPassword, $otp, $studentRoll, 'E2E_TEST permanent student removal');
    permanent_delete_assert(($replay['status'] ?? '') === 'error', 'Successful permanent deletion consumes the OTP and rejects replay.');
    $retainedVoucherCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id = {$institutionId} AND id = {$accountingVoucherId}")->fetch_row()[0];
    permanent_delete_assert($retainedVoucherCount === 1, 'Replay rejection leaves retained accounting evidence unchanged.');

    echo "Student permanent deletion tests completed.\n";
} finally {
    if ($guardTable !== '') {
        $conn->query("DROP TABLE IF EXISTS `{$guardTable}`");
    }
    if ($institutionId > 0) {
        foreach (['authentication_events', 'audit_events', 'admin_logs', 'accounting_ledger_entries', 'accounting_vouchers', 'accounting_voucher_types', 'accounting_accounts', 'student_admission_refund_allocations', 'student_admission_refunds', 'fee_payments', 'fee_invoices', 'student_notifications', 'attendance', 'student_admissions', 'students', 'users', 'academic_sessions', 'departments'] as $table) {
            $stmt = $conn->prepare("DELETE FROM `{$table}` WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($createdArchives as $archive) {
        if (is_file($archive)) unlink($archive);
    }
}
