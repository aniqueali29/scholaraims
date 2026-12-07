<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/PaymentReferenceService.php';

const HFR_TOKEN_HASH = 'd7d9747abf4b547a9936aba15695828bd57b9749be37e763bc2789d23930bd2c';
const HFR_B24_HASH = '916bfe3823a38a2c6e63a48ad014e7a3720189f5d5b81a41a9bcfa32b82f84b6';
const HFR_B25_HASH = 'bd256fb3f259759b462666d6f52a84ceed5f4232c4b27fc06dcacf4281b0b0b3';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function hfrReply(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    exit;
}

function hfrRows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException($db->error);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function hfrMoney(mixed $value): float {
    return round((float)$value, 2);
}

function hfrPlanHash(array $plan): string {
    return hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
}

$auth = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
$token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
if ($token === '' || !hash_equals(HFR_TOKEN_HASH, hash('sha256', $token))) {
    hfrReply(404, ['status' => 'not_found']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    hfrReply(405, ['status' => 'error', 'message' => 'POST required']);
}
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 1048576) {
    hfrReply(413, ['status' => 'error', 'message' => 'Invalid request size']);
}
try {
    $request = json_decode($raw, true, 20, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    hfrReply(400, ['status' => 'error', 'message' => 'Invalid JSON']);
}
$mode = (string)($request['mode'] ?? '');
$plan = is_array($request['plan'] ?? null) ? $request['plan'] : [];
if (!in_array($mode, ['dry-run', 'execute'], true)) hfrReply(400, ['status' => 'error', 'message' => 'Invalid mode']);

try {
    $controls = $plan['controls'] ?? [];
    if ((int)($plan['version'] ?? 0) !== 1 || (int)($plan['institution_id'] ?? 0) !== 1
        || ($plan['source_hashes']['batch_2024'] ?? '') !== HFR_B24_HASH
        || ($plan['source_hashes']['batch_2025'] ?? '') !== HFR_B25_HASH
        || (int)($controls['b25_invoices'] ?? 0) !== 92
        || abs(hfrMoney($controls['b25_invoice_amount'] ?? 0) - 1920500.00) > 0.009
        || abs(hfrMoney($controls['b25_invoice_paid'] ?? 0) - 88000.00) > 0.009
        || (int)($controls['b25_payments'] ?? 0) !== 6
        || abs(hfrMoney($controls['b25_payment_amount'] ?? 0) - 88000.00) > 0.009
        || (int)($controls['b24_payments'] ?? 0) !== 1
        || abs(hfrMoney($controls['b24_payment_amount'] ?? 0) - 2500.00) > 0.009) {
        throw new RuntimeException('Plan control totals failed.');
    }
    $additions = $plan['b25_year1_additions'] ?? [];
    $payments = $plan['b25_year1_payments'] ?? [];
    $b24 = $plan['b24_year2_payment'] ?? [];
    if (count($additions) !== 92 || count($payments) !== 6) throw new RuntimeException('Plan row counts failed.');

    $paymentByStudent = [];
    foreach ($payments as $payment) {
        $sid = (int)($payment['student_id'] ?? 0);
        $amount = hfrMoney($payment['amount'] ?? 0);
        if ($sid <= 0 || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($payment['payment_date'] ?? '')) || trim((string)($payment['voucher'] ?? '')) === '') {
            throw new RuntimeException('Invalid Batch-2025 payment row.');
        }
        $paymentByStudent[$sid][] = $payment;
    }

    $before = ['b25' => [], 'b24' => []];
    $seen = [];
    foreach ($additions as $addition) {
        $sid = (int)($addition['student_id'] ?? 0);
        if ($sid <= 0 || isset($seen[$sid])) throw new RuntimeException('Duplicate or invalid student in plan.');
        $seen[$sid] = true;
        $invoiceAmount = hfrMoney($addition['invoice_amount'] ?? 0);
        $paidAmount = hfrMoney($addition['paid_amount'] ?? 0);
        if ($invoiceAmount <= 0 || $paidAmount < 0 || $paidAmount - $invoiceAmount > 0.009) throw new RuntimeException("Invalid invoice delta for student {$sid}.");
        $student = hfrRows($conn, "SELECT id,status FROM students WHERE institution_id=1 AND id=?", 'i', [$sid])[0] ?? null;
        if (!$student || $student['status'] !== 'active') throw new RuntimeException("Student {$sid} is not active.");
        $current = hfrRows($conn, "SELECT COALESCE(SUM(total_amount),0) fee,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=1 AND student_id=? AND academic_year_no=1 AND status NOT IN ('cancelled','exempted') AND title REGEXP '^1st Year -'", 'i', [$sid])[0];
        if (abs(hfrMoney($current['fee']) - hfrMoney($addition['expected_live_fee'] ?? 0)) > 0.009
            || abs(hfrMoney($current['paid']) - hfrMoney($addition['expected_live_paid'] ?? 0)) > 0.009) {
            throw new RuntimeException("Live Year-1 baseline changed for student {$sid}.");
        }
        $consumer = 'B25Y1-HIST-' . $sid;
        if (hfrRows($conn, 'SELECT id FROM fee_invoices WHERE institution_id=1 AND consumer_number=? LIMIT 1', 's', [$consumer])) {
            throw new RuntimeException("Historical invoice already exists for student {$sid}.");
        }
        $plannedPaid = array_sum(array_map(static fn(array $row): float => hfrMoney($row['amount'] ?? 0), $paymentByStudent[$sid] ?? []));
        if (abs($plannedPaid - $paidAmount) > 0.009) throw new RuntimeException("Payment delta mismatch for student {$sid}.");
        $before['b25'][] = ['addition' => $addition, 'live' => $current];
    }
    if (count($seen) !== 92) throw new RuntimeException('Unique student count failed.');

    $b24InvoiceId = (int)($b24['invoice_id'] ?? 0);
    $b24Current = hfrRows($conn, 'SELECT id,student_id,total_amount,paid_amount,status FROM fee_invoices WHERE institution_id=1 AND id=? FOR UPDATE', 'i', [$b24InvoiceId])[0] ?? null;
    if (!$b24Current || (int)$b24Current['student_id'] !== (int)($b24['student_id'] ?? 0)
        || abs(hfrMoney($b24Current['total_amount']) - hfrMoney($b24['expected_total'] ?? 0)) > 0.009
        || abs(hfrMoney($b24Current['paid_amount']) - hfrMoney($b24['expected_paid'] ?? 0)) > 0.009
        || $b24Current['status'] !== ($b24['expected_status'] ?? '')) {
        throw new RuntimeException('Batch-2024 invoice baseline changed.');
    }
    $before['b24'] = $b24Current;

    $previewHash = hfrPlanHash($plan);
    $backupDir = dirname(__DIR__) . '/backups';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) throw new RuntimeException('Backup directory unavailable.');
    $backupName = 'historical_fee_reconciliation_' . substr($previewHash, 0, 16) . '.json';
    $backupPath = $backupDir . '/' . $backupName;
    $backupJson = json_encode(['created_at_utc' => gmdate('c'), 'preview_hash' => $previewHash, 'plan' => $plan, 'before' => $before], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    if (file_put_contents($backupPath, $backupJson, LOCK_EX) === false) throw new RuntimeException('Unable to write pre-import backup.');
    $backupSha = hash_file('sha256', $backupPath);

    if ($mode === 'dry-run') {
        hfrReply(200, ['status' => 'success', 'mode' => 'dry-run', 'preview_hash' => $previewHash, 'backup_file' => $backupName, 'backup_sha256' => $backupSha, 'controls' => $controls]);
    }
    if (!hash_equals($previewHash, strtolower(trim((string)($request['preview_hash'] ?? ''))))
        || !hash_equals($backupName, basename((string)($request['backup_file'] ?? '')))
        || !hash_equals($backupSha, strtolower(trim((string)($request['backup_sha256'] ?? ''))))) {
        throw new RuntimeException('Dry-run preview and backup verification failed.');
    }

    $conn->begin_transaction();
    $references = new PaymentReferenceService($conn, 1);
    $invoiceInsert = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,installment_no,installment_count,academic_year_no,title,due_date,total_amount,discount_amount,paid_amount,status,consumer_number,token,issued_at,created_at,updated_at) VALUES (1,1,?,1,1,1,'1st Year - Outstanding Package Balance','2026-06-30',?,0,?,?,?,? ,?,NOW(),NOW())");
    $paymentInsert = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,payment_date,status,notes,created_at,updated_at) VALUES (1,1,?,?,?,'cash',?,?,'captured',?,NOW(),NOW())");
    if (!$invoiceInsert || !$paymentInsert) throw new RuntimeException('Unable to prepare historical inserts.');
    $createdInvoices = 0;
    $createdPayments = 0;
    foreach ($additions as $addition) {
        $sid = (int)$addition['student_id'];
        $invoiceAmount = hfrMoney($addition['invoice_amount']);
        $paidAmount = hfrMoney($addition['paid_amount']);
        $status = $paidAmount + 0.009 >= $invoiceAmount ? 'paid' : ($paidAmount > 0 ? 'partial' : 'overdue');
        $consumer = 'B25Y1-HIST-' . $sid;
        $tokenValue = bin2hex(random_bytes(32));
        $studentPayments = $paymentByStudent[$sid] ?? [];
        $issuedAt = $studentPayments ? min(array_column($studentPayments, 'payment_date')) . ' 00:00:00' : '2025-07-01 00:00:00';
        $invoiceInsert->bind_param('iddssss', $sid, $invoiceAmount, $paidAmount, $status, $consumer, $tokenValue, $issuedAt);
        $invoiceInsert->execute();
        if ($invoiceInsert->affected_rows !== 1) throw new RuntimeException("Invoice insert failed for student {$sid}.");
        $invoiceId = (int)$conn->insert_id;
        $createdInvoices++;
        foreach ($studentPayments as $payment) {
            $amount = hfrMoney($payment['amount']);
            $displayRef = 'B25H-' . $sid . '-' . trim((string)$payment['voucher']);
            $referenceKey = $references->reserve($displayRef, 'fee_payment');
            $paymentDate = (string)$payment['payment_date'];
            $notes = 'Batch-2025 Year-1 workbook backfill; original challan ' . trim((string)$payment['voucher']) . '; source row ' . (int)$payment['source_row'];
            $paymentInsert->bind_param('iidsss', $invoiceId, $sid, $amount, $displayRef, $paymentDate, $notes);
            $paymentInsert->execute();
            if ($paymentInsert->affected_rows !== 1) throw new RuntimeException("Payment insert failed for student {$sid}.");
            $references->attachSource($referenceKey, 'fee_payment', (int)$conn->insert_id);
            $createdPayments++;
        }
    }
    $invoiceInsert->close();

    $b24Sid = (int)$b24['student_id'];
    $b24Amount = hfrMoney($b24['amount']);
    $b24Ref = 'B24H-' . $b24Sid . '-' . trim((string)$b24['voucher']);
    $b24Key = $references->reserve($b24Ref, 'fee_payment');
    $b24Date = (string)$b24['payment_date'];
    $b24Notes = 'Batch-2024 Year-2 workbook backfill; original challan ' . trim((string)$b24['voucher']) . '; source row ' . (int)$b24['source_row'];
    $paymentInsert->bind_param('iidsss', $b24InvoiceId, $b24Sid, $b24Amount, $b24Ref, $b24Date, $b24Notes);
    $paymentInsert->execute();
    if ($paymentInsert->affected_rows !== 1) throw new RuntimeException('Batch-2024 payment insert failed.');
    $b24PaymentId = (int)$conn->insert_id;
    $references->attachSource($b24Key, 'fee_payment', $b24PaymentId);
    $paymentInsert->close();
    $update = $conn->prepare("UPDATE fee_invoices SET paid_amount=total_amount,status='paid',updated_at=NOW() WHERE institution_id=1 AND id=? AND paid_amount=0");
    $update->bind_param('i', $b24InvoiceId);
    $update->execute();
    if ($update->affected_rows !== 1) throw new RuntimeException('Batch-2024 invoice update failed.');
    $update->close();
    $itemRows = hfrRows($conn, 'SELECT id,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE institution_id=1 AND invoice_id=? ORDER BY sort_order,id FOR UPDATE', 'i', [$b24InvoiceId]);
    $remaining = $b24Amount;
    foreach ($itemRows as $itemRow) {
        $capacity = max(0.0, hfrMoney($itemRow['amount']) - hfrMoney($itemRow['discount_amount']) - hfrMoney($itemRow['paid_amount']));
        $allocation = min($remaining, $capacity);
        if ($allocation > 0.009) {
            $itemUpdate = $conn->prepare('UPDATE fee_invoice_items SET paid_amount=paid_amount+?,updated_at=NOW() WHERE institution_id=1 AND id=?');
            $itemId = (int)$itemRow['id'];
            $itemUpdate->bind_param('di', $allocation, $itemId);
            $itemUpdate->execute();
            $itemUpdate->close();
            $remaining = round($remaining - $allocation, 2);
        }
    }
    if ($itemRows && $remaining > 0.009) throw new RuntimeException('Batch-2024 item allocation failed.');

    $audit = new AuditEventService($conn);
    if (!$audit->record([
        'institution_id' => 1, 'actor_category' => 'admin', 'actor_name' => 'Management Excel Reconciliation',
        'actor_email' => 'management-import@local', 'action_code' => 'FEE_HISTORY_IMPORTED',
        'target_type' => 'import', 'target_id' => substr($previewHash, 0, 16),
        'summary' => 'Backfilled verified historical fee balances and receipts',
        'details' => 'Created 92 Batch-2025 Year-1 outstanding invoices, 6 captured receipts totaling 88000.00, and 1 Batch-2024 Year-2 receipt totaling 2500.00.',
        'changes' => ['invoices' => 92, 'b25_payments' => 6, 'b24_payments' => 1, 'invoice_total' => 1920500.00, 'payment_total' => 90500.00],
        'ip_address' => '127.0.0.1', 'user_agent' => 'ScholarAIMS guarded reconciliation endpoint',
        'idempotency_key' => 'historical-fee-reconciliation-' . substr($previewHash, 0, 32),
    ])) throw new RuntimeException('Audit event failed.');
    $conn->commit();
    hfrReply(200, ['status' => 'success', 'mode' => 'execute', 'preview_hash' => $previewHash, 'created_invoices' => $createdInvoices, 'created_payments' => $createdPayments + 1, 'b24_payment_id' => $b24PaymentId]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        try { $conn->rollback(); } catch (Throwable) {}
    }
    hfrReply(409, ['status' => 'error', 'message' => $e->getMessage()]);
}
