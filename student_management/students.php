<?php
/**
 * ScholarAIMS - Student Management Module (Step 50 Refactored Thin Orchestrator)
 * Architectural Optimization: Clean Controller delegating to StudentService
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once('../includes/AttachmentService.php');
require_once('../includes/StudentService.php');
require_once('../includes/DepartmentService.php');

// Require Login
requireLogin($_SERVER['REQUEST_URI'] ?? null);
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$isAjax = isset($_GET['ajax']);

// Permission Check
if (!checkPermission('students')) {
    if ($isAjax || isset($_REQUEST['action_fetch'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Access Denied']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied: You do not have permission to access the Students module.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

// Check Institution Approval
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        if (!isset($_REQUEST['action_fetch'])) {
            $_SESSION['error_message'] = $check['message'];
            header("Location: institution_register.php");
            exit;
        }
    }
} else {
    $institution = $check['institution'];
}

$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// User Context & Tech Restrictions
$email = $_SESSION['email'];
$user_role = strtolower($_SESSION['role'] ?? '');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

$user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Instantiate Service
$studentService = new StudentService($conn, $institution_id, $active_session_id, $inst_tz);

// -------------------------------------------------------------
// 1. AJAX FETCH ENDPOINTS (JSON responses)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_fetch'])) {
    header('Content-Type: application/json');
    $fetch_action = $_POST['action_fetch'];

    if ($fetch_action === 'students_by_class') {
        $class_name = trim($_POST['class'] ?? '');
        echo json_encode($studentService->getStudentsByClass($class_name, $is_restricted_role, $user_tech_id));
        exit;
    }

    if ($fetch_action === 'student_fee_plans') {
        $sid = intval($_POST['student_id'] ?? 0);
        echo json_encode($studentService->getStudentFeePlanAssignments($sid));
        exit;
    }

    echo json_encode(['error' => 'Invalid action']);
    exit;
}

// -------------------------------------------------------------
// 2. FORM ACTION HANDLERS (POST)
// -------------------------------------------------------------
$message = '';
$messageType = '';
$auto_download_csv = null;
$import_details = [];
$newStudentCreds = $_SESSION['new_student_credentials'] ?? null;
unset($_SESSION['new_student_credentials']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Security token mismatch. Please reload the page.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];

        if ($action === 'add_student') {
            $res = $studentService->addStudent($_POST, $_FILES, $user_tech_id, $is_restricted_role, $email);
            $message = $res['message'];
            $messageType = $res['status'];


        } elseif ($action === 'update_student') {
            $res = $studentService->updateStudent($_POST, $_FILES, $user_tech_id, $is_restricted_role, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'delete_student') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $res = $studentService->deleteStudent($sid, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_status_update') {
            $selected = $_POST['selected_students'] ?? [];
            $statusVal = trim($_POST['status_value'] ?? 'active');
            $reason = trim($_POST['reason'] ?? '');
            $res = $studentService->bulkStatusUpdate($selected, $statusVal, $reason, $email);
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'confirm_admission') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $res = $studentService->confirmAdmission($sid, $user_id, $email);

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_delete') {
            $selected = $_POST['selected_students'] ?? [];
            $res = $studentService->bulkDelete($selected, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_reset_export') {
            $selected = $_POST['selected_students'] ?? [];
            $customPass = trim($_POST['custom_password'] ?? '');
            $res = $studentService->bulkResetExport($selected, $customPass, $email);
            
            if ($res['status'] === 'success' && !empty($res['csv'])) {
                if (ob_get_level()) ob_end_clean();
                $filename = 'Student_Credentials_' . date('Y-m-d_H-i-s') . '.csv';
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo "\xEF\xBB\xBF"; // BOM
                echo $res['csv'];
                exit;
            } else {
                $message = $res['message'] ?? 'Failed to export credentials';
                $messageType = 'error';
            }
        } elseif ($action === 'import_csv') {
            $filterOpts = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
            $res = $studentService->importCsv($_FILES['csv_file'] ?? [], $user_tech_id, $is_restricted_role, $email, $filterOpts['technologies'], $filterOpts['departments']);
            $message = $res['message'];
            $messageType = $res['status'];
            $import_details = $res['details'] ?? [];
            if (!empty($res['csv'])) {
                $auto_download_csv = $res['csv'];
            }
        } elseif ($action === 'save_bulk_performance') {
            $eventId = (int)($_POST['assessment_event_id'] ?? 0);
            $scores = $_POST['scores'] ?? [];
            $res = $studentService->saveBulkPerformanceConfigurable($eventId, $scores, $email, $user_tech_ids, $is_restricted_role);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'change_password') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $newPass = trim($_POST['new_password'] ?? '');
            $res = $studentService->changePassword($sid, $newPass, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'suspend_account') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $suspType = trim($_POST['suspension_type'] ?? 'suspend');
            $reason = trim($_POST['reason'] ?? '');
            $res = $studentService->suspendAccount($sid, $suspType, $reason, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        }
    }

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $messageType ?: 'error',
            'message' => $message ?: 'Request completed.'
        ]);
        exit;
    }
}

// -------------------------------------------------------------
// 3. RETRIEVE FILTER OPTIONS & PAGINATED STUDENTS
// -------------------------------------------------------------
$class_filter = trim($_GET['class'] ?? '');
$section_filter = trim($_GET['section'] ?? '');
$status_filter = trim($_GET['status'] ?? 'active');
$session_filter = ($_GET['session'] ?? '') === 'all'
    ? -1
    : (!empty($_GET['session']) ? (int)$_GET['session'] : $active_session_id);
$technology_filter = !empty($_GET['technology']) ? (int)$_GET['technology'] : '';
$search_roll = trim($_GET['search_roll'] ?? '');
$concession_filter = trim($_GET['concession'] ?? 'all');
$academic_record_filter = strtolower(trim($_GET['academic_record'] ?? 'all'));
$students_page = max(1, (int)($_GET['page'] ?? 1));
$students_limit_raw = $_GET['limit'] ?? 24;
$students_limit = $students_limit_raw === 'all' ? 'all' : (int)$students_limit_raw;
if ($students_limit !== 'all' && !in_array($students_limit, [12, 24, 48, 96], true)) $students_limit = 24;

$filterData = $studentService->getStudentsPaginated([
    'class'      => $class_filter,
    'section'    => $section_filter,
    'status'     => $status_filter,
    'session'    => $session_filter,
    'technology' => $technology_filter,
    'search_roll'=> $search_roll,
    'concession' => $concession_filter,
    'academic_record' => $academic_record_filter,
    'page'       => $students_page,
    'limit'      => $students_limit
], $user_tech_ids, $is_restricted_role);

$students = $filterData['students'];
$students_total = $filterData['total'];
$students_total_pages = $filterData['totalPages'];
$students_offset = $filterData['offset'];

$filterOptions = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
$classes = $filterOptions['classes'];
$sections = $filterOptions['sections'];
$all_technologies = $filterOptions['technologies'];
$all_departments = $filterOptions['departments'];
$all_fee_plans = $filterOptions['fee_plans'];
$sessions = $filterOptions['sessions'];
$subjects = $filterOptions['subjects'];

$isOverLimit = false;

// -------------------------------------------------------------
// 4. RENDER PRESENTATION SHELL
// -------------------------------------------------------------
require __DIR__ . '/views/students/students_layout.php';
