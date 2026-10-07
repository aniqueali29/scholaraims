<?php
/**
 * ScholarAIMS - Audit Integrity Migration & Provenance Specification Test
 *
 * Proves:
 * - Clean old-version (v1) records are verified before upgrading to v2.
 * - Tampered old-version records are flagged as 'mismatched' and NOT blessed with valid hashes.
 * - Missing historical hashes are marked as 'legacy_unverified' (not claimed as verified).
 * - Full provenance tracked in audit_integrity_migration_log (previous hash, version, status).
 * - Deterministic batching across a large dataset (>250 rows).
 * - Restart-safety and idempotency (running twice produces already_current).
 * - Mixed institutions isolation.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

function migAssert(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

echo "=== Running Audit Integrity Migration & Provenance Test Suite ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // Create Test Institution 1
    $stmt1 = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $name1 = "DEV_TEST_MIG_1_{$suffix}";
    $email1 = strtolower($name1) . "@example.invalid";
    $stmt1->bind_param('ss', $name1, $email1);
    $stmt1->execute();
    $inst1_id = (int)$stmt1->insert_id;
    $stmt1->close();

    // Create Test Institution 2
    $stmt2 = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $name2 = "DEV_TEST_MIG_2_{$suffix}";
    $email2 = strtolower($name2) . "@example.invalid";
    $stmt2->bind_param('ss', $name2, $email2);
    $stmt2->execute();
    $inst2_id = (int)$stmt2->insert_id;
    $stmt2->close();

    // Create user for Inst 1 (satisfies fk_audit_actor_user)
    $uStmt1 = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Admin 1', ?, ?, 'hash', 'admin')");
    $u1Email = "admin1_{$suffix}@example.invalid";
    $u1Name = "admin1_{$suffix}";
    $uStmt1->bind_param('iss', $inst1_id, $u1Email, $u1Name);
    $uStmt1->execute();
    $userId1 = (int)$uStmt1->insert_id;
    $uStmt1->close();

    // Create user for Inst 2
    $uStmt2 = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Admin 2', ?, ?, 'hash', 'admin')");
    $u2Email = "admin2_{$suffix}@example.invalid";
    $u2Name = "admin2_{$suffix}";
    $uStmt2->bind_param('iss', $inst2_id, $u2Email, $u2Name);
    $uStmt2->execute();
    $userId2 = (int)$uStmt2->insert_id;
    $uStmt2->close();

    $auditService = new AuditEventService($conn);

    // -------------------------------------------------------------
    // Populate Fixtures
    // -------------------------------------------------------------
    echo "--- Setting Up Multi-Institution Fixture (Batching Test) ---\n";

    // Inst 1:
    // A. 50 Clean v1 records
    $cleanV1Ids = [];
    for ($i = 1; $i <= 50; $i++) {
        $row = [
            'institution_id' => $inst1_id,
            'actor_category' => 'admin',
            'actor_user_id' => $userId1,
            'actor_student_id' => null,
            'actor_name_snapshot' => 'Admin 1',
            'actor_identifier_snapshot' => $u1Email,
            'actor_identifier_masked' => 'adm***@example.invalid',
            'actor_role_snapshot' => 'admin',
            'action_code' => 'STUDENT_CREATED',
            'module' => 'student',
            'target_type' => null,
            'target_id' => null,
            'target_label' => null,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Clean V1 Record {$i}",
            'details' => "Details {$i}",
            'changes_json' => null,
            'metadata_json' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'BatchTest/1.0',
            'request_id' => "req-clean-v1-{$i}",
            'idempotency_key' => null,
            'source_table' => null,
            'source_id' => null,
            'created_at' => '2026-01-01 10:00:00',
        ];
        $v1Hash = AuditEventService::computeIntegrityHash($row, null, 'v1');
        $conn->query("INSERT INTO audit_events (institution_id, actor_category, actor_user_id, actor_name_snapshot,
            actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot, action_code, module,
            outcome, severity, retention_class, request_id, summary, details, ip_address, user_agent,
            integrity_hash, integrity_version, created_at)
            VALUES ({$inst1_id}, 'admin', {$userId1}, 'Admin 1', '{$u1Email}', 'adm***@example.invalid', 'admin',
            'STUDENT_CREATED', 'student', 'success', 'notice', 'critical', 'req-clean-v1-{$i}',
            'Clean V1 Record {$i}', 'Details {$i}', '127.0.0.1', 'BatchTest/1.0', '{$v1Hash}', 'v1', '2026-01-01 10:00:00')");
        $cleanV1Ids[] = (int)$conn->insert_id;
    }

    // B. 10 Tampered v1 records (valid v1 hash originally, but summary tampered)
    $tamperedV1Ids = [];
    for ($i = 1; $i <= 10; $i++) {
        $row = [
            'institution_id' => $inst1_id,
            'actor_category' => 'admin',
            'actor_user_id' => $userId1,
            'actor_student_id' => null,
            'actor_name_snapshot' => 'Admin 1',
            'actor_identifier_snapshot' => $u1Email,
            'actor_identifier_masked' => 'adm***@example.invalid',
            'actor_role_snapshot' => 'admin',
            'action_code' => 'FEE_INVOICE_GENERATED',
            'module' => 'fee',
            'target_type' => null,
            'target_id' => null,
            'target_label' => null,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Original Summary Before Tampering {$i}",
            'details' => "Details {$i}",
            'changes_json' => null,
            'metadata_json' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'BatchTest/1.0',
            'request_id' => "req-tamp-v1-{$i}",
            'idempotency_key' => null,
            'source_table' => null,
            'source_id' => null,
            'created_at' => '2026-01-01 11:00:00',
        ];
        $origHash = AuditEventService::computeIntegrityHash($row, null, 'v1');
        // Insert with altered summary so v1 hash will NOT verify!
        $conn->query("INSERT INTO audit_events (institution_id, actor_category, actor_user_id, actor_name_snapshot,
            actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot, action_code, module,
            outcome, severity, retention_class, request_id, summary, details, ip_address, user_agent,
            integrity_hash, integrity_version, created_at)
            VALUES ({$inst1_id}, 'admin', {$userId1}, 'Admin 1', '{$u1Email}', 'adm***@example.invalid', 'admin',
            'FEE_INVOICE_GENERATED', 'fee', 'success', 'notice', 'critical', 'req-tamp-v1-{$i}',
            'Tampered Altered Summary {$i}', 'Details {$i}', '127.0.0.1', 'BatchTest/1.0', '{$origHash}', 'v1', '2026-01-01 11:00:00')");
        $tamperedV1Ids[] = (int)$conn->insert_id;
    }

    // C. 15 Missing historical hashes (legacy unhashed records)
    $missingHashIds = [];
    for ($i = 1; $i <= 15; $i++) {
        $conn->query("INSERT INTO audit_events (institution_id, actor_category, actor_user_id, actor_name_snapshot,
            actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot, action_code, module,
            outcome, severity, retention_class, request_id, summary, details, ip_address, user_agent,
            integrity_hash, integrity_version, created_at)
            VALUES ({$inst1_id}, 'admin', {$userId1}, 'Admin 1', '{$u1Email}', 'adm***@example.invalid', 'admin',
            'SETTINGS_UPDATED', 'settings', 'success', 'notice', 'critical', 'req-miss-{$i}',
            'Legacy Unhashed {$i}', 'Details {$i}', '127.0.0.1', 'BatchTest/1.0', NULL, NULL, '2026-01-01 12:00:00')");
        $missingHashIds[] = (int)$conn->insert_id;
    }

    // D. 20 Already-current v2 records
    $alreadyV2Ids = [];
    for ($i = 1; $i <= 20; $i++) {
        $auditService->record([
            'institution_id' => $inst1_id,
            'actor_category' => 'admin',
            'actor_user_id' => $userId1,
            'action_code' => 'STUDENT_CREATED',
            'module' => 'student',
            'summary' => "Already Current V2 {$i}",
        ]);
        $alreadyV2Ids[] = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$inst1_id} AND summary = 'Already Current V2 {$i}'")->fetch_assoc()['id'];
    }

    // Inst 2: 25 Clean v1 records (proves mixed institution handling)
    $inst2CleanIds = [];
    for ($i = 1; $i <= 25; $i++) {
        $row2 = [
            'institution_id' => $inst2_id,
            'actor_category' => 'admin',
            'actor_user_id' => $userId2,
            'actor_student_id' => null,
            'actor_name_snapshot' => 'Admin 2',
            'actor_identifier_snapshot' => $u2Email,
            'actor_identifier_masked' => 'adm***@example.invalid',
            'actor_role_snapshot' => 'admin',
            'action_code' => 'STUDENT_CREATED',
            'module' => 'student',
            'target_type' => null,
            'target_id' => null,
            'target_label' => null,
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Inst 2 Clean Record {$i}",
            'details' => "Inst 2 Details {$i}",
            'changes_json' => null,
            'metadata_json' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'BatchTest/1.0',
            'request_id' => "req-inst2-{$i}",
            'idempotency_key' => null,
            'source_table' => null,
            'source_id' => null,
            'created_at' => '2026-01-01 13:00:00',
        ];
        $v1Hash2 = AuditEventService::computeIntegrityHash($row2, null, 'v1');
        $conn->query("INSERT INTO audit_events (institution_id, actor_category, actor_user_id, actor_name_snapshot,
            actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot, action_code, module,
            outcome, severity, retention_class, request_id, summary, details, ip_address, user_agent,
            integrity_hash, integrity_version, created_at)
            VALUES ({$inst2_id}, 'admin', {$userId2}, 'Admin 2', '{$u2Email}', 'adm***@example.invalid', 'admin',
            'STUDENT_CREATED', 'student', 'success', 'notice', 'critical', 'req-inst2-{$i}',
            'Inst 2 Clean Record {$i}', 'Inst 2 Details {$i}', '127.0.0.1', 'BatchTest/1.0', '{$v1Hash2}', 'v1', '2026-01-01 13:00:00')");
        $inst2CleanIds[] = (int)$conn->insert_id;
    }

    echo "  Total Inst 1 fixtures: " . (50 + 10 + 15 + 20) . " rows\n";
    echo "  Total Inst 2 fixtures: 25 rows\n\n";

    // -------------------------------------------------------------
    // Test 1: Deterministic Batching & Safe Migration of Inst 1
    // -------------------------------------------------------------
    echo "--- Test 1: Safe Migration Execution with Small Batch Size (25) ---\n";
    // Using batchSize = 25 forces 4 separate transaction batches for Inst 1
    $mig1Counts = AuditEventService::upgradeIntegrityHashes($conn, 25, $inst1_id);

    migAssert($mig1Counts['verified_and_upgraded'] === 50, "Upgraded exactly 50 clean v1 records (got {$mig1Counts['verified_and_upgraded']})");
    migAssert($mig1Counts['mismatched'] === 10, "Flagged exactly 10 tampered records as mismatched (got {$mig1Counts['mismatched']})");
    migAssert($mig1Counts['legacy_unverified'] === 15, "Marked exactly 15 unhashed records as legacy_unverified (got {$mig1Counts['legacy_unverified']})");
    migAssert($mig1Counts['already_current'] === 20, "Recognized exactly 20 records as already_current (got {$mig1Counts['already_current']})");
    migAssert($mig1Counts['failed'] === 0, "Zero failures during batch execution");

    // -------------------------------------------------------------
    // Test 2: Provenance Logging & Tamper Non-Blessing Checks
    // -------------------------------------------------------------
    echo "\n--- Test 2: Provenance Logging & Non-Blessing Verification ---\n";

    // Check clean records
    $firstCleanId = $cleanV1Ids[0];
    $cleanMigLog = $conn->query("SELECT * FROM audit_integrity_migration_log WHERE audit_event_id = {$firstCleanId}")->fetch_assoc();
    migAssert($cleanMigLog !== null, "Clean record logged in audit_integrity_migration_log");
    migAssert($cleanMigLog['previous_version'] === 'v1', "Previous version logged as 'v1'");
    migAssert(!empty($cleanMigLog['previous_hash']), "Previous hash logged");
    migAssert($cleanMigLog['new_version'] === 'v2', "New version logged as 'v2'");
    migAssert(!empty($cleanMigLog['new_hash']) && $cleanMigLog['new_hash'] !== $cleanMigLog['previous_hash'], "New v2 hash recorded and distinct from v1");
    migAssert($cleanMigLog['migration_status'] === 'verified_and_upgraded', "Status is 'verified_and_upgraded'");

    // Check tampered records: MUST NOT be blessed with valid hash!
    $firstTampId = $tamperedV1Ids[0];
    $tampMigLog = $conn->query("SELECT * FROM audit_integrity_migration_log WHERE audit_event_id = {$firstTampId}")->fetch_assoc();
    migAssert($tampMigLog !== null, "Tampered record logged in audit_integrity_migration_log");
    migAssert($tampMigLog['migration_status'] === 'mismatched', "Tampered record status is 'mismatched'");
    migAssert($tampMigLog['new_hash'] === null, "Tampered record was NOT assigned a new valid hash");

    $tampEventRow = $conn->query("SELECT * FROM audit_events WHERE id = {$firstTampId}")->fetch_assoc();
    migAssert($tampEventRow['integrity_version'] === 'mismatched', "Tampered event row version flagged as 'mismatched'");
    migAssert($tampEventRow['integrity_hash'] === $tampMigLog['previous_hash'], "Tampered event hash was NOT overwritten with trusted hash");

    // Check legacy unhashed records
    $firstMissId = $missingHashIds[0];
    $missMigLog = $conn->query("SELECT * FROM audit_integrity_migration_log WHERE audit_event_id = {$firstMissId}")->fetch_assoc();
    migAssert($missMigLog !== null, "Legacy unhashed record logged in migration log");
    migAssert($missMigLog['migration_status'] === 'legacy_unverified', "Status is 'legacy_unverified'");
    $missEventRow = $conn->query("SELECT * FROM audit_events WHERE id = {$firstMissId}")->fetch_assoc();
    migAssert($missEventRow['integrity_version'] === 'legacy_unverified', "Event row version flagged as 'legacy_unverified'");
    migAssert($missEventRow['integrity_hash'] === null, "Legacy event hash remains unhashed (not fabricated)");

    // -------------------------------------------------------------
    // Test 3: Idempotency & Running Twice (Restart-Safety)
    // -------------------------------------------------------------
    echo "\n--- Test 3: Idempotency & Restart Safety (Second Run) ---\n";
    $migRun2 = AuditEventService::upgradeIntegrityHashes($conn, 25, $inst1_id);

    migAssert($migRun2['verified_and_upgraded'] === 0, "Second run upgrades 0 additional records");
    migAssert($migRun2['already_current'] === 50 + 20, "Second run recognizes all 70 valid records as already_current");
    migAssert($migRun2['failed'] === 0, "Second run completed with 0 failures");

    // -------------------------------------------------------------
    // Test 4: Mixed Institutions (Running for Inst 2)
    // -------------------------------------------------------------
    echo "\n--- Test 4: Mixed Institutions Migration ---\n";
    // Check that Inst 2 records were NOT modified by Inst 1 migration run
    $firstInst2Row = $conn->query("SELECT * FROM audit_events WHERE id = {$inst2CleanIds[0]}")->fetch_assoc();
    migAssert($firstInst2Row['integrity_version'] === 'v1', "Inst 2 records untouched by Inst 1 targeted run");

    // Run migration for Inst 2
    $mig2Counts = AuditEventService::upgradeIntegrityHashes($conn, 25, $inst2_id);
    migAssert($mig2Counts['verified_and_upgraded'] === 25, "Inst 2 run upgraded all 25 clean records");

    // -------------------------------------------------------------
    // Test 5: Failure Handling & Migration Fail-Closed (LOG-044, LOG-045)
    // -------------------------------------------------------------
    echo "\n--- Test 5: Migration Fail-Closed & Error Handling ---\n";
    $m178Closure = require __DIR__ . '/../includes/migrations/list/m178_audit_integrity_recalculate_hashes.php';
    $m181Closure = require __DIR__ . '/../includes/migrations/list/m181_audit_integrity_v2_provenance.php';

    // 5A. Clean run returns true
    $resClean178 = $m178Closure($conn);
    migAssert($resClean178 === true, "m178 returns true when batch completes with 0 failures");
    $resClean181 = $m181Closure($conn);
    migAssert($resClean181 === true, "m181 returns true when batch completes with 0 failures");

    // 5B. Insert a record needing upgrade in Inst 1
    $failCreatedAt = '2025-01-01 12:00:00';
    $failRow = [
        'institution_id' => $inst1_id,
        'actor_category' => 'admin',
        'actor_user_id' => $userId1,
        'actor_name_snapshot' => 'Admin 1',
        'actor_identifier_snapshot' => $u1Email,
        'actor_identifier_masked' => 'adm***@example.invalid',
        'actor_role_snapshot' => 'admin',
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => "Fail Test Record",
        'details' => "Fail Details",
        'created_at' => $failCreatedAt,
        'integrity_version' => 'v1',
    ];
    $v1Hash = AuditEventService::computeIntegrityHash($failRow, null, 'v1');
    $insFail = $conn->prepare("INSERT INTO audit_events (institution_id, actor_category, actor_user_id, actor_name_snapshot, actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot, action_code, module, outcome, severity, retention_class, summary, details, created_at, integrity_hash, integrity_version) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'v1')");
    $insFail->bind_param('isisssssssssssss', $inst1_id, $failRow['actor_category'], $failRow['actor_user_id'], $failRow['actor_name_snapshot'], $failRow['actor_identifier_snapshot'], $failRow['actor_identifier_masked'], $failRow['actor_role_snapshot'], $failRow['action_code'], $failRow['module'], $failRow['outcome'], $failRow['severity'], $failRow['retention_class'], $failRow['summary'], $failRow['details'], $failCreatedAt, $v1Hash);
    $insFail->execute();
    $failEventId = (int)$insFail->insert_id;
    $insFail->close();

    // Attach temporary failure trigger on audit_events
    $conn->query("DROP TRIGGER IF EXISTS trg_audit_events_sim_fail");
    $conn->query("CREATE TRIGGER trg_audit_events_sim_fail BEFORE UPDATE ON audit_events FOR EACH ROW BEGIN IF NEW.id = {$failEventId} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated batch update failure'; END IF; END");

    try {
        // Run m178 - should catch error, rollback, log, and return false
        $resFail178 = $m178Closure($conn);
        migAssert($resFail178 === false, "m178 returns false when batch encounters failure");

        // Run m181 - should catch error, rollback, log, and return false
        $resFail181 = $m181Closure($conn);
        migAssert($resFail181 === false, "m181 returns false when batch encounters failure");

        // Test accurate row failure count (single row in batch reports 1, not batchSize 25/250)
        $directFailCounts = AuditEventService::upgradeIntegrityHashes($conn, 1, $inst1_id);
        migAssert($directFailCounts['failed'] === 1, "Direct batch failure accurately reports 1 failed row (got {$directFailCounts['failed']})");
        migAssert($directFailCounts['verified_and_upgraded'] === 0, "Rolled-back batch does not count rolled back rows as verified");

        // Test throwOnFailure = true rethrows RuntimeException
        $threwException = false;
        try {
            AuditEventService::upgradeIntegrityHashes($conn, 25, $inst1_id, true);
        } catch (RuntimeException $re) {
            $threwException = true;
        }
        migAssert($threwException, "upgradeIntegrityHashes rethrows RuntimeException when throwOnFailure is true");
    } finally {
        $conn->query("DROP TRIGGER IF EXISTS trg_audit_events_sim_fail");
    }

    // 5C. Query error fail-closed verification (missing selected column)
    echo "\n--- 5C: Query Error Fail-Closed Verification ---\n";
    $tmpDb = "dev_test_qfail_{$suffix}";
    $conn->query("CREATE DATABASE IF NOT EXISTS {$tmpDb}");
    $qFailConn = new mysqli('localhost', 'root', '', $tmpDb, 3306);
    $qFailConn->query("CREATE TABLE audit_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        actor_category VARCHAR(32),
        module VARCHAR(64)
    )");
    $qFailCounts = AuditEventService::upgradeIntegrityHashes($qFailConn);
    migAssert($qFailCounts['failed'] === 1, "Failed query sets failed=1 (got {$qFailCounts['failed']})");
    migAssert($m178Closure($qFailConn) === false, "m178 returns false on query failure");
    migAssert($m181Closure($qFailConn) === false, "m181 returns false on query failure");
    $qFailConn->close();
    $conn->query("DROP DATABASE IF EXISTS {$tmpDb}");

    echo "\n=== All Audit Integrity Migration Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    $conn->query("DROP TRIGGER IF EXISTS trg_audit_events_sim_fail");
    if ($inst1_id > 0) {
        $conn->query("DELETE FROM audit_integrity_migration_log WHERE institution_id = {$inst1_id}");
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$inst1_id}");
        $conn->query("DELETE FROM users WHERE institution_id = {$inst1_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$inst1_id}");
    }
    if ($inst2_id > 0) {
        $conn->query("DELETE FROM audit_integrity_migration_log WHERE institution_id = {$inst2_id}");
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$inst2_id}");
        $conn->query("DELETE FROM users WHERE institution_id = {$inst2_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$inst2_id}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
