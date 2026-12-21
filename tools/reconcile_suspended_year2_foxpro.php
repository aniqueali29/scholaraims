<?php
declare(strict_types=1);

require_once __DIR__ . '/StreamingDbfReader.php';

const DEFAULT_BACKUP = __DIR__ . '/../outputs/batch-2025-import-package/non_batch_2025_year2_pre_suspend.json';
const DEFAULT_SOURCE = 'D:/jinnah/addmition.dbf';
const DEFAULT_REPORT = __DIR__ . '/../outputs/batch-2025-import-package/non_batch_2025_year2_foxpro_reconciliation.json';

function keyOf(?string $value): string
{
    $value = strtoupper(trim((string)$value));
    $value = (string)preg_replace('/[\s_]+/', '-', $value);
    $value = (string)preg_replace('/-0+([0-9]+)/', '-$1', $value);
    return (string)preg_replace('/[^A-Z0-9]/', '', $value);
}

function foxBool(?string $value): bool
{
    return in_array(strtoupper(trim((string)$value)), ['T', 'Y', '1'], true);
}

function foxDate(?string $value): ?string
{
    $value = trim((string)$value);
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return null;
    }
    return "{$m[1]}-{$m[2]}-{$m[3]}";
}

function paymentTotal(array $record): float
{
    $total = 0.0;
    for ($i = 1; $i <= 14; $i++) {
        $total += (float)($record['AMOUNT' . $i] ?? 0);
    }
    return $total;
}

$backupPath = $argv[1] ?? DEFAULT_BACKUP;
$sourcePath = $argv[2] ?? DEFAULT_SOURCE;
$reportPath = $argv[3] ?? DEFAULT_REPORT;

$backup = json_decode((string)file_get_contents($backupPath), true, flags: JSON_THROW_ON_ERROR);
$students = $backup['students'] ?? [];
if (count($students) !== 121) {
    throw new RuntimeException('Expected 121 suspended students; found ' . count($students));
}

$wanted = [];
foreach ($students as $student) {
    foreach ([$student['roll_no'] ?? '', $student['old_roll_no'] ?? ''] as $roll) {
        $key = keyOf((string)$roll);
        if ($key !== '') {
            $wanted[$key][(int)$student['id']] = true;
        }
    }
}

$matches = [];
$reader = new StreamingDbfReader($sourcePath);
$stats = $reader->readRecords(function (array $record, int $recordNo, bool $physicalDeleted) use (&$matches, $wanted): void {
    $matchedIds = [];
    foreach (['OLD_ROLL_N', 'ROLL_NO'] as $field) {
        $key = keyOf($record[$field] ?? '');
        foreach (array_keys($wanted[$key] ?? []) as $studentId) {
            $matchedIds[(int)$studentId] = true;
        }
    }
    foreach (array_keys($matchedIds) as $studentId) {
        $matches[$studentId][] = [
            'record_no' => $recordNo,
            'physical_deleted' => $physicalDeleted,
            'roll_no' => trim((string)($record['ROLL_NO'] ?? '')),
            'old_roll_no' => trim((string)($record['OLD_ROLL_N'] ?? '')),
            'name' => trim((string)($record['NAME'] ?? '')),
            'father_name' => trim((string)($record['F_NAME'] ?? '')),
            'year_admission' => trim((string)($record['YEAR_ADM'] ?? '')),
            'class' => trim((string)($record['CLASS'] ?? '')),
            'technology' => trim((string)($record['TECH'] ?? '')),
            'check' => foxBool($record['CHECK'] ?? ''),
            'business_deleted' => foxBool($record['DELETE'] ?? ''),
            'deletion_date' => foxDate($record['DEL_DATE'] ?? ''),
            'status' => trim((string)($record['STATUS'] ?? '')),
            'vacancy_status' => trim((string)($record['VAC_STATUS'] ?? '')),
            'remarks' => trim((string)($record['REM'] ?? '')),
            'payment_total' => paymentTotal($record),
            'concession' => trim((string)($record['CONCESSION'] ?? '')),
        ];
    }
}, true);
$reader->close();

$report = [
    'generated_at' => date(DATE_ATOM),
    'source' => str_replace('\\', '/', $sourcePath),
    'source_sha256' => hash_file('sha256', $sourcePath),
    'backup' => str_replace('\\', '/', realpath($backupPath) ?: $backupPath),
    'dbf_stats' => $stats,
    'summary' => ['students' => count($students), 'unique_match' => 0, 'multiple_match' => 0, 'no_match' => 0, 'active' => 0, 'cancelled' => 0, 'manual_review' => 0],
    'students' => [],
];

foreach ($students as $student) {
    $studentId = (int)$student['id'];
    $candidates = $matches[$studentId] ?? [];
    $decision = 'manual_review';
    $reason = '';
    $chosen = null;
    if (count($candidates) === 0) {
        $report['summary']['no_match']++;
        $reason = 'No exact current/old roll match in addmition.dbf.';
    } elseif (count($candidates) > 1) {
        $report['summary']['multiple_match']++;
        $reason = 'Multiple exact roll matches require successor/history review.';
    } else {
        $report['summary']['unique_match']++;
        $chosen = $candidates[0];
        $nameMatches = keyOf($student['name'] ?? '') === keyOf($chosen['name'] ?? '');
        $fatherMatches = keyOf($student['father_name'] ?? '') === keyOf($chosen['father_name'] ?? '');
        if (!$nameMatches || !$fatherMatches) {
            $reason = 'Roll matches but student/father identity does not match exactly.';
        } elseif ($chosen['physical_deleted']) {
            $reason = 'FoxPro row is physically deleted; preserve for manual review.';
        } elseif ($chosen['business_deleted']) {
            $decision = 'cancelled';
            $reason = 'FoxPro DELETE=true is explicit business cancellation evidence.';
        } elseif ($chosen['name'] === '') {
            $reason = 'FoxPro slot is blank/vacated.';
        } else {
            $decision = 'active';
            $reason = 'Unique identity-confirmed FoxPro record with DELETE=false.';
        }
    }
    $report['summary'][$decision]++;
    $report['students'][] = [
        'student_id' => $studentId,
        'portal_roll_no' => $student['roll_no'] ?? null,
        'portal_old_roll_no' => $student['old_roll_no'] ?? null,
        'portal_name' => $student['name'] ?? null,
        'portal_father_name' => $student['father_name'] ?? null,
        'decision' => $decision,
        'reason' => $reason,
        'chosen_source' => $chosen,
        'candidates' => $candidates,
    ];
}

file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . PHP_EOL);
echo json_encode($report['summary'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
echo 'Report: ' . str_replace('\\', '/', realpath($reportPath) ?: $reportPath) . PHP_EOL;
