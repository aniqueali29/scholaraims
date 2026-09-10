<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

    $stmt = $conn->prepare('
        DELETE cp FROM fee_concession_policies cp
        JOIN fee_plans fp ON fp.id = cp.fee_plan_id
        WHERE cp.institution_id = ? AND fp.name LIKE ?
    ');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id = ? AND name LIKE ?)');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM fee_plans WHERE institution_id = ? AND name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$accountantEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true) || $accountantEmail === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_fee_concession_fixtures.php setup|cleanup ACCOUNTANT_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT institution_id FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $accountantEmail);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account) fail('Configured E2E accountant was not found.');

$institutionId = (int)$account['institution_id'];
cleanup($conn, $institutionId, $prefix);

if ($action === 'cleanup') {
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

$planName = $prefix . 'Concession Plan';
$stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, description, is_active) VALUES (?, ?, 'custom', 10000.00, 'E2E concession policy fixture', 1)");
$stmt->bind_param('is', $institutionId, $planName);
if (!$stmt->execute()) fail('Could not create fee plan fixture: ' . $stmt->error);
$planId = (int)$stmt->insert_id;
$stmt->close();

$itemLabel = $prefix . 'Tuition';
$stmt = $conn->prepare('INSERT INTO fee_plan_items (plan_id, label, amount, is_mandatory, sort_order) VALUES (?, ?, 10000.00, 1, 1)');
$stmt->bind_param('is', $planId, $itemLabel);
if (!$stmt->execute()) fail('Could not create fee plan item fixture: ' . $stmt->error);
$stmt->close();

echo json_encode([
    'status' => 'success',
    'institutionId' => $institutionId,
    'planId' => $planId,
    'planName' => $planName,
]) . PHP_EOL;
