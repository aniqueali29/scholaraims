<?php

return function(mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS subject_catalog (
        id INT NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        subject_name VARCHAR(100) NOT NULL,
        code VARCHAR(20) NULL,
        subject_type VARCHAR(20) NOT NULL DEFAULT 'theory',
        credit_hours TINYINT UNSIGNED NULL,
        weekly_periods TINYINT UNSIGNED NULL,
        is_archived TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_subject_catalog_inst_id (institution_id, id),
        UNIQUE KEY uq_subject_catalog_name (institution_id, subject_name),
        UNIQUE KEY uq_subject_catalog_code (institution_id, code),
        KEY idx_subject_catalog_active (institution_id, is_archived),
        CONSTRAINT fk_subject_catalog_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci")) {
        throw new RuntimeException('m163 could not create subject_catalog: ' . $conn->error);
    }

    $column = $conn->query("SHOW COLUMNS FROM subjects LIKE 'catalog_id'");
    if ((!$column || $column->num_rows === 0)
        && !$conn->query('ALTER TABLE subjects ADD catalog_id INT NULL AFTER institution_id')) {
        throw new RuntimeException('m163 could not add subjects.catalog_id: ' . $conn->error);
    }

    $legacyCodeIndex = $conn->query("SHOW INDEX FROM subjects WHERE Key_name = 'unique_subject_code'");
    if ($legacyCodeIndex && $legacyCodeIndex->num_rows > 0
        && !$conn->query('ALTER TABLE subjects DROP INDEX unique_subject_code')) {
        throw new RuntimeException('m163 could not move subject code uniqueness to the catalog: ' . $conn->error);
    }

    if (!$conn->query("INSERT IGNORE INTO subject_catalog
            (institution_id, subject_name, code, subject_type, credit_hours, weekly_periods, is_archived)
        SELECT institution_id,
               MIN(TRIM(subject_name)),
               MAX(NULLIF(TRIM(code), '')),
               COALESCE(MAX(NULLIF(subject_type, '')), 'theory'),
               MAX(credit_hours),
               MAX(weekly_periods),
               MIN(COALESCE(is_archived, 0))
        FROM subjects
        WHERE TRIM(subject_name) != ''
        GROUP BY institution_id, LOWER(TRIM(subject_name))")) {
        throw new RuntimeException('m163 could not backfill subject catalog: ' . $conn->error);
    }

    if (!$conn->query("UPDATE subjects s
        JOIN subject_catalog c
          ON c.institution_id = s.institution_id
         AND LOWER(c.subject_name) = LOWER(TRIM(s.subject_name))
        SET s.catalog_id = c.id,
            s.subject_name = c.subject_name,
            s.code = c.code,
            s.subject_type = c.subject_type,
            s.credit_hours = c.credit_hours,
            s.weekly_periods = c.weekly_periods
        WHERE s.catalog_id IS NULL")) {
        throw new RuntimeException('m163 could not link existing subject mappings: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM subjects WHERE Key_name = 'idx_subject_catalog'");
    if ((!$index || $index->num_rows === 0)
        && !$conn->query('ALTER TABLE subjects ADD KEY idx_subject_catalog (institution_id, catalog_id)')) {
        throw new RuntimeException('m163 could not index subjects.catalog_id: ' . $conn->error);
    }

    $constraint = $conn->query("SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'subjects'
          AND constraint_name = 'fk_subject_catalog_mapping'
          AND constraint_type = 'FOREIGN KEY'");
    if ((!$constraint || $constraint->num_rows === 0)
        && !$conn->query('ALTER TABLE subjects ADD CONSTRAINT fk_subject_catalog_mapping FOREIGN KEY (institution_id, catalog_id) REFERENCES subject_catalog (institution_id, id) ON DELETE RESTRICT ON UPDATE CASCADE')) {
        throw new RuntimeException('m163 could not enforce subject catalog mapping: ' . $conn->error);
    }

    return true;
};
