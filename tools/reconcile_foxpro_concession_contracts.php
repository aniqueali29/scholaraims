<?php
declare(strict_types=1);

/**
 * Reconciles only closed Year 2/3 concession contracts whose gross and net
 * amounts are uniquely proven by addmition.dbf + fee.dbf evidence.
 * Existing invoice net totals, payments, vouchers, statuses and dates remain
 * unchanged; the proven concession is restored to headers/items/snapshots.
 */

require_once __DIR__ . '/cli_only.php';

/** @return list<float> */
function foxproSplitMoneyByWeights(float $amount, array $weights): array {
    $amountCents = (int)round($amount * 100);
    $weights = array_map(static fn(mixed $value): float => max(0.0, (float)$value), array_values($weights));
    $totalWeight = array_sum($weights);
    if ($amountCents < 0 || !$weights || $totalWeight <= 0) {
        throw new InvalidArgumentException('A non-negative amount and positive weights are required.');
    }
    $cents = [];
    $remainders = [];
    $allocated = 0;
    foreach ($weights as $index => $weight) {
        $exact = ($amountCents * $weight) / $totalWeight;
        $part = (int)floor($exact);
        $cents[$index] = $part;
        $remainders[$index] = $exact - $part;
        $allocated += $part;
    }
    $order = array_keys($weights);
    usort($order, static fn(int $left, int $right): int =>
        ($remainders[$right] <=> $remainders[$left]) ?: ($left <=> $right)
    );
    for ($remaining = $amountCents - $allocated, $i = 0; $remaining > 0; $remaining--, $i++) {
        $cents[$order[$i % count($order)]]++;
    }
    ksort($cents);
    return array_map(static fn(int $value): float => $value / 100, $cents);
}

