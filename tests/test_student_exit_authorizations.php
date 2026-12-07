<?php

define('SUPPRESS_ERROR_HANDLER', true);
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/../connection/db_config.php';
$migration = require __DIR__ . '/../includes/migrations/list/m233_student_exit_authorizations.php';
$migration($conn);
require_once __DIR__ . '/../includes/StudentExitAuthorizationService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

function exit_auth_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$sessionId = 0;
$classId = 0;
$userId = 0;
$studentIds = [];

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $institutionName = "DEV_TEST_EXIT_AUTH_{$suffix}";
    $email = strtolower($institutionName) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $email);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_EXIT_SESSION_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $sessionId = (int)$conn->insert_id;
    $stmt->close();

    $actorEmail = "dev_test_exit_actor_{$suffix}@example.invalid";
    $password = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, email, institution_id, password, role, is_verified, staff_status) VALUES ('DEV_TEST Exit Authorizer', ?, ?, ?, 'staff', 1, 'active')");
    $stmt->bind_param('sis', $actorEmail, $institutionId, $password);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $userId = (int)$conn->insert_id;
    $stmt->close();

    $className = "DEV_TEST 1st Year {$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $classId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, status, class_name, academic_class_id) VALUES (?, ?, ?, ?, 'Other', 'active', ?, ?)");
    foreach (['TEMP', 'RECUR'] as $label) {
        $roll = "DEV-EXIT-{$label}-{$suffix}";
        $name = "DEV_TEST Exit {$label} Student";
        $stmt->bind_param('iisssi', $institutionId, $sessionId, $roll, $name, $className, $classId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $studentIds[$label] = (int)$stmt->insert_id;
    }
    $stmt->close();

    $service = new StudentExitAuthorizationService($conn, $institutionId, $sessionId);
    $search = $service->searchStudents("DEV-EXIT-TEMP-{$suffix}");
    exit_auth_assert(count($search) === 1 && (int)$search[0]['id'] === $studentIds['TEMP'], 'Student search stays institution and session scoped');

    $temporary = $service->create([
        'student_id' => $studentIds['TEMP'],
        'authorization_type' => 'temporary',
        'reason' => 'DEV_TEST medical appointment',
        'valid_from' => date('Y-m-d\TH:i', strtotime('-1 hour')),
        'valid_until' => date('Y-m-d\TH:i', strtotime('+1 hour')),
        'expected_return_at' => date('Y-m-d\TH:i', strtotime('+3 hours')),
    ], $userId, $actorEmail, false);
    exit_auth_assert(!empty($temporary['success']), 'Authorized user can create a temporary exit pass');

    $duplicateTemporary = $service->create([
        'student_id' => $studentIds['TEMP'],
        'authorization_type' => 'temporary',
        'reason' => 'DEV_TEST medical appointment',
        'valid_from' => date('Y-m-d\TH:i', strtotime('-1 hour')),
        'valid_until' => date('Y-m-d\TH:i', strtotime('+1 hour')),
        'expected_return_at' => date('Y-m-d\TH:i', strtotime('+3 hours')),
    ], $userId, $actorEmail, false);
    exit_auth_assert(
        !empty($duplicateTemporary['success']) && !empty($duplicateTemporary['duplicate']) && (int)$duplicateTemporary['id'] === (int)$temporary['id'],
        'Repeated create request reuses the existing authorization'
    );

    $recurringDenied = $service->create([
        'student_id' => $studentIds['RECUR'],
        'authorization_type' => 'recurring',
        'reason' => 'DEV_TEST recurring transport arrangement',
        'valid_from' => date('Y-m-d\TH:i', strtotime('-1 day')),
        'allowed_weekdays' => [(int)date('N')],
    ], $userId, $actorEmail, false);
    exit_auth_assert(empty($recurringDenied['success']), 'Recurring authorization requires its dedicated permission');

    $recurring = $service->create([
        'student_id' => $studentIds['RECUR'],
        'authorization_type' => 'recurring',
        'reason' => 'DEV_TEST recurring transport arrangement',
        'valid_from' => date('Y-m-d\TH:i', strtotime('-2 days')),
        'allowed_weekdays' => [(int)date('N'), (int)date('N', strtotime('-1 day'))],
    ], $userId, $actorEmail, true);
    exit_auth_assert(!empty($recurring['success']) && $service->findUsableForCheckout($studentIds['RECUR'], date('Y-m-d'), date('H:i:s')) !== null, 'Recurring authorization honors weekday validity');

    $firstRecurringUse = $service->consumeForCheckout((int)$recurring['id'], $studentIds['RECUR'], null, date('Y-m-d'), '10:00:00', $userId);
    $secondRecurringUse = $service->consumeForCheckout((int)$recurring['id'], $studentIds['RECUR'], null, date('Y-m-d'), '11:00:00', $userId);
    exit_auth_assert(!empty($firstRecurringUse['success']) && !empty($secondRecurringUse['success']), 'Recurring authorization supports multiple exits on one valid day');

    $today = date('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, att_date, checkin_time, status, updated_at) VALUES (?, ?, ?, ?, '08:00:00', 'present', DATE_SUB(NOW(), INTERVAL 1 MINUTE))");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentIds['TEMP'], $today);
    $stmt->execute();
    $stmt->close();

    $settings = [
        'enable_scanning' => 1,
        'checkin_start' => '23:59:59',
        'checkin_end' => '23:59:59',
        'late_starts_at' => '23:59:59',
        'checkout_start' => '23:59:59',
        'checkout_end' => '23:59:59',
        'enable_sms' => 0,
        'enable_sms_checkin' => 0,
        'enable_sms_checkout' => 0,
    ];
    $attendance = new AttendanceService($conn, $institutionId, $sessionId, $userId);
    $scan = $attendance->processKioskScan("DEV-EXIT-TEMP-{$suffix}", $today, $settings, 'staff', $actorEmail);
    exit_auth_assert(!empty($scan['success']) && !empty($scan['checkout']) && !empty($scan['exit_authorization']), 'Valid exit pass authorizes checkout outside the normal window: ' . json_encode($scan));

    $stmt = $conn->prepare('SELECT a.status, COUNT(u.id) AS uses, MAX(g.checkout_time) AS checkout_time FROM student_exit_authorizations a LEFT JOIN student_exit_authorization_uses u ON u.authorization_id = a.id LEFT JOIN global_attendance g ON g.student_id = a.student_id AND g.att_date = ? WHERE a.id = ? GROUP BY a.id');
    $stmt->bind_param('si', $today, $temporary['id']);
    $stmt->execute();
    $used = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    exit_auth_assert(($used['status'] ?? '') === 'used' && (int)($used['uses'] ?? 0) === 1 && !empty($used['checkout_time']), 'One-time pass consumption and attendance checkout commit together');

    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, att_date, checkin_time, status) VALUES (?, ?, ?, ?, '08:00:00', 'present')");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentIds['RECUR'], $yesterday);
    $stmt->execute();
    $stmt->close();
    $replay = $attendance->syncOfflineKioskScans([[
        'event_id' => 'a8888888-8888-4888-8888-888888888888',
        'roll_no' => "DEV-EXIT-RECUR-{$suffix}",
        'captured_at' => "$yesterday 10:00:00",
    ]], $settings + ['working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'], 'staff', $actorEmail);
    exit_auth_assert(!empty($replay['results'][0]['checkout']) && !empty($replay['results'][0]['exit_authorization']),
        'An approved early checkout can sync after the capture date');

    $revoked = $service->revoke((int)$recurring['id'], 'DEV_TEST authorization withdrawn', $userId, $actorEmail);
    exit_auth_assert(!empty($revoked['success']) && $service->findUsableForCheckout($studentIds['RECUR'], date('Y-m-d'), date('H:i:s')) === null, 'Revoked recurring authorization is rejected');

    $emergency = $service->create([
        'student_id' => $studentIds['RECUR'],
        'authorization_type' => 'emergency',
        'reason' => 'DEV_TEST urgent family emergency',
        'valid_from' => date('Y-m-d\TH:i', strtotime('-5 minutes')),
        'valid_until' => date('Y-m-d\TH:i', strtotime('+30 minutes')),
    ], $userId, $actorEmail, false);
    $usableEmergency = $service->findUsableForCheckout($studentIds['RECUR'], date('Y-m-d'), date('H:i:s'));
    exit_auth_assert(!empty($emergency['success']) && $usableEmergency !== null, 'Emergency one-time authorization is immediately usable');

    $exitOnlyScan = $attendance->processKioskScan("DEV-EXIT-RECUR-{$suffix}", date('Y-m-d'), $settings, 'staff', $actorEmail);
    exit_auth_assert(
        !empty($exitOnlyScan['success']) && !empty($exitOnlyScan['checkout']) && !empty($exitOnlyScan['exit_only']),
        'Valid emergency authorization records an exit without fabricating a check-in'
    );
    $stmt = $conn->prepare('SELECT attendance_id FROM student_exit_authorization_uses WHERE authorization_id = ? LIMIT 1');
    $stmt->bind_param('i', $emergency['id']);
    $stmt->execute();
    $exitOnlyUse = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    exit_auth_assert(array_key_exists('attendance_id', $exitOnlyUse) && $exitOnlyUse['attendance_id'] === null, 'Exit-only usage keeps attendance linkage null');

    $catalog = file_get_contents(__DIR__ . '/../includes/RolePermissionCatalog.php') ?: '';
    $controller = file_get_contents(__DIR__ . '/../student_management/student_exit_authorizations.php') ?: '';
    $layout = file_get_contents(__DIR__ . '/../student_management/views/attendance/exit_authorizations/layout.php') ?: '';
    exit_auth_assert(str_contains($catalog, 'student_exit_authorizations_recurring'), 'Exit authorization permissions are assignable through RBAC');
    exit_auth_assert(str_contains($controller, "checkPermission('student_exit_authorizations_create')") && str_contains($controller, "checkPermission('student_exit_authorizations_revoke')"), 'Create and revoke actions are independently permission guarded');
    foreach (['allowed_start_time', 'allowed_end_time', 'expected_return_at', 'allowed_weekdays[]', 'notes'] as $advancedField) {
        exit_auth_assert(str_contains($layout, 'name="' . $advancedField . '"'), "Simplified form retains {$advancedField}");
    }
    exit_auth_assert(str_contains($layout, 'id="createExitAuthorizationForm" method="post"'), 'Create form fails safe with POST when JavaScript is unavailable');
    $javascript = file_get_contents(__DIR__ . '/../student_management/assets/js/exit_authorizations.js') ?: '';
    exit_auth_assert(str_contains($javascript, "createForm.dataset.submitting === '1'"), 'Create form blocks duplicate in-flight submissions');

    echo "All student exit authorization checks passed.\n";
} finally {
    if ($institutionId > 0) {
        $conn->query('DELETE FROM student_exit_authorization_uses WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM student_exit_authorizations WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM global_attendance WHERE institution_id = ' . $institutionId);
        $conn->query('DELETE FROM admin_logs WHERE institution_id = ' . $institutionId);
    }
    if ($studentIds) $conn->query('DELETE FROM students WHERE id IN (' . implode(',', array_map('intval', $studentIds)) . ')');
    if ($classId > 0) $conn->query('DELETE FROM academic_classes WHERE id = ' . $classId . ' AND institution_id = ' . $institutionId);
    if ($userId > 0) $conn->query('DELETE FROM users WHERE id = ' . $userId . ' AND institution_id = ' . $institutionId);
    if ($sessionId > 0) $conn->query('DELETE FROM academic_sessions WHERE id = ' . $sessionId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}
