<?php
declare(strict_types=1);

/**
 * ScholarAIMS — Historical Admission Form Vouchers Backfill Tool
 *
 * Backfills historical admission-form vouchers for existing ScholarAIMS students
 * in cohorts 2024-2025, 2025-2026, and 2026-2027 from FoxPro addmition.dbf.
 *
 * Usage:
 *   Dry-Run & Manifest Generation:
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --dry-run
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --dry-run --manifest-out=tools/reports/admission_forms_backfill_manifest.json
 *
 *   Preflight Analysis Report (Phase 0):
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --preflight
 *
 *   Fee Reconstruction & Proposal Report (Phase 5):
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --fee-analysis
 *
 *   Live Production Execution (Phase 3 - requires explicit approval):
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --execute --manifest-in=tools/reports/admission_forms_backfill_manifest.json --manifest-checksum=<sha256>
 *
 *   Rollback Preview (Dry-Run):
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --rollback --manifest-in=tools/reports/admission_forms_backfill_manifest.json --manifest-checksum=<sha256>
 *
 *   Live Rollback Execution:
 *     php tools/backfill_historical_admission_forms.php --institution-id=1 --rollback --execute --manifest-in=tools/reports/admission_forms_backfill_manifest.json --manifest-checksum=<sha256>
 */

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/HistoricalAdmissionFormBackfillService.php';

function printHeader(): void {
    echo "====================================================================================================\n";
    echo "    ScholarAIMS — Historical Admission Form Vouchers Backfill Tool                                  \n";
    echo "====================================================================================================\n";
}

function parseCliArgs(array $argv): array {
    $options = [
        'institution_id'   => null,
        'source'           => 'C:\\Users\\hp\\Desktop\\jinnah\\addmition.dbf',
        'is_execute'       => false,
        'is_dry_run'       => true,
        'is_rollback'      => false,
        'manifest_out'     => null,
        'manifest_in'      => null,
        'manifest_checksum'=> null,
        'preflight'        => false,
        'fee_analysis'     => false,
    ];

    foreach ($argv as $arg) {
        if ($arg === '--execute') {
            $options['is_execute'] = true;
            $options['is_dry_run'] = false;
        } elseif ($arg === '--dry-run') {
            $options['is_dry_run'] = true;
            $options['is_execute'] = false;
        } elseif ($arg === '--rollback') {
            $options['is_rollback'] = true;
        } elseif ($arg === '--preflight') {
            $options['preflight'] = true;
        } elseif ($arg === '--fee-analysis') {
            $options['fee_analysis'] = true;
        } elseif (str_starts_with($arg, '--institution-id=')) {
            $options['institution_id'] = (int)substr($arg, 17);
        } elseif (str_starts_with($arg, '--source=')) {
            $options['source'] = trim(substr($arg, 9));
        } elseif (str_starts_with($arg, '--manifest-out=')) {
            $options['manifest_out'] = trim(substr($arg, 15));
        } elseif (str_starts_with($arg, '--manifest-in=')) {
            $options['manifest_in'] = trim(substr($arg, 14));
        } elseif (str_starts_with($arg, '--manifest-checksum=')) {
            $options['manifest_checksum'] = trim(substr($arg, 20));
        }
    }

    return $options;
}

function verifyBackupGuard(string $baseDir): string {
    $backupDir = $baseDir . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;
    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) continue;
        $mtime = filemtime($file);
        if ($mtime > $bestTime) {
            $best = $file;
            $bestTime = $mtime;
        }
    }
    if (!$best) {
        throw new RuntimeException("FATAL SAFETY ABORT: No verified production backup found in backups/ directory.");
    }
    $ageHours = (time() - $bestTime) / 3600;
    $sizeMb = filesize($best) / 1024 / 1024;
    if ($ageHours > 48 || $sizeMb < 1) {
        throw new RuntimeException("FATAL SAFETY ABORT: Newest backup is either >48h old (" . round($ageHours, 1) . "h) or <1MB. Establish a fresh backup first.");
    }
    return basename($best) . " ({$sizeMb} MB, " . round($ageHours, 1) . "h old)";
}

