<?php
/**
 * Migration Script: Admission Domain Schema Creation
 * TARGET: `scholaraims_lifecycle_test` ONLY
 * Live `scholaraims` is guarded and will NEVER be touched.
 */

$targetDb = 'scholaraims_lifecycle_test';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error . "\n");
}

// Strict Database Guard
$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL SECURITY GUARD: Connected to '$currentDb' instead of '$targetDb'! Aborting immediately.\n");
}

echo "===============================================================================\n";
echo "    ScholarAIMS — Deploying Admission Lifecycle Domain Schema                  \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$queries = [
    // 1. student_admissions
    "student_admissions" => "CREATE TABLE IF NOT EXISTS `student_admissions` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `institution_id` INT NOT NULL,
      `student_id` INT NOT NULL,
      `roll_number` VARCHAR(50) NOT NULL,
      `admission_form_no` VARCHAR(50) NULL,
      `academic_session_id` INT NOT NULL,
      `department_id` INT NOT NULL,
      `technology_id` INT NULL,
      `academic_class_id` INT NULL,
      `class_name` VARCHAR(50) NOT NULL,
      `section_id` INT NULL,
      `section` VARCHAR(50) NULL,
      `admission_type` VARCHAR(50) NOT NULL DEFAULT 'regular',
      `shift` VARCHAR(20) NOT NULL DEFAULT 'Morning',
      `status` VARCHAR(50) NOT NULL DEFAULT 'active',
      `admission_date` DATE NOT NULL,
      `concession_type` VARCHAR(50) NULL DEFAULT 'None',
      `freeze_date` DATE NULL,
      `expected_resume_date` DATE NULL,
      `resume_date` DATE NULL,
      `cancellation_date` DATE NULL,
      `cancellation_reason` TEXT NULL,
      `previous_admission_id` INT NULL,
      `legacy_source` VARCHAR(100) NULL,
      `legacy_record_no` INT NULL,
      `legacy_import_key` VARCHAR(120) NULL DEFAULT NULL,
      `remarks` TEXT NULL,
      `created_by_user_id` INT NULL,
      `updated_by_user_id` INT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      `active_roll_unique` VARCHAR(120) GENERATED ALWAYS AS (
          IF(`status` = 'active', CONCAT(`institution_id`, '-', `academic_session_id`, '-', `roll_number`), NULL)
      ) STORED,
      INDEX `idx_inst_roll` (`institution_id`, `roll_number`),
      INDEX `idx_inst_session_roll` (`institution_id`, `academic_session_id`, `roll_number`),
      UNIQUE KEY `uq_active_roll` (`active_roll_unique`),
      UNIQUE KEY `uq_inst_import_key` (`institution_id`, `legacy_import_key`),
      INDEX `idx_student` (`student_id`),
      INDEX `idx_session` (`academic_session_id`),
      INDEX `idx_status` (`status`),
      INDEX `idx_tech` (`technology_id`),
      INDEX `idx_prev_adm` (`previous_admission_id`),
      CONSTRAINT `fk_sa_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
      CONSTRAINT `fk_sa_session` FOREIGN KEY (`academic_session_id`) REFERENCES `academic_sessions` (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

    // 2. student_admission_status_history
    "student_admission_status_history" => "CREATE TABLE IF NOT EXISTS `student_admission_status_history` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `institution_id` INT NOT NULL,
      `student_id` INT NOT NULL,
      `admission_id` INT NOT NULL,
      `action_type` VARCHAR(50) NOT NULL,
      `status_before` VARCHAR(50) NOT NULL,
      `status_after` VARCHAR(50) NOT NULL,
      `effective_date` DATE NOT NULL,
      `reason` VARCHAR(255) NULL,
      `remarks` TEXT NULL,
      `old_roll_number` VARCHAR(50) NULL,
      `new_roll_number` VARCHAR(50) NULL,
      `old_session_id` INT NULL,
      `new_session_id` INT NULL,
      `old_department_id` INT NULL,
      `new_department_id` INT NULL,
      `old_technology_id` INT NULL,
      `new_technology_id` INT NULL,
      `old_shift` VARCHAR(20) NULL,
      `new_shift` VARCHAR(20) NULL,
      `old_admission_type` VARCHAR(50) NULL,
      `new_admission_type` VARCHAR(50) NULL,
      `changed_by_user_id` INT NULL,
      `legacy_source` VARCHAR(100) NULL,
      `legacy_record_no` INT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX `idx_inst_adm` (`institution_id`, `admission_id`),
      INDEX `idx_student` (`student_id`),
      INDEX `idx_action` (`action_type`),
      INDEX `idx_effective_date` (`effective_date`),
      CONSTRAINT `fk_sash_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
      CONSTRAINT `fk_sash_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

    // 3. student_admission_roll_history
    "student_admission_roll_history" => "CREATE TABLE IF NOT EXISTS `student_admission_roll_history` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `institution_id` INT NOT NULL,
      `student_id` INT NOT NULL,
      `admission_id` INT NOT NULL,
      `old_roll_number` VARCHAR(50) NOT NULL,
      `new_roll_number` VARCHAR(50) NOT NULL,
      `change_type` VARCHAR(50) NOT NULL,
      `effective_date` DATE NOT NULL,
      `reason` VARCHAR(255) NULL,
      `remarks` TEXT NULL,
      `legacy_source` VARCHAR(100) NULL,
      `legacy_record_no` INT NULL,
      `changed_by_user_id` INT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX `idx_inst_new_roll` (`institution_id`, `new_roll_number`),
      INDEX `idx_inst_old_roll` (`institution_id`, `old_roll_number`),
      INDEX `idx_admission` (`admission_id`),
      INDEX `idx_student` (`student_id`),
      CONSTRAINT `fk_sarh_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
      CONSTRAINT `fk_sarh_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

    // 4. student_admission_refunds
    "student_admission_refunds" => "CREATE TABLE IF NOT EXISTS `student_admission_refunds` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `institution_id` INT NOT NULL,
      `student_id` INT NOT NULL,
      `admission_id` INT NOT NULL,
      `payment_id` INT NULL,
      `invoice_id` INT NULL,
      `amount` DECIMAL(10,2) NOT NULL,
      `refund_date` DATE NOT NULL,
      `refund_method` VARCHAR(50) NOT NULL DEFAULT 'cheque',
      `reference_no` VARCHAR(100) NULL,
      `reason` TEXT NULL,
      `legacy_source` VARCHAR(50) NULL,
      `legacy_record_no` INT NULL,
      `legacy_field` VARCHAR(50) NULL,
      `legacy_original_amount` DECIMAL(10,2) NULL,
      `legacy_import_key` VARCHAR(120) NULL DEFAULT NULL,
      `approved_by_user_id` INT NULL,
      `created_by_user_id` INT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      INDEX `idx_inst_admission` (`institution_id`, `admission_id`),
      UNIQUE KEY `uq_refund_import_key` (`institution_id`, `legacy_import_key`),
      INDEX `idx_student` (`student_id`),
      INDEX `idx_refund_date` (`refund_date`),
      CONSTRAINT `fk_sar_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
      CONSTRAINT `fk_sar_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;"
];

foreach ($queries as $tblName => $sql) {
    echo "Creating table `$tblName` in `$targetDb`...\n";
    if ($conn->query($sql)) {
        echo "  [OK] Table `$tblName` created successfully.\n";
    } else {
        die("FATAL: Error creating table `$tblName`: " . $conn->error . "\n");
    }
}

echo "\n>>> ALL 4 LIFECYCLE DOMAIN TABLES DEPLOYED SUCCESSFULLY IN `$targetDb`! <<<\n";
$conn->close();
