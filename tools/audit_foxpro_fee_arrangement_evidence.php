<?php
declare(strict_types=1);

/**
 * Read-only FoxPro evidence audit for a hashed manual-review package.
 * No ScholarAIMS or FoxPro records are changed.
 *
 * Usage:
 *   php tools/audit_foxpro_fee_arrangement_evidence.php \
 *     --institution-id=1 --session-id=1 \
 *     --review-file=storage/backups/fee_arrangement_manual_review_1_1_....csv
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/StreamingDbfReader.php';
require_once __DIR__ . '/../includes/FoxProFeeArrangementEvidenceService.php';

$options = getopt('', ['institution-id:', 'session-id:', 'review-file:', 'source::']);
$institutionId = (int)($options['institution-id'] ?? 0);
$sessionId = (int)($options['session-id'] ?? 0);
$reviewFile = (string)($options['review-file'] ?? '');
$config = require __DIR__ . '/migration_config.php';
$source = (string)($options['source'] ?? (rtrim((string)$config['source_directory'], '\\/') . DIRECTORY_SEPARATOR . 'addmition.dbf'));

if ($institutionId <= 0 || $sessionId <= 0 || !is_file($reviewFile) || !is_file($source)) {
    fwrite(STDERR, "Pass positive --institution-id and --session-id plus valid --review-file and --source paths.\n");
    exit(1);
}

$handle = fopen($reviewFile, 'rb');
if (!$handle) throw new RuntimeException('Could not open the review CSV.');
$header = fgetcsv($handle);
$required = ['student_id', 'session_id', 'roll_no', 'student_name', 'review_category', 'review_reason', 'source_preview_hash'];
if (!$header || array_diff($required, $header)) throw new RuntimeException('The review CSV has an unsupported header.');
$reviewRows = [];
while (($values = fgetcsv($handle)) !== false) {
    if (count($values) !== count($header)) throw new RuntimeException('Malformed review CSV row.');
    $row = array_combine($header, $values);
    if ((int)$row['session_id'] !== $sessionId) throw new RuntimeException('The review CSV contains a different session.');
    $reviewRows[(int)$row['student_id']] = $row;
}
fclose($handle);

$sourceLink = $conn->prepare("SELECT DISTINCT legacy_record_no
    FROM student_admissions
    WHERE institution_id = ? AND student_id = ?
      AND legacy_source = 'addmition.dbf' AND legacy_record_no IS NOT NULL
    ORDER BY legacy_record_no");
$targetYear = $conn->prepare("SELECT DISTINCT COALESCE(ac.academic_year_no,
        CASE WHEN sa.class_name LIKE '%3%' OR sa.class_name LIKE '%Third%' THEN 3
             WHEN sa.class_name LIKE '%2%' OR sa.class_name LIKE '%Second%' THEN 2 ELSE 1 END) AS year_no
    FROM student_admissions sa
    LEFT JOIN academic_classes ac
      ON ac.id = sa.academic_class_id AND ac.institution_id = sa.institution_id
    WHERE sa.institution_id = ? AND sa.student_id = ? AND sa.academic_session_id = ?
    ORDER BY year_no");
$studentIdentity = $conn->prepare('SELECT roll_no, name FROM students WHERE institution_id = ? AND id = ?');
$assignments = $conn->prepare("SELECT fp.plan_type, COUNT(*) AS row_count,
        SUM(a.contract_net_amount IS NOT NULL) AS snapshotted_count
    FROM student_fee_plan_assignments a
    JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
    WHERE a.institution_id = ? AND a.student_id = ? AND a.session_id <=> ? AND a.status = 'active'
    GROUP BY fp.plan_type");

$links = [];
$years = [];
$identities = [];
$assignmentShapes = [];
$importedByStudent = [];
$wantedRecords = [];
$legacyPayments = [];
$paymentQuery = $conn->prepare("SELECT p.student_id, p.amount, p.status, p.transaction_ref,
        i.id AS invoice_id, i.academic_year_no, i.total_amount AS invoice_total,
        i.paid_amount AS invoice_paid, i.status AS invoice_status
    FROM fee_payments p
    JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
    WHERE p.institution_id = ? AND p.transaction_ref LIKE 'ADM-P-%-INS%'
    ORDER BY p.id");
$paymentQuery->bind_param('i', $institutionId);
$paymentQuery->execute();
foreach ($paymentQuery->get_result()->fetch_all(MYSQLI_ASSOC) as $payment) {
    if (!preg_match('/^ADM-P-(\d+)-INS(\d+)(?:-|$)/i', (string)$payment['transaction_ref'], $match)) continue;
    $legacyPayments[(int)$payment['student_id']][(int)$match[1]][(int)$match[2]][] = $payment;
}
$paymentQuery->close();
foreach ($reviewRows as $studentId => $review) {
    $sourceLink->bind_param('ii', $institutionId, $studentId);
    $sourceLink->execute();
    $links[$studentId] = array_map('intval', array_column($sourceLink->get_result()->fetch_all(MYSQLI_ASSOC), 'legacy_record_no'));
    foreach ($links[$studentId] as $recordNo) $wantedRecords[$recordNo] = true;

    $targetYear->bind_param('iii', $institutionId, $studentId, $sessionId);
    $targetYear->execute();
    $years[$studentId] = array_map('intval', array_column($targetYear->get_result()->fetch_all(MYSQLI_ASSOC), 'year_no'));

    $studentIdentity->bind_param('ii', $institutionId, $studentId);
    $studentIdentity->execute();
    $identities[$studentId] = $studentIdentity->get_result()->fetch_assoc() ?: [];

    $bySlot = [];
    foreach ($links[$studentId] as $recordNo) {
        foreach ($legacyPayments[$studentId][$recordNo] ?? [] as $slot => $slotPayments) {
            foreach ($slotPayments as $payment) $bySlot[(int)$slot][] = $payment;
        }
    }
    $importedByStudent[$studentId] = $bySlot;

    $assignments->bind_param('iii', $institutionId, $studentId, $sessionId);
    $assignments->execute();
    $assignmentShapes[$studentId] = $assignments->get_result()->fetch_all(MYSQLI_ASSOC);
}

$records = [];
$reader = new StreamingDbfReader($source);
$readerStats = $reader->readRecords(function(array $record, int $recordNo, bool $deleted) use (&$records, $wantedRecords): void {
    if (!$deleted && isset($wantedRecords[$recordNo])) $records[$recordNo] = $record;
}, true);
$reader->close();

$normal = static fn(string $value): string => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value)));
$classifier = new FoxProFeeArrangementEvidenceService();
$results = [];
$counts = [];
foreach ($reviewRows as $studentId => $review) {
    $linkRows = array_values(array_unique($links[$studentId] ?? []));
    $yearRows = array_values(array_unique($years[$studentId] ?? []));
    $errors = [];
    if (count($linkRows) !== 1) $errors[] = 'Expected exactly one distinct FoxPro source record link.';
    if (count($yearRows) !== 1 || !in_array($yearRows[0] ?? 0, [1, 2, 3], true)) $errors[] = 'Expected exactly one target academic year.';
    $recordNo = $linkRows[0] ?? 0;
    $record = $records[$recordNo] ?? null;
    if (!$record) $errors[] = 'Linked active FoxPro record was not found.';
    $identity = $identities[$studentId] ?? [];
    if ($record && $normal((string)($record['NAME'] ?? '')) !== $normal((string)($identity['name'] ?? ''))) {
        $errors[] = 'FoxPro and ScholarAIMS student names do not match.';
    }

    $evidence = $record && isset($yearRows[0])
        ? $classifier->analyze($record, (int)$yearRows[0], $importedByStudent[$studentId] ?? [])
        : $classifier->analyze([], 0, []);
    $errors = array_merge($errors, $evidence['errors']);
    $classification = $errors ? 'identity_or_import_mismatch' : $evidence['classification'];
    $counts[$classification] = ($counts[$classification] ?? 0) + 1;
    $shape = $assignmentShapes[$studentId] ?? [];
    $results[] = [
        'student_id' => $studentId,
        'session_id' => $sessionId,
        'roll_no' => $review['roll_no'],
        'student_name' => $review['student_name'],
        'review_category' => $review['review_category'],
        'legacy_record_no' => $recordNo ?: null,
        'academic_year_no' => $yearRows[0] ?? null,
        'classification' => $classification,
        'proposed_decision' => $errors ? null : $evidence['proposed_decision'],
        'contract_amount' => $evidence['contract_amount'],
        'source_paid_total' => $evidence['source_paid_total'],
        'imported_paid_total' => $evidence['imported_paid_total'],
        'refund_total' => $evidence['refund_total'],
        'outstanding_amount' => $evidence['outstanding_amount'],
        'paid_slot_count' => $evidence['source_paid_slot_count'],
        'paid_slots' => implode('|', $evidence['source_paid_slots']),
        'recurring_amount' => $evidence['recurring_amount'],
        'schedule_proven' => $evidence['schedule_proven'] ? 1 : 0,
        'source_concession' => $evidence['source_concession'],
        'source_remark' => $evidence['source_remark'],
        'active_assignment_shape' => implode('|', array_map(
            static fn(array $row): string => $row['plan_type'] . ':' . $row['row_count'] . ':snap=' . $row['snapshotted_count'],
            $shape
        )),
        'errors' => implode(' ', array_values(array_unique($errors))),
    ];
}

ksort($counts);
$fingerprintRows = array_map(static fn(array $row): array => [
    $row['student_id'], $row['legacy_record_no'], $row['academic_year_no'], $row['classification'],
    $row['proposed_decision'], $row['contract_amount'], $row['source_paid_total'],
    $row['outstanding_amount'], $row['paid_slots'], $row['errors'],
], $results);
$evidenceHash = hash('sha256', json_encode($fingerprintRows, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
$stamp = date('Ymd_His');
$outputDir = __DIR__ . '/../storage/backups';
if (!is_dir($outputDir) && !mkdir($outputDir, 0750, true) && !is_dir($outputDir)) {
    throw new RuntimeException('Could not create the evidence output directory.');
}
$base = "foxpro_fee_arrangement_evidence_{$institutionId}_{$sessionId}_{$stamp}";
$csvPath = $outputDir . '/' . $base . '.csv';
$jsonPath = $outputDir . '/' . $base . '.json';
$csv = fopen($csvPath, 'wb');
if (!$csv) throw new RuntimeException('Could not create the evidence CSV.');
if ($results) {
    fputcsv($csv, array_keys($results[0]));
    foreach ($results as $row) fputcsv($csv, array_values($row));
}
fclose($csv);
$manifest = [
    'generated_at' => date(DATE_ATOM),
    'mode' => 'read_only',
    'institution_id' => $institutionId,
    'session_id' => $sessionId,
    'review_file' => realpath($reviewFile),
    'review_sha256' => hash_file('sha256', $reviewFile),
    'foxpro_source' => realpath($source),
    'foxpro_sha256' => hash_file('sha256', $source),
    'foxpro_records_read' => $readerStats,
    'row_count' => count($results),
    'classifications' => $counts,
    'evidence_hash' => $evidenceHash,
    'csv_file' => basename($csvPath),
    'csv_sha256' => hash_file('sha256', $csvPath),
    'rule' => 'This is evidence only. It does not authorize or apply financial changes.',
];
file_put_contents($jsonPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

echo "FoxPro fee-arrangement evidence audit\n";
echo "Mode: READ ONLY\n";
echo "Rows: " . count($results) . "\n";
foreach ($counts as $name => $count) echo "  {$name}: {$count}\n";
echo "Evidence hash: {$evidenceHash}\n";
echo "CSV: {$csvPath}\n";
echo "Manifest: {$jsonPath}\n";
echo "No database records were changed.\n";
