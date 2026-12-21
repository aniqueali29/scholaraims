<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';

const B24_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const B24_DIR = __DIR__ . '/../outputs/batch-2024-import-package';

function failB24(string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); }
function csvB24(string $path): array {
    $handle = fopen($path, 'rb'); if (!$handle) failB24("Cannot read {$path}");
    $head = fgetcsv($handle); if (!$head) failB24("Missing CSV header: {$path}");
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]); $rows = [];
    while (($values = fgetcsv($handle)) !== false) {
        if (count($values) !== count($head)) failB24("Malformed CSV row: {$path}");
        $rows[] = array_combine($head, $values);
    }
    fclose($handle); return $rows;
}
function envB24(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2); $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) if (empty($env[$key])) failB24("Missing {$key}");
    return $env;
}
function chunkQueryB24(mysqli $db, string $template, array $values, int $institutionId): array {
    $rows = [];
    foreach (array_chunk(array_values($values), 150) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $db->prepare(str_replace('{IN}', $marks, $template));
        $types = 'i' . str_repeat('s', count($chunk)); $params = array_merge([$institutionId], $chunk);
        $stmt->bind_param($types, ...$params); $stmt->execute();
        $rows = array_merge($rows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
    }
    return $rows;
}
function idChunkQueryB24(mysqli $db, string $template, array $ids, int $institutionId): array {
    $rows = [];
    foreach (array_chunk(array_values($ids), 150) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $db->prepare(str_replace('{IN}', $marks, $template));
        $types = 'i' . str_repeat('i', count($chunk)); $params = array_merge([$institutionId], $chunk);
        $stmt->bind_param($types, ...$params); $stmt->execute();
        $rows = array_merge($rows, $stmt->get_result()->fetch_all(MYSQLI_ASSOC)); $stmt->close();
    }
    return $rows;
}

$env = envB24($argv[1] ?? B24_ENV); $institutionId = max(1, (int)($env['DB_INSTITUTION_ID'] ?? 1));
$source = csvB24(B24_DIR . '/batch_2024_students.csv');
if (count($source) !== 722) failB24('Expected 722 source students.');
$rolls = array_column($source, 'roll_no');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); $db = mysqli_init(); $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']); $db->set_charset('utf8mb4');
$db->query('SET SESSION TRANSACTION READ ONLY'); $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);

$inst = $db->prepare('SELECT active_session_id FROM institutions WHERE id=?'); $inst->bind_param('i', $institutionId); $inst->execute();
$activeSessionId = (int)($inst->get_result()->fetch_assoc()['active_session_id'] ?? 0); $inst->close(); if ($activeSessionId <= 0) failB24('No active session.');
$sessionStmt = $db->prepare('SELECT name,is_active FROM academic_sessions WHERE institution_id=? AND id=?');
$sessionStmt->bind_param('ii', $institutionId, $activeSessionId); $sessionStmt->execute(); $session = $sessionStmt->get_result()->fetch_assoc(); $sessionStmt->close();
if (!$session || !(int)$session['is_active']) failB24('Active session is invalid.');

