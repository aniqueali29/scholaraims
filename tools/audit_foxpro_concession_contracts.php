<?php
declare(strict_types=1);

/** Read-only proof that a closed FoxPro concession contract matches fee.dbf. */
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$options = getopt('', ['evidence-file:', 'admission-source:', 'fee-source:']);
$evidenceFile = (string)($options['evidence-file'] ?? '');
$admissionSource = (string)($options['admission-source'] ?? '');
$feeSource = (string)($options['fee-source'] ?? '');
foreach ([$evidenceFile, $admissionSource, $feeSource] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Pass valid --evidence-file, --admission-source and --fee-source paths.\n");
        exit(2);
    }
}

$normal = static fn(mixed $value): string => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string)$value)));
$money = static fn(mixed $value): float => round((float)$value, 2);
$handle = fopen($evidenceFile, 'rb');
$headers = fgetcsv($handle);
$targets = [];
while (($values = fgetcsv($handle)) !== false) {
    $row = array_combine($headers, $values);
    if (!in_array($row['classification'], ['verified_closed_installments', 'verified_closed_one_time'], true)
        || strcasecmp(trim((string)$row['source_concession']), 'None') === 0
        || abs((float)$row['refund_total']) > 0.009) continue;
    $targets[(int)$row['legacy_record_no']] = $row;
}
fclose($handle);

$admissions = [];
$reader = new StreamingDbfReader($admissionSource);
$reader->readRecords(function(array $record, int $recordNo, bool $deleted) use (&$admissions, $targets): void {
    if (!$deleted && isset($targets[$recordNo])) $admissions[$recordNo] = $record;
}, true);
$reader->close();

$feeRows = [];
$reader = new StreamingDbfReader($feeSource);
$reader->readRecords(function(array $record, int $recordNo, bool $deleted) use (&$feeRows): void {
    if (!$deleted) $feeRows[$recordNo] = $record;
}, true);
$reader->close();

$proven = [];
$reviews = [];
foreach ($targets as $recordNo => $evidence) {
    $source = $admissions[$recordNo] ?? null;
    if (!$source) {
        $reviews[] = [$evidence['roll_no'], 'Missing source admission record.'];
        continue;
    }
    $year = (int)$evidence['academic_year_no'];
    $concession = strtolower(trim((string)$evidence['source_concession']));
    $tierField = match ($concession) {
        'quarter' => "QUR_FEE{$year}",
        'half' => "HALF_FREE{$year}",
        'full' => "FULL_FREE{$year}",
        default => null,
    };
    if ($tierField === null) {
        $reviews[] = [$evidence['roll_no'], "Unsupported concession label {$evidence['source_concession']}."];
        continue;
    }
    $grossField = [1 => 'FIR_FEE', 2 => 'SEC_FEE', 3 => 'THIR_FEE'][$year];
    $sourceYear = $normal($source['YEAR_AD'] ?? $source['YEAR_ADM'] ?? '');
    $sourceTech = $normal($source['TECH'] ?? '');
    $common = $normal($source['FEE_TYPE'] ?? '') === 'COMMON';
    $direct = str_contains($normal($source['COURSE'] ?? ''), '2NDYEAR');
    $contract = $money($evidence['contract_amount']);
    $matches = [];
    foreach ($feeRows as $feeRecordNo => $fee) {
        if ($normal($fee['YEAR_AD'] ?? '') !== $sourceYear) continue;
        $feeTech = $normal($fee['TECH'] ?? '');
        if ($common ? $feeTech !== 'ALL' : !in_array($feeTech, [$sourceTech, 'ALL'], true)) continue;
        $feeDirect = str_contains($normal($fee['COURSE'] ?? ''), '2NDYEAR');
        if ($feeDirect !== $direct) continue;
        $net = $money($fee[$tierField] ?? 0);
        $gross = $money($fee[$grossField] ?? 0);
        if ($net <= 0 || $gross < $net || abs($net - $contract) > 0.009) continue;
        $matches[number_format($gross, 2, '.', '') . '|' . number_format($net, 2, '.', '')] = [
            'fee_record_no' => $feeRecordNo,
            'gross' => $gross,
            'net' => $net,
        ];
    }
    if (count($matches) !== 1) {
        $reviews[] = [$evidence['roll_no'], 'Expected one unique fee.dbf gross/net match; found ' . count($matches) . '.'];
        continue;
    }
    $match = array_values($matches)[0];
    $proven[] = [
        'student_id' => (int)$evidence['student_id'],
        'session_id' => (int)$evidence['session_id'],
        'roll_no' => $evidence['roll_no'],
        'legacy_record_no' => $recordNo,
        'academic_year_no' => $year,
        'classification' => $evidence['classification'],
        'decision' => $evidence['proposed_decision'],
        'paid_slot_count' => (int)$evidence['paid_slot_count'],
        'recurring_amount' => $evidence['recurring_amount'],
        'source_paid_total' => $money($evidence['source_paid_total']),
        'imported_paid_total' => $money($evidence['imported_paid_total']),
        'schedule_proven' => (int)$evidence['schedule_proven'],
        'concession' => ucfirst($concession),
        'gross' => $match['gross'],
        'discount' => round($match['gross'] - $match['net'], 2),
        'net' => $match['net'],
        'fee_record_no' => $match['fee_record_no'],
    ];
}

$fingerprint = array_map(static fn(array $row): array => array_values($row), $proven);
$hash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
echo "FoxPro concession-contract audit\n";
echo "Mode: READ ONLY\n";
echo 'Target records: ' . count($targets) . "\n";
echo 'Proven catalogue matches: ' . count($proven) . "\n";
echo 'Manual review: ' . count($reviews) . "\n";
echo 'Proven gross: Rs. ' . number_format(array_sum(array_column($proven, 'gross')), 2) . "\n";
echo 'Proven discount: Rs. ' . number_format(array_sum(array_column($proven, 'discount')), 2) . "\n";
echo 'Proven net: Rs. ' . number_format(array_sum(array_column($proven, 'net')), 2) . "\n";
echo "Evidence hash: {$hash}\n";
foreach (array_slice($reviews, 0, 30) as $review) echo "  REVIEW {$review[0]} | {$review[1]}\n";

$dir = dirname(__DIR__) . '/storage/backups';
$sessionIds = array_values(array_unique(array_map(
    static fn(array $row): int => (int)$row['session_id'],
    $proven ?: array_values($targets)
)));
sort($sessionIds, SORT_NUMERIC);
$path = $dir . '/foxpro_concession_contract_evidence_' . implode('-', $sessionIds) . '_' . date('Ymd_His') . '.csv';
$out = fopen($path, 'xb');
if ($out === false) throw new RuntimeException("Could not create evidence CSV: {$path}");
fputcsv($out, array_keys($proven[0] ?? [
    'student_id' => '', 'session_id' => '', 'roll_no' => '', 'legacy_record_no' => '',
    'academic_year_no' => '', 'classification' => '', 'decision' => '', 'paid_slot_count' => '',
    'recurring_amount' => '', 'source_paid_total' => '', 'imported_paid_total' => '',
    'schedule_proven' => '', 'concession' => '',
    'gross' => '', 'discount' => '', 'net' => '', 'fee_record_no' => '',
]));
foreach ($proven as $row) fputcsv($out, $row);
fclose($out);
echo "CSV: {$path}\n";
echo 'CSV SHA-256: ' . hash_file('sha256', $path) . "\n";
echo "No database records were changed.\n";
