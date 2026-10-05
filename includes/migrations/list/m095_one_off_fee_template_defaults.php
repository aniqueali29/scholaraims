<?php
/**
 * Migration: m095_one_off_fee_template_defaults
 * Seeds admission form and lifecycle transfer fees as normal one-off templates.
 */

return function(mysqli $conn): bool {
    if (!$conn->query("UPDATE fee_structures SET frequency = 'one-time' WHERE frequency = '' OR frequency IS NULL")) {
        return false;
    }

    $institutions = $conn->query("SELECT id, registration_fee, lifecycle_shift_transfer_fee, lifecycle_technology_transfer_fee FROM institutions");
    if (!$institutions) {
        return false;
    }

    $findStmt = $conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? LIMIT 1");
    $updateStmt = $conn->prepare("UPDATE fee_structures SET amount = ?, frequency = 'one-time', category = ?, description = ?, is_active = 1 WHERE id = ?");
    $insertStmt = $conn->prepare("INSERT INTO fee_structures (institution_id, title, amount, frequency, category, description, is_active) VALUES (?, ?, ?, 'one-time', ?, ?, 1)");
    if (!$findStmt || !$updateStmt || !$insertStmt) {
        return false;
    }

    $seedTemplate = static function(int $institutionId, string $title, float $amount, string $category, string $description) use ($findStmt, $updateStmt, $insertStmt): bool {
        $findStmt->bind_param("is", $institutionId, $title);
        if (!$findStmt->execute()) {
            return false;
        }
        $row = $findStmt->get_result()->fetch_assoc();

        if ($row) {
            $id = (int)$row['id'];
            $updateStmt->bind_param("dssi", $amount, $category, $description, $id);
            return $updateStmt->execute();
        }

        $insertStmt->bind_param("isdss", $institutionId, $title, $amount, $category, $description);
        return $insertStmt->execute();
    };

    while ($institution = $institutions->fetch_assoc()) {
        $institutionId = (int)$institution['id'];
        $formFee = max(1.0, (float)($institution['registration_fee'] ?? 1000.00));
        $shiftFee = max(0.0, (float)($institution['lifecycle_shift_transfer_fee'] ?? 3000.00));
        $technologyFee = max(0.0, (float)($institution['lifecycle_technology_transfer_fee'] ?? 3000.00));

        if (!$seedTemplate($institutionId, 'Admission Form Fee', $formFee, 'Admission', 'Default admission form voucher fee')) {
            return false;
        }
        if ($shiftFee > 0 && !$seedTemplate($institutionId, 'Shift Transfer Fee', $shiftFee, 'Transfer', 'Default voucher generated when a student changes shift')) {
            return false;
        }
        if ($technologyFee > 0 && !$seedTemplate($institutionId, 'Technology Transfer Fee', $technologyFee, 'Transfer', 'Default voucher generated when a student changes technology')) {
            return false;
        }
    }

    $findStmt->close();
    $updateStmt->close();
    $insertStmt->close();

    return true;
};
