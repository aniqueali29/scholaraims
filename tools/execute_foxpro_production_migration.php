<?php
/**
 * ScholarAIMS - Official FoxPro to ScholarAIMS Production Migration Engine
 * 
 * STRICT ENTERPRISE PRODUCTION GUARDS:
 *   1. Must connect strictly to authoritative `scholaraims` database.
 *   2. Requires explicit `--execute-production` flag to perform ANY database write.
 *   3. Enforces recent (<24h) valid SQL backup presence before allowing execution.
 *   4. Generates unique Import Batch ID for audit tracking.
 *   5. Preserves existing ScholarAIMS student IDs and links records without duplication.
 *   6. Strict fail-closed error handling and atomicity via database transactions.
 *   7. Full idempotency: safe to run multiple times without duplicating students, invoices, or payments.
 * 
 * Usage:
 *   Dry-Run Simulation:
 *     php tools/execute_foxpro_production_migration.php --source="C:\Users\hp\Desktop\jinnah" --institution-id=1 --stage=all --dry-run
 * 
 *   Production Execution (REQUIRES PRIOR BACKUP & AUTHORIZATION):
 *     php tools/execute_foxpro_production_migration.php --source="C:\Users\hp\Desktop\jinnah" --institution-id=1 --stage=all --execute-production
 */

if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line.\n");
}

fwrite(STDERR, "\n===============================================================================\n");
fwrite(STDERR, " [DEPRECATED & DISABLED] execute_foxpro_production_migration.php IS RETIRED.\n");
fwrite(STDERR, "===============================================================================\n");
fwrite(STDERR, " This legacy migration runner does not contain the authoritative 29-DBF\n");
fwrite(STDERR, " reconciliation engine or admission lifecycle idempotency fixes.\n\n");
fwrite(STDERR, " Use the authoritative all-data migration engine instead:\n");
fwrite(STDERR, "   Dry-Run Rehearsal:\n");
fwrite(STDERR, "     php tools/execute_foxpro_alldata_migration.php --dry-run --target-db=scholaraims_migration_test\n\n");
fwrite(STDERR, "   Production Execution:\n");
fwrite(STDERR, "     php tools/execute_foxpro_alldata_migration.php --target-db=scholaraims --execute-production --yes-i-really-mean-it\n");
fwrite(STDERR, "===============================================================================\n\n");
exit(1);

$options = getopt('', [
    'source:',
    'institution-id:',
    'stage:',
    'dry-run',
    'execute-production',
    'db::',
    'help'
]);

if (isset($options['help']) || empty($options)) {
    echo "===============================================================================\n";
    echo "    ScholarAIMS - FoxPro Production Migration Engine                           \n";
    echo "===============================================================================\n";
    echo "Usage:\n";
    echo "  php tools/execute_foxpro_production_migration.php --source=PATH --institution-id=ID --stage=STAGE [--dry-run] [--execute-production] [--db=DB]\n\n";
    echo "Required Arguments:\n";
    echo "  --source=PATH             Absolute path to FoxPro DBF directory\n";
    echo "  --institution-id=ID       Target institution ID (e.g., 1 for JPI)\n";
    echo "  --stage=STAGE             One of: 'prerequisites', 'students', 'fees', 'all'\n\n";
    echo "Mode Flags (Must specify exactly one):\n";
    echo "  --dry-run                 Simulate migration without modifying production data\n";
    echo "  --execute-production      Execute authoritative writes to the production database\n";
    exit(0);
}

// -----------------------------------------------------------------------------
// 1. Argument Validation
// -----------------------------------------------------------------------------
if (!isset($options['source']) || trim($options['source']) === '') {
    die("FATAL ERROR: Missing required argument `--source=PATH`.\n");
}
if (!isset($options['institution-id']) || !is_numeric($options['institution-id'])) {
    die("FATAL ERROR: Missing or invalid required argument `--institution-id=ID`.\n");
}
if (!isset($options['stage']) || !in_array(strtolower($options['stage']), ['prerequisites', 'students', 'fees', 'all'], true)) {
    die("FATAL ERROR: Missing or invalid `--stage`. Must be one of: 'prerequisites', 'students', 'fees', 'all'.\n");
}

$sourceDir = rtrim($options['source'], "\\/ ");
$institutionId = (int)$options['institution-id'];
$stage = strtolower($options['stage']);
$isDryRun = isset($options['dry-run']);
$isExecuteProduction = isset($options['execute-production']);

if (!$isDryRun && !$isExecuteProduction) {
    die("FATAL SAFETY ERROR: You must specify either `--dry-run` or `--execute-production`.\n");
}
if ($isDryRun && $isExecuteProduction) {
    die("FATAL ERROR: Cannot combine `--dry-run` and `--execute-production`. Choose one mode.\n");
}

$batchId = 'BATCH_PROD_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));

// -----------------------------------------------------------------------------
// 2. Production Database & Security Guards
// -----------------------------------------------------------------------------
if (!empty($options['db'])) {
    $targetDb = trim($options['db']);
    if (!$conn->select_db($targetDb)) {
        die("FATAL ERROR: Could not select specified database '$targetDb'.\n");
    }
}

$res = $conn->query("SELECT DATABASE()");
$activeDb = $res ? $res->fetch_row()[0] : '';

echo "===============================================================================\n";
echo "    ScholarAIMS - FoxPro Production Migration Engine                           \n";
echo "===============================================================================\n";
echo "Mode:                    " . ($isDryRun ? "DRY-RUN SIMULATION (Zero DB Modifications)" : "*** LIVE PRODUCTION EXECUTION ***") . "\n";
echo "Connected Database:      $activeDb\n";
echo "Source Data Directory:   $sourceDir\n";
echo "Target Institution ID:   $institutionId\n";
echo "Migration Stage:         $stage\n";
echo "Import Batch ID:         $batchId\n";
echo "Timestamp:               " . date('Y-m-d H:i:s') . "\n";
echo "-------------------------------------------------------------------------------\n\n";

if ($isExecuteProduction && $activeDb !== 'scholaraims') {
    die("FATAL SECURITY ABORT: Live production execution (--execute-production) is strictly prohibited on non-production database '$activeDb'.\n");
}

// Check source directory
if (!is_dir($sourceDir) || !file_exists("$sourceDir/addmition.dbf")) {
    die("FATAL ERROR: Source directory '$sourceDir' is missing or does not contain addmition.dbf.\n");
}

// Backup Verification Guard (Mandatory for production execution)
$backupDir = __DIR__ . '/../backups';
$recentBackupFound = false;
$latestBackupFile = null;
if (is_dir($backupDir)) {
    $files = glob("$backupDir/scholaraims_prod_backup_*.sql");
    if (!empty($files)) {
        rsort($files);
        $latestBackup = $files[0];
        $fileAgeHours = (time() - filemtime($latestBackup)) / 3600;
        if ($fileAgeHours <= 24 && filesize($latestBackup) > 1000000) {
            $recentBackupFound = true;
            $latestBackupFile = $latestBackup;
        }
    }
}

if ($isExecuteProduction && !$recentBackupFound) {
    die("FATAL SAFETY ABORT: No recent valid production backup (<24h, >1MB) found in backups directory!\nRun `php tools/test_backup_restore.php` first to establish a verified production backup.\n");
}

if ($latestBackupFile) {
    echo "  [OK] Verified Recent Backup: " . basename($latestBackupFile) . " (" . round(filesize($latestBackupFile) / (1024 * 1024), 2) . " MB)\n";
} else {
    echo "  [NOTICE] Dry-Run Mode: Proceeding without verified backup requirement.\n";
}
echo "  [OK] Database Guard Passed: Connected strictly to `$activeDb`.\n\n";

