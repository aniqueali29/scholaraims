<?php

return function(mysqli $conn): bool {
    $required = ['academic_classes', 'student_admissions'];
    foreach ($required as $table) {
        $escaped = $conn->real_escape_string($table);
        $exists = $conn->query("SHOW TABLES LIKE '{$escaped}'");
        if (!$exists || $exists->num_rows === 0) return true;
    }

    $unsignedClassColumns = $conn->query("
        SELECT COUNT(*) AS total
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'academic_classes'
          AND column_name IN ('id', 'institution_id')
          AND column_type LIKE '%unsigned%'
    ");
    if ((int)($unsignedClassColumns->fetch_assoc()['total'] ?? 0) > 0
        && !$conn->query('ALTER TABLE academic_classes MODIFY id INT NOT NULL AUTO_INCREMENT, MODIFY institution_id INT NOT NULL')) {
        throw new RuntimeException('m162 could not align academic class identity types: ' . $conn->error);
    }

    $unsignedSectionColumns = $conn->query("
        SELECT COUNT(*) AS total
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'academic_class_sections'
          AND column_name IN ('id', 'institution_id')
          AND column_type LIKE '%unsigned%'
    ");
    if ($unsignedSectionColumns && (int)($unsignedSectionColumns->fetch_assoc()['total'] ?? 0) > 0
        && !$conn->query('ALTER TABLE academic_class_sections MODIFY id INT NOT NULL AUTO_INCREMENT, MODIFY institution_id INT NOT NULL')) {
        throw new RuntimeException('m162 could not align academic section identity types: ' . $conn->error);
    }

    $indexExists = static function(mysqli $conn, string $table, string $index): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    if (!$indexExists($conn, 'academic_classes', 'uq_academic_classes_inst_id')
        && !$conn->query('ALTER TABLE academic_classes ADD UNIQUE KEY uq_academic_classes_inst_id (institution_id, id)')) {
        throw new RuntimeException('m162 could not index academic class tenant identity: ' . $conn->error);
    }

    if (!$conn->query("
        UPDATE student_admissions sa
        LEFT JOIN academic_classes ac
          ON ac.id = sa.academic_class_id AND ac.institution_id = sa.institution_id
        SET sa.academic_class_id = NULL
        WHERE sa.academic_class_id IS NOT NULL AND ac.id IS NULL
    ")) {
        throw new RuntimeException('m162 could not clear invalid academic class references: ' . $conn->error);
    }

    if (!$conn->query("
        UPDATE student_admissions sa
        JOIN academic_classes ac
          ON ac.institution_id = sa.institution_id
         AND ac.class_name = sa.class_name
         AND ac.is_active = 1
        SET sa.academic_class_id = ac.id
        WHERE sa.academic_class_id IS NULL
    ")) {
        throw new RuntimeException('m162 could not backfill academic class references: ' . $conn->error);
    }

    if (!$indexExists($conn, 'student_admissions', 'idx_sa_inst_class_id')
        && !$conn->query('ALTER TABLE student_admissions ADD KEY idx_sa_inst_class_id (institution_id, academic_class_id)')) {
        throw new RuntimeException('m162 could not index admission class identity: ' . $conn->error);
    }

    $constraint = $conn->query("
        SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'student_admissions'
          AND constraint_name = 'fk_sa_academic_class'
          AND constraint_type = 'FOREIGN KEY'
        LIMIT 1
    ");
    if ((!$constraint || $constraint->num_rows === 0)
        && !$conn->query('ALTER TABLE student_admissions ADD CONSTRAINT fk_sa_academic_class FOREIGN KEY (institution_id, academic_class_id) REFERENCES academic_classes (institution_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT')) {
        throw new RuntimeException('m162 could not enforce admission class identity: ' . $conn->error);
    }

    return true;
};
