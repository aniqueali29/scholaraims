<?php

define('SUPPRESS_ERROR_HANDLER', true);
require __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditRetentionService.php';

function retentionExpect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$database = 'scholaraims_dev_test_audit_retention_' . getmypid();
if (!preg_match('/^scholaraims_dev_test_audit_retention_[0-9]+$/', $database)) {
    throw new RuntimeException('Unsafe temporary database name.');
}
$test = new mysqli($servername, $username, $password);
if ($test->connect_error) throw new RuntimeException('Could not connect for audit retention test.');

try {
    $test->query("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $test->select_db($database);
    $test->query('CREATE TABLE users (id INT PRIMARY KEY, institution_id INT NOT NULL, name VARCHAR(150), email VARCHAR(255), username VARCHAR(255), role VARCHAR(50))');
    $test->query('CREATE TABLE students (id INT PRIMARY KEY, institution_id INT NOT NULL, email VARCHAR(255), username VARCHAR(255))');
    $test->query("CREATE TABLE audit_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, actor_category VARCHAR(20) NOT NULL,
        actor_user_id INT NULL, actor_student_id INT NULL, actor_name_snapshot VARCHAR(150) NOT NULL,
        actor_identifier_snapshot VARCHAR(255) NULL, actor_identifier_masked VARCHAR(255) NOT NULL,
        actor_role_snapshot VARCHAR(50) NULL, action_code VARCHAR(100) NOT NULL, module VARCHAR(50) NOT NULL,
        target_type VARCHAR(50) NULL, target_id VARCHAR(100) NULL, target_label VARCHAR(255) NULL,
        outcome VARCHAR(20) NOT NULL DEFAULT 'success', severity VARCHAR(10) NOT NULL DEFAULT 'info',
        summary VARCHAR(500) NULL, details TEXT NULL, changes_json LONGTEXT NULL, metadata_json LONGTEXT NULL,
        ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0', user_agent VARCHAR(512) NOT NULL DEFAULT 'Unknown',
        request_id VARCHAR(64) NOT NULL, idempotency_key VARCHAR(128) NULL, source_table VARCHAR(40) NULL,
        source_id BIGINT NULL, integrity_hash VARCHAR(64) NULL, integrity_version VARCHAR(16) NULL DEFAULT 'v2',
        subject_ref CHAR(64) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_audit_source (source_table, source_id), UNIQUE KEY uq_audit_idempotency (institution_id, idempotency_key)
    ) ENGINE=InnoDB");
    $test->query("CREATE TABLE authentication_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NULL, scope VARCHAR(30), actor_category VARCHAR(30),
        user_id INT NULL, student_id INT NULL, role_snapshot VARCHAR(50) NULL, identifier_masked VARCHAR(255),
        identifier_snapshot VARCHAR(255) NULL, identifier_hash CHAR(64), event_type VARCHAR(50), authentication_stage VARCHAR(30),
        outcome VARCHAR(20), reason_code VARCHAR(64), ip_address VARCHAR(45), user_agent VARCHAR(512), session_hash CHAR(64) NULL,
        request_id VARCHAR(64), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NULL,
        source_table VARCHAR(40) NULL, source_id BIGINT NULL, subject_ref CHAR(64) NULL,
        integrity_hash VARCHAR(64) NULL, integrity_version VARCHAR(32) NULL DEFAULT 'v4',
        provenance_status VARCHAR(32) NULL DEFAULT 'live_canonical'
    ) ENGINE=InnoDB");
    $test->query("CREATE TABLE audit_writer_health (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL, failure_source VARCHAR(50), error_code INT,
        failure_count BIGINT UNSIGNED DEFAULT 1, first_failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, recovered_at TIMESTAMP NULL, last_request_id VARCHAR(64),
        last_error_summary VARCHAR(255), UNIQUE KEY uq_audit_writer_failure (institution_id, failure_source, error_code)
    ) ENGINE=InnoDB");
    $test->query("CREATE TABLE active_login_sessions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL,
        ended_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $test->query("CREATE TABLE security_alerts (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL,
        status ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
        resolved_at DATETIME NULL, legal_hold TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $test->query("CREATE TABLE quiz_violation_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, institution_id INT NOT NULL,
        expires_at DATETIME NOT NULL
    ) ENGINE=InnoDB");

    $migration = require __DIR__ . '/../includes/migrations/list/m172_audit_retention_policy.php';
    retentionExpect($migration($test) === true && $migration($test) === true, 'Retention migration is idempotent.');
    $integrityMigration = require __DIR__ . '/../includes/migrations/list/m185_audit_integrity_v3_and_ledger_state.php';
    retentionExpect($integrityMigration($test) === true, 'Ledger checkpoint migration is available.');
    $actorBindingMigration = require __DIR__ . '/../includes/migrations/list/m186_audit_integrity_v4_actor_binding.php';
    retentionExpect($actorBindingMigration($test) === true, 'V4 actor-binding migration is available.');

    $old = (new DateTimeImmutable('-800 days'))->format('Y-m-d H:i:s');
    $insertAudit = $test->prepare("INSERT INTO audit_events
        (institution_id, actor_category, actor_name_snapshot, actor_identifier_masked, action_code, module, severity,
         retention_class, legal_hold, request_id, created_at) VALUES (1, 'staff', 'Test', 'te***@example.test', ?, 'test',
         'info', 'operational', ?, ?, ?)");
    foreach ([['DEV_TEST_EXPIRED', 0, 'expired', $old], ['DEV_TEST_HELD', 1, 'held', $old], ['DEV_TEST_RECENT', 0, 'recent', date('Y-m-d H:i:s')]] as [$action, $hold, $request, $created]) {
        $insertAudit->bind_param('siss', $action, $hold, $request, $created);
        $insertAudit->execute();
    }
    $insertAudit->close();
    $auditRows = $test->query('SELECT * FROM audit_events WHERE institution_id = 1 ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    $hashUpdate = $test->prepare("UPDATE audit_events SET integrity_hash = ?, integrity_version = 'v4' WHERE id = ?");
    foreach ($auditRows as $auditRow) {
        $hash = AuditEventService::computeIntegrityHash($auditRow, null, 'v4');
        $rowId = (int)$auditRow['id'];
        $hashUpdate->bind_param('si', $hash, $rowId);
        $hashUpdate->execute();
    }
    $hashUpdate->close();
    retentionExpect((new AuditEventService($test))->createLedgerCheckpoint(1) !== null, 'Verified ledger baseline established.');
    $test->query("INSERT INTO authentication_events
        (institution_id, scope, actor_category, identifier_masked, identifier_hash, event_type, authentication_stage,
         outcome, reason_code, ip_address, user_agent, request_id, created_at, legal_hold)
        VALUES (1, 'tenant', 'unknown', 'x***', REPEAT('a',64), 'login_attempt', 'password', 'failure', 'invalid_credentials',
        '127.0.0.1', 'Test', 'expired-auth', '{$old}', 0),
        (1, 'tenant', 'unknown', 'x***', REPEAT('b',64), 'login_attempt', 'password', 'failure', 'invalid_credentials',
        '127.0.0.1', 'Test', 'held-auth', '{$old}', 1)");
    $test->query("INSERT INTO active_login_sessions (institution_id, ended_at) VALUES
        (1, '{$old}'), (1, NULL), (2, '{$old}')");
    $test->query("INSERT INTO security_alerts (institution_id, status, resolved_at, legal_hold) VALUES
        (1, 'resolved', '{$old}', 0), (1, 'resolved', '{$old}', 1),
        (1, 'open', NULL, 0), (2, 'resolved', '{$old}', 0)");
    $test->query("INSERT INTO quiz_violation_events (institution_id, expires_at) VALUES
        (1, '{$old}'), (1, DATE_ADD(NOW(), INTERVAL 1 DAY)), (2, '{$old}')");

    $result = (new AuditRetentionService($test))->apply(1, 100);
    retentionExpect($result['audit_events'] === 1 && $result['authentication_events'] === 1, 'Expired events are removed in bounded batches.');
    retentionExpect($result['login_sessions'] === 1, 'Only expired, ended tenant login sessions are removed.');
    retentionExpect($result['security_alerts'] === 1, 'Only expired, resolved, non-held tenant security alerts are removed.');
    retentionExpect($result['quiz_violation_events'] === 1, 'Only expired tenant quiz incidents are removed.');
    retentionExpect((int)$test->query('SELECT COUNT(*) c FROM active_login_sessions')->fetch_assoc()['c'] === 2, 'Active and cross-tenant login sessions are preserved.');
    retentionExpect((int)$test->query('SELECT COUNT(*) c FROM security_alerts')->fetch_assoc()['c'] === 3, 'Open, held, and cross-tenant security alerts are preserved.');
    retentionExpect((int)$test->query('SELECT COUNT(*) c FROM quiz_violation_events')->fetch_assoc()['c'] === 2, 'Unexpired and cross-tenant quiz incidents are preserved.');
    retentionExpect((int)$test->query("SELECT COUNT(*) c FROM audit_events WHERE action_code = 'DEV_TEST_HELD'")->fetch_assoc()['c'] === 1, 'Business-event legal hold prevents deletion.');
    retentionExpect((int)$test->query("SELECT COUNT(*) c FROM authentication_events WHERE request_id = 'held-auth'")->fetch_assoc()['c'] === 1, 'Authentication-event legal hold prevents deletion.');
    retentionExpect((int)$test->query("SELECT COUNT(*) c FROM audit_events WHERE action_code = 'AUDIT_RETENTION_APPLIED'")->fetch_assoc()['c'] === 1, 'Retention cleanup records evidence in the same transaction.');
} finally {
    $test->select_db('information_schema');
    $test->query("DROP DATABASE IF EXISTS `{$database}`");
    $test->close();
}

echo "Audit retention tests completed.\n";
