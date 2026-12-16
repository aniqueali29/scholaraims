<?php
/** Verifies Subject lifecycle audit records and guaranteed fixture cleanup. */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function audit_assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException("ASSERTION FAILED: $message");
}

$testExitCode = 0;
$csvPath = null;
$auditEmail = null;
$institutionId = 0;
$academicClassIds = [];
$fixturePrefix = 'DEV_TEST_SUBJECT_AUDIT_';

try {
    $institution = $conn->query('SELECT id, active_session_id FROM institutions ORDER BY id LIMIT 1')->fetch_assoc();
    $institutionId = (int)($institution['id'] ?? 0);
    audit_assert($institutionId > 0, 'A local institution is required.');

    $teacherStmt = $conn->prepare("SELECT id FROM users WHERE institution_id = ? AND role IN ('teacher','staff','hod','coordinator') AND COALESCE(blocked, 0) = 0 ORDER BY id LIMIT 1");
    $teacherStmt->bind_param('i', $institutionId);
    $teacherStmt->execute();
    $teacherId = (int)($teacherStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $teacherStmt->close();
    audit_assert($teacherId > 0, 'An active teaching user is required.');

    $techStmt = $conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.id LIMIT 1');
    $techStmt->bind_param('i', $institutionId);
    $techStmt->execute();
    $technologyId = (int)($techStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $techStmt->close();
    audit_assert($technologyId > 0, 'An institution technology is required.');

    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $auditEmail = strtolower($fixturePrefix . $suffix) . '@example.invalid';
    $sourceClass = $fixturePrefix . 'SRC_' . $suffix;
    $importClass = $fixturePrefix . 'CSV_' . $suffix;
    $initialName = $fixturePrefix . 'CREATE_' . $suffix;
    $updatedName = $fixturePrefix . 'UPDATED_' . $suffix;
    $importName = $fixturePrefix . 'IMPORTED_' . $suffix;
    $code = 'AUD-' . $suffix;
    $service = new TimetableService($conn, $institutionId, (int)($institution['active_session_id'] ?? 0));

    $classFixture = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, ?, 1)');
    foreach ([[$sourceClass, 991], [$importClass, 992]] as [$className, $sequence]) {
        $classFixture->bind_param('isi', $institutionId, $className, $sequence);
        audit_assert($classFixture->execute(), 'Unable to create active class fixture.');
        $academicClassIds[] = (int)$classFixture->insert_id;
    }
    $classFixture->close();

    $sectionFixture = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1)");
    $sectionFixture->execute([$institutionId, $sourceClass]);
    $sectionFixtureId = $conn->insert_id;
    $created = $service->addSubject($teacherId, $auditEmail, [
        'subject_name' => $initialName,
        'class_name' => $sourceClass,
        'section' => 'A',
        'technology_id' => $technologyId,
        'code' => $code,
        'subject_type' => 'theory',
        'credit_hours' => '3',
        'weekly_periods' => '4',
    ], false, []);
    audit_assert($created['status'] === 'success', $created['message']);
    $sourceId = (int)$created['subject_id'];
    $slots = $conn->prepare('SELECT COUNT(*) FROM timetables WHERE institution_id = ? AND subject_id = ?');
    $slots->execute([$institutionId, $sourceId]);
    audit_assert((int)$slots->get_result()->fetch_column() === 0, 'Adding a subject must not create a timetable slot.');

    $assigned = $service->updateSubject($sourceId, $auditEmail, [
        'subject_name' => $updatedName,
        'code' => $code,
        'subject_type' => 'both',
        'credit_hours' => '4',
        'weekly_periods' => '5',
        'teacher_id' => $teacherId,
    ]);
    audit_assert($assigned['status'] === 'success', $assigned['message']);

    $cleared = $service->updateSubject($sourceId, $auditEmail, [
        'subject_name' => $updatedName,
        'code' => $code,
        'subject_type' => 'both',
        'credit_hours' => '4',
        'weekly_periods' => '5',
        'teacher_id' => '',
    ]);
    audit_assert($cleared['status'] === 'success', $cleared['message']);

    audit_assert($service->setSubjectArchiveStatus($sourceId, true, $auditEmail)['status'] === 'success', 'Archive failed.');
    audit_assert($service->setSubjectArchiveStatus($sourceId, false, $auditEmail)['status'] === 'success', 'Restore failed.');
    $manual = $service->saveSlot($teacherId, $auditEmail, [
        'class_name' => $sourceClass, 'section' => 'A', 'technology_id' => $technologyId,
        'subject_id' => $sourceId, 'day' => 'Monday', 'start_time' => '08:00', 'end_time' => '09:00',
    ]);
    audit_assert($manual['status'] === 'success', $manual['message']);
    $slots->execute([$institutionId, $sourceId]);
    audit_assert((int)$slots->get_result()->fetch_column() === 1, 'Manual scheduling should create exactly one slot.');
    $scheduledRows = $service->getSubjectsList(['class'=>$sourceClass,'section'=>'A'],false,[]);
    audit_assert(count($scheduledRows) === 1 && str_starts_with($scheduledRows[0]['schedule']['label'], 'Partial'), 'One period must not satisfy a five-period target.');
    $slots->close();

    $csvPath = tempnam(sys_get_temp_dir(), 'sa_subject_audit_');
    audit_assert($csvPath !== false, 'Unable to create import fixture.');
    $csv = "\xEF\xBB\xBFSubject,Code,Class,Section,Program ID,Type,Credit Hours,Weekly Periods,Teacher ID\n";
    $csv .= "$importName,IMP-$suffix,$importClass,,$technologyId,practical,2,3,$teacherId\n";
    audit_assert(file_put_contents($csvPath, $csv) !== false, 'Unable to write import fixture.');
    $import = $service->importSubjectsCsv([
        'name' => 'subjects.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath),
    ], $auditEmail, false, []);
    audit_assert($import['status'] === 'success', $import['message']);

    $find = $conn->prepare('SELECT id FROM subjects WHERE institution_id = ? AND class_name = ? AND subject_name = ? LIMIT 1');
    $find->bind_param('iss', $institutionId, $importClass, $importName);
    $find->execute();
    $importId = (int)($find->get_result()->fetch_assoc()['id'] ?? 0);
    $find->close();
    audit_assert($importId > 0, 'Imported subject was not found.');
    audit_assert($service->deleteSubject($importId, $auditEmail)['status'] === 'error', 'Permanent deletion must be disabled.');
    audit_assert($service->forceDeleteSubject($sourceId, $auditEmail)['status'] === 'error', 'Forced deletion must be disabled.');

    $visible = $service->getSubjectsList(['class'=>$importClass, 'section'=>'A'],false,[]);
    audit_assert(in_array($importId, array_column($visible,'id'),true), 'Class-wide subjects must remain visible when filtering by section.');
    $slotsAfter = $conn->prepare('SELECT COUNT(*) FROM timetables WHERE institution_id=? AND subject_id=?');
    $slotsAfter->execute([$institutionId, $sourceId]);
    audit_assert((int)$slotsAfter->get_result()->fetch_column() === 1, 'Blocked deletion removed a timetable slot.');

    $logs = $conn->prepare('SELECT action, details FROM admin_logs WHERE institution_id = ? AND admin_email = ? ORDER BY id');
    $logs->bind_param('is', $institutionId, $auditEmail);
    $logs->execute();
    $records = $logs->get_result()->fetch_all(MYSQLI_ASSOC);
    $logs->close();
    $actions = array_column($records, 'action');
    foreach (['SUBJECT_ADD', 'SUBJECT_UPDATE', 'SUBJECT_ARCHIVE', 'SUBJECT_RESTORE', 'SUBJECT_IMPORT'] as $action) {
        audit_assert(in_array($action, $actions, true), "$action audit record is missing.");
    }
    audit_assert(!array_intersect(['SUBJECT_DELETE', 'SUBJECT_FORCE_DELETE'], $actions), 'Blocked deletions cannot log a successful removal.');
    $updateDetails = array_column(array_filter($records, static fn(array $record): bool => $record['action'] === 'SUBJECT_UPDATE'), 'details');
    audit_assert(count($updateDetails) === 2, 'Teacher assignment and clearing must produce two update records.');
    audit_assert((bool)array_filter($updateDetails, static fn(string $details): bool => str_contains($details, "[Teacher ID: $teacherId]")), 'Teacher assignment was not recorded.');
    audit_assert((bool)array_filter($updateDetails, static fn(string $details): bool => str_contains($details, '[Teacher: unassigned]')), 'Teacher clearing was not recorded.');

    echo "Subject audit record verification passed.\n";
} catch (Throwable $e) {
    echo "ERROR: {$e->getMessage()}\n";
    $testExitCode = 1;
} finally {
    if ($csvPath && is_file($csvPath)) unlink($csvPath);
    if ($institutionId > 0) {
        $pattern = $fixturePrefix . '%';
        $deleteTimetables = $conn->prepare('DELETE FROM timetables WHERE institution_id = ? AND subject_id IN (SELECT id FROM subjects WHERE institution_id = ? AND (subject_name LIKE ? OR class_name LIKE ?))');
        $deleteTimetables->bind_param('iiss', $institutionId, $institutionId, $pattern, $pattern);
        $deleteTimetables->execute();
        $deleteTimetables->close();
        $deleteSubjects = $conn->prepare('DELETE FROM subjects WHERE institution_id = ? AND (subject_name LIKE ? OR class_name LIKE ?)');
        $deleteSubjects->bind_param('iss', $institutionId, $pattern, $pattern);
        $deleteSubjects->execute();
        $deleteSubjects->close();
        if (isset($initialName, $updatedName, $importName)) {
            $cleanupCatalog = $conn->prepare('DELETE FROM subject_catalog WHERE institution_id=? AND subject_name IN (?,?,?)');
            $cleanupCatalog->execute([$institutionId, $initialName, $updatedName, $importName]);
        }
        if (!empty($sectionFixtureId)) {
            $conn->prepare('DELETE FROM academic_class_sections WHERE institution_id = ? AND id = ?')->execute([$institutionId, $sectionFixtureId]);
        }
        foreach ($academicClassIds as $academicClassId) {
            $deleteClass = $conn->prepare('DELETE FROM academic_classes WHERE id = ? AND institution_id = ?');
            $deleteClass->bind_param('ii', $academicClassId, $institutionId);
            $deleteClass->execute();
            $deleteClass->close();
        }
        if ($auditEmail) {
            $deleteLogs = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND admin_email = ?');
            $deleteLogs->bind_param('is', $institutionId, $auditEmail);
            $deleteLogs->execute();
            $deleteLogs->close();
        }

        $verifySubjects = $conn->prepare('SELECT COUNT(*) AS total FROM subjects WHERE institution_id = ? AND (subject_name LIKE ? OR class_name LIKE ?)');
        $verifySubjects->bind_param('iss', $institutionId, $pattern, $pattern);
        $verifySubjects->execute();
        $subjectLeaks = (int)$verifySubjects->get_result()->fetch_assoc()['total'];
        $verifySubjects->close();
        $logLeaks = 0;
        if ($auditEmail) {
            $verifyLogs = $conn->prepare('SELECT COUNT(*) AS total FROM admin_logs WHERE institution_id = ? AND admin_email = ?');
            $verifyLogs->bind_param('is', $institutionId, $auditEmail);
            $verifyLogs->execute();
            $logLeaks = (int)$verifyLogs->get_result()->fetch_assoc()['total'];
            $verifyLogs->close();
        }
        if ($subjectLeaks || $logLeaks) {
            echo "CRITICAL: Subject audit teardown left $subjectLeaks subject fixtures and $logLeaks audit fixtures.\n";
            $testExitCode = 1;
        } else {
            echo "Subject audit teardown verification passed.\n";
        }
    }
}

exit($testExitCode);
