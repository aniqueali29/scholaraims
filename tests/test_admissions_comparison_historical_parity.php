<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsComparisonService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

$passed = 0;
$failed = 0;

function historicalParityAssert(bool $condition, string $message): void {
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
}

function historicalSessionId(mysqli $conn, int $institutionId, string $name): int {
    $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? AND (session_name = ? OR name = ?) ORDER BY id LIMIT 1');
    $stmt->bind_param('iss', $institutionId, $name, $name);
    $stmt->execute();
    $id = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    return $id;
}

$institutionId = 1;
$previousSessionId = historicalSessionId($conn, $institutionId, '2025-2026');
$currentSessionId = historicalSessionId($conn, $institutionId, '2026-2027');
historicalParityAssert($previousSessionId > 0 && $currentSessionId > 0, 'Reviewed academic sessions are available');

$expected = [
    'Artificial Intelligence|Morning' => [0, 33],
    'Artificial Intelligence|Evening' => [0, 0],
    'Bio Medical|Morning' => [0, 0],
    'Bio Medical|Evening' => [0, 0],
    'C.I.T|Morning' => [63, 37],
    'C.I.T|Evening' => [0, 0],
    'Chemical|Morning' => [16, 7],
    'Chemical|Evening' => [0, 0],
    'Civil|Morning' => [47, 25],
    'Civil|Evening' => [4, 0],
    'Electrical|Morning' => [120, 77],
    'Electrical|Evening' => [5, 0],
    'Electronics|Morning' => [43, 27],
    'Electronics|Evening' => [2, 0],
    'Mechanical|Morning' => [152, 71],
    'Mechanical|Evening' => [13, 1],
    'R.A.C.T|Morning' => [76, 31],
    'R.A.C.T|Evening' => [6, 0],
    'Software|Morning' => [161, 58],
    'Software|Evening' => [4, 0],
    'Telecom|Morning' => [0, 0],
    'Telecom|Evening' => [0, 0],
];
$params = [
    'current_session_id' => $currentSessionId,
    'comparison_session_id' => $previousSessionId,
    'mode' => 'full_session',
    'status_scope' => 'confirmed',
    'technology_id' => 0,
    'shift' => 'all',
    'admission_type' => 'all',
];
$service = new AdmissionsComparisonService($conn, $institutionId, $currentSessionId, new DateTimeZone('Asia/Karachi'));
$report = $service->build($params);

$actual = [];
foreach ($report['rows'] as $row) {
    $actual[$row['technology_name'] . '|' . $row['shift']] = [(int)$row['previous_count'], (int)$row['current_count']];
}
ksort($actual);
ksort($expected);
historicalParityAssert(count($actual) === 22, 'Production service returns all 22 approved technology/shift rows including zeros');
foreach ($expected as $key => $counts) {
    historicalParityAssert(($actual[$key] ?? null) === $counts, "{$key} matches the reviewed FoxPro values");
}
historicalParityAssert($report['totals']['previous_count'] === 712, 'Previous intake total matches the deduplicated reviewed total of 712');
historicalParityAssert($report['totals']['current_count'] === 367, 'Current intake total matches the reviewed 2026-2027 total of 367');
historicalParityAssert($report['metadata']['comparison_cutoff'] === '2026-06-30', 'Previous intake uses its completed session cutoff');
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
historicalParityAssert($report['metadata']['current_cutoff'] === $today, 'Current intake reports today as the actual snapshot cutoff');
historicalParityAssert($report['metadata']['mode_label'] === 'Completed prior session vs current intake to date', 'Ongoing intake is not labelled as a completed session');

$preview = new PreviewService($conn, $institutionId, $currentSessionId, new DateTimeZone('Asia/Karachi'));
$csv = $preview->resolvePreviewData('admissions_comparison', 'csv', $params, 'Jinnah Polytechnic Institute');
$pdf = $preview->resolvePreviewData('admissions_comparison', 'pdf', $params, 'Jinnah Polytechnic Institute');
$csvDetails = array_values(array_filter($csv['rows'], static fn(array $row): bool => $row['row_type'] === 'Detail'));
$pdfDetails = array_values(array_filter($pdf['rows'], static fn(array $row): bool => $row['row_type'] === 'Detail'));
$csvTotal = array_values(array_filter($csv['rows'], static fn(array $row): bool => $row['row_type'] === 'Overall total'));
historicalParityAssert($csvDetails === $pdfDetails && count($csvDetails) === 22, 'CSV and printable previews preserve the exact service matrix');
historicalParityAssert(count($csvTotal) === 1 && $csvTotal[0]['previous_count'] === 712 && $csvTotal[0]['current_count'] === 367, 'Export overall total matches the screen service result');
historicalParityAssert($csv['metrics'] === $report['totals'] && $pdf['metrics'] === $report['totals'], 'Screen, CSV, and printable metrics reconcile without recalculation');

echo "\nHistorical admissions comparison parity: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
