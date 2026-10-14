<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentPermanentDeletionService.php';

function permanent_delete_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = $studentId = $actorUserId = $studentUserId = $sessionId = $departmentId = 0;
$createdArchives = [];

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
    $stmt->close();

    $identifierHash = hash('sha256', $studentUsername);
    $requestId = 'E2E-' . bin2hex(random_bytes(8));
    $stmt = $conn->prepare("INSERT INTO authentication_events (institution_id, scope, actor_category, user_id, student_id, identifier_masked, identifier_hash, event_type, outcome, reason_code, ip_address, user_agent, request_id) VALUES (?, 'institution', 'student', ?, ?, 'e2e***', ?, 'login', 'success', 'authenticated', '127.0.0.1', 'E2E_TEST', ?)");
    $stmt->bind_param('iiiss', $institutionId, $studentUserId, $studentId, $identifierHash, $requestId);
    $stmt->execute();
    $authEventId = (int)$conn->insert_id;
    $stmt->close();

    $service = new StudentPermanentDeletionService($conn, $institutionId);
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

    $deleted = $service->execute($studentId, $actorUserId, $actorEmail, $actorPassword, $otp, $studentRoll, 'E2E_TEST permanent student removal');
    permanent_delete_assert(($deleted['status'] ?? '') === 'success', 'OTP, password, permission route, and exact roll permit permanent removal.');

    $stmt = $conn->prepare('SELECT COUNT(*) count FROM students WHERE institution_id = ? AND id = ?');
    $stmt->bind_param('ii', $institutionId, $studentId);
    $stmt->execute();
    permanent_delete_assert((int)$stmt->get_result()->fetch_assoc()['count'] === 0, 'The student row is removed.');
    $stmt->close();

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

    echo "Student permanent deletion tests completed.\n";
} finally {
    if ($institutionId > 0) {
        foreach (['authentication_events', 'audit_events', 'admin_logs', 'fee_payments', 'fee_invoices', 'student_notifications', 'attendance', 'student_admissions', 'students', 'users', 'academic_sessions', 'departments'] as $table) {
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
