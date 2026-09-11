<?php
/**
 * Migration: m068_fee_plan_short_codes
 * Adds institution-defined fee plan short codes for stable display/search labels.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `fee_plans` LIKE 'short_code'");
    if ($column && $column->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `fee_plans` ADD COLUMN `short_code` VARCHAR(12) NULL AFTER `name`")) {
            throw new Exception('Failed to add fee_plans.short_code: ' . $conn->error);
        }
    }

    $index = $conn->query("SHOW INDEX FROM `fee_plans` WHERE Key_name = 'idx_fee_plans_short_code'");
    if ($index && $index->num_rows === 0) {
        if (!$conn->query("ALTER TABLE `fee_plans` ADD KEY `idx_fee_plans_short_code` (`institution_id`, `short_code`)")) {
            throw new Exception('Failed to add fee_plans short code index: ' . $conn->error);
        }
    }

    $backfills = [
        'HF'     => "%Half Freeship%",
        'QF'     => "%Quarter Freeship%",
        'FF'     => "%Full Freeship%",
        'RE-ADM' => "%Re-Admission%",
        'STAFF'  => "%Staff%",
        'SIBLING'=> "%Sibling%",
        'SUPP'   => "%Supplementary%",
    ];

    foreach ($backfills as $code => $pattern) {
        $stmt = $conn->prepare("UPDATE `fee_plans` SET `short_code` = ? WHERE (`short_code` IS NULL OR `short_code` = '') AND `name` LIKE ?");
        if (!$stmt) {
            throw new Exception('Failed to prepare fee plan short code backfill: ' . $conn->error);
        }
        $stmt->bind_param('ss', $code, $pattern);
        if (!$stmt->execute()) {
            throw new Exception('Failed to backfill fee plan short codes: ' . $stmt->error);
        }
        $stmt->close();
    }

    $policyBackfills = [
        'HF'      => "%Half Freeship%",
        'QF'      => "%Quarter Freeship%",
        'FF'      => "%Full Freeship%",
        'RE-ADM'  => "%Re-Admission%",
        'STAFF'   => "%Staff%",
        'SIBLING' => "%Sibling%",
        'HUFZ'    => "%Hafiz%",
        'KIN'     => "%Kinship%",
    ];

    foreach ($policyBackfills as $code => $pattern) {
        $stmt = $conn->prepare("
            UPDATE `fee_plans` fp
            INNER JOIN `fee_concession_policies` cp
                ON cp.fee_plan_id = fp.id AND cp.institution_id = fp.institution_id
            SET fp.short_code = ?
            WHERE (fp.short_code IS NULL OR fp.short_code = '')
              AND cp.name LIKE ?
        ");
        if (!$stmt) {
            throw new Exception('Failed to prepare fee plan policy short code backfill: ' . $conn->error);
        }
        $stmt->bind_param('ss', $code, $pattern);
        if (!$stmt->execute()) {
            throw new Exception('Failed to backfill fee plan policy short codes: ' . $stmt->error);
        }
        $stmt->close();
    }

    return true;
};
