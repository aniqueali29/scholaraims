<?php

return function(mysqli $conn): bool {
    $columns = [
        'audit_events' => [
            'retention_class' => "VARCHAR(30) NOT NULL DEFAULT 'operational' AFTER severity",
            'legal_hold' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER retention_class",
        ],
        'authentication_events' => [
            'legal_hold' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER expires_at",
        ],
    ];
    foreach ($columns as $table => $definitions) {
        foreach ($definitions as $column => $definition) {
            $escapedTable = str_replace('`', '``', $table);
            $escapedColumn = str_replace('`', '``', $column);
            $result = $conn->query("SHOW COLUMNS FROM `{$escapedTable}` LIKE '{$escapedColumn}'");
            if ($result === false) {
                throw new RuntimeException("m172 could not inspect {$table}.{$column}: " . $conn->error);
            }
            if ($result->num_rows > 0) {
                $result->free();
                continue;
            }
            $result->free();
            if (!$conn->query("ALTER TABLE `{$escapedTable}` ADD COLUMN `{$escapedColumn}` {$definition}")) {
                throw new RuntimeException("m172 could not add {$table}.{$column}: " . $conn->error);
            }
        }
    }

    $sql = "CREATE TABLE IF NOT EXISTS audit_retention_policies (
        institution_id INT NOT NULL,
        operational_days SMALLINT UNSIGNED NOT NULL DEFAULT 730,
        critical_days SMALLINT UNSIGNED NOT NULL DEFAULT 2555,
        student_activity_days SMALLINT UNSIGNED NOT NULL DEFAULT 365,
        authentication_days SMALLINT UNSIGNED NOT NULL DEFAULT 540,
        batch_size SMALLINT UNSIGNED NOT NULL DEFAULT 1000,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        updated_by INT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (institution_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m172 could not create audit_retention_policies: ' . $conn->error);
    }

    $indexes = [
        'audit_events' => [
            'idx_audit_retention' => '(institution_id, legal_hold, retention_class, created_at, id)',
        ],
        'authentication_events' => [
            'idx_auth_retention' => '(institution_id, legal_hold, created_at, id)',
        ],
    ];
    foreach ($indexes as $table => $items) {
        foreach ($items as $name => $definition) {
            $check = $conn->query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$name}'");
            if ($check && $check->num_rows > 0) continue;
            if (!$conn->query("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$definition}")) {
                throw new RuntimeException("m172 could not add {$name}: " . $conn->error);
            }
        }
    }

    if (!$conn->query("UPDATE audit_events SET retention_class = 'critical'
        WHERE retention_class = 'operational'
          AND (severity = 'critical' OR module IN ('finance', 'admission', 'permission', 'security', 'license', 'backup'))")) {
        throw new RuntimeException('m172 could not classify critical events: ' . $conn->error);
    }
    if (!$conn->query("UPDATE audit_events SET retention_class = 'student_activity'
        WHERE retention_class = 'operational' AND actor_category = 'student' AND severity = 'info'")) {
        throw new RuntimeException('m172 could not classify student events: ' . $conn->error);
    }
    return true;
};