// -----------------------------------------------------------------------------
// 3. Fast DBF Reader
// -----------------------------------------------------------------------------
function readDbfFast(string $filePath): ?array {
    if (!file_exists($filePath)) return null;
    $fp = @fopen($filePath, 'rb');
    if (!$fp) return null;

    $header = fread($fp, 32);
    if (strlen($header) < 32) { fclose($fp); return null; }

    $unpacked = unpack('Cversion/Cy/Cm/Cd/VrecordCount/vheaderLength/vrecordLength', $header);
    $hLen = $unpacked['headerLength'];
    $rCount = $unpacked['recordCount'];
    $rLen = $unpacked['recordLength'];

    $fields = [];
    fseek($fp, 32);
    $block = fread($fp, $hLen - 32);
    for ($i = 0; $i < (int)(strlen($block) / 32); $i++) {
        $chunk = substr($block, $i * 32, 32);
        if (strlen($chunk) < 32 || ord($chunk[0]) === 0x0D) break;
        $name = trim(substr($chunk, 0, 11), "\0 \t\n\r");
        $type = strtoupper(chr(ord($chunk[11])));
        $len = ord($chunk[16]);
        $dec = ord($chunk[17]);
        $fields[] = compact('name', 'type', 'len', 'dec');
    }

    $records = [];
    fseek($fp, $hLen);
    for ($r = 0; $r < $rCount; $r++) {
        $raw = fread($fp, $rLen);
        if ($raw === false || strlen($raw) < $rLen) break;
        if ($raw[0] === '*') continue;

        $offset = 1;
        $row = [];
        foreach ($fields as $f) {
            $val = trim(substr($raw, $offset, $f['len']), "\0 \t\n\r");
            $offset += $f['len'];
            $row[$f['name']] = mb_convert_encoding($val, 'UTF-8', 'ISO-8859-1');
        }
        $row['_rec_idx'] = $r + 1;
        $records[] = $row;
    }
    fclose($fp);
    return ['records' => $records];
}

// -----------------------------------------------------------------------------
// 4. Helper Normalization Functions
// -----------------------------------------------------------------------------
function normStr(?string $s): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s ?? ''));
}
function normCnic(?string $c): string {
    $digits = preg_replace('/[^0-9]/', '', $c ?? '');
    return (strlen($digits) >= 13) ? substr($digits, 0, 13) : '';
}
function canonicalRoll(?string $r): string {
    if (!$r) return '';
    $clean = strtoupper(trim($r));
    $clean = preg_replace('/[\s_]+/', '-', $clean);
    $clean = preg_replace('/-0*([0-9]+)/', '-$1', $clean);
    return preg_replace('/[^A-Z0-9]/', '', $clean);
}

/**
 * Fast FoxPro Memo Reader (.FPT)
 */
function openMemoFast(string $fptPath): array {
    if (!file_exists($fptPath)) return [null, 64];
    $fp = @fopen($fptPath, 'rb');
    if (!$fp) return [null, 64];
    $header = fread($fp, 512);
    $unpacked = unpack('NnextBlock/nblockSize', substr($header, 0, 8));
    $blockSize = $unpacked['blockSize'] ?: 64;
    return [$fp, $blockSize];
}

function readMemoFast($fp, int $blockNo, int $blockSize): string {
    if (!$fp || $blockNo <= 0) return '';
    fseek($fp, $blockNo * $blockSize);
    $head = fread($fp, 8);
    if (strlen($head) < 8) return '';
    $unpacked = unpack('Ntype/Nlength', $head);
    $len = $unpacked['length'];
    if ($len <= 0 || $len > 100000) return '';
    return trim(fread($fp, $len));
}

// Tracking Metrics
$metrics = [
    'batch_id' => $batchId,
    'mode' => $isDryRun ? 'dry-run' : 'execute-production',
    'prerequisites' => ['sessions_seeded' => 0, 'techs_seeded' => 0, 'classes_seeded' => 0, 'fee_heads_seeded' => 0],
    'students' => [
        'existing_live' => 0,
        'foxpro_total' => 0,
        'foxpro_excluded' => 0,
        'foxpro_verified' => 0,
        'linked_existing' => 0,
        'new_inserted' => 0,
        'final_expected' => 0
    ],
    'lifecycle' => [
        'admissions_total' => 0,
        'admissions_active' => 0,
        'admissions_cancelled' => 0,
        'admissions_superseded' => 0,
        'admissions_linked' => 0,
        'status_history_rows' => 0,
        'roll_history_rows' => 0,
        'refunds_count' => 0,
        'refunds_total_amount' => 0.0
    ],
    'fees' => [
        'invoices_created' => 0,
        'invoices_reused' => 0,
        'payments_captured' => 0,
        'payments_reused' => 0,
        'total_amount_billed' => 0.0,
        'total_amount_collected' => 0.0,
        'grand_source_paid_total' => 0.0,
        'source_files' => [
            'addmition_dbf' => 0.0,
            'other_fee_dbf' => 0.0,
            'other_fee_ii_dbf' => 0.0
        ],
        'reconciliation' => [
            'enrolled_student_ledger' => 0.0,
            'counter_walkin_prospectus' => 0.0,
            'pre2017_alumni_vocational' => 0.0,
            'ghost_blank_student_slots' => 0.0,
            'total_accounted' => 0.0,
            'unexplained_discrepancy' => 0.0
        ],
        'orphan_counts' => [
            'counter_walkin_rows' => 0,
            'alumni_vocational_rows' => 0,
            'ghost_slot_rows' => 0
        ]
    ]
];

// Pre-count existing students in target institution
$res = $conn->query("SELECT COUNT(*) FROM students WHERE institution_id = $institutionId");
$metrics['students']['existing_live'] = (int)$res->fetch_row()[0];

// Global transaction for --stage=all
if ($stage === 'all') {
    $conn->begin_transaction();
}

// ==============================================================================
// STAGE 1: MASTER PREREQUISITES
// ==============================================================================
if ($stage === 'all' || $stage === 'prerequisites') {
    echo "STAGE 1: Master Prerequisites (Sessions, Technologies, Classes, Fee Heads)...\n";
    if ($stage === 'prerequisites') {
        $conn->begin_transaction();
    }

    try {
        // 1. Sessions
        $sessStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND (name = ? OR session_name = ?)");
        $sessInsert = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())");

        foreach ($migrationConfig['sessions'] as $fpSess => $cfg) {
            $sessName = $cfg['canonical_name'];
            $sessStmt->bind_param('iss', $institutionId, $sessName, $sessName);
            if (!$sessStmt->execute()) {
                throw new Exception("Error checking session {$sessName}: " . $sessStmt->error);
            }
            if ($sessStmt->get_result()->num_rows === 0) {
                $sessInsert->bind_param('issss', $institutionId, $sessName, $sessName, $cfg['start_date'], $cfg['end_date']);
                if (!$sessInsert->execute()) {
                    throw new Exception("Error inserting session {$sessName}: " . $sessInsert->error);
                }
                $metrics['prerequisites']['sessions_seeded']++;
            }
        }

        // 2. Technologies
        $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId AND (name = 'D.A.E' OR name LIKE '%DAE%') LIMIT 1");
        if (!$deptRes || $deptRes->num_rows === 0) {
            $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId LIMIT 1");
        }
        $defaultDeptId = ($deptRes && $deptRes->num_rows > 0) ? (int)$deptRes->fetch_row()[0] : 2;

        $techStmt = $conn->prepare("SELECT id FROM technologies WHERE (dept_id IN (SELECT id FROM departments WHERE institution_id = ?) OR dept_id = ?) AND (name = ? OR code = ?)");
        $techInsert = $conn->prepare("INSERT INTO technologies (dept_id, name, code, description, seat_capacity, created_at, updated_at) VALUES (?, ?, ?, ?, 100, NOW(), NOW())");

        foreach ($migrationConfig['technologies'] as $fpSymbol => $tCfg) {
            $techStmt->bind_param('iiss', $institutionId, $defaultDeptId, $tCfg['canonical_name'], $tCfg['code']);
            if (!$techStmt->execute()) {
                throw new Exception("Error checking tech {$tCfg['code']}: " . $techStmt->error);
            }
            if ($techStmt->get_result()->num_rows === 0) {
                $techInsert->bind_param('isss', $defaultDeptId, $tCfg['canonical_name'], $tCfg['code'], $tCfg['canonical_name']);
                if (!$techInsert->execute()) {
                    throw new Exception("Error inserting tech {$tCfg['code']}: " . $techInsert->error);
                }
                $metrics['prerequisites']['techs_seeded']++;
            }
        }

        // 3. Classes
        $classStmt = $conn->prepare("SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ?");
        $classInsert = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())");

        foreach ($migrationConfig['classes'] as $fpClass => $cCfg) {
            $classStmt->bind_param('is', $institutionId, $cCfg['class_name']);
            if (!$classStmt->execute()) {
                throw new Exception("Error checking class {$cCfg['class_name']}: " . $classStmt->error);
            }
            if ($classStmt->get_result()->num_rows === 0) {
                $classInsert->bind_param('isii', $institutionId, $cCfg['class_name'], $cCfg['academic_year_no'], $cCfg['sequence_no']);
                if (!$classInsert->execute()) {
                    throw new Exception("Error inserting class {$cCfg['class_name']}: " . $classInsert->error);
                }
                $metrics['prerequisites']['classes_seeded']++;
            }
        }

        // 4. Fee Heads
        $fhStmt = $conn->prepare("SELECT id FROM fee_heads WHERE institution_id = ? AND head_code = ?");
        $fhInsert = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_active, is_system, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, 0.00, 1, 0, ?, NOW(), NOW())");

        $sortOrder = 1;
        foreach ($migrationConfig['fee_heads'] as $headKey => $hCfg) {
            $fhStmt->bind_param('is', $institutionId, $hCfg['code']);
            if (!$fhStmt->execute()) {
                throw new Exception("Error checking fee head {$hCfg['code']}: " . $fhStmt->error);
            }
            if ($fhStmt->get_result()->num_rows === 0) {
                $fhInsert->bind_param('isssi', $institutionId, $hCfg['code'], $hCfg['title'], $hCfg['category'], $sortOrder);
                if (!$fhInsert->execute()) {
                    throw new Exception("Error inserting fee head {$hCfg['code']}: " . $fhInsert->error);
                }
                $metrics['prerequisites']['fee_heads_seeded']++;
                $sortOrder++;
            }
        }

        if ($stage === 'prerequisites') {
            if ($isDryRun) {
                $conn->rollback();
                echo "  [DRY-RUN COMPLETE] Stage 1 prerequisites validated in transaction and rolled back.\n";
            } else {
                $conn->commit();
            }
        }

        echo "  [OK] Prerequisites Verified / Seeded:\n";
        echo "       - Sessions to Add:    " . $metrics['prerequisites']['sessions_seeded'] . "\n";
        echo "       - Techs to Add:       " . $metrics['prerequisites']['techs_seeded'] . "\n";
        echo "       - Classes to Add:     " . $metrics['prerequisites']['classes_seeded'] . "\n";
        echo "       - Fee Heads to Add:   " . $metrics['prerequisites']['fee_heads_seeded'] . "\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR in prerequisites stage: " . $e->getMessage() . "\n");
    }
}

