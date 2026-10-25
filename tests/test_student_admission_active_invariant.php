<?php

declare(strict_types=1);

$targetDb = (string)(getenv('LIFECYCLE_TEST_DB') ?: '');
if (!preg_match('/^scholaraims_lifecycle_test(?:_[A-Za-z0-9_]+)?$/', $targetDb)) {
    fwrite(STDERR, "Refusing to run outside an isolated lifecycle database.\n");
    exit(1);
}
putenv('DB_NAME=' . $targetDb);
$_ENV['DB_NAME'] = $targetDb;
require_once __DIR__ . '/../connection/db_config.php';

if (($argv[1] ?? '') === '--concurrent-worker') {
    [$institutionIdArg, $studentIdArg, $sessionIdArg, $departmentIdArg, $classIdArg, $classNameArg, $sectionArg, $rollArg, $keyArg]
        = array_slice($argv, 2, 9);
    $worker = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, academic_class_id, class_name, section, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), ?)");
    $worker->bind_param('iisiiisss', $institutionIdArg, $studentIdArg, $rollArg, $sessionIdArg, $departmentIdArg, $classIdArg, $classNameArg, $sectionArg, $keyArg);
    $ok = $worker->execute();
    echo json_encode(['success' => $ok, 'error' => $worker->error]);
    $worker->close();
    exit($ok ? 2 : 0);
}

function invariantAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = $sessionId = $departmentId = $classId = $sectionId = $studentId = $concurrentStudentId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $email = "DEV_TEST_invariant_{$suffix}@example.invalid";
    $name = "DEV_TEST Invariant {$suffix}";
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    invariantAssert($stmt->execute(), 'Invariant institution fixture created');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_INV_SESSION_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    invariantAssert($stmt->execute(), 'Invariant session fixture created');
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();

    $departmentName = "DEV_TEST_INV_DEPT_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    invariantAssert($stmt->execute(), 'Invariant department fixture created');
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();

    $className = "DEV_TEST_INV_CLASS_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    invariantAssert($stmt->execute(), 'Invariant class fixture created');
    $classId = (int)$stmt->insert_id;
    $stmt->close();
    $section = 'A';
    $stmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $className, $section);
    invariantAssert($stmt->execute(), 'Invariant section fixture created');
    $sectionId = (int)$stmt->insert_id;
    $stmt->close();

    $roll = "DEV_TEST_INV_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iiissss', $institutionId, $sessionId, $departmentId, $roll, $name, $className, $section);
    invariantAssert($stmt->execute(), 'Invariant student fixture created: ' . $stmt->error);
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $conn->query('ALTER TABLE student_admissions DROP INDEX uq_sa_one_active_student');
    foreach ([
        'trg_student_admissions_single_active_insert',
        'trg_student_admissions_single_active_after_insert',
        'trg_student_admissions_single_active_update',
        'trg_student_admissions_single_active_after_update',
        'trg_student_admissions_single_active_after_delete',
    ] as $triggerName) {
        $conn->query("DROP TRIGGER IF EXISTS `{$triggerName}`");
    }
    $conn->query("DELETE FROM student_active_admission_guards WHERE institution_id = {$institutionId} AND student_id = {$studentId}");

    $insert = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, academic_class_id, class_name, section, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), ?)");
    foreach ([1, 2] as $number) {
        $admissionRoll = $roll . '_' . $number;
        $legacyKey = "DEV_TEST:invariant:{$suffix}:{$number}";
        $insert->bind_param('iisiiisss', $institutionId, $studentId, $admissionRoll, $sessionId, $departmentId, $classId, $className, $section, $legacyKey);
        invariantAssert($insert->execute(), "Legacy duplicate fixture {$number} created before guard rollout");
    }
    $insert->close();

    $migration = require __DIR__ . '/../includes/migrations/list/m246_student_admission_single_active.php';
    invariantAssert($migration($conn), 'Migration preserves legacy rows while installing write guards');
    $index = $conn->query("SHOW INDEX FROM student_admissions WHERE Key_name = 'uq_sa_one_active_student'");
    invariantAssert($index && $index->num_rows === 0, 'Unique index is safely deferred while legacy duplicates exist');
    $guardCount = (int)($conn->query("SELECT COUNT(*) FROM student_active_admission_guards WHERE institution_id = {$institutionId} AND student_id = {$studentId}")->fetch_row()[0] ?? 0);
    invariantAssert($guardCount === 1, 'Legacy duplicate group receives one transactional ownership guard');

    $thirdRoll = $roll . '_3';
    $thirdKey = "DEV_TEST:invariant:{$suffix}:3";
    $third = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, academic_class_id, class_name, section, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), ?)");
    $third->bind_param('iisiiisss', $institutionId, $studentId, $thirdRoll, $sessionId, $departmentId, $classId, $className, $section, $thirdKey);
    invariantAssert(!$third->execute(), 'Insert trigger blocks any new duplicate active admission');
    $third->close();

    $concurrentRoll = "DEV_TEST_INV_CONCURRENT_{$suffix}";
    $concurrentName = "DEV_TEST Concurrent Invariant {$suffix}";
    $concurrentStudent = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
    $concurrentStudent->bind_param('iiissss', $institutionId, $sessionId, $departmentId, $concurrentRoll, $concurrentName, $className, $section);
    invariantAssert($concurrentStudent->execute(), 'Concurrent invariant student fixture created');
    $concurrentStudentId = (int)$concurrentStudent->insert_id;
    $concurrentStudent->close();

    $conn->begin_transaction();
    $parentRoll = $concurrentRoll . '_1';
    $parentKey = "DEV_TEST:invariant:{$suffix}:concurrent:1";
    $parentInsert = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, academic_class_id, class_name, section, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), ?)");
    $parentInsert->bind_param('iisiiisss', $institutionId, $concurrentStudentId, $parentRoll, $sessionId, $departmentId, $classId, $className, $section, $parentKey);
    invariantAssert($parentInsert->execute(), 'First concurrent active admission acquires the ownership guard');
    $parentInsert->close();

    $workerRoll = $concurrentRoll . '_2';
    $workerKey = "DEV_TEST:invariant:{$suffix}:concurrent:2";
    $args = [$institutionId, $concurrentStudentId, $sessionId, $departmentId, $classId, $className, $section, $workerRoll, $workerKey];
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --concurrent-worker '
        . implode(' ', array_map(static fn($value): string => escapeshellarg((string)$value), $args));
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__);
    invariantAssert(is_resource($process), 'Competing active-admission worker started');
    usleep(200000);
    $conn->commit();
    $workerOutput = stream_get_contents($pipes[1]);
    $workerError = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $workerExit = proc_close($process);
    $workerResult = json_decode($workerOutput, true) ?: [];
    invariantAssert(
        $workerExit === 0 && empty($workerResult['success']),
        'Transactional ownership guard rejects a competing active admission after the first commits'
            . ($workerError !== '' ? ': ' . trim($workerError) : '')
    );

    invariantAssert(
        (bool)$conn->query("UPDATE student_admissions SET status = 'transferred' WHERE institution_id = {$institutionId} AND student_id = {$studentId} ORDER BY id LIMIT 1"),
        'One legacy duplicate is closed in the disposable fixture'
    );
    $reactivate = $conn->prepare("UPDATE student_admissions SET status = 'active' WHERE institution_id = ? AND student_id = ? AND status = 'transferred' LIMIT 1");
    $reactivate->bind_param('ii', $institutionId, $studentId);
    invariantAssert(!$reactivate->execute(), 'Update trigger blocks reactivating a second active admission');
    $reactivate->close();
    invariantAssert($migration($conn), 'Migration can be rerun after an authorized duplicate repair');
    $index = $conn->query("SHOW INDEX FROM student_admissions WHERE Key_name = 'uq_sa_one_active_student'");
    invariantAssert($index && $index->num_rows > 0, 'Unique active-student index is installed once records are clean');
} finally {
    $conn->rollback();
    if ($concurrentStudentId > 0) $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$concurrentStudentId}");
    if ($concurrentStudentId > 0) $conn->query("DELETE FROM students WHERE institution_id = {$institutionId} AND id = {$concurrentStudentId}");
    if ($studentId > 0) $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$studentId}");
    if ($studentId > 0) $conn->query("DELETE FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}");
    if ($sectionId > 0) $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$institutionId} AND id = {$sectionId}");
    if ($classId > 0) $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId} AND id = {$classId}");
    if ($departmentId > 0) $conn->query("DELETE FROM departments WHERE institution_id = {$institutionId} AND id = {$departmentId}");
    if ($sessionId > 0) $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId} AND id = {$sessionId}");
    if ($institutionId > 0) $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
}

echo "Student admission active invariant checks passed.\n";
