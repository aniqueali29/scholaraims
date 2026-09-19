<?php
/**
 * Test: Staff HR dossier profile token guard.
 *
 * Verifies that staff profile links are bound to the requested staff id,
 * institution id, and current session, so editing only the URL id fails.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/StaffService.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function expectTrue(bool $condition, string $message): void {
    if (!$condition) {
        echo "  [FAIL] $message\n";
        exit(1);
    }
    echo "  [PASS] $message\n";
}

echo "========================================================================\n";
echo "      Staff HR Dossier Profile Token Guard Test                         \n";
echo "========================================================================\n\n";

$instRes = $conn->query("SELECT id FROM institutions ORDER BY id ASC LIMIT 1");
$instRow = $instRes ? $instRes->fetch_assoc() : null;
$institutionId = $instRow ? (int)$instRow['id'] : 1;

$staffStmt = $conn->prepare("
    SELECT id
    FROM users
    WHERE institution_id = ?
      AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
    ORDER BY id ASC
    LIMIT 2
");
$staffStmt->bind_param('i', $institutionId);
$staffStmt->execute();
$staffRows = $staffStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$staffStmt->close();

if (count($staffRows) < 2) {
    echo "  [SKIP] Need at least two staff records to verify id tampering.\n";
    exit(0);
}

$staffId = (int)$staffRows[0]['id'];
$otherStaffId = (int)$staffRows[1]['id'];

$token = StaffService::getStaffProfileToken($staffId, $institutionId);

expectTrue($token !== '', 'Generated staff profile token is not empty');
expectTrue(StaffService::verifyStaffProfileToken($staffId, $institutionId, $token), 'Valid token opens its matching staff profile');
expectTrue(!StaffService::verifyStaffProfileToken($otherStaffId, $institutionId, $token), 'Changing only the URL id is blocked');
expectTrue(!StaffService::verifyStaffProfileToken($staffId, $institutionId + 999999, $token), 'Changing institution context is blocked');
expectTrue(!StaffService::verifyStaffProfileToken($staffId, $institutionId, ''), 'Missing token is blocked');

echo "\n========================================================================\n";
echo "ALL STAFF PROFILE TOKEN GUARD TESTS PASSED.\n";
echo "========================================================================\n";
