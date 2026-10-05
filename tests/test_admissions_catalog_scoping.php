<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';

function catalog_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$submissionIds = [];
$subjectIds = [];
$studentIds = [];
$academicClassIds = [];
$exitCode = 0;

try {
    // 1. Create main test institution
    $mainInstName = 'DEV_TEST Catalog Inst ' . $suffix;
    $mainInstEmail = 'dev-catalog-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $mainInstName, $mainInstEmail);
    catalog_assert($stmt->execute(), 'Failed to create main test institution');
    $mainInstId = (int)$stmt->insert_id;
    $institutionIds[] = $mainInstId;
    $stmt->close();

    // 2. Create foreign test institution
    $foreignInstName = 'DEV_TEST Foreign Inst ' . $suffix;
    $foreignInstEmail = 'dev-foreign-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $foreignInstName, $foreignInstEmail);
    catalog_assert($stmt->execute(), 'Failed to create foreign test institution');
    $foreignInstId = (int)$stmt->insert_id;
    $institutionIds[] = $foreignInstId;
    $stmt->close();

    // 3. Create session for main institution
    $sessName = 'DEV_TEST Session ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $mainInstId, $sessName, $sessName);
    catalog_assert($stmt->execute(), 'Failed to create session');
    $mainSessId = (int)$stmt->insert_id;
    $sessionIds[] = $mainSessId;
    $stmt->close();

    // 4. Create approved application for main institution
    $refId = 'REF-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $stmt->bind_param('is', $mainSessId, $refId);
    catalog_assert($stmt->execute(), 'Failed to create test submission');
    $subId = (int)$stmt->insert_id;
    $submissionIds[] = $subId;
    $stmt->close();

    $canonicalClass = 'DEV_CANONICAL_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $mainInstId, $canonicalClass);
    catalog_assert($stmt->execute(), 'Failed to insert canonical class');
    $academicClassIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // 5. Insert test subjects:
    // - Active class in active subject
    $activeSubjClass = 'DEV_ACTIVE_SUBJ_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $mainInstId, $activeSubjClass);
    catalog_assert($stmt->execute(), 'Failed to configure active subject class');
    $academicClassIds[] = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name, is_archived) VALUES (?, 'Test Math', ?, ?, 0)");
    $code1 = 'MTH' . $suffix;
    $stmt->bind_param('iss', $mainInstId, $code1, $activeSubjClass);
    catalog_assert($stmt->execute(), 'Failed to insert active subject');
    $subjectIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // - Archived-only class in archived subject
    $archivedSubjClass = 'DEV_ARCHIVED_SUBJ_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $mainInstId, $archivedSubjClass);
    catalog_assert($stmt->execute(), 'Failed to configure archived subject class');
    $archivedClassId = (int)$stmt->insert_id;
    $academicClassIds[] = $archivedClassId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name, is_archived) VALUES (?, 'Test History', ?, ?, 1)");
    $code2 = 'HIS' . $suffix;
    $stmt->bind_param('iss', $mainInstId, $code2, $archivedSubjClass);
    catalog_assert($stmt->execute(), 'Failed to insert archived subject');
    $subjectIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // 6. Insert test students:
    // - Active student in active class
    $activeStdClass = 'DEV_ACTIVE_STD_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $mainInstId, $activeStdClass);
    catalog_assert($stmt->execute(), 'Failed to configure active student class');
    $academicClassIds[] = (int)$stmt->insert_id;
    $stmt->close();
    $roll1 = 'ROL1-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, session_id, status) VALUES (?, ?, 'Active Student', ?, ?, 'active')");
    $stmt->bind_param('issi', $mainInstId, $roll1, $activeStdClass, $mainSessId);
    catalog_assert($stmt->execute(), 'Failed to insert active student');
    $studentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // - Inactive / graduated student in archived-only class
    $graduatedStdClass = 'DEV_GRADUATED_STD_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $mainInstId, $graduatedStdClass);
    catalog_assert($stmt->execute(), 'Failed to configure graduated student class');
    $graduatedClassId = (int)$stmt->insert_id;
    $academicClassIds[] = $graduatedClassId;
    $stmt->close();
    $roll2 = 'ROL2-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, session_id, status) VALUES (?, ?, 'Graduated Student', ?, ?, 'graduated')");
    $stmt->bind_param('issi', $mainInstId, $roll2, $graduatedStdClass, $mainSessId);
    catalog_assert($stmt->execute(), 'Failed to insert graduated student');
    $studentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // 7. Insert foreign subject class
    $foreignClass = 'DEV_FOREIGN_CLASS_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $foreignInstId, $foreignClass);
    catalog_assert($stmt->execute(), 'Failed to configure foreign class');
    $academicClassIds[] = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name, is_archived) VALUES (?, 'Foreign Physics', ?, ?, 0)");
    $code3 = 'PHY' . $suffix;
    $stmt->bind_param('iss', $foreignInstId, $code3, $foreignClass);
    catalog_assert($stmt->execute(), 'Failed to insert foreign subject');
    $subjectIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $conn->query("UPDATE academic_classes SET is_active = 0 WHERE id IN ({$archivedClassId}, {$graduatedClassId})");

    // 8. Execute prepareEnrollment() and assert classes
    $service = new AdmissionsService($conn, $mainInstId, $mainSessId);
    $prep = $service->prepareEnrollment($subId, $mainSessId);

    catalog_assert(($prep['success'] ?? false) === true, 'prepareEnrollment failed: ' . ($prep['message'] ?? ''));
    $classes = $prep['classes'] ?? [];
    $classChoices = $prep['class_choices'] ?? [];

    // Verifications
    catalog_assert(in_array($canonicalClass, $classes, true), 'Canonical configured class was omitted.');
    catalog_assert(in_array($activeSubjClass, $classes, true), "Active subject class '$activeSubjClass' was NOT found in admissions class options.");
    catalog_assert(in_array($activeStdClass, $classes, true), "Active student class '$activeStdClass' was NOT found in admissions class options.");
    catalog_assert(!in_array($archivedSubjClass, $classes, true), "Archived subject class '$archivedSubjClass' was unexpectedly found in admissions class options.");
    catalog_assert(!in_array($graduatedStdClass, $classes, true), "Graduated/archived student class '$graduatedStdClass' was unexpectedly found in admissions class options.");
    catalog_assert(!in_array($foreignClass, $classes, true), "Foreign institution class '$foreignClass' was leaked in admissions class options.");
    $repairNames = array_column(array_values(array_filter($classChoices, static fn(array $choice): bool => !empty($choice['repair_required']))), 'class_name');
    catalog_assert($repairNames === [], 'Canonical catalog fixtures were incorrectly marked repair-required.');

    echo "Admissions catalog scoping checks passed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if (!empty($submissionIds)) {
        $in = implode(',', array_map('intval', $submissionIds));
        $conn->query("DELETE FROM reg_submissions WHERE id IN ($in)");
    }
    if (!empty($subjectIds)) {
        $in = implode(',', array_map('intval', $subjectIds));
        $conn->query("DELETE FROM subjects WHERE id IN ($in)");
    }
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($in)");
    }
    if (!empty($academicClassIds)) {
        $in = implode(',', array_map('intval', $academicClassIds));
        $conn->query("DELETE FROM academic_classes WHERE id IN ($in)");
    }
    if (!empty($sessionIds)) {
        $in = implode(',', array_map('intval', $sessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($in)");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM institutions WHERE id IN ($in)");
    }
    foreach ([
        'reg_submissions' => $submissionIds,
        'subjects' => $subjectIds,
        'students' => $studentIds,
        'academic_classes' => $academicClassIds,
        'academic_sessions' => $sessionIds,
        'institutions' => $institutionIds,
    ] as $table => $ids) {
        if (!$ids) continue;
        $in = implode(',', array_map('intval', $ids));
        $remaining = (int)$conn->query("SELECT COUNT(*) FROM `{$table}` WHERE id IN ({$in})")->fetch_row()[0];
        if ($remaining !== 0) {
            fwrite(STDERR, "FAIL: {$table} teardown left {$remaining} catalog fixture row(s).\n");
            $exitCode = 1;
        }
    }
}

exit($exitCode);
