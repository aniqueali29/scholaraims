<?php

/** Bind controlled paper stock to institution staff and preserve every custody transfer. */
return function (mysqli $conn): bool {
    $column=$conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='emergency_receipt_batches' AND COLUMN_NAME='assigned_to_user_id' LIMIT 1");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE emergency_receipt_batches ADD COLUMN assigned_to_user_id INT NULL AFTER assigned_to, ADD KEY idx_emergency_batch_custodian (institution_id,assigned_to_user_id)")) throw new RuntimeException('m255 could not add controlled-stock custodian: '.$conn->error);
    }
    if (!$conn->query("CREATE TABLE IF NOT EXISTS emergency_receipt_batch_custody (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        batch_id BIGINT UNSIGNED NOT NULL,
        from_user_id INT NULL,
        to_user_id INT NOT NULL,
        transferred_by INT NOT NULL,
        reason VARCHAR(500) NOT NULL,
        transferred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_emergency_custody_batch (institution_id,batch_id,transferred_at),
        CONSTRAINT fk_emergency_custody_batch FOREIGN KEY (batch_id) REFERENCES emergency_receipt_batches(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) throw new RuntimeException('m255 could not create custody history: '.$conn->error);
    return true;
};