// Master Caches
$sessionCache = [];
$res = $conn->query("SELECT id, name, session_name FROM academic_sessions WHERE institution_id = $institutionId");
while ($r = $res->fetch_assoc()) {
    $sessionCache[$r['name']] = (int)$r['id'];
    $sessionCache[$r['session_name']] = (int)$r['id'];
}

$deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId AND (name = 'D.A.E' OR name LIKE '%DAE%') LIMIT 1");
if (!$deptRes || $deptRes->num_rows === 0) {
    $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId LIMIT 1");
}
$defaultDeptId = ($deptRes && $deptRes->num_rows > 0) ? (int)$deptRes->fetch_row()[0] : 2;

$techBySymbol = [];
foreach ($migrationConfig['technologies'] as $tName => $tCfg) {
    $techBySymbol[strtoupper($tCfg['code'])] = $tCfg;
}

$techCacheByName = [];
$techCacheByCode = [];
$techDeptMap = [];
$res = $conn->query("SELECT id, name, code, dept_id FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = $institutionId)");
while ($r = $res->fetch_assoc()) {
    $tid = (int)$r['id'];
    $techCacheByName[strtolower($r['name'])] = $tid;
    if (!empty($r['code'])) $techCacheByCode[strtolower($r['code'])] = $tid;
    $techDeptMap[$tid] = (int)$r['dept_id'];
}
$fallbackTechId = reset($techCacheByName) ?: 2;

// Existing Students Cache for Deduplication
$existingStudentsByCanonRoll = [];

$res = $conn->query("SELECT id, roll_no, old_roll_no, cnic, name, father_name, session_id, admission_type FROM students WHERE institution_id = $institutionId");
while ($r = $res->fetch_assoc()) {
    $c1 = canonicalRoll($r['roll_no']);
    $c2 = canonicalRoll($r['old_roll_no']);
    if ($c1 !== '') $existingStudentsByCanonRoll[$c1] = $r;
    if ($c2 !== '') $existingStudentsByCanonRoll[$c2] = $r;
}

