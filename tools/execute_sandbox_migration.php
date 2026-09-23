<?php
/**
 * ScholarAIMS - Complete FoxPro to ScholarAIMS Sandbox Migration Engine
 * 
 * Executes full, idempotent, transaction-safe migration of:
 *   1. Master Prerequisites (Historical Sessions, Technologies, Classes, Fee Heads)
 *   2. Student Admissions (Deduplicated, resolving lateral entry and excluding ghost slots)
 *   3. Fee Plans, Installments, Other Fees & Paid Receipts
 * 
 * STRICT SECURITY GUARD:
 *   Operates exclusively on `scholaraims_migration_test`.
 *   Fails closed immediately if the live production database is detected.
 * 
 * Usage:
 *   php tools/execute_sandbox_migration.php [--stage=all|prerequisites|students|fees] [--test-rollback]
 */

if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line.\n");
}

define('SUPPRESS_ERROR_HANDLER', true);
ini_set('memory_limit', '2048M');
require_once __DIR__ . '/../connection/db_config.php';
$migrationConfig = require __DIR__ . '/migration_config.php';

$options = getopt('', [
    'stage::',
    'source::',
    'institution-id::',
    'test-rollback',
    'help'
]);

if (isset($options['help'])) {
    echo "Usage: php tools/execute_sandbox_migration.php [options]\n";
    echo "Options:\n";
    echo "  --stage=all|prerequisites|students|fees (default: all)\n";
    echo "  --source=PATH       Path to FoxPro DBF directory\n";
    echo "  --institution-id=ID Target institution ID (default: 1)\n";
    echo "  --test-rollback     Run deliberate transactional rollback drill and exit\n";
    echo "  --help              Display this help\n";
    exit(0);
}

$stage = $options['stage'] ?? 'all';
$sourceDir = $options['source'] ?? $migrationConfig['source_directory'];
$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : $migrationConfig['target_institution_id'];
$isRollbackTest = isset($options['test-rollback']);

$targetDb = 'scholaraims_migration_test';

echo "===============================================================================\n";
echo "    ScholarAIMS - FoxPro Migration Engine (Sandbox Rehearsal)                  \n";
echo "===============================================================================\n";
echo "Target Sandbox Database: $targetDb\n";
echo "Source Data Directory:   $sourceDir\n";
echo "Target Institution:      $institutionId\n";
echo "Execution Stage:         $stage\n";
echo "Timestamp:               " . date('Y-m-d H:i:s') . "\n";
echo "-------------------------------------------------------------------------------\n\n";

// ==============================================================================
// 1. STRICT DATABASE ISOLATION GUARD
// ==============================================================================
echo "Checking Database Security Guard...\n";
if (!$conn->select_db($targetDb)) {
    die("FATAL ERROR: Could not select sandbox database `$targetDb`. Run tools/setup_sandbox_database.php first.\n");
}

$dbCheckRes = $conn->query("SELECT DATABASE()");
$activeDb = $dbCheckRes ? $dbCheckRes->fetch_row()[0] : '';
if ($activeDb !== $targetDb) {
    die("FATAL SECURITY ABORT: Active database is '$activeDb', NOT '$targetDb'. Halting to protect production!\n");
}
if (strtolower($activeDb) === 'scholaraims') {
    die("FATAL SECURITY ABORT: Live production database 'scholaraims' detected in sandbox script! Immediate termination!\n");
}
echo "  [PASSED] Database guard confirmed. Connected strictly to `$activeDb`.\n\n";

/**
 * Fast DBF Reader
 */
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
            $row[$f['name']] = $val;
        }
        $row['_rec_idx'] = $r + 1;
        $records[] = $row;
    }
    fclose($fp);
    return ['records' => $records];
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

// ==============================================================================
// ROLLBACK TEST DRILL
// ==============================================================================
if ($isRollbackTest) {
    echo "===============================================================================\n";
    echo "    STARTING TRANSACTION ROLLBACK CONTROLLED DRILL                             \n";
    echo "===============================================================================\n";
    
    $cntBefore = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = $institutionId")->fetch_row()[0];
    echo "Student count before test transaction: $cntBefore\n";
    
    $conn->begin_transaction();
    try {
        echo "Inserting 3 dummy records inside transaction...\n";
        $conn->query("INSERT INTO students (institution_id, roll_no, name, admission_type, status, created_at, updated_at) VALUES ($institutionId, 'TEST-RB-1', 'Rollback Student 1', 'regular', 'active', NOW(), NOW())");
        $conn->query("INSERT INTO students (institution_id, roll_no, name, admission_type, status, created_at, updated_at) VALUES ($institutionId, 'TEST-RB-2', 'Rollback Student 2', 'regular', 'active', NOW(), NOW())");
        $conn->query("INSERT INTO students (institution_id, roll_no, name, admission_type, status, created_at, updated_at) VALUES ($institutionId, 'TEST-RB-3', 'Rollback Student 3', 'regular', 'active', NOW(), NOW())");
        
        $cntInside = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = $institutionId")->fetch_row()[0];
        echo "Student count inside uncommitted transaction: $cntInside (Expected: " . ($cntBefore + 3) . ")\n";
        
        echo "Triggering intentional failure exception...\n";
        throw new RuntimeException("Deliberate rollback drill trigger!");
    } catch (Throwable $e) {
        echo "Caught simulated error: " . $e->getMessage() . "\n";
        $conn->rollback();
        echo "Executed \$conn->rollback().\n";
    }
    
    $cntAfter = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = $institutionId")->fetch_row()[0];
    echo "Student count after rollback: $cntAfter\n";
    
    if ($cntBefore === $cntAfter) {
        echo "  [PASSED] Rollback drill 100% successful! No partial data persisted.\n";
        echo "===============================================================================\n";
        exit(0);
    } else {
        echo "  [FAILED] Rollback drill failed: count mismatch!\n";
        exit(1);
    }
}