// -----------------------------------------------------------------------------
// Main execution
// -----------------------------------------------------------------------------
printHeader();

$opts = parseCliArgs($argv);

if ($opts['institution_id'] === null || $opts['institution_id'] <= 0) {
    fwrite(STDERR, "FATAL ERROR: Explicit --institution-id=<ID> is required. Never defaults to 1.\n");
    exit(1);
}

$instId = $opts['institution_id'];
$sourcePath = $opts['source'];

// Check source path
if (!file_exists($sourcePath)) {
    fwrite(STDERR, "FATAL ERROR: Source DBF not found at {$sourcePath}\n");
    exit(1);
}

// Check institution exists
$chkInst = $conn->prepare("SELECT id, institution_name FROM institutions WHERE id = ?");
$chkInst->bind_param("i", $instId);
$chkInst->execute();
$instRow = $chkInst->get_result()->fetch_assoc();
$chkInst->close();

if (!$instRow) {
    fwrite(STDERR, "FATAL ERROR: Institution ID {$instId} does not exist in database.\n");
    exit(1);
}

echo "Institution:        ID {$instId} — " . ($instRow['institution_name'] ?? 'Institution') . "\n";
echo "Source DBF:         {$sourcePath}\n";
echo "Execution Mode:     " . ($opts['is_execute'] ? "LIVE EXECUTION (PHASE 3)" : "READ-ONLY DRY RUN / SIMULATION") . "\n";
echo "Timestamp:          " . date('Y-m-d H:i:s') . "\n";
echo "----------------------------------------------------------------------------------------------------\n\n";

$service = new HistoricalAdmissionFormBackfillService($conn, $instId, $sourcePath, __FILE__);

// Preflight / Manifest generation or loading
if ($opts['manifest_in']) {
    if (!file_exists($opts['manifest_in'])) {
        fwrite(STDERR, "FATAL ERROR: Manifest file {$opts['manifest_in']} not found.\n");
        exit(1);
    }
    echo "Loading approved manifest from {$opts['manifest_in']}...\n";
    $manifest = json_decode(file_get_contents($opts['manifest_in']), true);
    if (!is_array($manifest)) {
        fwrite(STDERR, "FATAL ERROR: Could not decode manifest JSON from {$opts['manifest_in']}.\n");
        exit(1);
    }
} else {
    echo "Generating preflight manifest from source and database...\n";
    $manifest = $service->generateManifest();
}

echo "  [OK] Source DBF Records: " . ($manifest['summary']['total_source_records'] ?? 'N/A') . "\n";
echo "  [OK] Source DBF SHA-256: " . ($manifest['metadata']['source_sha256'] ?? 'N/A') . "\n";
echo "  [OK] Tool Script SHA-256:" . ($manifest['metadata']['tool_sha256'] ?? 'N/A') . "\n";
echo "  [OK] Service SHA-256:    " . ($manifest['metadata']['service_sha256'] ?? 'N/A') . "\n";
echo "  [OK] Migration SHA-256:  " . ($manifest['metadata']['migration_sha256'] ?? 'N/A') . "\n";
echo "  [OK] Manifest SHA-256:   " . ($manifest['manifest_sha256'] ?? 'N/A') . "\n\n";

echo "--- SUMMARY OF RECONCILED RECORDS ---\n";
echo sprintf("%-12s | %-12s | %-12s | %-14s | %-10s | %-12s | %-12s\n",
    "Cohort", "Named Forms", "Existing V.", "Planned Inserts", "Quarantine", "Cancellations", "Blank Slots");
echo str_repeat("-", 90) . "\n";

