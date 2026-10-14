<?php

/**
 * Read-only validator for an Accounts-completed fee-arrangement review CSV.
 * This tool never applies decisions or changes financial data.
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FeeArrangementReconciliationService.php';

$options = getopt('', ['institution-id:', 'session-id:', 'csv:', 'manifest:', 'help']);
if (isset($options['help'])) {
    echo "Validate fee-arrangement manual review\n\n";
    echo "php tools/validate_fee_arrangement_manual_review.php --institution-id=1 --session-id=1 --csv=PATH --manifest=PATH\n";
    exit(0);
}

$institutionId = (int)($options['institution-id'] ?? 0);
$sessionId = (int)($options['session-id'] ?? 0);
$csvPath = trim((string)($options['csv'] ?? ''));
$manifestPath = trim((string)($options['manifest'] ?? ''));
if ($institutionId <= 0 || $sessionId <= 0 || !is_file($csvPath) || !is_file($manifestPath)) {
    fwrite(STDERR, "Valid institution/session IDs and existing --csv/--manifest files are required.\n");
    exit(2);
}

$manifest = json_decode((string)file_get_contents($manifestPath), true);
if (!is_array($manifest)
    || (int)($manifest['institution_id'] ?? 0) !== $institutionId
    || (int)($manifest['session_id'] ?? 0) !== $sessionId
    || !preg_match('/^[a-f0-9]{64}$/', (string)($manifest['preview_hash'] ?? ''))) {
    fwrite(STDERR, "The review manifest is invalid or belongs to another scope.\n");
    exit(2);
}

$expectedHeaders = [
    'student_id', 'session_id', 'roll_no', 'student_name', 'review_category',
    'review_reason', 'required_evidence', 'source_preview_hash',
    'accounts_decision', 'approved_contract_net', 'recurring_amount',
    'installment_count', 'next_due_date', 'promise_due_date',
    'approval_reference', 'reviewer_notes',
];
$handle = fopen($csvPath, 'rb');
if ($handle === false) {
    fwrite(STDERR, "The review CSV could not be opened.\n");
    exit(2);
}
$headers = fgetcsv($handle);
if ($headers !== $expectedHeaders) {
    fclose($handle);
    fwrite(STDERR, "The review CSV columns do not match the controlled export schema.\n");
    exit(2);
}

$service = new FeeArrangementReconciliationService($conn, $institutionId, $sessionId);
$preview = $service->preview();
if (!hash_equals((string)$manifest['preview_hash'], (string)$preview['preview_hash'])
    || (int)($manifest['manual_review_count'] ?? -1) !== (int)$preview['review_count']) {
    fclose($handle);
    fwrite(STDERR, "Current ledger evidence differs from the exported review manifest. Export a fresh package.\n");
    exit(1);
}

$current = [];
foreach ($preview['manual_review'] as $row) {
    $current[(int)$row['student_id']] = $row;
}
$allowed = array_fill_keys($manifest['allowed_accounts_decisions'] ?? [], true);
$errors = [];
$seen = [];
$decisionCounts = [];
$rowNumber = 1;
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi'));
$validDate = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

while (($values = fgetcsv($handle)) !== false) {
    $rowNumber++;
    if (count($values) !== count($expectedHeaders)) {
        $errors[] = "Row {$rowNumber}: column count changed.";
        continue;
    }
    $row = array_combine($expectedHeaders, $values);
    $studentId = (int)$row['student_id'];
    if ($studentId <= 0 || isset($seen[$studentId])) {
        $errors[] = "Row {$rowNumber}: invalid or duplicate student_id.";
        continue;
    }
    $seen[$studentId] = true;
    $source = $current[$studentId] ?? null;
    if ($source === null
        || (int)$row['session_id'] !== $sessionId
        || $row['roll_no'] !== (string)$source['roll_no']
        || $row['student_name'] !== (string)$source['student_name']
        || $row['review_reason'] !== (string)$source['reason']
        || !hash_equals((string)$manifest['preview_hash'], $row['source_preview_hash'])) {
        $errors[] = "Row {$rowNumber}: source identity/evidence no longer matches the live review set.";
        continue;
    }

    $decision = trim($row['accounts_decision']);
    $reference = trim($row['approval_reference']);
    $notes = trim($row['reviewer_notes']);
    if (!isset($allowed[$decision])) {
        $errors[] = "Row {$rowNumber}: accounts_decision is blank or unsupported.";
        continue;
    }
    if (strlen($reference) < 3 || strlen($notes) < 5) {
        $errors[] = "Row {$rowNumber}: approval_reference and reviewer_notes are required.";
        continue;
    }
    $decisionCounts[$decision] = ($decisionCounts[$decision] ?? 0) + 1;
    if ($decision === 'keep_manual_review') {
        continue;
    }

    $contractNetRaw = trim($row['approved_contract_net']);
    $contractNet = is_numeric($contractNetRaw) ? round((float)$contractNetRaw, 2) : 0.0;
    if ($contractNet <= 0) {
        $errors[] = "Row {$rowNumber}: approved_contract_net must be a positive amount.";
        continue;
    }
    if ($decision === 'installments') {
        $recurringRaw = trim($row['recurring_amount']);
        $recurring = is_numeric($recurringRaw) ? round((float)$recurringRaw, 2) : 0.0;
        $count = filter_var($row['installment_count'], FILTER_VALIDATE_INT);
        $nextDue = trim($row['next_due_date']);
        if ($recurring <= 0 || $count === false || $count < 2 || $count > 14
            || !$validDate($nextDue) || new DateTimeImmutable($nextDue, new DateTimeZone('Asia/Karachi')) < $today) {
            $errors[] = "Row {$rowNumber}: installment amount/count/next due date is incomplete or invalid.";
        }
    } elseif ($decision === 'deferred') {
        $promiseDue = trim($row['promise_due_date']);
        if (!$validDate($promiseDue) || new DateTimeImmutable($promiseDue, new DateTimeZone('Asia/Karachi')) < $today) {
            $errors[] = "Row {$rowNumber}: promise_due_date is incomplete or in the past.";
        }
    }
}
fclose($handle);

$missing = array_diff_key($current, $seen);
if ($missing) {
    $errors[] = count($missing) . ' current manual-review student(s) are missing from the CSV.';
}
if (count($seen) !== (int)$preview['review_count']) {
    $errors[] = 'The CSV row count does not match the current manual-review count.';
}

echo "Fee-arrangement review validation (READ ONLY)\n";
echo "Institution: {$institutionId}; session: {$sessionId}\n";
echo 'Expected rows: ' . $preview['review_count'] . '; submitted unique rows: ' . count($seen) . "\n";
foreach ($decisionCounts as $decision => $count) {
    echo "  {$decision}: {$count}\n";
}
if ($errors) {
    echo 'Validation errors: ' . count($errors) . "\n";
    foreach (array_slice($errors, 0, 20) as $error) echo "  - {$error}\n";
    if (count($errors) > 20) echo '  - ... ' . (count($errors) - 20) . " more\n";
    echo "No records were changed.\n";
    exit(1);
}

$decisionFingerprint = hash_file('sha256', $csvPath);
echo "VALID: all decisions match the current evidence and required approval fields.\n";
echo "Reviewed CSV SHA-256: {$decisionFingerprint}\n";
echo "No records were changed. A separate approved apply gate is still required.\n";
