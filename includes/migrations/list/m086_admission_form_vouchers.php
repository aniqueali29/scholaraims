<?php
/**
 * Migration: m086_admission_form_vouchers
 *
 * Adds pre-admission form fee vouchers. These records exist before a student
 * profile is created and may later be linked to the admitted student.
 */

return function(mysqli $conn): bool {
    $sql = "
        CREATE TABLE IF NOT EXISTS `admission_form_vouchers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT NOT NULL,
            `session_id` INT DEFAULT NULL,
            `technology_id` INT DEFAULT NULL,
            `student_id` INT DEFAULT NULL,
            `voucher_no` VARCHAR(50) DEFAULT NULL,
            `token` VARCHAR(64) NOT NULL,
            `candidate_name` VARCHAR(150) NOT NULL,
            `father_name` VARCHAR(150) DEFAULT NULL,
            `phone` VARCHAR(40) DEFAULT NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 1000.00,
            `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `payment_method` VARCHAR(50) DEFAULT NULL,
            `status` ENUM('unpaid','paid','cancelled') NOT NULL DEFAULT 'unpaid',
            `issue_date` DATE NOT NULL,
            `due_date` DATE NOT NULL,
            `paid_at` DATETIME DEFAULT NULL,
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_by` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_admission_form_voucher_inst_no` (`institution_id`, `voucher_no`),
            UNIQUE KEY `uniq_admission_form_voucher_token` (`token`),
            KEY `idx_admission_form_voucher_status` (`institution_id`, `status`, `created_at`),
            KEY `idx_admission_form_voucher_session` (`institution_id`, `session_id`),
            KEY `idx_admission_form_voucher_student` (`institution_id`, `student_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($sql)) {
        error_log('Migration m086 Error creating admission_form_vouchers: ' . $conn->error);
        return false;
    }

    $constraints = [];
    $res = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'admission_form_vouchers'");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $constraints[$row['CONSTRAINT_NAME']] = true;
        }
    }

    $adds = [
        'fk_afv_institution' => "ALTER TABLE `admission_form_vouchers` ADD CONSTRAINT `fk_afv_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE",
        'fk_afv_session' => "ALTER TABLE `admission_form_vouchers` ADD CONSTRAINT `fk_afv_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL",
        'fk_afv_technology' => "ALTER TABLE `admission_form_vouchers` ADD CONSTRAINT `fk_afv_technology` FOREIGN KEY (`technology_id`) REFERENCES `technologies` (`id`) ON DELETE SET NULL",
        'fk_afv_student' => "ALTER TABLE `admission_form_vouchers` ADD CONSTRAINT `fk_afv_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL",
    ];

    foreach ($adds as $name => $alter) {
        if (!isset($constraints[$name]) && !$conn->query($alter)) {
            error_log("Migration m086 Error adding {$name}: " . $conn->error);
            return false;
        }
    }

    return true;
};
