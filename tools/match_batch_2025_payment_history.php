<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';

const MATCH_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const MATCH_DIR = __DIR__ . '/../outputs/batch-2025-import-package';

function matchFail(string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); }
function matchCsv(string $path): array {
    $h = fopen($path, 'rb');
    if (!$h) matchFail("Cannot read {$path}");
    $headers = fgetcsv($h);
    if (!$headers) matchFail("Missing header: {$path}");
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    $rows = [];
    while (($values = fgetcsv($h)) !== false) $rows[] = array_combine($headers, $values);
    fclose($h);
    return $rows;
}
function matchEnv(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        $env[trim($key)] = $value;
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) if (empty($env[$key])) matchFail("Missing {$key}");
    return $env;
}

$env = matchEnv($argv[1] ?? MATCH_ENV);
$institutionId = max(1, (int)($env['DB_INSTITUTION_ID'] ?? 1));
$rec = matchCsv(MATCH_DIR . '/live_reconciliation.csv');
$payments = matchCsv(MATCH_DIR . '/batch_2025_payments.csv');
$liveOnly = matchCsv(MATCH_DIR . '/live_legacy_rolls_not_in_excel.csv');

$missing = [];
foreach ($rec as $row) if ((string)$row['reconciliation_status'] === 'MISSING_STUDENT') $missing[(int)$row['source_record_index']] = $row;
$excelPayments = [];
$vouchers = [];
foreach ($payments as $row) {
    $index = (int)$row['source_record_index'];
    $voucher = trim((string)$row['voucher_no']);
    if (!isset($missing[$index]) || $voucher === '') continue;
    $excelPayments[$index][$voucher] = $row;
    $vouchers[$voucher] = true;
}
$liveOnlyIds = array_values(array_unique(array_map(static fn(array $r): int => (int)$r['student_id'], $liveOnly)));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 12);
$db->real_connect((string)$env['DB_HOST'], (string)$env['DB_USER'], (string)$env['DB_PASS'], (string)$env['DB_NAME'], (int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
$db->query('SET SESSION TRANSACTION READ ONLY');
$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);

$live = [];
foreach (array_chunk(array_keys($vouchers), 100) as $chunk) {
    $marks = implode(',', array_fill(0, count($chunk), '?'));
    $types = 'i' . str_repeat('s', count($chunk));
    $params = array_merge([$institutionId], $chunk);
    $stmt = $db->prepare("SELECT li.student_id, li.legacy_roll_no, li.challan_number, li.paid_amount, li.payment_date,
                                s.name, s.father_name, s.status
                         FROM fee_legacy_installments li
                         JOIN students s ON s.id=li.student_id AND s.institution_id=li.institution_id
                         WHERE li.institution_id=? AND li.challan_number IN ({$marks}) AND li.paid_flag=1");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (in_array((int)$row['student_id'], $liveOnlyIds, true)) $live[] = $row;
    }
    $stmt->close();
}

// Some imports preserve the receipt number only on the live payment or invoice.
foreach (array_chunk($liveOnlyIds, 100) as $chunk) {
    if (!$chunk) continue;
    $marks = implode(',', array_fill(0, count($chunk), '?'));
    $types = 'i' . str_repeat('i', count($chunk));
    $params = array_merge([$institutionId], $chunk);
    $stmt = $db->prepare("SELECT p.student_id,
                                COALESCE(NULLIF(p.transaction_ref,''), NULLIF(i.consumer_number,'')) AS challan_number,
                                p.amount AS paid_amount, p.payment_date,
                                COALESCE(i.consumer_number,'') AS legacy_roll_no,
                                s.name, s.father_name, s.status
                         FROM fee_payments p
                         JOIN students s ON s.id=p.student_id AND s.institution_id=p.institution_id
                         LEFT JOIN fee_invoices i ON i.id=p.invoice_id AND i.institution_id=p.institution_id
                         WHERE p.institution_id=? AND p.student_id IN ({$marks}) AND p.status='captured'");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        foreach (['challan_number', 'legacy_roll_no'] as $referenceColumn) {
            $reference = trim((string)$row[$referenceColumn]);
            if ($reference === '' || !isset($vouchers[$reference])) continue;
            $candidate = $row;
            $candidate['challan_number'] = $reference;
            $candidate['legacy_roll_no'] = '';
            $live[] = $candidate;
        }
    }
    $stmt->close();
}
$db->rollback();

