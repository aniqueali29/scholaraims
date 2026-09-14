<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function class_overview_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionIds = [];
$studentIds = [];
$exitCode = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));
$mergeInstitutionId = null;

try {
    foreach (['data', 'empty'] as $type) {
        $name = 'E2E_TEST Class Overview ' . $type . ' ' . $suffix;
        $email = 'e2e-class-' . $type . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        class_overview_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[$type] = (int)$stmt->insert_id;
        $stmt->close();
    }

    for ($i = 1; $i <= 12; $i++) {
        $roll = 'E2E' . $suffix . $i;
        $studentName = 'E2E_TEST Student ' . $i;
        $className = 'E2E_TEST Long Class Name ' . $suffix . ' ' . $i;
        $section = sprintf('S%02d_%s', $i, substr($suffix, 0, 5));
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param('issss', $institutionIds['data'], $roll, $studentName, $className, $section);
        class_overview_assert($stmt->execute(), 'Could not create class overview fixture.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $dataOverview = (new TimetableService($conn, $institutionIds['data'], -1))->getClassManagementOverview();
    class_overview_assert(count($dataOverview['classes']) === 12, 'Long class names were not all returned.');
    class_overview_assert(count($dataOverview['sections']) === 12, 'Many sections were not all returned.');
    class_overview_assert(str_contains(implode('|', $dataOverview['classes']), 'Long Class Name ' . $suffix), 'Long class name was truncated or missing.');
    class_overview_assert((int)$dataOverview['total_students'] === 12, 'Class overview returned an incorrect student total.');

    $emptyOverview = (new TimetableService($conn, $institutionIds['empty'], -1))->getClassManagementOverview();
    class_overview_assert(empty($emptyOverview['classes']) && empty($emptyOverview['sections']), 'Empty institution received foreign class or section data.');
    class_overview_assert((int)$emptyOverview['total_students'] === 0, 'Empty institution received foreign students.');

    $mergeName = 'E2E_TEST Class Rename Merge ' . $suffix;
    $mergeEmail = 'e2e-class-rename-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
    $stmt->bind_param('ss', $mergeName, $mergeEmail);
    class_overview_assert($stmt->execute(), 'Could not create rename merge institution.');
    $mergeInstitutionId = (int)$stmt->insert_id;
    $stmt->close();

    $oldClass = 'E2E_TEST 1st ' . $suffix;
    $targetClass = 'E2E_TEST 1st Year ' . $suffix;

    foreach ([$oldClass, $targetClass] as $className) {
        $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
        $stmt->bind_param('is', $mergeInstitutionId, $className);
        class_overview_assert($stmt->execute(), 'Could not create configured class.');
        $stmt->close();
    }

    foreach ([[$oldClass, 'B'], [$targetClass, 'B']] as $pair) {
        $stmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
        $stmt->bind_param('iss', $mergeInstitutionId, $pair[0], $pair[1]);
        class_overview_assert($stmt->execute(), 'Could not create configured class section.');
        $stmt->close();
    }

    foreach ([[$oldClass, 'OLD'], [$targetClass, 'NEW']] as $pair) {
        $roll = 'E2E_RENAME_' . $pair[1] . '_' . $suffix;
        $name = 'E2E_TEST Rename ' . $pair[1];
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, 'B', 'active')");
        $stmt->bind_param('isss', $mergeInstitutionId, $roll, $name, $pair[0]);
        class_overview_assert($stmt->execute(), 'Could not create rename student fixture.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $renameResp = (new TimetableService($conn, $mergeInstitutionId, -1))->renameClass($oldClass, $targetClass, 'test@example.invalid');
    class_overview_assert(($renameResp['status'] ?? '') === 'success', 'Class rename merge failed: ' . ($renameResp['message'] ?? 'unknown'));

    $mergeOverview = (new TimetableService($conn, $mergeInstitutionId, -1))->getClassManagementOverview();
    class_overview_assert(!in_array($oldClass, $mergeOverview['classes'], true), 'Old class remained visible after merge rename.');
    class_overview_assert(in_array($targetClass, $mergeOverview['classes'], true), 'Target class missing after merge rename.');
    class_overview_assert((int)($mergeOverview['class_student_counts'][$targetClass] ?? 0) === 2, 'Merged class did not include both old and target students.');
    class_overview_assert(count($mergeOverview['classes']) === 1, 'Rename merge left duplicate class cards visible.');

    echo "Class management overview checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    foreach ($studentIds as $studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId); $stmt->execute(); $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId); $stmt->execute(); $stmt->close();
    }
    if ($mergeInstitutionId !== null) {
        $stmt = $conn->prepare('DELETE FROM academic_class_sections WHERE institution_id = ?');
        $stmt->bind_param('i', $mergeInstitutionId); $stmt->execute(); $stmt->close();

        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ?');
        $stmt->bind_param('i', $mergeInstitutionId); $stmt->execute(); $stmt->close();

        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $mergeInstitutionId); $stmt->execute(); $stmt->close();
    }
}

exit($exitCode);
