<?php
/**
 * Migration: m084_student_admission_lifecycle
 *
 * Establishes the canonical Student Admission Lifecycle architecture for ScholarAIMS:
 * 1. student_admissions (normalized admission entity with active roll uniqueness & legacy import key)
 * 2. student_admission_status_history (immutable status transition audit ledger)
 * 3. student_admission_roll_history (immutable roll number allocation & change ledger)
 * 4. student_admission_refunds (immutable admission refund audit ledger)
 * 5. Transactional backfill of baseline admissions for existing students
 *
 * Foreign keys enforce ON DELETE RESTRICT for immutable audit integrity.
 * Active roll numbers are guaranteed unique per session via stored generated column.
 *
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    // 0. Ensure composite unique key on students table for tenant FK integrity
    $checkStudentIdx = $conn->query("SHOW INDEX FROM `students` WHERE `Key_name` = 'uq_inst_student'");
    if ($checkStudentIdx && $checkStudentIdx->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `students` ADD UNIQUE KEY `uq_inst_student` (`institution_id`, `id`)")) {
            error_log("Migration m084 Error creating uq_inst_student on students: " . $conn->error);
            return false;
        }
    }

    // 1. Table: student_admissions
    $createAdmissionsSql = "
        CREATE TABLE IF NOT EXISTS `student_admissions` (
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
            `legacy_import_key` VARCHAR(120) NOT NULL,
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
            CONSTRAINT `fk_sa_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_sa_session` FOREIGN KEY (`academic_session_id`) REFERENCES `academic_sessions` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createAdmissionsSql)) {
        error_log("Migration m084 Error creating student_admissions: " . $conn->error);
        return false;
    }

    // Self-healing schema upgrade for student_admissions if table already existed
    $colRes = $conn->query("SHOW COLUMNS FROM `student_admissions` LIKE 'legacy_import_key'");
    if ($colRes && $colRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admissions` ADD COLUMN `legacy_import_key` VARCHAR(120) NULL AFTER `legacy_record_no`")) {
            error_log("Migration m084 Error adding legacy_import_key: " . $conn->error);
            return false;
        }
    }

    // Unconditionally backfill missing or empty legacy_import_key with a unique key
    if (!$conn->query("UPDATE `student_admissions` SET `legacy_import_key` = CONCAT('scholaraims:admission:', `id`) WHERE `legacy_import_key` IS NULL OR `legacy_import_key` = ''")) {
        error_log("Migration m084 Error backfilling legacy_import_key: " . $conn->error);
        return false;
    }

    // Enforce NOT NULL
    if (!$conn->query("ALTER TABLE `student_admissions` MODIFY COLUMN `legacy_import_key` VARCHAR(120) NOT NULL")) {
        error_log("Migration m084 Error modifying legacy_import_key to NOT NULL: " . $conn->error);
        return false;
    }

    $colRes = $conn->query("SHOW COLUMNS FROM `student_admissions` LIKE 'active_roll_unique'");
    if ($colRes && $colRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admissions` ADD COLUMN `active_roll_unique` VARCHAR(120) GENERATED ALWAYS AS (IF(`status` = 'active', CONCAT(`institution_id`, '-', `academic_session_id`, '-', `roll_number`), NULL)) STORED AFTER `updated_at`")) {
            error_log("Migration m084 Error adding active_roll_unique: " . $conn->error);
            return false;
        }
    }

    $idxRes = $conn->query("SHOW INDEX FROM `student_admissions` WHERE `Key_name` = 'uq_active_roll'");
    if ($idxRes && $idxRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admissions` ADD UNIQUE KEY `uq_active_roll` (`active_roll_unique`)")) {
            error_log("Migration m084 Error adding uq_active_roll: " . $conn->error);
            return false;
        }
    }

    $idxRes = $conn->query("SHOW INDEX FROM `student_admissions` WHERE `Key_name` = 'uq_inst_import_key'");
    if ($idxRes && $idxRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admissions` ADD UNIQUE KEY `uq_inst_import_key` (`institution_id`, `legacy_import_key`)")) {
            error_log("Migration m084 Error adding uq_inst_import_key: " . $conn->error);
            return false;
        }
    }

    $fkRes = $conn->query("
        SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admissions' AND COLUMN_NAME = 'institution_id' AND REFERENCED_COLUMN_NAME = 'institution_id'
    ");
    if ($fkRes && $fkRes->num_rows === 0) {
        $oldFkRes = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admissions' AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME = 'students' AND REFERENCED_COLUMN_NAME = 'id'");
        while ($r = $oldFkRes->fetch_assoc()) {
            $conn->query("ALTER TABLE `student_admissions` DROP FOREIGN KEY `{$r['CONSTRAINT_NAME']}`");
        }
        if (!$conn->query("ALTER TABLE `student_admissions` ADD CONSTRAINT `fk_sa_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT")) {
            error_log("Migration m084 Error adding fk_sa_inst_student: " . $conn->error);
            return false;
        }
    }

    // 2. Table: student_admission_status_history
    $createStatusHistorySql = "
        CREATE TABLE IF NOT EXISTS `student_admission_status_history` (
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
            CONSTRAINT `fk_sash_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_sash_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createStatusHistorySql)) {
        error_log("Migration m084 Error creating student_admission_status_history: " . $conn->error);
        return false;
    }

    // Self-healing composite FK for student_admission_status_history
    $fkRes = $conn->query("
        SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_status_history' AND COLUMN_NAME = 'institution_id' AND REFERENCED_COLUMN_NAME = 'institution_id'
    ");
    if ($fkRes && $fkRes->num_rows === 0) {
        $oldFkRes = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_status_history' AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME = 'students' AND REFERENCED_COLUMN_NAME = 'id'");
        while ($r = $oldFkRes->fetch_assoc()) {
            $conn->query("ALTER TABLE `student_admission_status_history` DROP FOREIGN KEY `{$r['CONSTRAINT_NAME']}`");
        }
        $conn->query("ALTER TABLE `student_admission_status_history` ADD CONSTRAINT `fk_sash_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT");
    }

    // 3. Table: student_admission_roll_history
    $createRollHistorySql = "
        CREATE TABLE IF NOT EXISTS `student_admission_roll_history` (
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
            INDEX `idx_inst_adm` (`institution_id`, `admission_id`),
            INDEX `idx_student` (`student_id`),
            INDEX `idx_roll` (`new_roll_number`),
            CONSTRAINT `fk_sarh_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_sarh_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createRollHistorySql)) {
        error_log("Migration m084 Error creating student_admission_roll_history: " . $conn->error);
        return false;
    }

    // Self-healing composite FK for student_admission_roll_history
    $fkRes = $conn->query("
        SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_roll_history' AND COLUMN_NAME = 'institution_id' AND REFERENCED_COLUMN_NAME = 'institution_id'
    ");
    if ($fkRes && $fkRes->num_rows === 0) {
        $oldFkRes = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_roll_history' AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME = 'students' AND REFERENCED_COLUMN_NAME = 'id'");
        while ($r = $oldFkRes->fetch_assoc()) {
            $conn->query("ALTER TABLE `student_admission_roll_history` DROP FOREIGN KEY `{$r['CONSTRAINT_NAME']}`");
        }
        $conn->query("ALTER TABLE `student_admission_roll_history` ADD CONSTRAINT `fk_sarh_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT");
    }

    // 4. Table: student_admission_refunds
    $createRefundsSql = "
        CREATE TABLE IF NOT EXISTS `student_admission_refunds` (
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
            `legacy_import_key` VARCHAR(120) NOT NULL,
            `approved_by_user_id` INT NULL,
            `created_by_user_id` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_inst_admission` (`institution_id`, `admission_id`),
            UNIQUE KEY `uq_refund_import_key` (`institution_id`, `legacy_import_key`),
            INDEX `idx_student` (`student_id`),
            INDEX `idx_refund_date` (`refund_date`),
            CONSTRAINT `fk_sar_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_sar_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ";

    if (!$conn->query($createRefundsSql)) {
        error_log("Migration m084 Error creating student_admission_refunds: " . $conn->error);
        return false;
    }

    // Self-healing schema upgrade for student_admission_refunds if table already existed
    $colRes = $conn->query("SHOW COLUMNS FROM `student_admission_refunds` LIKE 'legacy_import_key'");
    if ($colRes && $colRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admission_refunds` ADD COLUMN `legacy_import_key` VARCHAR(120) NULL AFTER `legacy_original_amount`")) {
            error_log("Migration m084 Error adding legacy_import_key to refunds: " . $conn->error);
            return false;
        }
    }

    // Unconditionally backfill missing or empty legacy_import_key with a unique key
    if (!$conn->query("UPDATE `student_admission_refunds` SET `legacy_import_key` = CONCAT('scholaraims:refund:', `id`) WHERE `legacy_import_key` IS NULL OR `legacy_import_key` = ''")) {
        error_log("Migration m084 Error backfilling legacy_import_key on refunds: " . $conn->error);
        return false;
    }

    // Enforce NOT NULL
    if (!$conn->query("ALTER TABLE `student_admission_refunds` MODIFY COLUMN `legacy_import_key` VARCHAR(120) NOT NULL")) {
        error_log("Migration m084 Error modifying legacy_import_key on refunds to NOT NULL: " . $conn->error);
        return false;
    }

    $idxRes = $conn->query("SHOW INDEX FROM `student_admission_refunds` WHERE `Key_name` = 'uq_refund_import_key'");
    if ($idxRes && $idxRes->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `student_admission_refunds` ADD UNIQUE KEY `uq_refund_import_key` (`institution_id`, `legacy_import_key`)")) {
            error_log("Migration m084 Error adding uq_refund_import_key: " . $conn->error);
            return false;
        }
    }

    $fkRes = $conn->query("
        SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_refunds' AND COLUMN_NAME = 'institution_id' AND REFERENCED_COLUMN_NAME = 'institution_id'
    ");
    if ($fkRes && $fkRes->num_rows === 0) {
        $oldFkRes = $conn->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admission_refunds' AND COLUMN_NAME = 'student_id' AND REFERENCED_TABLE_NAME = 'students' AND REFERENCED_COLUMN_NAME = 'id'");
        while ($r = $oldFkRes->fetch_assoc()) {
            $conn->query("ALTER TABLE `student_admission_refunds` DROP FOREIGN KEY `{$r['CONSTRAINT_NAME']}`");
        }
        if (!$conn->query("ALTER TABLE `student_admission_refunds` ADD CONSTRAINT `fk_sar_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT")) {
            error_log("Migration m084 Error adding fk_sar_inst_student: " . $conn->error);
            return false;
        }
    }

    // 5. Transactional Backfill of Existing Students
    $checkPending = $conn->query("
        SELECT s.*, t.dept_id AS tech_dept_id 
        FROM students s 
        LEFT JOIN technologies t ON s.technology_id = t.id 
        WHERE s.id NOT IN (SELECT student_id FROM student_admissions)
        ORDER BY s.id ASC
    ");

    if ($checkPending && $checkPending->num_rows > 0) {
        $conn->begin_transaction();
        try {
            $stmtAdm = $conn->prepare("INSERT INTO `student_admissions` (
                `institution_id`, `student_id`, `roll_number`, `admission_form_no`,
                `academic_session_id`, `department_id`, `technology_id`,
                `class_name`, `section`, `admission_type`, `shift`, `status`,
                `admission_date`, `legacy_source`, `legacy_import_key`, `remarks`, `created_at`
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'scholaraims_pre_lifecycle', ?, 'Initial baseline admission backfill', ?)");

            $stmtHist = $conn->prepare("INSERT INTO `student_admission_status_history` (
                `institution_id`, `student_id`, `admission_id`, `action_type`,
                `status_before`, `status_after`, `effective_date`, `new_roll_number`,
                `new_session_id`, `new_department_id`, `new_technology_id`, `new_shift`,
                `new_admission_type`, `legacy_source`, `remarks`, `created_at`
            ) VALUES (?, ?, ?, 'reactivate', 'new', ?, ?, ?, ?, ?, ?, ?, ?, 'scholaraims_pre_lifecycle', 'Initial baseline admission backfill', ?)");

            $stmtRoll = $conn->prepare("INSERT INTO `student_admission_roll_history` (
                `institution_id`, `student_id`, `admission_id`, `old_roll_number`,
                `new_roll_number`, `change_type`, `effective_date`, `reason`,
                `legacy_source`, `created_at`
            ) VALUES (?, ?, ?, '', ?, 'initial_allotment', ?, 'Initial admission roll allotment', 'scholaraims_pre_lifecycle', ?)");

            while ($s = $checkPending->fetch_assoc()) {
                $studentId = (int)$s['id'];
                $instId = (int)$s['institution_id'];
                $rollNo = trim($s['roll_no'] ?? '');
                $formNo = trim($s['admission_form_no'] ?? '');
                $sessionId = (int)($s['session_id'] ?? 0);
                $deptId = (int)($s['department_id'] ?? 0);
                $techId = !empty($s['technology_id']) ? (int)$s['technology_id'] : null;
                $className = trim($s['class_name'] ?? '');
                $section = trim($s['section'] ?? '');
                $admType = trim($s['admission_type'] ?? 'regular');
                $shift = trim($s['shift'] ?? 'Morning');
                $rawStatus = trim($s['status'] ?? 'active');
                $enrollDate = trim($s['enrollment_date'] ?? '');
                $createdAt = $s['created_at'];

                if ($deptId <= 0 && !empty($s['tech_dept_id'])) {
                    $deptId = (int)$s['tech_dept_id'];
                }
                // Verify if department exists
                $validDept = false;
                if ($deptId > 0) {
                    $chkDept = $conn->query("SELECT id FROM departments WHERE id = $deptId");
                    if ($chkDept && $chkDept->num_rows > 0) {
                        $validDept = true;
                    }
                }
                if (!$validDept) {
                    $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $instId ORDER BY id ASC LIMIT 1");
                    $foundDept = $deptRes ? $deptRes->fetch_row() : null;
                    if ($foundDept && !empty($foundDept[0])) {
                        $deptId = (int)$foundDept[0];
                    } else {
                        $conn->query("INSERT INTO departments (institution_id, name) VALUES ($instId, 'General Department')");
                        $deptId = (int)$conn->insert_id;
                    }
                }

                // Verify if session exists
                $validSession = false;
                if ($sessionId > 0) {
                    $chkSess = $conn->query("SELECT id FROM academic_sessions WHERE id = $sessionId");
                    if ($chkSess && $chkSess->num_rows > 0) {
                        $validSession = true;
                    }
                }
                if (!$validSession) {
                    $sessRes = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = $instId ORDER BY is_active DESC, id DESC LIMIT 1");
                    $foundSess = $sessRes ? $sessRes->fetch_row() : null;
                    if ($foundSess && !empty($foundSess[0])) {
                        $sessionId = (int)$foundSess[0];
                    } else {
                        $conn->query("INSERT INTO academic_sessions (institution_id, name, is_active, start_date, end_date) VALUES ($instId, 'Default Session', 1, '2025-01-01', '2025-12-31')");
                        $sessionId = (int)$conn->insert_id;
                    }
                }

                if (empty($className)) $className = 'First Year';
                if (empty($enrollDate) || $enrollDate === '0000-00-00') {
                    $enrollDate = !empty($createdAt) ? substr($createdAt, 0, 10) : date('Y-m-d');
                }

                $admStatus = 'active';
                if ($rawStatus === 'graduated') $admStatus = 'completed';
                elseif (in_array($rawStatus, ['inactive', 'suspended'])) $admStatus = 'inactive';

                $importKey = "scholaraims:student:{$studentId}";

                $stmtAdm->bind_param(
                    'iissiiissssssss',
                    $instId, $studentId, $rollNo, $formNo,
                    $sessionId, $deptId, $techId,
                    $className, $section, $admType, $shift, $admStatus,
                    $enrollDate, $importKey, $createdAt
                );
                if (!$stmtAdm->execute()) {
                    throw new Exception("Error inserting admission for student $studentId: " . $stmtAdm->error);
                }
                $admissionId = $stmtAdm->insert_id;

                $stmtHist->bind_param(
                    'iiisssiiisss',
                    $instId, $studentId, $admissionId,
                    $admStatus, $enrollDate, $rollNo,
                    $sessionId, $deptId, $techId, $shift,
                    $admType, $createdAt
                );
                if (!$stmtHist->execute()) {
                    throw new Exception("Error inserting status history for student $studentId: " . $stmtHist->error);
                }

                $stmtRoll->bind_param(
                    'iiisss',
                    $instId, $studentId, $admissionId,
                    $rollNo, $enrollDate, $createdAt
                );
                if (!$stmtRoll->execute()) {
                    throw new Exception("Error inserting roll history for student $studentId: " . $stmtRoll->error);
                }
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log("Migration m084 Error during student backfill: " . $e->getMessage());
            return false;
        }
    }

    return true;
};