// ==============================================================================
// STAGE 2: MIGRATE STUDENTS & ADMISSIONS (DEDUPLICATED, LINKING EXISTING)
// ==============================================================================
$studentMapping = []; // roll_no => student_id
$studentSessionMap = []; // student_id => session_id
if ($stage === 'all' || $stage === 'students') {
    echo "STAGE 2: Students & Admissions Reconciliation...\n";
    if ($stage === 'students') {
        $conn->begin_transaction();
    }
    $admData = readDbfFast($sourceDir . '/addmition.dbf');
    if (!$admData) die("Could not read addmition.dbf\n");

    $metrics['students']['foxpro_total'] = count($admData['records']);
    $ghostRecordIndices = [8080, 8350, 8682]; // Excluded ghost duplicate slots

    $studentInsertStmt = $conn->prepare("INSERT INTO students (
        institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no,
        name, father_name, father_cnic, father_profession, cnic, phone, address,
        class_name, department_id, admission_type, shift, status, enrollment_date,
        created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

    // Lifecycle Statements (Prepared unconditionally to validate syntax, bindings, and types)
    $admCheckStmt = $conn->prepare("SELECT id, status FROM student_admissions WHERE institution_id = ? AND legacy_import_key = ?");
    $admBaselineCheckStmt = $conn->prepare("SELECT id, status, roll_number, academic_session_id FROM student_admissions WHERE institution_id = ? AND student_id = ? AND (legacy_source = 'scholaraims_pre_lifecycle' OR legacy_import_key LIKE 'scholaraims:%') LIMIT 1");

    $admUpdateBaselineStmt = $conn->prepare("UPDATE student_admissions SET
        roll_number = ?, admission_form_no = ?,
        academic_session_id = ?, department_id = ?, technology_id = ?,
        class_name = ?, section = 'A', admission_type = ?, shift = ?, status = ?,
        admission_date = ?, concession_type = ?, cancellation_date = ?, cancellation_reason = ?,
        legacy_source = 'addmition.dbf', legacy_record_no = ?, legacy_import_key = ?, remarks = ?, updated_at = NOW()
    WHERE id = ? AND institution_id = ?");

    $admInsertStmt = $conn->prepare("INSERT INTO student_admissions (
        institution_id, student_id, roll_number, admission_form_no,
        academic_session_id, department_id, technology_id,
        class_name, section, admission_type, shift, status,
        admission_date, concession_type, cancellation_date, cancellation_reason,
        legacy_source, legacy_record_no, legacy_import_key, remarks, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'A', ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?, ?, ?, NOW(), NOW())");

    $demoteStmt = $conn->prepare("UPDATE student_admissions SET status = 'dropped_out', remarks = CONCAT(IFNULL(remarks, ''), ' [Superseded by Rec #', ?, ']') WHERE id = ?");

    $statusHistStmt = $conn->prepare("INSERT INTO student_admission_status_history (
        institution_id, student_id, admission_id, action_type,
        status_before, status_after, effective_date, reason, remarks,
        new_roll_number, new_session_id, new_department_id, new_technology_id,
        new_shift, new_admission_type, legacy_source, legacy_record_no, created_at
    ) VALUES (?, ?, ?, ?, 'new', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?, NOW())");

    $rollHistStmt = $conn->prepare("INSERT INTO student_admission_roll_history (
        institution_id, student_id, admission_id, old_roll_number,
        new_roll_number, change_type, effective_date, reason,
        legacy_source, legacy_record_no, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'addmition.dbf', ?, NOW())");

    $refundCheckStmt = $conn->prepare("SELECT id FROM student_admission_refunds WHERE institution_id = ? AND legacy_import_key = ?");
    $refundInsertStmt = $conn->prepare("INSERT INTO student_admission_refunds (
        institution_id, student_id, admission_id, amount, refund_date,
        refund_method, reference_no, reason, legacy_source, legacy_record_no,
        legacy_field, legacy_original_amount, legacy_import_key, approved_by_user_id, created_by_user_id, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, 'cheque', ?, ?, 'addmition.dbf', ?, ?, ?, ?, 1, 1, NOW(), NOW())");

    list($fptFp, $memoBlockSize) = openMemoFast($sourceDir . '/addmition.fpt');
    $activeRollHolders = []; // targetSessionId => [roll => ['admission_id' => int, 'rec_idx' => int, 'chk' => bool, 'has_old_roll' => bool, 'fees' => float]]

    try {
        foreach ($admData['records'] as $r) {
            $recIdx = $r['_rec_idx'];
            $name = trim($r['NAME'] ?? '');
            $fname = trim($r['F_NAME'] ?? '');
            $roll = trim($r['ROLL_NO'] ?? '');
            $oldRoll = trim($r['OLD_ROLL_N'] ?? '');
            $yadm = trim($r['YEAR_ADM'] ?? '');
            $course = trim($r['COURSE'] ?? '');
            $corNo = trim($r['COR_NO'] ?? '');
            $cnic = trim($r['CNIC'] ?? '');

            // 1. Exclude Blanks and Ghost Slots (83 total verified records)
            if ($name === '' || in_array($recIdx, $ghostRecordIndices, true)) {
                $metrics['students']['foxpro_excluded']++;
                continue;
            }
            $metrics['students']['foxpro_verified']++;

            $isDirect = (str_contains($yadm, 'II') || $course === 'Diploma 2nd Year Admission' || $corNo === 'D');
            $admType = $isDirect ? 'direct_2nd_year' : 'regular';

            // 2. Check if student already exists in ScholarAIMS (Link vs Insert via canonical roll)
            $cRoll = canonicalRoll($roll);
            $cOld = canonicalRoll($oldRoll);

            $matchedExisting = null;
            if ($cRoll !== '' && isset($existingStudentsByCanonRoll[$cRoll])) {
                $matchedExisting = $existingStudentsByCanonRoll[$cRoll];
            } elseif ($cOld !== '' && isset($existingStudentsByCanonRoll[$cOld])) {
                $matchedExisting = $existingStudentsByCanonRoll[$cOld];
            }

            $cleanYadm = str_replace(['-II', ' II'], '', $yadm);
            $sessName = $migrationConfig['sessions'][$cleanYadm]['canonical_name'] ?? '2025-2026';
            $sessId = $sessionCache[$sessName] ?? 1;

            $techRaw = trim($r['TECH'] ?? '');
            $symRaw = strtoupper(trim($r['SYMBOL'] ?? ''));
            if ($techRaw === 'Ai Technology') $techRaw = 'Artificial Inte';

            $techCfg = $migrationConfig['technologies'][$techRaw] ?? ($techBySymbol[$symRaw] ?? null);
            $techId = null;
            if ($techCfg) {
                $cName = strtolower($techCfg['canonical_name']);
                $cCode = strtolower($techCfg['code']);
                $techId = $techCacheByName[$cName] ?? ($techCacheByCode[$cCode] ?? null);
            } elseif ($symRaw !== '' && isset($techCacheByCode[strtolower($symRaw)])) {
                $techId = $techCacheByCode[strtolower($symRaw)];
            } elseif ($techRaw !== '' && isset($techCacheByName[strtolower($techRaw)])) {
                $techId = $techCacheByName[strtolower($techRaw)];
            }
            if (!$techId) {
                $techId = $fallbackTechId;
            }

            $deptId = $techDeptMap[$techId] ?? $defaultDeptId;

            $stShift = (strtoupper($r['LETTER'] ?? '') === 'E' || strtoupper($r['SHIFT'] ?? '') === 'EVENING') ? 'Evening' : 'Morning';
            $className = $isDirect ? '2nd Year' : '1st Year';
            $enrDate = (!empty($r['DATE']) && strlen($r['DATE']) === 8 && preg_match('/^(\d{4})(\d{2})(\d{2})$/', $r['DATE'], $edm)) 
                ? sprintf('%04d-%02d-%02d', $edm[1], $edm[2], $edm[3])
                : ($migrationConfig['sessions'][$cleanYadm]['start_date'] ?? '2025-08-01');

            $isDelete = (trim($r['DELETE'] ?? '') === 'T');
            $stStatus = $isDelete ? 'inactive' : 'active';

            if ($matchedExisting) {
                // Link to existing student
                $stId = (int)$matchedExisting['id'];
                $studentSessionMap[$stId] = (int)($matchedExisting['session_id'] ?? $sessId);
                $metrics['students']['linked_existing']++;
                $metrics['lifecycle']['admissions_linked']++;
            } else {
                // Completely new student - INSERT (executed in transaction for real ID and FK integrity)
                $studentInsertStmt->bind_param(
                    'iiissssssssssisssss',
                    $institutionId, $sessId, $techId, $roll, $oldRoll, $r['FORM_NO'],
                    $name, $fname, $r['F_CNIC'], $r['PROFESSION'], $cnic,
                    $r['CONTACT'], $r['ADDRESS'], $className, $deptId,
                    $admType, $stShift, $stStatus, $enrDate
                );
                if (!$studentInsertStmt->execute()) {
                    throw new Exception("Error inserting student roll {$roll}: " . $studentInsertStmt->error);
                }
                $stId = (int)$conn->insert_id;
                if ($stId <= 0) {
                    throw new Exception("Student insert succeeded but insert_id was 0 for roll {$roll}");
                }

                $studentSessionMap[$stId] = $sessId;
                $metrics['students']['new_inserted']++;
            }

            // 3. Lifecycle Admission Entity & Reconciliation
            $admImportKey = "foxpro:addmition:{$recIdx}";
            $isDelete = (trim($r['DELETE'] ?? '') === 'T');
            $delDateRaw = trim($r['DEL_DATE'] ?? '');
            $cancellationDate = null;
            if ($isDelete) {
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $delDateRaw, $dm)) {
                    $cancellationDate = sprintf('%04d-%02d-%02d', $dm[1], $dm[2], $dm[3]);
                } else {
                    $cancellationDate = $enrDate;
                }
            }

            $memoRem = '';
            if ($fptFp && !empty($r['REM'])) {
                $memoRem = readMemoFast($fptFp, (int)$r['REM'], $memoBlockSize);
            }

            // Sum fees for collision tiebreaker
            $totalFees = 0.0;
            for ($k = 1; $k <= 14; $k++) {
                $totalFees += floatval($r["AMOUNT$k"] ?? 0);
            }
            $isCheck = (trim($r['CHECK'] ?? '') === 'T' || trim($r['CHECK'] ?? '') === '1');
            $concessionType = trim($r['CONCESSION'] ?? 'None') ?: 'None';
            if ($concessionType === 'Re - Adm') {
                $concessionType = 'Re-Adm';
            }

            $admStatus = 'active';
            $cancellationReason = null;
            $previousSupersededId = null;

            if ($isDelete) {
                $admStatus = 'cancelled';
                $cancellationReason = 'Cancelled in FoxPro' . (!empty($memoRem) ? ": $memoRem" : '');
                $metrics['lifecycle']['admissions_cancelled']++;
            } else {
                // Active roll collision check per session
                if (isset($activeRollHolders[$sessId][$roll])) {
                    $prevHolder = $activeRollHolders[$sessId][$roll];
                    $prevScore = ($prevHolder['chk'] ? 1000 : 0) + ($prevHolder['has_old_roll'] ? 500 : 0) + ($prevHolder['fees'] > 0 ? 100 : 0) + ($prevHolder['fees'] / 1000);
                    $currScore = ($isCheck ? 1000 : 0) + ($oldRoll !== '' ? 500 : 0) + ($totalFees > 0 ? 100 : 0) + ($totalFees / 1000);

                    if ($currScore > $prevScore) {
                        $admStatus = 'active';
                        $previousSupersededId = $prevHolder['admission_id'];
                        $activeRollHolders[$sessId][$roll] = [
                            'admission_id' => null,
                            'rec_idx' => $recIdx,
                            'chk' => $isCheck,
                            'has_old_roll' => ($oldRoll !== ''),
                            'fees' => $totalFees
                        ];
                        $metrics['lifecycle']['admissions_superseded']++;
                    } else {
                        $admStatus = 'dropped_out';
                        $cancellationReason = "Legacy roll collision - superseded by Rec #{$prevHolder['rec_idx']}";
                        $metrics['lifecycle']['admissions_superseded']++;
                    }
                } else {
                    $admStatus = 'active';
                    $activeRollHolders[$sessId][$roll] = [
                        'admission_id' => null,
                        'rec_idx' => $recIdx,
                        'chk' => $isCheck,
                        'has_old_roll' => ($oldRoll !== ''),
                        'fees' => $totalFees
                    ];
                    $metrics['lifecycle']['admissions_active']++;
                }
            }

            $admCheckStmt->bind_param('is', $institutionId, $admImportKey);
            if (!$admCheckStmt->execute()) {
                throw new Exception("Error checking admission key {$admImportKey}: " . $admCheckStmt->error);
            }
            $existingAdmRes = $admCheckStmt->get_result();

            $admissionId = null;
            if ($existingAdmRes->num_rows > 0) {
                $admissionId = (int)$existingAdmRes->fetch_assoc()['id'];
                $metrics['lifecycle']['admissions_linked']++;
            } else {
                // Check if an existing baseline admission exists for this student
                $admBaselineCheckStmt->bind_param('ii', $institutionId, $stId);
                if (!$admBaselineCheckStmt->execute()) {
                    throw new Exception("Error checking baseline admission for student {$stId}: " . $admBaselineCheckStmt->error);
                }
                $baseRes = $admBaselineCheckStmt->get_result();

                if ($baseRes && $baseRes->num_rows > 0) {
                    // Reuse & enrich baseline admission with FoxPro metadata
                    $baseRow = $baseRes->fetch_assoc();
                    $admissionId = (int)$baseRow['id'];

                    $admUpdateBaselineStmt->bind_param(
                        'ssiiissssssssissii',
                        $roll, $r['FORM_NO'],
                        $sessId, $deptId, $techId,
                        $className, $admType, $stShift,
                        $admStatus, $enrDate, $concessionType,
                        $cancellationDate, $cancellationReason,
                        $recIdx, $admImportKey, $memoRem,
                        $admissionId, $institutionId
                    );
                    if (!$admUpdateBaselineStmt->execute()) {
                        throw new Exception("Error updating baseline admission ID {$admissionId}: " . $admUpdateBaselineStmt->error);
                    }
                    $metrics['lifecycle']['admissions_linked']++;
                    $metrics['lifecycle']['admissions_total']++;
                } else {
                    // Completely new admission entity
                    $admInsertStmt->bind_param(
                        'iissiiisssssssisss',
                        $institutionId, $stId, $roll, $r['FORM_NO'],
                        $sessId, $deptId, $techId,
                        $className, $admType, $stShift,
                        $admStatus, $enrDate, $concessionType,
                        $cancellationDate, $cancellationReason,
                        $recIdx, $admImportKey, $memoRem
                    );
                    if (!$admInsertStmt->execute()) {
                        throw new Exception("Error inserting admission for student {$stId}: " . $admInsertStmt->error);
                    }
                    $admissionId = (int)$conn->insert_id;
                    if ($admissionId <= 0) {
                        throw new Exception("Failed to obtain insert_id for admission on student {$stId}");
                    }
                    $metrics['lifecycle']['admissions_total']++;
                }

                if ($previousSupersededId) {
                    $demoteStmt->bind_param('ii', $recIdx, $previousSupersededId);
                    if (!$demoteStmt->execute()) {
                        throw new Exception("Error demoting superseded admission {$previousSupersededId}: " . $demoteStmt->error);
                    }
                }

                if ($admStatus === 'active' && isset($activeRollHolders[$sessId][$roll])) {
                    $activeRollHolders[$sessId][$roll]['admission_id'] = $admissionId;
                }

                $actionType = ($admStatus === 'active') ? 'reactivate' : (($admStatus === 'cancelled') ? 'cancel' : 'dropout');
                $histReason = ($admStatus === 'cancelled') ? ($cancellationReason ?: 'Cancelled in FoxPro') : (($admStatus === 'dropped_out') ? $cancellationReason : 'Initial FoxPro migration import');
                $effectiveDate = ($admStatus === 'cancelled' && $cancellationDate) ? $cancellationDate : $enrDate;
                $statusHistStmt->bind_param(
                    'iiissssssiiissi',
                    $institutionId, $stId, $admissionId,
                    $actionType, $admStatus,
                    $effectiveDate,
                    $histReason, $memoRem,
                    $roll, $sessId, $deptId, $techId,
                    $stShift, $admType,
                    $recIdx
                );
                if (!$statusHistStmt->execute()) {
                    throw new Exception("Error inserting status history for admission {$admissionId}: " . $statusHistStmt->error);
                }
                $metrics['lifecycle']['status_history_rows']++;

                $changeType = ($oldRoll !== '') ? 'transfer' : 'initial_allotment';
                $rollReason = ($oldRoll !== '') ? "Legacy FoxPro roll transfer from $oldRoll to $roll" : 'Initial roll allotment';
                $oldRollVal = ($oldRoll !== '') ? $oldRoll : $roll;
                $rollHistStmt->bind_param(
                    'iiisssssi',
                    $institutionId, $stId, $admissionId,
                    $oldRollVal, $roll, $changeType,
                    $enrDate, $rollReason, $recIdx
                );
                if (!$rollHistStmt->execute()) {
                    throw new Exception("Error inserting roll history for admission {$admissionId}: " . $rollHistStmt->error);
                }
                $metrics['lifecycle']['roll_history_rows']++;
            }

            // Refunds
            for ($k = 1; $k <= 3; $k++) {
                $retAmt = floatval($r["RET_AMOUN$k"] ?? 0);
                if ($retAmt > 0) {
                    $refundKey = "foxpro:refund:{$recIdx}:RET_AMOUN{$k}";
                    $refundCheckStmt->bind_param('is', $institutionId, $refundKey);
                    if (!$refundCheckStmt->execute()) {
                        throw new Exception("Error checking refund key {$refundKey}: " . $refundCheckStmt->error);
                    }
                    if ($refundCheckStmt->get_result()->num_rows === 0) {
                        $retDateRaw = trim($r["RET_DATE$k"] ?? '');
                        $parsedRetDate = null;
                        if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $retDateRaw, $rm)) {
                            $parsedRetDate = sprintf('%04d-%02d-%02d', $rm[1], $rm[2], $rm[3]);
                        } else {
                            $parsedRetDate = $cancellationDate ?: $enrDate;
                        }
                        $retChal = trim($r["RET_CHAL$k"] ?? '');
                        $retReason = trim($r["RET_NAM$k"] ?? '') ?: 'Legacy FoxPro refund';
                        $fieldName = "RET_AMOUN$k";

                        $refundInsertStmt->bind_param(
                            'iiidsssisds',
                            $institutionId, $stId, $admissionId,
                            $retAmt, $parsedRetDate, $retChal, $retReason,
                            $recIdx, $fieldName, $retAmt, $refundKey
                        );
                        if (!$refundInsertStmt->execute()) {
                            throw new Exception("Error inserting refund for admission {$admissionId}: " . $refundInsertStmt->error);
                        }
                        $metrics['lifecycle']['refunds_count']++;
                        $metrics['lifecycle']['refunds_total_amount'] += $retAmt;
                    }
                }
            }

            // Populate mapping with all roll representations (exact, uppercase, canonical)
            if ($roll !== '') {
                $studentMapping[$roll] = $stId;
                $studentMapping[strtoupper($roll)] = $stId;
                $studentMapping[canonicalRoll($roll)] = $stId;
            }
            if ($oldRoll !== '') {
                $studentMapping[$oldRoll] = $stId;
                $studentMapping[strtoupper($oldRoll)] = $stId;
                $studentMapping[canonicalRoll($oldRoll)] = $stId;
            }
        }

        if ($stage === 'students') {
            if ($isDryRun) {
                $conn->rollback();
                echo "  [DRY-RUN COMPLETE] Stage 2 validated in transaction and rolled back.\n";
            } else {
                $conn->commit();
            }
        }
        $metrics['students']['final_expected'] = $metrics['students']['existing_live'] + $metrics['students']['new_inserted'];

        echo "  [OK] Student & Admission Lifecycle Stage Summary:\n";
        echo "       - Total FoxPro Records:       " . $metrics['students']['foxpro_total'] . "\n";
        echo "       - Excluded (Blanks/Ghosts):   " . $metrics['students']['foxpro_excluded'] . "\n";
        echo "       - Verified Active Students:   " . $metrics['students']['foxpro_verified'] . "\n";
        echo "       - Existing Students Linked:   " . $metrics['students']['linked_existing'] . "\n";
        echo "       - Completely New to Insert:   " . $metrics['students']['new_inserted'] . "\n";
        echo "       - Active Admissions:          " . $metrics['lifecycle']['admissions_active'] . "\n";
        echo "       - Cancelled Admissions:       " . $metrics['lifecycle']['admissions_cancelled'] . "\n";
        echo "       - Superseded (Dropout):       " . $metrics['lifecycle']['admissions_superseded'] . "\n";
        echo "       - Total Admissions Created:   " . $metrics['lifecycle']['admissions_total'] . "\n";
        echo "       - Refunds Recorded:           " . $metrics['lifecycle']['refunds_count'] . " (Rs. " . number_format($metrics['lifecycle']['refunds_total_amount'], 2) . ")\n";
        echo "       - Expected Final Students:    " . $metrics['students']['final_expected'] . "\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR in student migration: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    }
}