// Result tracking
$metrics = [
    'prerequisites_seeded' => [
        'sessions' => 0,
        'technologies' => 0,
        'classes' => 0,
        'fee_heads' => 0
    ],
    'students' => [
        'total_foxpro' => 0,
        'imported_new' => 0,
        'reused_existing' => 0,
        'rejected_excluded' => 0,
        'regular' => 0,
        'direct_2nd' => 0
    ],
    'lifecycle' => [
        'admissions_total' => 0,
        'admissions_active' => 0,
        'admissions_cancelled' => 0,
        'admissions_superseded' => 0,
        'admissions_reused' => 0,
        'status_history_rows' => 0,
        'roll_history_rows' => 0,
        'refunds_count' => 0,
        'refunds_total_amount' => 0.0
    ],
    'fees' => [
        'installment_invoices_new' => 0,
        'installment_invoices_reused' => 0,
        'other_fee_invoices_new' => 0,
        'other_fee_invoices_reused' => 0,
        'payments_new' => 0,
        'payments_reused' => 0,
        'total_imported_paid_pkr' => 0.0
    ]
];

// ==============================================================================
// STAGE 1: SEED MASTER PREREQUISITES (IDEMPOTENT)
// ==============================================================================
if ($stage === 'all' || $stage === 'prerequisites') {
    echo "Step 1: Seeding Master Data Prerequisites in `$targetDb`...\n";
    $conn->begin_transaction();
    try {
        // 1. Historical Academic Sessions
        $sessStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?");
        $sessInsert = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");

        foreach ($migrationConfig['sessions'] as $fpYear => $sCfg) {
            $cName = $sCfg['canonical_name'];
            $sessStmt->bind_param('is', $institutionId, $cName);
            if (!$sessStmt->execute()) {
                throw new Exception("Error checking session {$cName}: " . $sessStmt->error);
            }
            if ($sessStmt->get_result()->num_rows === 0) {
                $sessInsert->bind_param('issssi', $institutionId, $cName, $cName, $sCfg['start_date'], $sCfg['end_date'], $sCfg['is_active']);
                if (!$sessInsert->execute()) {
                    throw new Exception("Error inserting session {$cName}: " . $sessInsert->error);
                }
                $metrics['prerequisites_seeded']['sessions']++;
            }
        }

        // 2. Department D.A.E
        $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId AND name = 'D.A.E'");
        if ($deptRes->num_rows > 0) {
            $deptId = (int)$deptRes->fetch_assoc()['id'];
        } else {
            if (!$conn->query("INSERT INTO departments (institution_id, name, description, created_at, updated_at) VALUES ($institutionId, 'D.A.E', 'Diploma of Associate Engineering', NOW(), NOW())")) {
                throw new Exception("Error inserting D.A.E department: " . $conn->error);
            }
            $deptId = $conn->insert_id;
        }

        // 3. Technologies
        $techStmt = $conn->prepare("SELECT id FROM technologies WHERE dept_id = ? AND (name = ? OR code = ?)");
        $techInsert = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");

        foreach ($migrationConfig['technologies'] as $fpTech => $tCfg) {
            $tName = $tCfg['canonical_name'];
            $tCode = $tCfg['code'];
            $techStmt->bind_param('iss', $deptId, $tName, $tCode);
            if (!$techStmt->execute()) {
                throw new Exception("Error checking technology {$tCode}: " . $techStmt->error);
            }
            if ($techStmt->get_result()->num_rows === 0) {
                $techInsert->bind_param('issi', $deptId, $tName, $tCode, $tCfg['seat_capacity']);
                if (!$techInsert->execute()) {
                    throw new Exception("Error inserting technology {$tCode}: " . $techInsert->error);
                }
                $metrics['prerequisites_seeded']['technologies']++;
            }
        }

        // 4. Academic Classes (1st Year, 2nd Year, 3rd Year)
        $classStmt = $conn->prepare("SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ?");
        $classInsert = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())");

        foreach ($migrationConfig['classes'] as $fpClass => $cCfg) {
            $className = $cCfg['class_name'];
            $classStmt->bind_param('is', $institutionId, $className);
            if (!$classStmt->execute()) {
                throw new Exception("Error checking class {$className}: " . $classStmt->error);
            }
            if ($classStmt->get_result()->num_rows === 0) {
                $classInsert->bind_param('isii', $institutionId, $className, $cCfg['academic_year_no'], $cCfg['sequence_no']);
                if (!$classInsert->execute()) {
                    throw new Exception("Error inserting class {$className}: " . $classInsert->error);
                }
                $metrics['prerequisites_seeded']['classes']++;
            }
        }

        // 5. Fee Heads
        $fhStmt = $conn->prepare("SELECT id FROM fee_heads WHERE institution_id = ? AND head_code = ?");
        $fhInsert = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_active, is_system, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, 0.00, 1, 0, ?, NOW(), NOW())");

        $sortOrder = 1;
        foreach ($migrationConfig['fee_heads'] as $headKey => $hCfg) {
            $hCode = $hCfg['code'];
            $fhStmt->bind_param('is', $institutionId, $hCode);
            if (!$fhStmt->execute()) {
                throw new Exception("Error checking fee head {$hCode}: " . $fhStmt->error);
            }
            if ($fhStmt->get_result()->num_rows === 0) {
                $fhInsert->bind_param('isssi', $institutionId, $hCode, $hCfg['title'], $hCfg['category'], $sortOrder);
                if (!$fhInsert->execute()) {
                    throw new Exception("Error inserting fee head {$hCode}: " . $fhInsert->error);
                }
                $metrics['prerequisites_seeded']['fee_heads']++;
                $sortOrder++;
            }
        }

        $conn->commit();
        echo "  [OK] Master Prerequisites Seeded:\n";
        echo "       - Sessions Created:    " . $metrics['prerequisites_seeded']['sessions'] . "\n";
        echo "       - Technologies Seeded: " . $metrics['prerequisites_seeded']['technologies'] . "\n";
        echo "       - Classes Seeded:      " . $metrics['prerequisites_seeded']['classes'] . "\n";
        echo "       - Fee Heads Seeded:    " . $metrics['prerequisites_seeded']['fee_heads'] . "\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR seeding prerequisites: " . $e->getMessage() . "\n");
    }
}

