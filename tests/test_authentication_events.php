<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/AuthenticationEventService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/AuthSessionService.php';

function auth_event_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = (int)($conn->query('SELECT id FROM institutions ORDER BY id LIMIT 1')->fetch_assoc()['id'] ?? 0);
auth_event_assert($institutionId > 0, 'An institution is available for authentication event tests.');

$suffix = strtolower(bin2hex(random_bytes(5)));
$email = "dev_test_auth_{$suffix}@example.invalid";
$username = "dev_test_auth_{$suffix}";
$unknown = "dev_test_unknown_{$suffix}@example.invalid";
$password = 'DEV_TEST_AuthEvent_42!';
$ips = ['198.51.100.41', '198.51.100.42', '198.51.100.43'];
$userId = 0;

try {
    $events = new AuthenticationEventService($conn);
    auth_event_assert($events->isAvailable(), 'Canonical authentication_events schema is available.');

    $insert = $conn->prepare("INSERT INTO users
        (institution_id, name, email, username, password, role, is_verified, blocked, staff_status)
        VALUES (?, 'DEV_TEST Authentication Event', ?, ?, ?, 'staff', 1, 0, 'active')");
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $insert->bind_param('isss', $institutionId, $email, $username, $passwordHash);
    auth_event_assert($insert->execute(), 'Authentication test account was created.');
    $userId = (int)$insert->insert_id;
    $insert->close();

    $_SESSION['captcha_answer'] = 42;
    $_SERVER['HTTP_USER_AGENT'] = 'DEV_TEST Authentication Agent';
    $auth = new AuthService($conn);
    $security = new SecurityHelper($conn);

    $_SERVER['REMOTE_ADDR'] = $ips[0];
    $unknownResult = $auth->attemptLogin($unknown, 'WrongPassword!42', '42', $security);
    auth_event_assert(($unknownResult['success'] ?? true) === false, 'Unknown-account login is rejected.');

    $unknownStmt = $conn->prepare("SELECT identifier_masked, identifier_hash, actor_category, outcome, reason_code
        FROM authentication_events WHERE ip_address = ? ORDER BY id DESC LIMIT 1");
    $unknownStmt->bind_param('s', $ips[0]);
    $unknownStmt->execute();
    $unknownEvent = $unknownStmt->get_result()->fetch_assoc() ?: [];
    $unknownStmt->close();
    auth_event_assert(($unknownEvent['actor_category'] ?? '') === 'unknown', 'Unknown attempt remains classified as unknown.');
    auth_event_assert(($unknownEvent['outcome'] ?? '') === 'failure' && ($unknownEvent['reason_code'] ?? '') === 'invalid_credentials', 'Unknown failure has a structured outcome and reason.');
    auth_event_assert(($unknownEvent['identifier_masked'] ?? '') !== $unknown && strlen((string)($unknownEvent['identifier_hash'] ?? '')) === 64, 'Unknown identifier is masked and correlated by keyed hash.');

    $_SERVER['REMOTE_ADDR'] = $ips[1];
    $wrongResult = $auth->attemptLogin($email, 'WrongPassword!42', '42', $security);
    auth_event_assert(($wrongResult['success'] ?? true) === false, 'Known-account invalid password is rejected.');
    // Equal operands in the subtraction challenge produce a valid zero.
    $_SESSION['captcha_answer'] = 0;
    $successResult = $auth->attemptLogin($email, $password, '0', $security);
    $_SESSION['captcha_answer'] = 42;
    auth_event_assert(($successResult['success'] ?? false) === true, 'Known-account valid password succeeds.');
    $sessionResult = (new AuthSessionService($conn))->establish($successResult, $security);
    auth_event_assert(($sessionResult['success'] ?? false) === true, 'Successful authentication establishes the canonical active session.');

    $knownStmt = $conn->prepare("SELECT event_type, outcome, reason_code, institution_id, actor_category, user_id
        FROM authentication_events WHERE user_id = ? ORDER BY id ASC");
    $knownStmt->bind_param('i', $userId);
    $knownStmt->execute();
    $knownEvents = $knownStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $knownStmt->close();
    auth_event_assert(count($knownEvents) === 2, 'Known account receives one failure and one final success event.');
    auth_event_assert(($knownEvents[0]['outcome'] ?? '') === 'failure' && ($knownEvents[1]['event_type'] ?? '') === 'login_success', 'Authentication event ordering is truthful.');
    auth_event_assert((int)($knownEvents[1]['institution_id'] ?? 0) === $institutionId && ($knownEvents[1]['actor_category'] ?? '') === 'user_admin', 'Successful event is directly tenant-scoped and actor-classified.');

    $legacy = $conn->prepare("SELECT COUNT(*) AS total FROM activity_logs WHERE user_id = ? AND action IN ('Login', 'Login 2FA')");
    $legacy->bind_param('i', $userId);
    $legacy->execute();
    $legacyCount = (int)($legacy->get_result()->fetch_assoc()['total'] ?? -1);
    $legacy->close();
    auth_event_assert($legacyCount === 0, 'Login is not duplicated into the legacy business activity stream.');

    $_SERVER['REMOTE_ADDR'] = $ips[2];
    $throttleIdentifier = "dev_test_throttle_{$suffix}@example.invalid";
    for ($i = 0; $i < 5; $i++) {
        auth_event_assert($events->record([
            'identifier' => $throttleIdentifier,
            'ip_address' => $ips[2],
            'event_type' => 'login_attempt',
            'authentication_stage' => 'password',
            'outcome' => 'failure',
            'reason_code' => 'invalid_credentials',
        ]), 'Throttle fixture event was recorded.');
    }
    auth_event_assert(!$security->checkLoginThrottle($ips[2], $throttleIdentifier), 'Five failures activate the canonical login throttle.');

    $captchaIdentifier = "dev_test_captcha_{$suffix}@example.invalid";
    for ($i = 0; $i < 12; $i++) {
        auth_event_assert($events->record([
            'identifier' => $captchaIdentifier,
            'ip_address' => $ips[2],
            'event_type' => 'login_attempt',
            'authentication_stage' => 'captcha',
            'outcome' => 'failure',
            'reason_code' => 'captcha_failed',
        ]), 'CAPTCHA fixture event was recorded.');
    }
    auth_event_assert($security->checkLoginThrottle($ips[2], $captchaIdentifier, 10, 60), 'CAPTCHA mistakes do not consume password attempts.');

    $friendlyIdentifier = "dev_test_friendly_throttle_{$suffix}@example.invalid";
    for ($i = 0; $i < 9; $i++) {
        auth_event_assert($events->record([
            'identifier' => $friendlyIdentifier,
            'ip_address' => $ips[2],
            'event_type' => 'login_attempt',
            'authentication_stage' => 'password',
            'outcome' => 'failure',
            'reason_code' => 'invalid_credentials',
        ]), 'Friendly throttle fixture event was recorded.');
    }
    auth_event_assert($security->checkLoginThrottle($ips[2], $friendlyIdentifier, 10, 60), 'Nine credential failures remain below the login threshold.');
    auth_event_assert($events->record([
        'identifier' => $friendlyIdentifier,
        'ip_address' => $ips[2],
        'event_type' => 'login_attempt',
        'authentication_stage' => 'password',
        'outcome' => 'failure',
        'reason_code' => 'invalid_credentials',
    ]), 'Tenth friendly throttle fixture event was recorded.');
    auth_event_assert(!$security->checkLoginThrottle($ips[2], $friendlyIdentifier, 10, 60), 'Ten credential failures activate the login throttle.');

    $authSource = file_get_contents(__DIR__ . '/../includes/AuthService.php');
    $securitySource = file_get_contents(__DIR__ . '/../includes/SecurityHelper.php');
    auth_event_assert(!str_contains($authSource, 'INSERT INTO user_logins'), 'Dead user_logins writer is removed.');
    auth_event_assert(!str_contains($securitySource, 'ip-api.com'), 'Authentication logging performs no external GeoIP request.');
} finally {
    if ($userId > 0) {
        $deleteSessions = $conn->prepare('DELETE FROM active_login_sessions WHERE owner_user_id = ?');
        $deleteSessions->bind_param('i', $userId);
        $deleteSessions->execute();
        $deleteSessions->close();

        $deleteAlerts = $conn->prepare('DELETE FROM security_alerts WHERE subject_user_id = ?');
        $deleteAlerts->bind_param('i', $userId);
        $deleteAlerts->execute();
        $deleteAlerts->close();

        $deleteEvents = $conn->prepare('DELETE FROM authentication_events WHERE user_id = ?');
        $deleteEvents->bind_param('i', $userId);
        $deleteEvents->execute();
        $deleteEvents->close();

        $deleteUser = $conn->prepare('DELETE FROM users WHERE id = ?');
        $deleteUser->bind_param('i', $userId);
        $deleteUser->execute();
        $deleteUser->close();
    }
    $placeholders = implode(',', array_fill(0, count($ips), '?'));
    $cleanup = $conn->prepare("DELETE FROM authentication_events WHERE ip_address IN ({$placeholders})");
    $cleanup->bind_param('sss', $ips[0], $ips[1], $ips[2]);
    $cleanup->execute();
    $cleanup->close();
}

echo "Authentication event tests completed.\n";

