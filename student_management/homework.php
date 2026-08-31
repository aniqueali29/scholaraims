<?php
/**
 * ScholarAIMS - Homework Subsystem Controller
 * Modular Controller Layer
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/storage_helper.php');
require_once('../includes/security.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/DepartmentService.php');
require_once('../includes/HomeworkService.php');

// Require Authentication
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_suspended = ($institution['approval_status'] === 'suspended');
$isAjax = isset($_GET['ajax']);

// Permission Check
if (!checkPermission('homework')) {
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div><script>window.location.href='index.php';</script>";
    exit;
}

// CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// User Roles & Assigned Technologies
$user_role = strtolower($_SESSION['role'] ?? '');
$admin_roles = ['admin', 'owner', 'super_admin', 'institution_admin'];
$is_admin = in_array($user_role, $admin_roles, true);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);
$user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);

$homeworkService = new HomeworkService($conn, $institution_id, $active_session_id, $user_id);
$rateLimiter = new DatabaseRateLimiter($conn);

$message = '';
$messageType = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !$is_suspended) {
    $action = $_POST['action'];

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $dt_input = $_POST['dept_tech'] ?? '';
        $dt_parts = explode('_', $dt_input);
        $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
        $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

        if ($action === 'preview_homework_audience') {
            $res = $homeworkService->getAudiencePreview([
                'class_name' => $_POST['class_name'] ?? '',
                'section' => $_POST['section'] ?? '',
                'dept_id' => $dept_id,
                'tech_id' => $tech_id
            ], $user_tech_ids, $is_restricted_role);
            header('Content-Type: application/json');
            echo json_encode($res);
            exit;
        }

        $ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '');
        $limit_check = $rateLimiter->check($ip_hash, 'homework_action', 10, 60);
        if (!$limit_check['allowed']) {
            die("Too many requests. Please wait " . $limit_check['reset_in'] . "s.");
        }

        // File Upload Handler
        $file_path = null;
        $update_file = false;
        $upload_ok = true;

        if (isset($_FILES['homework_file']) && $_FILES['homework_file']['error'] === UPLOAD_ERR_OK) {
            $validation = validateUploadedFile($_FILES['homework_file'], ['document', 'image', 'archive'], 25 * 1024 * 1024);
            if (!$validation['valid']) {
                $message = $validation['error'];
                $messageType = 'error';
                $upload_ok = false;
            } else {
                $plan = $institution['plan_type'] ?? ($institution['plan'] ?? 'free');
                $quotaCheck = checkStorageQuota($conn, $institution_id, $_FILES['homework_file']['size'], $plan);
                if (!$quotaCheck['allowed']) {
                    $message = $quotaCheck['message'];
                    $messageType = 'error';
                    $upload_ok = false;
                } else {
                    $upload_dir = '../uploads/homework/';
                    if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
                    $new_name = bin2hex(random_bytes(16)) . '.' . $validation['ext'];
                    if (move_uploaded_file($_FILES['homework_file']['tmp_name'], $upload_dir . $new_name)) {
                        $file_path = 'uploads/homework/' . $new_name;
                        $update_file = true;
                    } else {
                        $message = 'Failed to save homework attachment file to disk.';
                        $messageType = 'error';
                        $upload_ok = false;
                    }
                }
            }
        }

        if ($upload_ok) {
            $hwData = [
                'class_name' => trim($_POST['class_name'] ?? ''),
                'section' => trim($_POST['section'] ?? ''),
                'subject_id' => intval($_POST['subject_id'] ?? 0),
                'title' => trim($_POST['title'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
                'due_date' => $_POST['due_date'] ?? null,
                'dept_id' => $dept_id,
                'tech_id' => $tech_id
            ];

            if ($action === 'add_homework') {
                $res = $homeworkService->addHomework($hwData, $file_path, $user_tech_ids, $is_restricted_role);
                if ($res['success']) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "HOMEWORK_ADD", "Assigned homework: {$res['title']} to Class {$res['class_name']}");
                    $message = $res['message'];
                    $messageType = 'success';
                } else {
                    $message = $res['message'];
                    $messageType = 'error';
                }
            } elseif ($action === 'edit_homework') {
                $hw_id = intval($_POST['homework_id'] ?? 0);
                $existingHw = $homeworkService->getHomeworkDetails($hw_id);
                if (!$existingHw || (!$is_admin && (int)($existingHw['created_by'] ?? 0) !== $user_id)) {
                    $res = ['success' => false, 'message' => 'Unauthorized: You can only edit homework you created.'];
                } else {
                    $res = $homeworkService->updateHomework($hw_id, $hwData, $file_path, $update_file, $user_tech_ids, $is_restricted_role);
                }
                if ($res['success']) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "HOMEWORK_EDIT", "Updated homework: {$res['title']} (Class: {$res['class_name']}) (ID: $hw_id)");
                    $message = $res['message'];
                    $messageType = 'success';
                } else {
                    $message = $res['message'];
                    $messageType = 'error';
                }
            } elseif ($action === 'delete_homework') {
                $hw_id = intval($_POST['homework_id'] ?? 0);
                $existingHw = $homeworkService->getHomeworkDetails($hw_id);
                if (!$existingHw || (!$is_admin && (int)($existingHw['created_by'] ?? 0) !== $user_id)) {
                    $res = ['success' => false, 'message' => 'Unauthorized: You can only delete homework you created.'];
                } else {
                    $res = $homeworkService->deleteHomework($hw_id);
                }
                if ($res['success']) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "HOMEWORK_DELETE", "Deleted homework: {$res['title']} (Class: {$res['class_name']}) (ID: $hw_id)");
                    $message = $res['message'];
                    $messageType = 'success';
                } else {
                    $message = $res['message'];
                    $messageType = 'error';
                }
            }
        }
    }
}

// Filters & Data Querying
$class_filter = $_GET['class'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;

$classes = $homeworkService->getClasses();
$class_sections = $homeworkService->getClassSections();
$departments = $homeworkService->getDepartmentsWithPrograms();
$all_subjects = $homeworkService->getAllSubjects();


$homework_data = $homeworkService->getHomeworkList($page, $limit, $class_filter, $f_tech, $f_dept, $user_tech_ids, $is_restricted_role);
$homework_list = $homework_data['items'];
$total_records = $homework_data['total_records'];
$total_pages = $homework_data['total_pages'];
$offset = $homework_data['offset'];

// Render Extracted Presentation Layout Shell
require_once(__DIR__ . '/views/homework/homework_layout.php');