// Cache Master Lookups
$sessionCache = [];
$res = $conn->query("SELECT id, name FROM academic_sessions WHERE institution_id = $institutionId");
while ($r = $res->fetch_assoc()) {
    $sessionCache[$r['name']] = (int)$r['id'];
}

$techBySymbol = [];
foreach ($migrationConfig['technologies'] as $tName => $tCfg) {
    $techBySymbol[strtoupper($tCfg['code'])] = $tCfg;
}

$deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId AND (name = 'D.A.E' OR name LIKE '%DAE%') LIMIT 1");
if (!$deptRes || $deptRes->num_rows === 0) {
    $deptRes = $conn->query("SELECT id FROM departments WHERE institution_id = $institutionId LIMIT 1");
}
$defaultDeptId = ($deptRes && $deptRes->num_rows > 0) ? (int)$deptRes->fetch_row()[0] : 2;

$techCacheByName = [];
$techCacheByCode = [];
$techDeptMap = [];
$res = $conn->query("SELECT id, name, code, dept_id FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = $institutionId)");
while ($r = $res->fetch_assoc()) {
    $tid = (int)$r['id'];
    $techCacheByName[strtolower($r['name'])] = $tid;
    if (!empty($r['code'])) {
        $techCacheByCode[strtolower($r['code'])] = $tid;
    }
    $techDeptMap[$tid] = (int)$r['dept_id'];
}
$fallbackTechId = reset($techCacheByName) ?: 2;

$feeHeadCache = [];
$res = $conn->query("SELECT id, head_code, title, category_type FROM fee_heads WHERE institution_id = $institutionId");
while ($r = $res->fetch_assoc()) {
    $feeHeadCache[strtolower($r['head_code'])] = $r;
    $feeHeadCache[strtolower($r['title'])] = $r;
}

// Canonicalize Fee Head Aliases
$feeHeadAliasMap = [];
foreach ($migrationConfig['fee_head_aliases'] as $alias => $canonical) {
    $feeHeadAliasMap[strtolower($alias)] = strtolower($canonical);
}

