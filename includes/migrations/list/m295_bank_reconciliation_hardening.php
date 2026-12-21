<?php

/** Harden bank identity, unidentified-credit handling, and existing-payment linkage. */
return static function (mysqli $conn): bool {
    $columnExists = static function (string $table, string $column) use ($conn): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };
    $indexExists = static function (string $table, string $index) use ($conn): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };

    if (!$columnExists('fee_bank_scroll_rows', 'bank_transaction_id')
        && !$conn->query("ALTER TABLE fee_bank_scroll_rows ADD bank_transaction_id VARCHAR(150) NULL AFTER reference_key")) {
        throw new RuntimeException('m295 could not add the bank transaction ID: ' . $conn->error);
    }
    if (!$columnExists('fee_bank_scroll_rows', 'bank_transaction_key')
        && !$conn->query("ALTER TABLE fee_bank_scroll_rows ADD bank_transaction_key CHAR(64) NULL AFTER bank_transaction_id")) {
        throw new RuntimeException('m295 could not add the bank transaction identity key: ' . $conn->error);
    }
    if (!$indexExists('fee_bank_scroll_rows', 'uq_bank_transaction_key')
        && !$conn->query('ALTER TABLE fee_bank_scroll_rows ADD UNIQUE KEY uq_bank_transaction_key (institution_id,bank_transaction_key)')) {
        throw new RuntimeException('m295 could not enforce bank transaction identity: ' . $conn->error);
    }

    $resolution = $conn->query("SHOW COLUMNS FROM fee_payment_suspense LIKE 'resolution_type'")->fetch_assoc();
    if ($resolution && !str_contains((string)$resolution['Type'], "'existing_payment'")) {
        if (!$conn->query("ALTER TABLE fee_payment_suspense MODIFY resolution_type ENUM('invoice','existing_payment','student_credit','refund','rejected') NULL")) {
            throw new RuntimeException('m295 could not add the existing-payment resolution type: ' . $conn->error);
        }
    }
    return true;
};
