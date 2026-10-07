<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/ExamResultService.php';

function examAuditExpect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 0;
$userId = 0;
$sessionId = 0;
$classId = 0;
$subjectId = 0;
$studentId = 0;
$policyId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));

try {
    $institutionName = 'DEV_TEST Exam Audit ' . $suffix;
    $email = 'dev_test_exam_audit_' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $email);
    examAuditExpect($stmt->execute(), 'Isolated institution was created.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $password = password_hash('DEV_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'admin';
    $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issss', $institutionId, $institutionName, $email, $password, $role);
    examAuditExpect($stmt->execute(), 'Isolated audit actor was created.');
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = 'DEV_TEST Session ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    examAuditExpect($stmt->execute(), 'Academic session fixture was created.');
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();

    $subjectName = 'DEV_TEST Subject ' . $suffix;
    $subjectCode = 'DTA-' . $suffix;
    $className = 'DEV_TEST Class ' . $suffix;

    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    examAuditExpect($stmt->execute(), 'Academic class fixture was created.');
    $classId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, academic_class_id, class_name, is_archived) VALUES (?, ?, ?, ?, ?, 0)");
    $stmt->bind_param('issis', $institutionId, $subjectName, $subjectCode, $classId, $className);
    examAuditExpect($stmt->execute(), 'Subject fixture was created.');
    $subjectId = (int)$stmt->insert_id;
    $stmt->close();

    $rollNo = 'DTA-' . $suffix;
    $studentName = 'DEV_TEST Student ' . $suffix;
    $gender = 'Other';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissss', $institutionId, $sessionId, $rollNo, $studentName, $gender, $className);
    examAuditExpect($stmt->execute(), 'Student fixture was created.');
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $policyService = new ExamPolicyService($conn, $institutionId, $userId);
    $savedPolicy = $policyService->savePolicy([
        'name' => 'DEV_TEST Policy ' . $suffix,
        'board_label' => 'DEV_TEST Board',
        'result_label' => 'Result',
        'pass_percentage' => 40,
        'grace_marks_limit' => 5,
        'is_default' => 1,
        'components' => [
            ['component_key' => 'sessional', 'label' => 'Sessional', 'weight_percentage' => 20, 'max_marks' => 100],
            ['component_key' => 'board', 'label' => 'Board', 'weight_percentage' => 80, 'max_marks' => 100],
        ],
    ]);
    examAuditExpect(($savedPolicy['success'] ?? false) === true, 'Exam policy was saved with audit evidence.');
    $policyId = (int)($savedPolicy['policy_id'] ?? 0);

    $resultService = new ExamResultService($conn, $institutionId);
    $savedMarks = $resultService->saveMarks($sessionId, $subjectId, [[
        'student_id' => $studentId,
        'components' => ['sessional' => 80, 'board' => 70],
    ]], $policyId, $userId);
    examAuditExpect(($savedMarks['success'] ?? false) === true, 'Exam marks were saved with audit evidence.');

    $stmt = $conn->prepare('SELECT id FROM examination_results WHERE institution_id = ? AND student_id = ? AND subject_id = ?');
    $stmt->bind_param('iii', $institutionId, $studentId, $subjectId);
    $stmt->execute();
    $resultId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    examAuditExpect($resultId > 0, 'Saved result record was found.');

    $statusResult = $resultService->setResultStatus($resultId, 'withheld', 'DEV_TEST verification', $userId);
    examAuditExpect(($statusResult['success'] ?? false) === true, 'Result status was changed with audit evidence.');
    examAuditExpect($resultService->recordExport($sessionId, $subjectId, $policyId, 1, $userId), 'Gazette export access was audited.');
    examAuditExpect(($resultService->deleteResult($resultId, $userId)['success'] ?? false) === true, 'Result deletion was transactionally audited.');

    $stmt = $conn->prepare('SELECT action_code, actor_user_id FROM audit_events WHERE institution_id = ? AND module = ? ORDER BY id');
    $module = 'examination';
    $stmt->bind_param('is', $institutionId, $module);
    $stmt->execute();
    $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    examAuditExpect(
        array_column($events, 'action_code') === [
            'EXAM_POLICY_CREATED',
            'EXAM_RESULTS_SAVED',
            'EXAM_RESULT_STATUS_UPDATED',
            'EXAM_RESULTS_EXPORTED',
            'EXAM_RESULT_DELETED',
        ],
        'Every high-risk exam action emitted the expected canonical event.'
    );
    examAuditExpect(count(array_filter($events, static fn(array $event): bool => (int)$event['actor_user_id'] === $userId)) === 5, 'Every event retained the authenticated actor ID.');
} finally {
    if ($institutionId > 0) {
        foreach (['audit_events', 'examination_results', 'admit_card_clearance_rules', 'exam_policy_components', 'exam_policies', 'students', 'subjects', 'academic_classes', 'academic_sessions'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
    }
    if ($userId > 0) $conn->query('DELETE FROM users WHERE id = ' . $userId);
    if ($institutionId > 0) $conn->query('DELETE FROM institutions WHERE id = ' . $institutionId);
}

echo "Exam audit tests completed.\n";
