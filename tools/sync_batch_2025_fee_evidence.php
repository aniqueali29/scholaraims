<?php
declare(strict_types=1);

/**
 * Syncs management-approved Batch-2025 Year-2/Year-3 fee evidence.
 *
 * This intentionally does not touch students, admissions, invoices, payments,
 * ledger entries, or Year-1 evidence. Ambiguous/missing/duplicate students are
 * excluded. Execute mode requires an exact preview hash and verified backup.
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

$appEnvPath = EnvLoader::getEnvPath(__DIR__ . '/../.env');
if ($appEnvPath) EnvLoader::load($appEnvPath);

const BATCH2025_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const BATCH2025_DIR = __DIR__ . '/../outputs/batch-2025-import-package';
const BATCH2025_RESOLVED_DUPLICATES = ['25-DAE-CVL-E-R-4' => 686];

function batchFail(string $message, ?mysqli $db = null): never
{
    if ($db) {
        try { $db->rollback(); } catch (Throwable) {}
    }
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function batchCsv(string $path): array
{
    $handle = fopen($path, 'rb');
    if (!$handle) batchFail("Cannot read {$path}");
    $headers = fgetcsv($handle);
    if (!$headers) batchFail("No CSV header in {$path}");
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    $rows = [];
    while (($values = fgetcsv($handle)) !== false) {
        if (count($values) !== count($headers)) batchFail("Malformed CSV row in {$path}");
        $rows[] = array_combine($headers, $values);
    }
    fclose($handle);
    return $rows;
}

function batchEnv(string $path): array
{
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) batchFail("Cannot read credential file: {$path}");
    $env = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        $env[trim($key)] = $value;
    }
    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
        if (trim((string)($env[$key] ?? '')) === '') batchFail("Missing {$key} in credential file.");
    }
    return $env;
}

function batchMoney(mixed $value): float
{
    return round((float)$value, 2);
}

function batchSameMoney(mixed $a, mixed $b): bool
{
    return abs(batchMoney($a) - batchMoney($b)) < 0.005;
}

$options = getopt('', [
    'env::', 'institution-id::', 'expected-count::', 'expected-hash::',
    'backup-file::', 'backup-sha256::', 'execute',
]);
$execute = array_key_exists('execute', $options);
$env = batchEnv((string)($options['env'] ?? BATCH2025_ENV));
$institutionId = (int)($options['institution-id'] ?? ($env['DB_INSTITUTION_ID'] ?? 1));
if ($institutionId <= 0) batchFail('Institution ID must be positive.');

$students = batchCsv(BATCH2025_DIR . '/batch_2025_students.csv');
$payments = batchCsv(BATCH2025_DIR . '/batch_2025_payments.csv');
$reconciliation = batchCsv(BATCH2025_DIR . '/live_reconciliation.csv');
$cleanupMappings = batchCsv(BATCH2025_DIR . '/legacy_cleanup_matches.csv');
$manifest = json_decode((string)file_get_contents(BATCH2025_DIR . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$sourceHash = strtolower((string)($manifest['source_sha256'] ?? ''));
if (!preg_match('/^[a-f0-9]{64}$/', $sourceHash)) batchFail('Manifest source hash is invalid.');

$sourceByIndex = [];
$rollCounts = [];
foreach ($students as $row) {
    $index = (int)$row['source_record_index'];
    $sourceByIndex[$index] = $row;
    $roll = (string)$row['roll_no'];
    $rollCounts[$roll] = ($rollCounts[$roll] ?? 0) + 1;
}
$paymentsByIndexYear = [];
foreach ($payments as $row) {
    $paymentsByIndexYear[(int)$row['source_record_index']][(int)$row['academic_year_no']][] = $row;
}

$eligible = [];
$allowedStatuses = ['MATCHED_NO_DIFFERENCE', 'FEE_DIFFERENCE', 'MISSING_LEGACY_YEAR'];
foreach ($reconciliation as $row) {
    $index = (int)$row['source_record_index'];
    $roll = (string)$row['roll_no'];
    if ((int)$row['candidate_count'] !== 1 || (int)$row['student_id'] <= 0) continue;
    $resolvedDuplicate = (BATCH2025_RESOLVED_DUPLICATES[$roll] ?? 0) === $index;
    if (!in_array((string)$row['reconciliation_status'], $allowedStatuses, true) && !$resolvedDuplicate) continue;
    if ((($rollCounts[$roll] ?? 0) !== 1 && !$resolvedDuplicate) || !isset($sourceByIndex[$index])) continue;
    $eligible[$index] = ['student_id' => (int)$row['student_id'], 'roll_no' => $roll] + $sourceByIndex[$index];
}
$cleanupIndexes = [];
foreach ($cleanupMappings as $mapping) {
    $index = (int)$mapping['source_record_index'];
    $studentId = (int)$mapping['preserved_student_id'];
    if (($mapping['decision'] ?? '') !== 'EXACT_STUDENT_ID_MAP'
        || ($mapping['current_student_exists'] ?? '') !== 'YES'
        || strtolower((string)($mapping['current_status'] ?? '')) !== 'active'
        || $studentId <= 0 || !isset($sourceByIndex[$index])) {
        batchFail("Unsafe cleanup mapping at source record {$index}.");
    }
    if (isset($cleanupIndexes[$index]) || isset($eligible[$index])) batchFail("Duplicate cleanup mapping at source record {$index}.");
    $cleanupIndexes[$index] = true;
    $eligible[$index] = ['student_id' => $studentId, 'roll_no' => (string)$sourceByIndex[$index]['roll_no']] + $sourceByIndex[$index];
}
if (count($cleanupIndexes) !== 36) batchFail('Safety check failed: expected 36 exact cleanup mappings, found ' . count($cleanupIndexes) . '.');
if (count($eligible) !== 725) batchFail('Safety check failed: expected all 725 unique/resolved students, found ' . count($eligible) . '.');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect((string)$env['DB_HOST'], (string)$env['DB_USER'], (string)$env['DB_PASS'], (string)$env['DB_NAME'], (int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
if (!$execute) $db->query('SET SESSION TRANSACTION READ ONLY');
$db->begin_transaction($execute ? 0 : MYSQLI_TRANS_START_READ_ONLY);

try {
    $institutionStmt = $db->prepare('SELECT id FROM institutions WHERE id = ?');
    $institutionStmt->bind_param('i', $institutionId);
    $institutionStmt->execute();
    if (!$institutionStmt->get_result()->fetch_assoc()) batchFail("Institution {$institutionId} does not exist.", $db);
    $institutionStmt->close();

    $studentIds = array_values(array_unique(array_column($eligible, 'student_id')));
    if (count($studentIds) !== count($eligible)) batchFail('Safety check failed: multiple Excel rows map to one live student.', $db);

    $existingYears = [];
    $existingSlots = [];
    $fallback = [];
    foreach (array_chunk($studentIds, 150) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $types = 'i' . str_repeat('i', count($chunk));
        $params = array_merge([$institutionId], $chunk);

        $stmt = $db->prepare("SELECT * FROM fee_legacy_year_balances WHERE institution_id = ? AND student_id IN ({$marks}) ORDER BY id");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $sid = (int)$row['student_id'];
            $year = (int)$row['academic_year_no'];
            $fallback[$sid] = $row;
            if (in_array($year, [2, 3], true)) $existingYears[$sid][$year] = $row;
        }
        $stmt->close();

        $stmt = $db->prepare("SELECT * FROM fee_legacy_installments WHERE institution_id = ? AND student_id IN ({$marks}) ORDER BY id");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $sid = (int)$row['student_id'];
            $slot = (int)$row['installment_no'];
            if (in_array($slot, [4, 5, 6, 11, 7, 8, 9, 12], true)) $existingSlots[$sid][$slot] = $row;
            if (!isset($fallback[$sid])) $fallback[$sid] = $row;
        }
        $stmt->close();
    }
    $yearPlans = [];
    $slotPlans = [];
    $slotMap = [2 => [4, 5, 6, 11], 3 => [7, 8, 9, 12]];
    foreach ($eligible as $index => $source) {
        $sid = (int)$source['student_id'];
        foreach ([2, 3] as $year) {
            $target = [
                'annual_ceiling' => batchMoney($source["year{$year}_fee"]),
                'recorded_paid' => batchMoney($source["year{$year}_paid"]),
                'retained_credit' => 0.0,
                'balance_amount' => batchMoney($source["year{$year}_balance"]),
            ];
            $current = $existingYears[$sid][$year] ?? null;
            $changed = !$current;
            if ($current) {
                foreach ($target as $column => $value) {
                    if (!batchSameMoney($current[$column], $value)) { $changed = true; break; }
                }
            }
            if ($changed) $yearPlans[] = compact('sid', 'index', 'year', 'source', 'target', 'current');

            $yearPayments = $paymentsByIndexYear[$index][$year] ?? [];
            foreach ($slotMap[$year] as $position => $slot) {
                $payment = $yearPayments[$position] ?? null;
                $date = $payment && (int)$payment['date_issue'] === 0 && trim((string)$payment['payment_date']) !== ''
                    ? (string)$payment['payment_date'] : null;
                $amount = $payment ? batchMoney($payment['amount']) : 0.0;
                $targetSlot = [
                    'academic_year_no' => $year,
                    'legacy_date' => $date,
                    'challan_number' => $payment && trim((string)$payment['voucher_no']) !== '' ? trim((string)$payment['voucher_no']) : null,
                    'paid_flag' => $amount > 0 ? 1 : 0,
                    'paid_amount' => $amount,
                    'payment_date' => $date,
                    'payment_time' => null,
                    'cashier_code' => $amount > 0 ? 'BATCH2025_EXCEL' : null,
                ];
                $currentSlot = $existingSlots[$sid][$slot] ?? null;
                $slotChanged = !$currentSlot;
                if ($currentSlot) {
                    foreach ($targetSlot as $column => $value) {
                        $same = $column === 'paid_amount' ? batchSameMoney($currentSlot[$column], $value) : ((string)($currentSlot[$column] ?? '') === (string)($value ?? ''));
                        if (!$same) { $slotChanged = true; break; }
                    }
                }
                if ($slotChanged) $slotPlans[] = compact('sid', 'index', 'year', 'slot', 'source', 'targetSlot', 'currentSlot');
            }
        }
    }

    $backup = [
        'created_at_utc' => gmdate('c'),
        'institution_id' => $institutionId,
        'source_sha256' => $sourceHash,
        'eligible_students' => count($eligible),
        'existing_year_rows' => array_values(array_merge(...array_map('array_values', $existingYears ?: [[]]))),
        'existing_installment_rows' => array_values(array_merge(...array_map('array_values', $existingSlots ?: [[]]))),
    ];
    $backupPath = BATCH2025_DIR . '/batch_2025_pre_sync_backup.json';
    $backupJson = json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    if (!$execute && file_put_contents($backupPath, $backupJson) === false) batchFail('Unable to write backup file.', $db);

    $fingerprint = [
        'institution_id' => $institutionId,
        'source_sha256' => $sourceHash,
        'eligible_students' => count($eligible),
        'year_plans' => $yearPlans,
        'slot_plans' => $slotPlans,
    ];
    $previewHash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
    $changeCount = count($yearPlans) + count($slotPlans);

    echo "Batch-2025 Year-2/Year-3 evidence sync\n";
    echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN') . "\n";
    echo 'Eligible matched students: ' . count($eligible) . "\n";
    echo 'Annual rows changing: ' . count($yearPlans) . "\n";
    echo 'Installment rows changing: ' . count($slotPlans) . "\n";
    echo "Total changes: {$changeCount}\n";
    echo "Preview hash: {$previewHash}\n";

    if (!$execute) {
        $db->rollback();
        echo "Backup: {$backupPath}\n";
        echo 'Backup SHA-256: ' . hash_file('sha256', $backupPath) . "\n";
        echo "Dry run complete; no database data changed.\n";
        exit(0);
    }

    $expectedCount = (int)($options['expected-count'] ?? -1);
    $expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
    $backupFile = (string)($options['backup-file'] ?? '');
    $backupHash = strtolower(trim((string)($options['backup-sha256'] ?? '')));
    if ($expectedCount !== $changeCount || !hash_equals($previewHash, $expectedHash)) batchFail('Preview count/hash mismatch; nothing was written.', $db);
    if (!is_file($backupFile) || !preg_match('/^[a-f0-9]{64}$/', $backupHash) || !hash_equals($backupHash, hash_file('sha256', $backupFile))) {
        batchFail('Verified backup file/hash required; nothing was written.', $db);
    }

    $updateYear = $db->prepare('UPDATE fee_legacy_year_balances SET annual_ceiling=?, recorded_paid=?, retained_credit=?, balance_amount=?, imported_at=CURRENT_TIMESTAMP WHERE id=? AND institution_id=? AND student_id=?');
    $insertYear = $db->prepare('INSERT INTO fee_legacy_year_balances (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, academic_year_no, annual_ceiling, recorded_paid, retained_credit, balance_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($yearPlans as $plan) {
        $t = $plan['target'];
        if ($plan['current']) {
            $id = (int)$plan['current']['id'];
            $sid = (int)$plan['sid'];
            $updateYear->bind_param('ddddiii', $t['annual_ceiling'], $t['recorded_paid'], $t['retained_credit'], $t['balance_amount'], $id, $institutionId, $sid);
            $updateYear->execute();
            if ($updateYear->affected_rows !== 1) batchFail("Annual row {$id} was not updated exactly once.", $db);
        } else {
            $sid = (int)$plan['sid'];
            $recordIndex = (int)$plan['index'];
            $roll = (string)$plan['source']['roll_no'];
            $year = (int)$plan['year'];
            $insertYear->bind_param('iisisidddd', $institutionId, $sid, $sourceHash, $recordIndex, $roll, $year, $t['annual_ceiling'], $t['recorded_paid'], $t['retained_credit'], $t['balance_amount']);
            $insertYear->execute();
        }
    }

    $updateSlot = $db->prepare('UPDATE fee_legacy_installments SET academic_year_no=?, legacy_date=?, challan_number=?, paid_flag=?, paid_amount=?, payment_date=?, payment_time=?, cashier_code=?, imported_at=CURRENT_TIMESTAMP WHERE id=? AND institution_id=? AND student_id=?');
    $insertSlot = $db->prepare('INSERT INTO fee_legacy_installments (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, installment_no, academic_year_no, legacy_date, challan_number, paid_flag, paid_amount, payment_date, payment_time, cashier_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($slotPlans as $plan) {
        $t = $plan['targetSlot'];
        $sid = (int)$plan['sid'];
        if ($plan['currentSlot']) {
            $id = (int)$plan['currentSlot']['id'];
            $updateSlot->bind_param('issidsssiii', $t['academic_year_no'], $t['legacy_date'], $t['challan_number'], $t['paid_flag'], $t['paid_amount'], $t['payment_date'], $t['payment_time'], $t['cashier_code'], $id, $institutionId, $sid);
            $updateSlot->execute();
            if ($updateSlot->affected_rows !== 1) batchFail("Installment row {$id} was not updated exactly once.", $db);
        } else {
            $recordIndex = (int)$plan['index'];
            $roll = (string)$plan['source']['roll_no'];
            $slot = (int)$plan['slot'];
            $insertSlot->bind_param('iisisiissidsss', $institutionId, $sid, $sourceHash, $recordIndex, $roll, $slot, $t['academic_year_no'], $t['legacy_date'], $t['challan_number'], $t['paid_flag'], $t['paid_amount'], $t['payment_date'], $t['payment_time'], $t['cashier_code']);
            $insertSlot->execute();
        }
    }

    $audit = new AuditEventService($db);
    $auditOk = $audit->record([
        'institution_id' => $institutionId,
        'actor_category' => 'admin',
        'actor_name' => 'Management Excel Import',
        'actor_email' => 'management-import@local',
        'action_code' => 'FEE_HISTORY_IMPORTED',
        'target_type' => 'import',
        'target_id' => substr($sourceHash, 0, 16),
        'summary' => 'Imported Batch-2025 Year-2/Year-3 management fee evidence',
        'details' => "Applied {$changeCount} audit-only evidence changes for all 725 unique/resolved students; source {$sourceHash}; preview {$previewHash}",
        'changes' => ['annual_rows' => count($yearPlans), 'installment_rows' => count($slotPlans), 'excluded_rows' => 1],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'ScholarAIMS CLI',
        'idempotency_key' => 'batch2025-y2y3-' . substr($sourceHash, 0, 16) . '-' . substr($previewHash, 0, 16),
    ]);
    if (!$auditOk) batchFail('Canonical audit event failed; all changes rolled back.', $db);

    $legacyLog = $db->prepare('INSERT INTO admin_logs (institution_id, admin_email, action, details, ip_address) VALUES (?, ?, ?, ?, ?)');
    $email = 'management-import@local';
    $action = 'FEE_HISTORY_IMPORTED';
    $details = "Batch-2025 Year-2/Year-3 evidence: {$changeCount} changes, preview {$previewHash}";
    $ip = '127.0.0.1';
    $legacyLog->bind_param('issss', $institutionId, $email, $action, $details, $ip);
    $legacyLog->execute();

    $db->commit();
    echo "Sync committed. Students, invoices, payments, ledgers, and Year-1 evidence were unchanged.\n";
} catch (Throwable $e) {
    batchFail('Batch-2025 sync failed: ' . $e->getMessage(), $db);
}

