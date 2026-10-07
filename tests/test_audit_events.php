<?php

require_once __DIR__ . '/../connection/db_config.php';
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuditService.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$testDbServer = $servername;
$testDbUsername = $username;
$testDbPassword = $password;

function auditExpect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institution = $conn->query('SELECT id FROM institutions ORDER BY id LIMIT 1')->fetch_assoc();
auditExpect(!empty($institution['id']), 'An institution is available for audit event tests.');
$institutionId = (int)$institution['id'];
$email = 'dev_test_audit_' . bin2hex(random_bytes(4)) . '@scholaraims.test';

$conn->begin_transaction();
try {
    $password = password_hash('DEV_TEST_only', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, blocked, is_verified, staff_status)
                            VALUES (?, 'DEV_TEST_Audit Staff', ?, ?, ?, 'staff', 0, 1, 'active')");
    $username = 'dev_audit_' . bin2hex(random_bytes(3));
    $stmt->bind_param('isss', $institutionId, $email, $username, $password);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $service = new AuditEventService($conn);
    auditExpect($service->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'actor_email' => $email,
        'action_code' => 'DEV_TEST_AUDIT_EVENT',
        'details' => 'Changed setting; password=should-never-appear',
        'target_type' => 'test',
        'target_id' => '1',
        'severity' => 'warning',
        'changes' => ['status' => ['before' => 'old', 'after' => 'new'], 'api_token' => 'secret-value'],
        'idempotency_key' => 'dev-test-audit-' . $username,
    ]), 'Canonical audit event can be recorded.');

    $stmt = $conn->prepare("SELECT * FROM audit_events WHERE institution_id = ? AND actor_user_id = ? AND action_code = 'DEV_TEST_AUDIT_EVENT' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('ii', $institutionId, $userId);
    $stmt->execute();
    $event = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    auditExpect(($event['actor_category'] ?? '') === 'staff', 'Actor is classified from its role snapshot.');
    auditExpect(($event['actor_name_snapshot'] ?? '') === 'DEV_TEST_Audit Staff', 'Actor name is snapshotted.');
    auditExpect(($event['actor_identifier_snapshot'] ?? '') === $email, 'Known actor email is retained as a full immutable snapshot.');
    auditExpect(!str_contains((string)$event['actor_identifier_masked'], 'dev_test_audit_'), 'A masked fallback is retained for unresolved display.');
    auditExpect(!str_contains((string)$event['details'], 'should-never-appear'), 'Sensitive detail values are redacted.');
    auditExpect(!empty($event['request_id']), 'Audit event has a request correlation ID.');
    auditExpect(($event['severity'] ?? '') === 'warning', 'Audit event retains validated severity.');
    auditExpect(str_contains((string)($event['changes_json'] ?? ''), '"before":"old"'), 'Audit event retains structured changes.');
    auditExpect(!str_contains((string)($event['changes_json'] ?? ''), 'secret-value'), 'Structured audit changes redact secret fields.');

    auditExpect(logAdminAction(
        $conn,
        $institutionId,
        'system-cli',
        'DEV_TEST_SYSTEM_TASK',
        'Completed a test maintenance task.'
    ), 'Maintenance helpers record an explicit first-class system actor.');
    $systemEvent = $conn->query("SELECT actor_category, actor_name_snapshot, actor_identifier_snapshot, actor_role_snapshot
        FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'DEV_TEST_SYSTEM_TASK' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    auditExpect(($systemEvent['actor_category'] ?? '') === 'system', 'System task is not classified as an unknown human.');
    auditExpect(($systemEvent['actor_name_snapshot'] ?? '') === 'System CLI', 'System task retains its worker identity.');
    auditExpect(($systemEvent['actor_identifier_snapshot'] ?? '') === 'system-cli', 'System identity is retained as immutable evidence.');
    auditExpect(($systemEvent['actor_role_snapshot'] ?? '') === 'system', 'System task has the system role snapshot.');
    auditExpect($service->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'actor_email' => $email,
        'action_code' => 'DEV_TEST_AUDIT_EVENT',
        'idempotency_key' => 'dev-test-audit-' . $username,
    ]), 'An idempotent replay is accepted without a duplicate event.');
    $duplicateCount = $conn->query("SELECT COUNT(*) AS total FROM audit_events WHERE idempotency_key = '" . $conn->real_escape_string('dev-test-audit-' . $username) . "'")->fetch_assoc();
    auditExpect((int)($duplicateCount['total'] ?? 0) === 1, 'Idempotency key prevents duplicate audit rows.');

    $staffView = AuditService::getAuditData($conn, $institutionId, 'activity', 'DEV_TEST_AUDIT_EVENT');
    $sensitiveStaffView = AuditService::getAuditData($conn, $institutionId, 'activity', 'DEV_TEST_AUDIT_EVENT', '', 1, 20, '', false, true);
    $adminView = AuditService::getAuditData($conn, $institutionId, 'admin', 'DEV_TEST_AUDIT_EVENT');
    auditExpect($staffView['total_records'] === 1, 'Staff event appears in Staff & User Activity.');
    auditExpect($adminView['total_records'] === 0, 'Staff event is excluded from Admin Activity.');
    auditExpect(($staffView['logs'][0]['actor_identifier'] ?? '') !== $email, 'Restricted audit queries return only a masked account identifier.');
    auditExpect(($sensitiveStaffView['logs'][0]['actor_identifier'] ?? '') === $email, 'Sensitive-data permission returns the full account email.');
    $filteredStaffView = AuditService::getAuditData(
        $conn,
        $institutionId,
        'activity',
        '',
        '',
        1,
        20,
        '',
        false,
        false,
        ['date_from' => date('Y-m-d'), 'date_to' => date('Y-m-d'), 'module' => 'dev', 'outcome' => 'success', 'severity' => 'warning']
    );
    auditExpect($filteredStaffView['total_records'] === 1, 'Indexed date, module, outcome, and severity filters find the expected tenant event.');
    $invalidFilterView = AuditService::getAuditData($conn, $institutionId, 'activity', 'DEV_TEST_AUDIT_EVENT', '', 1, 20, '', false, false, [
        'date_from' => '2026-02-30',
        'outcome' => 'not-a-real-outcome',
    ]);
    auditExpect($invalidFilterView['filters']['date_from'] === '' && $invalidFilterView['filters']['outcome'] === '', 'Invalid filter values fail closed to an empty validated filter.');

    $unknownIdentifier = 'DEV_TEST_unknown_' . bin2hex(random_bytes(4)) . '@example.invalid';
    auditExpect((new AuthenticationEventService($conn))->record([
        'identifier' => $unknownIdentifier,
        'actor_category' => 'unknown',
        'event_type' => 'login_attempt',
        'outcome' => 'failure',
        'reason_code' => 'invalid_credentials',
        'ip_address' => '203.0.113.222',
    ]), 'Unresolved platform authentication event can be recorded safely.');
    $tenantOnlyUnknown = AuditService::getAuditData($conn, $institutionId, 'login', '', '', 1, 20, 'unknown');
    $platformUnknown = AuditService::getAuditData($conn, $institutionId, 'login', '', '', 1, 20, 'unknown', true);
    auditExpect($platformUnknown['total_records'] > $tenantOnlyUnknown['total_records'], 'Only explicit platform scope adds unresolved attempts for super-admin callers.');

    auditExpect((new AuthenticationEventService($conn))->record([
        'institution_id' => $institutionId,
        'user_id' => $userId,
        'identifier' => $email,
        'actor_category' => 'user_admin',
        'role_snapshot' => 'staff',
        'event_type' => 'login_success',
        'outcome' => 'success',
        'reason_code' => 'authenticated',
    ]), 'Tenant authentication event can be recorded for the combined activity view.');
    $allView = AuditService::getAuditData($conn, $institutionId, 'all', '', '', 1, 100, '', false, false, [], 100, [], true);
    $allSources = array_unique(array_column($allView['logs'], '_event_source'));
    auditExpect(in_array('audit', $allSources, true) && in_array('authentication', $allSources, true), 'All Activity merges authorized audit and authentication events.');
    auditExpect(isset($allView['logs'][0]['_cursor_id']), 'All Activity exposes a stable merged-stream cursor key.');

    $catalog = file_get_contents(__DIR__ . '/../includes/RolePermissionCatalog.php');
    auditExpect(!preg_match("/'accountant'[\\s\\S]{0,180}'perms'\s*=>\s*'[^']*audit_logs/", $catalog), 'Accountant defaults no longer expose institution-wide audit logs.');
    foreach (['audit_admin_activity', 'audit_staff_activity', 'audit_student_activity', 'audit_authentication', 'audit_sensitive_data', 'audit_export', 'audit_system_events'] as $permission) {
        auditExpect(str_contains($catalog, "'{$permission}'"), "Granular {$permission} permission is registered.");
    }
    $writerHealth = $service->writerHealth($institutionId);
    auditExpect(isset($writerHealth['healthy'], $writerHealth['open_failures']), 'Audit writer health is queryable without exposing event contents.');

    $serverSnapshot = [
        'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'] ?? null,
        'HTTP_X_FORWARDED_FOR' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        'HTTP_CF_CONNECTING_IP' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
    ];
    $_SERVER['REMOTE_ADDR'] = '198.51.100.10';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.44';
    unset($_SERVER['HTTP_CF_CONNECTING_IP']);
    auditExpect(getUserIP() === '198.51.100.10', 'Untrusted clients cannot spoof audit IPs with forwarding headers.');
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    auditExpect(getUserIP() === '203.0.113.44', 'Forwarded client IP is accepted only from a trusted proxy.');
    foreach ($serverSnapshot as $key => $value) {
        if ($value === null) {
            unset($_SERVER[$key]);
        } else {
            $_SERVER[$key] = $value;
        }
    }

    for ($index = 1; $index <= 7; $index++) {
        auditExpect($service->record([
            'institution_id' => $institutionId,
            'actor_user_id' => $userId,
            'actor_email' => $email,
            'action_code' => 'DEV_TEST_CURSOR_EVENT',
            'module' => 'dev',
            'target_type' => 'cursor_test',
            'target_id' => (string)$index,
            'idempotency_key' => 'dev-test-cursor-' . $username . '-' . $index,
        ]), "Cursor fixture {$index} can be recorded.");
    }
    $cursorPageOne = AuditService::getAuditData(
        $conn, $institutionId, 'activity', 'DEV_TEST_CURSOR_EVENT', '', 1, 5, '', false, false, [], 100, [], true
    );
    auditExpect(count($cursorPageOne['logs']) === 5 && $cursorPageOne['has_next'] && !$cursorPageOne['has_previous'], 'First seek page exposes only a next cursor.');
    $cursorPageTwo = AuditService::getAuditData(
        $conn, $institutionId, 'activity', 'DEV_TEST_CURSOR_EVENT', '', 1, 5, '', false, false, [], 100, $cursorPageOne['next_cursor'], true
    );
    $firstIds = array_column($cursorPageOne['logs'], 'id');
    $secondIds = array_column($cursorPageTwo['logs'], 'id');
    auditExpect(count($cursorPageTwo['logs']) === 2 && $cursorPageTwo['has_previous'] && !$cursorPageTwo['has_next'], 'Last seek page exposes only a previous cursor.');
    auditExpect(array_intersect($firstIds, $secondIds) === [], 'Seek pages do not duplicate events.');
    $cursorBack = AuditService::getAuditData(
        $conn, $institutionId, 'activity', 'DEV_TEST_CURSOR_EVENT', '', 1, 5, '', false, false, [], 100, $cursorPageTwo['previous_cursor'], true
    );
    auditExpect(array_column($cursorBack['logs'], 'id') === $firstIds, 'Previous seek cursor returns the stable preceding page.');
    $oldestFirst = AuditService::getAuditData(
        $conn, $institutionId, 'activity', 'DEV_TEST_CURSOR_EVENT', '', 1, 5, '', false, false, ['sort_order' => 'oldest'], 100, [], true
    );
    $oldestIds = array_map('intval', array_column($oldestFirst['logs'], 'id'));
    $sortedOldestIds = $oldestIds;
    sort($sortedOldestIds, SORT_NUMERIC);
    auditExpect($oldestIds === $sortedOldestIds, 'Controlled oldest-first sorting retains ID as the deterministic tie-breaker.');

    // Tests for AuditEventService::computeSubjectRef() fail-closed validation and determinism
    $refBase = AuditEventService::computeSubjectRef($institutionId, 'user', $userId);
    auditExpect(strlen($refBase) === 64 && preg_match('/^[0-9a-f]{64}$/', $refBase) === 1, 'computeSubjectRef returns identical 64-character lowercase hexadecimal output.');
    $refRepeat = AuditEventService::computeSubjectRef($institutionId, 'user', $userId);
    auditExpect($refBase === $refRepeat, 'Identical inputs return identical subject_ref values deterministically.');

    $refDiffTenant = AuditEventService::computeSubjectRef($institutionId + 999, 'user', $userId);
    auditExpect($refBase !== $refDiffTenant, 'Changing tenant affects the subject_ref result.');

    $refDiffType = AuditEventService::computeSubjectRef($institutionId, 'student', $userId);
    auditExpect($refBase !== $refDiffType, 'Changing subject type affects the subject_ref result.');

    $refDiffId = AuditEventService::computeSubjectRef($institutionId, 'user', $userId + 1);
    auditExpect($refBase !== $refDiffId, 'Changing subject ID affects the subject_ref result.');

    $refNormalized = AuditEventService::computeSubjectRef($institutionId, ' USER ', $userId);
    auditExpect($refBase === $refNormalized, 'Subject type is consistently normalized (trimmed and lowercased).');

    $inst0Failed = false;
    try {
        AuditEventService::computeSubjectRef(0, 'user', $userId);
    } catch (InvalidArgumentException) {
        $inst0Failed = true;
    }
    auditExpect($inst0Failed, 'computeSubjectRef fails closed with InvalidArgumentException when institution ID is 0.');

    $subj0Failed = false;
    try {
        AuditEventService::computeSubjectRef($institutionId, 'user', 0);
    } catch (InvalidArgumentException) {
        $subj0Failed = true;
    }
    auditExpect($subj0Failed, 'computeSubjectRef fails closed with InvalidArgumentException when subject ID is 0.');

    $invalidTypeFailed = false;
    try {
        AuditEventService::computeSubjectRef($institutionId, 'invoice', $userId);
    } catch (InvalidArgumentException) {
        $invalidTypeFailed = true;
    }
    auditExpect($invalidTypeFailed, 'computeSubjectRef fails closed with InvalidArgumentException for unsupported subject type.');

    $directWrites = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../includes')) as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $path = $file->getPathname();
        if (str_contains($path, DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR)) continue;
        if (basename($path) === 'audit_helpers.php') continue;
        if (preg_match('/INSERT\s+INTO\s+admin_logs/i', file_get_contents($path))) $directWrites[] = $path;
    }
    auditExpect($directWrites === [], 'Application services do not bypass the canonical audit writer.');

    $temporaryDatabase = 'dev_test_audit_unavailable_' . bin2hex(random_bytes(4));
    $adminConn = new mysqli($testDbServer, $testDbUsername, $testDbPassword);
    auditExpect($adminConn->query("CREATE DATABASE `{$temporaryDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"), 'Temporary unavailable-source database was created.');
    try {
        $isolatedConn = new mysqli($testDbServer, $testDbUsername, $testDbPassword, $temporaryDatabase);
        $unavailable = AuditService::getAuditData($isolatedConn, 1, 'admin');
        auditExpect(($unavailable['source_available'] ?? true) === false, 'Missing audit source is reported explicitly instead of appearing as empty history.');
        $emptyStateView = file_get_contents(__DIR__ . '/../student_management/views/audit_logs/table_panel.php');
        auditExpect(
            str_contains($emptyStateView, 'Audit source temporarily unavailable')
                && str_contains($emptyStateView, 'No events match these filters')
                && str_contains($emptyStateView, 'No recorded events yet')
                && str_contains($emptyStateView, 'Audit recording requires attention'),
            'Audit UI has distinct unavailable, filtered, empty-history, and writer-failure states.'
        );
        $isolatedConn->close();
    } finally {
        $adminConn->query("DROP DATABASE IF EXISTS `{$temporaryDatabase}`");
        $adminConn->close();
    }
} finally {
    $conn->rollback();
}

echo "Audit event tests completed.\n";
