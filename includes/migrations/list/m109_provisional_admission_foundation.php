<?php
/**
 * Migration m109: Provisional admission workflow foundation.
 */
return function(mysqli $conn): bool {
    $columnExists = static function(string $table, string $column) use ($conn): bool {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('m109 failed preparing column check: ' . $conn->error);
        }
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    };

    $indexExists = static function(string $table, string $index) use ($conn): bool {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('m109 failed preparing index check: ' . $conn->error);
        }
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    };

    $columns = [
        ['admission_form_vouchers', 'workflow_status', "ALTER TABLE `admission_form_vouchers` ADD COLUMN `workflow_status` ENUM('form_issued','form_paid','waitlisted','provisional','converted','expired','cancelled') NOT NULL DEFAULT 'form_issued' AFTER `status`"],
        ['admission_form_vouchers', 'waitlisted_at', "ALTER TABLE `admission_form_vouchers` ADD COLUMN `waitlisted_at` DATETIME NULL AFTER `paid_at`"],
        ['student_admissions', 'provisional_reference', "ALTER TABLE `student_admissions` ADD COLUMN `provisional_reference` VARCHAR(50) NULL AFTER `admission_form_no`"],
        ['student_admissions', 'seat_reserved_at', "ALTER TABLE `student_admissions` ADD COLUMN `seat_reserved_at` DATETIME NULL AFTER `admission_date`"],
        ['student_admissions', 'seat_reserved_until', "ALTER TABLE `student_admissions` ADD COLUMN `seat_reserved_until` DATETIME NULL AFTER `seat_reserved_at`"],
        ['student_admissions', 'confirmed_at', "ALTER TABLE `student_admissions` ADD COLUMN `confirmed_at` DATETIME NULL AFTER `seat_reserved_until`"],
        ['global_attendance_settings', 'provisional_seat_hold_hours', "ALTER TABLE `global_attendance_settings` ADD COLUMN `provisional_seat_hold_hours` INT UNSIGNED NOT NULL DEFAULT 72 AFTER `admission_collect_shift_transfer_enabled`"],
    ];

    foreach ($columns as [$table, $column, $sql]) {
        if (!$columnExists($table, $column) && !$conn->query($sql)) {
            throw new RuntimeException("m109 failed adding {$table}.{$column}: " . $conn->error);
        }
    }

    if (!$conn->query("
        UPDATE admission_form_vouchers v
        LEFT JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
        SET v.workflow_status = CASE
            WHEN v.status = 'cancelled' THEN 'cancelled'
            WHEN v.student_id IS NOT NULL AND s.status = 'active' THEN 'converted'
            WHEN v.student_id IS NOT NULL THEN 'provisional'
            WHEN v.status = 'paid' THEN 'form_paid'
            ELSE 'form_issued'
        END
    ")) {
        throw new RuntimeException('m109 failed backfilling voucher workflow status: ' . $conn->error);
    }

    if (!$indexExists('admission_form_vouchers', 'idx_afv_workflow_queue')
        && !$conn->query("ALTER TABLE `admission_form_vouchers` ADD KEY `idx_afv_workflow_queue` (`institution_id`,`session_id`,`technology_id`,`workflow_status`,`waitlisted_at`)")) {
        throw new RuntimeException('m109 failed adding voucher workflow index: ' . $conn->error);
    }

    if (!$indexExists('student_admissions', 'uq_sa_inst_provisional_ref')) {
        $duplicates = $conn->query("
            SELECT institution_id, provisional_reference
            FROM student_admissions
            WHERE provisional_reference IS NOT NULL AND provisional_reference <> ''
            GROUP BY institution_id, provisional_reference
            HAVING COUNT(*) > 1
            LIMIT 1
        ");
        if ($duplicates && $duplicates->fetch_assoc()) {
            throw new RuntimeException('m109 cannot add provisional reference uniqueness until duplicate references are resolved.');
        }
        if (!$conn->query("ALTER TABLE `student_admissions` ADD UNIQUE KEY `uq_sa_inst_provisional_ref` (`institution_id`,`provisional_reference`)")) {
            throw new RuntimeException('m109 failed adding provisional reference index: ' . $conn->error);
        }
    }

    if (!$indexExists('student_admissions', 'idx_sa_provisional_expiry')
        && !$conn->query("ALTER TABLE `student_admissions` ADD KEY `idx_sa_provisional_expiry` (`institution_id`,`academic_session_id`,`technology_id`,`status`,`seat_reserved_until`)")) {
        throw new RuntimeException('m109 failed adding provisional expiry index: ' . $conn->error);
    }

    return true;
};
