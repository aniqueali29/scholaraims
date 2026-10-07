<?php
/**
 * ScholarAIMS - Audit Integrity Fail-Closed Verification Test
 *
 * Proves:
 * - A valid record passes.
 * - A modified record fails.
 * - A NULL hash fails.
 * - An empty hash fails.
 * - A malformed hash fails.
 * - Unsupported version fails.
 * - Mixed valid and invalid rows produce correct granular counts and verified=false.
 * - Overall verified is NEVER true when any row is unverifiable.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

function tAssert(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

echo "=== Running Audit Integrity Fail-Closed Test Suite ===\n\n";

$institutionId = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // 1. Create test institution
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instName = "DEV_TEST_FAIL_CLOSED_{$suffix}";
    $instEmail = strtolower($instName) . "@example.invalid";
    $stmt->bind_param('ss', $instName, $instEmail);
    $stmt->execute();
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $auditService = new AuditEventService($conn);

    // -------------------------------------------------------------
    // Test 1: A valid record passes
    // -------------------------------------------------------------
    echo "--- Test 1: Valid Record Verification ---\n";
    $rec1 = $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 101,
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'target_type' => 'student',
        'target_id' => '1',
        'summary' => 'Initial valid student record',
        'details' => 'Student registration details',
    ]);
    tAssert($rec1 === true, "Recorded valid event #1");

    $res1 = $auditService->verifyIntegrity($institutionId);
    tAssert($res1['verified'] === true, "Single valid event reports verified=true");
    tAssert($res1['total_rows'] === 1, "total_rows is 1");
    tAssert($res1['verified_rows'] === 1, "verified_rows is 1");
    tAssert($res1['missing_hash_rows'] === 0, "missing_hash_rows is 0");
    tAssert($res1['mismatched_rows'] === 0, "mismatched_rows is 0");
    tAssert($res1['unsupported_version_rows'] === 0, "unsupported_version_rows is 0");
    tAssert(empty($res1['failures']), "failures array is empty");

    // -------------------------------------------------------------
    // Test 2: A modified record fails
    // -------------------------------------------------------------
    echo "\n--- Test 2: Modified Record Tamper Detection ---\n";
    $originalRow1 = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} ORDER BY id ASC LIMIT 1")->fetch_assoc();
    $firstRowId = (int)$originalRow1['id'];
    $conn->query("UPDATE audit_events SET summary = 'Tampered summary text' WHERE id = {$firstRowId}");

    $res2 = $auditService->verifyIntegrity($institutionId);
    tAssert($res2['verified'] === false, "Modified event reports verified=false");
    tAssert($res2['total_rows'] === 1, "total_rows is 1");
    tAssert($res2['verified_rows'] === 0, "verified_rows is 0");
    tAssert($res2['mismatched_rows'] === 1, "mismatched_rows is 1");
    tAssert(count($res2['failures']) === 1, "failures array has 1 item");
    tAssert($res2['failures'][0]['reason'] === 'mismatched_hash', "Failure reason is mismatched_hash");

    // Restore the exact original evidence; never bless modified content with a new hash.
    $restoreStmt = $conn->prepare("UPDATE audit_events SET summary = ?, integrity_hash = ?, integrity_version = ? WHERE id = ?");
    $restoreStmt->bind_param(
        'sssi',
        $originalRow1['summary'],
        $originalRow1['integrity_hash'],
        $originalRow1['integrity_version'],
        $firstRowId
    );
    $restoreStmt->execute();
    $restoreStmt->close();

    $res2Restored = $auditService->verifyIntegrity($institutionId);
    tAssert($res2Restored['verified'] === true, "Restored event reports verified=true");

    // -------------------------------------------------------------
    // Test 3: NULL hash fails
    // -------------------------------------------------------------
    echo "\n--- Test 3: NULL Hash Fails Closed ---\n";
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 101,
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'summary' => 'Null hash event',
    ]);
    $nullRowId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Null hash event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = NULL WHERE id = {$nullRowId}");

    $res3 = $auditService->verifyIntegrity($institutionId);
    tAssert($res3['verified'] === false, "Row with NULL integrity_hash causes verified=false");
    tAssert($res3['missing_hash_rows'] === 1, "missing_hash_rows is 1");
    tAssert(in_array($nullRowId, $res3['tampered_ids'], true), "NULL hash row appears in tampered_ids");
    $foundNullFailure = false;
    foreach ($res3['failures'] as $f) {
        if ($f['id'] === $nullRowId && $f['reason'] === 'missing_hash') {
            $foundNullFailure = true;
            break;
        }
    }
    tAssert($foundNullFailure, "NULL hash row explicitly flagged with reason 'missing_hash'");

    // Clean up null row
    $conn->query("DELETE FROM audit_events WHERE id = {$nullRowId}");

    // -------------------------------------------------------------
    // Test 4: Empty string hash fails
    // -------------------------------------------------------------
    echo "\n--- Test 4: Empty String Hash Fails Closed ---\n";
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 101,
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'summary' => 'Empty hash event',
    ]);
    $emptyRowId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Empty hash event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = '' WHERE id = {$emptyRowId}");

    $res4 = $auditService->verifyIntegrity($institutionId);
    tAssert($res4['verified'] === false, "Row with empty string integrity_hash causes verified=false");
    tAssert($res4['missing_hash_rows'] === 1, "missing_hash_rows is 1");
    tAssert(in_array($emptyRowId, $res4['tampered_ids'], true), "Empty hash row appears in tampered_ids");
    $foundEmptyFailure = false;
    foreach ($res4['failures'] as $f) {
        if ($f['id'] === $emptyRowId && $f['reason'] === 'missing_hash') {
            $foundEmptyFailure = true;
            break;
        }
    }
    tAssert($foundEmptyFailure, "Empty hash row explicitly flagged with reason 'missing_hash'");

    // Clean up empty row
    $conn->query("DELETE FROM audit_events WHERE id = {$emptyRowId}");

    // -------------------------------------------------------------
    // Test 5: Malformed hash fails
    // -------------------------------------------------------------
    echo "\n--- Test 5: Malformed Hash Fails Closed ---\n";
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 101,
        'action_code' => 'STUDENT_CREATED',
        'module' => 'student',
        'summary' => 'Malformed hash event',
    ]);
    $malformedRowId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Malformed hash event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = 'not_a_valid_64_char_hex_hash' WHERE id = {$malformedRowId}");

    $res5 = $auditService->verifyIntegrity($institutionId);
    tAssert($res5['verified'] === false, "Row with malformed integrity_hash causes verified=false");
    tAssert(in_array($malformedRowId, $res5['tampered_ids'], true), "Malformed hash row appears in tampered_ids");
    $foundMalformedFailure = false;
    foreach ($res5['failures'] as $f) {
        if ($f['id'] === $malformedRowId && $f['reason'] === 'malformed_hash') {
            $foundMalformedFailure = true;
            break;
        }
    }
    tAssert($foundMalformedFailure, "Malformed hash row explicitly flagged with reason 'malformed_hash'");

    // Clean up malformed row
    $conn->query("DELETE FROM audit_events WHERE id = {$malformedRowId}");

    // -------------------------------------------------------------
    // Test 6: Mixed valid and invalid rows
    // -------------------------------------------------------------
    echo "\n--- Test 6: Mixed Valid and Invalid Set Verification ---\n";
    // We already have row 1 (valid). Let's add row 2 (valid).
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 102,
        'action_code' => 'STAFF_ACTIVATED',
        'module' => 'staff',
        'summary' => 'Second valid event',
    ]);

    // Row 3: Tampered row (valid format hash, but wrong hash)
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 103,
        'action_code' => 'ATTENDANCE_MARKED',
        'module' => 'attendance',
        'summary' => 'Event to be tampered',
    ]);
    $tamperedRowId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Event to be tampered'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789' WHERE id = {$tamperedRowId}");

    // Row 4: NULL hash
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 104,
        'action_code' => 'FEE_INVOICE_GENERATED',
        'module' => 'fee',
        'summary' => 'Mixed NULL event',
    ]);
    $mixNullId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Mixed NULL event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = NULL WHERE id = {$mixNullId}");

    // Row 5: Empty hash
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 105,
        'action_code' => 'FEE_INVOICE_GENERATED',
        'module' => 'fee',
        'summary' => 'Mixed Empty event',
    ]);
    $mixEmptyId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Mixed Empty event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = '' WHERE id = {$mixEmptyId}");

    // Row 6: Malformed hash
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 106,
        'action_code' => 'FEE_INVOICE_GENERATED',
        'module' => 'fee',
        'summary' => 'Mixed Malformed event',
    ]);
    $mixMalformedId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Mixed Malformed event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_hash = 'invalid_short_hash' WHERE id = {$mixMalformedId}");

    // Row 7: Unsupported version
    $auditService->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_user_id' => 107,
        'action_code' => 'FEE_INVOICE_GENERATED',
        'module' => 'fee',
        'summary' => 'Mixed Unsupported version event',
    ]);
    $mixUnsupportedId = (int)$conn->query("SELECT id FROM audit_events WHERE institution_id = {$institutionId} AND summary = 'Mixed Unsupported version event'")->fetch_assoc()['id'];
    $conn->query("UPDATE audit_events SET integrity_version = 'v999' WHERE id = {$mixUnsupportedId}");

    $mixedRes = $auditService->verifyIntegrity($institutionId);

    tAssert($mixedRes['verified'] === false, "Mixed batch reports verified=false");
    tAssert($mixedRes['total_rows'] === 7, "total_rows is 7");
    tAssert($mixedRes['verified_rows'] === 2, "verified_rows is 2");
    tAssert($mixedRes['missing_hash_rows'] === 2, "missing_hash_rows is 2 (1 NULL + 1 empty)");
    tAssert($mixedRes['malformed_rows'] === 1, "malformed_rows is 1");
    tAssert($mixedRes['mismatched_rows'] === 1, "mismatched_rows is 1 (tampered hash)");
    tAssert($mixedRes['unsupported_version_rows'] === 1, "unsupported_version_rows is 1 (v999)");
    tAssert(count($mixedRes['tampered_ids']) === 5, "tampered_ids contains all 5 invalid records");
    tAssert(count($mixedRes['failures']) === 5, "failures array contains all 5 invalid records with breakdown");

    echo "\n=== All Fail-Closed Audit Integrity Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
