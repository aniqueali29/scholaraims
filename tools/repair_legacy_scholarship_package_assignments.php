<?php

/**
 * Migrates the four verified 2026 Half-Freeship imports from the retired
 * scholarship-as-package model to regular tuition + a separate concession.
 * Financial amounts, discounts, payments, dates, and billing modes are not changed.
 *
 * Usage:
 *   php tools/repair_legacy_scholarship_package_assignments.php --dry-run
 *   php tools/repair_legacy_scholarship_package_assignments.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$execute = in_array('--execute', $argv, true);
$institutionId = 1;
$legacyPlanId = 4;
$tuitionPlanId = 2;
$targetRolls = ['26-SWT-47', '26-ET-66', '26-CT-22', '26-SWT-54'];

$placeholders = implode(',', array_fill(0, count($targetRolls), '?'));
$stmt = $conn->prepare("
    SELECT s.id, s.roll_no, s.name, s.fee_plan_id AS student_plan_id,
           sa.id AS admission_id, sa.concession_type,
           a.id AS assignment_id, a.fee_plan_id AS assignment_plan_id,
           a.billing_mode, a.installment_count, a.academic_year_no, a.status AS assignment_status,
           i.id AS invoice_id, i.fee_plan_id AS invoice_plan_id, i.total_amount,
           i.discount_amount, i.discount_reason, i.paid_amount, i.status AS invoice_status
    FROM students s
    JOIN student_admissions sa
      ON sa.institution_id = s.institution_id
     AND sa.student_id = s.id
     AND sa.status = 'active'
    JOIN student_fee_plan_assignments a
      ON a.institution_id = s.institution_id
     AND a.student_id = s.id
     AND a.fee_plan_id = ?
     AND a.status = 'active'
    JOIN fee_invoices i
      ON i.institution_id = s.institution_id
     AND i.student_id = s.id
     AND i.fee_plan_id = ?
     AND i.status NOT IN ('cancelled', 'exempted')
    WHERE s.institution_id = ?
      AND s.roll_no IN ({$placeholders})
    ORDER BY s.roll_no
");
$types = 'iii' . str_repeat('s', count($targetRolls));
$params = [$legacyPlanId, $legacyPlanId, $institutionId, ...$targetRolls];
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (count($rows) !== count($targetRolls)) {
    throw new RuntimeException('Expected exactly four legacy Half-Freeship records; found ' . count($rows) . '.');
}
if (array_column($rows, 'roll_no') !== ['26-CT-22', '26-ET-66', '26-SWT-47', '26-SWT-54']) {
    throw new RuntimeException('Target roll-number set changed after review.');
}
foreach ($rows as $row) {
    if ($row['concession_type'] !== 'Half'
        || (int)$row['student_plan_id'] !== $legacyPlanId
        || (int)$row['assignment_plan_id'] !== $legacyPlanId
        || $row['billing_mode'] !== 'one_time'
        || $row['installment_count'] !== null
        || (int)$row['academic_year_no'] !== 1
        || (float)$row['total_amount'] !== 40000.0
        || (float)$row['discount_amount'] !== 20000.0
    ) {
        throw new RuntimeException("Financial/package shape changed for {$row['roll_no']}.");
    }
}

echo "Legacy scholarship-package migration\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
foreach ($rows as $row) {
    echo "{$row['roll_no']} — plan 4 -> plan 2; Half concession and Rs. {$row['total_amount']} invoice unchanged\n";
}

if (!$execute) {
    echo "Dry-run complete; no data changed.\n";
    exit(0);
}

$backupDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true)) {
    throw new RuntimeException('Could not create backup directory.');
}
$snapshotPath = $backupDir . '/legacy_scholarship_package_assignments_' . date('Ymd_His') . '.json';
$json = json_encode([
    'created_at' => date(DATE_ATOM),
    'reason' => 'Move legacy scholarship package references to regular tuition while preserving concession and ledger values.',
    'from_plan_id' => $legacyPlanId,
    'to_plan_id' => $tuitionPlanId,
    'rows' => $rows,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($json === false || file_put_contents($snapshotPath, $json) === false) {
    throw new RuntimeException('Could not write targeted backup.');
}

$updateStudent = $conn->prepare('UPDATE students SET fee_plan_id = ? WHERE institution_id = ? AND id = ? AND fee_plan_id = ?');
$updateAssignment = $conn->prepare("UPDATE student_fee_plan_assignments SET fee_plan_id = ? WHERE institution_id = ? AND id = ? AND student_id = ? AND fee_plan_id = ? AND status = 'active'");
$updateInvoice = $conn->prepare("UPDATE fee_invoices SET fee_plan_id = ? WHERE institution_id = ? AND id = ? AND student_id = ? AND fee_plan_id = ? AND status NOT IN ('cancelled', 'exempted')");

$conn->begin_transaction();
try {
    foreach ($rows as $row) {
        $studentId = (int)$row['id'];
        $assignmentId = (int)$row['assignment_id'];
        $invoiceId = (int)$row['invoice_id'];

        $updateStudent->bind_param('iiii', $tuitionPlanId, $institutionId, $studentId, $legacyPlanId);
        $updateStudent->execute();
        if ($updateStudent->affected_rows !== 1) {
            throw new RuntimeException("Student package changed during repair for {$row['roll_no']}.");
        }

        $updateAssignment->bind_param('iiiii', $tuitionPlanId, $institutionId, $assignmentId, $studentId, $legacyPlanId);
        $updateAssignment->execute();
        if ($updateAssignment->affected_rows !== 1) {
            throw new RuntimeException("Assignment changed during repair for {$row['roll_no']}.");
        }

        $updateInvoice->bind_param('iiiii', $tuitionPlanId, $institutionId, $invoiceId, $studentId, $legacyPlanId);
        $updateInvoice->execute();
        if ($updateInvoice->affected_rows !== 1) {
            throw new RuntimeException("Invoice reference changed during repair for {$row['roll_no']}.");
        }
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
} finally {
    $updateStudent->close();
    $updateAssignment->close();
    $updateInvoice->close();
}

$snapshotHash = hash_file('sha256', $snapshotPath);
logAdminAction($conn, $institutionId, 'system-cli', 'LEGACY_SCHOLARSHIP_PACKAGE_MIGRATION', json_encode([
    'roll_numbers' => array_column($rows, 'roll_no'),
    'student_ids' => array_map('intval', array_column($rows, 'id')),
    'invoice_ids' => array_map('intval', array_column($rows, 'invoice_id')),
    'from_plan_id' => $legacyPlanId,
    'to_plan_id' => $tuitionPlanId,
    'financial_values_changed' => false,
    'snapshot_file' => basename($snapshotPath),
    'snapshot_sha256' => $snapshotHash,
]));

echo "Migration committed. No financial value or payment was changed.\n";
echo "Snapshot: {$snapshotPath}\n";
echo "Snapshot SHA-256: {$snapshotHash}\n";
