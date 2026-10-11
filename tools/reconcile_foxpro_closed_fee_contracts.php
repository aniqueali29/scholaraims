<?php
declare(strict_types=1);

/**
 * Reconciles only closed, no-concession Year 2/3 contracts proven by the
 * read-only FoxPro evidence audit. Historical invoices and payments are not
 * rewritten; their existing line items are linked to the contract snapshot.
 */

require_once __DIR__ . '/cli_only.php';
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
$rows = [];
while (($values = fgetcsv($handle)) !== false) {
    if (count($values) !== count($headers)) throw new RuntimeException('Evidence CSV contains a malformed row.');
    $row = array_combine($headers, $values);
    if ((int)$row['session_id'] !== $sessionId) continue;
    if (!in_array($row['classification'], ['verified_closed_installments', 'verified_closed_one_time'], true)
        || strcasecmp(trim((string)$row['source_concession']), 'None') !== 0
        || abs((float)$row['refund_total']) > 0.009
        || abs((float)$row['outstanding_amount']) > 0.009
        || (int)$row['schedule_proven'] !== 1
        || !in_array((int)$row['academic_year_no'], [2, 3], true)) {
        continue;
    }
    $studentId = (int)$row['student_id'];
    if ($studentId <= 0 || isset($rows[$studentId])) throw new RuntimeException('Evidence CSV contains an invalid or duplicate student.');
    $rows[$studentId] = $row;
}
fclose($handle);
ksort($rows, SORT_NUMERIC);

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
    if (!$linkedResult) throw new RuntimeException('Could not inspect existing assignment links: ' . $conn->error);
    foreach ($linkedResult->fetch_all(MYSQLI_ASSOC) as $linked) {
        $linkedAssignmentIds[(int)$linked['assignment_id']] = true;
    }
}

$invoicesByStudentYear = [];
$invoiceResult = $conn->query("SELECT i.id, i.student_id, i.academic_year_no, i.title,
        i.total_amount, i.discount_amount, i.paid_amount, i.status, i.due_date,
        COALESCE(pay.captured_total, 0) AS captured_total,
        SUM(ii.amount - ii.discount_amount) AS item_net,
        SUM(ii.paid_amount) AS item_paid,
        COUNT(*) AS item_count,
        SUM(ii.fee_assignment_id IS NOT NULL) AS linked_item_count,
        MIN(ii.fee_assignment_id) AS min_assignment_id,
        MAX(ii.fee_assignment_id) AS max_assignment_id,
        SUM(ii.category_type <> 'tuition_academic') AS non_tuition_count
    FROM fee_invoices i
    JOIN fee_invoice_items ii ON ii.institution_id = i.institution_id AND ii.invoice_id = i.id
    LEFT JOIN (
        SELECT invoice_id, SUM(amount) AS captured_total
        FROM fee_payments
        WHERE institution_id = {$institutionId} AND status = 'captured'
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
    $contract = round((float)$evidence['contract_amount'], 2);
    if (count($assignments) === 1 && !$admission && count($tuition) === 1) {
        $tuitionId = (int)$tuition[0]['id'];
        $closedInvoices = $invoicesByStudentYear[$studentId][$year] ?? [];
        $linkedTotal = round(array_sum(array_map(static fn(array $i): float => (float)$i['total_amount'], $closedInvoices)), 2);
        $allLinked = $closedInvoices && !array_filter($closedInvoices, static fn(array $i): bool =>
            $i['status'] !== 'paid'
            || (int)$i['linked_item_count'] !== (int)$i['item_count']
            || (int)$i['min_assignment_id'] !== $tuitionId
            || (int)$i['max_assignment_id'] !== $tuitionId
        );
        if ((int)$tuition[0]['academic_year_no'] === $year
            && abs((float)$tuition[0]['contract_gross_amount'] - $contract) <= 0.009
            && abs((float)$tuition[0]['contract_discount_amount']) <= 0.009
            && abs((float)$tuition[0]['contract_net_amount'] - $contract) <= 0.009
            && $tuition[0]['next_installment_no'] === null
            && $tuition[0]['next_due_date'] === null
            && abs($linkedTotal - $contract) <= 0.009 && $allLinked) {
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
        $reviews[] = [$studentId, $evidence['roll_no'], 'An existing invoice is already linked to one of the assignments.'];
        continue;
    }
    $invoices = $invoicesByStudentYear[$studentId][$year] ?? [];
    if (!$invoices) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'No matching tuition-academic invoice lines were found.'];
        continue;
    }
    $invoiceTotal = 0.0;
    $valid = true;
    $retireInvoiceIds = [];
    $paidInvoices = [];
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
        $invoiceTotal += $amount;
        if ($invoice['status'] !== 'paid' || abs((float)$invoice['discount_amount']) > 0.009
            || abs($amount - $paid) > 0.009 || abs($paid - (float)$invoice['captured_total']) > 0.009
            || abs($amount - (float)$invoice['item_net']) > 0.009
            || abs($paid - (float)$invoice['item_paid']) > 0.009
            || (int)$invoice['linked_item_count'] !== 0
            || (int)$invoice['non_tuition_count'] !== 0) {
            $valid = false;
            break;
        }
        $paidInvoices[] = $invoice;
    }
    if (count($retireInvoiceIds) > 1) $valid = false;
    if (!$valid || abs(round($invoiceTotal, 2) - $contract) > 0.009
        || abs((float)$evidence['source_paid_total'] - $contract) > 0.009
        || abs((float)$evidence['imported_paid_total'] - $contract) > 0.009) {
        $reviews[] = [$studentId, $evidence['roll_no'], 'Paid invoice lines do not exactly reconcile with the FoxPro contract.'];
        continue;
    }

    $candidates[] = [
        'student_id' => $studentId,
        'roll_no' => (string)$evidence['roll_no'],
        'academic_year_no' => $year,
        'decision' => (string)$evidence['proposed_decision'],
        'contract_amount' => $contract,
        'installment_count' => (int)$evidence['paid_slot_count'],
        'first_amount' => round((float)$paidInvoices[0]['total_amount'], 2),
        'recurring_amount' => $evidence['recurring_amount'] === '' ? null : round((float)$evidence['recurring_amount'], 2),
        'first_due_date' => (string)$paidInvoices[0]['due_date'],
        'admission_assignment_id' => $admissionId,
        'tuition_assignment_id' => $tuitionId,
        'invoice_ids' => array_map(static fn(array $i): int => (int)$i['id'], $paidInvoices),
        'retire_invoice_ids' => $retireInvoiceIds,
    ];
}

