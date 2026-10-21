<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/StudentPortalService.php';

function assertStudentEmailChange(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$suffix = bin2hex(random_bytes(5));
$institutionId = 0;
$studentId = 0;
$userId = 0;
$oldEmail = "e2e_test_student_old_{$suffix}@example.invalid";
$newEmail = "e2e_test_student_new_{$suffix}@example.invalid";
$username = 'e2e_email_' . $suffix;
$originalSmtp = getenv('SMTP_ENABLED');
$originalAuth = getenv('SMTP_AUTH_SEC');
$originalLocked = getenv('MAIL_CONFIG_LOCKED');
putenv('MAIL_CONFIG_LOCKED=true');
putenv('SMTP_ENABLED=false');
putenv('SMTP_AUTH_SEC=false');
$_ENV['MAIL_CONFIG_LOCKED'] = 'true';
$_ENV['SMTP_ENABLED'] = 'false';
$_ENV['SMTP_AUTH_SEC'] = 'false';
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(10, 240);

try {
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email, institution_code, approval_status) VALUES (?, ?, ?, ?)');
    $institutionName = 'E2E_TEST Student Email';
    $institutionEmail = "e2e_test_inst_{$suffix}@example.invalid";
    $institutionCode = 'E2ESE' . strtoupper(substr($suffix, 0, 5));
    $approval = 'approved';
    $stmt->bind_param('ssss', $institutionName, $institutionEmail, $institutionCode, $approval);
    assertStudentEmailChange($stmt->execute(), 'Test institution must be created.');
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO users (name, email, username, password, role, institution_id, is_verified) VALUES ('E2E_TEST Student', ?, ?, ?, 'student', ?, 1)");
    $password = password_hash('E2E_TEST_Password_2026', PASSWORD_DEFAULT);
    $stmt->bind_param('sssi', $oldEmail, $username, $password, $institutionId);
    assertStudentEmailChange($stmt->execute(), 'Test student account must be created.');
    $userId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, email, username, status) VALUES (?, ?, 'E2E_TEST Student', ?, ?, 'active')");
    $rollNo = 'E2E-' . strtoupper(substr($suffix, 0, 8));
    $stmt->bind_param('isss', $institutionId, $rollNo, $oldEmail, $username);
    assertStudentEmailChange($stmt->execute(), 'Test student profile must be created: ' . $stmt->error);
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    $service = new StudentPortalService($conn, $institutionId, 0, $studentId);
    $state = $service->getStudentEmailChangeState($studentId, $userId);
    assertStudentEmailChange(!empty($state['available']) && !empty($state['can_change']), 'Fresh student email state must permit a change.');
    assertStudentEmailChange(($state['current_email'] ?? '') === $oldEmail, 'Current student email was not resolved consistently.');

    $invalid = $service->requestStudentEmailChange($studentId, $userId, 'not-an-email');
    assertStudentEmailChange(($invalid['status'] ?? '') === 'error', 'Invalid email was accepted.');

    $deliveryFailure = $service->requestStudentEmailChange($studentId, $userId, $newEmail);
    assertStudentEmailChange(($deliveryFailure['status'] ?? '') === 'error', 'Disabled email delivery was reported as accepted.');
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_email_change_requests WHERE institution_id = ? AND student_id = ? AND status = 'pending'");
    $stmt->bind_param('ii', $institutionId, $studentId);
    $stmt->execute();
    $pendingAfterFailure = (int)($stmt->get_result()->fetch_assoc()['total'] ?? -1);
    $stmt->close();
    assertStudentEmailChange($pendingAfterFailure === 0, 'Failed delivery left a usable OTP request.');

    $otp = '482731';
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO student_email_change_requests (institution_id, student_id, user_id, new_email, otp_hash, status, sent_at, expires_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW(), DATE_ADD(NOW(), INTERVAL 10 MINUTE))");
    $stmt->bind_param('iiiss', $institutionId, $studentId, $userId, $newEmail, $otpHash);
    assertStudentEmailChange($stmt->execute(), 'Pending OTP fixture must be created.');
    $requestId = (int)$conn->insert_id;
    $stmt->close();

    $wrongTenant = new StudentPortalService($conn, $institutionId + 999999, 0, $studentId);
    $wrongTenantResult = $wrongTenant->verifyStudentEmailChange($studentId, $userId, $requestId, $otp);
    assertStudentEmailChange(($wrongTenantResult['status'] ?? '') === 'error', 'Another tenant context verified the request.');

    $wrongOtp = $service->verifyStudentEmailChange($studentId, $userId, $requestId, '000000');
    assertStudentEmailChange(($wrongOtp['status'] ?? '') === 'error', 'Incorrect OTP was accepted.');
    $stmt = $conn->prepare('SELECT attempts, status FROM student_email_change_requests WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $requestId, $institutionId);
    $stmt->execute();
    $attemptRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertStudentEmailChange((int)($attemptRow['attempts'] ?? 0) === 1 && ($attemptRow['status'] ?? '') === 'pending', 'Incorrect OTP attempt was not counted.');

    $verified = $service->verifyStudentEmailChange($studentId, $userId, $requestId, $otp);
    assertStudentEmailChange(($verified['status'] ?? '') === 'success', 'Correct OTP did not verify the email.');
    $stmt = $conn->prepare('SELECT u.email AS user_email, u.is_verified, s.email AS student_email FROM users u INNER JOIN students s ON s.institution_id = u.institution_id AND s.username = u.username WHERE u.id = ? AND s.id = ? AND u.institution_id = ?');
    $stmt->bind_param('iii', $userId, $studentId, $institutionId);
    $stmt->execute();
    $identity = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertStudentEmailChange(($identity['user_email'] ?? '') === $newEmail && ($identity['student_email'] ?? '') === $newEmail, 'Verified email was not synchronized across login and student records.');
    assertStudentEmailChange((int)($identity['is_verified'] ?? 0) === 1, 'Verified email was not retained as verified.');

    $stmt = $conn->prepare("SELECT status, otp_hash FROM student_email_change_requests WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $requestId, $institutionId);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    assertStudentEmailChange(($request['status'] ?? '') === 'verified' && $request['otp_hash'] === null, 'Verified OTP was not consumed.');

    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM audit_events WHERE institution_id = ? AND action_code = 'STUDENT_EMAIL_CHANGED' AND actor_user_id = ? AND actor_student_id = ?");
    $stmt->bind_param('iii', $institutionId, $userId, $studentId);
    $stmt->execute();
    $auditCount = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    assertStudentEmailChange($auditCount === 1, 'Successful email change did not create one canonical audit event.');

    $locked = $service->getStudentEmailChangeState($studentId, $userId);
    assertStudentEmailChange(empty($locked['can_change']) && !empty($locked['is_locked']), 'Verified student email was not permanently locked.');
    $blocked = $service->requestStudentEmailChange($studentId, $userId, "e2e_test_later_{$suffix}@example.invalid");
    assertStudentEmailChange(($blocked['status'] ?? '') === 'error', 'A second self-service email change was allowed.');

    $stmt = $conn->prepare("UPDATE student_email_change_requests SET verified_at = DATE_SUB(NOW(), INTERVAL 30 DAY) WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $requestId, $institutionId);
    assertStudentEmailChange($stmt->execute(), 'Verified email fixture could not be aged beyond the retired cooldown.');
    $stmt->close();
    $stillLocked = $service->getStudentEmailChangeState($studentId, $userId);
    assertStudentEmailChange(empty($stillLocked['can_change']) && !empty($stillLocked['is_locked']), 'Student email unlocked after the retired waiting period.');
    $blockedAfterWaiting = $service->requestStudentEmailChange($studentId, $userId, "e2e_test_much_later_{$suffix}@example.invalid");
    assertStudentEmailChange(($blockedAfterWaiting['status'] ?? '') === 'error', 'Backend allowed another email after the retired waiting period.');

    echo "Student verified-email change checks passed.\n";
} finally {
    if ($institutionId > 0) {
        foreach (['audit_events', 'email_logs', 'student_email_change_requests', 'students', 'users'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $institutionId);
                $stmt->execute();
                $stmt->close();
            }
        }
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ([
        'SMTP_ENABLED' => $originalSmtp,
        'SMTP_AUTH_SEC' => $originalAuth,
        'MAIL_CONFIG_LOCKED' => $originalLocked,
    ] as $key => $value) {
        if ($value === false) {
            putenv($key);
            unset($_ENV[$key]);
        } else {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}
