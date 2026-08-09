<?php
return function($conn) {
    $queries = [
        "ALTER TABLE users ADD COLUMN IF NOT EXISTS default_session_id INT(11) DEFAULT NULL",
        "ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL DEFAULT NULL",
        "ALTER TABLE users ADD COLUMN IF NOT EXISTS bio TEXT NULL DEFAULT NULL",
        "ALTER TABLE institutions ADD COLUMN IF NOT EXISTS active_session_id INT(11) DEFAULT 0",
        "ALTER TABLE institutions ADD COLUMN IF NOT EXISTS is_registration_active TINYINT(1) DEFAULT 1",
        "ALTER TABLE institutions ADD COLUMN IF NOT EXISTS support_link VARCHAR(255) DEFAULT 'https://wa.me/923010020668' AFTER bank_details",
        "ALTER TABLE institutions ADD COLUMN IF NOT EXISTS enable_registration_payment TINYINT(1) DEFAULT 1",
        "ALTER TABLE institutions ADD COLUMN IF NOT EXISTS logo_small_path VARCHAR(255) DEFAULT NULL AFTER logo_path",
        "CREATE TABLE IF NOT EXISTS id_card_configs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            institution_id INT NOT NULL,
            card_title VARCHAR(100) DEFAULT 'STUDENT ID CARD',
            validity_label VARCHAR(50) DEFAULT 'Valid Thru',
            show_photo TINYINT(1) DEFAULT 1,
            show_qr TINYINT(1) DEFAULT 1,
            show_logo TINYINT(1) DEFAULT 1,
            show_roll TINYINT(1) DEFAULT 1,
            show_department TINYINT(1) DEFAULT 1,
            show_program TINYINT(1) DEFAULT 1,
            show_blood_group TINYINT(1) DEFAULT 0,
            show_phone TINYINT(1) DEFAULT 0,
            header_bg_color VARCHAR(10) DEFAULT '#1e3a8a',
            header_text_color VARCHAR(10) DEFAULT '#ffffff',
            accent_color VARCHAR(10) DEFAULT '#2563eb',
            card_bg_color VARCHAR(10) DEFAULT '#ffffff',
            footer_bg_color VARCHAR(10) DEFAULT '#1e3a8a',
            footer_text_color VARCHAR(10) DEFAULT '#ffffff',
            show_border TINYINT(1) DEFAULT 0,
            border_color VARCHAR(10) DEFAULT '#000000',
            signature_path VARCHAR(255) DEFAULT NULL,
            signature_height INT DEFAULT 30,
            logo_bg_color VARCHAR(10) DEFAULT '#ffffff',
            show_logo_bg TINYINT(1) DEFAULT 1,
            back_terms TEXT DEFAULT '1. This card is non-transferable.\\n2. Loss must be reported immediately.\\n3. Misuse of this card is a punishable offense.',
            show_back_blood TINYINT(1) DEFAULT 1,
            show_back_session TINYINT(1) DEFAULT 1,
            show_back_dates TINYINT(1) DEFAULT 1,
            show_back_address TINYINT(1) DEFAULT 1,
            show_back_phone TINYINT(1) DEFAULT 1,
            expiry_months INT DEFAULT 24,
            back_footer_bg_color VARCHAR(20) DEFAULT '#1e3a8a',
            back_footer_text_color VARCHAR(20) DEFAULT '#ffffff',
            show_back_fees TINYINT(1) DEFAULT 1,
            back_footer_text VARCHAR(255) DEFAULT 'This card is the property of the institution.',
            signature_label VARCHAR(100) DEFAULT 'Principal / Controller',
            footer_text VARCHAR(255) DEFAULT 'If found, please return to the institution.',
            logo_style VARCHAR(20) DEFAULT 'normal',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_inst (institution_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS reg_form_steps (
            id INT AUTO_INCREMENT PRIMARY KEY,
            step_number INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS reg_form_fields (
            id INT AUTO_INCREMENT PRIMARY KEY,
            step_id INT NOT NULL,
            field_label VARCHAR(255) NOT NULL,
            field_name VARCHAR(255) NOT NULL,
            field_type VARCHAR(50) DEFAULT 'text',
            placeholder VARCHAR(255),
            is_required TINYINT(1) DEFAULT 0,
            sort_order INT NOT NULL,
            field_options TEXT,
            is_conditional TINYINT(1) DEFAULT 0,
            logic_rules TEXT,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (step_id) REFERENCES reg_form_steps(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS reg_session_configs (
            session_id INT PRIMARY KEY,
            is_registration_open TINYINT(1) DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            email VARCHAR(255) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(20) DEFAULT 'failure',
            location VARCHAR(100) DEFAULT 'Unknown',
            INDEX (ip_address),
            INDEX (attempt_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rate_limits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action_type VARCHAR(50) NOT NULL,
            identifier VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (action_type, identifier),
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rate_limit_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            identifier VARCHAR(255) NOT NULL,
            action VARCHAR(100) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_identifier_action (identifier, action),
            INDEX idx_attempt_time (attempt_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log('[MIGRATION m003] ' . $conn->error . ' SQL=' . $sql);
            return false;
        }
    }

    $optionalAlters = [
        'homework' => [
            "ALTER TABLE homework ADD COLUMN IF NOT EXISTS department_id INT NULL AFTER class_name",
            "ALTER TABLE homework ADD COLUMN IF NOT EXISTS technology_id INT NULL AFTER department_id",
        ],
        'global_attendance_settings' => [
            "ALTER TABLE global_attendance_settings ADD COLUMN IF NOT EXISTS working_days VARCHAR(255) DEFAULT 'Mon,Tue,Wed,Thu,Fri,Sat'",
        ],
        'admit_card_configs' => [
            "ALTER TABLE admit_card_configs ADD COLUMN IF NOT EXISTS logo_style VARCHAR(20) DEFAULT 'normal' AFTER show_logo",
        ],
    ];

    foreach ($optionalAlters as $table => $sqlList) {
        $safeTable = $conn->real_escape_string($table);
        $exists = $conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$safeTable}' LIMIT 1");
        if (!$exists || $exists->num_rows === 0) continue;

        foreach ($sqlList as $sql) {
            if (!$conn->query($sql)) {
                error_log('[MIGRATION m003 optional] ' . $conn->error . ' SQL=' . $sql);
                return false;
            }
        }
    }

    return true;
};