$fingerprint = array_map(static fn(array $c): array => [
    $c['student_id'], $c['academic_year_no'], $c['decision'], $c['contract_amount'],
    $c['admission_assignment_id'], $c['tuition_assignment_id'], $c['invoice_ids'], $c['retire_invoice_ids'],
], $candidates);
$previewHash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
echo "FoxPro closed-contract reconciliation\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
echo "Evidence CSV SHA-256: {$evidenceSha}\n";
echo 'Eligible evidence rows: ' . count($rows) . "\n";
echo 'Safe candidates: ' . count($candidates) . "\n";
echo "Already reconciled: {$alreadyReconciled}\n";
echo 'Manual review: ' . count($reviews) . "\n";
echo 'Contract total: Rs. ' . number_format(array_sum(array_column($candidates, 'contract_amount')), 2) . "\n";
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
        arrangement_notes = ?, discount_policy_id = NULL, discount_policy_snapshot = NULL,
        contract_gross_amount = ?, contract_discount_amount = 0,
        contract_net_amount = ?, next_installment_no = NULL, next_due_date = NULL
    WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'active'
      AND contract_net_amount IS NULL");
$linkItems = $conn->prepare("UPDATE fee_invoice_items
    SET fee_assignment_id = ?
    WHERE institution_id = ? AND invoice_id = ? AND fee_assignment_id IS NULL
      AND category_type = 'tuition_academic'");
$retireInvoice = $conn->prepare("UPDATE fee_invoices SET status = 'cancelled'
    WHERE id = ? AND institution_id = ? AND paid_amount = 0 AND status IN ('unpaid','overdue')
      AND NOT EXISTS (SELECT 1 FROM fee_payments p
                      WHERE p.institution_id = fee_invoices.institution_id
                        AND p.invoice_id = fee_invoices.id AND p.status = 'captured')");
if (!$replaceAdmission || !$snapshotTuition || !$linkItems || !$retireInvoice) throw new RuntimeException('Could not prepare reconciliation writes.');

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

        $mode = $candidate['decision'];
        $count = $candidate['installment_count'];
        $first = $candidate['first_amount'];
        $recurring = $candidate['recurring_amount'];
        $year = $candidate['academic_year_no'];
        $firstDue = $candidate['first_due_date'];
        $notes = 'Closed historical contract reconciled from identity-matched FoxPro annual/installment evidence and captured ScholarAIMS payments.';
        $gross = $candidate['contract_amount'];
        $net = $candidate['contract_amount'];
        $snapshotTuition->bind_param(
            'siddisssddiii',
            $mode, $count, $first, $recurring, $year, $firstDue, $firstDue,
            $notes, $gross, $net, $tuitionId, $institutionId, $studentId
        );
        $snapshotTuition->execute();
        if ($snapshotTuition->affected_rows !== 1) throw new RuntimeException("Tuition assignment {$tuitionId} changed after preview.");

        foreach ($candidate['invoice_ids'] as $invoiceId) {
            $linkItems->bind_param('iii', $tuitionId, $institutionId, $invoiceId);
            $linkItems->execute();
            if ($linkItems->affected_rows < 1) throw new RuntimeException("Invoice {$invoiceId} lines changed after preview.");
        }
        foreach ($candidate['retire_invoice_ids'] as $invoiceId) {
            $retireInvoice->bind_param('ii', $invoiceId, $institutionId);
            $retireInvoice->execute();
            if ($retireInvoice->affected_rows !== 1) throw new RuntimeException("Placeholder invoice {$invoiceId} is no longer safe to retire.");
        }
    }
    if (!logAdminAction(
        $conn, $institutionId, 'system-cli', 'FOXPRO_CLOSED_FEE_CONTRACT_RECONCILIATION',
        'Reconciled ' . count($candidates) . " closed historical fee contracts for session {$sessionId}; evidence {$evidenceSha}; preview {$previewHash}"
    )) throw new RuntimeException('Audit event could not be written.');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Reconciliation failed: {$e->getMessage()}\n");
    exit(1);
}

echo "Reconciliation committed. Historical invoices, payments, vouchers, amounts, statuses, and dates were not rewritten.\n";
