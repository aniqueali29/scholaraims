<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $table, string $name, string $definition) use ($conn): void {
        $table = str_replace('`', '', $table);
        $nameEsc = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$nameEsc}'");
        if (!$check) throw new RuntimeException("m138 failed checking {$table}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m138 failed adding {$table}.{$name}: " . $conn->error);
        }
    };

    $addColumn('global_attendance_settings', 'twilio_whatsapp_content_sid', "`twilio_whatsapp_content_sid` VARCHAR(100) DEFAULT NULL AFTER `twilio_whatsapp_phone`");
    $addColumn('sms_queue', 'provider_template_id', "`provider_template_id` VARCHAR(100) DEFAULT NULL AFTER `template_version`");

    $conn->query(
        "UPDATE sms_queue SET status='blocked', safe_error_code='LEGACY_EMAIL_MISROUTED',
            phone_number='[redacted]', message='[redacted]', error_message=NULL,
            content_redacted_at=COALESCE(content_redacted_at,NOW())
         WHERE messaging_mode='email' AND content_redacted_at IS NULL"
    );
    $allowed = "'attendance','announcement','fee','custom','general'";
    $conn->query("UPDATE sms_queue SET source='general' WHERE source IS NULL OR source='' OR source NOT IN ({$allowed})");

    $rows = $conn->query("SELECT id,phone_number FROM sms_queue WHERE messaging_mode IN ('sms','whatsapp') AND phone_number <> '[redacted]'");
    if ($rows) {
        $update = $conn->prepare('UPDATE sms_queue SET phone_number=? WHERE id=?');
        while ($row = $rows->fetch_assoc()) {
            $raw = trim((string)$row['phone_number']);
            $hasPlus = str_starts_with($raw, '+');
            $digits = preg_replace('/\D/', '', $raw);
            if (!$hasPlus && strlen($digits) === 11 && str_starts_with($digits, '0')) $digits = '92' . substr($digits, 1);
            elseif (!$hasPlus && strlen($digits) === 10 && str_starts_with($digits, '3')) $digits = '92' . $digits;
            if (strlen($digits) < 7 || strlen($digits) > 15 || str_starts_with($digits, '0')) continue;
            $phone = '+' . $digits;
            $id = (int)$row['id'];
            $update->bind_param('si', $phone, $id);
            $update->execute();
        }
        $update->close();
        $rows->free();
    }
    return true;
};
