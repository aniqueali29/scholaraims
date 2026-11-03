<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';
require_once __DIR__ . '/../includes/StudentAdmissionService.php';

function correction_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$prefix = 'DEV_TEST_HCOR_' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
$studentId = 0;
$admissionIds = [];
$createdSectionId = 0;

try {
    $targetSession = $conn->query("SELECT id FROM academic_sessions WHERE institution_id={$institutionId} AND is_active=1 ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $sourceSession = $targetSession ? $conn->query("SELECT id FROM academic_sessions WHERE institution_id={$institutionId} AND id<>" . (int)$targetSession['id'] . " ORDER BY id LIMIT 1")->fetch_assoc() : null;
    $department = $conn->query("SELECT id FROM departments WHERE institution_id={$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    $class = $conn->query("SELECT id,class_name FROM academic_classes WHERE institution_id={$institutionId} AND is_active=1 ORDER BY sequence_no,id LIMIT 1")->fetch_assoc();
    $user = $conn->query("SELECT id FROM users WHERE institution_id={$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    correction_assert((bool)$targetSession && (bool)$sourceSession && (bool)$department && (bool)$class && (bool)$user, 'Tenant correction fixtures resolved');

    $targetSessionId = (int)$targetSession['id'];
    $sourceSessionId = (int)$sourceSession['id'];
    $departmentId = (int)$department['id'];
    $classId = (int)$class['id'];
    $className = (string)$class['class_name'];
    $userId = (int)$user['id'];
    $section = $conn->query("SELECT section FROM academic_class_sections WHERE institution_id={$institutionId} AND class_name='" . $conn->real_escape_string($className) . "' AND is_active=1 ORDER BY id LIMIT 1")->fetch_assoc()['section'] ?? '';
    if ($section === '') {
        $section = 'HC';
        $sectionStmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id,class_name,section,is_active) VALUES (?,?,?,1)');
        $sectionStmt->bind_param('iss', $institutionId, $className, $section);
        correction_assert($sectionStmt->execute(), 'Correction section fixture created');
        $createdSectionId = (int)$sectionStmt->insert_id;
        $sectionStmt->close();
    }

    $roll = $prefix . '_OLD';
    $name = 'DEV_TEST Historical Correction';
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id,roll_no,name,session_id,department_id,technology_id,class_name,section,shift,admission_type,status) VALUES (?,?,?,?,?,NULL,?,?, 'Morning','regular','active')");
    $studentStmt->bind_param('issiiss', $institutionId, $roll, $name, $targetSessionId, $departmentId, $className, $section);
    correction_assert($studentStmt->execute(), 'Correction student fixture created');
    $studentId = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $insertAdmission = function (string $suffix, int $sessionId, string $status, string $date) use ($conn, $institutionId, $studentId, $departmentId, $classId, $className, $section, $prefix, &$admissionIds): int {
        $fixtureRoll = $prefix . '_' . $suffix;
        $key = strtolower($prefix . '_' . $suffix . '_' . bin2hex(random_bytes(4)));
        $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,technology_id,academic_class_id,class_name,section,admission_type,shift,status,admission_date,legacy_import_key,remarks) VALUES (?,?,?,?,?,NULL,?,?,?,'regular','Morning',?,?,?,'DEV_TEST correction fixture')");
        $stmt->bind_param('iisiiisssss', $institutionId, $studentId, $fixtureRoll, $sessionId, $departmentId, $classId, $className, $section, $status, $date, $key);
        correction_assert($stmt->execute(), "{$suffix} admission fixture created");
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $admissionIds[] = $id;
        return $id;
    };

    $sourceId = $insertAdmission('SOURCE', $sourceSessionId, 'completed', '2024-07-01');
    $duplicateId = $insertAdmission('DUPLICATE', $sourceSessionId, 'completed', '2024-07-01');
    $latestId = $insertAdmission('PROMOTED', $targetSessionId, 'active', '2026-10-16');

    $service = new AdmissionLifecycleService($conn, $institutionId, $targetSessionId, new DateTimeZone('Asia/Karachi'));
    $lookups = (new StudentAdmissionService($conn, $institutionId, $targetSessionId))->getLookupOptions();
    $lookupClass = array_values(array_filter($lookups['classes'] ?? [], static fn(array $row): bool => (string)$row['class_name'] === $className))[0] ?? null;
    correction_assert($lookupClass !== null && in_array($section, $lookupClass['sections'] ?? [], true), 'Correction lookups expose configured classes and class-scoped sections');
    $rollPreview = $service->previewHistoricalReadmissionRoll([
        'academic_session_id' => $targetSessionId,
        'department_id' => $departmentId,
        'technology_id' => null,
        'class_name' => $className,
        'section' => $section,
        'shift' => 'Morning',
    ]);
    correction_assert(!empty($rollPreview['success']) && !empty($rollPreview['roll_no']), 'Correction roll number preview is read-only and available');
    $result = $service->correctHistoryAndReadmit($studentId, [
        'source_admission_id' => $sourceId,
        'successor_admission_ids' => [$duplicateId, $latestId],
        'academic_session_id' => $targetSessionId,
        'department_id' => $departmentId,
        'technology_id' => null,
        'class_name' => $className,
        'section' => $section,
        'shift' => 'Morning',
        'roll_number' => '',
        'dropout_date' => '2024-09-01',
        'effective_date' => '2026-11-03',
        'reason' => 'Reviewed historical chain correction',
        'remarks' => 'DEV_TEST corrected readmission',
    ], $userId);
    correction_assert(!empty($result['success']), 'Historical correction transaction succeeds: ' . ($result['message'] ?? ''));
    correction_assert(!empty($result['new_roll_number']), 'Historical correction allocates the authoritative roll number automatically');
    $newAdmissionId = (int)($result['new_admission_id'] ?? 0);
    $admissionIds[] = $newAdmissionId;

    $rows = $conn->query("SELECT id,status,admission_type,previous_admission_id FROM student_admissions WHERE institution_id={$institutionId} AND student_id={$studentId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $indexed = [];
    foreach ($rows as $row) $indexed[(int)$row['id']] = $row;
    correction_assert(($indexed[$sourceId]['status'] ?? '') === 're_admitted', 'Genuine source closes as re-admitted');
    correction_assert(($indexed[$duplicateId]['status'] ?? '') === 'cancelled' && ($indexed[$latestId]['status'] ?? '') === 'cancelled', 'Every reviewed successor is cancelled without deletion');
    correction_assert(($indexed[$newAdmissionId]['admission_type'] ?? '') === 'readmission' && (int)($indexed[$newAdmissionId]['previous_admission_id'] ?? 0) === $sourceId, 'New readmission links to the genuine source');
    $activeCount = (int)$conn->query("SELECT COUNT(*) FROM student_admissions WHERE institution_id={$institutionId} AND student_id={$studentId} AND status='active'")->fetch_row()[0];
    correction_assert($activeCount === 1, 'Correction leaves exactly one active admission');
    $historyCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_status_history WHERE institution_id={$institutionId} AND student_id={$studentId} AND action_type IN ('historical_correction','historical_correction_readmit')")->fetch_row()[0];
    correction_assert($historyCount >= 3, 'Correction preserves immutable status history');
} finally {
    if ($studentId > 0) {
        $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_admission_status_history WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM students WHERE institution_id={$institutionId} AND id={$studentId}");
    }
    if ($createdSectionId > 0) $conn->query("DELETE FROM academic_class_sections WHERE id={$createdSectionId} AND institution_id={$institutionId}");
}

echo "Historical lifecycle correction checks completed.\n";
