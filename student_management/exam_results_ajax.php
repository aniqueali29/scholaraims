<?php
/**
 * ScholarAIMS - Exam & Sessional Marks AJAX Dispatcher
 *
 * Orchestration controller managing authentication, authorization, CSRF,
 * and domain service delegation (ExamResultService & ExamPolicyService).
 */

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/ExamResultService.php';

// Require login
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please log in again.']);

// Block student role
if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Access Denied']);
    exit;
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$userId = (int)$_SESSION['user_id'];

// Permission check
$userRole = $_SESSION['role'] ?? '';
$canManage = checkPermission('exam_results') || checkPermission('grading') || checkPermission('performance') || in_array($userRole, ['admin', 'super_admin', 'staff', 'teacher'], true);
if (!$canManage) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Examination Results.']);
    exit;
}

// Parse request payload
$isJson = isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false;
$requestData = [];
if ($isJson) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $requestData = $decoded;
    }
} else {
    $requestData = $_POST;
}

$action = $requestData['action'] ?? ($_GET['action'] ?? '');

// CSRF validation for state-changing endpoints
$stateActions = ['save_marks', 'set_status', 'save_policy', 'delete_result', 'export_csv'];
if (in_array($action, $stateActions, true)) {
    $csrf = $requestData['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf_token'] ?? ''));
    if (empty($_SESSION['csrf_token']) || empty($csrf) || !hash_equals($_SESSION['csrf_token'], (string)$csrf)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.']);
        exit;
    }
}

$resultService = new ExamResultService($conn, $institutionId);
$policyService = new ExamPolicyService($conn, $institutionId, $userId);

