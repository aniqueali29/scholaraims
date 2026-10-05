<?php
/**
 * Migration m107: Default technology transfer fee to the finance-managed Rs. 3000 policy.
 */
return function(mysqli $conn): bool {
    $colTech = $conn->query("SHOW COLUMNS FROM institutions LIKE 'lifecycle_technology_transfer_fee'");
    if (!$colTech) {
        return false;
    }

    if ($colTech->num_rows === 0) {
        if (!$conn->query("ALTER TABLE institutions ADD COLUMN lifecycle_technology_transfer_fee DECIMAL(10,2) NOT NULL DEFAULT 3000.00 AFTER lifecycle_shift_transfer_fee")) {
            return false;
        }
    } else {
        if (!$conn->query("ALTER TABLE institutions MODIFY lifecycle_technology_transfer_fee DECIMAL(10,2) NOT NULL DEFAULT 3000.00")) {
            return false;
        }
    }

    if (!$conn->query("UPDATE institutions SET lifecycle_technology_transfer_fee = 3000.00 WHERE lifecycle_technology_transfer_fee IS NULL OR lifecycle_technology_transfer_fee = 0.00")) {
        return false;
    }

    $institutions = $conn->query("SELECT id, lifecycle_technology_transfer_fee FROM institutions");
    if (!$institutions) {
        return false;
    }

    $findStmt = $conn->prepare("SELECT id, amount FROM fee_structures WHERE institution_id = ? AND title = 'Technology Transfer Fee' LIMIT 1");
    $updateStmt = $conn->prepare("UPDATE fee_structures SET amount = ?, frequency = 'one-time', category = 'Transfer', description = 'Default voucher generated when a student changes technology', is_active = 1 WHERE id = ?");
    $insertStmt = $conn->prepare("INSERT INTO fee_structures (institution_id, title, amount, frequency, category, description, is_active) VALUES (?, 'Technology Transfer Fee', ?, 'one-time', 'Transfer', 'Default voucher generated when a student changes technology', 1)");
    if (!$findStmt || !$updateStmt || !$insertStmt) {
        return false;
    }

    while ($institution = $institutions->fetch_assoc()) {
        $institutionId = (int)$institution['id'];
        $configuredAmount = (float)($institution['lifecycle_technology_transfer_fee'] ?? 3000.00);
        $amount = $configuredAmount > 0.0 ? $configuredAmount : 3000.00;

        $findStmt->bind_param("i", $institutionId);
        if (!$findStmt->execute()) {
            return false;
        }
        $result = $findStmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        if ($result) {
            $result->free();
        }

        if ($row) {
            $existingAmount = (float)($row['amount'] ?? 0.0);
            if ($existingAmount <= 0.0) {
                $templateId = (int)$row['id'];
                $updateStmt->bind_param("di", $amount, $templateId);
                if (!$updateStmt->execute()) {
                    return false;
                }
            }
            continue;
        }

        $insertStmt->bind_param("id", $institutionId, $amount);
        if (!$insertStmt->execute()) {
            return false;
        }
    }

    $findStmt->close();
    $updateStmt->close();
    $insertStmt->close();

    return true;
};
