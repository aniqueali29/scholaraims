<?php
/**
 * m010_academic_risk_settings.php
 * Adds institution-scoped dynamic Academic Risk configuration table.
 */
return function($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS academic_risk_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        session_id INT DEFAULT NULL,
        
        -- 1. Academic Average Rule
        enable_min_average TINYINT(1) NOT NULL DEFAULT 1,
        min_average_source ENUM('baseline','custom') NOT NULL DEFAULT 'baseline',
        custom_min_average DECIMAL(5,2) DEFAULT NULL,
        
        -- 2. Failed Subjects Rule
        enable_failed_subjects TINYINT(1) NOT NULL DEFAULT 1,
        failed_subjects_threshold INT NOT NULL DEFAULT 2,
        
        -- 3. Attendance Rate Rule
        enable_min_attendance TINYINT(1) NOT NULL DEFAULT 1,
        min_attendance_source ENUM('institutional','custom') NOT NULL DEFAULT 'institutional',
        custom_min_attendance DECIMAL(5,2) DEFAULT NULL,
        
        -- 4. Performance Decline Rule
        enable_decline TINYINT(1) NOT NULL DEFAULT 0,
        decline_threshold DECIMAL(5,2) NOT NULL DEFAULT 10.00,
        
        -- 5. Missing Assessments Rule
        enable_missing_assessments TINYINT(1) NOT NULL DEFAULT 0,
        missing_assessments_threshold INT NOT NULL DEFAULT 3,
        
        -- Trigger Mode & Audit Fields
        trigger_mode ENUM('any','min_2','all') NOT NULL DEFAULT 'any',
        updated_by INT DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        
        UNIQUE KEY idx_inst_session (institution_id, session_id),
        INDEX idx_inst (institution_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log("[MIGRATION_ERROR] Failed to create academic_risk_settings table: " . $conn->error);
        return false;
    }

    return true;
};
