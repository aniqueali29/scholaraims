<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

function messaging_schema_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$database = 'scholaraims_sms_schema_test';
$admin = new mysqli($servername, $username, $password);
if ($admin->connect_error) throw new RuntimeException($admin->connect_error);

try {
    $admin->query("DROP DATABASE IF EXISTS `{$database}`");
    messaging_schema_assert($admin->query("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"), 'isolated fresh-install database is created');
    $fresh = new mysqli($servername, $username, $password, $database);
    if ($fresh->connect_error) throw new RuntimeException($fresh->connect_error);

    $schema = file_get_contents(__DIR__ . '/../install/schema.sql');
    messaging_schema_assert(is_string($schema) && $schema !== '', 'canonical installer schema is readable');
    if (!$fresh->multi_query($schema)) throw new RuntimeException('Schema import failed: ' . $fresh->error);
    do {
        if ($result = $fresh->store_result()) $result->free();
    } while ($fresh->more_results() && $fresh->next_result());
    if ($fresh->errno) throw new RuntimeException('Schema import failed: ' . $fresh->error);

    foreach (['sms_queue', 'sms_delivery_events', 'sms_worker_heartbeats', 'messaging_consents', 'messaging_suppressions', 'messaging_daily_usage', 'announcement_broadcast_jobs', 'announcement_popup_acknowledgements'] as $table) {
        $found = $fresh->query("SHOW TABLES LIKE '{$table}'");
        messaging_schema_assert($found && $found->num_rows === 1, "fresh schema contains {$table}");
    }
    $emailBroadcast = $fresh->query("SHOW COLUMNS FROM announcement_broadcast_jobs LIKE 'send_email'");
    messaging_schema_assert($emailBroadcast && $emailBroadcast->num_rows === 1, 'fresh announcement jobs support Email delivery');
    foreach (['show_login_popup', 'popup_delay_seconds'] as $column) {
        $found = $fresh->query("SHOW COLUMNS FROM announcements LIKE '{$column}'");
        messaging_schema_assert($found && $found->num_rows === 1, "fresh announcements contain {$column}");
    }
    $popupLoginHash = $fresh->query("SHOW COLUMNS FROM announcement_popup_acknowledgements LIKE 'login_session_hash'");
    messaging_schema_assert($popupLoginHash && $popupLoginHash->num_rows === 1, 'fresh popup acknowledgements contain login_session_hash');
    $popupIndexes = array_column($fresh->query('SHOW INDEX FROM announcement_popup_acknowledgements')->fetch_all(MYSQLI_ASSOC), 'Key_name');
    messaging_schema_assert(in_array('uq_announcement_popup_login', $popupIndexes, true), 'fresh popup acknowledgements enforce per-login uniqueness');
    foreach (['message_uuid', 'idempotency_key', 'recipient_user_id', 'recipient_name_snapshot', 'claim_token', 'provider_message_id', 'priority', 'scheduled_at', 'segment_count', 'consent_basis'] as $column) {
        $found = $fresh->query("SHOW COLUMNS FROM sms_queue LIKE '{$column}'");
        messaging_schema_assert($found && $found->num_rows === 1, "fresh queue contains {$column}");
    }
    foreach (['sms_default_country_calling_code', 'sms_timezone', 'sms_quiet_hours_enabled', 'sms_daily_segment_limit', 'sms_require_consent', 'smsgate_allow_insecure_lan'] as $column) {
        $found = $fresh->query("SHOW COLUMNS FROM global_attendance_settings LIKE '{$column}'");
        messaging_schema_assert($found && $found->num_rows === 1, "fresh settings contain {$column}");
    }
    $dailyLimit = $fresh->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'sms_daily_segment_limit'")->fetch_assoc();
    messaging_schema_assert((int)($dailyLimit['Default'] ?? 0) === 10000, 'fresh settings support attendance and finance SMS volume by default');
    $indexes = array_column($fresh->query('SHOW INDEX FROM sms_queue')->fetch_all(MYSQLI_ASSOC), 'Key_name');
    foreach (['uq_sms_queue_message_uuid', 'uq_sms_queue_idempotency', 'idx_sms_queue_claim_due', 'idx_sms_queue_priority_due', 'idx_sms_queue_recipient_user'] as $index) {
        messaging_schema_assert(in_array($index, $indexes, true), "fresh queue contains {$index}");
    }
    $fresh->close();
} finally {
    $admin->query("DROP DATABASE IF EXISTS `{$database}`");
    $admin->close();
}

echo "Messaging fresh-install schema checks passed.\n";
