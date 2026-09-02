<?php
/**
 * m033_library_inventory_controls_and_audit.php
 * Library Module Milestone 3 Schema Additions:
 * - low_stock_threshold on library_books
 * - notified_at & expires_at on library_reservations
 * - library_stock_adjustments audit log table
 */
return function($conn) {
    $dbName = '';
    $res = $conn->query("SELECT DATABASE()");
    if ($res && $row = $res->fetch_row()) {
        $dbName = $row[0];
    }

    $columnExists = function($conn, $dbName, $tableName, $columnName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $dbName, $tableName, $columnName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    $indexExists = function($conn, $dbName, $tableName, $indexName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("sss", $dbName, $tableName, $indexName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    // 1. Add low_stock_threshold to library_books
    if (!$columnExists($conn, $dbName, 'library_books', 'low_stock_threshold')) {
        $alterRes = $conn->query("ALTER TABLE library_books ADD COLUMN low_stock_threshold INT NOT NULL DEFAULT 2 AFTER available_qty");
        if (!$alterRes) {
            error_log("[MIGRATION_ERROR] Failed to add low_stock_threshold to library_books: " . $conn->error);
            return false;
        }
    }

    if (!$indexExists($conn, $dbName, 'library_books', 'idx_lib_books_low_stock')) {
        $conn->query("CREATE INDEX idx_lib_books_low_stock ON library_books (institution_id, low_stock_threshold, available_qty)");
    }

    // 2. Add notified_at and expires_at to library_reservations
    if (!$columnExists($conn, $dbName, 'library_reservations', 'notified_at')) {
        $alterRes = $conn->query("ALTER TABLE library_reservations ADD COLUMN notified_at DATETIME DEFAULT NULL AFTER status");
        if (!$alterRes) {
            error_log("[MIGRATION_ERROR] Failed to add notified_at to library_reservations: " . $conn->error);
            return false;
        }
    }

    if (!$columnExists($conn, $dbName, 'library_reservations', 'expires_at')) {
        $alterRes = $conn->query("ALTER TABLE library_reservations ADD COLUMN expires_at DATETIME DEFAULT NULL AFTER notified_at");
        if (!$alterRes) {
            error_log("[MIGRATION_ERROR] Failed to add expires_at to library_reservations: " . $conn->error);
            return false;
        }
    }

    if (!$indexExists($conn, $dbName, 'library_reservations', 'idx_lib_resv_queue')) {
        $conn->query("CREATE INDEX idx_lib_resv_queue ON library_reservations (institution_id, book_id, status, reservation_date)");
    }

    // 3. Create library_stock_adjustments table
    $createSql = "CREATE TABLE IF NOT EXISTS library_stock_adjustments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        book_id INT NOT NULL,
        adjustment_mode ENUM('add', 'deduct', 'set', 'import', 'initial', 'manual_edit') NOT NULL,
        quantity_adjusted INT NOT NULL,
        previous_total_qty INT NOT NULL,
        new_total_qty INT NOT NULL,
        previous_available_qty INT NOT NULL,
        new_available_qty INT NOT NULL,
        reason VARCHAR(255) NOT NULL,
        adjusted_by VARCHAR(191) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_inst_book_created (institution_id, book_id, created_at),
        KEY idx_inst_created (institution_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $createRes = $conn->query($createSql);
    if (!$createRes) {
        error_log("[MIGRATION_ERROR] Failed to create library_stock_adjustments table: " . $conn->error);
        return false;
    }

    return true;
};
