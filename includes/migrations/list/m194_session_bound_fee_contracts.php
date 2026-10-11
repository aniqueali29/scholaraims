<?php
/**
 * Migration m194: bind active student fee contracts to one admission/session.
 * Legacy rows are backfilled only when exactly one admission matches the same
 * institution, student, and academic session; ambiguous rows remain NULL and
 * therefore fail closed in admission-payment decisions.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `student_fee_plan_assignments` LIKE 'admission_id'");
    if (!$column) throw new RuntimeException('m194 could not inspect student_fee_plan_assignments.admission_id: ' . $conn->error);
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD COLUMN `admission_id` INT NULL DEFAULT NULL AFTER `session_id`")) {
        throw new RuntimeException('m194 could not add student_fee_plan_assignments.admission_id: ' . $conn->error);
    }

    if (!$conn->query("UPDATE student_fee_plan_assignments a
        JOIN (
            SELECT institution_id, student_id, academic_session_id, MIN(id) AS admission_id
            FROM student_admissions
            GROUP BY institution_id, student_id, academic_session_id
            HAVING COUNT(*) = 1
        ) matched
          ON matched.institution_id = a.institution_id
         AND matched.student_id = a.student_id
         AND matched.academic_session_id = a.session_id
        SET a.admission_id = matched.admission_id
        WHERE a.admission_id IS NULL")) {
        throw new RuntimeException('m194 could not safely backfill fee contract admission ownership: ' . $conn->error);
    }

    $unique = $conn->query("SHOW INDEX FROM `student_fee_plan_assignments` WHERE Key_name = 'uniq_sfpa_active_student_plan'");
    if (!$unique) throw new RuntimeException('m194 could not inspect the active contract uniqueness rule: ' . $conn->error);
    if ($unique->num_rows > 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` DROP INDEX `uniq_sfpa_active_student_plan`")) {
        throw new RuntimeException('m194 could not remove the old cross-session uniqueness rule: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE `student_fee_plan_assignments`
        MODIFY COLUMN `active_unique_key` VARCHAR(140)
        GENERATED ALWAYS AS (
            IF(`status` = 'active' AND `session_id` IS NOT NULL AND `admission_id` IS NOT NULL,
               CONCAT(`institution_id`, '_', `student_id`, '_', `session_id`, '_', `admission_id`, '_', `fee_plan_id`),
               NULL)
        ) STORED")) {
        throw new RuntimeException('m194 could not make the active contract key session/admission aware: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD UNIQUE KEY `uniq_sfpa_active_student_plan` (`active_unique_key`)")) {
        throw new RuntimeException('m194 could not add the session-bound active contract uniqueness rule: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM `student_fee_plan_assignments` WHERE Key_name = 'idx_sfpa_inst_admission'");
    if (!$index) throw new RuntimeException('m194 could not inspect the admission lookup index: ' . $conn->error);
    if ($index->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD KEY `idx_sfpa_inst_admission` (`institution_id`,`admission_id`,`status`)")) {
        throw new RuntimeException('m194 could not add the admission lookup index: ' . $conn->error);
    }

    $fk = $conn->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'student_fee_plan_assignments' AND CONSTRAINT_NAME = 'fk_sfpa_admission'");
    if (!$fk) throw new RuntimeException('m194 could not inspect the admission foreign key: ' . $conn->error);
    if ($fk->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD CONSTRAINT `fk_sfpa_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT")) {
        throw new RuntimeException('m194 could not add the admission foreign key: ' . $conn->error);
    }
    return true;
};
