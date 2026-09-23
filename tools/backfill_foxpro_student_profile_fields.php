<?php
/**
 * Backfill student profile fields from addmition.dbf without re-importing.
 *
 * Usage:
 *   php tools/backfill_foxpro_student_profile_fields.php --dry-run
 *   php tools/backfill_foxpro_student_profile_fields.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/StreamingDbfReader.php';

$institutionId = 1;
$isExecute = in_array('--execute', $argv, true);
$config = require __DIR__ . '/migration_config.php';
$dbfPath = rtrim($config['source_directory'], "\\/") . DIRECTORY_SEPARATOR . 'addmition.dbf';

function canonRollProfile(?string $roll): string {
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)$roll));
}

function cleanProfilePhone(?string $value): string {
    $value = trim((string)$value);
    $digits = preg_replace('/\D+/', '', $value);
    if ($digits === '' || strlen($digits) < 7 || preg_match('/^0+$/', $digits)) {
        return '';
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '3')) {
        $digits = '0' . $digits;
    }
    return $digits;
}

function cleanProfileDate(?string $value): ?string {
    $value = trim((string)$value);
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
        return null;
    }
    $year = (int)$m[1];
    $month = (int)$m[2];
    $day = (int)$m[3];
    if ($year < 1970 || $year > 2035 || !checkdate($month, $day, $year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

function verifyProfileBackupGuard(): array {
    $backupDir = dirname(__DIR__) . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;
    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) {
            continue;
        }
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

if (!is_file($dbfPath)) {
    fwrite(STDERR, "FATAL: addmition.dbf not found at {$dbfPath}\n");
    exit(1);
}

$backup = verifyProfileBackupGuard();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$students = [];
$res = $conn->query("SELECT id, roll_no, old_roll_no, phone, parent_phone, dob, religion, father_profession FROM students WHERE institution_id = {$institutionId}");
while ($row = $res->fetch_assoc()) {
    $id = (int)$row['id'];
    foreach ([$row['roll_no'] ?? '', $row['old_roll_no'] ?? ''] as $roll) {
        $roll = trim((string)$roll);
        if ($roll !== '') {
            $students[$roll] = $row;
            $students[strtoupper($roll)] = $row;
            $students[canonRollProfile($roll)] = $row;
        }
    }
}

$reader = new StreamingDbfReader($dbfPath);
$updates = [];
$sourceStats = ['phone' => 0, 'parent_phone' => 0, 'dob' => 0, 'religion' => 0, 'father_profession' => 0, 'matched' => 0];

$reader->readRecords(function(array $r) use (&$updates, &$students, &$sourceStats) {
    $roll = trim($r['OLD_ROLL_N'] ?? '') ?: trim($r['ROLL_NO'] ?? '');
    $oldRoll = trim($r['ROLL_NO'] ?? '');
    $student = $students[$roll] ?? $students[strtoupper($roll)] ?? $students[canonRollProfile($roll)] ?? $students[$oldRoll] ?? $students[canonRollProfile($oldRoll)] ?? null;
    if (!$student) return;

    $id = (int)$student['id'];
    $sourceStats['matched']++;

    $phone = cleanProfilePhone($r['CONTACT'] ?? '');
    $parentPhone = cleanProfilePhone($r['CONTACT_1'] ?? '') ?: cleanProfilePhone($r['CONTACT_2'] ?? '') ?: $phone;
    $dob = cleanProfileDate($r['BIRTH_DATE'] ?? '');
    $religion = trim((string)($r['RELIGION'] ?? ''));
    $profession = trim((string)($r['PROFESSION'] ?? ''));

    $set = [];
    if ($phone !== '' && trim((string)($student['phone'] ?? '')) === '') {
        $set['phone'] = $phone;
        $sourceStats['phone']++;
    }
    if ($parentPhone !== '' && trim((string)($student['parent_phone'] ?? '')) === '') {
        $set['parent_phone'] = $parentPhone;
        $sourceStats['parent_phone']++;
    }
    if ($dob !== null && empty($student['dob'])) {
        $set['dob'] = $dob;
        $sourceStats['dob']++;
    }
    if ($religion !== '' && trim((string)($student['religion'] ?? '')) === '') {
        $set['religion'] = $religion;
        $sourceStats['religion']++;
    }
    if ($profession !== '' && trim((string)($student['father_profession'] ?? '')) === '') {
        $set['father_profession'] = $profession;
        $sourceStats['father_profession']++;
    }

    if ($set) {
        $updates[$id] = $set;
    }
}, false, 0);
$reader->close();

echo "FoxPro student profile backfill\n";
echo "Mode: " . ($isExecute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Matched DBF students: {$sourceStats['matched']}\n";
echo "Students needing update: " . count($updates) . "\n";
foreach (['phone', 'parent_phone', 'dob', 'religion', 'father_profession'] as $field) {
    echo "  {$field}: {$sourceStats[$field]}\n";
}

if (!$isExecute || empty($updates)) {
    echo $isExecute ? "Nothing to update.\n" : "Dry-run only. Re-run with --execute to write.\n";
    exit(0);
}

$stmt = $conn->prepare("UPDATE students SET phone = COALESCE(NULLIF(phone, ''), ?), parent_phone = COALESCE(NULLIF(parent_phone, ''), ?), dob = COALESCE(dob, ?), religion = COALESCE(NULLIF(religion, ''), ?), father_profession = COALESCE(NULLIF(father_profession, ''), ?), updated_at = NOW() WHERE id = ? AND institution_id = ?");
$conn->begin_transaction();
try {
    $written = 0;
    foreach ($updates as $id => $set) {
        $phone = $set['phone'] ?? '';
        $parentPhone = $set['parent_phone'] ?? '';
        $dob = $set['dob'] ?? null;
        $religion = $set['religion'] ?? '';
        $profession = $set['father_profession'] ?? '';
        $stmt->bind_param('sssssii', $phone, $parentPhone, $dob, $religion, $profession, $id, $institutionId);
        if (!$stmt->execute()) {
            throw new RuntimeException("Update failed for student {$id}: " . $stmt->error);
        }
        $written += $stmt->affected_rows;
    }
    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FOXPRO_STUDENT_PROFILE_BACKFILL', "Backfilled profile fields for {$written} imported students.");
    echo "Rows updated: {$written}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: {$e->getMessage()}\n");
    exit(1);
}
