<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AlumniService.php';

function alumni_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$suffix = bin2hex(random_bytes(4));
$conn->begin_transaction();
try {
    $scope = $conn->query("SELECT i.id AS institution_id, a.id AS session_id, d.id AS department_id, t.id AS technology_id
        FROM institutions i
        JOIN academic_sessions a ON a.institution_id = i.id
        JOIN departments d ON d.institution_id = i.id
        JOIN technologies t ON t.dept_id = d.id
        ORDER BY i.id, a.id, d.id, t.id LIMIT 1")->fetch_assoc();
    alumni_assert((bool)$scope, 'Tenant academic scope fixture resolved');
    $institutionId = (int)$scope['institution_id'];
    $sessionId = (int)$scope['session_id'];
    $departmentId = (int)$scope['department_id'];
    $technologyId = (int)$scope['technology_id'];
    $roll = 'DEV_TEST_ALUMNI_' . $suffix;

    $oldRoll = 'DEV_TEST_OLD_ALUMNI_' . $suffix;
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, roll_no, old_roll_no, name, class_name, section, admission_type, status) VALUES (?, ?, ?, ?, ?, ?, 'DEV_TEST Alumni', '3rd Year', 'A', 'direct_2nd_year', 'active')");
    $student->bind_param('iiiiss', $institutionId, $sessionId, $technologyId, $departmentId, $roll, $oldRoll);
    alumni_assert($student->execute(), 'Direct-entry alumni student fixture created');
    $studentId = (int)$student->insert_id;
    $student->close();

    $legacyKey = 'DEV_TEST_ALUMNI_DONE_' . $suffix;
    $done = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, '3rd Year', 'A', 'direct_2nd_year', 'Morning', 'completed', CURDATE(), ?)");
    $done->bind_param('iisiiis', $institutionId, $studentId, $roll, $sessionId, $departmentId, $technologyId, $legacyKey);
    alumni_assert($done->execute(), 'Completed award fixture created');
    $awardId = (int)$done->insert_id;
    $done->close();

    $history = $conn->prepare("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason) VALUES (?, ?, ?, 'complete', 'active', 'completed', CURDATE(), 'DEV_TEST graduation')");
    $history->bind_param('iii', $institutionId, $studentId, $awardId);
    alumni_assert($history->execute(), 'Canonical completion event fixture created');
    $history->close();

    $activeRoll = $roll . '_R';
    $activeKey = 'DEV_TEST_ALUMNI_ACTIVE_' . $suffix;
    $active = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key, previous_admission_id) VALUES (?, ?, ?, ?, ?, ?, '3rd Year', 'B', 'readmission', 'Morning', 'active', CURDATE(), ?, ?)");
    $active->bind_param('iisiiisi', $institutionId, $studentId, $activeRoll, $sessionId, $departmentId, $technologyId, $activeKey, $awardId);
    alumni_assert($active->execute(), 'Post-graduation re-admission fixture created');
    $active->close();

    $result = (new AlumniService($conn, $institutionId))->getDirectory(['search' => $roll, 'limit' => 12]);
    alumni_assert($result['total'] === 1, 'One canonical award is returned per completed admission');
    alumni_assert($result['rows'][0]['entry_route'] === 'direct_2nd_year', 'Direct-entry route does not require First Year history');
    alumni_assert($result['rows'][0]['current_relationship'] === 'current_student', 'Re-admitted graduate remains in Alumni Directory');
    alumni_assert($result['rows'][0]['data_quality'] === 'verified', 'Explicit completion history is verified');
    alumni_assert(!array_key_exists('old_roll_no', $result['rows'][0]), 'Legacy roll number is excluded from Alumni records');
    $oldRollSearch = (new AlumniService($conn, $institutionId))->getDirectory(['search' => $oldRoll, 'limit' => 12]);
    alumni_assert($oldRollSearch['total'] === 0, 'Legacy roll number is excluded from Alumni search');

    $legacyRoll = 'DEV_TEST_LEGACY_ALUMNI_' . $suffix;
    $legacyStudent = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, roll_no, name, class_name, section, admission_type, status) VALUES (?, ?, ?, ?, ?, 'DEV_TEST Legacy Re-admitted', '3rd Year', 'A', 'readmission', 'active')");
    $legacyStudent->bind_param('iiiis', $institutionId, $sessionId, $technologyId, $departmentId, $legacyRoll);
    alumni_assert($legacyStudent->execute(), 'Legacy re-admitted alumnus fixture created');
    $legacyStudentId = (int)$legacyStudent->insert_id;
    $legacyStudent->close();
    $legacyPromotion = $conn->prepare("INSERT INTO student_promotion_history (institution_id, student_id, from_class, to_class, action_type, session_id, technology_id) VALUES (?, ?, '3rd Year', 'Alumni', 'graduate', ?, ?)");
    $legacyPromotion->bind_param('iiii', $institutionId, $legacyStudentId, $sessionId, $technologyId);
    alumni_assert($legacyPromotion->execute(), 'Legacy graduation evidence fixture created');
    $legacyPromotion->close();
    $legacyResult = (new AlumniService($conn, $institutionId))->getDirectory(['search' => $legacyRoll, 'limit' => 12]);
    alumni_assert($legacyResult['total'] === 1 && $legacyResult['rows'][0]['current_relationship'] === 'current_student', 'Legacy graduate remains alumni after re-admission');
    alumni_assert($legacyResult['rows'][0]['data_quality'] === 'needs_review', 'Legacy graduation evidence is visibly flagged for review');

    $restricted = (new AlumniService($conn, $institutionId))->getDirectory(['search' => $roll], [$technologyId + 999999], true);
    alumni_assert($restricted['total'] === 0, 'Program restriction fails closed');
    $conn->rollback();
    echo "Alumni service suite passed with transaction rollback.\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    exit(1);
}
