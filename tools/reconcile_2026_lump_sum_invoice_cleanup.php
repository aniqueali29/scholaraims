<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/audit_helpers.php';

$options = getopt('', ['institution-id:', 'session-id:', 'expected-count::', 'expected-hash::', 'backup-file::', 'execute']);
$institutionId = (int)($options['institution-id'] ?? 0);
$sessionId = (int)($options['session-id'] ?? 0);
$execute = isset($options['execute']);
if ($institutionId <= 0 || $sessionId <= 0) {
    fwrite(STDERR, "Positive --institution-id and --session-id are required.\n");
    exit(2);
}

$sessionStmt = $conn->prepare('SELECT session_name FROM academic_sessions WHERE institution_id = ? AND id = ?');
$sessionStmt->bind_param('ii', $institutionId, $sessionId);
$sessionStmt->execute();
$sessionName = (string)($sessionStmt->get_result()->fetch_assoc()['session_name'] ?? '');
$sessionStmt->close();
if (!preg_match('/2026\D+2027/', $sessionName)) {
    fwrite(STDERR, "This cleanup is limited to session 2026-2027.\n");
    exit(2);
}

function moneyMatches(mixed $left, mixed $right): bool {
    return abs((float)$left - (float)$right) <= 0.009;
}

function loadCandidates(mysqli $conn, int $institutionId, int $sessionId): array {
    $stmt = $conn->prepare(
        "SELECT i.*, s.roll_no, s.name AS student_name,
                COALESCE(SUM(CASE WHEN p.status = 'captured' THEN p.amount ELSE 0 END), 0) AS captured_total,
                MIN(CASE WHEN p.status = 'captured' THEN p.payment_date END) AS first_payment_date
         FROM fee_invoices i
         JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
         LEFT JOIN fee_payments p ON p.invoice_id = i.id AND p.institution_id = i.institution_id
         WHERE i.institution_id = ? AND i.session_id = ? AND s.status = 'active'
           AND i.fee_assignment_id IS NULL
           AND i.title IN ('1st Year - Fee Package', '1st Year - Admission & Tuition')
           AND i.status IN ('partial', 'overdue', 'unpaid')
           AND i.total_amount - i.paid_amount > 0.009
         GROUP BY i.id
         ORDER BY s.roll_no, i.id"
    );
    $stmt->bind_param('ii', $institutionId, $sessionId);
    $stmt->execute();
    $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $assignmentStmt = $conn->prepare(
        "SELECT a.*, fp.name AS plan_name,
                (SELECT pi.id FROM fee_plan_items pi WHERE pi.plan_id = fp.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS plan_item_id,
                (SELECT fh.id FROM fee_plan_items pi JOIN fee_heads fh ON fh.id = pi.fee_head_id AND fh.institution_id = fp.institution_id WHERE pi.plan_id = fp.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS fee_head_id,
                (SELECT fh.head_code FROM fee_plan_items pi JOIN fee_heads fh ON fh.id = pi.fee_head_id AND fh.institution_id = fp.institution_id WHERE pi.plan_id = fp.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS fee_head_code,
                (SELECT fh.title FROM fee_plan_items pi JOIN fee_heads fh ON fh.id = pi.fee_head_id AND fh.institution_id = fp.institution_id WHERE pi.plan_id = fp.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS fee_head_title
         FROM student_fee_plan_assignments a
         JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
         WHERE a.institution_id = ? AND a.session_id = ? AND a.student_id = ?
           AND a.status = 'active' AND a.financial_purpose IN ('admission', 'tuition')
         ORDER BY a.financial_purpose, a.id"
    );
    $itemStmt = $conn->prepare('SELECT * FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? ORDER BY sort_order, id');
    $otherInvoiceStmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM fee_invoices
         WHERE institution_id = ? AND session_id = ? AND student_id = ? AND id <> ?
           AND status NOT IN ('cancelled', 'exempted')
           AND title IN ('1st Year - Fee Package', '1st Year - Admission & Tuition')"
    );
    $candidates = [];
    $review = [];
    foreach ($invoices as $invoice) {
        $identity = ['invoice_id' => (int)$invoice['id'], 'student_id' => (int)$invoice['student_id'], 'roll_no' => (string)$invoice['roll_no'], 'student_name' => (string)$invoice['student_name']];
        $reject = static function(string $reason) use (&$review, $identity): void { $review[] = $identity + ['reason' => $reason]; };
        if (!moneyMatches($invoice['captured_total'], $invoice['paid_amount'])) { $reject('Captured payments do not match the invoice paid amount.'); continue; }
        if (empty($invoice['first_payment_date'])) { $reject('A captured payment date is required.'); continue; }

        $studentId = (int)$invoice['student_id'];
        $assignmentStmt->bind_param('iii', $institutionId, $sessionId, $studentId);
        $assignmentStmt->execute();
        $assignments = $assignmentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $byPurpose = [];
        foreach ($assignments as $assignment) $byPurpose[(string)$assignment['financial_purpose']][] = $assignment;
        if (count($byPurpose['admission'] ?? []) !== 1 || count($byPurpose['tuition'] ?? []) !== 1) { $reject('Expected one active admission and one active tuition assignment.'); continue; }
        $admission = $byPurpose['admission'][0];
        $tuition = $byPurpose['tuition'][0];
        if (!in_array((string)$tuition['billing_mode'], ['annual', 'one_time'], true)) { $reject('Tuition is not an annual/pay-at-once arrangement.'); continue; }
        $contractNet = round((float)$admission['contract_net_amount'] + (float)$tuition['contract_net_amount'], 2);
        if (!moneyMatches($contractNet, $invoice['total_amount'])) { $reject('Assignment contract total does not match the invoice.'); continue; }

        $invoiceId = (int)$invoice['id'];
        $otherInvoiceStmt->bind_param('iiii', $institutionId, $sessionId, $studentId, $invoiceId);
        $otherInvoiceStmt->execute();
        if ((int)$otherInvoiceStmt->get_result()->fetch_assoc()['c'] !== 0) { $reject('Multiple active package invoices require manual review.'); continue; }
        $itemStmt->bind_param('ii', $institutionId, $invoiceId);
        $itemStmt->execute();
        $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemNet = round(array_sum(array_map(static fn(array $item): float => (float)$item['amount'] - (float)$item['discount_amount'], $items)), 2);
        $itemPaid = round(array_sum(array_column($items, 'paid_amount')), 2);
        if (!moneyMatches($itemNet, $invoice['total_amount']) || !moneyMatches($itemPaid, $invoice['paid_amount'])) { $reject('Invoice items do not reconcile with the header.'); continue; }

        $newItems = [];
        if (count($items) === 2) {
            $mapped = [];
            foreach ($items as $item) $mapped[(int)$item['fee_assignment_id']] = $item;
            $admissionItem = $mapped[(int)$admission['id']] ?? null;
            $tuitionItem = $mapped[(int)$tuition['id']] ?? null;
            if (!$admissionItem || !$tuitionItem) { $reject('Package lines are not linked to the expected assignments.'); continue; }
            if (!moneyMatches($admissionItem['paid_amount'], $admission['contract_net_amount'])) { $reject('Admission is not fully paid and must remain visible.'); continue; }
            if ((float)$tuitionItem['paid_amount'] <= 0.009) { $reject('No tuition lump-sum payment exists.'); continue; }
            foreach ([$admissionItem, $tuitionItem] as $item) {
                $item['amount'] = round((float)$item['paid_amount'] + (float)$item['discount_amount'], 2);
                $newItems[] = $item;
            }
        } elseif (count($items) === 1 && empty($items[0]['fee_assignment_id'])) {
            if ((float)$invoice['discount_amount'] > 0.009 || (float)$admission['contract_discount_amount'] > 0.009 || (float)$tuition['contract_discount_amount'] > 0.009) { $reject('An unallocated discounted invoice requires manual review.'); continue; }
            $admissionPaid = (float)$admission['contract_net_amount'];
            $tuitionPaid = round((float)$invoice['paid_amount'] - $admissionPaid, 2);
            if ($tuitionPaid <= 0.009) { $reject('Payment does not cover admission plus a tuition component.'); continue; }
            $newItems = [
                ['fee_plan_item_id' => $admission['plan_item_id'], 'fee_head_id' => $admission['fee_head_id'], 'fee_assignment_id' => $admission['id'], 'fee_head_code' => $admission['fee_head_code'] ?: 'ADMISSION-LEGACY', 'fee_head_title' => $admission['plan_name'] . ' (legacy allocation)', 'category_type' => 'tuition_academic', 'amount' => $admissionPaid, 'discount_amount' => 0, 'paid_amount' => $admissionPaid],
                ['fee_plan_item_id' => $tuition['plan_item_id'], 'fee_head_id' => $tuition['fee_head_id'], 'fee_assignment_id' => $tuition['id'], 'fee_head_code' => $tuition['fee_head_code'] ?: 'TUITION-LEGACY', 'fee_head_title' => $tuition['plan_name'] . ' (legacy allocation)', 'category_type' => 'tuition_academic', 'amount' => $tuitionPaid, 'discount_amount' => 0, 'paid_amount' => $tuitionPaid],
            ];
        } else { $reject('Invoice lines cannot be deterministically allocated.'); continue; }

        $tuitionPaid = (float)$newItems[1]['paid_amount'];
        $unbilled = round((float)$tuition['contract_net_amount'] - $tuitionPaid, 2);
        if ($unbilled <= 0.009) { $reject('No unbilled tuition balance remains.'); continue; }
        $candidates[] = $identity + [
            'current_total' => (float)$invoice['total_amount'], 'paid_total' => (float)$invoice['paid_amount'],
            'invoice_discount' => (float)$invoice['discount_amount'], 'current_status' => (string)$invoice['status'],
            'first_payment_date' => (string)$invoice['first_payment_date'], 'tuition_assignment_id' => (int)$tuition['id'],
            'tuition_paid' => $tuitionPaid, 'unbilled_tuition' => $unbilled, 'items' => $newItems,
        ];
    }
    $assignmentStmt->close(); $itemStmt->close(); $otherInvoiceStmt->close();
    $fingerprint = array_map(static fn(array $row): array => [$row['invoice_id'], $row['student_id'], $row['current_total'], $row['paid_total'], $row['current_status'], $row['tuition_assignment_id'], $row['tuition_paid'], $row['unbilled_tuition']], $candidates);
    return ['candidates' => $candidates, 'review' => $review, 'hash' => hash('sha256', json_encode($fingerprint, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES))];
}

$preview = loadCandidates($conn, $institutionId, $sessionId);
echo "2026-2027 lump-sum invoice cleanup\nMode: " . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo 'Candidates: ' . count($preview['candidates']) . "\nManual review: " . count($preview['review']) . "\nPreview hash: {$preview['hash']}\n";
foreach ($preview['candidates'] as $row) echo "SAFE {$row['roll_no']} | invoice {$row['invoice_id']} | paid {$row['paid_total']} | tuition unbilled {$row['unbilled_tuition']}\n";
foreach ($preview['review'] as $row) echo "REVIEW {$row['roll_no']} | {$row['reason']}\n";
if (!$execute) { echo "Dry-run only. No records changed.\n"; exit(0); }

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = trim((string)($options['expected-hash'] ?? ''));
$backupFile = trim((string)($options['backup-file'] ?? ''));
if ($expectedCount < 0 || !preg_match('/^[a-f0-9]{64}$/i', $expectedHash) || !is_file($backupFile) || filesize($backupFile) < 1024 * 1024) {
    fwrite(STDERR, "Execute requires exact --expected-count, --expected-hash, and an existing SQL --backup-file over 1 MB.\n");
    exit(2);
}
if ($expectedCount !== count($preview['candidates']) || !hash_equals($expectedHash, $preview['hash'])) {
    fwrite(STDERR, "Preview changed. Nothing was written.\n");
    exit(1);
}

$snapshotDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0750, true) && !is_dir($snapshotDir)) throw new RuntimeException('Could not create snapshot directory.');
$snapshotPath = $snapshotDir . '/lump_sum_invoice_cleanup_' . date('Ymd_His') . '.json';
$snapshot = ['created_at' => date(DATE_ATOM), 'backup_file' => realpath($backupFile), 'backup_sha256' => hash_file('sha256', $backupFile), 'preview' => $preview];
if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Could not write cleanup snapshot.');

$cashBefore = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND status='captured'")->fetch_row()[0];
$lock = $conn->prepare('SELECT total_amount, paid_amount, discount_amount, status FROM fee_invoices WHERE institution_id = ? AND id = ? FOR UPDATE');
$updateInvoice = $conn->prepare("UPDATE fee_invoices SET due_date = ?, total_amount = paid_amount, status = 'paid', updated_at = NOW() WHERE institution_id = ? AND id = ?");
$updateAssignment = $conn->prepare("UPDATE student_fee_plan_assignments SET billing_mode='deferred', installment_count=2, first_installment_amount=?, recurring_amount=NULL, interval_months=1, first_due_date=?, promise_due_date=NULL, arrangement_notes='Verified lump-sum payment; remaining tuition balance deferred to the configured final-settlement month.', next_installment_no=2, next_due_date=NULL, updated_at=NOW() WHERE institution_id=? AND id=? AND student_id=? AND status='active'");
$deleteItems = $conn->prepare('DELETE FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ?');
$insertItem = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_plan_item_id,fee_head_id,fee_assignment_id,fee_head_code,fee_head_title,category_type,amount,discount_amount,paid_amount,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
$conn->begin_transaction();
try {
    foreach ($preview['candidates'] as $row) {
        $invoiceId = (int)$row['invoice_id'];
        $lock->bind_param('ii', $institutionId, $invoiceId); $lock->execute();
        $current = $lock->get_result()->fetch_assoc();
        if (!$current || !moneyMatches($current['total_amount'], $row['current_total']) || !moneyMatches($current['paid_amount'], $row['paid_total']) || (string)$current['status'] !== (string)$row['current_status']) throw new RuntimeException("Invoice {$invoiceId} changed after preview.");
        $due = (string)$row['first_payment_date'];
        $updateInvoice->bind_param('sii', $due, $institutionId, $invoiceId); $updateInvoice->execute();
        $tuitionPaid = (float)$row['tuition_paid']; $assignmentId = (int)$row['tuition_assignment_id']; $studentId = (int)$row['student_id'];
        $updateAssignment->bind_param('dsiii', $tuitionPaid, $due, $institutionId, $assignmentId, $studentId); $updateAssignment->execute();
        if ($updateAssignment->affected_rows !== 1) throw new RuntimeException("Assignment {$assignmentId} update failed.");
        $deleteItems->bind_param('ii', $institutionId, $invoiceId); $deleteItems->execute();
        foreach ($row['items'] as $index => $item) {
            $planItem = $item['fee_plan_item_id'] !== null ? (int)$item['fee_plan_item_id'] : null;
            $headId = $item['fee_head_id'] !== null ? (int)$item['fee_head_id'] : null;
            $assignment = $item['fee_assignment_id'] !== null ? (int)$item['fee_assignment_id'] : null;
            $code = (string)$item['fee_head_code']; $title = (string)$item['fee_head_title']; $category = (string)$item['category_type'];
            $amount = (float)$item['amount']; $discount = (float)$item['discount_amount']; $paid = (float)$item['paid_amount']; $sort = $index + 1;
            $insertItem->bind_param('iiiiisssdddi', $institutionId, $invoiceId, $planItem, $headId, $assignment, $code, $title, $category, $amount, $discount, $paid, $sort);
            $insertItem->execute();
        }
    }
    $cashAfter = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND status='captured'")->fetch_row()[0];
    if (!moneyMatches($cashBefore, $cashAfter)) throw new RuntimeException('Captured cash changed.');
    if (!logAdminAction($conn, $institutionId, 'system-cli', 'FEE_ARRANGEMENT_RECONCILIATION', json_encode(['operation' => '2026-2027 lump-sum invoice cleanup', 'count' => count($preview['candidates']), 'preview_hash' => $preview['hash'], 'snapshot' => basename($snapshotPath)]))) throw new RuntimeException('Audit event could not be recorded.');
    $conn->commit();
    echo "Committed " . count($preview['candidates']) . " invoice cleanups. Captured cash unchanged: {$cashAfter}\nSnapshot: {$snapshotPath}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Cleanup rolled back: {$e->getMessage()}\n");
    exit(1);
}