$earlyOptions = getopt('', ['self-test']);
if (isset($earlyOptions['self-test'])) {
    $parts = foxproSplitMoneyByWeights(10.01, [1, 1, 1]);
    if ($parts !== [3.34, 3.34, 3.33] || abs(array_sum($parts) - 10.01) > 0.0001) {
        throw new RuntimeException('Money allocation self-test failed.');
    }
    echo "FoxPro concession allocation self-test passed.\n";
    exit(0);
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$options = getopt('', [
    'institution-id:', 'session-id:', 'evidence-file:', 'evidence-sha256::',
    'expected-count::', 'expected-hash::', 'backup-file::', 'backup-sha256::',
    'execute',
]);
$institutionId = (int)($options['institution-id'] ?? 0);
$sessionId = (int)($options['session-id'] ?? 0);
$evidenceFile = (string)($options['evidence-file'] ?? '');
$execute = array_key_exists('execute', $options);
if ($institutionId <= 0 || $sessionId <= 0 || !is_file($evidenceFile)) {
    fwrite(STDERR, "Pass positive --institution-id/--session-id and a valid --evidence-file.\n");
    exit(2);
}
$evidenceFile = (string)realpath($evidenceFile);
$evidenceSha = hash_file('sha256', $evidenceFile);
$requiredEvidenceSha = strtolower(trim((string)($options['evidence-sha256'] ?? '')));
if ($requiredEvidenceSha !== '' && !hash_equals($evidenceSha, $requiredEvidenceSha)) {
    fwrite(STDERR, "Evidence CSV SHA-256 mismatch. Nothing was written.\n");
    exit(2);
}

$handle = fopen($evidenceFile, 'rb');
if ($handle === false) throw new RuntimeException('Could not open evidence CSV.');
$headers = fgetcsv($handle);
if (!$headers) throw new RuntimeException('Evidence CSV has no header.');
$requiredHeaders = [
    'student_id', 'session_id', 'roll_no', 'legacy_record_no', 'academic_year_no',
    'classification', 'decision', 'paid_slot_count', 'recurring_amount',
    'source_paid_total', 'imported_paid_total', 'schedule_proven', 'concession',
    'gross', 'discount', 'net', 'fee_record_no',
];
if (array_diff($requiredHeaders, $headers)) throw new RuntimeException('Evidence CSV is missing required proof fields.');
$rows = [];
while (($values = fgetcsv($handle)) !== false) {
    if (count($values) !== count($headers)) throw new RuntimeException('Evidence CSV contains a malformed row.');
    $row = array_combine($headers, $values);
    if ((int)$row['session_id'] !== $sessionId) continue;
    $gross = round((float)$row['gross'], 2);
    $discount = round((float)$row['discount'], 2);
    $net = round((float)$row['net'], 2);
    if (!in_array($row['classification'], ['verified_closed_installments', 'verified_closed_one_time'], true)
        || !in_array($row['decision'], ['installments', 'one_time'], true)
        || !in_array((int)$row['academic_year_no'], [2, 3], true)
        || (int)$row['paid_slot_count'] <= 0
        || (int)$row['schedule_proven'] !== 1
        || $gross <= 0 || $discount <= 0 || $net <= 0
        || abs($gross - $discount - $net) > 0.009
        || abs((float)$row['source_paid_total'] - $net) > 0.009
        || abs((float)$row['imported_paid_total'] - $net) > 0.009
        || !in_array($row['concession'], ['Quarter', 'Half', 'Full'], true)) {
        throw new RuntimeException('Evidence CSV contains a row that is not a closed, proven concession contract.');
    }
    $studentId = (int)$row['student_id'];
    if ($studentId <= 0 || isset($rows[$studentId])) throw new RuntimeException('Evidence CSV contains an invalid or duplicate student.');
    $rows[$studentId] = $row;
}
fclose($handle);
ksort($rows, SORT_NUMERIC);

if (!$rows) {
    echo "FoxPro concession-contract reconciliation\nMode: " . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
    echo "Eligible evidence rows: 0\nSafe candidates: 0\nAlready reconciled: 0\nManual review: 0\n";
    echo "Preview hash: " . hash('sha256', '[]') . "\nNo data changed.\n";
    exit(0);
}

$studentIds = array_keys($rows);
$idList = implode(',', array_map('intval', $studentIds));
$assignmentsByStudent = [];
$assignmentResult = $conn->query("SELECT a.*, fp.plan_type, fp.name AS plan_name
    FROM student_fee_plan_assignments a
    JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
    WHERE a.institution_id = {$institutionId} AND a.session_id = {$sessionId}
      AND a.student_id IN ({$idList}) AND a.status = 'active'
    ORDER BY a.student_id, a.id");
if (!$assignmentResult) throw new RuntimeException('Could not load assignments: ' . $conn->error);
foreach ($assignmentResult->fetch_all(MYSQLI_ASSOC) as $assignment) {
    $assignmentsByStudent[(int)$assignment['student_id']][] = $assignment;
}
$assignmentIds = [];
foreach ($assignmentsByStudent as $studentAssignments) {
    foreach ($studentAssignments as $assignment) $assignmentIds[] = (int)$assignment['id'];
}
$linkedAssignmentIds = [];
if ($assignmentIds) {
    $assignmentIdList = implode(',', array_unique($assignmentIds));
    $linkedResult = $conn->query("SELECT fee_assignment_id AS assignment_id FROM fee_invoices
        WHERE institution_id = {$institutionId} AND fee_assignment_id IN ({$assignmentIdList})
        UNION SELECT fee_assignment_id FROM fee_invoice_items
        WHERE institution_id = {$institutionId} AND fee_assignment_id IN ({$assignmentIdList})");
    if (!$linkedResult) throw new RuntimeException('Could not inspect assignment links: ' . $conn->error);
    foreach ($linkedResult->fetch_all(MYSQLI_ASSOC) as $linked) $linkedAssignmentIds[(int)$linked['assignment_id']] = true;
}

$invoicesByStudentYear = [];
$invoiceResult = $conn->query("SELECT i.id, i.student_id, i.academic_year_no, i.title,
        i.total_amount, i.discount_amount, i.discount_reason, i.paid_amount, i.status, i.due_date,
        COALESCE(pay.captured_total, 0) AS captured_total,
        SUM(ii.amount) AS item_gross, SUM(ii.discount_amount) AS item_discount,
        SUM(ii.amount - ii.discount_amount) AS item_net, SUM(ii.paid_amount) AS item_paid,
        COUNT(*) AS item_count, MIN(ii.id) AS target_item_id,
        SUM(ii.fee_assignment_id IS NOT NULL) AS linked_item_count,
        MIN(ii.fee_assignment_id) AS min_assignment_id,
        MAX(ii.fee_assignment_id) AS max_assignment_id,
        SUM(ii.category_type <> 'tuition_academic') AS non_tuition_count
    FROM fee_invoices i
    JOIN fee_invoice_items ii ON ii.institution_id = i.institution_id AND ii.invoice_id = i.id
    LEFT JOIN (
        SELECT invoice_id, SUM(amount) AS captured_total
        FROM fee_payments WHERE institution_id = {$institutionId} AND status = 'captured'
        GROUP BY invoice_id
    ) pay ON pay.invoice_id = i.id
    WHERE i.institution_id = {$institutionId} AND i.student_id IN ({$idList})
      AND i.academic_year_no IN (2,3) AND i.status NOT IN ('cancelled','exempted')
    GROUP BY i.id ORDER BY i.student_id, i.academic_year_no, i.due_date, i.id");
if (!$invoiceResult) throw new RuntimeException('Could not load invoices: ' . $conn->error);
foreach ($invoiceResult->fetch_all(MYSQLI_ASSOC) as $invoice) {
    $invoicesByStudentYear[(int)$invoice['student_id']][(int)$invoice['academic_year_no']][] = $invoice;
}

$candidates = [];
$reviews = [];
$alreadyReconciled = 0;
foreach ($rows as $studentId => $evidence) {
    $assignments = $assignmentsByStudent[$studentId] ?? [];
    $admission = array_values(array_filter($assignments, static fn(array $a): bool => $a['plan_type'] === 'admission'));
    $tuition = array_values(array_filter($assignments, static fn(array $a): bool => in_array($a['plan_type'], ['tuition', 'monthly', 'scholarship'], true)));
    $year = (int)$evidence['academic_year_no'];
    $gross = round((float)$evidence['gross'], 2);
    $discount = round((float)$evidence['discount'], 2);
    $net = round((float)$evidence['net'], 2);
    $invoices = $invoicesByStudentYear[$studentId][$year] ?? [];

    if (count($assignments) === 1 && !$admission && count($tuition) === 1) {
        $tuitionId = (int)$tuition[0]['id'];
        $invoiceNet = round(array_sum(array_column($invoices, 'total_amount')), 2);
        $headerDiscount = round(array_sum(array_column($invoices, 'discount_amount')), 2);
        $itemGross = round(array_sum(array_column($invoices, 'item_gross')), 2);
        $itemDiscount = round(array_sum(array_column($invoices, 'item_discount')), 2);
        $allLinked = $invoices && !array_filter($invoices, static fn(array $invoice): bool =>
            $invoice['status'] !== 'paid'
            || (int)$invoice['linked_item_count'] !== (int)$invoice['item_count']
            || (int)$invoice['min_assignment_id'] !== $tuitionId
            || (int)$invoice['max_assignment_id'] !== $tuitionId
        );
        if ((int)$tuition[0]['academic_year_no'] === $year
            && abs((float)$tuition[0]['contract_gross_amount'] - $gross) <= 0.009
            && abs((float)$tuition[0]['contract_discount_amount'] - $discount) <= 0.009
            && abs((float)$tuition[0]['contract_net_amount'] - $net) <= 0.009
            && $tuition[0]['next_installment_no'] === null && $tuition[0]['next_due_date'] === null
            && abs($invoiceNet - $net) <= 0.009 && abs($headerDiscount - $discount) <= 0.009
            && abs($itemGross - $gross) <= 0.009 && abs($itemDiscount - $discount) <= 0.009
            && $allLinked) {
            $alreadyReconciled++;
            continue;
        }
    }

    $reason = null;
    if (count($assignments) !== 2 || count($admission) !== 1 || count($tuition) !== 1) {
        $reason = 'Expected exactly one active admission and one active tuition assignment.';
    } elseif ($admission[0]['contract_net_amount'] !== null || $tuition[0]['contract_net_amount'] !== null) {
        $reason = 'An assignment already has a contract snapshot.';
    } elseif ((int)$admission[0]['admission_id'] <= 0 || (int)$admission[0]['admission_id'] !== (int)$tuition[0]['admission_id']) {
        $reason = 'Assignments are not bound to the same admission.';
    }
    if ($reason !== null) {
        $reviews[] = [$studentId, $evidence['roll_no'], $reason];
        continue;
    }

    $admissionId = (int)$admission[0]['id'];
    $tuitionId = (int)$tuition[0]['id'];
    if (isset($linkedAssignmentIds[$admissionId]) || isset($linkedAssignmentIds[$tuitionId])) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'An invoice is already linked to one of the assignments.'];
        continue;
    }
    if (!$invoices) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'No matching tuition-academic invoices were found.'];
        continue;
    }

    $paidInvoices = [];
    $retireInvoiceIds = [];
    $valid = true;
    foreach ($invoices as $invoice) {
        $amount = round((float)$invoice['total_amount'], 2);
        $paid = round((float)$invoice['paid_amount'], 2);
        $isPlaceholder = str_ends_with((string)$invoice['title'], 'Outstanding Package Balance')
            && in_array($invoice['status'], ['unpaid', 'overdue'], true)
            && abs($paid) <= 0.009 && abs((float)$invoice['captured_total']) <= 0.009
            && abs((float)$invoice['item_paid']) <= 0.009
            && (int)$invoice['linked_item_count'] === 0;
        if ($isPlaceholder) {
            $retireInvoiceIds[] = (int)$invoice['id'];
            continue;
        }
        if ($invoice['status'] !== 'paid'
            || abs($amount - $paid) > 0.009 || abs($paid - (float)$invoice['captured_total']) > 0.009
            || abs((float)$invoice['discount_amount'] - (float)$invoice['item_discount']) > 0.009
            || abs((float)$invoice['item_gross'] - (float)$invoice['item_discount'] - $amount) > 0.009
            || abs($amount - (float)$invoice['item_net']) > 0.009
            || abs($paid - (float)$invoice['item_paid']) > 0.009
            || (int)$invoice['linked_item_count'] !== 0 || (int)$invoice['non_tuition_count'] !== 0) {
            $valid = false;
            break;
        }
        $paidInvoices[] = $invoice;
    }
    $invoiceNet = round(array_sum(array_column($paidInvoices, 'total_amount')), 2);
    if (count($retireInvoiceIds) > 1 || !$valid || !$paidInvoices
        || abs($invoiceNet - $net) > 0.009
        || abs((float)$evidence['source_paid_total'] - $net) > 0.009
        || abs((float)$evidence['imported_paid_total'] - $net) > 0.009) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'Paid invoices do not exactly reconcile with the proven FoxPro concession contract.'];
        continue;
    }

    $discountParts = foxproSplitMoneyByWeights($discount, array_column($paidInvoices, 'total_amount'));
    $invoiceRows = [];
    foreach ($paidInvoices as $index => $invoice) {
        $invoiceRows[] = [
            'id' => (int)$invoice['id'],
            'target_item_id' => (int)$invoice['target_item_id'],
            'item_count' => (int)$invoice['item_count'],
            'net' => round((float)$invoice['total_amount'], 2),
            'paid' => round((float)$invoice['paid_amount'], 2),
            'existing_item_discount' => round((float)$invoice['item_discount'], 2),
            'target_item_amount' => null,
            'discount' => $discountParts[$index],
        ];
    }
    $targetIds = implode(',', array_column($invoiceRows, 'target_item_id'));
    $targetResult = $conn->query("SELECT id, amount, discount_amount FROM fee_invoice_items
        WHERE institution_id = {$institutionId} AND id IN ({$targetIds})");
    if (!$targetResult) throw new RuntimeException('Could not load target invoice items: ' . $conn->error);
    $targetAmounts = [];
    foreach ($targetResult->fetch_all(MYSQLI_ASSOC) as $target) {
        $targetAmounts[(int)$target['id']] = [
            'amount' => round((float)$target['amount'], 2),
            'discount' => round((float)$target['discount_amount'], 2),
        ];
    }
    foreach ($invoiceRows as &$invoiceRow) {
        if (!isset($targetAmounts[$invoiceRow['target_item_id']])) {
            $valid = false;
            break;
        }
        $target = $targetAmounts[$invoiceRow['target_item_id']];
        if (abs($target['discount'] - $invoiceRow['existing_item_discount']) > 0.009) {
            $valid = false;
            break;
        }
        $invoiceRow['target_item_amount'] = $target['amount'];
        $invoiceRow['target_item_discount'] = $target['discount'];
        $invoiceRow['target_item_net'] = round($target['amount'] - $target['discount'], 2);
    }
    unset($invoiceRow);
    if (!$valid) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'A target invoice line could not be proven.'];
        continue;
    }

    $candidates[] = [
        'student_id' => $studentId,
        'roll_no' => (string)$evidence['roll_no'],
        'legacy_record_no' => (int)$evidence['legacy_record_no'],
        'fee_record_no' => (int)$evidence['fee_record_no'],
        'academic_year_no' => $year,
        'decision' => (string)$evidence['decision'],
        'concession' => (string)$evidence['concession'],
        'gross' => $gross,
        'discount' => $discount,
        'net' => $net,
        'installment_count' => (int)$evidence['paid_slot_count'],
        'recurring_amount' => $evidence['recurring_amount'] === '' ? null : round((float)$evidence['recurring_amount'], 2),
        'first_amount' => $invoiceRows[0]['net'],
        'first_due_date' => (string)$paidInvoices[0]['due_date'],
        'admission_assignment_id' => $admissionId,
        'tuition_assignment_id' => $tuitionId,
        'invoices' => $invoiceRows,
        'retire_invoice_ids' => $retireInvoiceIds,
    ];
}