switch ($action) {
    case 'get_roster':
        header('Content-Type: application/json');
        $sessionId = (int)($requestData['session_id'] ?? ($_GET['session_id'] ?? 0));
        $subjectId = (int)($requestData['subject_id'] ?? ($_GET['subject_id'] ?? 0));
        $policyId = !empty($requestData['policy_id']) ? (int)$requestData['policy_id'] : (!empty($_GET['policy_id']) ? (int)$_GET['policy_id'] : null);

        $res = $resultService->getSubjectRoster($sessionId, $subjectId, $policyId);
        echo json_encode($res);
        exit;

    case 'save_marks':
        header('Content-Type: application/json');
        $sessionId = (int)($requestData['session_id'] ?? 0);
        $subjectId = (int)($requestData['subject_id'] ?? 0);
        $policyId = !empty($requestData['policy_id']) ? (int)$requestData['policy_id'] : null;
        $entries = is_array($requestData['entries'] ?? null) ? $requestData['entries'] : [];

        if (empty($entries)) {
            echo json_encode(['success' => false, 'message' => 'No student mark entries provided.']);
            exit;
        }

        $res = $resultService->saveMarks($sessionId, $subjectId, $entries, $policyId, $userId);
        echo json_encode($res);
        exit;

    case 'set_status':
        header('Content-Type: application/json');
        $resultId = (int)($requestData['result_id'] ?? 0);
        $status = trim((string)($requestData['status'] ?? ''));
        $reason = !empty($requestData['reason']) ? trim((string)$requestData['reason']) : null;

        $res = $resultService->setResultStatus($resultId, $status, $reason, $userId);
        echo json_encode($res);
        exit;

    case 'delete_result':
        header('Content-Type: application/json');
        $resultId = (int)($requestData['result_id'] ?? 0);
        if ($resultId <= 0) {
            echo json_encode(['success' => false, 'message' => 'A valid result is required.']);
            exit;
        }
        echo json_encode($resultService->deleteResult($resultId, $userId));
        exit;

    case 'get_summary':
        header('Content-Type: application/json');
        $sessionId = (int)($requestData['session_id'] ?? ($_GET['session_id'] ?? 0));
        $subjectId = (int)($requestData['subject_id'] ?? ($_GET['subject_id'] ?? 0));

        $summary = $resultService->getSubjectSummary($sessionId, $subjectId);
        echo json_encode(['success' => true, 'summary' => $summary]);
        exit;

    case 'save_policy':
        header('Content-Type: application/json');
        $res = $policyService->savePolicy($requestData);
        if (!empty($res['success'])) {
            $pId = (int)($res['id'] ?? ($res['policy_id'] ?? 0));
            $res['id'] = $pId;
            $res['policy_id'] = $pId;
        }
        echo json_encode($res);
        exit;

    case 'export_csv':
        $sessionId = (int)($requestData['session_id'] ?? ($_GET['session_id'] ?? 0));
        $subjectId = (int)($requestData['subject_id'] ?? ($_GET['subject_id'] ?? 0));
        $policyId = !empty($requestData['policy_id']) ? (int)$requestData['policy_id'] : null;

        $roster = $resultService->getSubjectRoster($sessionId, $subjectId, $policyId);
        if (!$roster['success']) {
            http_response_code(400);
            die("Error exporting roster: " . htmlspecialchars($roster['message']));
        }

        $subject = $roster['subject'] ?? [];
        $policy = $roster['policy'] ?? [];
        $students = $roster['students'] ?? [];

        if (!$resultService->recordExport($sessionId, $subjectId, $policyId, count($students), $userId)) {
            http_response_code(500);
            die('The export was stopped because audit evidence could not be recorded.');
        }

        $subjectName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $subject['subject_name'] ?? 'subject');
        $filename = "exam_gazette_{$subjectName}_" . date('Ymd_His') . ".csv";

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM
        fputs($out, "\xEF\xBB\xBF");

        // Formula injection protection
        $csvSafe = function($val) {
            if (is_string($val) && preg_match('/^[=\+\-@\t\r]/', $val)) {
                return "'" . $val;
            }
            return $val;
        };

        // Title Row
        $boardLabel = $policy['board_label'] ?? 'Board';
        fputcsv($out, array_map($csvSafe, ["{$boardLabel} Examination & Sessional Gazette"]));
        fputcsv($out, array_map($csvSafe, ["Subject: " . ($subject['subject_name'] ?? '') . " (" . ($subject['code'] ?? '') . ")", "Class: " . ($subject['class_name'] ?? '')]));
        fputcsv($out, array_map($csvSafe, ["Policy: " . ($policy['name'] ?? ''), "Pass Percentage: " . ($policy['pass_percentage'] ?? '40') . "%", "Grace Limit: " . ($policy['grace_marks_limit'] ?? '0') . " marks"]));
        fputcsv($out, []); // Blank line

        // Dynamic Header
        $comps = $policy['components'] ?? [];
        $comp1Label = $comps[0]['label'] ?? 'Sessional Marks';
        $comp2Label = $comps[1]['label'] ?? 'Board Exam Marks';

        $headers = [
            'Sr #',
            'Roll No',
            'Student Name',
            'Father Name',
            $comp1Label,
            $comp2Label,
            'Weighted %',
            'Grace Marks',
            'Final %',
            'Grade',
            'Status',
            'Remarks'
        ];
        fputcsv($out, array_map($csvSafe, $headers));

        $comp1Key = $comps[0]['component_key'] ?? 'sessional';
        $comp2Key = $comps[1]['component_key'] ?? 'board';

        foreach ($students as $idx => $s) {
            $compMarks = $s['component_marks_decoded'] ?? [];
            $m1 = $compMarks[$comp1Key] ?? ($s['sessional_marks'] ?? '');
            $m2 = $compMarks[$comp2Key] ?? ($s['board_marks'] ?? '');

            $row = [
                $idx + 1,
                $s['roll_no'] ?? '',
                $s['student_name'] ?? '',
                $s['father_name'] ?? '',
                $m1 !== '' ? $m1 : '--',
                $m2 !== '' ? $m2 : '--',
                $s['weighted_percentage'] !== null ? $s['weighted_percentage'] . '%' : '--',
                $s['grace_marks'] > 0 ? '+' . $s['grace_marks'] : '0',
                $s['final_percentage'] !== null ? $s['final_percentage'] . '%' : '--',
                $s['grade'] ?? '--',
                strtoupper(str_replace('_', ' ', $s['status'] ?? 'not_entered')),
                $s['remarks'] ?? ''
            ];
            fputcsv($out, array_map($csvSafe, $row));
        }

        fclose($out);
        exit;

    default:
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid action requested.']);
        exit;
}
