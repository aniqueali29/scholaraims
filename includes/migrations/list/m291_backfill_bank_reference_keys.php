<?php

/** Backfill the normalized identity used to detect legacy bank transaction resends. */
return static function (mysqli $conn): bool {
    $result = $conn->query("SELECT id,reference_no FROM fee_bank_scroll_rows WHERE reference_key IS NULL OR reference_key='' ORDER BY id");
    if (!$result) {
        throw new RuntimeException('m291 could not read legacy bank references: ' . $conn->error);
    }

    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    if (!$rows) return true;

    $update = $conn->prepare("UPDATE fee_bank_scroll_rows SET reference_key=? WHERE id=? AND (reference_key IS NULL OR reference_key='')");
    if (!$update) {
        throw new RuntimeException('m291 could not prepare the bank-reference backfill: ' . $conn->error);
    }

    foreach ($rows as $row) {
        $key = mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', (string)$row['reference_no'])), 0, 100);
        $id = (int)$row['id'];
        $update->bind_param('si', $key, $id);
        if (!$update->execute()) {
            $message = $update->error;
            $update->close();
            throw new RuntimeException('m291 could not backfill a bank reference: ' . $message);
        }
    }
    $update->close();
    return true;
};