// ==============================================================================
// STAGE 3: MIGRATE FEES & PAYMENTS (IDEMPOTENT & AUDITED)
// ==============================================================================
// STAGE 3: MIGRATE FEES & PAYMENTS (IDEMPOTENT & AUDITED)
// ==============================================================================
if ($stage === 'all' || $stage === 'fees') {
    echo "STAGE 3: Fee Installments, Invoices & Captured Payments...\n";
    $admData = readDbfFast($sourceDir . '/addmition.dbf');

    // Populate student mapping from database if running --stage=fees independently
    if (empty($studentMapping)) {
        $resMap = $conn->query("SELECT id, roll_no, old_roll_no, session_id FROM students WHERE institution_id = $institutionId");
        if ($resMap) {
            while ($row = $resMap->fetch_assoc()) {
                $sid = (int)$row['id'];
                $sess = (int)$row['session_id'];
                $rno = trim($row['roll_no'] ?? '');
                $oldRno = trim($row['old_roll_no'] ?? '');
                if ($rno !== '') {
                    $studentMapping[$rno] = $sid;
                    $studentMapping[strtoupper($rno)] = $sid;
                    $studentMapping[canonicalRoll($rno)] = $sid;
                }
                if ($oldRno !== '') {
                    $studentMapping[$oldRno] = $sid;
                    $studentMapping[strtoupper($oldRno)] = $sid;
                    $studentMapping[canonicalRoll($oldRno)] = $sid;
                }
                $studentSessionMap[$sid] = $sess;
            }
        }
    }

    $invCheckStmt = $conn->prepare("SELECT id, paid_amount FROM fee_invoices WHERE institution_id = ? AND session_id = ? AND student_id = ? AND installment_no = ? AND title = ? AND due_date = ?");
    $invInsertStmt = $conn->prepare("INSERT INTO fee_invoices (
        institution_id, session_id, student_id, installment_no, academic_year_no, title,
        due_date, total_amount, paid_amount, status, token, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

    $itemInsertStmt = $conn->prepare("INSERT INTO fee_invoice_items (
        institution_id, invoice_id, fee_head_code, fee_head_title, category_type,
        amount, discount_amount, paid_amount, sort_order, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, 1, NOW(), NOW())");

    $payCheckStmt = $conn->prepare("SELECT id FROM fee_payments WHERE invoice_id = ? AND transaction_ref = ?");
    $payInsertStmt = $conn->prepare("INSERT INTO fee_payments (
        institution_id, session_id, invoice_id, student_id, amount, payment_method,
        transaction_ref, payment_date, status, notes, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, 'cash', ?, ?, 'captured', ?, NOW(), NOW())");

    if ($stage === 'fees') $conn->begin_transaction();
    $sourcePaidTotal = 0.0;
    $orphanRecords = [];
    $sourceFileTotals = ['addmition_dbf' => 0.0, 'other_fee_dbf' => 0.0, 'other_fee_ii_dbf' => 0.0];
    $counterWalkinPaid = 0.0;
    $alumniVocationalPaid = 0.0;
    $ghostSlotsPaid = 0.0;
    $enrolledStudentPaid = 0.0;

    try {
        // 1. Process 14 Installments per student
        foreach ($admData['records'] as $r) {
            $recIdx = $r['_rec_idx'];
            $roll = trim($r['ROLL_NO'] ?? '');
            $stId = $studentMapping[$roll] ?? ($studentMapping[strtoupper($roll)] ?? ($studentMapping[canonicalRoll($roll)] ?? null));
            $stSessId = $stId ? ($studentSessionMap[$stId] ?? 1) : 1;
            $yadm = trim($r['YEAR_ADM'] ?? '');
            $course = trim($r['COURSE'] ?? '');
            $corNo = trim($r['COR_NO'] ?? '');
            $isDirect = (str_contains($yadm, 'II') || $course === 'Diploma 2nd Year Admission' || $corNo === 'D');

            for ($insNo = 1; $insNo <= 14; $insNo++) {
                $amt = (float)($r["AMOUNT$insNo"] ?? 0);
                $vno = trim($r["V_NO$insNo"] ?? '');
                $flag = strtoupper(trim($r["AM$insNo"] ?? ''));
                $isPaid = ($flag === 'T' || $flag === '1' || ($amt > 0 && $vno !== ''));

                if ($isPaid && $amt > 0) {
                    $sourceFileTotals['addmition_dbf'] += $amt;
                }

                // If ghost or blank student slot, track in orphan audit ledger
                if (!$stId) {
                    if ($isPaid && $amt > 0) {
                        $ghostSlotsPaid += $amt;
                        $metrics['fees']['orphan_counts']['ghost_slot_rows']++;
                        $orphanRecords[] = [
                            'source_file' => 'addmition.dbf',
                            'type' => 'ghost_blank_student_slot',
                            'rec_idx' => $recIdx,
                            'roll_no' => $roll,
                            'payer_name' => trim($r['NAME'] ?? ''),
                            'fee_desc' => "Tuition Installment $insNo",
                            'voucher_no' => $vno,
                            'date' => $r["DATE$insNo"] ?? '',
                            'amount' => $amt
                        ];
                    }
                    continue;
                }

                // Lateral Entry Rule: Bypasses 1st year installments 1, 2, 3, 10, 13, 14 per foxpro.md!
                if ($isDirect && in_array($insNo, [1, 2, 3, 10, 13, 14], true)) continue;

                $amt = (float)($r["AMOUNT$insNo"] ?? 0);
                $vno = trim($r["V_NO$insNo"] ?? '');
                $flag = strtoupper(trim($r["AM$insNo"] ?? ''));
                $isPaid = ($flag === 'T' || $flag === '1' || ($amt > 0 && $vno !== ''));

                if ($amt <= 0 && $vno === '') continue;

                $headKey = "TUITION_INST_$insNo";
                $headCfg = $migrationConfig['fee_heads'][$headKey] ?? ['title' => "Installment $insNo", 'code' => "TUT-INS-$insNo", 'category' => 'tuition_academic'];
                $title = $headCfg['title'];
                $headCode = $headCfg['code'];
                $headCat = $headCfg['category'] ?? 'tuition_academic';

                $invStatus = $isPaid ? 'paid' : 'unpaid';
                $paidAmt = $isPaid ? $amt : 0.00;
                $acadYear = ($insNo <= 3) ? 1 : (($insNo <= 7) ? 2 : 3);

                $rawDate = trim($r["DATE$insNo"] ?? '');
                $dueDate = null;
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $rawDate, $dm)) {
                    $dueDate = sprintf('%04d-%02d-%02d', $dm[1], $dm[2], $dm[3]);
                }
                if (!$dueDate) {
                    $cleanYadm = str_replace(['-II', ' II'], '', trim($r['YEAR_ADM'] ?? ''));
                    $dueDate = $migrationConfig['sessions'][$cleanYadm]['start_date'] ?? '2025-08-01';
                }

                $invId = null;
                $invCheckStmt->bind_param('iiiiss', $institutionId, $stSessId, $stId, $insNo, $title, $dueDate);
                if (!$invCheckStmt->execute()) {
                    throw new Exception("Error checking invoice for student {$stId}, ins {$insNo}: " . $invCheckStmt->error);
                }
                $resInv = $invCheckStmt->get_result();

                if ($resInv->num_rows > 0) {
                    $invRow = $resInv->fetch_assoc();
                    $invId = (int)$invRow['id'];
                    $metrics['fees']['invoices_reused']++;
                } else {
                    $invoiceToken = bin2hex(random_bytes(32));
                    $invInsertStmt->bind_param('iiiiissddss', $institutionId, $stSessId, $stId, $insNo, $acadYear, $title, $dueDate, $amt, $paidAmt, $invStatus, $invoiceToken);
                    if (!$invInsertStmt->execute()) {
                        throw new Exception("Error inserting invoice for student {$stId}, ins {$insNo}: " . $invInsertStmt->error);
                    }
                    $invId = (int)$conn->insert_id;
                    if ($invId <= 0) {
                        throw new Exception("Failed to obtain insert_id for invoice on student {$stId}");
                    }
                    $metrics['fees']['invoices_created']++;

                    // Insert Line Item into fee_invoice_items
                    $itemInsertStmt->bind_param('iisssdd', $institutionId, $invId, $headCode, $title, $headCat, $amt, $paidAmt);
                    if (!$itemInsertStmt->execute()) {
                        throw new Exception("Error inserting invoice item for invoice {$invId}: " . $itemInsertStmt->error);
                    }
                }

                $metrics['fees']['total_amount_billed'] += $amt;

                // Process Payment
                if ($isPaid && $amt > 0) {
                    $sourcePaidTotal += $amt;
                    $pDate = $dueDate;

                    $payId = null;
                    if ($invId) {
                        $payCheckStmt->bind_param('is', $invId, $vno);
                        if (!$payCheckStmt->execute()) {
                            throw new Exception("Error checking payment for invoice {$invId}: " . $payCheckStmt->error);
                        }
                        $resPay = $payCheckStmt->get_result();
                        if ($resPay->num_rows > 0) {
                            $payId = (int)$resPay->fetch_assoc()['id'];
                            $metrics['fees']['payments_reused']++;
                        }
                    }

                    if (!$payId && $invId) {
                        $notes = $title;
                        $payInsertStmt->bind_param('iiiidsss', $institutionId, $stSessId, $invId, $stId, $amt, $vno, $pDate, $notes);
                        if (!$payInsertStmt->execute()) {
                            throw new Exception("Error inserting payment for invoice {$invId}: " . $payInsertStmt->error);
                        }
                        $metrics['fees']['payments_captured']++;
                    }
                    $metrics['fees']['total_amount_collected'] += $amt;
                }
            }
        }
        unset($admData);

        // 2. Process Other Fees (both other_fee.dbf AND other_fee_ii.dbf)
        $otherFeeFiles = ['other_fee.dbf', 'other_fee_ii.dbf'];
        $usedOtherInvoiceKeys = [];

        foreach ($otherFeeFiles as $ofFile) {
            $ofPath = $sourceDir . '/' . $ofFile;
            if (!file_exists($ofPath)) continue;
            $ofData = readDbfFast($ofPath);
            if (!$ofData) continue;
            $fileKey = ($ofFile === 'other_fee.dbf') ? 'other_fee_dbf' : 'other_fee_ii_dbf';

            foreach ($ofData['records'] as $r) {
                $amt = (float)($r['AMOUNT1'] ?? 0);
                $vno = trim($r['V_NO1'] ?? '');
                $flag = strtoupper(trim($r['AM1'] ?? ''));
                $isPaid = ($flag === 'T' || $flag === '1' || ($amt > 0 && $vno !== ''));

                if ($amt <= 0 && $vno === '') continue;
                if (trim($r['FORM_NO'] ?? '') === '0000') continue;

                if ($isPaid && $amt > 0) {
                    $sourceFileTotals[$fileKey] += $amt;
                }

                $roll = trim($r['ROLL_NO'] ?? '');
                $stId = $studentMapping[$roll] ?? ($studentMapping[strtoupper($roll)] ?? ($studentMapping[canonicalRoll($roll)] ?? null));

                // If not matched to an enrolled DAE student, track in orphan/counter audit ledger
                if (!$stId) {
                    if ($isPaid && $amt > 0) {
                        $rawDesc = trim($r['DESC'] ?? '');
                        if ($rawDesc === '') $rawDesc = 'Other Fee';
                        $pName = trim($r['NAME'] ?? '');
                        $pDate = trim($r['DATE1'] ?? '');

                        if ($roll === '') {
                            $counterWalkinPaid += $amt;
                            $metrics['fees']['orphan_counts']['counter_walkin_rows']++;
                            $orphanRecords[] = [
                                'source_file' => $ofFile,
                                'type' => 'counter_walkin_prospectus',
                                'rec_idx' => $r['_rec_idx'],
                                'payer_name' => $pName,
                                'fee_desc' => $rawDesc,
                                'voucher_no' => $vno,
                                'date' => $pDate,
                                'amount' => $amt
                            ];
                        } else {
                            $alumniVocationalPaid += $amt;
                            $metrics['fees']['orphan_counts']['alumni_vocational_rows']++;
                            $orphanRecords[] = [
                                'source_file' => $ofFile,
                                'type' => 'pre2017_alumni_vocational',
                                'rec_idx' => $r['_rec_idx'],
                                'roll_no' => $roll,
                                'payer_name' => $pName,
                                'fee_desc' => $rawDesc,
                                'voucher_no' => $vno,
                                'date' => $pDate,
                                'amount' => $amt
                            ];
                        }
                    }
                    continue;
                }
                $stSessId = $studentSessionMap[$stId] ?? 1;

                $rawDesc = trim($r['DESC'] ?? '');
                if ($rawDesc === '') $rawDesc = 'Other Fee';
                $canonDesc = $migrationConfig['fee_head_aliases'][strtolower($rawDesc)] ?? $rawDesc;
                $headCfg = $migrationConfig['fee_heads'][$canonDesc] ?? null;
                $headCode = $headCfg['code'] ?? strtoupper(preg_replace('/[^a-zA-Z0-9]+/', '-', substr($canonDesc, 0, 20)));
                $headCat = $headCfg['category'] ?? (str_contains(strtolower($canonDesc), 'sbte') ? 'sbte_board' : 'other_auxiliary');
                $canonTitle = $headCfg['title'] ?? $canonDesc;

                $rawDate = trim($r['DATE1'] ?? '');
                $dueDate = null;
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $rawDate, $dm)) {
                    $y = (int)$dm[1]; $mon = (int)$dm[2]; $day = (int)$dm[3];
                    if ($y >= 1990 && $y <= 2035 && $mon >= 1 && $mon <= 12 && $day >= 1 && $day <= 31) {
                        $dueDate = sprintf('%04d-%02d-%02d', $y, $mon, $day);
                    }
                }
                if (!$dueDate) {
                    $dueDate = '2025-08-01';
                }

                // Disambiguate title to preserve individual charges and prevent collapsing
                $baseTitle = $canonTitle;
                if ($vno !== '') {
                    $baseTitle .= " (Voucher #$vno)";
                }
                $title = $baseTitle;
                $key = "$stId|$title|$dueDate";
                if (isset($usedOtherInvoiceKeys[$key])) {
                    $seq = 2;
                    while (isset($usedOtherInvoiceKeys["$stId|$baseTitle #$seq|$dueDate"])) {
                        $seq++;
                    }
                    $title = "$baseTitle #$seq";
                    $key = "$stId|$title|$dueDate";
                }
                $usedOtherInvoiceKeys[$key] = true;

                $insNo = 0;
                $invStatus = $isPaid ? 'paid' : 'unpaid';
                $paidAmt = $isPaid ? $amt : 0.00;
                $acadYear = 1;

                $invId = null;
                $invCheckStmt->bind_param('iiiiss', $institutionId, $stSessId, $stId, $insNo, $title, $dueDate);
                if (!$invCheckStmt->execute()) {
                    throw new Exception("Error checking other fee invoice for student {$stId}: " . $invCheckStmt->error);
                }
                $resInv = $invCheckStmt->get_result();

                if ($resInv->num_rows > 0) {
                    $invRow = $resInv->fetch_assoc();
                    $invId = (int)$invRow['id'];
                    $metrics['fees']['invoices_reused']++;
                } else {
                    $invoiceToken = bin2hex(random_bytes(32));
                    $invInsertStmt->bind_param('iiiiissddss', $institutionId, $stSessId, $stId, $insNo, $acadYear, $title, $dueDate, $amt, $paidAmt, $invStatus, $invoiceToken);
                    if (!$invInsertStmt->execute()) {
                        throw new Exception("Error inserting other fee invoice for student {$stId}: " . $invInsertStmt->error);
                    }
                    $invId = (int)$conn->insert_id;
                    if ($invId <= 0) {
                        throw new Exception("Failed to obtain insert_id for other fee invoice on student {$stId}");
                    }
                    $metrics['fees']['invoices_created']++;

                    // Insert Line Item into fee_invoice_items
                    $itemInsertStmt->bind_param('iisssdd', $institutionId, $invId, $headCode, $canonTitle, $headCat, $amt, $paidAmt);
                    if (!$itemInsertStmt->execute()) {
                        throw new Exception("Error inserting other fee invoice item for invoice {$invId}: " . $itemInsertStmt->error);
                    }
                }

                $metrics['fees']['total_amount_billed'] += $amt;

                if ($isPaid && $amt > 0) {
                    $sourcePaidTotal += $amt;
                    $pDate = $dueDate;

                    $payId = null;
                    if ($invId) {
                        $payCheckStmt->bind_param('is', $invId, $vno);
                        if (!$payCheckStmt->execute()) {
                            throw new Exception("Error checking other fee payment for invoice {$invId}: " . $payCheckStmt->error);
                        }
                        $resPay = $payCheckStmt->get_result();
                        if ($resPay->num_rows > 0) {
                            $payId = (int)$resPay->fetch_assoc()['id'];
                            $metrics['fees']['payments_reused']++;
                        }
                    }

                    if (!$payId && $invId) {
                        $notes = $title;
                        $payInsertStmt->bind_param('iiiidsss', $institutionId, $stSessId, $invId, $stId, $amt, $vno, $pDate, $notes);
                        if (!$payInsertStmt->execute()) {
                            throw new Exception("Error inserting other fee payment for invoice {$invId}: " . $payInsertStmt->error);
                        }
                        $metrics['fees']['payments_captured']++;
                    }
                    $metrics['fees']['total_amount_collected'] += $amt;
                }
            }
            unset($ofData);
        }

        $grandSourcePaidTotal = $sourceFileTotals['addmition_dbf'] + $sourceFileTotals['other_fee_dbf'] + $sourceFileTotals['other_fee_ii_dbf'];
        $enrolledStudentPaid = $metrics['fees']['total_amount_collected'];
        $totalAccounted = $enrolledStudentPaid + $counterWalkinPaid + $alumniVocationalPaid + $ghostSlotsPaid;
        $unexplainedDiscrepancy = round(abs($grandSourcePaidTotal - $totalAccounted), 2);

        $metrics['fees']['grand_source_paid_total'] = $grandSourcePaidTotal;
        $metrics['fees']['source_files'] = $sourceFileTotals;
        $metrics['fees']['reconciliation'] = [
            'enrolled_student_ledger' => $enrolledStudentPaid,
            'counter_walkin_prospectus' => $counterWalkinPaid,
            'pre2017_alumni_vocational' => $alumniVocationalPaid,
            'ghost_blank_student_slots' => $ghostSlotsPaid,
            'total_accounted' => $totalAccounted,
            'unexplained_discrepancy' => $unexplainedDiscrepancy
        ];
        $metrics['fees']['unexplained_discrepancy'] = $unexplainedDiscrepancy;

        if ($isDryRun) {
            $conn->rollback();
            echo "  [DRY-RUN COMPLETE] Full transactional execution validated 100% of inserts, updates, constraints, and generated columns. Rolled back successfully.\n";
        } else {
            $conn->commit();
            echo "  [PRODUCTION MIGRATION COMPLETE] All stages committed successfully.\n";
        }
        echo "  [OK] Fee Stage Summary:\n";
        echo "       - Invoices Created:        " . $metrics['fees']['invoices_created'] . "\n";
        echo "       - Invoices Reused:         " . $metrics['fees']['invoices_reused'] . "\n";
        echo "       - Payments Captured:       " . $metrics['fees']['payments_captured'] . "\n";
        echo "       - Payments Reused:         " . $metrics['fees']['payments_reused'] . "\n";
        echo "       - Total Amount Billed:     Rs. " . number_format($metrics['fees']['total_amount_billed'], 2) . "\n";
        echo "       - Total Amount Collected:  Rs. " . number_format($metrics['fees']['total_amount_collected'], 2) . "\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR in fee migration: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    }
}

