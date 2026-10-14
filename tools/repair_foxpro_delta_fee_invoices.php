<?php
/**
 * Consolidates the verified 2026 delta-import cohort into one fee invoice per
 * student. FoxPro receipt rows remain payments; calculated balances stop being
 * represented as synthetic installments.
 *
 * Usage:
 *   php tools/repair_foxpro_delta_fee_invoices.php --dry-run
 *   php tools/repair_foxpro_delta_fee_invoices.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$institutionId = 1;
$execute = in_array('--execute', $argv, true);
$rows = [];
$snapshot = [];

$cohort = $conn->prepare("
    SELECT s.id, s.roll_no, s.name
    FROM student_admissions sa
    JOIN students s
      ON s.id = sa.student_id
     AND s.institution_id = sa.institution_id
    WHERE sa.institution_id = ?
      AND sa.legacy_source = 'addmition.dbf'
      AND sa.legacy_record_no BETWEEN 9309 AND 9333
    ORDER BY sa.legacy_record_no
");
$cohort->bind_param('i', $institutionId);
$cohort->execute();
$cohortResult = $cohort->get_result();
while ($student = $cohortResult->fetch_assoc()) {
    $rows[] = $student;
}
$cohort->close();

if (count($rows) !== 25) {
    fwrite(STDERR, "FATAL: Expected the verified 25-student delta cohort; found " . count($rows) . ".\n");
    exit(1);
}

$invoiceSelect = $conn->prepare("
    SELECT *
    FROM fee_invoices
    WHERE institution_id = ? AND student_id = ?
      AND title IN ('1st Year - Admission & Tuition', '1st Year - Fee Package', '1st Year - Outstanding Package Balance')
    ORDER BY id
");
$paymentSelect = $conn->prepare("
    SELECT * FROM fee_payments
    WHERE institution_id = ? AND invoice_id = ?
    ORDER BY id
");
$itemSelect = $conn->prepare("
    SELECT * FROM fee_invoice_items
    WHERE institution_id = ? AND invoice_id = ?
    ORDER BY id
");
$referenceSelect = $conn->prepare("
    SELECT
      (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND fee_invoice_id = ?) +
      (SELECT COUNT(*) FROM student_transfer_requests WHERE institution_id = ? AND invoice_id = ?) AS reference_count
");

foreach ($rows as &$student) {
    $studentId = (int)$student['id'];
    $invoiceSelect->bind_param('ii', $institutionId, $studentId);
    $invoiceSelect->execute();
    $invoices = $invoiceSelect->get_result()->fetch_all(MYSQLI_ASSOC);
    $primary = array_values(array_filter(
        $invoices,
        fn($row) => in_array($row['title'], ['1st Year - Admission & Tuition', '1st Year - Fee Package'], true)
    ));
    $balance = array_values(array_filter($invoices, fn($row) => $row['title'] === '1st Year - Outstanding Package Balance'));

    if (count($primary) !== 1 || count($balance) > 1) {
        throw new RuntimeException("Unexpected invoice shape for {$student['roll_no']}.");
    }

    $primary = $primary[0];
    $balance = $balance[0] ?? null;
    $paymentSelect->bind_param('ii', $institutionId, $primary['id']);
    $paymentSelect->execute();
    $payments = $paymentSelect->get_result()->fetch_all(MYSQLI_ASSOC);
    $captured = array_sum(array_map(
        fn($payment) => $payment['status'] === 'captured' ? (float)$payment['amount'] : 0.0,
        $payments
    ));

    $itemSelect->bind_param('ii', $institutionId, $primary['id']);
    $itemSelect->execute();
    $items = $itemSelect->get_result()->fetch_all(MYSQLI_ASSOC);
    if (count($items) !== 1) {
        throw new RuntimeException("Expected one invoice item for {$student['roll_no']}; found " . count($items) . '.');
    }

    if ($balance) {
        $paymentSelect->bind_param('ii', $institutionId, $balance['id']);
        $paymentSelect->execute();
        if ($paymentSelect->get_result()->num_rows > 0) {
            throw new RuntimeException("Balance invoice {$balance['id']} has payments and cannot be consolidated safely.");
        }
        $referenceSelect->bind_param('iiii', $institutionId, $balance['id'], $institutionId, $balance['id']);
        $referenceSelect->execute();
        if ((int)$referenceSelect->get_result()->fetch_assoc()['reference_count'] > 0) {
            throw new RuntimeException("Balance invoice {$balance['id']} has dependent records.");
        }
    }

    $total = round((float)$primary['total_amount'] + (float)($balance['total_amount'] ?? 0), 2);
    $paid = round($captured, 2);
    $status = $paid <= 0.0 ? 'unpaid' : ($paid + 0.01 >= $total ? 'paid' : 'partial');
    $student['primary'] = $primary;
    $student['balance'] = $balance;
    $student['items'] = $items;
    $student['payments'] = $payments;
    $student['new_total'] = $total;
    $student['new_paid'] = $paid;
    $student['new_status'] = $status;
    $student['already_repaired'] = $primary['title'] === '1st Year - Fee Package'
        && $balance === null
        && $primary['installment_no'] === null
        && $primary['installment_count'] === null;
    $snapshot[] = $student;
}
unset($student);

echo "FoxPro delta fee invoice repair\n";
echo "Mode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Verified cohort: " . count($rows) . " students\n\n";
printf("%-12s %-26s %12s %12s %12s %-8s\n", 'ROLL', 'STUDENT', 'INVOICE', 'PAID', 'BALANCE', 'STATUS');
foreach ($rows as $student) {
    printf(
        "%-12s %-26s %12.2f %12.2f %12.2f %-8s\n",
        $student['roll_no'],
        substr($student['name'], 0, 26),
        $student['new_total'],
        $student['new_paid'],
        max(0, $student['new_total'] - $student['new_paid']),
        $student['new_status']
    );
}

if (!$execute) {
    echo "\nDry-run complete; no data changed.\n";
    exit(0);
}

$backupDir = dirname(__DIR__) . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) {
    throw new RuntimeException('Could not create the backup directory.');
}
$snapshotPath = $backupDir . '/foxpro_delta_fee_repair_' . date('Ymd_His') . '.json';
if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
    throw new RuntimeException('Could not write the pre-repair snapshot.');
}

$invoiceUpdate = $conn->prepare("
    UPDATE fee_invoices
    SET title = '1st Year - Fee Package', due_date = ?, total_amount = ?, paid_amount = ?, status = ?,
        installment_group_id = NULL, installment_no = NULL, installment_count = NULL, consumer_number = ?
    WHERE institution_id = ? AND id = ?
");
$itemUpdate = $conn->prepare("
    UPDATE fee_invoice_items
    SET fee_head_code = 'FEE-Y1-PACKAGE', fee_head_title = '1st Year - Fee Package', amount = ?, paid_amount = ?
    WHERE institution_id = ? AND invoice_id = ?
");
$assignmentUpdate = $conn->prepare("
    UPDATE student_fee_plan_assignments
    SET billing_mode = 'one_time', installment_count = NULL
    WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND status = 'active'
");
$balanceDelete = $conn->prepare("DELETE FROM fee_invoices WHERE institution_id = ? AND id = ?");

$deletedBalances = 0;
$repairedStudents = 0;
$conn->begin_transaction();
try {
    foreach ($rows as $student) {
        if ($student['already_repaired']) {
            continue;
        }
        $primary = $student['primary'];
        $dueDate = $student['new_status'] === 'paid' ? $primary['due_date'] : '2026-11-15';
        $invoiceUpdate->bind_param(
            'sddssii',
            $dueDate,
            $student['new_total'],
            $student['new_paid'],
            $student['new_status'],
            $student['roll_no'],
            $institutionId,
            $primary['id']
        );
        if (!$invoiceUpdate->execute() || $invoiceUpdate->affected_rows !== 1) {
            throw new RuntimeException("Invoice update failed for {$student['roll_no']}.");
        }

        $itemUpdate->bind_param('ddii', $student['new_total'], $student['new_paid'], $institutionId, $primary['id']);
        if (!$itemUpdate->execute() || $itemUpdate->affected_rows !== 1) {
            throw new RuntimeException("Invoice item update failed for {$student['roll_no']}.");
        }

        $feePlanId = (int)$primary['fee_plan_id'];
        $studentId = (int)$student['id'];
        $assignmentUpdate->bind_param('iii', $institutionId, $studentId, $feePlanId);
        if (!$assignmentUpdate->execute()) {
            throw new RuntimeException("Fee assignment update failed for {$student['roll_no']}.");
        }

        if ($student['balance']) {
            $balanceId = (int)$student['balance']['id'];
            $balanceDelete->bind_param('ii', $institutionId, $balanceId);
            if (!$balanceDelete->execute() || $balanceDelete->affected_rows !== 1) {
                throw new RuntimeException("Synthetic balance removal failed for {$student['roll_no']}.");
            }
            $deletedBalances++;
        }
        $repairedStudents++;
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_DELTA_FEE_INVOICE_REPAIR', json_encode([
    'students_repaired' => $repairedStudents,
    'synthetic_balance_invoices_removed' => $deletedBalances,
    'snapshot' => basename($snapshotPath),
]));

echo "\nRepair committed: {$repairedStudents} invoices consolidated; {$deletedBalances} synthetic balance invoices removed.\n";
echo "Pre-repair snapshot: {$snapshotPath}\n";
