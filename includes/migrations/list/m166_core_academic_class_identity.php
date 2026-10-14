<?php

return function(mysqli $conn): bool {
    $classTable = $conn->query("SHOW TABLES LIKE 'academic_classes'");
    if (!$classTable || $classTable->num_rows === 0) {
        return true;
    }

    $conn->query("CREATE TABLE IF NOT EXISTS academic_class_aliases (
        id INT NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        academic_class_id INT NOT NULL,
        alias_name VARCHAR(100) NOT NULL,
        alias_key VARCHAR(100) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_academic_class_alias_name (institution_id, alias_name),
        KEY idx_academic_class_alias_key (institution_id, alias_key),
        KEY idx_academic_class_alias_class (institution_id, academic_class_id),
        CONSTRAINT fk_academic_class_alias_class
            FOREIGN KEY (institution_id, academic_class_id)
            REFERENCES academic_classes (institution_id, id)
            ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    if ($conn->errno) {
        throw new RuntimeException('m166 could not create academic class aliases: ' . $conn->error);
    }
    if (!$conn->query('ALTER TABLE academic_class_aliases CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci')) {
        throw new RuntimeException('m166 could not align academic class alias collation: ' . $conn->error);
    }

    $normalize = static function(string $name): string {
        $key = strtolower(trim($name));
        $key = preg_replace('/[^a-z0-9]+/', '', $key) ?? '';
        $yearAliases = [
            1 => ['1', '1st', 'first', '1year', '1styear', 'firstyear', 'class1', 'class1st', 'classfirst', 'class1year', 'class1styear', 'classfirstyear'],
            2 => ['2', '2nd', 'second', '2year', '2ndyear', 'secondyear', 'class2', 'class2nd', 'classsecond', 'class2year', 'class2ndyear', 'classsecondyear'],
            3 => ['3', '3rd', 'third', '3year', '3rdyear', 'thirdyear', 'class3', 'class3rd', 'classthird', 'class3year', 'class3rdyear', 'classthirdyear'],
            4 => ['4', '4th', 'fourth', '4year', '4thyear', 'fourthyear', 'class4', 'class4th', 'classfourth', 'class4year', 'class4thyear', 'classfourthyear'],
        ];
        foreach ($yearAliases as $year => $aliases) {
            if (in_array($key, $aliases, true)) {
                return 'year-' . $year;
            }
        }
        return $key;
    };

    $sourceTables = [
        'students', 'student_admissions', 'subjects', 'timetables', 'attendance',
        'attendance_sessions', 'fee_structures', 'homework', 'quizzes', 'online_classes',
    ];
    $existingTables = [];
    foreach ($sourceTables as $table) {
        $exists = $conn->query("SHOW TABLES LIKE '{$table}'");
        if ($exists && $exists->num_rows > 0) {
            $existingTables[] = $table;
        }
    }

    $classesByInstitution = [];
    $allClassNames = [];
    $classRows = $conn->query("SELECT id, institution_id, class_name, is_active FROM academic_classes ORDER BY is_active DESC, id ASC");
    while ($classRows && ($row = $classRows->fetch_assoc())) {
        $institutionId = (int)$row['institution_id'];
        $name = trim((string)$row['class_name']);
        if ($institutionId <= 0 || $name === '') continue;
        $allClassNames[$institutionId][$name] = true;
        if ((int)$row['is_active'] === 1) {
            $key = $normalize($name);
            $classesByInstitution[$institutionId][$key] ??= ['id' => (int)$row['id'], 'name' => $name];
        }
    }

    $liveNames = [];
    foreach ($existingTables as $table) {
        $rows = $conn->query("SELECT DISTINCT institution_id, class_name FROM `{$table}` WHERE institution_id IS NOT NULL AND institution_id > 0 AND class_name IS NOT NULL AND TRIM(class_name) <> ''");
        while ($rows && ($row = $rows->fetch_assoc())) {
            $institutionId = (int)$row['institution_id'];
            $name = trim((string)$row['class_name']);
            if ($name !== '') {
                $liveNames[$institutionId][$name] = true;
            }
        }
    }

    $insertClass = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)");
    foreach ($liveNames as $institutionId => $names) {
        foreach (array_keys($names) as $name) {
            $key = $normalize($name);
            if ($key === '' || isset($classesByInstitution[$institutionId][$key])) continue;
            $insertClass->bind_param('is', $institutionId, $name);
            if (!$insertClass->execute()) {
                throw new RuntimeException('m166 could not preserve legacy class identity: ' . $insertClass->error);
            }
            $classesByInstitution[$institutionId][$key] = ['id' => (int)$conn->insert_id, 'name' => $name];
            $allClassNames[$institutionId][$name] = true;
        }
    }
    $insertClass->close();

    $insertAlias = $conn->prepare("INSERT INTO academic_class_aliases (institution_id, academic_class_id, alias_name, alias_key) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE academic_class_id = VALUES(academic_class_id), alias_key = VALUES(alias_key)");
    foreach ($allClassNames as $institutionId => $names) {
        foreach (array_keys($names) as $name) {
            $key = $normalize($name);
            $target = $classesByInstitution[$institutionId][$key] ?? null;
            if (!$target) continue;
            $insertAlias->bind_param('iiss', $institutionId, $target['id'], $name, $key);
            if (!$insertAlias->execute()) {
                throw new RuntimeException('m166 could not register a class alias: ' . $insertAlias->error);
            }
        }
    }
    foreach ($liveNames as $institutionId => $names) {
        foreach (array_keys($names) as $name) {
            $key = $normalize($name);
            $target = $classesByInstitution[$institutionId][$key] ?? null;
            if (!$target) continue;
            $insertAlias->bind_param('iiss', $institutionId, $target['id'], $name, $key);
            if (!$insertAlias->execute()) {
                throw new RuntimeException('m166 could not register a live class alias: ' . $insertAlias->error);
            }
        }
    }
    $insertAlias->close();

    $columnExists = static function(mysqli $conn, string $table, string $column): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };
    $indexExists = static function(mysqli $conn, string $table, string $index): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };
    $constraintExists = static function(mysqli $conn, string $table, string $constraint): bool {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = ? AND constraint_name = ? AND constraint_type = 'FOREIGN KEY' LIMIT 1");
        $stmt->bind_param('ss', $table, $constraint);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    };

    foreach ($existingTables as $table) {
        if (!$columnExists($conn, $table, 'academic_class_id')
            && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN academic_class_id INT NULL AFTER class_name")) {
            throw new RuntimeException("m166 could not add {$table}.academic_class_id: " . $conn->error);
        }

        if (!$conn->query("UPDATE `{$table}` target JOIN academic_class_aliases alias ON alias.institution_id = target.institution_id AND alias.alias_name = (TRIM(target.class_name) COLLATE utf8mb4_general_ci) JOIN academic_classes ac ON ac.institution_id = alias.institution_id AND ac.id = alias.academic_class_id AND ac.is_active = 1 SET target.academic_class_id = ac.id, target.class_name = ac.class_name WHERE target.class_name IS NOT NULL AND TRIM(target.class_name) <> ''")) {
            throw new RuntimeException("m166 could not backfill {$table} class identity: " . $conn->error);
        }

        $unresolved = $conn->query("SELECT COUNT(*) AS total FROM `{$table}` WHERE institution_id IS NOT NULL AND institution_id > 0 AND class_name IS NOT NULL AND TRIM(class_name) <> '' AND academic_class_id IS NULL");
        if ((int)($unresolved->fetch_assoc()['total'] ?? 0) > 0) {
            throw new RuntimeException("m166 found unresolved class identities in {$table}");
        }

        $index = 'idx_' . substr($table, 0, 28) . '_inst_class_id';
        if (!$indexExists($conn, $table, $index)
            && !$conn->query("ALTER TABLE `{$table}` ADD KEY `{$index}` (institution_id, academic_class_id)")) {
            throw new RuntimeException("m166 could not index {$table} class identity: " . $conn->error);
        }

        $constraint = 'fk_' . substr($table, 0, 28) . '_academic_class';
        if (!$constraintExists($conn, $table, $constraint)
            && !$conn->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` FOREIGN KEY (institution_id, academic_class_id) REFERENCES academic_classes (institution_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT")) {
            throw new RuntimeException("m166 could not constrain {$table} class identity: " . $conn->error);
        }

        foreach (['INSERT' => 'bi', 'UPDATE' => 'bu'] as $event => $prefix) {
            $trigger = "{$prefix}_{$table}_class_identity";
            $conn->query("DROP TRIGGER IF EXISTS `{$trigger}`");
            $sql = "CREATE TRIGGER `{$trigger}` BEFORE {$event} ON `{$table}` FOR EACH ROW
                BEGIN
                    DECLARE resolved_id INT DEFAULT NULL;
                    DECLARE resolved_name VARCHAR(50) DEFAULT NULL;
                    IF NEW.academic_class_id IS NOT NULL THEN
                        SELECT id, class_name INTO resolved_id, resolved_name
                        FROM academic_classes
                        WHERE institution_id = NEW.institution_id AND id = NEW.academic_class_id AND is_active = 1
                        LIMIT 1;
                    END IF;
                    IF TRIM(COALESCE(NEW.class_name, '')) <> ''
                       AND (resolved_id IS NULL OR (TRIM(NEW.class_name) COLLATE utf8mb4_general_ci) <> (resolved_name COLLATE utf8mb4_general_ci)) THEN
                        SET resolved_id = NULL;
                        SET resolved_name = NULL;
                        SELECT ac.id, ac.class_name INTO resolved_id, resolved_name
                        FROM academic_classes ac
                        LEFT JOIN academic_class_aliases alias
                          ON alias.institution_id = ac.institution_id AND alias.academic_class_id = ac.id
                        WHERE ac.institution_id = NEW.institution_id
                          AND ac.is_active = 1
                          AND (ac.class_name = (TRIM(NEW.class_name) COLLATE utf8mb4_general_ci) OR alias.alias_name = (TRIM(NEW.class_name) COLLATE utf8mb4_general_ci))
                        ORDER BY (ac.class_name = (TRIM(NEW.class_name) COLLATE utf8mb4_general_ci)) DESC
                        LIMIT 1;
                    END IF;
                    IF (NEW.academic_class_id IS NOT NULL OR TRIM(COALESCE(NEW.class_name, '')) <> '') AND resolved_id IS NULL THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Select a valid active academic class';
                    END IF;
                    IF resolved_id IS NOT NULL THEN
                        SET NEW.academic_class_id = resolved_id;
                        SET NEW.class_name = resolved_name;
                    END IF;
                END";
            if (!$conn->query($sql)) {
                throw new RuntimeException("m166 could not create {$trigger}: " . $conn->error);
            }
        }
    }

    return true;
};
