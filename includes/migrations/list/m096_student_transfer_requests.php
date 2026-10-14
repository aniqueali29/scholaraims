<?php
/**
 * Migration: m096_student_transfer_requests
 * Stores pending lifecycle transfer requests until their linked fee voucher is paid.
 */

return function(mysqli $conn): bool {
    $sql = "
        CREATE TABLE IF NOT EXISTS `student_transfer_requests` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `student_id` INT NOT NULL,
            `admission_id` INT NOT NULL,
            `invoice_id` INT NULL,
            `transfer_type` VARCHAR(30) NOT NULL DEFAULT 'shift',
            `old_shift` VARCHAR(20) NULL,
            `new_shift` VARCHAR(20) NULL,
            `old_department_id` INT NULL,
            `new_department_id` INT NULL,
            `old_technology_id` INT NULL,
            `new_technology_id` INT NULL,
            `old_roll_number` VARCHAR(50) NULL,
            `new_roll_number` VARCHAR(50) NULL,
            `effective_date` DATE NOT NULL,
            `reason` VARCHAR(255) NULL,
            `remarks` TEXT NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'pending_payment',
            `requested_by_user_id` INT NULL,
            `completed_by_user_id` INT NULL,
            `completed_at` DATETIME NULL,
            `pending_scope_key` TINYINT GENERATED ALWAYS AS (CASE WHEN `status` = 'pending_payment' THEN 1 ELSE NULL END) STORED,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_str_inst_status` (`institution_id`, `status`),
            KEY `idx_str_inst_student` (`institution_id`, `student_id`),
            KEY `idx_str_inst_admission` (`institution_id`, `admission_id`),
            KEY `idx_str_inst_invoice` (`institution_id`, `invoice_id`),
            UNIQUE KEY `uniq_str_pending_admission` (`institution_id`, `admission_id`, `transfer_type`, `pending_scope_key`),
            CONSTRAINT `fk_str_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_str_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_str_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ";

    return (bool)$conn->query($sql);
};