// -----------------------------------------------------------------------------
// 5. Final Report Output & Artifacts
// -----------------------------------------------------------------------------
$disc = $metrics['fees']['unexplained_discrepancy'] ?? 0.0;
$isSuccess = ($disc == 0.0);
$modeTag = $isDryRun ? 'dry_run' : 'executed';

echo "===============================================================================\n";
echo "    ScholarAIMS Production Migration - Execution Report Summary                \n";
echo "===============================================================================\n";
echo "Batch ID:                      $batchId\n";
echo "Execution Mode:                " . ($isDryRun ? "DRY-RUN (Simulated, ZERO writes to live DB)" : "LIVE PRODUCTION WRITES COMPLETED") . "\n";
echo "Migration Stage:               $stage\n";
echo "Existing ScholarAIMS Students: " . $metrics['students']['existing_live'] . "\n";
echo "FoxPro Records Verified:       " . $metrics['students']['foxpro_verified'] . "\n";
echo "Existing Students Linked:      " . $metrics['students']['linked_existing'] . "\n";
echo "New Students to Insert:        " . $metrics['students']['new_inserted'] . "\n";
echo "Expected Final Students:       " . $metrics['students']['final_expected'] . "\n";
echo "-------------------------------------------------------------------------------\n";
echo "FINANCIAL RECONCILIATION BREAKDOWN (100% OF FOXPRO FUNDS AUDITED):\n";
echo "  1. Grand Total FoxPro Source Paid:  Rs. " . number_format($metrics['fees']['grand_source_paid_total'], 2) . "\n";
echo "     - addmition.dbf:                 Rs. " . number_format($metrics['fees']['source_files']['addmition_dbf'], 2) . "\n";
echo "     - other_fee.dbf:                 Rs. " . number_format($metrics['fees']['source_files']['other_fee_dbf'], 2) . "\n";
echo "     - other_fee_ii.dbf:              Rs. " . number_format($metrics['fees']['source_files']['other_fee_ii_dbf'], 2) . "\n";
echo "  2. Enrolled DAE Student Ledger:     Rs. " . number_format($metrics['fees']['reconciliation']['enrolled_student_ledger'], 2) . "\n";
echo "     - Invoices Created / Reused:     " . ($metrics['fees']['invoices_created'] + $metrics['fees']['invoices_reused']) . "\n";
echo "     - Payments Captured / Reused:    " . ($metrics['fees']['payments_captured'] + $metrics['fees']['payments_reused']) . "\n";
echo "  3. Walk-in Counter / Prospectus:    Rs. " . number_format($metrics['fees']['reconciliation']['counter_walkin_prospectus'], 2) . " (" . $metrics['fees']['orphan_counts']['counter_walkin_rows'] . " records)\n";
echo "  4. Pre-2017 Alumni / Vocational:    Rs. " . number_format($metrics['fees']['reconciliation']['pre2017_alumni_vocational'], 2) . " (" . $metrics['fees']['orphan_counts']['alumni_vocational_rows'] . " records)\n";
echo "  5. Excluded Ghost Student Slots:    Rs. " . number_format($metrics['fees']['reconciliation']['ghost_blank_student_slots'], 2) . " (" . $metrics['fees']['orphan_counts']['ghost_slot_rows'] . " records)\n";
echo "-------------------------------------------------------------------------------\n";
echo "Total Accounted & Audited:            Rs. " . number_format($metrics['fees']['reconciliation']['total_accounted'], 2) . "\n";
echo "Unexplained Discrepancy:              Rs. " . number_format($disc, 2) . ($disc == 0.0 ? " (ZERO [OK])" : " (DISCREPANCY DETECTED!)") . "\n";
echo "Status:                               " . ($isSuccess ? ($isDryRun ? "DRY-RUN SUCCESSFUL - READY FOR PRODUCTION" : "PRODUCTION MIGRATION COMPLETE") : "FAILED - UNEXPLAINED DISCREPANCY DETECTED") . "\n";
echo "===============================================================================\n\n";