foreach ($manifest['summary']['by_cohort'] as $cohort => $data) {
    echo sprintf("%-12s | %-12d | %-12d | %-14d | %-10d | %-12d | %-12d\n",
        $cohort . ' (' . ($cohort . '-' . ((int)$cohort + 1)) . ')',
        $data['named'],
        $data['existing_voucher'],
        $data['planned_insert'],
        $data['quarantine'],
        $data['cancelled'],
        $data['blank']
    );
}
echo str_repeat("-", 90) . "\n";
echo sprintf("%-12s | %-12d | %-12d | %-14d | %-10d | %-12d | %-12d\n\n",
    "TOTAL",
    $manifest['summary']['named_cohort_forms'],
    $manifest['summary']['existing_vouchers'],
    $manifest['summary']['planned_inserts'],
    $manifest['summary']['quarantined'],
    $manifest['summary']['cancellations'],
    $manifest['summary']['blank_vacated']
);

echo "Exclusions:\n";
echo "  - Physical deleted rows in DBF: {$manifest['summary']['physical_deleted']}\n";
echo "  - Blank-name / vacated slots:   {$manifest['summary']['blank_vacated']}\n";
echo "  - Other cohorts in DBF:         {$manifest['summary']['other_cohorts']}\n";
echo "Special conditions:\n";
echo "  - Quarantined records:          " . count($manifest['quarantined_records']) . "\n";
foreach ($manifest['quarantined_records'] as $q) {
    echo "      * Rec {$q['legacy_record_no']} ({$q['cohort']}, {$q['name']}): {$q['reason']}\n";
}
echo "  - Business cancellations:       " . count($manifest['cancelled_records']) . "\n";
foreach ($manifest['cancelled_records'] as $c) {
    echo "      * Rec {$c['legacy_record_no']} ({$c['cohort']}, {$c['name']}): {$c['remarks']}\n";
}
echo "  - CHECK = false records:        " . count($manifest['check_false_records']) . "\n";
foreach ($manifest['check_false_records'] as $cf) {
    echo "      * Rec {$cf['legacy_record_no']} ({$cf['cohort']}, {$cf['name']})\n";
}
echo "  - Normalized name differences:  " . count($manifest['name_mismatches']) . " (ScholarAIMS names preserved)\n\n";

