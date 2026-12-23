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
requireLogin($_SERVER['REQUEST_URI'] ?? null);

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
$is_admin = hasInstitutionWideAcademicScope();
$is_restricted_role = !$is_admin;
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

        if (isset($_FILES['homework_file']) && $_FILES['homework_file']['error'] !== UPLOAD_ERR_NO_FILE) {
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
                        $message = 'Failed to save assignment attachment file to disk.';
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
                'total_marks' => $_POST['total_marks'] ?? null,
                'due_date' => $_POST['due_date'] ?? null,
                'dept_id' => $dept_id,
                'tech_id' => $tech_id
            ];

            if ($action === 'add_homework') {
                $res = $homeworkService->addHomework($hwData, $file_path, $user_tech_ids, $is_restricted_role);
                if ($res['success']) {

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
                    $res = ['success' => false, 'message' => 'Unauthorized: You can only edit assignments you created.'];
                } else {
                    $res = $homeworkService->updateHomework($hw_id, $hwData, $file_path, $update_file, $user_tech_ids, $is_restricted_role);
                }
                if ($res['success']) {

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
                    $res = ['success' => false, 'message' => 'Unauthorized: You can only delete assignments you created.'];
                } else {
                    $res = $homeworkService->deleteHomework($hw_id);
                }
                if ($res['success']) {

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
$section_filter = trim($_GET['section'] ?? '');
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;

$classes = $homeworkService->getClasses();
$class_sections = $homeworkService->getClassSections();
$filter_sections = AcademicClassService::filterSectionOptions($class_sections, $class_filter, $f_dept, $f_tech, $user_tech_ids, $is_restricted_role);
if ($section_filter !== '' && !in_array($section_filter, $filter_sections, true)) $section_filter = '';
$departments = $homeworkService->getDepartmentsWithPrograms();
$all_subjects = $homeworkService->getAllSubjects();


$search_filter = trim((string)($_GET['search'] ?? ''));
$homework_data = $homeworkService->getHomeworkList($page, $limit, $class_filter, $f_tech, $f_dept, $user_tech_ids, $is_restricted_role, $section_filter, $search_filter);
$homework_list = $homework_data['items'];
$total_records = $homework_data['total_records'];
$total_pages = $homework_data['total_pages'];
$offset = $homework_data['offset'];

// Render Extracted Presentation Layout Shell
require_once(__DIR__ . '/views/homework/homework_layout.php');

