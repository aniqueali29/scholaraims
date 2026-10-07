<?php
/**
 * ScholarAIMS - DPA Subject SQL Binding & Pseudonymization Specification Test
 *
 * Proves:
 * - Requirement 3: Parameter typing 'iisi' prevents MySQL type coercion.
 *   - Subject ID matches integer actor ID.
 *   - Subject ID matches target_id exactly equal to string ID.
 *   - Subject ID does NOT match ID . "abc", "0" . ID, ID . "-1", or unrelated subject.
 *   - Cross-tenant isolation: records from another institution are never matched.
 *   - Preview, Export, and Redaction return/process the exact same record IDs.
 * - Requirement 6: Real Pseudonymization.
 *   - Pseudonym does not contain the raw subject ID.
 *   - Cross-institution separation produces distinct pseudonyms for same subject ID.
 *   - Recursive scrubbing of nested JSON PII.
 *   - Unrelated administrator actor evidence preserved when student is target.
 *   - Compliance audit event contains zero raw subject ID leakage.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuditPrivacyService.php';
require_once __DIR__ . '/../includes/AuditService.php';

function dpaAssert(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

echo "=== Running DPA SQL Binding & Pseudonymization Test Suite ===\n\n";

$instA_id = 0;
$instB_id = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // Create Institution A
    $stmtA = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_DPA_A_{$suffix}";
    $emailA = strtolower($nameA) . "@example.invalid";
    $stmtA->bind_param('ss', $nameA, $emailA);
    $stmtA->execute();
    $instA_id = (int)$stmtA->insert_id;
    $stmtA->close();

    // Create Institution B
    $stmtB = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameB = "DEV_TEST_DPA_B_{$suffix}";
    $emailB = strtolower($nameB) . "@example.invalid";
    $stmtB->bind_param('ss', $nameB, $emailB);
    $stmtB->execute();
    $instB_id = (int)$stmtB->insert_id;
    $stmtB->close();

    // Set up Academic Sessions and Classes for Inst A and Inst B
    $sessStmtA = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, 'Sess A', 'Sess A', 1)");
    $sessStmtA->bind_param('i', $instA_id);
    $sessStmtA->execute();
    $sessIdA = (int)$sessStmtA->insert_id;
    $sessStmtA->close();

    $sessStmtB = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, 'Sess B', 'Sess B', 1)");
    $sessStmtB->bind_param('i', $instB_id);
    $sessStmtB->execute();
    $sessIdB = (int)$sessStmtB->insert_id;
    $sessStmtB->close();

    $clsStmtA = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Grade 10', 1, 1, 1)");
    $clsStmtA->bind_param('i', $instA_id);
    $clsStmtA->execute();
    $clsStmtA->close();

    $clsStmtB = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Grade 10', 1, 1, 1)");
    $clsStmtB->bind_param('i', $instB_id);
    $clsStmtB->execute();
    $clsStmtB->close();

    // Insert actual student record in Inst A (subject of test)
    $stdStmtA = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Alice Subject', 'ROLL_A', 'alice@example.invalid', 'Grade 10', 'A', 'active')");
    $stdStmtA->bind_param('ii', $instA_id, $sessIdA);
    $stdStmtA->execute();
    $subjectId = (int)$stdStmtA->insert_id;
    $stdStmtA->close();

    // Insert unrelated student record in Inst A
    $stdUnrelated = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Bob Unrelated', 'ROLL_B', 'bob@example.invalid', 'Grade 10', 'A', 'active')");
    $stdUnrelated->bind_param('ii', $instA_id, $sessIdA);
    $stdUnrelated->execute();
    $unrelatedStudentId = (int)$stdUnrelated->insert_id;
    $stdUnrelated->close();

    // Insert student record in Inst B
    $stdStmtB = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Charlie InstB', 'ROLL_C', 'charlie@example.invalid', 'Grade 10', 'A', 'active')");
    $stdStmtB->bind_param('ii', $instB_id, $sessIdB);
    $stdStmtB->execute();
    $instB_studentId = (int)$stdStmtB->insert_id;
    $stdStmtB->close();

    // Officer User in Inst A
    $officerEmail = "dpa_{$suffix}@example.invalid";
    $officerUsername = "dpa_officer_{$suffix}";
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Privacy Officer', ?, ?, 'hash', 'admin')");
    $uStmt->bind_param('iss', $instA_id, $officerEmail, $officerUsername);
    $uStmt->execute();
    $officerUserId = (int)$uStmt->insert_id;
    $uStmt->close();

    $auditService = new AuditEventService($conn);
    $privacyService = new AuditPrivacyService($conn, $auditService);

    $subjStr = (string)$subjectId;
    $trap1Str = $subjStr . "abc";
    $trap2Str = "0" . $subjStr;
    $trap3Str = $subjStr . "-1";

    // -------------------------------------------------------------
    // Set up Institution A audit fixtures
    // -------------------------------------------------------------
    // 1. Valid match: Student as actor
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'student',
        'actor_student_id' => $subjectId,
        'actor_name_snapshot' => 'Alice Subject',
        'actor_identifier_snapshot' => 'alice@example.invalid',
        'action_code' => 'STUDENT_PASSWORD_CHANGED',
        'module' => 'student',
        'summary' => 'Alice student actor event',
    ]);
    $row1_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Alice student actor event'")->fetch_assoc()['id'];

    // 2. Valid match: Student as exact target
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerUserId,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $subjStr,
        'target_label' => 'Alice Subject',
        'summary' => "Updated student {$subjStr}",
    ]);
    $row2_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Updated student {$subjStr}'")->fetch_assoc()['id'];

    // 3. Coercion Trap 1: target_id = subjectId . "abc"
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerUserId,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $trap1Str,
        'target_label' => 'Trap Student 1',
        'summary' => "Coercion trap {$trap1Str}",
    ]);
    $trap1_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Coercion trap {$trap1Str}'")->fetch_assoc()['id'];

    // 4. Coercion Trap 2: target_id = "0" . subjectId
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerUserId,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $trap2Str,
        'target_label' => 'Trap Student 2',
        'summary' => "Coercion trap {$trap2Str}",
    ]);
    $trap2_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Coercion trap {$trap2Str}'")->fetch_assoc()['id'];

    // 5. Coercion Trap 3: target_id = subjectId . "-1"
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerUserId,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $trap3Str,
        'target_label' => 'Trap Student 3',
        'summary' => "Coercion trap {$trap3Str}",
    ]);
    $trap3_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Coercion trap {$trap3Str}'")->fetch_assoc()['id'];

    // 6. Unrelated student in Inst A
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'student',
        'actor_student_id' => $unrelatedStudentId,
        'action_code' => 'STUDENT_PASSWORD_CHANGED',
        'module' => 'student',
        'summary' => 'Unrelated student event',
    ]);
    $unrelated_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Unrelated student event'")->fetch_assoc()['id'];

    // 7. Admin action where student is target with nested PII
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerUserId,
        'actor_name_snapshot' => 'Senior Administrator',
        'action_code' => 'STUDENT_SUSPENSION_TOGGLE',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $subjStr,
        'target_label' => 'Alice Subject',
        'summary' => "Suspended student Alice Subject (ID {$subjStr})",
        'details' => 'Disciplinary suspension for alice@example.invalid',
        'changes' => [
            'status' => 'suspended',
            'student_meta' => [
                'name' => 'Alice Subject',
                'contact' => 'alice@example.invalid',
                'internal_id' => $subjectId,
            ],
        ],
        'ip_address' => '192.168.10.50',
        'user_agent' => 'AdminWorkstation/3.0',
    ]);
    $row7_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instA_id} AND summary = 'Suspended student Alice Subject (ID {$subjStr})'")->fetch_assoc()['id'];

    // -------------------------------------------------------------
    // Set up Institution B audit fixtures (Cross-tenant traps)
    // -------------------------------------------------------------
    // 8. Student in Inst B as actor
    $auditService->record([
        'institution_id' => $instB_id,
        'actor_category' => 'student',
        'actor_student_id' => $instB_studentId,
        'action_code' => 'STUDENT_PASSWORD_CHANGED',
        'module' => 'student',
        'summary' => 'Inst B student event',
    ]);
    $instB_row8_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instB_id} AND summary = 'Inst B student event'")->fetch_assoc()['id'];

    // 9. Target in Inst B matching string $subjStr
    $auditService->record([
        'institution_id' => $instB_id,
        'actor_category' => 'admin',
        'actor_user_id' => 777,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $subjStr,
        'target_label' => 'Inst B Alice',
        'summary' => 'Inst B target',
    ]);
    $instB_row9_id = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$instB_id} AND summary = 'Inst B target'")->fetch_assoc()['id'];

    // -------------------------------------------------------------
    // Test 1: Preview Subject Redaction & Exact SQL Binding Verification
    // -------------------------------------------------------------
    echo "--- Test 1: Subject Preview & SQL Binding Scoping ---\n";
    $preview = $privacyService->previewSubjectRedaction($instA_id, 'student', $subjectId);
    dpaAssert($preview['success'] === true, "previewSubjectRedaction succeeded");
    dpaAssert($preview['record_count'] === 3, "Exactly 3 records matched in Inst A (found: {$preview['record_count']})");

    $previewIds = $preview['record_ids'];
    sort($previewIds);
    $expectedIds = [$row1_id, $row2_id, $row7_id];
    sort($expectedIds);
    dpaAssert($previewIds === $expectedIds, "Preview matched exact records: row1, row2, and row7");

    // Explicit non-match assertions
    dpaAssert(!in_array($trap1_id, $previewIds, true), "Did NOT match '{$trap1Str}' (prevented string coercion)");
    dpaAssert(!in_array($trap2_id, $previewIds, true), "Did NOT match '{$trap2Str}' (prevented leading-zero string coercion)");
    dpaAssert(!in_array($trap3_id, $previewIds, true), "Did NOT match '{$trap3Str}' (prevented prefix string coercion)");
    dpaAssert(!in_array($unrelated_id, $previewIds, true), "Did NOT match unrelated student {$unrelatedStudentId}");
    dpaAssert(!in_array($instB_row8_id, $previewIds, true), "Did NOT match Inst B actor (strict tenant isolation)");
    dpaAssert(!in_array($instB_row9_id, $previewIds, true), "Did NOT match Inst B target (strict tenant isolation)");

    // Test 1B: Response Masking in Preview without audit_sensitive
    dpaAssert($preview['records'][1]['target_id'] === '[Masked]', "Preview without audit_sensitive masks target_id");
    dpaAssert($preview['records'][1]['target_label'] === '[Masked]', "Preview without audit_sensitive masks target_label");
    dpaAssert(!str_contains($preview['records'][2]['details'], 'alice@example.invalid'), "Preview without audit_sensitive masks details");
    dpaAssert(!str_contains($preview['records'][2]['summary'], (string)$subjectId), "Preview without audit_sensitive scrubs subject ID from summary");

    // Test 1C: Response Content Unmasked in Preview with audit_sensitive
    $previewUnmasked = $privacyService->previewSubjectRedaction($instA_id, 'student', $subjectId, true);
    dpaAssert($previewUnmasked['records'][1]['target_id'] === $subjStr, "Preview with audit_sensitive retains raw target_id");
    dpaAssert($previewUnmasked['records'][1]['target_label'] === 'Alice Subject', "Preview with audit_sensitive retains raw target_label");
    dpaAssert(str_contains($previewUnmasked['records'][2]['details'], 'alice@example.invalid'), "Preview with audit_sensitive retains raw details");

    // -------------------------------------------------------------
    // Test 2: Export Record ID Identity & Masking
    // -------------------------------------------------------------
    echo "\n--- Test 2: Export Record Identity & Response Masking ---\n";
    $export = $privacyService->exportSubjectData($instA_id, 'student', $subjectId, $officerUserId, 'Test Export Verification', false);
    dpaAssert($export['success'] === true, "exportSubjectData succeeded" . (!empty($export['error']) ? ": " . $export['error'] : ''));
    dpaAssert($export['record_count'] === 3, "Export returned exactly 3 records");

    $exportIds = array_map(fn($r) => (int)$r['id'], $export['records']);
    sort($exportIds);
    dpaAssert($exportIds === $expectedIds, "Export returned the exact same IDs as preview");

    // Masked content in export without audit_sensitive
    dpaAssert($export['records'][1]['target_id'] === '[Masked]', "Export without audit_sensitive masks target_id");
    dpaAssert($export['records'][1]['target_label'] === '[Masked]', "Export without audit_sensitive masks target_label");
    dpaAssert(!str_contains($export['records'][2]['details'], 'alice@example.invalid'), "Export without audit_sensitive masks details");

    // Unmasked content in export with audit_sensitive
    $exportUnmasked = $privacyService->exportSubjectData($instA_id, 'student', $subjectId, $officerUserId, 'Test Export Unmasked', true);
    dpaAssert($exportUnmasked['records'][1]['target_id'] === $subjStr, "Export with audit_sensitive retains raw target_id");
    dpaAssert($exportUnmasked['records'][1]['target_label'] === 'Alice Subject', "Export with audit_sensitive retains raw target_label");
    dpaAssert(str_contains($exportUnmasked['records'][2]['details'], 'alice@example.invalid'), "Export with audit_sensitive retains raw details");

    // -------------------------------------------------------------
    // Test 3: Pseudonym Generation & Multi-Tenant Separation
    // -------------------------------------------------------------
    echo "\n--- Test 3: Pseudonym Generation & Multi-Tenant Separation ---\n";
    $pseudoA = AuditPrivacyService::generateSubjectPseudonym($instA_id, 'student', $subjectId);
    $pseudoB = AuditPrivacyService::generateSubjectPseudonym($instB_id, 'student', $subjectId);

    dpaAssert(!str_contains($pseudoA['actor_name'], (string)$subjectId), "Pseudonym A does not contain raw subject ID '{$subjectId}'");
    dpaAssert(!str_contains($pseudoA['masked_identifier'], (string)$subjectId), "Pseudonym A identifier does not contain raw subject ID");
    dpaAssert(!str_contains($pseudoA['target_label'], (string)$subjectId), "Pseudonym A target_label does not contain raw subject ID");
    dpaAssert(!str_contains($pseudoA['dpa_reference'], (string)$subjectId), "Pseudonym A reference does not contain raw subject ID");

    // Multi-tenant check: identical subject ID in Inst A and Inst B must produce DIFFERENT pseudonyms
    dpaAssert($pseudoA['token'] !== $pseudoB['token'], "Institutions A and B generate distinct pseudonyms for subject ID (tenant salted)");

    // -------------------------------------------------------------
    // Test 4: Execute Subject Redaction & ID Set Equivalence
    // -------------------------------------------------------------
    echo "\n--- Test 4: Execute Redaction & Identity Preservation ---\n";
    $redaction = $privacyService->executeSubjectRedaction($instA_id, 'student', $subjectId, $officerUserId, 'Article 17 Erasure Drill');
    dpaAssert($redaction['success'] === true, "executeSubjectRedaction succeeded");
    dpaAssert($redaction['records_redacted'] === 3, "Redacted exactly 3 records");

    $redactedIds = $redaction['redacted_event_ids'];
    sort($redactedIds);
    dpaAssert($redactedIds === $expectedIds, "Redaction processed the exact same record IDs as preview and export");

    // 4B. Verify audit_redaction_manifest table entries (P1-10)
    $manStmt = $conn->prepare("SELECT event_table, event_id, before_hash, after_hash, reason FROM audit_redaction_manifest WHERE institution_id = ? AND dpa_reference = ?");
    $manStmt->bind_param('is', $instA_id, $redaction['dpa_reference']);
    $manStmt->execute();
    $manifestRows = $manStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $manStmt->close();
    dpaAssert(count($manifestRows) === 3, "audit_redaction_manifest recorded exactly 3 entries for the redaction");
    foreach ($manifestRows as $mRow) {
        dpaAssert($mRow['event_table'] === 'audit_events', "Manifest event_table is 'audit_events'");
        dpaAssert(in_array((int)$mRow['event_id'], $expectedIds, true), "Manifest event_id is one of the redacted rows");
        dpaAssert(!empty($mRow['before_hash']), "Manifest records before_hash");
        dpaAssert(!empty($mRow['after_hash']), "Manifest records after_hash");
        dpaAssert($mRow['reason'] === 'Article 17 Erasure Drill', "Manifest records legal reason");
    }

    // -------------------------------------------------------------
    // Test 5: Post-Redaction Field Inspection & Evidence Retention
    // -------------------------------------------------------------
    echo "\n--- Test 5: Post-Redaction Evidence Verification ---\n";
    $row7After = $conn->query("SELECT * FROM audit_events WHERE id = {$row7_id}")->fetch_assoc();

    // Administrator accountability preserved
    dpaAssert((int)$row7After['actor_user_id'] === $officerUserId, "Admin actor_user_id {$officerUserId} retained");
    dpaAssert($row7After['actor_name_snapshot'] === 'Privacy Officer', "Admin actor name 'Privacy Officer' retained");
    dpaAssert($row7After['ip_address'] === '192.168.10.50', "Admin IP address '192.168.10.50' retained");
    dpaAssert($row7After['user_agent'] === 'AdminWorkstation/3.0', "Admin User Agent retained");

    // Target fields scrubbed
    dpaAssert($row7After['target_id'] === '0', "Target ID scrubbed to '0'");
    dpaAssert(!str_contains($row7After['target_label'], 'Alice'), "Target label no longer contains 'Alice'");
    dpaAssert(!str_contains($row7After['summary'], 'Alice'), "Summary no longer contains 'Alice'");
    dpaAssert(!str_contains($row7After['summary'], $subjStr), "Summary no longer contains subject ID '{$subjStr}'");
    dpaAssert(!str_contains($row7After['details'], 'alice@example.invalid'), "Details no longer contains 'alice@example.invalid'");

    // Nested JSON scrubbed
    dpaAssert(!str_contains($row7After['changes_json'], 'Alice Subject'), "Nested changes_json no longer contains 'Alice Subject'");
    dpaAssert(!str_contains($row7After['changes_json'], 'alice@example.invalid'), "Nested changes_json no longer contains 'alice@example.invalid'");

    // Compliance event check
    $compEvent = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$instA_id} AND action_code = 'PRIVACY_REDACTION_EXECUTED' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    dpaAssert($compEvent !== null, "PRIVACY_REDACTION_EXECUTED compliance event recorded");
    dpaAssert(!str_contains((string)$compEvent['target_id'], $subjStr), "Compliance event target_id does not leak raw subject ID");
    dpaAssert(!str_contains((string)$compEvent['summary'], $subjStr), "Compliance event summary does not leak raw subject ID");
    dpaAssert(!str_contains((string)$compEvent['details'], $subjStr), "Compliance event details does not leak raw subject ID");

    // Normal search cannot find redacted rows by subject ID
    $searchRes = AuditService::getAuditData($conn, $instA_id, 'student', $subjStr, '', 1, 20);
    dpaAssert(empty($searchRes['logs']), "Searching by subject ID '{$subjStr}' in student tab returns 0 logs");

    // Tamper-evidence of redacted records verifies under V2
    $integ = $auditService->verifyIntegrity($instA_id);
    dpaAssert($integ['verified'] === true, "All records in Inst A (including redacted records) verify with HMAC V2 integrity");

    // -------------------------------------------------------------
    // Test 6: Deleted Subject PII Masking Verification (Preview & Export)
    // -------------------------------------------------------------
    echo "\n--- Test 6: Deleted Subject PII Masking Verification ---\n";
    $delStdStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Alice Deleted', 'DEL_001', 'alice.deleted@example.invalid', 'Grade 10', 'A', 'active')");
    $delStdStmt->bind_param('ii', $instB_id, $sessIdB);
    $delStdStmt->execute();
    $delStudentId = (int)$delStdStmt->insert_id;
    $delStdStmt->close();
    $delStr = (string)$delStudentId;

    $officerBEmail = "officerb_{$suffix}@example.invalid";
    $officerBUsername = "officerb_{$suffix}";
    $uStmtB = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, 'Officer B', ?, ?, 'hash', 'admin')");
    $uStmtB->bind_param('iss', $instB_id, $officerBEmail, $officerBUsername);
    $uStmtB->execute();
    $officerBId = (int)$uStmtB->insert_id;
    $uStmtB->close();

    // Record audit event for deleted student as target
    $auditService->record([
        'institution_id' => $instB_id,
        'actor_category' => 'admin',
        'actor_user_id' => $officerBId,
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => $delStr,
        'target_label' => 'Alice Deleted',
        'summary' => "Updated student Alice Deleted alice.deleted@example.invalid",
        'details' => "Personal record for alice.deleted@example.invalid",
    ]);

    // Record audit event for deleted student as actor
    $auditService->record([
        'institution_id' => $instB_id,
        'actor_category' => 'student',
        'actor_student_id' => $delStudentId,
        'actor_name_snapshot' => 'Alice Deleted',
        'actor_identifier_snapshot' => 'alice.deleted@example.invalid',
        'action_code' => 'STUDENT_PASSWORD_CHANGED',
        'module' => 'student',
        'summary' => "Alice Deleted student login event",
        'details' => "Password changed from portal",
    ]);

    // Delete student record from students table
    $conn->query("DELETE FROM students WHERE id = {$delStudentId}");
    $checkDeleted = $conn->query("SELECT id FROM students WHERE id = {$delStudentId}")->num_rows;
    dpaAssert($checkDeleted === 0, "Student record successfully purged from students table");

    // Preview without audit_sensitive (must find BOTH actor and target records via subject_ref, and scrub PII)
    $delPreviewMasked = $privacyService->previewSubjectRedaction($instB_id, 'student', $delStudentId, false);
    dpaAssert($delPreviewMasked['success'] === true, "previewSubjectRedaction succeeded for deleted subject");
    dpaAssert($delPreviewMasked['record_count'] === 2, "Found 2 audit records for deleted subject (both actor and target via subject_ref)");
    foreach ($delPreviewMasked['records'] as $mRec) {
        dpaAssert(!str_contains($mRec['summary'], 'Alice Deleted'), "Masked preview summary does not contain 'Alice Deleted'");
        dpaAssert(!str_contains($mRec['summary'], 'alice.deleted@example.invalid'), "Masked preview summary does not contain 'alice.deleted@example.invalid'");
        dpaAssert(!str_contains($mRec['details'], 'alice.deleted@example.invalid'), "Masked preview details does not contain 'alice.deleted@example.invalid'");
        dpaAssert($mRec['summary'] === '[Summary redacted - requires audit_sensitive permission]', "Masked preview summary is explicitly redacted notice");
        dpaAssert($mRec['details'] === 'Redacted (requires audit_sensitive permission)', "Masked preview details is explicitly redacted notice");
    }

    // Export without audit_sensitive (must find BOTH records and scrub PII for deleted subject)
    $delExportMasked = $privacyService->exportSubjectData($instB_id, 'student', $delStudentId, $officerBId, 'SAR for deleted subject', false);
    dpaAssert($delExportMasked['success'] === true, "exportSubjectData succeeded for deleted subject" . (!empty($delExportMasked['error']) ? ": {$delExportMasked['error']}" : ""));
    dpaAssert($delExportMasked['record_count'] === 2, "Exported 2 records for deleted subject");
    foreach ($delExportMasked['records'] as $mRec) {
        dpaAssert(!str_contains($mRec['summary'], 'Alice Deleted'), "Masked export summary does not contain 'Alice Deleted'");
        dpaAssert(!str_contains($mRec['summary'], 'alice.deleted@example.invalid'), "Masked export summary does not contain 'alice.deleted@example.invalid'");
        dpaAssert(!str_contains($mRec['details'], 'alice.deleted@example.invalid'), "Masked export details does not contain 'alice.deleted@example.invalid'");
        dpaAssert($mRec['summary'] === '[Summary redacted - requires audit_sensitive permission]', "Masked export summary is explicitly redacted notice");
    }

    // Preview with audit_sensitive (must retain raw details and summary)
    $delPreviewUnmasked = $privacyService->previewSubjectRedaction($instB_id, 'student', $delStudentId, true);
    dpaAssert($delPreviewUnmasked['success'] === true, "previewSubjectRedaction with audit_sensitive succeeded");
    dpaAssert($delPreviewUnmasked['record_count'] === 2, "Unmasked preview found 2 records");
    $unmaskedSummaries = implode(' ', array_column($delPreviewUnmasked['records'], 'summary'));
    dpaAssert(str_contains($unmaskedSummaries, 'Alice Deleted'), "Unmasked preview retains raw summary with 'Alice Deleted'");
    $unmaskedDetails = implode(' ', array_column($delPreviewUnmasked['records'], 'details'));
    dpaAssert(str_contains($unmaskedDetails, 'alice.deleted@example.invalid'), "Unmasked preview retains raw details");

    echo "\n=== All DPA SQL Binding & Pseudonymization Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    if ($instA_id > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM students WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM users WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$instA_id}");
    }
    if ($instB_id > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$instB_id}");
        $conn->query("DELETE FROM students WHERE institution_id = {$instB_id}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$instB_id}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$instB_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$instB_id}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