$fingerprint = array_map(static fn(array $candidate): array => [
    $candidate['student_id'], $candidate['legacy_record_no'], $candidate['fee_record_no'],
    $candidate['academic_year_no'], $candidate['decision'], $candidate['concession'],
    $candidate['gross'], $candidate['discount'], $candidate['net'],
    $candidate['admission_assignment_id'], $candidate['tuition_assignment_id'],
    $candidate['invoices'], $candidate['retire_invoice_ids'],
], $candidates);
$previewHash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
echo "FoxPro concession-contract reconciliation\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
echo "Evidence CSV SHA-256: {$evidenceSha}\n";
echo 'Eligible evidence rows: ' . count($rows) . "\n";
echo 'Safe candidates: ' . count($candidates) . "\n";
echo "Already reconciled: {$alreadyReconciled}\n";
echo 'Manual review: ' . count($reviews) . "\n";
echo 'Gross total: Rs. ' . number_format(array_sum(array_column($candidates, 'gross')), 2) . "\n";
echo 'Discount total: Rs. ' . number_format(array_sum(array_column($candidates, 'discount')), 2) . "\n";
echo 'Net/captured total: Rs. ' . number_format(array_sum(array_column($candidates, 'net')), 2) . "\n";
echo "Preview hash: {$previewHash}\n";
foreach (array_slice($reviews, 0, 20) as $review) echo "  REVIEW {$review[1]} | {$review[2]}\n";
if (!$execute) {
    echo "Dry run complete; no data changed.\n";
    exit(0);
}

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
$backupFile = (string)($options['backup-file'] ?? '');
$backupHash = strtolower(trim((string)($options['backup-sha256'] ?? '')));
if ($requiredEvidenceSha === '' || !hash_equals($evidenceSha, $requiredEvidenceSha)) {
    fwrite(STDERR, "Exact evidence SHA-256 is required for execution. Nothing was written.\n");
    exit(1);
}
if ($expectedCount !== count($candidates) || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)
    || !hash_equals($previewHash, $expectedHash)) {
    fwrite(STDERR, "Preview count/hash mismatch. Nothing was written.\n");
    exit(1);
}
if (!is_file($backupFile) || filesize($backupFile) < 1024 * 1024
    || !preg_match('/^[a-f0-9]{64}$/', $backupHash)
    || !hash_equals($backupHash, hash_file('sha256', $backupFile))) {
    fwrite(STDERR, "Verified SQL backup file/hash required. Nothing was written.\n");
    exit(1);
}

