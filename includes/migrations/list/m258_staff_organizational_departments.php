<?php

/**
 * Separate staff organizational departments from academic programs.
 */
return function (mysqli $conn): bool {
    if (!$conn->query("
        CREATE TABLE IF NOT EXISTS staff_departments (
            id INT NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            code VARCHAR(30) DEFAULT NULL,
            description VARCHAR(255) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            display_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_staff_departments_name (institution_id, name),
            KEY idx_staff_departments_active (institution_id, is_active, display_order),
            CONSTRAINT fk_staff_departments_institution
                FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ")) {
        throw new RuntimeException('Unable to create staff department master: ' . $conn->error);
    }

    $column = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_department_id'");
    if ($column && $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE users ADD COLUMN staff_department_id INT NULL AFTER department_id, ADD KEY idx_users_staff_department (institution_id, staff_department_id)")) {
            throw new RuntimeException('Unable to add users.staff_department_id: ' . $conn->error);
        }
    }

    $constraint = $conn->query("
        SELECT 1
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users'
          AND CONSTRAINT_NAME = 'fk_users_staff_department'
        LIMIT 1
    ");
    if ($constraint && $constraint->num_rows === 0) {
        if (!$conn->query("
            ALTER TABLE users
            ADD CONSTRAINT fk_users_staff_department
            FOREIGN KEY (staff_department_id) REFERENCES staff_departments (id) ON DELETE SET NULL
        ")) {
            throw new RuntimeException('Unable to link staff departments to users: ' . $conn->error);
        }
    }

    return true;
};
