<?php
/**
 * ScholarAIMS - Dedicated Student Creation Module Controller
 * Architectural Standard: Thin Controller delegating to StudentService
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php'); 
require_once('../includes/student_security_helpers.php'); 
require_once('../includes/security.php');
require_once('../includes/url_helpers.php');
require_once('../includes/AttachmentService.php');
require_once('../includes/StudentService.php');
require_once('../includes/DepartmentService.php');
require_once('../includes/RollNumberService.php');
require_once('../includes/AdmissionFormVoucherService.php');

// Require Login
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// Redirect Students to Student Portal
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$isAjax = (!empty($_GET['ajax']) || !empty($_POST['ajax'])) ||
          (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
          (!empty($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower($_SERVER['HTTP_ACCEPT']), 'application/json'));

// Permission Check
if (!checkPermission('students')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: You do not have permission to add students.']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied: You do not have permission to access the Students module.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

// Restricted roles (teacher / staff / hod / coordinator) can view students but cannot create them.
$_early_role = strtolower((string)($_SESSION['role'] ?? ''));
if (in_array($_early_role, ['teacher', 'staff', 'hod', 'coordinator'], true)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: Your role does not have permission to add students.']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied: Your role does not have permission to add students.";
    header("Location: students");
    exit;
}
unset($_early_role);

// Canonical Clean URL Enforcement
enforceCleanAppRoute('student_create.php');

// Check Institution Approval
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Throwable $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// User Context & Tech Restrictions
$email = (string)($_SESSION['email'] ?? '');
$user_role = strtolower((string)($_SESSION['role'] ?? ''));
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator'], true);

$user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Instantiate Service
$studentService = new StudentService($conn, $institution_id, $active_session_id, $inst_tz);
$rollNumberService = new RollNumberService($conn, $institution_id);

$message = '';
$messageType = '';
$auto_download_csv = null;
$import_details = [];
$formData = [];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['admission_form_no'])) {
    $formData['admission_form_no'] = substr(trim((string)$_GET['admission_form_no']), 0, 50);
}

// -------------------------------------------------------------
// FORM ACTION HANDLERS (POST)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'check_admission_form_voucher') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
            exit;
        }

        $voucherService = new AdmissionFormVoucherService($conn, $institution_id, $active_session_id, $inst_tz);
        echo json_encode($voucherService->checkVoucherNo((string)($_POST['admission_form_no'] ?? '')));
        exit;
    }

    if (($_POST['action'] ?? '') === 'preview_roll_number') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
            exit;
        }

        $previewSessionId = $active_session_id;
        $postedPreviewSessionId = (int)($_POST['session_id'] ?? 0);
        if ($postedPreviewSessionId > 0) {
            $sessionStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if ($sessionStmt) {
                $sessionStmt->bind_param("ii", $postedPreviewSessionId, $institution_id);
                $sessionStmt->execute();
                if ($sessionStmt->get_result()->fetch_assoc()) {
                    $previewSessionId = $postedPreviewSessionId;
                }
                $sessionStmt->close();
            }
        }

        $res = $rollNumberService->generateRollNumber([
            'technology_id'  => intval($_POST['technology_id'] ?? 0),
            'class_name'     => trim($_POST['class_name'] ?? ''),
            'section'        => trim($_POST['section'] ?? ''),
            'session_id'     => $previewSessionId,
            'shift'          => trim($_POST['shift'] ?? 'Morning'),
            'admission_type' => trim($_POST['admission_type'] ?? 'regular'),
        ], null, false);

        echo json_encode($res['success'] ?? false
            ? ['status' => 'success', 'roll_no' => $res['roll_no'], 'old_roll_no' => $res['old_roll_no'] ?? '']
            : ['status' => 'error', 'message' => $res['message'] ?? 'Unable to preview roll number.']);
        exit;
    }

    if (($_POST['action'] ?? '') === 'check_program_capacity') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
            exit;
        }

        $techId = (int)($_POST['technology_id'] ?? 0);
        $sessId = (int)($_POST['session_id'] ?? $active_session_id);

        require_once __DIR__ . '/../includes/ProgramCapacityService.php';
        $capSvc = new ProgramCapacityService($conn, $institution_id, $active_session_id);

        try {
            $capInfo = $capSvc->getProgramCapacity($techId, $sessId);
            $canOverride = $capSvc->canUserOverride($email);
            echo json_encode([
                'status'       => 'success',
                'capacity'     => $capInfo,
                'can_override' => $canOverride
            ]);
        } catch (Throwable $e) {
            echo json_encode([
                'status'  => 'error',
                'message' => $e->getMessage()
            ]);
        }
        exit;
    }

    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        if ($isAjax) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
            exit;
        }
        $message = "Security token mismatch. Please reload the page.";
        $messageType = 'error';
        $formData = $_POST;
    } elseif (($_POST['action'] ?? '') === 'import_csv') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
            $message = "Security token mismatch. Please reload the page.";
            $messageType = 'error';
        } else {
            $filterOpts = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
            $res = $studentService->importCsv($_FILES['csv_file'] ?? [], $user_tech_id, $is_restricted_role, $email, $filterOpts['technologies'], $filterOpts['departments']);
            $message = $res['message'];
            $messageType = $res['status'];
            $import_details = $res['details'] ?? [];
            if (!empty($res['csv'])) {
                $auto_download_csv = $res['csv'];
            }
        }
    } else {
        $techId = (int)($_POST['technology_id'] ?? 0);
        $className = trim((string)($_POST['class_name'] ?? ''));
        $section = trim((string)($_POST['section'] ?? ''));
        $shift = trim((string)($_POST['shift'] ?? ''));

        if (empty($techId) || empty($className) || empty($section) || empty($shift)) {
            $placementMsg = 'All placement fields are required: Technology, Class, Section, and Shift must be selected.';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $placementMsg]);
                exit;
            }
            $message = $placementMsg;
            $messageType = 'error';
            $formData = $_POST;
        } else {
            $_POST['require_placement'] = 1;
            $res = $studentService->addStudent($_POST, $_FILES, $user_tech_id, $is_restricted_role, $email);

        if ($isAjax) {
            if (($res['status'] ?? '') === 'success' && !empty($res['credentials'])) {
                $creds = $res['credentials'];
                if (empty($creds['student_id']) && !empty($res['student_id'])) {
                    $creds['student_id'] = $res['student_id'];
                }
                $_SESSION['new_student_credentials'] = $creds;
            }
            header('Content-Type: application/json');
            echo json_encode([
                'status'       => $res['status'],
                'message'      => $res['message'],
                'credentials'  => $res['credentials'] ?? null,
                'student_id'   => $res['student_id'] ?? null,
                'print_url'    => $res['print_url'] ?? null,
                'redirect_url' => $res['status'] === 'success' ? 'students' : null
            ]);
            exit;
        }

        $message = $res['message'];
        $messageType = $res['status'];

        if ($res['status'] === 'success') {
            $_SESSION['toast_message'] = $res['message'];
            $_SESSION['toast_type'] = 'success';
            if (!empty($res['credentials'])) {
                $creds = $res['credentials'];
                if (empty($creds['student_id']) && !empty($res['student_id'])) {
                    $creds['student_id'] = $res['student_id'];
                }
                $_SESSION['new_student_credentials'] = $creds;
            }
            header("Location: students");
            exit;
        } else {
            $formData = $_POST;
        }
        }
    }
}

// -------------------------------------------------------------
// RETRIEVE FILTER OPTIONS
// -------------------------------------------------------------
$filterOptions = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
$classes = $filterOptions['classes'];
$sections = $filterOptions['sections'];
$class_sections = $filterOptions['class_sections'] ?? [];
$all_technologies = $filterOptions['technologies'];
$all_departments = $filterOptions['departments'];
$all_fee_plans = $filterOptions['fee_plans'];
$sessions = $filterOptions['sessions'];

// -------------------------------------------------------------
// RENDER PRESENTATION SHELL
// -------------------------------------------------------------
require __DIR__ . '/views/students/create_layout.php';