// ==============================================================================
// STAGE 2: MIGRATE STUDENTS & ADMISSIONS (IDEMPOTENT & DEDUPLICATED)
// ==============================================================================
if ($stage === 'all' || $stage === 'students') {
    echo "Step 2: Migrating Students & Admissions from addmition.dbf...\n";
    $admData = readDbfFast($sourceDir . '/addmition.dbf');
    if (!$admData) die("Could not read addmition.dbf\n");

    $metrics['students']['total_foxpro'] = count($admData['records']);

    // Prepare rejected admissions container
    $rejectedAdmissions = [];

    // Duplicate ghost slot records to exclude (from our forensic analysis)
    $ghostRecordIndices = [8080, 8350, 8682]; // Rec #8080 (MEC-E-R-15 ghost), #8350 (ELC-M-D-1 ghost), #8682 (CVL-E-R-4 ghost)

    $studentCheckStmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $studentInsertStmt = $conn->prepare("INSERT INTO students (
        institution_id, session_id, technology_id, roll_no, old_roll_no, admission_form_no,
        name, father_name, father_cnic, father_profession, cnic, phone, address,
        class_name, department_id, admission_type, shift, status, enrollment_date,
        created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

    // Lifecycle Domain Prepared Statements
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

    $conn->begin_transaction();
    try {
        foreach ($admData['records'] as $r) {
            $recIdx = $r['_rec_idx'];
            $roll = trim($r['ROLL_NO'] ?? '');
            $name = trim($r['NAME'] ?? '');
            $fname = trim($r['F_NAME'] ?? '');
            $yadm = trim($r['YEAR_ADM'] ?? '');
            $tech = trim($r['TECH'] ?? '');
            $shift = trim($r['SHIFT'] ?? '');
            $course = trim($r['COURSE'] ?? '');
            $corNo = trim($r['COR_NO'] ?? '');

            // 1. Check for Blank Student Name or Ghost Slot
            if ($name === '' || in_array($recIdx, $ghostRecordIndices, true)) {
                $reason = in_array($recIdx, $ghostRecordIndices, true)
                    ? 'Legacy duplicate cancelled/transferred ghost slot (superseded by active student record)'
                    : 'Blank student name / unfinalized admission slot';

                $rejectedAdmissions[] = [
                    'record_index'     => $recIdx,
                    'roll_no'          => $roll,
                    'old_roll_no'      => $r['OLD_ROLL_N'] ?? '',
                    'form_no'          => $r['FORM_NO'] ?? '',
                    'year_adm'         => $yadm,
                    'tech'             => $tech,
                    'rejection_reason' => $reason
                ];
                $metrics['students']['rejected_excluded']++;
                continue;
            }

            // 2. Resolve Base Session & Direct 2nd Year
            $isDirect = (str_contains($yadm, 'II') || $course === 'Diploma 2nd Year Admission' || $corNo === 'D');
            $baseSessionKey = preg_replace('/[\s_-]*II$/i', '', $yadm);
            if ($baseSessionKey === '') $baseSessionKey = '2020'; // Default fallback for orphan uniform record

            $canonicalSessName = $migrationConfig['sessions'][$baseSessionKey]['canonical_name'] ?? '2025-2026';
            $targetSessionId = $sessionCache[$canonicalSessName] ?? 1;

            // 3. Resolve Technology ID
            $techRaw = trim($r['TECH'] ?? '');
            $symRaw = strtoupper(trim($r['SYMBOL'] ?? ''));
            if ($techRaw === 'Ai Technology') $techRaw = 'Artificial Inte';

            $techCfg = $migrationConfig['technologies'][$techRaw] ?? ($techBySymbol[$symRaw] ?? null);
            $targetTechId = null;
            if ($techCfg) {
                $cName = strtolower($techCfg['canonical_name']);
                $cCode = strtolower($techCfg['code']);
                $targetTechId = $techCacheByName[$cName] ?? ($techCacheByCode[$cCode] ?? null);
            } elseif ($symRaw !== '' && isset($techCacheByCode[strtolower($symRaw)])) {
                $targetTechId = $techCacheByCode[strtolower($symRaw)];
            } elseif ($techRaw !== '' && isset($techCacheByName[strtolower($techRaw)])) {
                $targetTechId = $techCacheByName[strtolower($techRaw)];
            }
            if (!$targetTechId) {
                $targetTechId = $fallbackTechId;
            }
            $deptId = $techDeptMap[$targetTechId] ?? $defaultDeptId;

            // 4. Class & Admission Type
            $admissionType = $isDirect ? 'direct_2nd_year' : 'regular';
            $className = $isDirect ? '2nd Year' : '1st Year';

            if ($isDirect) $metrics['students']['direct_2nd']++;
            else $metrics['students']['regular']++;

            // 5. Shift
            $canonicalShift = ($shift === 'Evening') ? 'Evening' : 'Morning';

            // 6. Dates & Bio Sanitization
            $enrDate = trim($r['DATE'] ?? '');
            $parsedDate = null;
            if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $enrDate, $m)) {
                $parsedDate = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            }
            if (!$parsedDate) {
                $parsedDate = $migrationConfig['sessions'][$baseSessionKey]['start_date'] ?? '2025-07-01';
            }

            $fatherCnic = trim($r['F_CNIC'] ?? '');
            $studentCnic = trim($r['CNIC'] ?? '');
            $phone = trim($r['CONTACT'] ?? '');
            $address = trim($r['ADDRESS'] ?? '');
            $formNo = trim($r['FORM_NO'] ?? '');
            $oldRoll = trim($r['OLD_ROLL_N'] ?? '');
            $fatherProf = trim($r['PROFESSION'] ?? '');
            $isDelete = (trim($r['DELETE'] ?? '') === 'T');
            $status = $isDelete ? 'inactive' : 'active';

            // 7. Student Idempotency Check
            $studentCheckStmt->bind_param('is', $institutionId, $roll);
            if (!$studentCheckStmt->execute()) {
                throw new Exception("Error checking student idempotency for roll {$roll}: " . $studentCheckStmt->error);
            }
            $checkRes = $studentCheckStmt->get_result();
            if ($checkRes->num_rows > 0) {
                $stId = (int)$checkRes->fetch_assoc()['id'];
                $metrics['students']['reused_existing']++;
            } else {
                $studentInsertStmt->bind_param(
                    'iiissssssssssisssss',
                    $institutionId, $targetSessionId, $targetTechId, $roll, $oldRoll, $formNo,
                    $name, $fname, $fatherCnic, $fatherProf, $studentCnic, $phone, $address,
                    $className, $deptId, $admissionType, $canonicalShift, $status, $parsedDate
                );
                if (!$studentInsertStmt->execute()) {
                    throw new Exception("Error inserting student for roll {$roll}: " . $studentInsertStmt->error);
                }
                $stId = (int)$conn->insert_id;
                if ($stId <= 0) {
                    throw new Exception("Failed to obtain insert_id for student {$roll}");
                }
                $metrics['students']['imported_new']++;
            }

            // 8. Lifecycle Admission Entity & Reconciliation
            $admImportKey = "foxpro:addmition:{$recIdx}";
            $isDelete = (trim($r['DELETE'] ?? '') === 'T');
            $delDateRaw = trim($r['DEL_DATE'] ?? '');
            $cancellationDate = null;
            if ($isDelete) {
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $delDateRaw, $dm)) {
                    $cancellationDate = sprintf('%04d-%02d-%02d', $dm[1], $dm[2], $dm[3]);
                } else {
                    $cancellationDate = $parsedDate;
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
                if (isset($activeRollHolders[$targetSessionId][$roll])) {
                    $prevHolder = $activeRollHolders[$targetSessionId][$roll];
                    $prevScore = ($prevHolder['chk'] ? 1000 : 0) + ($prevHolder['has_old_roll'] ? 500 : 0) + ($prevHolder['fees'] > 0 ? 100 : 0) + ($prevHolder['fees'] / 1000);
                    $currScore = ($isCheck ? 1000 : 0) + ($oldRoll !== '' ? 500 : 0) + ($totalFees > 0 ? 100 : 0) + ($totalFees / 1000);

                    if ($currScore > $prevScore) {
                        $admStatus = 'active';
                        $previousSupersededId = $prevHolder['admission_id'];
                        $activeRollHolders[$targetSessionId][$roll] = [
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
                    $activeRollHolders[$targetSessionId][$roll] = [
                        'admission_id' => null,
                        'rec_idx' => $recIdx,
                        'chk' => $isCheck,
                        'has_old_roll' => ($oldRoll !== ''),
                        'fees' => $totalFees
                    ];
                    $metrics['lifecycle']['admissions_active']++;
                }
            }

            // Check if admission already exists (Idempotency)
            $admCheckStmt->bind_param('is', $institutionId, $admImportKey);
            if (!$admCheckStmt->execute()) {
                throw new Exception("Error checking admission key {$admImportKey}: " . $admCheckStmt->error);
            }
            $existingAdmRes = $admCheckStmt->get_result();
            if ($existingAdmRes->num_rows > 0) {
                $admissionId = (int)$existingAdmRes->fetch_assoc()['id'];
                $metrics['lifecycle']['admissions_reused']++;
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
                        $roll, $formNo,
                        $targetSessionId, $deptId, $targetTechId,
                        $className, $admissionType, $canonicalShift,
                        $admStatus, $parsedDate, $concessionType,
                        $cancellationDate, $cancellationReason,
                        $recIdx, $admImportKey, $memoRem,
                        $admissionId, $institutionId
                    );
                    if (!$admUpdateBaselineStmt->execute()) {
                        throw new Exception("Error updating baseline admission {$admissionId}: " . $admUpdateBaselineStmt->error);
                    }
                    $metrics['lifecycle']['admissions_reused']++;
                    $metrics['lifecycle']['admissions_total']++;
                } else {
                    $admInsertStmt->bind_param(
                        'iissiiisssssssisss',
                        $institutionId, $stId, $roll, $formNo,
                        $targetSessionId, $deptId, $targetTechId,
                        $className, $admissionType, $canonicalShift,
                        $admStatus, $parsedDate, $concessionType,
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

                // If previous was superseded, demote it to dropped_out
                if ($previousSupersededId) {
                    $demoteStmt->bind_param('ii', $recIdx, $previousSupersededId);
                    if (!$demoteStmt->execute()) {
                        throw new Exception("Error demoting superseded admission {$previousSupersededId}: " . $demoteStmt->error);
                    }
                }

                // If active, record in activeRollHolders
                if ($admStatus === 'active' && isset($activeRollHolders[$targetSessionId][$roll])) {
                    $activeRollHolders[$targetSessionId][$roll]['admission_id'] = $admissionId;
                }

                // Insert Status History
                $actionType = ($admStatus === 'active') ? 'reactivate' : (($admStatus === 'cancelled') ? 'cancel' : 'dropout');
                $histReason = ($admStatus === 'cancelled') ? ($cancellationReason ?: 'Cancelled in FoxPro') : (($admStatus === 'dropped_out') ? $cancellationReason : 'Initial FoxPro migration import');
                $effectiveDate = ($admStatus === 'cancelled' && $cancellationDate) ? $cancellationDate : $parsedDate;
                $statusHistStmt->bind_param(
                    'iiissssssiiissi',
                    $institutionId, $stId, $admissionId,
                    $actionType, $admStatus,
                    $effectiveDate,
                    $histReason, $memoRem,
                    $roll, $targetSessionId, $deptId, $targetTechId,
                    $canonicalShift, $admissionType,
                    $recIdx
                );
                if (!$statusHistStmt->execute()) {
                    throw new Exception("Error inserting status history for admission {$admissionId}: " . $statusHistStmt->error);
                }
                $metrics['lifecycle']['status_history_rows']++;

                // Insert Roll History
                $changeType = ($oldRoll !== '') ? 'transfer' : 'initial_allotment';
                $rollReason = ($oldRoll !== '') ? "Legacy FoxPro roll transfer from $oldRoll to $roll" : 'Initial roll allotment';
                $oldRollVal = ($oldRoll !== '') ? $oldRoll : $roll;
                $rollHistStmt->bind_param(
                    'iiisssssi',
                    $institutionId, $stId, $admissionId,
                    $oldRollVal, $roll, $changeType,
                    $parsedDate, $rollReason, $recIdx
                );
                if (!$rollHistStmt->execute()) {
                    throw new Exception("Error inserting roll history for admission {$admissionId}: " . $rollHistStmt->error);
                }
                $metrics['lifecycle']['roll_history_rows']++;
            }

            // Check Refunds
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
                            $parsedRetDate = $cancellationDate ?: $parsedDate;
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
        }

        $conn->commit();
        echo "  [OK] Student & Admission Lifecycle Migration Finished:\n";
        echo "       - Total FoxPro Records:       " . $metrics['students']['total_foxpro'] . "\n";
        echo "       - Newly Imported Students:    " . $metrics['students']['imported_new'] . "\n";
        echo "       - Existing Reused Students:   " . $metrics['students']['reused_existing'] . "\n";
        echo "       - Excluded (Blank/Ghosts):    " . $metrics['students']['rejected_excluded'] . "\n";
        echo "       - Active Admissions:          " . $metrics['lifecycle']['admissions_active'] . "\n";
        echo "       - Cancelled Admissions:       " . $metrics['lifecycle']['admissions_cancelled'] . "\n";
        echo "       - Superseded (Dropout):       " . $metrics['lifecycle']['admissions_superseded'] . "\n";
        echo "       - Total Admissions Created:   " . $metrics['lifecycle']['admissions_total'] . "\n";
        echo "       - Status History Ledgers:     " . $metrics['lifecycle']['status_history_rows'] . "\n";
        echo "       - Roll History Ledgers:       " . $metrics['lifecycle']['roll_history_rows'] . "\n";
        echo "       - Refunds Recorded:           " . $metrics['lifecycle']['refunds_count'] . " (Rs. " . number_format($metrics['lifecycle']['refunds_total_amount'], 2) . ")\n\n";

        // Save rejected records artifact
        $rejectedReportPath = __DIR__ . '/reports/legacy_rejected_admissions.json';
        file_put_contents($rejectedReportPath, json_encode($rejectedAdmissions, JSON_PRETTY_PRINT));
        echo "  Saved rejected admissions audit to:\n    $rejectedReportPath\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR migrating students: " . $e->getMessage() . "\n");
    }
}