// Save Stage-Specific Audit Log
$reportPath = __DIR__ . "/reports/production_migration_{$modeTag}_stage_{$stage}_" . date('Ymd_His') . '.json';
file_put_contents($reportPath, json_encode($metrics, JSON_PRETTY_PRINT));
echo "Saved audit log to $reportPath\n";

// Maintain Authoritative Full-Run Pointer
if ($stage === 'all') {
    $latestFullReportPath = __DIR__ . "/reports/production_migration_latest_full_{$modeTag}.json";
    file_put_contents($latestFullReportPath, json_encode($metrics, JSON_PRETTY_PRINT));
    echo "Updated authoritative latest full run log at $latestFullReportPath\n";
}

// Save Itemized Orphan & Counter Fee Ledger
if (!empty($orphanRecords)) {
    $orphanReportPath = __DIR__ . "/reports/orphan_and_counter_fees_audit_{$batchId}.json";
    file_put_contents($orphanReportPath, json_encode([
        'batch_id' => $batchId,
        'timestamp' => date('Y-m-d H:i:s'),
        'total_orphan_count' => count($orphanRecords),
        'total_orphan_amount' => $metrics['fees']['reconciliation']['counter_walkin_prospectus'] + $metrics['fees']['reconciliation']['pre2017_alumni_vocational'] + $metrics['fees']['reconciliation']['ghost_blank_student_slots'],
        'breakdown' => [
            'counter_walkin_prospectus' => [
                'count' => $metrics['fees']['orphan_counts']['counter_walkin_rows'],
                'amount' => $metrics['fees']['reconciliation']['counter_walkin_prospectus']
            ],
            'pre2017_alumni_vocational' => [
                'count' => $metrics['fees']['orphan_counts']['alumni_vocational_rows'],
                'amount' => $metrics['fees']['reconciliation']['pre2017_alumni_vocational']
            ],
            'ghost_blank_student_slots' => [
                'count' => $metrics['fees']['orphan_counts']['ghost_slot_rows'],
                'amount' => $metrics['fees']['reconciliation']['ghost_blank_student_slots']
            ]
        ],
        'records' => $orphanRecords
    ], JSON_PRETTY_PRINT));
    echo "Saved itemized orphan/counter fee ledger to $orphanReportPath\n";
}
