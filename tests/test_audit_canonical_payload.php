<?php
/**
 * ScholarAIMS - Canonical Integrity Payload Specification Test
 *
 * Proves:
 * - Collision resolution: Delimiter collision example produces different payloads and hashes.
 * - Changing any signed field alters payload and causes verification failure.
 * - Associative object key order does not alter canonical output (key-order invariance).
 * - Sequential array (list) order remains meaningful and preserved.
 * - NULL and empty string produce distinct payloads.
 * - Numeric and string values remain distinguishable (type preservation).
 * - Explicit versioning: v1 and v2 hashes are distinguished and never silently confused.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuthenticationEventService.php';

function canonAssert(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

echo "=== Running Canonical Integrity Payload Test Suite ===\n\n";

$checkpointTestTransaction = false;
try {
    $baseRow = [
        'institution_id' => 1,
        'actor_category' => 'admin',
        'actor_user_id' => 10,
        'actor_student_id' => null,
        'subject_ref' => 'subref-test-token-12345',
        'actor_name_snapshot' => 'Admin User',
        'actor_identifier_snapshot' => 'admin@example.invalid',
        'actor_identifier_masked' => 'adm***@example.invalid',
        'actor_role_snapshot' => 'admin',
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => '42',
        'target_label' => 'Jane Doe',
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => 'Created student',
        'details' => 'Student registration completed',
        'changes_json' => '{"class": "10A"}',
        'metadata_json' => '{"ip_lookup": "internal"}',
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'request_id' => 'req-canon-100',
        'idempotency_key' => 'idemp-canon-100',
        'source_table' => 'students',
        'source_id' => 42,
        'created_at' => '2026-10-06 12:00:00',
    ];

    // -------------------------------------------------------------
    // Test 1: Delimiter Collision Resolution
    // -------------------------------------------------------------
    echo "--- Test 1: Delimiter Collision Resolution ---\n";
    $rowA = $baseRow;
    $rowA['summary'] = 'alpha|beta';
    $rowA['details'] = 'gamma';

    $rowB = $baseRow;
    $rowB['summary'] = 'alpha';
    $rowB['details'] = 'beta|gamma';

    // Verify V1 produces collision
    $payloadV1_A = AuditEventService::buildIntegrityPayloadV1($rowA);
    $payloadV1_B = AuditEventService::buildIntegrityPayloadV1($rowB);
    canonAssert($payloadV1_A === $payloadV1_B, "V1 legacy payload collides on delimiter boundaries ('alpha|beta' + 'gamma' == 'alpha' + 'beta|gamma')");
    $hashV1_A = AuditEventService::computeIntegrityHash($rowA, null, 'v1');
    $hashV1_B = AuditEventService::computeIntegrityHash($rowB, null, 'v1');
    canonAssert($hashV1_A === $hashV1_B, "V1 legacy hash collides for both rows");

    // Verify V2 resolves collision
    $payloadV2_A = AuditEventService::buildIntegrityPayloadV2($rowA);
    $payloadV2_B = AuditEventService::buildIntegrityPayloadV2($rowB);
    canonAssert($payloadV2_A !== $payloadV2_B, "V2 canonical payload is distinct for both rows");
    $hashV2_A = AuditEventService::computeIntegrityHash($rowA, null, 'v2');
    $hashV2_B = AuditEventService::computeIntegrityHash($rowB, null, 'v2');
    canonAssert($hashV2_A !== $hashV2_B, "V2 canonical hash differs completely between both rows");

    // -------------------------------------------------------------
    // Test 2: Field Modification Sensitivity (Every Signed Field Tested)
    // -------------------------------------------------------------
    echo "\n--- Test 2: Sensitive Field Verification (All Signed Fields) ---\n";
    $baseHash = AuditEventService::computeIntegrityHash($baseRow, null, 'v2');

    $mutations = [
        'institution_id' => 2,
        'actor_category' => 'staff',
        'actor_user_id' => 99,
        'actor_student_id' => 55,
        'subject_ref' => 'subref-modified-token-99999',
        'actor_name_snapshot' => 'Different Admin',
        'actor_identifier_snapshot' => 'diff@example.invalid',
        'actor_identifier_masked' => 'diff***@example.invalid',
        'actor_role_snapshot' => 'principal',
        'action_code' => 'STUDENT_UPDATED',
        'module' => 'academic',
        'target_type' => 'user',
        'target_id' => '999',
        'target_label' => 'Different Label',
        'outcome' => 'failure',
        'severity' => 'critical',
        'retention_class' => 'operational',
        'summary' => 'Different summary',
        'details' => 'Different details',
        'changes_json' => '{"class": "10B"}',
        'metadata_json' => '{"ip_lookup": "external"}',
        'ip_address' => '10.0.0.1',
        'user_agent' => 'DifferentBrowser/2.0',
        'request_id' => 'req-different',
        'idempotency_key' => 'idemp-different',
        'source_table' => 'users',
        'source_id' => 999,
        'created_at' => '2026-10-06 12:00:01',
    ];

    foreach ($mutations as $field => $newValue) {
        $mutated = $baseRow;
        $mutated[$field] = $newValue;
        $mutatedHash = AuditEventService::computeIntegrityHash($mutated, null, 'v2');
        if ($field === 'subject_ref') {
            canonAssert($mutatedHash === $baseHash, "Historical V2 payload semantics do not include subject_ref");
        } else {
            canonAssert($mutatedHash !== $baseHash, "Modifying '{$field}' changes canonical V2 hash");
        }
    }
    $baseHashV3 = AuditEventService::computeIntegrityHash($baseRow, null, 'v3');
    $subjectRefMutation = $baseRow;
    $subjectRefMutation['subject_ref'] = $mutations['subject_ref'];
    canonAssert(AuditEventService::computeIntegrityHash($subjectRefMutation, null, 'v3') !== $baseHashV3, "V3 signs subject_ref");

    // -------------------------------------------------------------
    // Test 3: Associative Object Key Order Invariance
    // -------------------------------------------------------------
    echo "\n--- Test 3: Associative Key Order Invariance ---\n";
    $rowKeyOrder1 = $baseRow;
    $rowKeyOrder1['changes_json'] = '{"zebra": 100, "apple": 200, "mango": 300}';
    $rowKeyOrder1['metadata_json'] = '{"nested": {"z": 1, "a": 2}}';

    $rowKeyOrder2 = $baseRow;
    $rowKeyOrder2['changes_json'] = '{"apple": 200, "mango": 300, "zebra": 100}';
    $rowKeyOrder2['metadata_json'] = '{"nested": {"a": 2, "z": 1}}';

    $payloadKey1 = AuditEventService::buildIntegrityPayloadV2($rowKeyOrder1);
    $payloadKey2 = AuditEventService::buildIntegrityPayloadV2($rowKeyOrder2);
    canonAssert($payloadKey1 === $payloadKey2, "Payloads with different associative JSON key order produce identical canonical output");

    $hashKey1 = AuditEventService::computeIntegrityHash($rowKeyOrder1, null, 'v2');
    $hashKey2 = AuditEventService::computeIntegrityHash($rowKeyOrder2, null, 'v2');
    canonAssert($hashKey1 === $hashKey2, "Hashes with different associative JSON key order are identical");

    // -------------------------------------------------------------
    // Test 4: Array Order Significance
    // -------------------------------------------------------------
    echo "\n--- Test 4: Array (List) Order Significance ---\n";
    $rowList1 = $baseRow;
    $rowList1['changes_json'] = '{"items": [1, 2, 3]}';

    $rowList2 = $baseRow;
    $rowList2['changes_json'] = '{"items": [3, 2, 1]}';

    $payloadList1 = AuditEventService::buildIntegrityPayloadV2($rowList1);
    $payloadList2 = AuditEventService::buildIntegrityPayloadV2($rowList2);
    canonAssert($payloadList1 !== $payloadList2, "Lists with different element ordering produce different canonical payloads");

    $hashList1 = AuditEventService::computeIntegrityHash($rowList1, null, 'v2');
    $hashList2 = AuditEventService::computeIntegrityHash($rowList2, null, 'v2');
    canonAssert($hashList1 !== $hashList2, "Lists with different element ordering produce different hashes");

    // -------------------------------------------------------------
    // Test 5: NULL vs Empty String Distinction
    // -------------------------------------------------------------
    echo "\n--- Test 5: NULL vs Empty String Distinction ---\n";
    $rowNullDetails = $baseRow;
    $rowNullDetails['details'] = null;

    $rowEmptyDetails = $baseRow;
    $rowEmptyDetails['details'] = '';

    $payloadNull = AuditEventService::buildIntegrityPayloadV2($rowNullDetails);
    $payloadEmpty = AuditEventService::buildIntegrityPayloadV2($rowEmptyDetails);
    canonAssert($payloadNull !== $payloadEmpty, "NULL details and empty string details produce different canonical payloads");

    $hashNull = AuditEventService::computeIntegrityHash($rowNullDetails, null, 'v2');
    $hashEmpty = AuditEventService::computeIntegrityHash($rowEmptyDetails, null, 'v2');
    canonAssert($hashNull !== $hashEmpty, "NULL details and empty string details produce different hashes");

    // NULL vs Empty string vs Literal 'null' in changes_json and metadata_json
    $rowNullChanges = $baseRow;
    $rowNullChanges['changes_json'] = null;
    $rowEmptyChanges = $baseRow;
    $rowEmptyChanges['changes_json'] = '';
    $rowLiteralNullChanges = $baseRow;
    $rowLiteralNullChanges['changes_json'] = 'null';

    $payloadNullC = AuditEventService::buildIntegrityPayloadV2($rowNullChanges);
    $payloadEmptyC = AuditEventService::buildIntegrityPayloadV2($rowEmptyChanges);
    $payloadLiteralC = AuditEventService::buildIntegrityPayloadV2($rowLiteralNullChanges);

    canonAssert($payloadNullC !== $payloadEmptyC, "NULL changes_json and empty string changes_json produce different canonical payloads");
    canonAssert($payloadEmptyC !== $payloadLiteralC, "Empty string changes_json and literal 'null' changes_json produce different canonical payloads");
    canonAssert($payloadNullC !== $payloadLiteralC, "NULL changes_json and literal 'null' changes_json produce different canonical payloads");

    $hashNullC = AuditEventService::computeIntegrityHash($rowNullChanges, null, 'v2');
    $hashEmptyC = AuditEventService::computeIntegrityHash($rowEmptyChanges, null, 'v2');
    $hashLiteralC = AuditEventService::computeIntegrityHash($rowLiteralNullChanges, null, 'v2');

    canonAssert($hashNullC !== $hashEmptyC, "NULL changes_json and empty string changes_json produce different hashes");
    canonAssert($hashEmptyC !== $hashLiteralC, "Empty string changes_json and literal 'null' changes_json produce different hashes");
    canonAssert($hashNullC !== $hashLiteralC, "NULL changes_json and literal 'null' changes_json produce different hashes");

    // Metadata JSON NULL vs Empty string vs Literal 'null'
    $rowNullMeta = $baseRow;
    $rowNullMeta['metadata_json'] = null;
    $rowEmptyMeta = $baseRow;
    $rowEmptyMeta['metadata_json'] = '';
    $rowLiteralNullMeta = $baseRow;
    $rowLiteralNullMeta['metadata_json'] = 'null';

    $payloadNullM = AuditEventService::buildIntegrityPayloadV2($rowNullMeta);
    $payloadEmptyM = AuditEventService::buildIntegrityPayloadV2($rowEmptyMeta);
    $payloadLiteralM = AuditEventService::buildIntegrityPayloadV2($rowLiteralNullMeta);

    canonAssert($payloadNullM !== $payloadEmptyM, "NULL metadata_json and empty string metadata_json produce different canonical payloads");
    canonAssert($payloadEmptyM !== $payloadLiteralM, "Empty string metadata_json and literal 'null' metadata_json produce different canonical payloads");
    canonAssert($payloadNullM !== $payloadLiteralM, "NULL metadata_json and literal 'null' metadata_json produce different canonical payloads");

    // -------------------------------------------------------------
    // Test 6: Numeric vs String Distinction
    // -------------------------------------------------------------
    echo "\n--- Test 6: Numeric vs String Type Preservation ---\n";
    $rowNum = $baseRow;
    $rowNum['changes_json'] = '{"score": 100}';

    $rowStr = $baseRow;
    $rowStr['changes_json'] = '{"score": "100"}';

    $payloadNum = AuditEventService::buildIntegrityPayloadV2($rowNum);
    $payloadStr = AuditEventService::buildIntegrityPayloadV2($rowStr);
    canonAssert($payloadNum !== $payloadStr, "Integer 100 and string '100' produce different canonical payloads");

    $hashNum = AuditEventService::computeIntegrityHash($rowNum, null, 'v2');
    $hashStr = AuditEventService::computeIntegrityHash($rowStr, null, 'v2');
    canonAssert($hashNum !== $hashStr, "Integer 100 and string '100' produce different hashes");

    // -------------------------------------------------------------
    // Test 7: Historical Versioning & No Silent Reinterpretation
    // -------------------------------------------------------------
    echo "\n--- Test 7: Historical Version Disambiguation ---\n";
    $hashV1 = AuditEventService::computeIntegrityHash($baseRow, null, 'v1');
    $hashV2 = AuditEventService::computeIntegrityHash($baseRow, null, 'v2');
    $hashV3 = AuditEventService::computeIntegrityHash($baseRow, null, 'v3');
    $hashV4 = AuditEventService::computeIntegrityHash($baseRow, null, 'v4');
    canonAssert($hashV1 !== $hashV2, "V1 hash and V2 hash are distinct for the same base data");
    canonAssert($hashV2 !== $hashV3, "V2 hash and V3 hash are distinct for the same base data");
    canonAssert($hashV3 !== $hashV4, "V3 hash and V4 hash are distinct for the same base data");

    // Verify that checking v1 hash against v2 algorithm fails (no silent reinterpretation)
    $matchesV2 = hash_equals($hashV2, $hashV1);
    canonAssert(!$matchesV2, "V1 hash fails verification when checked against V2 algorithm");

    echo "\n--- Test 7B: V4 Immutable Subject Binding ---\n";
    $boundV4 = $baseRow;
    $boundV4['actor_user_id'] = 10;
    $boundV4['actor_student_id'] = null;
    $boundV4['subject_ref'] = AuditEventService::computeSubjectRef((int)$boundV4['institution_id'], 'user', 10);
    $boundV4['integrity_version'] = 'v4';
    $boundV4['integrity_hash'] = AuditEventService::computeIntegrityHash($boundV4, null, 'v4');
    canonAssert(AuditEventService::verifyRowIntegrity($boundV4) === 'verified', "V4 verifies a live actor ID bound to its signed subject_ref");

    $swappedActor = $boundV4;
    $swappedActor['actor_user_id'] = 99;
    canonAssert(AuditEventService::computeIntegrityHash($swappedActor, null, 'v4') === $boundV4['integrity_hash'], "V4 excludes mutable actor foreign keys from the HMAC payload");
    canonAssert(AuditEventService::verifyRowIntegrity($swappedActor) === 'mismatched', "V4 rejects an actor ID that does not match signed subject_ref");

    $deletedActor = $boundV4;
    $deletedActor['actor_user_id'] = null;
    canonAssert(AuditEventService::verifyRowIntegrity($deletedActor) === 'verified', "V4 remains verifiable after ON DELETE SET NULL while retaining signed subject_ref");

    // -------------------------------------------------------------
    // Test 8: Authentication Event Canonical Payload & Subject-Ref Sensitivity
    // -------------------------------------------------------------
    echo "\n--- Test 8: Authentication Event Canonical Payload Sensitivity ---\n";
    $authBase = [
        'institution_id' => 1,
        'scope' => 'tenant',
        'actor_category' => 'user_staff',
        'user_id' => 42,
        'student_id' => null,
        'subject_ref' => 'auth-subref-token-abc123',
        'role_snapshot' => 'staff',
        'identifier_masked' => 'st***@example.invalid',
        'identifier_snapshot' => 'staff@example.invalid',
        'identifier_hash' => hash('sha256', 'staff@example.invalid'),
        'event_type' => 'login_success',
        'authentication_stage' => 'password',
        'outcome' => 'success',
        'reason_code' => 'valid_credentials',
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Browser/1.0',
        'session_hash' => hash('sha256', 'sess-123'),
        'request_id' => 'req-auth-123',
        'expires_at' => '2026-10-06 14:00:00',
        'source_table' => 'users',
        'source_id' => 42,
        'created_at' => '2026-10-06 12:00:00',
    ];
    $baseAuthHash = AuthenticationEventService::computeIntegrityHash($authBase, null, 'v3');

    $authMutations = [
        'institution_id' => 2,
        'scope' => 'platform_unresolved',
        'actor_category' => 'unknown',
        'user_id' => 99,
        'student_id' => 12,
        'subject_ref' => 'auth-subref-tampered-xyz999',
        'role_snapshot' => 'admin',
        'identifier_masked' => 'ad***@example.invalid',
        'identifier_snapshot' => 'admin@example.invalid',
        'identifier_hash' => hash('sha256', 'other'),
        'event_type' => 'login_failure',
        'authentication_stage' => '2fa',
        'outcome' => 'failure',
        'reason_code' => 'invalid_otp',
        'ip_address' => '10.0.0.99',
        'user_agent' => 'OtherBrowser/2.0',
        'session_hash' => hash('sha256', 'sess-456'),
        'request_id' => 'req-auth-999',
        'expires_at' => '2026-10-06 16:00:00',
        'source_table' => 'students',
        'source_id' => 12,
        'created_at' => '2026-10-06 12:05:00',
    ];

    foreach ($authMutations as $aField => $aNewVal) {
        $aMutated = $authBase;
        $aMutated[$aField] = $aNewVal;
        $aMutatedHash = AuthenticationEventService::computeIntegrityHash($aMutated, null, 'v3');
        canonAssert($aMutatedHash !== $baseAuthHash, "Modifying auth field '{$aField}' changes canonical hash");
    }

    $authV4 = $authBase;
    $authV4['subject_ref'] = AuditEventService::computeSubjectRef(1, 'user', 42);
    $authV4['integrity_version'] = 'v4';
    $authV4['integrity_hash'] = AuthenticationEventService::computeIntegrityHash($authV4, null, 'v4');
    canonAssert(AuthenticationEventService::verifyRowIntegrity($authV4) === 'verified', "Authentication V4 verifies a user ID bound to signed subject_ref");
    $authV4Swapped = $authV4;
    $authV4Swapped['user_id'] = 99;
    canonAssert(AuthenticationEventService::verifyRowIntegrity($authV4Swapped) === 'mismatched', "Authentication V4 rejects a swapped user ID");
    $authV4Deleted = $authV4;
    $authV4Deleted['user_id'] = null;
    canonAssert(AuthenticationEventService::verifyRowIntegrity($authV4Deleted) === 'verified', "Authentication V4 survives ON DELETE SET NULL with signed subject_ref intact");

    // -------------------------------------------------------------
    // Test 9: Ledger Checkpoint Sequence, Integrity & Gap Detection
    // -------------------------------------------------------------
    echo "\n--- Test 9: Ledger Checkpoint Deletion & Gap Detection ---\n";
    $testInst = (int)($conn->query("SELECT id FROM institutions ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 1);
    $auditSvc = new AuditEventService($conn);
    $conn->begin_transaction();
    $checkpointTestTransaction = true;

    // Isolate checkpoint manipulation; this transaction is always rolled back.
    $conn->query("DELETE FROM audit_ledger_checkpoints WHERE institution_id = {$testInst}");
    $conn->query("DELETE FROM audit_ledger_state WHERE institution_id = {$testInst}");

    // Create 3 fixture events
    $evIds = [];
    for ($i = 1; $i <= 3; $i++) {
        $auditSvc->record([
            'institution_id' => $testInst,
            'actor_category' => 'admin',
            'action_code' => 'STUDENT_CREATED',
            'module' => 'student',
            'summary' => "Ledger checkpoint test event {$i}",
        ]);
        $rowIdRes = (int)($conn->query("SELECT id FROM audit_events WHERE institution_id = {$testInst} AND summary = 'Ledger checkpoint test event {$i}' ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
        $evIds[] = $rowIdRes;
    }

    $cp = $auditSvc->createLedgerCheckpoint($testInst);
    canonAssert($cp !== null && !empty($cp['checkpoint_hash']), "Ledger checkpoint created successfully");

    $cpVerifyBefore = $auditSvc->verifyLedgerCheckpoints($testInst);
    canonAssert($cpVerifyBefore['checkpoints_verified'] === true, "Ledger checkpoints verify as valid initially");

    // Simulate row deletion within the checkpointed range (gap / physical tampering)
    $deletedRowId = $evIds[1];
    $savedRow = $conn->query("SELECT * FROM audit_events WHERE id = {$deletedRowId}")->fetch_assoc();
    $conn->query("DELETE FROM audit_events WHERE id = {$deletedRowId}");

    $cpVerifyAfterDelete = $auditSvc->verifyLedgerCheckpoints($testInst);
    canonAssert($cpVerifyAfterDelete['checkpoints_verified'] === false, "Physical deletion of row in checkpoint range detected");
    $tamperedCp = $cpVerifyAfterDelete['tampered_checkpoints'][0] ?? [];
    canonAssert(($tamperedCp['reason'] ?? '') === 'row_deletion_or_gap_detected', "Failure reason is explicitly 'row_deletion_or_gap_detected'");

    // verifyIntegrity overall must fail closed on checkpoint gap
    $integRes = $auditSvc->verifyIntegrity($testInst);
    canonAssert($integRes['verified'] === false, "verifyIntegrity() fails closed when ledger checkpoint detects deletion/gap");
    canonAssert($integRes['checkpoints_verified'] === false, "verifyIntegrity() reports checkpoints_verified=false");

    // Restore the deleted row
    $insCols = [];
    $insVals = [];
    $insTypes = '';
    $insParams = [];
    foreach ($savedRow as $k => $v) {
        $insCols[] = $k;
        $insVals[] = '?';
        $insParams[] = $v;
        $insTypes .= (is_int($v) ? 'i' : 's');
    }
    $restoreSql = "INSERT INTO audit_events (" . implode(',', $insCols) . ") VALUES (" . implode(',', $insVals) . ")";
    $rStmt = $conn->prepare($restoreSql);
    $rStmt->bind_param($insTypes, ...$insParams);
    $rStmt->execute();
    $rStmt->close();

    $cpVerifyRestored = $auditSvc->verifyLedgerCheckpoints($testInst);
    canonAssert($cpVerifyRestored['checkpoints_verified'] === true, "Ledger checkpoints pass again after restoring deleted row");

    $conn->rollback();
    $checkpointTestTransaction = false;

    echo "\n=== All Canonical Integrity Payload Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    if ($checkpointTestTransaction) $conn->rollback();
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}
