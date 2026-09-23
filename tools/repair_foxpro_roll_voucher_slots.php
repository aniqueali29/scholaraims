<?php
/**
 * Rebuilds imported roll voucher titles/year tags and UI installment labels from consumer_number suffixes.
 *
 * Usage:
 *   php tools/repair_foxpro_roll_voucher_slots.php --dry-run
 *   php tools/repair_foxpro_roll_voucher_slots.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$config = require __DIR__ . '/migration_config.php';
$institutionId = 1;
$execute = in_array('--execute', $argv, true);
$slotYear = [1=>1,2=>1,3=>1,10=>1,13=>1,14=>1,4=>2,5=>2,6=>2,11=>2,7=>3,8=>3,9=>3,12=>3];
$slotOrder = [1=>1,2=>2,3=>3,10=>4,13=>5,14=>6,4=>1,5=>2,6=>3,11=>4,7=>1,8=>2,9=>3,12=>4];
$slotTitle = [];
foreach (range(1, 14) as $slot) $slotTitle[$slot] = $config['fee_heads']["TUITION_INST_{$slot}"]['title'] ?? "Installment {$slot}";

echo "FoxPro roll voucher slot repair\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";

$rows = [];
$res = $conn->query("
    SELECT id, student_id, consumer_number, title
    FROM fee_invoices
    WHERE institution_id = {$institutionId}
      AND consumer_number REGEXP '_[0-9]+$'
");
while ($row = $res->fetch_assoc()) {
    if (!preg_match('/_(\d+)$/', (string)$row['consumer_number'], $m)) continue;
    $slot = (int)$m[1];
    if ($slot < 1 || $slot > 14 || empty($slotYear[$slot])) continue;
    $row['slot'] = $slot;
    $row['year'] = $slotYear[$slot];
    $rows[] = $row;
}

$groups = [];
foreach ($rows as $row) {
    if ((int)$row['slot'] === 1) continue;
    $key = $row['student_id'] . ':' . $row['year'];
    $groups[$key][] = $row;
}
foreach ($groups as &$groupRows) {
    usort($groupRows, fn($a, $b) => [$slotOrder[$a['slot']] ?? 99, $a['id']] <=> [$slotOrder[$b['slot']] ?? 99, $b['id']]);
}
unset($groupRows);

$update = $conn->prepare("
    UPDATE fee_invoices
    SET academic_year_no = ?, title = ?, installment_group_id = ?, installment_no = ?, installment_count = ?
    WHERE id = ? AND institution_id = ?
");
$itemUpdate = $conn->prepare("
    UPDATE fee_invoice_items
    SET fee_head_title = ?
    WHERE invoice_id = ? AND institution_id = ?
");

$changed = 0;
$itemChanged = 0;
$conn->begin_transaction();
try {
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $studentId = (int)$row['student_id'];
        $slot = (int)$row['slot'];
        $year = (int)$row['year'];
        $title = $slotTitle[$slot];
        $groupId = null;
        $installmentNo = null;
        $installmentCount = null;

        if ($slot !== 1) {
            $key = $studentId . ':' . $year;
            $group = $groups[$key] ?? [];
            if (count($group) > 1) {
                $installmentCount = count($group);
                foreach ($group as $idx => $groupRow) {
                    if ((int)$groupRow['id'] === $id) {
                        $installmentNo = $idx + 1;
                        break;
                    }
                }
                $groupId = (int)$group[0]['id'];
            }
        }

        $update->bind_param('isiiiii', $year, $title, $groupId, $installmentNo, $installmentCount, $id, $institutionId);
        $update->execute();
        if ($update->errno) throw new RuntimeException($update->error);
        $changed += max(0, $update->affected_rows);

        $itemUpdate->bind_param('sii', $title, $id, $institutionId);
        $itemUpdate->execute();
        if ($itemUpdate->errno) throw new RuntimeException($itemUpdate->error);
        $itemChanged += max(0, $itemUpdate->affected_rows);
    }

    if ($execute) {
        $conn->commit();
        logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_ROLL_VOUCHER_SLOT_REPAIR', "Updated {$changed} invoices and {$itemChanged} items from voucher suffixes.");
    } else {
        $conn->rollback();
    }
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}

echo "matched_roll_vouchers              " . count($rows) . PHP_EOL;
echo "invoice_rows_changed               {$changed}" . PHP_EOL;
echo "item_rows_changed                  {$itemChanged}" . PHP_EOL;
echo $execute ? "Repair committed.\n" : "Dry-run only; no data changed.\n";
