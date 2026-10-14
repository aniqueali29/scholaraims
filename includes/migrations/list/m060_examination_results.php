<?php
/**
 * Migration 060: Create examination_results table for Board Exam & Sessional Marks module.
 * Stores continuous sessional assessments, board/theory/practical components,
 * weighted compilation percentages, grace marks, and student result statuses.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `examination_results` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT UNSIGNED NOT NULL,
        `academic_session_id` INT UNSIGNED NOT NULL,
        `student_id` INT UNSIGNED NOT NULL,
        `subject_id` INT UNSIGNED NOT NULL,
        `policy_id` INT UNSIGNED NULL DEFAULT NULL,
        `sessional_marks` DECIMAL(6,2) NULL DEFAULT NULL,
        `board_marks` DECIMAL(6,2) NULL DEFAULT NULL,
        `theory_marks` DECIMAL(6,2) NULL DEFAULT NULL,
        `practical_marks` DECIMAL(6,2) NULL DEFAULT NULL,
        `component_marks` LONGTEXT NULL DEFAULT NULL,
        `raw_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
        `weighted_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
        `grace_marks` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
        `final_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
        `grade` VARCHAR(10) NULL DEFAULT NULL,
        `status` ENUM('not_entered','pass','fail','grace','absent','withheld') NOT NULL DEFAULT 'not_entered',
        `is_absent` TINYINT(1) NOT NULL DEFAULT 0,
        `is_withheld` TINYINT(1) NOT NULL DEFAULT 0,
        `withheld_reason` VARCHAR(255) NULL DEFAULT NULL,
        `remarks` VARCHAR(255) NULL DEFAULT NULL,
        `entered_by` INT UNSIGNED NULL DEFAULT NULL,
        `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_exam_result` (`institution_id`, `academic_session_id`, `student_id`, `subject_id`),
        KEY `idx_exam_result_session_subject` (`institution_id`, `academic_session_id`, `subject_id`, `status`),
        KEY `idx_exam_result_student` (`institution_id`, `student_id`),
        KEY `idx_exam_result_policy` (`policy_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new Exception('Failed to create examination_results table: ' . $conn->error);
    }

    return true;
};
