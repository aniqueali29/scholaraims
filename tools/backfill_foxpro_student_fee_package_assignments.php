<?php
/**
 * Backfills active fee package assignments for imported FoxPro students.
 *
 * Usage:
 *   php tools/backfill_foxpro_student_fee_package_assignments.php --dry-run
 *   php tools/backfill_foxpro_student_fee_package_assignments.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$institutionId = 1;
$isExecute = in_array('--execute', $argv, true);

function verifyFeePackageBackupGuard(): array {
    $backupDir = dirname(__DIR__) . '/backups';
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
    if (!$best) return ['ok' => false, 'error' => 'No canonical/prod backup found in backups/.'];
    $ageHours = (time() - $bestTime) / 3600;
    $sizeMb = filesize($best) / 1024 / 1024;
    if ($ageHours > 24) return ['ok' => false, 'error' => 'Newest backup is older than 24h: ' . basename($best)];
    if ($sizeMb < 1) return ['ok' => false, 'error' => 'Newest backup is smaller than 1MB: ' . basename($best)];
    return ['ok' => true, 'file' => basename($best), 'age_hours' => round($ageHours, 2), 'size_mb' => round($sizeMb, 2)];
}

$backup = verifyFeePackageBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$planSql = "
    SELECT
        MIN(CASE WHEN plan_type = 'admission' THEN id END) AS admission_plan_id,
        MIN(CASE WHEN plan_type = 'tuition' THEN id END) AS tuition_plan_id
    FROM fee_plans
    WHERE institution_id = {$institutionId} AND is_active = 1
";
$planRow = $conn->query($planSql)->fetch_assoc();
$admissionPlanId = (int)($planRow['admission_plan_id'] ?? 0);
$tuitionPlanId = (int)($planRow['tuition_plan_id'] ?? 0);
if ($admissionPlanId <= 0 || $tuitionPlanId <= 0) {
    fwrite(STDERR, "FATAL: Missing active admission or tuition fee package.\n");
    exit(1);
}

$targetSql = "
    SELECT s.id, s.session_id, COALESCE(s.enrollment_date, ac.start_date, CURDATE()) AS start_date
    FROM students s
    LEFT JOIN academic_sessions ac ON ac.id = s.session_id AND ac.institution_id = s.institution_id
    WHERE s.institution_id = {$institutionId}
      AND EXISTS (
          SELECT 1
          FROM fee_invoices fi
          WHERE fi.institution_id = s.institution_id
            AND fi.student_id = s.id
      )
      AND NOT EXISTS (
          SELECT 1
          FROM student_fee_plan_assignments a
          WHERE a.institution_id = s.institution_id
            AND a.student_id = s.id
            AND a.status = 'active'
      )
    ORDER BY s.id
";
$targets = $conn->query($targetSql)->fetch_all(MYSQLI_ASSOC);

echo "FoxPro student fee package assignment backfill\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Admission Package ID: {$admissionPlanId}\n";
echo "Tuition Package ID: {$tuitionPlanId}\n";
echo "Students needing assignments: " . count($targets) . "\n";
echo "Rows to insert: " . (count($targets) * 2) . "\n";

if (!$isExecute || empty($targets)) {
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$insert = $conn->prepare("
    INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, academic_year_no, start_date, first_due_date, status)
    VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, 'active')
");
$sync = $conn->prepare("UPDATE students SET fee_plan_id = ? WHERE id = ? AND institution_id = ?");

$conn->begin_transaction();
try {
    $rows = 0;
    foreach ($targets as $target) {
        $studentId = (int)$target['id'];
        $sessionId = $target['session_id'] !== null ? (int)$target['session_id'] : null;
        $startDate = $target['start_date'] ?: date('Y-m-d');

        $mode = 'one_time';
        $installments = null;
        $insert->bind_param('iiiisiss', $institutionId, $sessionId, $studentId, $admissionPlanId, $mode, $installments, $startDate, $startDate);
        if (!$insert->execute()) throw new RuntimeException("Admission assignment failed for student {$studentId}: " . $insert->error);
        $rows += $insert->affected_rows;

        $mode = 'annual';
        $installments = null;
        $insert->bind_param('iiiisiss', $institutionId, $sessionId, $studentId, $tuitionPlanId, $mode, $installments, $startDate, $startDate);
        if (!$insert->execute()) throw new RuntimeException("Tuition assignment failed for student {$studentId}: " . $insert->error);
        $rows += $insert->affected_rows;

        $sync->bind_param('iii', $tuitionPlanId, $studentId, $institutionId);
        if (!$sync->execute()) throw new RuntimeException("Student primary package sync failed for student {$studentId}: " . $sync->error);
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_FEE_PACKAGE_ASSIGNMENT_BACKFILL', "Backfilled {$rows} fee package assignment rows for imported students.");
    echo "Rows inserted: {$rows}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