$replaceAdmission = $conn->prepare("UPDATE student_fee_plan_assignments
    SET status = 'replaced', arrangement_notes = ?
    WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active'
      AND contract_net_amount IS NULL");
$snapshotTuition = $conn->prepare("UPDATE student_fee_plan_assignments
    SET financial_purpose = 'tuition', billing_mode = ?, installment_count = ?,
        first_installment_amount = ?, recurring_amount = ?, interval_months = 1,
        academic_year_no = ?, start_date = ?, first_due_date = ?, promise_due_date = NULL,
        arrangement_notes = ?, discount_policy_id = NULL, discount_policy_snapshot = ?,
        contract_gross_amount = ?, contract_discount_amount = ?, contract_net_amount = ?,
        next_installment_no = NULL, next_due_date = NULL
    WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active'
      AND contract_net_amount IS NULL");
$updateHeader = $conn->prepare("UPDATE fee_invoices
    SET discount_amount = ?, discount_reason = ?
    WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'paid'
      AND ABS(total_amount - ?) < 0.009 AND ABS(paid_amount - ?) < 0.009
      AND ABS(discount_amount - ?) < 0.009");
$updateTargetItem = $conn->prepare("UPDATE fee_invoice_items
    SET amount = ?, discount_amount = ?, fee_assignment_id = ?
    WHERE id = ? AND institution_id = ? AND invoice_id = ?
      AND fee_assignment_id IS NULL AND ABS(amount - ?) < 0.009 AND ABS(discount_amount - ?) < 0.009
      AND category_type = 'tuition_academic'");
$linkOtherItems = $conn->prepare("UPDATE fee_invoice_items SET fee_assignment_id = ?
    WHERE institution_id = ? AND invoice_id = ? AND id <> ?
      AND fee_assignment_id IS NULL AND category_type = 'tuition_academic'");
$retireInvoice = $conn->prepare("UPDATE fee_invoices SET status = 'cancelled'
    WHERE id = ? AND institution_id = ? AND paid_amount = 0 AND status IN ('unpaid','overdue')
      AND NOT EXISTS (SELECT 1 FROM fee_payments p
                      WHERE p.institution_id = fee_invoices.institution_id
                        AND p.invoice_id = fee_invoices.id AND p.status = 'captured')");
if (!$replaceAdmission || !$snapshotTuition || !$updateHeader || !$updateTargetItem || !$linkOtherItems || !$retireInvoice) {
    throw new RuntimeException('Could not prepare concession reconciliation writes.');
}

$conn->begin_transaction();
try {
    foreach ($candidates as $candidate) {
        $studentId = $candidate['student_id'];
        $admissionId = $candidate['admission_assignment_id'];
        $tuitionId = $candidate['tuition_assignment_id'];
        $replacedNote = "Replaced: FoxPro proves this session is academic year {$candidate['academic_year_no']}; no new admission obligation applies.";
        $replaceAdmission->bind_param('siii', $replacedNote, $admissionId, $institutionId, $studentId);
        $replaceAdmission->execute();
        if ($replaceAdmission->affected_rows !== 1) throw new RuntimeException("Admission assignment {$admissionId} changed after preview.");

        $policy = json_encode([
            'source' => 'legacy_foxpro_fee_catalogue',
            'reason' => "FoxPro {$candidate['concession']} concession",
            'concession' => $candidate['concession'],
            'legacy_admission_record_no' => $candidate['legacy_record_no'],
            'legacy_fee_record_no' => $candidate['fee_record_no'],
            'gross_amount' => $candidate['gross'],
            'discount_amount' => $candidate['discount'],
            'net_amount' => $candidate['net'],
            'evidence_sha256' => $evidenceSha,
        ], JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if ($policy === false) throw new RuntimeException('Could not encode the immutable concession snapshot.');
        $mode = $candidate['decision'];
        $count = $candidate['installment_count'];
        $first = $candidate['first_amount'];
        $recurring = $candidate['recurring_amount'];
        $year = $candidate['academic_year_no'];
        $firstDue = $candidate['first_due_date'];
        $notes = 'Closed historical concession contract reconciled from identity-matched FoxPro fee catalogue, annual/installment evidence, and captured ScholarAIMS payments.';
        $gross = $candidate['gross'];
        $discount = $candidate['discount'];
        $net = $candidate['net'];
        $snapshotTuition->bind_param(
            'siddissssdddiii',
            $mode, $count, $first, $recurring, $year, $firstDue, $firstDue,
            $notes, $policy, $gross, $discount, $net, $tuitionId, $institutionId, $studentId
        );
        $snapshotTuition->execute();
        if ($snapshotTuition->affected_rows !== 1) throw new RuntimeException("Tuition assignment {$tuitionId} changed after preview.");

        $discountReason = "FoxPro {$candidate['concession']} concession";
        foreach ($candidate['invoices'] as $invoice) {
            $invoiceId = $invoice['id'];
            $invoiceDiscount = $invoice['discount'];
            $invoiceNet = $invoice['net'];
            $invoicePaid = $invoice['paid'];
            $oldInvoiceDiscount = $invoice['target_item_discount'];
            $updateHeader->bind_param('dsiiiddd', $invoiceDiscount, $discountReason, $invoiceId, $institutionId, $studentId, $invoiceNet, $invoicePaid, $oldInvoiceDiscount);
            $updateHeader->execute();
            if ($updateHeader->affected_rows !== 1) throw new RuntimeException("Invoice {$invoiceId} changed after preview.");

            $targetItemId = $invoice['target_item_id'];
            $oldTargetAmount = $invoice['target_item_amount'];
            $oldTargetDiscount = $invoice['target_item_discount'];
            $newTargetAmount = round($invoice['target_item_net'] + $invoiceDiscount, 2);
            $updateTargetItem->bind_param('ddiiiidd', $newTargetAmount, $invoiceDiscount, $tuitionId, $targetItemId, $institutionId, $invoiceId, $oldTargetAmount, $oldTargetDiscount);
            $updateTargetItem->execute();
            if ($updateTargetItem->affected_rows !== 1) throw new RuntimeException("Invoice item {$targetItemId} changed after preview.");

            $linkOtherItems->bind_param('iiii', $tuitionId, $institutionId, $invoiceId, $targetItemId);
            $linkOtherItems->execute();
            if ($linkOtherItems->affected_rows !== $invoice['item_count'] - 1) {
                throw new RuntimeException("Invoice {$invoiceId} has an unexpected line-item shape.");
            }
        }
        foreach ($candidate['retire_invoice_ids'] as $invoiceId) {
            $retireInvoice->bind_param('ii', $invoiceId, $institutionId);
            $retireInvoice->execute();
            if ($retireInvoice->affected_rows !== 1) throw new RuntimeException("Placeholder invoice {$invoiceId} is no longer safe to retire.");
        }
    }
    if (!logAdminAction(
        $conn, $institutionId, 'system-cli', 'FOXPRO_CONCESSION_FEE_CONTRACT_RECONCILIATION',
        'Reconciled ' . count($candidates) . " closed historical concession contracts for session {$sessionId}; evidence {$evidenceSha}; preview {$previewHash}"
    )) throw new RuntimeException('Audit event could not be written.');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Reconciliation failed: {$e->getMessage()}\n");
    exit(1);
}

echo "Reconciliation committed. Invoice net totals, payments, vouchers, statuses, and dates were unchanged.\n";
