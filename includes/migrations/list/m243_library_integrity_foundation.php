<?php

/** Repair derived stock, restore catalog indexes and add fail-closed library ownership constraints. */
return function(mysqli $conn): bool {
    $requiredTables = [
        'library_books',
        'library_transactions',
        'library_reservations',
        'library_stock_adjustments',
        'library_audit_sessions',
        'library_audit_session_items',
    ];
    foreach ($requiredTables as $table) {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$exists) {
            throw new RuntimeException("m243 requires missing table {$table}.");
        }
    }

    $orphanChecks = [
        'reservations' => "SELECT COUNT(*) AS total FROM library_reservations r
            LEFT JOIN institutions i ON i.id = r.institution_id
            LEFT JOIN library_books b ON b.id = r.book_id
            LEFT JOIN students s ON s.id = r.student_id
            LEFT JOIN users u ON u.id = r.staff_id
            WHERE i.id IS NULL OR b.id IS NULL OR b.institution_id <> r.institution_id
               OR (r.student_id IS NOT NULL AND (s.id IS NULL OR s.institution_id <> r.institution_id))
               OR (r.staff_id IS NOT NULL AND (u.id IS NULL OR u.institution_id <> r.institution_id))",
        'stock adjustments' => "SELECT COUNT(*) AS total FROM library_stock_adjustments a
            LEFT JOIN institutions i ON i.id = a.institution_id
            LEFT JOIN library_books b ON b.id = a.book_id
            WHERE i.id IS NULL OR b.id IS NULL OR b.institution_id <> a.institution_id",
        'audit sessions' => "SELECT COUNT(*) AS total FROM library_audit_sessions s
            LEFT JOIN institutions i ON i.id = s.institution_id
            WHERE i.id IS NULL",
        'audit items' => "SELECT COUNT(*) AS total FROM library_audit_session_items ai
            LEFT JOIN institutions i ON i.id = ai.institution_id
            LEFT JOIN library_audit_sessions s ON s.id = ai.session_id
            LEFT JOIN library_books b ON b.id = ai.book_id
            WHERE i.id IS NULL OR s.id IS NULL OR s.institution_id <> ai.institution_id
               OR (ai.book_id IS NOT NULL AND (b.id IS NULL OR b.institution_id <> ai.institution_id))",
    ];
    foreach ($orphanChecks as $label => $sql) {
        $result = $conn->query($sql);
        if (!$result) throw new RuntimeException("m243 could not audit {$label}: " . $conn->error);
        $count = (int)($result->fetch_assoc()['total'] ?? 0);
        if ($count > 0) throw new RuntimeException("m243 found {$count} orphaned or cross-tenant {$label} row(s); manual reconciliation is required.");
    }

    $overdrawn = $conn->query("SELECT COUNT(*) AS total FROM library_books b
        LEFT JOIN (SELECT institution_id, book_id, COUNT(*) AS active_loans
                   FROM library_transactions WHERE status IN ('issued','overdue')
                   GROUP BY institution_id, book_id) t
          ON t.institution_id = b.institution_id AND t.book_id = b.id
        WHERE COALESCE(t.active_loans, 0) > b.total_qty");
    if (!$overdrawn) throw new RuntimeException('m243 could not validate active library loans: ' . $conn->error);
    $overdrawnCount = (int)($overdrawn->fetch_assoc()['total'] ?? 0);
    if ($overdrawnCount > 0) throw new RuntimeException("m243 found {$overdrawnCount} catalog row(s) with more active loans than total stock.");

    $conn->begin_transaction();
    try {
        $auditSql = "INSERT INTO library_stock_adjustments
            (institution_id, book_id, adjustment_mode, quantity_adjusted,
             previous_total_qty, new_total_qty, previous_available_qty, new_available_qty,
             reason, adjusted_by)
            SELECT b.institution_id, b.id, 'set',
                   ABS(b.available_qty - GREATEST(0, b.total_qty - COALESCE(t.active_loans, 0))),
                   b.total_qty, b.total_qty, b.available_qty,
                   GREATEST(0, b.total_qty - COALESCE(t.active_loans, 0)),
                   'm243 derived-stock reconciliation', 'system-migration'
            FROM library_books b
            LEFT JOIN (SELECT institution_id, book_id, COUNT(*) AS active_loans
                       FROM library_transactions WHERE status IN ('issued','overdue')
                       GROUP BY institution_id, book_id) t
              ON t.institution_id = b.institution_id AND t.book_id = b.id
            WHERE b.available_qty <> GREATEST(0, b.total_qty - COALESCE(t.active_loans, 0))";
        if (!$conn->query($auditSql)) throw new RuntimeException('m243 could not record stock reconciliation: ' . $conn->error);

        $repairSql = "UPDATE library_books b
            LEFT JOIN (SELECT institution_id, book_id, COUNT(*) AS active_loans
                       FROM library_transactions WHERE status IN ('issued','overdue')
                       GROUP BY institution_id, book_id) t
              ON t.institution_id = b.institution_id AND t.book_id = b.id
            SET b.available_qty = GREATEST(0, b.total_qty - COALESCE(t.active_loans, 0))
            WHERE b.available_qty <> GREATEST(0, b.total_qty - COALESCE(t.active_loans, 0))";
        if (!$conn->query($repairSql)) throw new RuntimeException('m243 could not repair derived stock: ' . $conn->error);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $hasIndex = static function(mysqli $db, string $table, string $index): bool {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    };
    $indexes = [
        ['library_books', 'idx_library_books_inst_title', 'ALTER TABLE library_books ADD INDEX idx_library_books_inst_title (institution_id, title)'],
        ['library_books', 'idx_library_books_inst_isbn', 'ALTER TABLE library_books ADD INDEX idx_library_books_inst_isbn (institution_id, isbn)'],
        ['library_books', 'idx_library_books_inst_category', 'ALTER TABLE library_books ADD INDEX idx_library_books_inst_category (institution_id, category)'],
        ['library_books', 'idx_library_books_inst_rack', 'ALTER TABLE library_books ADD INDEX idx_library_books_inst_rack (institution_id, location_rack)'],
        ['library_reservations', 'idx_lib_resv_student_active', 'ALTER TABLE library_reservations ADD INDEX idx_lib_resv_student_active (institution_id, student_id, book_id, status)'],
        ['library_reservations', 'idx_lib_resv_staff_active', 'ALTER TABLE library_reservations ADD INDEX idx_lib_resv_staff_active (institution_id, staff_id, book_id, status)'],
    ];
    foreach ($indexes as [$table, $name, $sql]) {
        if (!$hasIndex($conn, $table, $name) && !$conn->query($sql)) {
            throw new RuntimeException("m243 could not add {$name}: " . $conn->error);
        }
    }

    $constraints = [
        ['library_reservations', 'fk_lib_resv_institution', 'ALTER TABLE library_reservations ADD CONSTRAINT fk_lib_resv_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE'],
        ['library_reservations', 'fk_lib_resv_book', 'ALTER TABLE library_reservations ADD CONSTRAINT fk_lib_resv_book FOREIGN KEY (book_id) REFERENCES library_books(id) ON DELETE RESTRICT'],
        ['library_reservations', 'fk_lib_resv_student', 'ALTER TABLE library_reservations ADD CONSTRAINT fk_lib_resv_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT'],
        ['library_reservations', 'fk_lib_resv_staff', 'ALTER TABLE library_reservations ADD CONSTRAINT fk_lib_resv_staff FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE RESTRICT'],
        ['library_stock_adjustments', 'fk_lib_stock_inst', 'ALTER TABLE library_stock_adjustments ADD CONSTRAINT fk_lib_stock_inst FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE'],
        ['library_stock_adjustments', 'fk_lib_stock_book', 'ALTER TABLE library_stock_adjustments ADD CONSTRAINT fk_lib_stock_book FOREIGN KEY (book_id) REFERENCES library_books(id) ON DELETE CASCADE'],
        ['library_audit_sessions', 'fk_lib_audit_inst', 'ALTER TABLE library_audit_sessions ADD CONSTRAINT fk_lib_audit_inst FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE'],
        ['library_audit_session_items', 'fk_lib_audit_item_inst', 'ALTER TABLE library_audit_session_items ADD CONSTRAINT fk_lib_audit_item_inst FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE'],
        ['library_audit_session_items', 'fk_lib_audit_item_session', 'ALTER TABLE library_audit_session_items ADD CONSTRAINT fk_lib_audit_item_session FOREIGN KEY (session_id) REFERENCES library_audit_sessions(id) ON DELETE CASCADE'],
        ['library_audit_session_items', 'fk_lib_audit_item_book', 'ALTER TABLE library_audit_session_items ADD CONSTRAINT fk_lib_audit_item_book FOREIGN KEY (book_id) REFERENCES library_books(id) ON DELETE SET NULL'],
    ];
    foreach ($constraints as [$table, $name, $sql]) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = ? AND constraint_name = ? AND constraint_type = 'FOREIGN KEY' LIMIT 1");
        $stmt->bind_param('ss', $table, $name);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$exists && !$conn->query($sql)) throw new RuntimeException("m243 could not add {$name}: " . $conn->error);
    }

    return true;
};
