<?php
/**
 * Creates unpaid invoices for package balances not yet recorded as fee invoices.
 *
 * Usage:
 *   php tools/create_package_balance_due_invoices.php --dry-run --institution-id=1 --session-id=3
 *   php tools/create_package_balance_due_invoices.php --execute --institution-id=1 --session-id=3
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$institutionId = 0;
$isExecute = in_array('--execute', $argv, true);
$sessionId = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--institution-id=')) {
        $institutionId = (int)substr($arg, strlen('--institution-id='));
    }
    if (str_starts_with($arg, '--session-id=')) {
        $sessionId = (int)substr($arg, strlen('--session-id='));
    }
}
if ($institutionId <= 0) {
    fwrite(STDERR, "FATAL: Pass --institution-id=ID. Example: --institution-id=1\n");
    exit(1);
}
if ($sessionId <= 0) {
    fwrite(STDERR, "FATAL: Pass --session-id=ID. Example: --session-id=3\n");
    exit(1);
}

function verifyPackageDueBackupGuard(): array {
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

$backup = verifyPackageDueBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$sessionStmt = $conn->prepare("SELECT COALESCE(NULLIF(session_name, ''), name) AS session_name FROM academic_sessions WHERE id = ? AND institution_id = ?");
$sessionStmt->bind_param('ii', $sessionId, $institutionId);
$sessionStmt->execute();
$session = $sessionStmt->get_result()->fetch_assoc();
$sessionStmt->close();
if (!$session) {
    fwrite(STDERR, "FATAL: Session {$sessionId} not found for institution {$institutionId}.\n");
    exit(1);
}

$title = 'Outstanding Package Balance';
$dueDate = date('Y-m-d');
$targetSql = "
    SELECT y.student_id, y.roll_no, y.name, y.package_total, y.invoiced_total,
           ROUND(y.package_total - y.invoiced_total, 2) AS missing_due
    FROM (
        SELECT x.student_id, x.roll_no, x.name,
               CASE
                   WHEN x.academic_year_no = 1 AND x.raw_package_total BETWEEN 59000 AND 61000 AND x.concession_type = 'Quarter' THEN 50000
                   WHEN x.academic_year_no = 1 AND x.raw_package_total BETWEEN 59000 AND 61000 AND x.concession_type = 'Half' THEN 40000
                   WHEN x.academic_year_no = 1 AND x.raw_package_total BETWEEN 59000 AND 61000 AND x.concession_type = 'Full' THEN 30000
                   WHEN x.academic_year_no = 1 AND x.raw_package_total BETWEEN 59000 AND 61000 THEN 60000
                   ELSE x.raw_package_total
               END AS package_total,
               x.invoiced_total
        FROM (
            SELECT s.id AS student_id, s.roll_no, s.name,
                   COALESCE(ac.academic_year_no, CASE WHEN s.class_name LIKE '%2%' THEN 2 WHEN s.class_name LIKE '%3%' THEN 3 ELSE 1 END) AS academic_year_no,
                   COALESCE(sa.concession_type, 'None') AS concession_type,
                   COALESCE(SUM(fp.total_amount), 0) AS raw_package_total,
                   COALESCE((
                       SELECT SUM(fi.total_amount)
                       FROM fee_invoices fi
                       WHERE fi.institution_id = s.institution_id
                         AND fi.student_id = s.id
                   ), 0) AS invoiced_total
            FROM students s
            JOIN student_fee_plan_assignments a
              ON a.student_id = s.id
             AND a.institution_id = s.institution_id
             AND a.status = 'active'
            JOIN fee_plans fp
              ON fp.id = a.fee_plan_id
             AND fp.institution_id = a.institution_id
            LEFT JOIN academic_classes ac
              ON ac.institution_id = s.institution_id
             AND ac.class_name = s.class_name
             AND ac.is_active = 1
            LEFT JOIN student_admissions sa
              ON sa.student_id = s.id
             AND sa.institution_id = s.institution_id
             AND sa.status = 'active'
            WHERE s.institution_id = ?
              AND s.session_id = ?
            GROUP BY s.id, s.roll_no, s.name, ac.academic_year_no, sa.concession_type
        ) x
    ) y
    WHERE y.package_total > y.invoiced_total + 0.005
    ORDER BY y.roll_no
";
$targetStmt = $conn->prepare($targetSql);
$targetStmt->bind_param('ii', $institutionId, $sessionId);
$targetStmt->execute();
$targets = $targetStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$targetStmt->close();

$totalDue = 0.0;
foreach ($targets as $row) {
    $totalDue += (float)$row['missing_due'];
}

echo "Package balance due invoice creator\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Session: {$sessionId} ({$session['session_name']})\n";
echo "Students needing due invoices: " . count($targets) . "\n";
echo "Total due to record: Rs. " . number_format($totalDue, 2) . "\n";
foreach (array_slice($targets, 0, 10) as $row) {
    echo "  {$row['roll_no']} | {$row['name']} | Rs. " . number_format((float)$row['missing_due'], 2) . "\n";
}

if (!$isExecute || empty($targets)) {
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$invoiceStmt = $conn->prepare("
    INSERT INTO fee_invoices
        (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, token, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, 'unpaid', ?, NOW(), NOW())
");
$itemStmt = $conn->prepare("
    INSERT INTO fee_invoice_items
        (institution_id, invoice_id, fee_plan_item_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order, created_at, updated_at)
    VALUES (?, ?, NULL, 'PKG-BAL', ?, 'package_balance', ?, 0.00, 0.00, 1, NOW(), NOW())
");

$conn->begin_transaction();
try {
    $created = 0;
    $createdTotal = 0.0;
    foreach ($targets as $row) {
        $studentId = (int)$row['student_id'];
        $amount = (float)$row['missing_due'];
        if ($amount <= 0) continue;

        $token = bin2hex(random_bytes(32));
        $invoiceStmt->bind_param('iiissds', $institutionId, $sessionId, $studentId, $title, $dueDate, $amount, $token);
        if (!$invoiceStmt->execute()) {
            throw new RuntimeException("Invoice insert failed for {$row['roll_no']}: " . $invoiceStmt->error);
        }
        $invoiceId = (int)$conn->insert_id;
        $itemStmt->bind_param('iisd', $institutionId, $invoiceId, $title, $amount);
        if (!$itemStmt->execute()) {
            throw new RuntimeException("Invoice item insert failed for {$row['roll_no']}: " . $itemStmt->error);
        }
        $created++;
        $createdTotal += $amount;
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'PACKAGE_BALANCE_DUE_INVOICES', "Created {$created} unpaid package balance invoices for session {$sessionId}, total Rs. " . number_format($createdTotal, 2, '.', ''));
    echo "Invoices created: {$created}\n";
    echo "Due recorded: Rs. " . number_format($createdTotal, 2) . "\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