// Build Student ID Cache
$studentIdCache = [];
$res = $conn->query("SELECT id, roll_no, session_id, admission_type FROM students WHERE institution_id = $institutionId");
while ($r = $res->fetch_assoc()) {
    $studentIdCache[strtoupper(trim($r['roll_no']))] = $r;
}

// ==============================================================================
// STAGE 3: MIGRATE FEES & PAYMENTS (IDEMPOTENT, ZERO OVERDUE FOR LATERALS)
// ==============================================================================
if ($stage === 'all' || $stage === 'fees') {
    echo "Step 3: Migrating Student Fee Installments & Other Fees...\n";
    $admData = readDbfFast($sourceDir . '/addmition.dbf');

    $invCheckStmt = $conn->prepare("SELECT id FROM fee_invoices WHERE institution_id = ? AND session_id = ? AND student_id = ? AND installment_no = ? AND title = ? AND due_date = ?");
    $invInsertStmt = $conn->prepare("INSERT INTO fee_invoices (
        institution_id, session_id, student_id, installment_no, academic_year_no, title,
        due_date, total_amount, paid_amount, status, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

    $itemInsertStmt = $conn->prepare("INSERT INTO fee_invoice_items (
        institution_id, invoice_id, fee_head_code, fee_head_title, category_type,
        amount, discount_amount, paid_amount, sort_order, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, 1, NOW(), NOW())");

    $payCheckStmt = $conn->prepare("SELECT id FROM fee_payments WHERE invoice_id = ? AND transaction_ref = ?");
    $payInsertStmt = $conn->prepare("INSERT INTO fee_payments (
        institution_id, session_id, invoice_id, student_id, amount, payment_method,
        transaction_ref, payment_date, status, notes, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, 'cash', ?, ?, 'captured', ?, NOW(), NOW())");

    $conn->begin_transaction();
    try {
        // 1. Process 14 Installments per student from addmition.dbf
        foreach ($admData['records'] as $r) {
            $roll = strtoupper(trim($r['ROLL_NO'] ?? ''));
            if (!isset($studentIdCache[$roll])) continue; // Skipped / rejected student

            $st = $studentIdCache[$roll];
            $stId = (int)$st['id'];
            $stSessId = (int)$st['session_id'];
            $isDirect = ($st['admission_type'] === 'direct_2nd_year');

            for ($insNo = 1; $insNo <= 14; $insNo++) {
                // LATERAL ENTRY RULE: Bypasses installments 1, 2, 3, 10, 13, 14 per foxpro.md! NEVER generate overdue receivables!
                if ($isDirect && in_array($insNo, [1, 2, 3, 10, 13, 14], true)) {
                    continue;
                }

                $amt = (float)($r["AMOUNT$insNo"] ?? 0);
                $vno = trim($r["V_NO$insNo"] ?? '');
                $flag = strtoupper(trim($r["AM$insNo"] ?? ''));
                $isPaid = ($flag === 'T' || $flag === '1' || ($amt > 0 && $vno !== ''));

                if ($amt <= 0 && $vno === '') continue; // No transaction

                $academicYearNo = ($insNo <= 3) ? 1 : (($insNo <= 7) ? 2 : 3);
                $headKey = "TUITION_INST_$insNo";
                $headCfg = $migrationConfig['fee_heads'][$headKey] ?? [
                    'title' => "DAE Installment $insNo",
                    'code' => "TUT-INS-$insNo",
                    'category' => 'tuition_academic'
                ];
                $title = $headCfg['title'];
                $headCode = $headCfg['code'];
                $headCat = $headCfg['category'];

                $invStatus = $isPaid ? 'paid' : 'unpaid';
                $paidAmount = $isPaid ? $amt : 0.0;

                $rawDate = trim($r["DATE$insNo"] ?? '');
                $dueDate = null;
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $rawDate, $dm)) {
                    $dueDate = sprintf('%04d-%02d-%02d', $dm[1], $dm[2], $dm[3]);
                }
                if (!$dueDate) {
                    $cleanYadm = str_replace(['-II', ' II'], '', trim($r['YEAR_ADM'] ?? ''));
                    $dueDate = $migrationConfig['sessions'][$cleanYadm]['start_date'] ?? '2025-08-01';
                }

                // Check Invoice Idempotency
                $invCheckStmt->bind_param('iiiiss', $institutionId, $stSessId, $stId, $insNo, $title, $dueDate);
                if (!$invCheckStmt->execute()) {
                    throw new Exception("Error checking installment invoice for student {$stId}: " . $invCheckStmt->error);
                }
                $existingInv = $invCheckStmt->get_result()->fetch_assoc();

                if ($existingInv) {
                    $invoiceId = (int)$existingInv['id'];
                    $metrics['fees']['installment_invoices_reused']++;
                } else {
                    $invInsertStmt->bind_param(
                        'iiiiissdds',
                        $institutionId, $stSessId, $stId, $insNo, $academicYearNo, $title,
                        $dueDate, $amt, $paidAmount, $invStatus
                    );
                    if (!$invInsertStmt->execute()) {
                        throw new Exception("Error inserting installment invoice for student {$stId}: " . $invInsertStmt->error);
                    }
                    $invoiceId = (int)$conn->insert_id;
                    if ($invoiceId <= 0) {
                        throw new Exception("Failed to obtain insert_id for installment invoice on student {$stId}");
                    }
                    $metrics['fees']['installment_invoices_new']++;

                    // Insert Invoice Line Item
                    $itemInsertStmt->bind_param(
                        'iisssdd',
                        $institutionId, $invoiceId, $headCode, $title, $headCat, $amt, $paidAmount
                    );
                    if (!$itemInsertStmt->execute()) {
                        throw new Exception("Error inserting invoice line item for invoice {$invoiceId}: " . $itemInsertStmt->error);
                    }
                }

                // If paid, ensure payment record exists
                if ($isPaid && $amt > 0) {
                    $payCheckStmt->bind_param('is', $invoiceId, $vno);
                    if (!$payCheckStmt->execute()) {
                        throw new Exception("Error checking payment for invoice {$invoiceId}: " . $payCheckStmt->error);
                    }
                    if ($payCheckStmt->get_result()->num_rows === 0) {
                        $payInsertStmt->bind_param(
                            'iiiidsss',
                            $institutionId, $stSessId, $invoiceId, $stId, $amt, $vno, $dueDate, $title
                        );
                        if (!$payInsertStmt->execute()) {
                            throw new Exception("Error inserting payment for invoice {$invoiceId}: " . $payInsertStmt->error);
                        }
                        $metrics['fees']['payments_new']++;
                    } else {
                        $metrics['fees']['payments_reused']++;
                    }
                    $metrics['fees']['total_imported_paid_pkr'] += $amt;
                }
            }
        }
        unset($admData);

        // 2. Process other_fee.dbf and other_fee_ii.dbf records
        $otherFeeFiles = ['other_fee.dbf', 'other_fee_ii.dbf'];
        $usedOtherInvoiceKeys = [];

        foreach ($otherFeeFiles as $ofFile) {
            $ofPath = $sourceDir . '/' . $ofFile;
            if (!file_exists($ofPath)) continue;
            $ofData = readDbfFast($ofPath);
            if (!$ofData) continue;

            foreach ($ofData['records'] as $of) {
                $roll = strtoupper(trim($of['ROLL_NO'] ?? ''));
                $amt = (float)($of['AMOUNT1'] ?? 0);
                $vno = trim($of['V_NO1'] ?? '');
                $flag = strtoupper(trim($of['AM1'] ?? ''));
                $isPaid = ($flag === 'T' || $flag === '1' || ($amt > 0 && $vno !== ''));

                if ($amt <= 0 && $vno === '') continue; // Skip 0 or empty rows
                if (trim($of['FORM_NO'] ?? '') === '0000') continue;

                $rawDesc = trim($of['DESC'] ?? 'Other Fee');
                if ($rawDesc === '') $rawDesc = 'Other Fee';
                $canonDesc = $migrationConfig['fee_head_aliases'][strtolower($rawDesc)] ?? $rawDesc;
                $headCfg = $migrationConfig['fee_heads'][$canonDesc] ?? null;
                $headCode = $headCfg['code'] ?? strtoupper(preg_replace('/[^a-zA-Z0-9]+/', '-', substr($canonDesc, 0, 20)));
                $headCat = $headCfg['category'] ?? (str_contains(strtolower($canonDesc), 'sbte') ? 'sbte_board' : 'other_auxiliary');
                $canonTitle = $headCfg['title'] ?? $canonDesc;

                $rawDate = trim($of['DATE1'] ?? '');
                $dueDate = null;
                if (preg_match('/^(\d{4})[-]?(\d{2})[-]?(\d{2})$/', $rawDate, $dm)) {
                    $y = (int)$dm[1]; $mon = (int)$dm[2]; $day = (int)$dm[3];
                    if ($y >= 1990 && $y <= 2035 && $mon >= 1 && $mon <= 12 && $day >= 1 && $day <= 31) {
                        $dueDate = sprintf('%04d-%02d-%02d', $y, $mon, $day);
                    }
                }
                if (!$dueDate) $dueDate = '2025-08-01';

                $invStatus = $isPaid ? 'paid' : 'unpaid';
                $paidAmount = $isPaid ? $amt : 0.0;
                $insNo = 0; // Ancillary fee

                // If student is known
                $st = $studentIdCache[$roll] ?? null;
                $stId = $st ? (int)$st['id'] : 0;
                $stSessId = $st ? (int)$st['session_id'] : 1;

                if ($stId > 0) {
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

                    $invCheckStmt->bind_param('iiiiss', $institutionId, $stSessId, $stId, $insNo, $title, $dueDate);
                    if (!$invCheckStmt->execute()) {
                        throw new Exception("Error checking other fee invoice for student {$stId}: " . $invCheckStmt->error);
                    }
                    $existingInv = $invCheckStmt->get_result()->fetch_assoc();

                    if ($existingInv) {
                        $invoiceId = (int)$existingInv['id'];
                        $metrics['fees']['other_fee_invoices_reused']++;
                    } else {
                        $yearNo = 1;
                        $invInsertStmt->bind_param(
                            'iiiiissdds',
                            $institutionId, $stSessId, $stId, $insNo, $yearNo, $title,
                            $dueDate, $amt, $paidAmount, $invStatus
                        );
                        if (!$invInsertStmt->execute()) {
                            throw new Exception("Error inserting other fee invoice for student {$stId}: " . $invInsertStmt->error);
                        }
                        $invoiceId = (int)$conn->insert_id;
                        if ($invoiceId <= 0) {
                            throw new Exception("Failed to obtain insert_id for other fee invoice on student {$stId}");
                        }
                        $metrics['fees']['other_fee_invoices_new']++;

                        $itemInsertStmt->bind_param(
                            'iisssdd',
                            $institutionId, $invoiceId, $headCode, $canonTitle, $headCat, $amt, $paidAmount
                        );
                        if (!$itemInsertStmt->execute()) {
                            throw new Exception("Error inserting other fee line item for invoice {$invoiceId}: " . $itemInsertStmt->error);
                        }
                    }

                    if ($isPaid && $amt > 0) {
                        $payCheckStmt->bind_param('is', $invoiceId, $vno);
                        if (!$payCheckStmt->execute()) {
                            throw new Exception("Error checking payment for other fee invoice {$invoiceId}: " . $payCheckStmt->error);
                        }
                        if ($payCheckStmt->get_result()->num_rows === 0) {
                            $payInsertStmt->bind_param(
                                'iiiidsss',
                                $institutionId, $stSessId, $invoiceId, $stId, $amt, $vno, $dueDate, $title
                            );
                            if (!$payInsertStmt->execute()) {
                                throw new Exception("Error inserting other fee payment for invoice {$invoiceId}: " . $payInsertStmt->error);
                            }
                            $metrics['fees']['payments_new']++;
                        } else {
                            $metrics['fees']['payments_reused']++;
                        }
                        $metrics['fees']['total_imported_paid_pkr'] += $amt;
                    }
                }
            }
            unset($ofData);
        }

        $conn->commit();
        echo "  [OK] Fee Migration Finished:\n";
        echo "       - New Installment Invoices: " . $metrics['fees']['installment_invoices_new'] . "\n";
        echo "       - Reused Installments:      " . $metrics['fees']['installment_invoices_reused'] . "\n";
        echo "       - New Other-Fee Invoices:   " . $metrics['fees']['other_fee_invoices_new'] . "\n";
        echo "       - Reused Other-Fee:         " . $metrics['fees']['other_fee_invoices_reused'] . "\n";
        echo "       - Payments Captured:        " . $metrics['fees']['payments_new'] . " (Reused: " . $metrics['fees']['payments_reused'] . ")\n";
        echo "       - Total Paid Amount:        Rs. " . number_format($metrics['fees']['total_imported_paid_pkr'], 2) . "\n\n";
    } catch (Throwable $e) {
        $conn->rollback();
        die("FATAL ERROR migrating fees: " . $e->getMessage() . "\n");
    }
}

echo "===============================================================================\n";
echo "    SANDBOX EXECUTION RUN FINISHED SUCCESSFULLY                                \n";
echo "===============================================================================\n";