$voucherStudents = [];
foreach ($live as $row) $voucherStudents[(string)$row['challan_number']][(int)$row['student_id']] = true;
$groups = [];
foreach ($live as $row) {
    $voucher = (string)$row['challan_number'];
    foreach ($excelPayments as $index => $byVoucher) {
        if (!isset($byVoucher[$voucher])) continue;
        $excel = $byVoucher[$voucher];
        $sid = (int)$row['student_id'];
        $key = $index . ':' . $sid;
        $groups[$key]['index'] = $index;
        $groups[$key]['live'] = $row;
        $groups[$key]['vouchers'][$voucher] = true;
        if (abs((float)$excel['amount'] - (float)$row['paid_amount']) < 0.005) $groups[$key]['amount_matches'][$voucher] = true;
        if ($excel['payment_date'] !== '' && $excel['payment_date'] === $row['payment_date']) $groups[$key]['date_matches'][$voucher] = true;
        if (count($voucherStudents[$voucher] ?? []) === 1) $groups[$key]['unique_vouchers'][$voucher] = true;
    }
}

$out = [];
foreach ($groups as $group) {
    $index = (int)$group['index'];
    $vCount = count($group['vouchers'] ?? []);
    $aCount = count($group['amount_matches'] ?? []);
    $dCount = count($group['date_matches'] ?? []);
    $uCount = count($group['unique_vouchers'] ?? []);
    $confidence = ($vCount >= 2 || ($vCount === 1 && $aCount === 1 && $dCount === 1 && $uCount === 1)) ? 'HIGH' : 'REVIEW';
    $source = $missing[$index];
    $candidate = $group['live'];
    $out[] = [
        'source_record_index' => $index,
        'excel_roll_no' => $source['roll_no'],
        'excel_student_name' => $source['excel_student_name'],
        'excel_father_name' => $source['excel_father_name'],
        'candidate_student_id' => $candidate['student_id'],
        'candidate_live_roll_no' => $candidate['legacy_roll_no'],
        'candidate_student_name' => $candidate['name'],
        'candidate_father_name' => $candidate['father_name'],
        'candidate_status' => $candidate['status'],
        'exact_voucher_matches' => $vCount,
        'amount_matches' => $aCount,
        'date_matches' => $dCount,
        'unique_voucher_matches' => $uCount,
        'matched_vouchers' => implode('|', array_keys($group['vouchers'])),
        'confidence' => $confidence,
        'decision' => $confidence === 'HIGH' ? 'SAFE_MAP' : 'REVIEW',
    ];
}
usort($out, static fn(array $a, array $b): int => [$a['confidence'] === 'HIGH' ? 0 : 1, -$a['exact_voucher_matches'], $a['excel_roll_no']] <=> [$b['confidence'] === 'HIGH' ? 0 : 1, -$b['exact_voucher_matches'], $b['excel_roll_no']]);
$path = MATCH_DIR . '/payment_history_matches.csv';
$h = fopen($path, 'wb');
fwrite($h, "\xEF\xBB\xBF");
if ($out) {
    fputcsv($h, array_keys($out[0]));
    foreach ($out as $row) fputcsv($h, $row);
}
fclose($h);
$highStudents = array_unique(array_map(static fn(array $r): int => $r['confidence'] === 'HIGH' ? (int)$r['source_record_index'] : 0, $out));
$highStudents = array_values(array_filter($highStudents));
echo 'Missing students: ' . count($missing) . PHP_EOL;
echo 'Exact payment-history candidate pairs: ' . count($out) . PHP_EOL;
echo 'High-confidence student matches: ' . count($highStudents) . PHP_EOL;
echo "Output: {$path}" . PHP_EOL;

