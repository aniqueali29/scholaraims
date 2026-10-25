<?php

/** Prevent new duplicate active admissions without rewriting legacy records. */
return function (mysqli $conn): bool {
    $table = $conn->query("SHOW TABLES LIKE 'student_admissions'");
    if (!$table || $table->num_rows === 0) {
        throw new RuntimeException('m246 requires the student_admissions table.');
    }

    $column = $conn->query("SHOW COLUMNS FROM student_admissions LIKE 'active_student_unique'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE student_admissions ADD COLUMN active_student_unique VARCHAR(80) GENERATED ALWAYS AS (CASE WHEN status = 'active' THEN CONCAT(institution_id, '-', student_id) ELSE NULL END) STORED")) {
            throw new RuntimeException('m246 could not add active admission ownership column: ' . $conn->error);
        }
    }

    if (!$conn->query("
        CREATE TABLE IF NOT EXISTS student_active_admission_guards (
            institution_id INT NOT NULL,
            student_id INT NOT NULL,
            admission_id BIGINT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (institution_id, student_id),
            KEY idx_active_admission_guard_admission (admission_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ")) {
        throw new RuntimeException('m246 could not create the active-admission guard table: ' . $conn->error);
    }

    if (!$conn->query("
        DELETE guard_row
        FROM student_active_admission_guards guard_row
        LEFT JOIN (
            SELECT institution_id, student_id
            FROM student_admissions
            WHERE status = 'active'
            GROUP BY institution_id, student_id
        ) active_row
          ON active_row.institution_id = guard_row.institution_id
         AND active_row.student_id = guard_row.student_id
        WHERE active_row.student_id IS NULL
    ")) {
        throw new RuntimeException('m246 could not remove stale derived guard rows: ' . $conn->error);
    }
    if (!$conn->query("
        INSERT INTO student_active_admission_guards (institution_id, student_id, admission_id)
        SELECT institution_id, student_id, MIN(id)
        FROM student_admissions
        WHERE status = 'active'
        GROUP BY institution_id, student_id
        ON DUPLICATE KEY UPDATE admission_id = VALUES(admission_id)
    ")) {
        throw new RuntimeException('m246 could not synchronize active-admission guard rows: ' . $conn->error);
    }

    $createTrigger = static function (string $name, string $sql) use ($conn): void {
        if (!$conn->query("DROP TRIGGER IF EXISTS `{$name}`")) {
            throw new RuntimeException("m246 could not reset {$name}: " . $conn->error);
        }
        if (!$conn->query($sql)) {
            throw new RuntimeException("m246 could not create {$name}: " . $conn->error);
        }
    };

    $createTrigger(
        'trg_student_admissions_single_active_insert',
        "CREATE TRIGGER trg_student_admissions_single_active_insert BEFORE INSERT ON student_admissions
         FOR EACH ROW
         BEGIN
             DECLARE acquired INT DEFAULT 0;
             IF NEW.status = 'active' THEN
                 INSERT IGNORE INTO student_active_admission_guards (institution_id, student_id, admission_id)
                 VALUES (NEW.institution_id, NEW.student_id, COALESCE(NEW.id, 0));
                 SET acquired = ROW_COUNT();
                 IF acquired <> 1 THEN
                     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student already has an active admission';
                 END IF;
             END IF;
         END"
    );
    $createTrigger(
        'trg_student_admissions_single_active_after_insert',
        "CREATE TRIGGER trg_student_admissions_single_active_after_insert AFTER INSERT ON student_admissions
         FOR EACH ROW
         BEGIN
             IF NEW.status = 'active' THEN
                 UPDATE student_active_admission_guards
                 SET admission_id = NEW.id
                 WHERE institution_id = NEW.institution_id AND student_id = NEW.student_id;
             END IF;
         END"
    );
    $createTrigger(
        'trg_student_admissions_single_active_update',
        "CREATE TRIGGER trg_student_admissions_single_active_update BEFORE UPDATE ON student_admissions
         FOR EACH ROW
         BEGIN
             DECLARE acquired INT DEFAULT 0;
             IF NEW.status = 'active'
                AND (OLD.status <> 'active' OR OLD.institution_id <> NEW.institution_id OR OLD.student_id <> NEW.student_id) THEN
                 INSERT IGNORE INTO student_active_admission_guards (institution_id, student_id, admission_id)
                 VALUES (NEW.institution_id, NEW.student_id, NEW.id);
                 SET acquired = ROW_COUNT();
                 IF acquired <> 1 THEN
                     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student already has an active admission';
                 END IF;
             END IF;
         END"
    );
    $createTrigger(
        'trg_student_admissions_single_active_after_update',
        "CREATE TRIGGER trg_student_admissions_single_active_after_update AFTER UPDATE ON student_admissions
         FOR EACH ROW
         BEGIN
             DECLARE replacement_id BIGINT UNSIGNED DEFAULT NULL;
             IF OLD.status = 'active'
                AND (NEW.status <> 'active' OR OLD.institution_id <> NEW.institution_id OR OLD.student_id <> NEW.student_id) THEN
                 SELECT MIN(id) INTO replacement_id
                 FROM student_admissions
                 WHERE institution_id = OLD.institution_id
                   AND student_id = OLD.student_id
                   AND status = 'active';
                 IF replacement_id IS NULL THEN
                     DELETE FROM student_active_admission_guards
                     WHERE institution_id = OLD.institution_id AND student_id = OLD.student_id;
                 ELSE
                     UPDATE student_active_admission_guards
                     SET admission_id = replacement_id
                     WHERE institution_id = OLD.institution_id AND student_id = OLD.student_id;
                 END IF;
             END IF;
         END"
    );
    $createTrigger(
        'trg_student_admissions_single_active_after_delete',
        "CREATE TRIGGER trg_student_admissions_single_active_after_delete AFTER DELETE ON student_admissions
         FOR EACH ROW
         BEGIN
             DECLARE replacement_id BIGINT UNSIGNED DEFAULT NULL;
             IF OLD.status = 'active' THEN
                 SELECT MIN(id) INTO replacement_id
                 FROM student_admissions
                 WHERE institution_id = OLD.institution_id
                   AND student_id = OLD.student_id
                   AND status = 'active';
                 IF replacement_id IS NULL THEN
                     DELETE FROM student_active_admission_guards
                     WHERE institution_id = OLD.institution_id AND student_id = OLD.student_id;
                 ELSE
                     UPDATE student_active_admission_guards
                     SET admission_id = replacement_id
                     WHERE institution_id = OLD.institution_id AND student_id = OLD.student_id;
                 END IF;
             END IF;
         END"
    );

    $duplicates = $conn->query("
        SELECT 1
        FROM student_admissions
        WHERE status = 'active'
        GROUP BY institution_id, student_id
        HAVING COUNT(*) > 1
        LIMIT 1
    ");
    $hasDuplicates = $duplicates && $duplicates->num_rows > 0;
    $index = $conn->query("SHOW INDEX FROM student_admissions WHERE Key_name = 'uq_sa_one_active_student'");
    if ((!$index || $index->num_rows === 0) && !$hasDuplicates) {
        if (!$conn->query('ALTER TABLE student_admissions ADD UNIQUE INDEX uq_sa_one_active_student (active_student_unique)')) {
            throw new RuntimeException('m246 could not enforce one active admission per student: ' . $conn->error);
        }
    } elseif ($hasDuplicates) {
        error_log('m246 preserved legacy duplicate active admissions; transactional guard rows are active, but uq_sa_one_active_student requires an authorized data-repair pass.');
    }

    return true;
};