$candidates = [];
$addCandidate = static function (string $roll, int $studentId, string $sourceName) use (&$candidates): void {
    if ($studentId > 0) $candidates[strtoupper(trim($roll))][$studentId][$sourceName] = true;
};
foreach (chunkQueryB24($db, 'SELECT id,roll_no,old_roll_no FROM students WHERE institution_id=? AND (roll_no IN ({IN}) OR old_roll_no IN ({IN}))', [], $institutionId) as $unused) {}
foreach (array_chunk($rolls, 100) as $chunk) {
    $marks = implode(',', array_fill(0, count($chunk), '?')); $types = 'i' . str_repeat('s', count($chunk) * 2); $params = array_merge([$institutionId], $chunk, $chunk);
    $stmt = $db->prepare("SELECT id,roll_no,old_roll_no FROM students WHERE institution_id=? AND (roll_no IN ({$marks}) OR old_roll_no IN ({$marks}))");
    $stmt->bind_param($types, ...$params); $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (in_array($row['roll_no'], $chunk, true)) $addCandidate((string)$row['roll_no'], (int)$row['id'], 'students.roll_no');
        if (in_array($row['old_roll_no'], $chunk, true)) $addCandidate((string)$row['old_roll_no'], (int)$row['id'], 'students.old_roll_no');
    }
    $stmt->close();
    $history = $db->prepare("SELECT student_id,new_roll_number,old_roll_number FROM student_admission_roll_history WHERE institution_id=? AND (new_roll_number IN ({$marks}) OR old_roll_number IN ({$marks}))");
    $history->bind_param($types, ...$params); $history->execute();
    foreach ($history->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (in_array($row['new_roll_number'], $chunk, true)) $addCandidate((string)$row['new_roll_number'], (int)$row['student_id'], 'roll_history.new');
        if (in_array($row['old_roll_number'], $chunk, true)) $addCandidate((string)$row['old_roll_number'], (int)$row['student_id'], 'roll_history.old');
    }
    $history->close();
    $legacy = $db->prepare("SELECT DISTINCT student_id,legacy_roll_no FROM fee_legacy_year_balances WHERE institution_id=? AND legacy_roll_no IN ({$marks})");
    $legacyTypes = 'i' . str_repeat('s', count($chunk)); $legacyParams = array_merge([$institutionId], $chunk);
    $legacy->bind_param($legacyTypes, ...$legacyParams); $legacy->execute();
    foreach ($legacy->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $addCandidate((string)$row['legacy_roll_no'], (int)$row['student_id'], 'legacy_balance');
    $legacy->close();
}

$resolvedIds = [];
foreach ($source as $row) {
    $set = $candidates[strtoupper(trim((string)$row['roll_no']))] ?? [];
    if (count($set) === 1) $resolvedIds[] = (int)array_key_first($set);
}
$resolvedIds = array_values(array_unique($resolvedIds));
$profiles = [];
foreach (idChunkQueryB24($db, 'SELECT id,roll_no,old_roll_no,name,father_name,class_name,session_id,status,technology_id,shift FROM students WHERE institution_id=? AND id IN ({IN})', $resolvedIds, $institutionId) as $row) $profiles[(int)$row['id']] = $row;
$admissions = [];
foreach (idChunkQueryB24($db, 'SELECT sa.* FROM student_admissions sa JOIN (SELECT student_id,MAX(id) id FROM student_admissions WHERE institution_id=? AND student_id IN ({IN}) GROUP BY student_id) x ON x.id=sa.id', $resolvedIds, $institutionId) as $row) $admissions[(int)$row['student_id']] = $row;
$invoiceCounts = $paymentCounts = $assignmentCounts = [];
foreach (idChunkQueryB24($db, 'SELECT student_id,COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=? AND student_id IN ({IN}) AND academic_year_no=3 GROUP BY student_id', $resolvedIds, $institutionId) as $row) $invoiceCounts[(int)$row['student_id']] = $row;
foreach (idChunkQueryB24($db, "SELECT p.student_id,COUNT(*) c,COALESCE(SUM(p.amount),0) paid FROM fee_payments p JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id WHERE p.institution_id=? AND p.student_id IN ({IN}) AND i.academic_year_no=3 AND p.status='captured' GROUP BY p.student_id", $resolvedIds, $institutionId) as $row) $paymentCounts[(int)$row['student_id']] = $row;
foreach (idChunkQueryB24($db, "SELECT student_id,COUNT(*) c FROM student_fee_plan_assignments WHERE institution_id=? AND student_id IN ({IN}) AND academic_year_no=3 AND status='active' GROUP BY student_id", $resolvedIds, $institutionId) as $row) $assignmentCounts[(int)$row['student_id']] = $row;
$financeRows = idChunkQueryB24($db, "SELECT i.student_id,i.session_id,i.id invoice_id,i.title,i.total_amount,i.discount_amount,i.paid_amount invoice_paid,i.status invoice_status,i.consumer_number,i.fee_plan_id,i.fee_assignment_id,p.id payment_id,p.amount payment_amount,p.payment_date,p.transaction_ref,p.status payment_status,p.notes FROM fee_invoices i LEFT JOIN fee_payments p ON p.institution_id=i.institution_id AND p.invoice_id=i.id WHERE i.institution_id=? AND i.student_id IN ({IN}) AND i.academic_year_no=3 ORDER BY i.student_id,i.id,p.id", $resolvedIds, $institutionId);

