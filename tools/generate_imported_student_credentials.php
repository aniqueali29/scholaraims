<?php
/**
 * tools/generate_imported_student_credentials.php
 *
 * Batch generates student credentials for all imported students in ScholarAIMS
 * who lack user accounts or usernames, adhering to institutional credential policy.
 *
 * Usage:
 *   php tools/generate_imported_student_credentials.php --dry-run
 *   php tools/generate_imported_student_credentials.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';

$instId = 1;
$service = new StudentCredentialService($conn, $instId);
$settings = $service->getSettings();

$isExecute = in_array('--execute', $argv, true);
$isDryRun = in_array('--dry-run', $argv, true) || !$isExecute;

echo "===============================================================================\n";
echo "    ScholarAIMS — Batch Student Credential Generator (Post-FoxPro)             \n";
echo "===============================================================================\n";
echo "Institution ID:     {$instId}\n";
echo "Target Mode:        " . ($isExecute ? "EXECUTE (WRITING TO DB & EXPORTS)" : "DRY-RUN (AUDIT ONLY)") . "\n";
echo "Password Pattern:   {$settings['password_pattern']}\n";
echo "Password Prefix:    {$settings['password_prefix']}\n";
echo "Username Pattern:   {$settings['username_pattern']}\n";
echo "Username Prefix:    {$settings['username_prefix']}\n";
echo "Force Pass Change:  " . ($settings['force_password_change'] ? 'YES' : 'NO') . "\n";
echo "Allow Roll Login:   " . ($settings['allow_roll_login'] ? 'YES' : 'NO') . "\n";
echo "Timestamp:          " . date('Y-m-d H:i:s') . "\n\n";

// Query total students vs uninitialized students
$totalRes = $conn->query("SELECT COUNT(*) FROM students WHERE institution_id = {$instId}");
$totalStudents = (int)$totalRes->fetch_row()[0];

$userJoin = StudentCredentialService::getUserJoinClause();
$uninitSql = "
    SELECT s.id, s.roll_no, s.old_roll_no, s.name, s.father_name, s.class_name, s.section, s.username, s.email, s.dob,
           s.session_id, s.technology_id, sess.session_name, sess.name AS academic_session,
           t.code AS technology_code, t.name AS technology_name,
           u.id AS user_id, u.username AS user_username, u.role AS user_role,
           inst.institution_name
    FROM students s
    JOIN institutions inst ON inst.id = s.institution_id
    LEFT JOIN academic_sessions sess ON sess.id = s.session_id AND sess.institution_id = s.institution_id
    LEFT JOIN (technologies t JOIN departments td ON td.id = t.dept_id)
      ON t.id = s.technology_id AND td.institution_id = s.institution_id
    {$userJoin}
    WHERE s.institution_id = {$instId}
      AND (s.username IS NULL OR TRIM(s.username) = '' OR u.id IS NULL OR u.role != 'student' OR u.password IS NULL OR u.password = '')
    ORDER BY s.id ASC
";

$res = $conn->query($uninitSql);
if (!$res) {
    die("Database query error: " . $conn->error . "\n");
}

$uninitStudents = $res->fetch_all(MYSQLI_ASSOC);
$uninitCount = count($uninitStudents);

echo "Step 1: Baseline Credential Audit:\n";
echo "  - Total Students in Institution {$instId}: {$totalStudents}\n";
echo "  - Already Initialized:                     " . ($totalStudents - $uninitCount) . "\n";
echo "  - Target Students Needing Credentials:     {$uninitCount}\n\n";

if ($uninitCount === 0) {
    echo "[PASS] All students in institution {$instId} already possess initialized credentials.\n";
    exit(0);
}

if ($isDryRun) {
    echo "=== DRY-RUN SAMPLES (FIRST 10 CANDIDATES) ===\n";
    $sampleLimit = min(10, $uninitCount);
    for ($i = 0; $i < $sampleLimit; $i++) {
        $stu = $uninitStudents[$i];
        $candUser = $service->generateUsername($stu['roll_no'], $stu['name'], $settings, $stu);
        $candPass = $service->generateDefaultPassword($stu, $settings);
        echo sprintf(
            "[%02d] Student ID: %-6d | Roll: %-12s | Class: %-10s | User: %-16s | Initial Pwd: %-12s | Name: %s\n",
            $i + 1,
            $stu['id'],
            $stu['roll_no'],
            $stu['class_name'],
            $candUser,
            $candPass,
            $stu['name']
        );
    }
    echo "\n[INFO] Dry-run complete. To generate accounts and export credentials, run:\n";
    echo "       php tools/generate_imported_student_credentials.php --execute\n";
    exit(0);
}

// -------------------------------------------------------------------------
// EXECUTION PHASE
// -------------------------------------------------------------------------

$exportDir = dirname(__DIR__) . '/storage/exports';
if (!is_dir($exportDir)) {
    mkdir($exportDir, 0755, true);
}

// Credential exports are temporary and should not accumulate indefinitely.
$exportCutoff = time() - (7 * 86400);
foreach (array_merge(
    glob($exportDir . '/*student_credentials_*.csv') ?: [],
    glob($exportDir . '/imported_student_slips_*.html') ?: []
) as $oldExport) {
    if (is_file($oldExport) && filemtime($oldExport) < $exportCutoff) {
        @unlink($oldExport);
    }
}

$dateSlug = date('Ymd_His');
$csvFile = $exportDir . "/imported_students_credentials_{$dateSlug}.csv";
$htmlFile = $exportDir . "/imported_student_slips_{$dateSlug}.html";

$csvHandle = fopen($csvFile, 'w');
if (!$csvHandle) {
    die("FATAL: Failed to open CSV export file for writing: {$csvFile}\n");
}
fputcsv($csvHandle, ['Student ID', 'Roll No', 'Student Name', 'Father Name', 'Class', 'Section', 'Username', 'Initial Password', 'Status']);

$htmlHandle = fopen($htmlFile, 'w');
if (!$htmlHandle) {
    fclose($csvHandle);
    die("FATAL: Failed to open HTML slips file for writing: {$htmlFile}\n");
}

// Write HTML slips header
fwrite($htmlHandle, '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>ScholarAIMS — Student Credential Slips (' . date('Y-m-d') . ')</title>
<style>
  body { font-family: "Segoe UI", Arial, sans-serif; margin: 0; padding: 20px; background: #f8fafc; color: #1e293b; }
  .no-print-bar { margin-bottom: 20px; text-align: center; }
  .btn-print { background: #2563eb; color: #fff; padding: 10px 20px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 14px; }
  .slip-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; page-break-inside: auto; }
  .slip-card { border: 2px dashed #94a3b8; border-radius: 8px; padding: 16px; background: #fff; page-break-inside: avoid; }
  .slip-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; margin-bottom: 12px; }
  .inst-name { font-weight: 700; font-size: 14px; color: #0f172a; }
  .slip-title { font-size: 11px; text-transform: uppercase; background: #e0e7ff; color: #3730a3; padding: 2px 6px; border-radius: 4px; font-weight: 600; }
  .slip-body table { width: 100%; border-collapse: collapse; font-size: 12px; }
  .slip-body td { padding: 4px 0; }
  .slip-body .label { color: #64748b; width: 35%; font-weight: 500; }
  .slip-body .val { font-weight: 600; color: #0f172a; }
  .cred-box { margin-top: 10px; background: #f1f5f9; padding: 8px 12px; border-radius: 6px; border-left: 4px solid #2563eb; }
  .cred-line { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px; }
  .cred-line:last-child { margin-bottom: 0; }
  .cred-label { font-weight: 500; color: #475569; }
  .cred-val { font-family: monospace; font-size: 13px; font-weight: 700; color: #1e40af; }
  .slip-footer { margin-top: 10px; font-size: 10px; color: #64748b; text-align: center; border-top: 1px dotted #cbd5e1; padding-top: 6px; }
  @media print {
    .no-print-bar { display: none; }
    body { background: #fff; padding: 0; }
    .slip-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
    .slip-card { border-color: #64748b; }
  }
</style>
</head>
<body>
<div class="no-print-bar">
  <button class="btn-print" onclick="window.print()">Print All Credential Slips</button>
  <p style="font-size: 12px; color: #64748b; margin-top: 6px;">Total Students: ' . $uninitCount . ' | Generated: ' . date('Y-m-d H:i:s') . '</p>
</div>
<div class="slip-grid">
');

$chunkSize = 500;
$chunks = array_chunk($uninitStudents, $chunkSize);
$totalChunks = count($chunks);
$processed = 0;
$t0 = microtime(true);

echo "Step 2: Processing {$uninitCount} students in {$totalChunks} chunks (Chunk size: {$chunkSize})...\n";

$syncStmt = $conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
$chkUserStmt = $conn->query("SELECT id, username FROM users WHERE institution_id = {$instId}");
$existingUsersByUsername = [];
while ($urow = $chkUserStmt->fetch_assoc()) {
    $existingUsersByUsername[$urow['username']] = (int)$urow['id'];
}

$insUserStmt = $conn->prepare("
    INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change)
    VALUES (?, ?, ?, ?, ?, 'student', 1, 1, CURRENT_TIMESTAMP)
");

$updUserStmt = $conn->prepare("
    UPDATE users
    SET password = ?, username = ?, blocked = 0, suspension_reason = NULL, is_verified = 1,
        force_password_change = 1, last_password_change = CURRENT_TIMESTAMP
    WHERE id = ? AND institution_id = ? AND role = 'student'
");

foreach ($chunks as $chunkIdx => $chunk) {
    $conn->begin_transaction();
    try {
        foreach ($chunk as $stu) {
            $studentId = (int)$stu['id'];
            $rollNo = trim($stu['roll_no']);
            $name = trim($stu['name']);
            $plainPass = $service->generateDefaultPassword($stu, $settings);
            $hashedPass = password_hash($plainPass, PASSWORD_DEFAULT, ['cost' => 10]);

            $username = trim((string)($stu['username'] ?? ''));
            if (empty($username)) {
                $username = $service->generateUsername($rollNo, $name, $settings, $stu);
            }

            // Sync student table username
            $syncStmt->bind_param("sii", $username, $studentId, $instId);
            if (!$syncStmt->execute()) {
                throw new RuntimeException("Failed to sync student username for ID {$studentId}: " . $syncStmt->error);
            }

            // Create or update user
            $targetUserId = (int)($stu['user_id'] ?? 0);
            if ($targetUserId <= 0 && isset($existingUsersByUsername[$username])) {
                $targetUserId = $existingUsersByUsername[$username];
            }

            if ($targetUserId > 0) {
                $updUserStmt->bind_param("ssii", $hashedPass, $username, $targetUserId, $instId);
                if (!$updUserStmt->execute()) {
                    throw new RuntimeException("Failed to update user {$targetUserId}: " . $updUserStmt->error);
                }
            } else {
                $stuEmail = !empty($stu['email']) ? $stu['email'] : null;
                $insUserStmt->bind_param("issss", $instId, $name, $stuEmail, $username, $hashedPass);
                if (!$insUserStmt->execute()) {
                    throw new RuntimeException("Failed to insert user for roll {$rollNo}: " . $insUserStmt->error);
                }
                $newUserId = (int)$insUserStmt->insert_id;
                $existingUsersByUsername[$username] = $newUserId;
            }

            // Write CSV row
            fputcsv($csvHandle, [
                $studentId,
                $rollNo,
                $name,
                $stu['father_name'] ?? '',
                $stu['class_name'],
                $stu['section'],
                $username,
                $plainPass,
                'Active / Credentials Initialized'
            ]);

            // Write HTML slip card
            $cardHtml = '
  <div class="slip-card">
    <div class="slip-header">
      <span class="inst-name">' . htmlspecialchars($stu['institution_name'] ?: 'ScholarAIMS', ENT_QUOTES, 'UTF-8') . '</span>
      <span class="slip-title">Portal Credentials</span>
    </div>
    <div class="slip-body">
      <table>
        <tr><td class="label">Student Name:</td><td class="val">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</td></tr>
        <tr><td class="label">Roll Number:</td><td class="val">' . htmlspecialchars($rollNo, ENT_QUOTES, 'UTF-8') . '</td></tr>
        <tr><td class="label">Class / Section:</td><td class="val">' . htmlspecialchars($stu['class_name'] . ' (' . $stu['section'] . ')', ENT_QUOTES, 'UTF-8') . '</td></tr>
      </table>
      <div class="cred-box">
        <div class="cred-line"><span class="cred-label">Login Username:</span><span class="cred-val">' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</span></div>
        <div class="cred-line"><span class="cred-label">Initial Password:</span><span class="cred-val">' . htmlspecialchars($plainPass, ENT_QUOTES, 'UTF-8') . '</span></div>
      </div>
    </div>
    <div class="slip-footer">
      Notice: You may login using either your Username or Roll Number. Change password upon initial sign-in.
    </div>
  </div>';
            fwrite($htmlHandle, $cardHtml);

            $processed++;
        }

        $conn->commit();
        $elapsed = microtime(true) - $t0;
        $rate = $processed / max(0.001, $elapsed);
        $eta = ($uninitCount - $processed) / max(0.001, $rate);
        echo sprintf(
            "  Chunk [%02d/%02d] Committed (%d/%d students | %.1f%% | %.1f stu/s | ETA: %.0fs)\n",
            $chunkIdx + 1,
            $totalChunks,
            $processed,
            $uninitCount,
            ($processed / $uninitCount) * 100,
            $rate,
            $eta
        );
    } catch (Throwable $e) {
        $conn->rollback();
        fclose($csvHandle);
        fclose($htmlHandle);
        die("\nFATAL ERROR in chunk {$chunkIdx}: " . $e->getMessage() . "\n");
    }
}

// Close HTML slips container
fwrite($htmlHandle, '
</div>
</body>
</html>');

fclose($csvHandle);
fclose($htmlHandle);

$syncStmt->close();
$insUserStmt->close();
$updUserStmt->close();

// Audit log
require_once __DIR__ . '/../includes/audit_helpers.php';
logAdminAction(
    $conn,
    $instId,
    'cli_migration@scholaraims.pro',
    'STUDENT_BATCH_CREDENTIAL_GENERATE',
    "Generated credentials for {$processed} imported students (CSV: " . basename($csvFile) . ")"
);

$totalElapsed = microtime(true) - $t0;

echo "\n===============================================================================\n";
echo "    CREDENTIAL GENERATION COMPLETED SUCCESSFULLY                                \n";
echo "===============================================================================\n";
echo "Total Accounts Initialized: {$processed}\n";
echo "Total Elapsed Time:         " . round($totalElapsed, 1) . "s (" . round($totalElapsed / 60, 2) . " minutes)\n";
echo "CSV Export File:            {$csvFile}\n";
echo "CSV File Size:              " . number_format(filesize($csvFile)) . " bytes\n";
echo "HTML Slips File:            {$htmlFile}\n";
echo "HTML File Size:             " . number_format(filesize($htmlFile)) . " bytes\n";
echo "===============================================================================\n";
