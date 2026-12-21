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

    require_once __DIR__ . '/../includes/app_context.php';
    $rows = [
        ['name'=>'Morning','code'=>'AM','active'=>1],
        ['name'=>'Evening','code'=>'E','active'=>0],
        ['name'=>'Weekend','code'=>'W','active'=>0],
        ['name'=>'Early Bird','code'=>'EB','active'=>1],
    ];
    $defaults = AcademicShiftService::catalog($conn, $institutionId);
    $keep = [['name'=>'Morning','code'=>'M','active'=>1], ['name'=>'Evening','code'=>'E','active'=>1]];
    $maps = function () use ($conn, $institutionId, $configId) {
        $stmt = $conn->prepare('SELECT shift_template_map, shift_code_map FROM roll_number_configurations WHERE institution_id = ? AND id = ?');
        $stmt->bind_param('ii', $institutionId, $configId);
        $stmt->execute();
        return array_map(fn($map) => json_decode($map, true), $stmt->get_result()->fetch_assoc());
    };
    $before = $maps();
    foreach ($before as &$map) {
        rollAuditExpect(isset($map['weekend']), 'Default weekend setting exists.');
        unset($map['weekend']);
    }
    unset($map);
    $deleted = AcademicShiftService::save($conn, $institutionId, $keep, $email, 'Weekend', AcademicShiftService::revision($defaults));
    rollAuditExpect($deleted['status'] === 'success' && $maps() === $before, 'Only unused Weekend defaults removed.');
    $invalid = $rows;
    $invalid[3]['code'] = 'am';
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $invalid, $email)['status'] === 'error', 'Duplicate codes rejected.');
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $rows, $email)['status'] === 'success', 'Shift catalog saved.');
    rollAuditExpect(AcademicShiftService::names($conn, $institutionId) === ['Morning','Early Bird'], 'Retired shifts hidden.');
    rollAuditExpect(count(AcademicShiftService::names($conn, $institutionId, true)) === 4, 'Historical shifts retained.');
    $revision = AcademicShiftService::revision(AcademicShiftService::catalog($conn, $institutionId));
    $without = array_slice($rows, 0, 3);
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $without, $email)['status'] === 'error', 'Implicit removal blocked.');
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $without, $email, 'Early Bird', 'stale')['status'] === 'error', 'Stale deletion blocked.');
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $without, $email, 'Early Bird', $revision)['status'] === 'success', 'Unused shift removed.');
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $rows, $email)['status'] === 'success', 'Shift recreated.');
    $stmt = $conn->prepare("INSERT INTO students (institution_id, name, roll_no, shift) VALUES (?, 'DEV_TEST Shift', 'DEV_TEST_89', 'Early Bird')");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $blocked = AcademicShiftService::save($conn, $institutionId, $without, $email, 'Early Bird', $revision);
    rollAuditExpect($blocked['status'] === 'error' && str_contains($blocked['message'], '1 student'), 'Student reference blocks deletion with count.');
    rollAuditExpect((int)AcademicShiftService::studentCounts($conn, $institutionId)['early bird'] === 1, 'Student column matches blocker.');
    $rename = $rows;
    $rename[3]['name'] = 'Early';
    rollAuditExpect(AcademicShiftService::save($conn, $institutionId, $rename, $email, 'Early Bird', $revision)['status'] === 'error', 'Student reference blocks rename.');
    $stmt = $conn->prepare("SELECT roll_no FROM students WHERE institution_id = ? AND shift = 'Early Bird'");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    rollAuditExpect($stmt->get_result()->fetch_row()[0] === 'DEV_TEST_89', 'Existing student shift and roll preserved.');
    $pattern = 'X/{SHIFT_CODE}/{CLASS_CODE}/{SECTION}/{SEQ}';
    $settings = ['id'=>$configId,'reset_scope'=>'institution','is_default'=>1,'seq_padding'=>4,'starting_seq'=>7,
        'class_code_map'=>['1st Year'=>'Y1'], 'format_template'=>'{SHIFT_CODE}-{SEQ}', 'shift_template_map'=>['early bird'=>$pattern]];
    rollAuditExpect(!$service->saveConfiguration(['format_template'=>'{SEQ_BAD}'] + $settings)['success'], 'Unknown field rejected.');
    rollAuditExpect($service->saveConfiguration($settings)['success'], 'Custom template saved.');
    $before = $maps();
    $blocked = AcademicShiftService::save($conn, $institutionId, array_slice($rows, 1), $email, 'Morning', $revision);
    rollAuditExpect(str_contains($blocked['message'], 'custom shift code') && $before === $maps(), 'Custom code blocks deletion and rolls back template cleanup.');
    $ctx = ['shift'=>'Early Bird','section'=>'B','tech_code'=>'CS'];
    $preview = $service->previewRollNumber($pattern, $ctx, 4, 7, $service->getDefaultConfiguration());
    $issued = $service->generateRollNumber($ctx);
    rollAuditExpect($issued['roll_no'] === 'X/EB/Y1/B/0007' && $issued['roll_no'] === $preview, 'Custom shift preview and issued roll match.');
    rollAuditExpect($service->generateRollNumber(['shift'=>'Morning'] + $ctx)['roll_no'] === 'AM-0008', 'Shared counter advances across shifts.');
} finally {
    if ($institutionId > 0) {
        foreach (['students', 'admin_logs', 'audit_events', 'roll_number_sequences', 'roll_number_configurations'] as $table) {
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
