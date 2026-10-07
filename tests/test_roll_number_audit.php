<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RollNumberService.php';

function rollAuditExpect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$userId = 0;
$configId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $name = 'DEV_TEST Roll Audit ' . $suffix;
    $email = 'dev_test_roll_audit_' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    rollAuditExpect($stmt->execute(), 'Isolated institution was created.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $password = password_hash('DEV_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'admin';
    $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issss', $institutionId, $name, $email, $password, $role);
    rollAuditExpect($stmt->execute(), 'Isolated audit actor was created.');
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $service = new RollNumberService($conn, $institutionId, $userId);
    $saved = $service->saveConfiguration([
        'name' => 'DEV_TEST Configuration ' . $suffix,
        'format_template' => '{YEAR_2}-{PROGRAM_CODE}-{SEQ}',
        'reset_scope' => 'session',
        'seq_padding' => 3,
        'starting_seq' => 1,
        'is_default' => 1,
    ]);
    rollAuditExpect(($saved['success'] ?? false) === true, 'Roll-number configuration was saved.');
    $configId = (int)($saved['id'] ?? 0);

    $scopeKey = 'session:DEV_TEST';
    $currentSequence = 9;
    $stmt = $conn->prepare('INSERT INTO roll_number_sequences (institution_id, config_id, scope_key, current_seq) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iisi', $institutionId, $configId, $scopeKey, $currentSequence);
    rollAuditExpect($stmt->execute(), 'Sequence fixture was created.');
    $stmt->close();
    rollAuditExpect($service->resetSequence($configId, $scopeKey), 'Sequence reset succeeded.');

    $stmt = $conn->prepare("SELECT action_code FROM audit_events WHERE institution_id = ? AND target_type = 'roll_number_configuration' ORDER BY id");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $actions = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'action_code');
    $stmt->close();
    rollAuditExpect($actions === ['ROLL_NUMBER_CONFIG_CREATED', 'ROLL_NUMBER_SEQUENCE_RESET'], 'Configuration and reset emitted canonical audit evidence.');
} finally {
    if ($institutionId > 0) {
        foreach (['audit_events', 'roll_number_sequences', 'roll_number_configurations'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
    }
    if ($userId > 0) $conn->query('DELETE FROM users WHERE id = ' . $userId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}

echo "Roll-number audit tests completed.\n";
