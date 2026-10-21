<?php

/** Store progressively completed SBTE registration details per student session. */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `student_sbte_registrations` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT NOT NULL,
        `student_id` INT NOT NULL,
        `academic_session_id` INT NOT NULL,
        `registration_form_number` VARCHAR(100) NULL,
        `form_issue_date` DATE NULL,
        `total_fees` DECIMAL(12,2) NULL,
        `received_date` DATE NULL,
        `challan_number` VARCHAR(100) NULL,
        `sbte_forward_date` DATE NULL,
        `created_by` INT NULL,
        `updated_by` INT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_sbte_student_session` (`institution_id`, `student_id`, `academic_session_id`),
        KEY `idx_sbte_session` (`institution_id`, `academic_session_id`),
        KEY `idx_sbte_registration_no` (`institution_id`, `registration_form_number`),
        KEY `idx_sbte_challan_no` (`institution_id`, `challan_number`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m232 could not create student_sbte_registrations: ' . $conn->error);
    }
    return true;
};
