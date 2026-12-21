<?php
declare(strict_types=1);
require_once __DIR__ . '/cli_only.php';

const B25_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const B25_DIR = __DIR__ . '/../outputs/batch-2025-import-package';

function b25Fail(string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); }
function b25Csv(string $path): array {
    $h = fopen($path, 'rb'); if (!$h) b25Fail("Cannot read {$path}");
    $head = fgetcsv($h); if (!$head) b25Fail("No header in {$path}");
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]); $rows = [];
    while (($v = fgetcsv($h)) !== false) $rows[] = array_combine($head, $v);
    fclose($h); return $rows;
}
function b25Env(string $path): array {
    $env = []; foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2); $env[trim($k)] = trim(trim($v), "\"'");
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) if (empty($env[$key])) b25Fail("Missing {$key}");
    return $env;
}
function b25Chunks(mysqli $db, string $sql, array $ids, int $institutionId): array {
    $out = [];
    foreach (array_chunk($ids, 150) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $db->prepare(str_replace('{IN}', $marks, $sql));
        $types = 'i' . str_repeat('i', count($chunk)); $params = array_merge([$institutionId], $chunk);
        $stmt->bind_param($types, ...$params); $stmt->execute();
        $out = array_merge($out, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
    }
    return $out;
}

$env = b25Env($argv[1] ?? B25_ENV); $institutionId = max(1, (int)($env['DB_INSTITUTION_ID'] ?? 1));
$source = b25Csv(B25_DIR . '/live_reconciliation.csv'); $students = [];
foreach ($source as $row) {
    if (($row['reconciliation_status'] ?? '') === 'IGNORED_DUPLICATE_PLACEHOLDER') continue;
    $sid = (int)($row['student_id'] ?? 0); if ($sid <= 0) b25Fail('Every unique Excel row must have a resolved student ID.');
    if (isset($students[$sid])) b25Fail("Student {$sid} is mapped more than once.");
    $students[$sid] = [
        'source_record_index' => (int)$row['source_record_index'], 'student_id' => $sid,
        'roll_no' => (string)$row['roll_no'], 'name' => (string)$row['excel_student_name'],
        'year2_fee' => round((float)$row['excel_year2_fee'], 2),
        'year2_paid' => round((float)$row['excel_year2_paid'], 2),
        'year2_balance' => round((float)$row['excel_year2_balance'], 2),
    ];
}
if (count($students) !== 725) b25Fail('Expected 725 unique resolved students, found ' . count($students));
$ids = array_keys($students);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); $db = mysqli_init(); $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 12);
$db->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']); $db->set_charset('utf8mb4');
$db->query('SET SESSION TRANSACTION READ ONLY'); $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);

$inst = $db->prepare('SELECT active_session_id FROM institutions WHERE id=?'); $inst->bind_param('i', $institutionId); $inst->execute();
$activeSessionId = (int)($inst->get_result()->fetch_assoc()['active_session_id'] ?? 0); $inst->close();
if ($activeSessionId <= 0) b25Fail('Institution has no active academic session.');
$sessionStmt = $db->prepare('SELECT name,is_active FROM academic_sessions WHERE institution_id=? AND id=?'); $sessionStmt->bind_param('ii', $institutionId, $activeSessionId); $sessionStmt->execute();
$session = $sessionStmt->get_result()->fetch_assoc(); $sessionStmt->close(); if (!$session) b25Fail('Active session is missing.');
$classStmt = $db->prepare("SELECT id,class_name,academic_year_no,is_active FROM academic_classes WHERE institution_id=? AND academic_year_no=2 AND is_active=1 ORDER BY id"); $classStmt->bind_param('i', $institutionId); $classStmt->execute();
$classes = $classStmt->get_result()->fetch_all(MYSQLI_ASSOC); $classStmt->close();

$studentRows = b25Chunks($db, 'SELECT id,roll_no,name,class_name,section,session_id,status,technology_id,shift FROM students WHERE institution_id=? AND id IN ({IN})', $ids, $institutionId);
$profiles = []; foreach ($studentRows as $row) $profiles[(int)$row['id']] = $row;
$latestAdmissions = b25Chunks($db, "SELECT sa.* FROM student_admissions sa JOIN (SELECT student_id,MAX(id) id FROM student_admissions WHERE institution_id=? AND student_id IN ({IN}) GROUP BY student_id) x ON x.id=sa.id", $ids, $institutionId);
$admissions = []; foreach ($latestAdmissions as $row) $admissions[(int)$row['student_id']] = $row;
$invoiceRows = b25Chunks($db, 'SELECT id,student_id,session_id,academic_year_no,total_amount,paid_amount,discount_amount,status,due_date,title FROM fee_invoices WHERE institution_id=? AND student_id IN ({IN})', $ids, $institutionId);
$invoices = []; foreach ($invoiceRows as $row) $invoices[(int)$row['student_id']][] = $row;
$paymentRows = b25Chunks($db, "SELECT p.student_id,p.session_id,p.invoice_id,p.amount,p.payment_date,p.transaction_ref,p.status,i.academic_year_no FROM fee_payments p LEFT JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id WHERE p.institution_id=? AND p.student_id IN ({IN}) AND p.status='captured'", $ids, $institutionId);
$payments = []; foreach ($paymentRows as $row) $payments[(int)$row['student_id']][] = $row;
$assignmentRows = b25Chunks($db, "SELECT id,student_id,session_id,academic_year_no,status,fee_plan_id,billing_mode,installment_count FROM student_fee_plan_assignments WHERE institution_id=? AND student_id IN ({IN})", $ids, $institutionId);
$assignments = []; foreach ($assignmentRows as $row) $assignments[(int)$row['student_id']][] = $row;