$details = []; $summary = ['institution_id'=>$institutionId,'active_session_id'=>$activeSessionId,'active_session_name'=>$session['name'],'source_students'=>count($source),'matched_unique'=>0,'missing'=>0,'ambiguous'=>0,'profile_ready'=>0,'admission_ready'=>0,'existing_year3_invoices'=>0,'existing_year3_payments'=>0,'existing_year3_assignments'=>0];
foreach ($source as $row) {
    $roll = strtoupper(trim((string)$row['roll_no'])); $set = $candidates[$roll] ?? []; $candidateCount = count($set); $studentId = $candidateCount === 1 ? (int)array_key_first($set) : 0;
    if ($candidateCount === 0) $summary['missing']++; elseif ($candidateCount > 1) $summary['ambiguous']++; else $summary['matched_unique']++;
    $profile = $profiles[$studentId] ?? null; $admission = $admissions[$studentId] ?? null;
    $profileReady = $profile && (int)$profile['session_id'] === $activeSessionId && strcasecmp((string)$profile['class_name'], '3rd Year') === 0 && $profile['status'] === 'active';
    $admissionReady = $admission && (int)$admission['academic_session_id'] === $activeSessionId && strcasecmp((string)$admission['class_name'], '3rd Year') === 0 && $admission['status'] === 'active';
    $summary['profile_ready'] += (int)$profileReady; $summary['admission_ready'] += (int)$admissionReady;
    $summary['existing_year3_invoices'] += (int)($invoiceCounts[$studentId]['c'] ?? 0);
    $summary['existing_year3_payments'] += (int)($paymentCounts[$studentId]['c'] ?? 0);
    $summary['existing_year3_assignments'] += (int)($assignmentCounts[$studentId]['c'] ?? 0);
    $details[] = array_merge($row, [
        'candidate_count'=>$candidateCount,'student_id'=>$studentId,'match_sources'=>$studentId ? implode('|', array_keys($set[$studentId])) : '',
        'live_roll_no'=>$profile['roll_no'] ?? '','live_name'=>$profile['name'] ?? '','live_father_name'=>$profile['father_name'] ?? '',
        'profile_status'=>$profile['status'] ?? '','profile_class'=>$profile['class_name'] ?? '','profile_session_id'=>$profile['session_id'] ?? '',
        'latest_admission_id'=>$admission['id'] ?? '','admission_status'=>$admission['status'] ?? '','admission_class'=>$admission['class_name'] ?? '','admission_session_id'=>$admission['academic_session_id'] ?? '',
        'profile_ready'=>(int)$profileReady,'admission_ready'=>(int)$admissionReady,
        'existing_year3_invoice_count'=>(int)($invoiceCounts[$studentId]['c'] ?? 0),'existing_year3_invoice_total'=>(string)($invoiceCounts[$studentId]['total'] ?? '0'),'existing_year3_invoice_paid'=>(string)($invoiceCounts[$studentId]['paid'] ?? '0'),
        'existing_year3_payment_count'=>(int)($paymentCounts[$studentId]['c'] ?? 0),'existing_year3_payment_total'=>(string)($paymentCounts[$studentId]['paid'] ?? '0'),'existing_year3_assignment_count'=>(int)($assignmentCounts[$studentId]['c'] ?? 0),
    ]);
}
$db->rollback();
$path = B24_DIR . '/third_year_portal_audit.csv'; $handle = fopen($path, 'wb'); fwrite($handle, "\xEF\xBB\xBF"); fputcsv($handle, array_keys($details[0])); foreach ($details as $row) fputcsv($handle, $row); fclose($handle);
$financePath = B24_DIR . '/existing_year3_finance.csv'; $handle = fopen($financePath, 'wb'); fwrite($handle, "\xEF\xBB\xBF");
if ($financeRows) { fputcsv($handle, array_keys($financeRows[0])); foreach ($financeRows as $row) fputcsv($handle, $row); }
fclose($handle);
file_put_contents(B24_DIR . '/third_year_portal_audit_summary.json', json_encode($summary, JSON_PRETTY_PRINT) . PHP_EOL);
echo json_encode($summary, JSON_PRETTY_PRINT) . PHP_EOL;
