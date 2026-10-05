<?php
/**
 * Backfill 2026 FoxPro students that were imported without package assignments
 * or student portal accounts.
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';

$instId = 1;
$sessionId = 3;
$execute = in_array('--execute', $argv, true);
$stamp = date('Ymd_His');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->set_charset('utf8mb4');

function q(mysqli $conn, string $sql): void {
    $conn->query($sql);
}

function makeUsername(string $rollNo): string {
    $parts = explode('-', strtoupper(trim($rollNo)));
    if (count($parts) >= 3) {
        return preg_replace('/[^A-Z0-9]/', '', $parts[1] . $parts[0] . ltrim($parts[2], '0'));
    }
    return preg_replace('/[^A-Z0-9]/', '', $rollNo);
}

$targetSql = "
    SELECT s.id, s.name, s.roll_no, s.email, s.dob, s.class_name, s.section,
           s.session_id, s.technology_id, s.username, s.fee_plan_id,
           sess.session_name, sess.name AS academic_session,
           t.code AS technology_code, t.name AS technology_name,
           u.id AS user_id,
           COUNT(a.id) AS active_packages
    FROM students s
    JOIN student_admissions sa
      ON sa.student_id = s.id AND sa.institution_id = s.institution_id
    LEFT JOIN academic_sessions sess
      ON sess.id = s.session_id AND sess.institution_id = s.institution_id
    LEFT JOIN (technologies t JOIN departments td ON td.id = t.dept_id)
      ON t.id = s.technology_id AND td.institution_id = s.institution_id
    LEFT JOIN student_fee_plan_assignments a
      ON a.student_id = s.id AND a.institution_id = s.institution_id AND a.status = 'active'
    LEFT JOIN users u
      ON u.institution_id = s.institution_id AND u.role = 'student' AND u.username = s.username
    WHERE s.institution_id = {$instId}
      AND sa.legacy_source = 'addmition.dbf'
      AND sa.academic_session_id = {$sessionId}
    GROUP BY s.id
    HAVING s.username IS NULL OR s.username = ''
        OR s.fee_plan_id IS NULL
        OR active_packages < 2
        OR user_id IS NULL
    ORDER BY s.roll_no
";

$targets = $conn->query($targetSql)->fetch_all(MYSQLI_ASSOC);
echo "Target rows: " . count($targets) . PHP_EOL;
foreach ($targets as $row) {
    echo " - {$row['id']} {$row['roll_no']} {$row['name']}" . PHP_EOL;
}

if (!$execute) {
    echo "Dry run only. Re-run with --execute to write changes." . PHP_EOL;
    exit(0);
}

if (!$targets) {
    exit(0);
}

$ids = implode(',', array_map(static fn($r) => (int)$r['id'], $targets));
$service = new StudentCredentialService($conn, $instId);
$settings = $service->getSettings();
$forceChange = !empty($settings['force_password_change']) ? 1 : 0;

$conn->begin_transaction();
try {
    q($conn, "CREATE TABLE IF NOT EXISTS _backup_foxpro2026_accounts_students_{$stamp} AS SELECT * FROM students WHERE institution_id={$instId} AND id IN ({$ids})");
    q($conn, "CREATE TABLE IF NOT EXISTS _backup_foxpro2026_accounts_admissions_{$stamp} AS SELECT * FROM student_admissions WHERE institution_id={$instId} AND student_id IN ({$ids})");
    q($conn, "CREATE TABLE IF NOT EXISTS _backup_foxpro2026_accounts_packages_{$stamp} AS SELECT * FROM student_fee_plan_assignments WHERE institution_id={$instId} AND student_id IN ({$ids})");
    q($conn, "CREATE TABLE IF NOT EXISTS _backup_foxpro2026_accounts_users_{$stamp} AS SELECT u.* FROM users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username WHERE s.institution_id={$instId} AND s.id IN ({$ids})");

    $conn->query("
        UPDATE students
        SET name = 'SHEIKH MUHAMMAD AYAN',
            father_name = 'FASIH UR REHMAN',
            father_cnic = '42201-0478386-7',
            cnic = '42201-0579358-5',
            dob = '2010-12-24',
            address = 'H No. 14/2-a Clayton Quarters Jamshed Road',
            phone = '0309-1024578',
            parent_phone = '0309-1024584',
            class_name = '1st Year',
            section = 'M',
            old_roll_no = '26-DAE-SOF-M-R-46',
            updated_at = CURRENT_TIMESTAMP
        WHERE institution_id = {$instId} AND id = 21601
    ");

    $syncStudent = $conn->prepare("UPDATE students SET username=?, fee_plan_id=2 WHERE institution_id=? AND id=?");
    $findUser = $conn->prepare("SELECT id, role FROM users WHERE institution_id=? AND username=? LIMIT 1");
    $updateUser = $conn->prepare("
        UPDATE users
        SET name=?, email=?, password=?, role='student', blocked=0, suspension_reason=NULL,
            is_verified=1, force_password_change=?, last_password_change=CURRENT_TIMESTAMP
        WHERE institution_id=? AND id=?
    ");
    $insertUser = $conn->prepare("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change)
        VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)
    ");

    foreach ($targets as $row) {
        $studentId = (int)$row['id'];
        $name = $studentId === 21601 ? 'SHEIKH MUHAMMAD AYAN' : $row['name'];
        $rollNo = (string)$row['roll_no'];
        $username = trim((string)$row['username']);
        if ($username === '') {
            $username = makeUsername($rollNo);
        }

        $studentData = $row;
        $studentData['name'] = $name;
        $studentData['username'] = $username;
        $plainPass = $service->generateDefaultPassword($studentData, $settings);
        $hash = password_hash($plainPass, PASSWORD_DEFAULT, ['cost' => 10]);
        $email = trim((string)$row['email']);
        $emailOrNull = $email !== '' ? $email : null;

        $syncStudent->bind_param('sii', $username, $instId, $studentId);
        $syncStudent->execute();

        $findUser->bind_param('is', $instId, $username);
        $findUser->execute();
        $existing = $findUser->get_result()->fetch_assoc();
        if ($existing) {
            $userId = (int)$existing['id'];
            $updateUser->bind_param('sssiii', $name, $emailOrNull, $hash, $forceChange, $instId, $userId);
            $updateUser->execute();
        } else {
            $insertUser->bind_param('issssi', $instId, $name, $emailOrNull, $username, $hash, $forceChange);
            $insertUser->execute();
        }

        foreach ([1 => 'one_time', 2 => 'annual'] as $planId => $mode) {
            $stmt = $conn->prepare("
                INSERT INTO student_fee_plan_assignments
                    (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, academic_year_no, start_date, first_due_date, status)
                SELECT ?, ?, ?, ?, ?, NULL, 1, '2026-07-01', '2026-07-01', 'active'
                WHERE NOT EXISTS (
                    SELECT 1 FROM student_fee_plan_assignments
                    WHERE institution_id=? AND student_id=? AND fee_plan_id=? AND status='active'
                )
            ");
            $stmt->bind_param('iiiisiii', $instId, $sessionId, $studentId, $planId, $mode, $instId, $studentId, $planId);
            $stmt->execute();
            $stmt->close();
        }
    }

    $conn->commit();
    echo "Backfill complete. Backup suffix: {$stamp}" . PHP_EOL;
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Backfill failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
