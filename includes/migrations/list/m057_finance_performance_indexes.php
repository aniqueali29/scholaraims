<?php
/**
 * m057_finance_performance_indexes.php
 * Performance composite indexes for paginated finance queries:
 * - fee_invoices: tenant + session + id and tenant + session + status + id for invoice pagination without table scans
 * - staff_payroll_runs: tenant + year + month_number for sorted payroll run listing
 * - accounting_vouchers: tenant + voucher_date + id for daybook chronological pagination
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
        [
            'table' => 'fee_invoices',
            'name'  => 'idx_fi_inst_sess_id',
            'sql'   => 'CREATE INDEX idx_fi_inst_sess_id ON fee_invoices(institution_id, session_id, id)'
        ],
        [
            'table' => 'fee_invoices',
            'name'  => 'idx_fi_inst_sess_status_id',
            'sql'   => 'CREATE INDEX idx_fi_inst_sess_status_id ON fee_invoices(institution_id, session_id, status, id)'
        ],
        [
            'table' => 'staff_payroll_runs',
            'name'  => 'idx_payroll_runs_inst_year_month',
            'sql'   => 'CREATE INDEX idx_payroll_runs_inst_year_month ON staff_payroll_runs(institution_id, payroll_year, month_number)'
        ],
        [
            'table' => 'accounting_vouchers',
            'name'  => 'idx_acc_vouchers_inst_date_id',
            'sql'   => 'CREATE INDEX idx_acc_vouchers_inst_date_id ON accounting_vouchers(institution_id, voucher_date, id)'
        ]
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
