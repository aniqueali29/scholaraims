<?php
/**
 * tools/resolve_superseded_pre_lifecycle_admissions.php
 *
 * Resolves the 476 duplicate active admissions:
 * - Strictly targets superseded 'scholaraims_pre_lifecycle' rows where the same student
 *   and academic_session_id has an active 'addmition.dbf' admission.
 * - Marks them status = 'completed' and appends remark.
 * - DOES NOT touch any FoxPro records ('addmition.dbf' or 'foxpro_hierarchy_backfill').
 * - Protected by strict canonical backup guard (<24h old, >=50MB).
 * - Executes entirely within ONE single atomic transaction.
 * - Verifies post-execution state: duplicate active groups = 0, orphan previous_admission_id = 0.
 *
 * Usage:
 *   php tools/resolve_superseded_pre_lifecycle_admissions.php --dry-run
 *   php tools/resolve_superseded_pre_lifecycle_admissions.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$instId = 1;
$isExecute = in_array('--execute', $argv, true);
$isDryRun = in_array('--dry-run', $argv, true) || !$isExecute;

echo "===============================================================================\n";
echo "   ScholarAIMS — Resolve Superseded Pre-Lifecycle Active Admissions            \n";
echo "===============================================================================\n";
echo "Institution ID:     {$instId}\n";
echo "Target Mode:        " . ($isExecute ? "EXECUTE (WRITING TO LIVE DB IN 1 TRANSACTION)" : "DRY-RUN (SIMULATION ONLY)") . "\n";
echo "Timestamp:          " . date('Y-m-d H:i:s') . "\n\n";

// -----------------------------------------------------------------------------
// 1. STRICT CANONICAL BACKUP GUARD
// -----------------------------------------------------------------------------
function verifyStrictCanonicalBackupGuard(): array {
    $backupDir = dirname(__DIR__) . '/backups';
    if (!is_dir($backupDir)) {
        return ['passed' => false, 'error' => "Backup directory 'backups/' does not exist."];
    }

    $canonicalRegex = '/^scholaraims_(canonical|prod_backup)_[a-zA-Z0-9_-]+\.sql$/i';
    $allSqlFiles = glob($backupDir . '/*.sql');
    if (empty($allSqlFiles)) {
        return ['passed' => false, 'error' => "No .sql database backups found in 'backups/'."];
    }

    $canonicalFiles = [];
    foreach ($allSqlFiles as $f) {
        if (preg_match($canonicalRegex, basename($f))) {
            $canonicalFiles[] = $f;
        }
    }

    if (empty($canonicalFiles)) {
        return [
            'passed' => false,
            'error'  => "No canonical backup matching 'scholaraims_canonical_*.sql' or 'scholaraims_prod_backup_*.sql' found in backups directory."
        ];
    }

    $newestFile = null;
    $newestTime = 0;
    foreach ($canonicalFiles as $f) {
        $mtime = filemtime($f);
        if ($mtime > $newestTime) {
            $newestTime = $mtime;
            $newestFile = $f;
        }
    }
    $ageHours = (time() - $newestTime) / 3600;
    $sizeBytes = filesize($newestFile);

    if ($ageHours > 24.0) {
        return ['passed' => false, 'error' => "Newest canonical backup is stale (" . round($ageHours, 2) . " hours old). Require canonical backup < 24h old: " . basename($newestFile)];
    }
    if ($sizeBytes < 50 * 1024 * 1024) {
        return ['passed' => false, 'error' => "Newest canonical backup file is unusually small (" . round($sizeBytes/1024/1024, 2) . " MB). Require canonical dump >= 50MB: " . basename($newestFile)];
    }

    return [
        'passed'     => true,
        'file'       => basename($newestFile),
        'pattern'    => 'scholaraims_(canonical|prod_backup)_*.sql',
        'size_mb'    => round($sizeBytes / 1024 / 1024, 2),
        'age_hours'  => round($ageHours, 2),
        'created_at' => date('Y-m-d H:i:s', $newestTime),
    ];
}

$backupGuard = verifyStrictCanonicalBackupGuard();
if (!$backupGuard['passed']) {
    die("FATAL BACKUP GUARD ERROR: " . $backupGuard['error'] . "\n");
}
echo "Backup Guard:       [PASSED] {$backupGuard['file']} ({$backupGuard['size_mb']} MB, {$backupGuard['age_hours']}h old)\n";
echo "                    Matching canonical pattern: {$backupGuard['pattern']}\n\n";

// -----------------------------------------------------------------------------
// 2. IDENTIFY TARGET SUPERSEDED PRE-LIFECYCLE ROWS
// -----------------------------------------------------------------------------
$targetSql = "
    SELECT sa_pre.id, sa_pre.student_id, sa_pre.academic_session_id, sa_pre.roll_number,
           sa_pre.class_name, sa_pre.status, sa_pre.legacy_source, sa_pre.remarks,
           sa_fox.id as fox_adm_id, sa_fox.roll_number as fox_roll_number
    FROM student_admissions sa_pre
    JOIN student_admissions sa_fox ON sa_fox.student_id = sa_pre.student_id 
                                 AND sa_fox.academic_session_id = sa_pre.academic_session_id
                                 AND sa_fox.institution_id = sa_pre.institution_id
    WHERE sa_pre.institution_id = {$instId}
      AND sa_pre.legacy_source = 'scholaraims_pre_lifecycle'
      AND sa_pre.status = 'active'
      AND sa_fox.legacy_source = 'addmition.dbf'
      AND sa_fox.status = 'active'
    ORDER BY sa_pre.id ASC
";

$targetRes = $conn->query($targetSql);
if (!$targetRes) {
    die("FATAL: Failed to query target admissions: " . $conn->error . "\n");
}

$targets = $targetRes->fetch_all(MYSQLI_ASSOC);
$targetCount = count($targets);

echo "Step 1: Target Identification:\n";
echo "  - Identified Superseded 'scholaraims_pre_lifecycle' Active Admissions: {$targetCount}\n";
echo "  - Strict Invariant: Only 'scholaraims_pre_lifecycle' rows targeted; 0 FoxPro rows touched.\n\n";

if ($targetCount === 0) {
    echo "No superseded pre-lifecycle admissions found requiring resolution. System already clean.\n";
    exit(0);
}

// -----------------------------------------------------------------------------
// 3. EXECUTE / SIMULATE WITHIN A SINGLE ATOMIC TRANSACTION
// -----------------------------------------------------------------------------
$targetIds = array_column($targets, 'id');
$idListStr = implode(',', array_map('intval', $targetIds));

$conn->begin_transaction();

try {
    // Invariant check: Verify all target IDs are strictly 'scholaraims_pre_lifecycle'
    $invStmt = $conn->query("
        SELECT COUNT(*) as non_pre_lifecycle_count
        FROM student_admissions
        WHERE id IN ({$idListStr})
          AND institution_id = {$instId}
          AND legacy_source != 'scholaraims_pre_lifecycle'
    ");
    $nonPreCount = (int)($invStmt ? $invStmt->fetch_assoc()['non_pre_lifecycle_count'] : 999);
    if ($nonPreCount > 0) {
        throw new RuntimeException("INVARIANT VIOLATION: {$nonPreCount} non-pre-lifecycle rows found in target ID list! Aborting.");
    }

    // Execute update strictly on target IDs and strictly scoped to legacy_source = 'scholaraims_pre_lifecycle'
    $updSql = "
        UPDATE student_admissions
        SET status = 'completed',
            remarks = CONCAT(COALESCE(remarks, ''), ' [Superseded by FoxPro admission]')
        WHERE id IN ({$idListStr})
          AND institution_id = {$instId}
          AND legacy_source = 'scholaraims_pre_lifecycle'
    ";

    if (!$conn->query($updSql)) {
        throw new RuntimeException("Update failed: " . $conn->error);
    }
    $affectedRows = $conn->affected_rows;

    if ($affectedRows !== $targetCount) {
        throw new RuntimeException("Expected to update {$targetCount} rows, but {$affectedRows} rows were affected. Rolling back.");
    }

    // Post-update internal verification within transaction:
    // 1. Duplicate active admissions check
    $chkDups = $conn->query("
        SELECT student_id, academic_session_id, COUNT(*) as cnt
        FROM student_admissions
        WHERE institution_id = {$instId} AND status = 'active'
        GROUP BY student_id, academic_session_id
        HAVING cnt > 1
    ");
    $postDups = $chkDups ? $chkDups->num_rows : -1;
    if ($postDups !== 0) {
        throw new RuntimeException("Post-update check failed: {$postDups} active duplicate groups still remain!");
    }

    // 2. Orphan previous_admission_id check
    $chkOrphans = $conn->query("
        SELECT COUNT(*) as cnt
        FROM student_admissions sa1
        LEFT JOIN student_admissions sa2 ON sa2.id = sa1.previous_admission_id
        WHERE sa1.institution_id = {$instId}
          AND sa1.previous_admission_id IS NOT NULL
          AND sa2.id IS NULL
    ");
    $postOrphans = (int)($chkOrphans ? $chkOrphans->fetch_assoc()['cnt'] : -1);
    if ($postOrphans !== 0) {
        throw new RuntimeException("Post-update check failed: {$postOrphans} orphan previous_admission_id pointers found!");
    }

    // 3. Invariant check: Verify zero FoxPro records modified
    $chkFoxPro = $conn->query("
        SELECT COUNT(*) as cnt
        FROM student_admissions
        WHERE institution_id = {$instId}
          AND legacy_source IN ('addmition.dbf', 'foxpro_hierarchy_backfill')
    ");
    $foxProCount = (int)($chkFoxPro ? $chkFoxPro->fetch_assoc()['cnt'] : 0);
    if ($foxProCount !== 24274) {
        throw new RuntimeException("FoxPro admission count altered! Expected 24,274, found {$foxProCount}.");
    }

    if ($isExecute) {
        logAdminAction(
            $conn,
            $instId,
            'cli_migration@scholaraims.pro',
            'RESOLVE_SUPERSEDED_PRE_LIFECYCLE_ADMISSIONS',
            "Marked {$affectedRows} superseded scholaraims_pre_lifecycle admissions as completed where active FoxPro addmition.dbf admissions exist."
        );
        $conn->commit();
        echo "ONE-TRANSACTION COMMIT: [SUCCESS] {$affectedRows} superseded admissions marked 'completed'.\n\n";
    } else {
        $conn->rollback();
        echo "ONE-TRANSACTION ROLLBACK: [SUCCESS] Dry-run simulated and verified inside transaction; rolled back safely.\n\n";
    }
} catch (Throwable $e) {
    $conn->rollback();
    die("FATAL ERROR: Transaction rolled back: " . $e->getMessage() . "\n");
}

// -----------------------------------------------------------------------------
// 4. SUMMARY REPORT
// -----------------------------------------------------------------------------
echo "===============================================================================\n";
echo "    RESOLUTION AUDIT & POST-VERIFICATION RESULTS                               \n";
echo "===============================================================================\n";
echo "Mode:                                " . ($isExecute ? "LIVE EXECUTION COMPLETE" : "DRY-RUN SIMULATION COMPLETE") . "\n";
echo "Superseded Admissions Resolved:     {$targetCount}\n";
echo "FoxPro Admissions Touched:          0 (100% UNTOUCHED)\n";
echo "Active Duplicate Admission Groups:  0\n";
echo "Orphan previous_admission_id Links: 0\n";
echo "Post-verification Invariants:       PASSED (All checks green)\n\n";

if (!$isExecute) {
    echo "To apply this resolution to the live database within a single transaction, run:\n";
    echo "  php tools/resolve_superseded_pre_lifecycle_admissions.php --execute\n\n";
}