// Save manifest to file if requested
if ($opts['manifest_out']) {
    $outDir = dirname($opts['manifest_out']);
    if (!is_dir($outDir)) {
        mkdir($outDir, 0755, true);
    }
    file_put_contents($opts['manifest_out'], json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    echo "  [OK] Manifest exported to: {$opts['manifest_out']}\n\n";
}

// Fee Analysis Report (Phase 5)
if ($opts['fee_analysis']) {
    echo "====================================================================================================\n";
    echo "    PHASE 5: FEE RECONSTRUCTION & PROPOSAL ANALYSIS (READ-ONLY)                                     \n";
    echo "====================================================================================================\n";
    require_once dirname(__DIR__) . '/tools/StreamingDbfReader.php';
    $feeReader = new StreamingDbfReader($sourcePath);
    $feePatterns = [];
    $feeReader->readRecords(function($r, $idx, $isDel) use (&$feePatterns) {
        if ($isDel) return;
        $y = trim(preg_replace('/(?:-|\s)*II$/i', '', strtoupper($r['YEAR_ADM'] ?? '')));
        if (!in_array($y, ['2024', '2025', '2026'], true)) return;
        if (trim($r['NAME'] ?? '') === '') return;
        $a1 = (int)round((float)($r['AMOUNTA1'] ?? 0));
        $a2 = (int)round((float)($r['AMOUNTA2'] ?? 0));
        $a3 = (int)round((float)($r['AMOUNTA3'] ?? 0));
        $conc = trim((string)($r['CONCESSION'] ?? 'None'));
        $tech = trim((string)($r['TECH'] ?? ''));
        $shift = trim((string)($r['SHIFT'] ?? 'Morning'));
        $key = "{$a1} / {$a2} / {$a3}";
        $feePatterns[$y][$key] = ($feePatterns[$y][$key] ?? 0) + 1;
    });

    foreach ($feePatterns as $yr => $patterns) {
        arsort($patterns);
        echo "Cohort {$yr} dominant annual target triples (AMOUNTA1 / AMOUNTA2 / AMOUNTA3):\n";
        foreach ($patterns as $pattern => $count) {
            echo "  - {$pattern}: {$count} students\n";
        }
        echo "\n";
    }

    echo "Current ScholarAIMS Fee Inventory for Institution {$instId}:\n";
    $pRes = $conn->query("SELECT id, name, plan_type, total_amount, session_id FROM fee_plans WHERE institution_id = {$instId}");
    while ($pr = $pRes->fetch_assoc()) {
        echo "  - Plan #{$pr['id']}: {$pr['name']} ({$pr['plan_type']}, Rs. " . number_format((float)$pr['total_amount'], 2) . ", session: " . ($pr['session_id'] ?? 'ANY') . ")\n";
    }
    echo "\nNOTE: Fee reconstruction is a separate gated phase. No fee mutations are performed here.\n\n";
}

// Rollback mode
if ($opts['is_rollback']) {
    echo "====================================================================================================\n";
    echo "    ROLLBACK SAFETY GATES: HISTORICAL ADMISSION FORM VOUCHERS                                       \n";
    echo "====================================================================================================\n";

    // 1. Check backup guard
    try {
        $backupInfo = verifyBackupGuard(dirname(__DIR__));
        echo "  [PASS] Backup Guard: Found verified recent backup {$backupInfo}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }

    // 2. Check manifest input and checksum
    if (!$opts['manifest_checksum']) {
        fwrite(STDERR, "FATAL ERROR: --manifest-checksum=<sha256> is required for --rollback.\n");
        exit(1);
    }

    $isDryRun = !$opts['is_execute'];
    echo "  Execution Mode: " . ($isDryRun ? "DRY-RUN / PREVIEW (Zero database writes)" : "LIVE EXECUTION (Transactional delete)") . "\n";
    echo "  [PASS] Checksum Verification: Expected {$opts['manifest_checksum']}\n";

    try {
        $result = $service->rollback($manifest, $opts['manifest_checksum'], $isDryRun);
        echo "  [SUCCESS] " . $result['message'] . "\n\n";
        if ($isDryRun) {
            echo "To execute live rollback after human review, provide:\n";
            echo "  php tools/backfill_historical_admission_forms.php --institution-id={$instId} --rollback --execute --manifest-in=" . ($opts['manifest_in'] ?? 'tools/reports/admission_forms_backfill_manifest.json') . " --manifest-checksum={$opts['manifest_checksum']}\n\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "FATAL ROLLBACK FAILURE: " . $e->getMessage() . "\n");
        exit(1);
    }
} elseif ($opts['is_execute']) {
    echo "====================================================================================================\n";
    echo "    PHASE 3: LIVE PRODUCTION EXECUTION SAFETY GATES                                                 \n";
    echo "====================================================================================================\n";

    // 1. Check backup guard
    try {
        $backupInfo = verifyBackupGuard(dirname(__DIR__));
        echo "  [PASS] Backup Guard: Found verified recent backup {$backupInfo}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }

    // 2. Check manifest input and checksum
    if (!$opts['manifest_checksum']) {
        fwrite(STDERR, "FATAL ERROR: --manifest-checksum=<sha256> is required for --execute.\n");
        exit(1);
    }

    echo "  [PASS] Checksum Verification: Expected {$opts['manifest_checksum']}\n";
    echo "  [INFO] Executing live backfill within transaction...\n";

    try {
        $result = $service->execute($manifest, $opts['manifest_checksum']);
        echo "  [SUCCESS] " . $result['message'] . "\n";
        echo "  [SUCCESS] Inserted: " . $result['inserted'] . " rows.\n\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "FATAL EXECUTION FAILURE: " . $e->getMessage() . "\n");
        exit(1);
    }
} else {
    echo "DRY-RUN COMPLETE: Zero database writes performed.\n";
    echo "To execute after human review and approval, provide:\n";
    echo "  php tools/backfill_historical_admission_forms.php --institution-id={$instId} --execute --manifest-in=tools/reports/admission_forms_backfill_manifest.json --manifest-checksum={$manifest['manifest_sha256']}\n\n";
}
