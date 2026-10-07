<?php

return function(mysqli $conn): bool {
    $columns = [
        'severity' => "ALTER TABLE audit_events ADD COLUMN severity VARCHAR(10) NOT NULL DEFAULT 'info' AFTER outcome",
        'summary' => "ALTER TABLE audit_events ADD COLUMN summary VARCHAR(500) NULL AFTER severity",
        'changes_json' => "ALTER TABLE audit_events ADD COLUMN changes_json LONGTEXT NULL AFTER details",
        'idempotency_key' => "ALTER TABLE audit_events ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER request_id",
    ];
    foreach ($columns as $name => $sql) {
        $column = $conn->query("SHOW COLUMNS FROM audit_events LIKE '{$name}'");
        if ((!$column || $column->num_rows === 0) && !$conn->query($sql)) {
            throw new RuntimeException("m170 could not add {$name}: " . $conn->error);
        }
    }

    $index = $conn->query("SHOW INDEX FROM audit_events WHERE Key_name = 'uq_audit_idempotency'");
    if ((!$index || $index->num_rows === 0)
        && !$conn->query('ALTER TABLE audit_events ADD UNIQUE KEY uq_audit_idempotency (institution_id, idempotency_key)')) {
        throw new RuntimeException('m170 could not add audit idempotency index: ' . $conn->error);
    }
    return true;
};
