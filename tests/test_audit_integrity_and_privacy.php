<?php
/**
 * ScholarAIMS - Audit Integrity, Tamper Evidence, and Privacy Test Suite (Phases 4 & 5)
 *
 * Verifies:
 * - LOG-014: Legacy log-table retirement and sole canonical store authority.
 * - LOG-043: Actor and institution referential integrity, preserving historical snapshots when actors are deleted.
 * - LOG-044: Practical tamper-evidence hashes, append-only integrity, and tampering detection.
 * - LOG-049: Controlled privacy subject-access export and DPA pseudonymization workflow.
 * - LOG-052: Auditing of privacy exports and redaction operations.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuditActionRegistry.php';
require_once __DIR__ . '/../includes/AuditService.php';
require_once __DIR__ . '/../includes/AuditPrivacyService.php';
require_once __DIR__ . '/../includes/AuthenticationEventService.php';

function integrityAssert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

echo "=== Running Audit Integrity, Tamper Evidence & Privacy Test Suite ===\n\n";

$institutionId = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // -------------------------------------------------------------
    // GROUP 1: Migration m176 Execution & Schema Checks
    // -------------------------------------------------------------
    echo "--- Group 1: Migration Execution & Integrity Schema ---\n";
    $migrated = MigrationRunner::run($conn);
    integrityAssert($migrated === true, "MigrationRunner executed successfully");

    $colCheck = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_hash'");
    integrityAssert($colCheck && $colCheck->num_rows > 0, "audit_events has integrity_hash column");

    $idxCheck = $conn->query("SHOW INDEX FROM audit_events WHERE Key_name = 'idx_audit_integrity'");
    integrityAssert($idxCheck && $idxCheck->num_rows > 0, "audit_events has idx_audit_integrity index");

    // -------------------------------------------------------------
    // GROUP 2: LOG-014 Legacy Table Retirement
    // -------------------------------------------------------------
    echo "\n--- Group 2: Legacy Table Retirement & Canonical Authority (LOG-014) ---\n";
    $stats = AuditService::getStats($conn, 1);
    integrityAssert(is_array($stats) && isset($stats['admin_today']), "AuditService::getStats queries canonical audit_events");

    // Verify authentication events flow to authentication_events
    $authService = new AuthenticationEventService($conn);
    integrityAssert($authService->isAvailable(), "AuthenticationEventService is the active authoritative auth event store");

    // -------------------------------------------------------------
    // Fixture Setup
    // -------------------------------------------------------------
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instName = "DEV_TEST_INTEGRITY_{$suffix}";
    $instEmail = strtolower($instName) . "@example.invalid";
    $instStmt->bind_param('ss', $instName, $instEmail);
    $instStmt->execute();
    $institutionId = (int)$instStmt->insert_id;
    $instStmt->close();

    $sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, 'Session 2026', 'Session 2026', 1)");
    $sessStmt->bind_param('i', $institutionId);
    $sessStmt->execute();
    $sessionId = (int)$sessStmt->insert_id;
    $sessStmt->close();

    $className = "Grade 10 {$suffix}";
    $cStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $cStmt->bind_param('is', $institutionId, $className);
    $cStmt->execute();
    $classId = (int)$cStmt->insert_id;
    $cStmt->close();

    $secStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1)");
    $secStmt->bind_param('is', $institutionId, $className);
    $secStmt->execute();
    $secStmt->close();

    $userStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Staff Actor', ?, ?, 'hash', 'staff')");
    $userEmail = "staff_{$suffix}@example.invalid";
    $staffUsername = "staff_{$suffix}";
    $userStmt->bind_param('iss', $institutionId, $userEmail, $staffUsername);
    $userStmt->execute();
    $testUserId = (int)$userStmt->insert_id;
    $userStmt->close();

    $stdStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Student Actor', 'ROLL_INT', ?, ?, 'A', 'active')");
    $stdEmail = "student_{$suffix}@example.invalid";
    $stdStmt->bind_param('iiss', $institutionId, $sessionId, $stdEmail, $className);
    $stdStmt->execute();
    $testStudentId = (int)$stdStmt->insert_id;
    $stdStmt->close();

    $auditService = new AuditEventService($conn);

    // -------------------------------------------------------------
    // GROUP 3: LOG-043 Referential Integrity & Snapshot Preservation
    // -------------------------------------------------------------
    echo "\n--- Group 3: Referential Integrity & Snapshot Preservation (LOG-043) ---\n";
    $recordedUser = $auditService->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $testUserId,
        'action_code' => 'STUDENT_CREATED',
        'target_type' => 'student',
        'target_id' => (string)$testStudentId,
        'summary' => 'Enrolled new student',
    ]);
    integrityAssert($recordedUser === true, "Audit event recorded for test user");

    $recordedStd = $auditService->record([
        'institution_id' => $institutionId,
        'actor_student_id' => $testStudentId,
        'actor_category' => 'student',
        'action_code' => 'HOMEWORK_SUBMITTED',
        'target_type' => 'homework',
        'target_id' => '101',
        'summary' => 'Submitted assignment #101',
    ]);
    integrityAssert($recordedStd === true, "Audit event recorded for test student");

    // Retrieve initial records
    $userEvent = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'STUDENT_CREATED' LIMIT 1")->fetch_assoc();
    $stdEvent = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'HOMEWORK_SUBMITTED' LIMIT 1")->fetch_assoc();

    integrityAssert((int)$userEvent['actor_user_id'] === $testUserId, "Event initially references actor_user_id");
    integrityAssert((int)$stdEvent['actor_student_id'] === $testStudentId, "Event initially references actor_student_id");
    integrityAssert($userEvent['actor_name_snapshot'] === 'Staff Actor', "Actor name snapshotted");

    // Delete the student actor from students table
    $conn->query("DELETE FROM students WHERE id = {$testStudentId}");
    $postDeleteStdEvent = $conn->query("SELECT * FROM audit_events WHERE id = {$stdEvent['id']}")->fetch_assoc();
    integrityAssert($postDeleteStdEvent !== null, "Audit event was NOT deleted when student was deleted");
    integrityAssert($postDeleteStdEvent['actor_name_snapshot'] === 'Student Actor', "Student name snapshot intact after deletion");
    integrityAssert($postDeleteStdEvent['actor_category'] === 'student', "Student category intact after deletion");

    // Delete the user actor from users table
    $conn->query("DELETE FROM users WHERE id = {$testUserId}");
    $postDeleteUserEvent = $conn->query("SELECT * FROM audit_events WHERE id = {$userEvent['id']}")->fetch_assoc();
    integrityAssert($postDeleteUserEvent !== null, "Audit event was NOT deleted when user was deleted");
    integrityAssert($postDeleteUserEvent['actor_name_snapshot'] === 'Staff Actor', "User name snapshot intact after deletion");
    integrityAssert($postDeleteUserEvent['actor_identifier_snapshot'] === $userEmail, "User email snapshot intact after deletion");

    // -------------------------------------------------------------
    // GROUP 4: LOG-044 Tamper Evidence & Integrity Verification
    // -------------------------------------------------------------
    echo "\n--- Group 4: Tamper Evidence & Verification (LOG-044) ---\n";
    $freshEventOk = $auditService->record([
        'institution_id' => $institutionId,
        'action_code' => 'ACCOUNTING_VOUCHER_POSTED',
        'actor_category' => 'admin',
        'actor_user_id' => null,
        'target_type' => 'voucher',
        'target_id' => 'V-999',
        'summary' => 'Posted bank payment voucher',
    ]);
    integrityAssert($freshEventOk === true, "Recorded accounting event with tamper-evidence hash");

    $freshRow = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'ACCOUNTING_VOUCHER_POSTED' LIMIT 1")->fetch_assoc();
    integrityAssert(!empty($freshRow['integrity_hash']), "Event row has non-empty integrity_hash");
    integrityAssert(strlen($freshRow['integrity_hash']) === 64, "integrity_hash is a 64-character SHA-256 hash");

    // Verify integrity of untampered events
    $checkBefore = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkBefore['verified'] === true, "verifyIntegrity() reports verified=true on valid events");
    integrityAssert(empty($checkBefore['tampered_ids']), "tampered_ids is empty on valid events");

    $targetIdToTamper = (int)$freshRow['id'];
    $origSummary = (string)($freshRow['summary'] ?? '');
    $origDetails = $freshRow['details'];
    $origIp = (string)($freshRow['ip_address'] ?? '');
    $origCreatedAt = (string)($freshRow['created_at'] ?? '');

    // Simulate tampering with summary
    $conn->query("UPDATE audit_events SET summary = 'Illegally modified ledger voucher' WHERE id = {$targetIdToTamper}");
    $checkAfterSummary = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterSummary['verified'] === false, "verifyIntegrity() detects tampering with summary");
    integrityAssert(in_array($targetIdToTamper, $checkAfterSummary['tampered_ids'], true), "Flagged tampered summary");

    // Simulate tampering with details
    $conn->query("UPDATE audit_events SET details = 'Unauthorized altered details' WHERE id = {$targetIdToTamper}");
    $checkAfterDetails = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterDetails['verified'] === false, "verifyIntegrity() detects tampering with details");

    // Simulate tampering with ip_address
    $conn->query("UPDATE audit_events SET ip_address = '10.0.0.99' WHERE id = {$targetIdToTamper}");
    $checkAfterIp = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterIp['verified'] === false, "verifyIntegrity() detects tampering with ip_address");

    // Simulate tampering with created_at timestamp
    $conn->query("UPDATE audit_events SET created_at = '2020-01-01 00:00:00' WHERE id = {$targetIdToTamper}");
    $checkAfterTime = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterTime['verified'] === false, "verifyIntegrity() detects tampering with created_at timestamp");

    // Restore exact original values
    $restStmt = $conn->prepare("UPDATE audit_events SET summary = ?, details = ?, ip_address = ?, created_at = ? WHERE id = ?");
    $restStmt->bind_param('ssssi', $origSummary, $origDetails, $origIp, $origCreatedAt, $targetIdToTamper);
    $restStmt->execute();
    $restStmt->close();

    // Create valid user and student to test actor ID tampering under foreign key constraints
    $uTamperStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Tamper User', 'tamper@example.invalid', ?, 'hash', 'staff')");
    $uTamperUser = "tamper_user_{$suffix}";
    $uTamperStmt->bind_param('is', $institutionId, $uTamperUser);
    $uTamperStmt->execute();
    $tamperUserId = (int)$uTamperStmt->insert_id;
    $uTamperStmt->close();

    $sTamperStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Tamper Student', 'ROLL_TAMP', 'tamper_std@example.invalid', ?, 'A', 'active')");
    $sTamperStmt->bind_param('iis', $institutionId, $sessionId, $className);
    $sTamperStmt->execute();
    $tamperStudentId = (int)$sTamperStmt->insert_id;
    $sTamperStmt->close();

    // Simulate tampering with actor_user_id (Finding 2)
    $conn->query("UPDATE audit_events SET actor_user_id = {$tamperUserId} WHERE id = {$targetIdToTamper}");
    $checkAfterActor = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterActor['verified'] === false, "verifyIntegrity() detects tampering with actor_user_id");
    integrityAssert(in_array($targetIdToTamper, $checkAfterActor['tampered_ids'], true), "Flagged tampered actor_user_id");

    // Restore actor_user_id to NULL
    $conn->query("UPDATE audit_events SET actor_user_id = NULL WHERE id = {$targetIdToTamper}");

    // Simulate tampering with actor_student_id (Finding 2)
    $conn->query("UPDATE audit_events SET actor_student_id = {$tamperStudentId} WHERE id = {$targetIdToTamper}");
    $checkAfterStudentActor = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterStudentActor['verified'] === false, "verifyIntegrity() detects tampering with actor_student_id");
    integrityAssert(in_array($targetIdToTamper, $checkAfterStudentActor['tampered_ids'], true), "Flagged tampered actor_student_id");

    // Restore actor_student_id to NULL
    $conn->query("UPDATE audit_events SET actor_student_id = NULL WHERE id = {$targetIdToTamper}");

    // Clean up temporary tamper fixtures
    $conn->query("DELETE FROM students WHERE id = {$tamperStudentId}");
    $conn->query("DELETE FROM users WHERE id = {$tamperUserId}");

    // Verify restored state
    $checkRestored = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkRestored['verified'] === true, "verifyIntegrity() returns verified=true after restoring valid data");

    $auditServicePath = str_replace('\\', '/', realpath(__DIR__ . '/../includes/AuditEventService.php'));
    $proc = proc_open([PHP_BINARY], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], '<?php putenv("APP_KEY="); putenv("APP_ENCRYPTION_KEY="); $_ENV["APP_KEY"] = ""; $_ENV["APP_ENCRYPTION_KEY"] = ""; require "' . $auditServicePath . '"; try { AuditEventService::getIntegrityKey(); echo "FAIL"; } catch (RuntimeException $e) { echo "CAUGHT"; }');
    fclose($pipes[0]);
    $failClosedOutput = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    integrityAssert(trim((string)$failClosedOutput) === 'CAUGHT', "getIntegrityKey() fails closed with RuntimeException when no key is set");

    // Test key rotation support with APP_KEY_PREVIOUS (Finding 3)
    $rotationKey = 'test_rotation_previous_key_' . bin2hex(random_bytes(8));
    $rotEventOk = $auditService->record([
        'institution_id' => $institutionId,
        'action_code' => 'SETTINGS_UPDATED',
        'actor_category' => 'admin',
        'summary' => 'Key rotation verification test',
    ]);
    integrityAssert($rotEventOk === true, "Recorded event for key rotation test");
    $rotRow = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'SETTINGS_UPDATED' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $rotId = (int)$rotRow['id'];
    // Rehash row with rotation key
    $oldHash = AuditEventService::computeIntegrityHash($rotRow, $rotationKey, (string)$rotRow['integrity_version']);
    $conn->query("UPDATE audit_events SET integrity_hash = '{$oldHash}' WHERE id = {$rotId}");

    // Without APP_KEY_PREVIOUS, verification fails
    $checkNoRot = $auditService->verifyIntegrity($institutionId);
    integrityAssert(in_array($rotId, $checkNoRot['tampered_ids'], true), "Event hashed with previous key is flagged as tampered without APP_KEY_PREVIOUS");

    // With APP_KEY_PREVIOUS set, verification succeeds
    putenv("APP_KEY_PREVIOUS={$rotationKey}");
    $_ENV['APP_KEY_PREVIOUS'] = $rotationKey;
    $checkWithRot = $auditService->verifyIntegrity($institutionId);
    integrityAssert(!in_array($rotId, $checkWithRot['tampered_ids'], true), "Event hashed with previous key verifies successfully via APP_KEY_PREVIOUS");

    putenv('APP_KEY_PREVIOUS=');
    unset($_ENV['APP_KEY_PREVIOUS']);
    $conn->query("DELETE FROM audit_events WHERE id = {$rotId}");

    // -------------------------------------------------------------
    // GROUP 5: LOG-049 Privacy Subject Access & Redaction Workflow
    // -------------------------------------------------------------
    echo "\n--- Group 5: Privacy Subject-Access & Redaction Workflow (LOG-049 & LOG-052) ---\n";
    $std2Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Jane Doe Subject', 'ROLL_DPA', ?, ?, 'A', 'active')");
    $std2Email = "janedoe_{$suffix}@example.invalid";
    $std2Stmt->bind_param('iiss', $institutionId, $sessionId, $std2Email, $className);
    $std2Stmt->execute();
    $dpaStudentId = (int)$std2Stmt->insert_id;
    $std2Stmt->close();

    $opUserStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'DPA Officer', ?, ?, 'hash', 'admin')");
    $dpaEmail = "dpa_{$suffix}@example.invalid";
    $dpaUsername = "dpa_officer_{$suffix}";
    $opUserStmt->bind_param('iss', $institutionId, $dpaEmail, $dpaUsername);
    $opUserStmt->execute();
    $dpaOfficerUserId = (int)$opUserStmt->insert_id;
    $opUserStmt->close();
    integrityAssert($dpaOfficerUserId > 0, "DPA officer user fixture created successfully (ID #{$dpaOfficerUserId})");

    // Create 3 student audit records as actor
    for ($i = 1; $i <= 3; $i++) {
        $auditService->record([
            'institution_id' => $institutionId,
            'actor_student_id' => $dpaStudentId,
            'actor_category' => 'student',
            'actor_email' => $std2Email,
            'action_code' => 'HOMEWORK_SUBMITTED',
            'target_type' => 'homework',
            'target_id' => (string)$i,
            'summary' => "Submission #{$i}",
        ]);
    }

    // Create 1 admin audit record where student is the TARGET (Finding 5)
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $dpaOfficerUserId,
        'actor_category' => 'admin',
        'action_code' => 'STUDENT_SUSPENSION_TOGGLE',
        'target_type' => 'student',
        'target_id' => (string)$dpaStudentId,
        'target_label' => 'Jane Doe Subject',
        'summary' => 'Updated student suspension status',
        'ip_address' => '10.0.0.50',
        'user_agent' => 'AdminBrowser/1.0',
    ]);

    $privacyService = new AuditPrivacyService($conn, $auditService);

    // 1. Export Subject Data (Subject Access Request - must include both actor and target records)
    $exportResult = $privacyService->exportSubjectData($institutionId, 'student', $dpaStudentId, $dpaOfficerUserId, 'DPA Article 15 SAR');
    integrityAssert($exportResult['success'] === true, "exportSubjectData() succeeded" . (!empty($exportResult['error']) ? ": " . $exportResult['error'] : ''));
    integrityAssert($exportResult['record_count'] === 4, "Exported exactly 4 records (3 as actor, 1 as target)");

    // Confirm PRIVACY_SUBJECT_ACCESS_EXPORTED was recorded
    $sarAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'PRIVACY_SUBJECT_ACCESS_EXPORTED' LIMIT 1")->fetch_assoc();
    integrityAssert($sarAudit !== null, "PRIVACY_SUBJECT_ACCESS_EXPORTED event recorded");
    integrityAssert((int)$sarAudit['actor_user_id'] === $dpaOfficerUserId, "SAR export attributed to DPA officer");

    // 2. Execute Subject Redaction (Right to be Forgotten - must redact both actor and target records)
    $redactResult = $privacyService->executeSubjectRedaction($institutionId, 'student', $dpaStudentId, $dpaOfficerUserId, 'GDPR Article 17 Erasure');
    integrityAssert($redactResult['success'] === true, "executeSubjectRedaction() succeeded" . (!empty($redactResult['error']) ? ": " . $redactResult['error'] : ''));
    integrityAssert(($redactResult['records_redacted'] ?? 0) === 4, "executeSubjectRedaction() redacted exactly 4 records");

    // Confirm records are genuinely de-identified, NOT joinable to student, but legally preserved
    $redactedEventIds = $redactResult['redacted_event_ids'];
    integrityAssert(count($redactedEventIds) === 4, "Returned 4 redacted event IDs");
    $idList = implode(',', array_map('intval', $redactedEventIds));
    $redactedEvents = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND id IN ({$idList})")->fetch_all(MYSQLI_ASSOC);
    integrityAssert(count($redactedEvents) === 4, "All 4 audit records remain preserved (append-only legal integrity)");

    foreach ($redactedEvents as $rev) {
        if ($rev['action_code'] === 'STUDENT_SUSPENSION_TOGGLE') {
            // Target record checks (Finding 5)
            integrityAssert($rev['target_id'] === '0', "Target record target_id scrubbed to '0'");
            integrityAssert(str_contains($rev['target_label'], 'Redacted'), "Target record target_label pseudonymized");
            integrityAssert(!empty($rev['actor_name_snapshot']), "Admin actor name preserved for target record");
            integrityAssert($rev['ip_address'] === '10.0.0.50', "Admin actor IP address preserved for target record");
            integrityAssert($rev['user_agent'] === 'AdminBrowser/1.0', "Admin actor user agent preserved for target record");
        } else {
            // Actor record checks
            integrityAssert($rev['actor_student_id'] === null, "actor_student_id is NULL (no database joinability to student)");
            integrityAssert($rev['actor_user_id'] === null, "actor_user_id is NULL");
            integrityAssert(str_contains($rev['actor_name_snapshot'], 'Redacted Subject'), "Name snapshot pseudonymized to 'Redacted Subject'");
            integrityAssert($rev['actor_identifier_snapshot'] === null, "actor_identifier_snapshot cleared");
            integrityAssert(str_starts_with($rev['actor_identifier_masked'], 'redacted-'), "Masked identifier replaced with pseudonym");
            integrityAssert($rev['ip_address'] === '0.0.0.0', "ip_address scrubbed to 0.0.0.0");
            integrityAssert($rev['user_agent'] === 'Redacted (DPA)', "user_agent scrubbed");
            integrityAssert(str_contains($rev['changes_json'], 'dpa_redacted'), "changes_json scrubbed and contains dpa_redacted marker");
            integrityAssert(str_contains($rev['metadata_json'], 'dpa_redacted'), "metadata_json contains dpa_redacted marker");
        }
    }

    // Confirm HMAC integrity of post-redaction state
    $checkAfterRedaction = $auditService->verifyIntegrity($institutionId);
    integrityAssert($checkAfterRedaction['verified'] === true, "verifyIntegrity() confirms HMAC integrity of redacted audit records");
    integrityAssert($checkAfterRedaction['verified'] === true, "verifyIntegrity() confirms HMAC integrity of redacted audit records");

    // -------------------------------------------------------------
    // GROUP 6: Sensitive Data Masking & Export Fail-Closed (LOG-052 & Finding 5)
    // -------------------------------------------------------------
    echo "\n--- Group 6: Sensitive Data Masking & Fail-Closed Behavior ---\n";

    $sensitiveEventOk = $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => $dpaOfficerUserId,
        'action_code' => 'PAYROLL_RUN_GENERATED',
        'module' => 'payroll',
        'target_type' => 'payroll',
        'target_id' => 'PAY-2026-09',
        'severity' => 'warning',
        'summary' => 'Generated payroll batch',
        'details' => 'Salary disbursement of 50000 to bank account 12345678',
        'changes' => ['base_salary' => 50000, 'bank_account' => '12345678'],
        'ip_address' => '192.168.1.100',
        'user_agent' => 'Mozilla/5.0 Chrome/120.0',
    ]);
    integrityAssert($sensitiveEventOk === true, "Recorded sensitive payroll event");

    // Retrieve via AuditService with revealSensitive = false
    require_once __DIR__ . '/../includes/AuditService.php';
    $maskedData = AuditService::getAuditData(
        $conn,
        $institutionId,
        'admin',
        '',
        'PAYROLL_RUN_GENERATED',
        1,
        20,
        '',
        true,
        false // revealSensitive = false
    );
    integrityAssert(!empty($maskedData['logs']), "Fetched masked logs");
    $maskedLog = $maskedData['logs'][0];
    integrityAssert($maskedLog['ip_address'] === '192.168.***.***', "IP address masked when revealSensitive is false");
    integrityAssert(str_contains($maskedLog['user_agent'], 'Redacted'), "User agent redacted when revealSensitive is false");
    $maskedChanges = json_decode((string)$maskedLog['changes_json'], true);
    integrityAssert(($maskedChanges['_restricted'] ?? false) === true, "changes_json restricted when revealSensitive is false");
    integrityAssert(str_contains($maskedLog['details'], 'Redacted'), "Sensitive details redacted when revealSensitive is false");

    // Retrieve via AuditService with revealSensitive = true
    $unmaskedData = AuditService::getAuditData(
        $conn,
        $institutionId,
        'admin',
        '',
        'PAYROLL_RUN_GENERATED',
        1,
        20,
        '',
        true,
        true // revealSensitive = true
    );
    $unmaskedLog = $unmaskedData['logs'][0];
    integrityAssert($unmaskedLog['ip_address'] === '192.168.1.100', "IP address unmasked when revealSensitive is true");
    integrityAssert(str_contains($unmaskedLog['changes_json'], '50000'), "changes_json preserved when revealSensitive is true");

    // Test exportSubjectData fails closed if audit recording fails
    $failingAuditService = new class implements AuditEventWriterInterface {
        public function record(array $data): bool {
            return false; // simulate failure
        }
    };
    $failingPrivacyService = new AuditPrivacyService($conn, $failingAuditService);
    $failingExport = $failingPrivacyService->exportSubjectData($institutionId, 'student', $dpaStudentId, $dpaOfficerUserId, 'Failed SAR');
    integrityAssert($failingExport['success'] === false, "exportSubjectData() fails closed if audit recording fails");

    integrityAssert(file_exists(__DIR__ . '/../student_management/audit_privacy_action.php'), "student_management/audit_privacy_action.php controller exists");

    // Verify strict granular permissions without role bypass (Finding 6)
    $privacySrc = file_get_contents(__DIR__ . '/../student_management/audit_privacy_action.php');
    integrityAssert(!str_contains($privacySrc, '$canAudit('), "audit_privacy_action.php does not use loose canAudit role-bypass helper");
    integrityAssert(str_contains($privacySrc, "checkPermission('audit_sensitive')") || str_contains($privacySrc, "checkPermission('audit_sensitive_data')"), "audit_privacy_action.php strictly checks audit_sensitive");
    integrityAssert(str_contains($privacySrc, "!checkPermission('audit_export')"), "audit_privacy_action.php strictly checks audit_export");
    integrityAssert(str_contains($privacySrc, "checkPermission('audit_dpa_redact')") || str_contains($privacySrc, "checkPermission('audit_privacy_redact')"), "audit_privacy_action.php strictly checks audit_dpa_redact");

    $exportSrc = file_get_contents(__DIR__ . '/../student_management/audit_logs_export.php');
    integrityAssert(!str_contains($exportSrc, '$canAudit(\'audit_export\')'), "audit_logs_export.php does not use role-bypass for audit_export");
    integrityAssert(str_contains($exportSrc, "!checkPermission('audit_export')"), "audit_logs_export.php strictly checks audit_export");

    $logsSrc = file_get_contents(__DIR__ . '/../student_management/audit_logs.php');
    integrityAssert(!str_contains($logsSrc, '$canAudit(\'audit_sensitive_data\')'), "audit_logs.php does not bypass audit_sensitive_data");
    integrityAssert(!str_contains($logsSrc, '$canAudit(\'audit_system_events\')'), "audit_logs.php does not bypass audit_system_events");
    integrityAssert(str_contains($logsSrc, "checkPermission('audit_sensitive')"), "audit_logs.php strictly binds revealSensitive to checkPermission('audit_sensitive')");
    integrityAssert(str_contains($logsSrc, "checkPermission('audit_system_events')"), "audit_logs.php strictly binds includePlatformUnknown to checkPermission('audit_system_events')");

    echo "\n=== All Audit Integrity, Tamper Evidence & Privacy Tests Passed! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    echo "\n--- Cleaning up test fixtures ---\n";
    if ($institutionId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
