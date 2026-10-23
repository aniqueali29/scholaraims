<?php

/** Store the initial SBTE fee and up to three late-fee challans as repeatable entries. */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `student_sbte_fee_entries` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `institution_id` INT NOT NULL,
        `registration_id` BIGINT UNSIGNED NOT NULL,
        `sequence_no` TINYINT UNSIGNED NOT NULL,
        `fee_type` ENUM('registration','late_fee') NOT NULL DEFAULT 'late_fee',
        `amount` DECIMAL(12,2) NULL,
        `bank_submission_date` DATE NULL,
        `challan_number` VARCHAR(100) NULL,
        `created_by` INT NULL,
        `updated_by` INT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_sbte_fee_round` (`institution_id`, `registration_id`, `sequence_no`),
        KEY `idx_sbte_fee_registration` (`institution_id`, `registration_id`),
        KEY `idx_sbte_fee_challan` (`institution_id`, `challan_number`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m237 could not create student_sbte_fee_entries: ' . $conn->error);
    }

    $backfill = "INSERT INTO student_sbte_fee_entries
        (institution_id, registration_id, sequence_no, fee_type, amount, bank_submission_date, challan_number, created_by, updated_by)
        SELECT institution_id, id, 1, 'registration', total_fees, received_date, challan_number, created_by, updated_by
        FROM student_sbte_registrations
        WHERE total_fees IS NOT NULL OR received_date IS NOT NULL OR challan_number IS NOT NULL
        ON DUPLICATE KEY UPDATE amount = VALUES(amount), bank_submission_date = VALUES(bank_submission_date),
            challan_number = VALUES(challan_number), updated_by = VALUES(updated_by)";
    if (!$conn->query($backfill)) {
        throw new RuntimeException('m237 could not backfill the initial SBTE fee entries: ' . $conn->error);
    }
    return true;
};
