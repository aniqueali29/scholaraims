<?php
/**
 * ScholarAIMS - Academic Performance AJAX Dispatcher
 * Thin controller managing authentication, authorization, CSRF, and domain service delegation.
 */

header('Content-Type: application/json');
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/AcademicRiskService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

$inst_check = checkInstitutionApproval($conn);
if (!$inst_check['approved'] || empty($inst_check['institution'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $inst_check['message'] ?? 'Institution is not approved']);
    exit;
}

$institution = $inst_check['institution'];
$GLOBALS['institution'] = $institution;
date_default_timezone_set($institution['timezone'] ?? 'Asia/Karachi');

$institution_id = (int)$institution['id'];
$action = $_POST['action'] ?? ($_GET['action'] ?? '');

$csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf_token'] ?? ''));
$stateChangingActions = ['save_risk_settings', 'reset_risk_settings'];
if (in_array($action, $stateChangingActions, true)
    && (empty($_SESSION['csrf_token']) || empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

$role = $_SESSION['role'] ?? '';
$isAdmin = in_array($role, ['admin', 'super_admin', 'owner', 'institution_admin', 'principal']);
$user_id = (int)($_SESSION['user_id'] ?? 0);

$user_tech_ids = [];
if (!$isAdmin) {
    $user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);
}

if (!$isAdmin && !checkPermission('performance')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission Denied']);
    exit;
}

switch ($action) {
    case 'get_active_events':
        $session_id = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : 1;
        $events = PerformanceService::getActiveAssessmentEvents($conn, $institution_id, $session_id, $user_tech_ids);
        echo json_encode(['status' => 'success', 'data' => $events]);
        break;

    case 'get_event_roster':
        $event_id = (int)($_POST['assessment_event_id'] ?? 0);
        $session_id = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : 1;
        $roster = PerformanceService::getEventRoster($conn, $institution_id, $session_id, $event_id, $user_tech_ids, $isAdmin);
        echo json_encode(['status' => 'success', 'data' => $roster]);
        break;

    case 'get_performance_history':
        $res = PerformanceService::getPerformanceHistory($conn, $institution_id, $_POST, $institution);
        echo json_encode($res);
        break;

    case 'get_student_performance_snapshot':
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method Not Allowed. Snapshot requests must use POST.']);
            break;
        }

        if (empty($_SESSION['csrf_token']) || empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Invalid or missing security token']);
            break;
        }

        $student_id = (int)($_POST['student_id'] ?? 0);
        $student_token = trim((string)($_POST['student_token'] ?? ''));
        if ($student_id <= 0 && $student_token !== '') {
            $student_id = PerformanceService::resolveStudentId($conn, $institution_id, $student_token, 0);
        }
        if ($student_id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Valid student ID or token required']);
            break;
        }

        $snapshot = PerformanceService::getStudentPerformanceSnapshot(
            $conn,
            $institution_id,
            $student_id,
            $user_tech_ids,
            $isAdmin
        );
        if (!$snapshot['success']) {
            http_response_code(404);
        }
        echo json_encode($snapshot);
        break;

    case 'get_session_filters':
        $res = PerformanceService::getSessionFilters($conn, $institution_id, $_POST);
        echo json_encode($res);
        break;

    case 'get_risk_settings':
        $sess_id = !empty($_POST['session_id']) && $_POST['session_id'] > 0 ? (int)$_POST['session_id'] : null;
        $settings = AcademicRiskService::getEffectiveSettings($conn, $institution_id, $sess_id);
        echo json_encode(['success' => true, 'settings' => $settings]);
        break;

    case 'save_risk_settings':
        if (!$isAdmin && !checkPermission('institution_profile')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized: Only administrators can modify Academic Risk settings.']);
            exit;
        }
        $sess_id = !empty($_POST['session_id']) && $_POST['session_id'] > 0 ? (int)$_POST['session_id'] : null;
        $res = AcademicRiskService::saveSettings($conn, $institution_id, $_POST, $_SESSION['email'] ?? 'Admin', $sess_id);
        echo json_encode($res);
        break;

    case 'reset_risk_settings':
        if (!$isAdmin && !checkPermission('institution_profile')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized: Only administrators can reset Academic Risk settings.']);
            exit;
        }
        $sess_id = !empty($_POST['session_id']) && $_POST['session_id'] > 0 ? (int)$_POST['session_id'] : null;
        $res = AcademicRiskService::resetSettings($conn, $institution_id, $_SESSION['email'] ?? 'Admin', $sess_id);
        echo json_encode($res);
        break;

    case 'preview_risk_impact':
        $sess_id = !empty($_POST['session_id']) && $_POST['session_id'] > 0 ? (int)$_POST['session_id'] : null;
        $historyRes = PerformanceService::getPerformanceHistory($conn, $institution_id, $_POST, $institution);
        if (!$historyRes['success']) {
            echo json_encode(['success' => false, 'message' => $historyRes['message'] ?? 'Failed to evaluate performance data']);
            break;
        }

        $currentSettings = AcademicRiskService::getEffectiveSettings($conn, $institution_id, $sess_id);
        $proposedSettings = AcademicRiskService::resolveSettings($_POST);

        $currCount = 0;
        $propCount = 0;
        foreach ($historyRes['students'] as $s) {
            $studentEvidence = [
                'student_id'                => $s['id'],
                'academic_average'          => $s['academic_average'],
                'academic_data_available'   => ($s['academic_average'] !== null),
                'graded_assessment_count'   => intval($s['exams_taken'] ?? 0) + intval($s['quizzes_taken'] ?? 0) + intval($s['hw_taken'] ?? 0),
                'avg_exam_score'            => $s['avg_exam_score'],
                'avg_quiz_score'            => $s['avg_quiz_score'],
                'avg_hw_score'              => $s['avg_hw_score'],
                'attendance_rate'           => $s['attendance_rate'],
                'total_att_days'            => intval($s['total_att_days'] ?? 0),
                'attendance_data_available' => (intval($s['total_att_days'] ?? 0) > 0),
                'attendance_data_complete'  => (intval($s['total_att_days'] ?? 0) > 0),
                'assessed_subjects_count'   => intval($s['assessed_subjects_count'] ?? 0),
                'failed_subjects_count'     => intval($s['failed_subjects_count'] ?? 0)
            ];

            $currEval = AcademicRiskService::evaluateStudentRisk($studentEvidence, $currentSettings);
            $propEval = AcademicRiskService::evaluateStudentRisk($studentEvidence, $proposedSettings);

            if ($currEval['is_at_risk']) $currCount++;
            if ($propEval['is_at_risk']) $propCount++;
        }

        echo json_encode([
            'success'             => true,
            'current_risk_count'  => $currCount,
            'proposed_risk_count' => $propCount,
            'difference'          => ($propCount - $currCount),
            'total_students'      => count($historyRes['students'])
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
exit;
