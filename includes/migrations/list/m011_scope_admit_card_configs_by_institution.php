<?php
/**
 * Scope admit card designer settings per institution.
 */
return function($conn) {
    $col = $conn->query("SHOW COLUMNS FROM admit_card_configs LIKE 'institution_id'");
    if ($col && $col->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admit_card_configs ADD COLUMN institution_id INT(11) NULL AFTER id")) {
            error_log("[MIGRATION_ERROR] Failed to add admit_card_configs.institution_id: " . $conn->error);
            return false;
        }

        if (!$conn->query("UPDATE admit_card_configs SET institution_id = (SELECT id FROM institutions ORDER BY id ASC LIMIT 1) WHERE institution_id IS NULL")) {
            error_log("[MIGRATION_ERROR] Failed to backfill admit_card_configs.institution_id: " . $conn->error);
            return false;
        }

        $nulls = $conn->query("SELECT COUNT(*) AS c FROM admit_card_configs WHERE institution_id IS NULL");
        $nullCount = $nulls ? (int)($nulls->fetch_assoc()['c'] ?? 0) : 0;
        if ($nullCount > 0) {
            error_log("[MIGRATION_ERROR] Cannot make admit_card_configs.institution_id NOT NULL while institutions table is empty.");
            return false;
        }

        if (!$conn->query("ALTER TABLE admit_card_configs MODIFY COLUMN institution_id INT(11) NOT NULL")) {
            error_log("[MIGRATION_ERROR] Failed to require admit_card_configs.institution_id: " . $conn->error);
            return false;
        }
    }

    $idx = $conn->query("SHOW INDEX FROM admit_card_configs WHERE Key_name = 'idx_admit_card_configs_institution'");
    if ($idx && $idx->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admit_card_configs ADD INDEX idx_admit_card_configs_institution (institution_id)")) {
            error_log("[MIGRATION_ERROR] Failed to add admit_card_configs institution index: " . $conn->error);
            return false;
        }
    }

    $constraint = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admit_card_configs' AND CONSTRAINT_NAME = 'fk_admit_card_configs_institution'");
    if ($constraint && $constraint->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admit_card_configs ADD CONSTRAINT fk_admit_card_configs_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE")) {
            error_log("[MIGRATION_ERROR] Failed to add admit_card_configs institution constraint: " . $conn->error);
            return false;
        }
    }

    return true;
};
