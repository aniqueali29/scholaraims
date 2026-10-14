<?php
/**
 * Repairs imported FoxPro fee invoice year tags and legacy balance rows.
 *
 * Usage:
 *   php tools/repair_foxpro_fee_years_and_balances.php --dry-run --institution-id=1
 *   php tools/repair_foxpro_fee_years_and_balances.php --execute --institution-id=1
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$config = require __DIR__ . '/migration_config.php';
$institutionId = 0;
$execute = in_array('--execute', $argv, true);
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--institution-id=')) {
        $institutionId = (int)substr($arg, strlen('--institution-id='));
    }
}
if ($institutionId <= 0) {
    fwrite(STDERR, "FATAL: Pass --institution-id=ID. Example: --institution-id=1\n");
    exit(1);
}

$slotYear = [
    1 => 1, 2 => 1, 3 => 1, 10 => 1, 13 => 1, 14 => 1,
    4 => 2, 5 => 2, 6 => 2, 11 => 2,
    7 => 3, 8 => 3, 9 => 3, 12 => 3,
];
$slotTitle = [];
foreach (range(1, 14) as $slot) {
    $slotTitle[$slot] = $config['fee_heads']["TUITION_INST_{$slot}"]['title'] ?? "Installment {$slot}";
}

$affected = [
    'invoice_year_or_title' => 0,
    'item_title' => 0,
    'cleared_bad_installment_meta' => 0,
    'balance_rows_rebuilt' => 0,
];

echo "FoxPro fee year/balance repair\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";

$conn->begin_transaction();
try {
    $invoiceUpdate = $conn->prepare("
        UPDATE fee_invoices
        SET academic_year_no = ?, title = ?
        WHERE institution_id = ?
          AND installment_no = ?
          AND installment_no BETWEEN 1 AND 14
          AND (consumer_number IS NULL OR consumer_number NOT REGEXP '_[0-9]+$')
          AND (academic_year_no <> ? OR title <> ?)
    ");
    $itemUpdate = $conn->prepare("
        UPDATE fee_invoice_items fii
        JOIN fee_invoices fi ON fi.id = fii.invoice_id AND fi.institution_id = fii.institution_id
        SET fii.fee_head_title = ?
        WHERE fi.institution_id = ?
          AND fi.installment_no = ?
          AND fi.installment_no BETWEEN 1 AND 14
          AND (fi.consumer_number IS NULL OR fi.consumer_number NOT REGEXP '_[0-9]+$')
          AND fii.fee_head_title <> ?
    ");
    foreach ($slotYear as $slot => $year) {
        $title = $slotTitle[$slot];
        $invoiceUpdate->bind_param('isiiis', $year, $title, $institutionId, $slot, $year, $title);
        $invoiceUpdate->execute();
        $affected['invoice_year_or_title'] += max(0, $invoiceUpdate->affected_rows);

        $itemUpdate->bind_param('siis', $title, $institutionId, $slot, $title);
        $itemUpdate->execute();
        $affected['item_title'] += max(0, $itemUpdate->affected_rows);
    }

    $clear = $conn->prepare("
        UPDATE fee_invoices
        SET installment_group_id = NULL, installment_count = NULL
        WHERE institution_id = ?
          AND (
              title LIKE '%Admission%'
              OR title LIKE '%Outstanding Package Balance%'
              OR installment_no = 99
          )
          AND (installment_group_id IS NOT NULL OR installment_count IS NOT NULL)
    ");
    $clear->bind_param('i', $institutionId);
    $clear->execute();
    $affected['cleared_bad_installment_meta'] = max(0, $clear->affected_rows);

    $deleteBalance = $conn->prepare("DELETE FROM fee_invoices WHERE institution_id = ? AND title LIKE '%Outstanding Package Balance%'");
    $deleteBalance->bind_param('i', $institutionId);
    $deleteBalance->execute();

    $students = [];
    $res = $conn->query("
        SELECT s.id, s.roll_no, s.old_roll_no, s.session_id,
               COALESCE(ac.academic_year_no,
                   CASE
                       WHEN s.class_name LIKE '%3%' OR s.class_name LIKE '%Third%' THEN 3
                       WHEN s.class_name LIKE '%2%' OR s.class_name LIKE '%Second%' THEN 2
                       ELSE 1
                   END
               ) AS current_year_no
        FROM students s
        LEFT JOIN academic_classes ac
          ON ac.institution_id = s.institution_id
         AND ac.class_name = s.class_name
         AND ac.is_active = 1
        WHERE s.institution_id = {$institutionId}
    ");
    while ($row = $res->fetch_assoc()) {
        foreach ([$row['roll_no'], $row['old_roll_no']] as $roll) {
            $key = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)$roll));
            if ($key !== '') $students[$key] = $row;
        }
    }

    $insertBalance = $conn->prepare("
        INSERT INTO fee_invoices
            (institution_id, session_id, student_id, academic_year_no, title, due_date, total_amount, discount_amount, paid_amount, status, token, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, CURDATE(), ?, 0.00, 0.00, 'unpaid', ?, NOW(), NOW())
    ");
    $reader = new StreamingDbfReader($config['source_directory'] . '\\addmition.dbf');
    $reader->readRecords(function(array $r) use ($students, $slotYear, $insertBalance, &$affected, $institutionId) {
        $roll = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string)($r['ROLL_NO'] ?? ''))));
        if ($roll === '' || empty($students[$roll])) return;
        $student = $students[$roll];
        $studentId = (int)$student['id'];
        $sessionId = (int)($student['session_id'] ?: 0);
        $currentYearNo = max(1, min(3, (int)($student['current_year_no'] ?? 1)));

        $paidByYear = [1 => 0.0, 2 => 0.0, 3 => 0.0];
        foreach ($slotYear as $slot => $year) {
            $amount = (float)($r["AMOUNT{$slot}"] ?? 0);
            $vno = trim((string)($r["V_NO{$slot}"] ?? ''));
            $flag = strtoupper(trim((string)($r["AM{$slot}"] ?? '')));
            if ($amount > 0 && ($flag === 'T' || $flag === '1' || $vno !== '')) {
                $paidByYear[$year] += $amount;
            }
        }

        for ($year = 1; $year <= $currentYearNo; $year++) {
            $ceiling = (float)($r["AMOUNTA{$year}"] ?? 0);
            $retained = (float)($r["RET_AMOUN{$year}"] ?? 0);
            $balance = round($ceiling - $paidByYear[$year] - $retained, 2);
            if ($balance <= 0.01) continue;
            $title = match ($year) {
                1 => '1st Year - Outstanding Package Balance',
                2 => '2nd Year - Outstanding Package Balance',
                default => '3rd Year - Outstanding Package Balance',
            };
            $token = bin2hex(random_bytes(32));
            $insertBalance->bind_param('iiiisds', $institutionId, $sessionId, $studentId, $year, $title, $balance, $token);
            $insertBalance->execute();
            $affected['balance_rows_rebuilt'] += max(0, $insertBalance->affected_rows);
        }
    });
    $reader->close();

    if ($execute) {
        $conn->commit();
        logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_FEE_YEAR_BALANCE_REPAIR', json_encode($affected));
    } else {
        $conn->rollback();
    }
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}

foreach ($affected as $key => $value) echo str_pad($key, 34) . $value . PHP_EOL;
echo $execute ? "Repair committed.\n" : "Dry-run only; no data changed.\n";
