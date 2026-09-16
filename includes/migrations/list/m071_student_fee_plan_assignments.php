<?php
/**
 * Migration m071: Multiple Fee Plan Assignments per Student
 * Creates the tenant-scoped student_fee_plan_assignments table to support
 * assigning multiple fee packages (e.g. one-time admission + annual/installment tuition).
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `student_fee_plan_assignments` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT NOT NULL,
        `session_id` INT NULL,
        `student_id` INT NOT NULL,
        `fee_plan_id` INT NOT NULL,
        `billing_mode` VARCHAR(20) NOT NULL DEFAULT 'annual',
        `installment_count` TINYINT UNSIGNED NULL DEFAULT NULL,
        `start_date` DATE NULL DEFAULT NULL,
        `first_due_date` DATE NULL DEFAULT NULL,
        `status` VARCHAR(20) NOT NULL DEFAULT 'active',
        `active_unique_key` VARCHAR(100) GENERATED ALWAYS AS (IF(`status` = 'active', CONCAT(`institution_id`, '_', `student_id`, '_', `fee_plan_id`), NULL)) STORED,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_sfpa_active_student_plan` (`active_unique_key`),
        KEY `idx_sfpa_inst_student` (`institution_id`, `student_id`),
        KEY `idx_sfpa_inst_plan` (`institution_id`, `fee_plan_id`),
        KEY `idx_sfpa_inst_session` (`institution_id`, `session_id`),
        KEY `idx_sfpa_inst_status` (`institution_id`, `status`),
        CONSTRAINT `fk_sfpa_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_sfpa_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_sfpa_fee_plan` FOREIGN KEY (`fee_plan_id`) REFERENCES `fee_plans` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m071 student_fee_plan_assignments table creation failed: ' . $conn->error);
    }

    // Ensure active_unique_key column exists if table was already created
    $colChk = $conn->query("SHOW COLUMNS FROM `student_fee_plan_assignments` LIKE 'active_unique_key'");
    if ($colChk && $colChk->num_rows === 0) {
        $alterColSql = "ALTER TABLE `student_fee_plan_assignments` 
            ADD COLUMN `active_unique_key` VARCHAR(100) GENERATED ALWAYS AS (IF(`status` = 'active', CONCAT(`institution_id`, '_', `student_id`, '_', `fee_plan_id`), NULL)) STORED";
        if (!$conn->query($alterColSql)) {
            throw new RuntimeException('Failed to add active_unique_key to student_fee_plan_assignments: ' . $conn->error);
        }
    }

    // Ensure uniq_sfpa_active_student_plan unique index exists independently
    $idxChk = $conn->query("SHOW INDEX FROM `student_fee_plan_assignments` WHERE Key_name = 'uniq_sfpa_active_student_plan'");
    if ($idxChk && $idxChk->num_rows === 0) {
        $alterIdxSql = "ALTER TABLE `student_fee_plan_assignments` 
            ADD UNIQUE KEY `uniq_sfpa_active_student_plan` (`active_unique_key`)";
        if (!$conn->query($alterIdxSql)) {
            throw new RuntimeException('Failed to add uniq_sfpa_active_student_plan index to student_fee_plan_assignments: ' . $conn->error);
        }
    }

    return true;
};
