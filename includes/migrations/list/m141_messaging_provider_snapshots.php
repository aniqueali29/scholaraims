<?php

require_once __DIR__ . '/../../MessagingQueueService.php';

return function(mysqli $conn): bool {
    $table = $conn->query("SHOW TABLES LIKE 'sms_queue'");
    if (!$table) throw new RuntimeException('m141 failed checking sms_queue: ' . $conn->error);
    if ($table->num_rows === 0) {
        $table->free();
        return true;
    }
    $table->free();

    $addColumn = static function(string $name, string $definition) use ($conn): void {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM sms_queue LIKE '{$escaped}'");
        if (!$check) throw new RuntimeException("m141 failed checking sms_queue.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE sms_queue ADD COLUMN {$definition}")) {
            throw new RuntimeException("m141 failed adding sms_queue.{$name}: " . $conn->error);
        }
    };

    $addColumn('provider_config_ciphertext', '`provider_config_ciphertext` TEXT NULL AFTER `provider`');
    $addColumn('provider_config_fingerprint', '`provider_config_fingerprint` CHAR(64) NULL AFTER `provider_config_ciphertext`');

    $settingsSql = "SELECT q.id, q.messaging_mode,
                           s.messaging_service, s.smsgate_cloud_url, s.smsgate_local_ip,
                           s.smsgate_local_port, s.smsgate_username, s.smsgate_password,
                           s.smsgate_device_id, s.smsgate_allow_insecure_lan,
                           s.twilio_sid, s.twilio_token, s.twilio_phone,
                           s.twilio_whatsapp_sid, s.twilio_whatsapp_token,
                           s.twilio_whatsapp_phone, s.twilio_whatsapp_content_sid
                    FROM sms_queue q
                    JOIN global_attendance_settings s ON s.institution_id = q.institution_id
                    WHERE q.provider_config_ciphertext IS NULL
                      AND q.status IN ('pending','retry','processing','provider_accepted','uncertain')";
    $rows = $conn->query($settingsSql);
    if (!$rows) throw new RuntimeException('m141 failed loading active queue rows: ' . $conn->error);
    $update = $conn->prepare(
        'UPDATE sms_queue SET provider = ?, provider_config_ciphertext = ?, provider_config_fingerprint = ?
         WHERE id = ? AND provider_config_ciphertext IS NULL'
    );
    if (!$update) throw new RuntimeException('m141 failed preparing snapshot backfill: ' . $conn->error);
    while ($row = $rows->fetch_assoc()) {
        $snapshot = MessagingQueueService::createProviderSnapshot($row, (string)$row['messaging_mode']);
        if (empty($snapshot['success'])) {
            $update->close();
            $rows->free();
            throw new RuntimeException('m141 could not snapshot provider configuration for queue row ' . (int)$row['id']);
        }
        $provider = (string)$snapshot['provider'];
        $ciphertext = (string)$snapshot['ciphertext'];
        $fingerprint = (string)$snapshot['fingerprint'];
        $id = (int)$row['id'];
        $update->bind_param('sssi', $provider, $ciphertext, $fingerprint, $id);
        if (!$update->execute()) {
            $error = $update->error;
            $update->close();
            $rows->free();
            throw new RuntimeException('m141 failed snapshotting queue row ' . $id . ': ' . $error);
        }
    }
    $update->close();
    $rows->free();
    return true;
};
