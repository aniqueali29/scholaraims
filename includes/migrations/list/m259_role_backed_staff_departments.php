<?php

/**
 * Make organizational departments originate from roles explicitly marked as
 * department-head roles. Roles remain the access model; staff_departments is
 * the stable organizational record used by personnel assignments.
 */
return function (mysqli $conn): bool {
    $roleColumn = $conn->query("SHOW COLUMNS FROM roles LIKE 'is_department_head'");
    if ($roleColumn && $roleColumn->num_rows === 0) {
        if (!$conn->query("ALTER TABLE roles ADD COLUMN is_department_head TINYINT(1) NOT NULL DEFAULT 0 AFTER is_system")) {
            throw new RuntimeException('Unable to add department-head role flag: ' . $conn->error);
        }
    }

    $sourceColumn = $conn->query("SHOW COLUMNS FROM staff_departments LIKE 'source_role_id'");
    if ($sourceColumn && $sourceColumn->num_rows === 0) {
        if (!$conn->query("ALTER TABLE staff_departments ADD COLUMN source_role_id INT NULL AFTER institution_id, ADD UNIQUE KEY uq_staff_departments_source_role (institution_id, source_role_id)")) {
            throw new RuntimeException('Unable to link departments to roles: ' . $conn->error);
        }
    }

    // Remove only untouched presets from m258. Assigned records are preserved.
    $conn->query("
        DELETE sd FROM staff_departments sd
        LEFT JOIN users u ON u.institution_id = sd.institution_id AND u.staff_department_id = sd.id
        WHERE sd.source_role_id IS NULL
          AND sd.code IN ('ACADEMIC','ADMIN','ADMISSIONS','EXAMS','FINANCE','HR','IT','LIBRARY','STUDENT')
          AND u.id IS NULL
    ");

    // Existing explicit Head roles are treated as opted-in; generic HOD is not
    // sufficient to name an organizational department.
    if (!$conn->query("
        UPDATE roles
        SET is_department_head = 1
        WHERE role_slug <> 'hod'
          AND (LOWER(role_name) LIKE 'head of %' OR LOWER(role_name) LIKE '% head' OR role_slug LIKE '%\\_hod')
    ")) {
        throw new RuntimeException('Unable to classify existing department-head roles: ' . $conn->error);
    }

    if (!$conn->query("
        INSERT INTO staff_departments (institution_id, source_role_id, name, code, display_order, is_active)
        SELECT r.institution_id,
               r.id,
               TRIM(CASE
                   WHEN LOWER(r.role_name) LIKE 'head of %' THEN SUBSTRING(r.role_name, 9)
                   WHEN LOWER(r.role_name) LIKE '% head' THEN LEFT(r.role_name, CHAR_LENGTH(r.role_name) - 5)
                   ELSE r.role_name
               END),
               UPPER(LEFT(r.role_slug, 30)),
               100,
               1
        FROM roles r
        WHERE r.is_department_head = 1
        ON DUPLICATE KEY UPDATE source_role_id = VALUES(source_role_id), is_active = 1
    ")) {
        throw new RuntimeException('Unable to derive departments from head roles: ' . $conn->error);
    }

    $constraint = $conn->query("
        SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'staff_departments'
          AND CONSTRAINT_NAME = 'fk_staff_departments_source_role'
        LIMIT 1
    ");
    if ($constraint && $constraint->num_rows === 0) {
        if (!$conn->query("ALTER TABLE staff_departments ADD CONSTRAINT fk_staff_departments_source_role FOREIGN KEY (source_role_id) REFERENCES roles (id) ON DELETE RESTRICT")) {
            throw new RuntimeException('Unable to protect role-backed departments: ' . $conn->error);
        }
    }

    return true;
};
