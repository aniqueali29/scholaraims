<?php
/**
 * m032_library_books_search_indexes.php
 * Performance composite indexes for tenant-scoped library catalog filtering, location indexing, and title sorting.
 */
return function($conn) {
    $dbName = '';
    $res = $conn->query("SELECT DATABASE()");
    if ($res && $row = $res->fetch_row()) {
        $dbName = $row[0];
    }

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

    $tableExists = function($conn, $dbName, $tableName) {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ss", $dbName, $tableName);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    };

    $indexesToCreate = [
        ['table' => 'library_books', 'name' => 'idx_library_books_inst_title', 'sql' => 'CREATE INDEX idx_library_books_inst_title ON library_books(institution_id, title)'],
        ['table' => 'library_books', 'name' => 'idx_library_books_inst_isbn', 'sql' => 'CREATE INDEX idx_library_books_inst_isbn ON library_books(institution_id, isbn)'],
        ['table' => 'library_books', 'name' => 'idx_library_books_inst_category', 'sql' => 'CREATE INDEX idx_library_books_inst_category ON library_books(institution_id, category)'],
        ['table' => 'library_books', 'name' => 'idx_library_books_inst_rack', 'sql' => 'CREATE INDEX idx_library_books_inst_rack ON library_books(institution_id, location_rack)']
    ];

    foreach ($indexesToCreate as $idx) {
        $table = $idx['table'];
        $name = $idx['name'];
        $sql = $idx['sql'];

        if ($tableExists($conn, $dbName, $table)) {
            if (!$indexExists($conn, $dbName, $table, $name)) {
                $queryRes = $conn->query($sql);
                if (!$queryRes) {
                    error_log("[MIGRATION_ERROR] Failed to create index '{$name}' on table '{$table}': " . $conn->error);
                    if (stripos($conn->error, 'Duplicate key name') === false) {
                        return false;
                    }
                }
            }
        }
    }

    return true;
};
