<?php
/**
 * Add structured installment identity to invoice-generated payment plans.
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `fee_invoices` ADD COLUMN IF NOT EXISTS `installment_group_id` INT UNSIGNED NULL AFTER `fee_plan_id`",
        "ALTER TABLE `fee_invoices` ADD COLUMN IF NOT EXISTS `installment_no` TINYINT UNSIGNED NULL AFTER `installment_group_id`",
        "ALTER TABLE `fee_invoices` ADD COLUMN IF NOT EXISTS `installment_count` TINYINT UNSIGNED NULL AFTER `installment_no`",
        "ALTER TABLE `fee_invoices` ADD COLUMN IF NOT EXISTS `academic_year_no` TINYINT UNSIGNED NULL AFTER `installment_count`",
    ];
    foreach ($queries as $sql) {
        if (!$conn->query($sql)) throw new RuntimeException('m069 invoice metadata failed: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM fee_invoices WHERE Key_name = 'idx_fi_installment_group'");
    if ($index && $index->num_rows === 0 && !$conn->query("ALTER TABLE fee_invoices ADD KEY idx_fi_installment_group (institution_id, installment_group_id, installment_no)")) {
        throw new RuntimeException('m069 installment index failed: ' . $conn->error);
    }

    $result = $conn->query("SELECT id, institution_id, student_id, session_id, title FROM fee_invoices WHERE installment_no IS NULL AND title REGEXP '[(]Inst [0-9]+/[0-9]+[)]$' ORDER BY id");
    if (!$result) throw new RuntimeException('m069 split backfill scan failed: ' . $conn->error);
    $groups = [];
    while ($row = $result->fetch_assoc()) {
        if (!preg_match('/^(.*)\s+\(Inst\s+(\d+)\/(\d+)\)$/i', trim($row['title']), $match)) continue;
        $number = (int)$match[2];
        $count = (int)$match[3];
        if ($number < 1 || $count < 2 || $number > $count || $count > 14) continue;
        $key = implode('|', [(int)$row['institution_id'], (int)$row['student_id'], (int)($row['session_id'] ?? 0), strtolower(trim($match[1])), $count]);
        $groups[$key][$number][] = ['id' => (int)$row['id'], 'institution_id' => (int)$row['institution_id']];
    }

    $update = $conn->prepare('UPDATE fee_invoices SET installment_group_id = ?, installment_no = ?, installment_count = ? WHERE id = ? AND institution_id = ?');
    if (!$update) throw new RuntimeException('m069 split backfill prepare failed: ' . $conn->error);
    foreach ($groups as $numberedRows) {
        ksort($numberedRows);
        $count = count($numberedRows);
        if ($count < 2 || count(array_filter($numberedRows, static fn($ids) => count($ids) === 1)) !== $count) continue;
        $expectedCount = max(array_keys($numberedRows));
        if ($count !== $expectedCount || array_keys($numberedRows) !== range(1, $expectedCount)) continue;
        $groupId = min(array_map(static fn($rows) => $rows[0]['id'], $numberedRows));
        foreach ($numberedRows as $number => $rows) {
            $invoiceId = $rows[0]['id'];
            $institutionId = $rows[0]['institution_id'];
            $update->bind_param('iiiii', $groupId, $number, $expectedCount, $invoiceId, $institutionId);
            if (!$update->execute()) throw new RuntimeException('m069 split backfill update failed: ' . $update->error);
        }
    }
    $update->close();
    return true;
};
