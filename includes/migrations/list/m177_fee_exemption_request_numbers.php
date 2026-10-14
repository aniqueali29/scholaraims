<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'external_reference'");
    if (!$column || $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE fee_exemptions ADD COLUMN external_reference VARCHAR(150) NULL AFTER authority_reference")) {
            throw new RuntimeException('m177 could not add the optional external exemption reference: ' . $conn->error);
        }
    }

    if (!$conn->query("UPDATE fee_exemptions
        SET external_reference = NULLIF(authority_reference, ''),
            authority_reference = CONCAT('FEX-', YEAR(requested_at), '-', LPAD(id, 6, '0'))
        WHERE authority_reference NOT LIKE 'FEX-%'")) {
        throw new RuntimeException('m177 could not backfill exemption request numbers: ' . $conn->error);
    }

    return true;
};