$detail = []; $summary = [
    'mode' => 'READ ONLY', 'institution_id' => $institutionId, 'active_session_id' => $activeSessionId,
    'active_session_name' => $session['name'], 'configured_second_year_classes' => $classes,
    'excel_unique_students' => count($students), 'excel_year2_fee_total' => 0.0,
    'excel_year2_paid_total' => 0.0, 'excel_year2_balance_total' => 0.0,
    'profile_already_second_year_active_session' => 0, 'profile_needs_second_year_update' => 0,
    'latest_admission_already_second_year_active_session' => 0, 'latest_admission_needs_promotion' => 0,
    'students_with_active_session_year2_invoices' => 0, 'students_without_active_session_year2_invoices' => 0,
    'active_session_year2_invoice_total' => 0.0, 'active_session_year2_invoice_paid_header_total' => 0.0,
    'active_session_year2_captured_payment_total' => 0.0, 'students_with_active_year2_assignment' => 0,
];
foreach ($students as $sid => $sourceRow) {
    $profile = $profiles[$sid] ?? null; if (!$profile) b25Fail("Live student {$sid} disappeared.");
    $admission = $admissions[$sid] ?? null;
    $profileReady = (int)$profile['session_id'] === $activeSessionId && strcasecmp(trim((string)$profile['class_name']), '2nd Year') === 0 && $profile['status'] === 'active';
    $admissionReady = $admission && (int)$admission['academic_session_id'] === $activeSessionId && strcasecmp(trim((string)$admission['class_name']), '2nd Year') === 0 && $admission['status'] === 'active';
    $yearInvoices = array_values(array_filter($invoices[$sid] ?? [], static fn(array $r): bool => (int)$r['session_id'] === $activeSessionId && (int)$r['academic_year_no'] === 2));
    $invoiceTotal = round(array_sum(array_map(static fn(array $r): float => (float)$r['total_amount'], $yearInvoices)), 2);
    $invoicePaid = round(array_sum(array_map(static fn(array $r): float => (float)$r['paid_amount'], $yearInvoices)), 2);
    $capturedPaid = round(array_sum(array_map(static fn(array $r): float => (int)$r['session_id'] === $activeSessionId && (int)$r['academic_year_no'] === 2 ? (float)$r['amount'] : 0.0, $payments[$sid] ?? [])), 2);
    $activeAssignment = (bool)array_filter($assignments[$sid] ?? [], static fn(array $r): bool => (int)$r['session_id'] === $activeSessionId && (int)$r['academic_year_no'] === 2 && $r['status'] === 'active');
    $summary['excel_year2_fee_total'] += $sourceRow['year2_fee']; $summary['excel_year2_paid_total'] += $sourceRow['year2_paid']; $summary['excel_year2_balance_total'] += $sourceRow['year2_balance'];
    $summary[$profileReady ? 'profile_already_second_year_active_session' : 'profile_needs_second_year_update']++;
    $summary[$admissionReady ? 'latest_admission_already_second_year_active_session' : 'latest_admission_needs_promotion']++;
    $summary[$yearInvoices ? 'students_with_active_session_year2_invoices' : 'students_without_active_session_year2_invoices']++;
    if ($activeAssignment) $summary['students_with_active_year2_assignment']++;
    $summary['active_session_year2_invoice_total'] += $invoiceTotal; $summary['active_session_year2_invoice_paid_header_total'] += $invoicePaid; $summary['active_session_year2_captured_payment_total'] += $capturedPaid;
    $detail[] = $sourceRow + [
        'current_roll_no' => $profile['roll_no'], 'current_name' => $profile['name'], 'current_class' => $profile['class_name'],
        'current_section' => $profile['section'], 'current_session_id' => $profile['session_id'], 'current_status' => $profile['status'],
        'latest_admission_id' => $admission['id'] ?? '', 'latest_admission_session_id' => $admission['academic_session_id'] ?? '',
        'latest_admission_class' => $admission['class_name'] ?? '', 'latest_admission_status' => $admission['status'] ?? '',
        'profile_action' => $profileReady ? 'NO_CHANGE' : 'PROMOTE_TO_2ND_YEAR', 'admission_action' => $admissionReady ? 'NO_CHANGE' : 'CREATE_PROMOTION_ADMISSION',
        'year2_invoice_count' => count($yearInvoices), 'year2_invoice_total' => $invoiceTotal, 'year2_invoice_paid_header' => $invoicePaid,
        'year2_captured_payments' => $capturedPaid, 'year2_assignment_active' => $activeAssignment ? 'YES' : 'NO',
        'fee_action' => (!$yearInvoices ? 'CREATE_YEAR2_FEES' : ((abs($invoiceTotal - $sourceRow['year2_fee']) >= 0.005 || abs($capturedPaid - $sourceRow['year2_paid']) >= 0.005) ? 'RECONCILE_YEAR2_FEES' : 'NO_CHANGE')),
    ];
}
foreach (['excel_year2_fee_total','excel_year2_paid_total','excel_year2_balance_total','active_session_year2_invoice_total','active_session_year2_invoice_paid_header_total','active_session_year2_captured_payment_total'] as $key) $summary[$key] = round($summary[$key], 2);
$db->rollback();
$csvPath = B25_DIR . '/second_year_portal_audit.csv'; $h = fopen($csvPath, 'wb'); fwrite($h, "\xEF\xBB\xBF"); fputcsv($h, array_keys($detail[0])); foreach ($detail as $row) fputcsv($h, $row); fclose($h);
$jsonPath = B25_DIR . '/second_year_portal_audit_summary.json'; file_put_contents($jsonPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL);
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;

