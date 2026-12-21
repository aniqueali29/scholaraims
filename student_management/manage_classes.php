<?php
/**
 * ScholarAIMS - Grade & Class Management Controller
 * Refactored Orchestrator Controller (Step 91)
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');
require_once('../includes/SectionManagementService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// Standard Dynamic Permission Check
if (!checkPermission('manage_classes')) {
    $_SESSION['error_message'] = "Access Denied: Specialized permission 'manage_classes' is required.";
    if (!$isAjax) {
        header("Location: ../dashboard/dashboard_home.php");
        exit;
    } else {
        while (ob_get_level()) ob_end_clean();
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: Permission manage_classes required.']);
        exit;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? -1);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);
$sectionManagementService = new SectionManagementService($conn, $institution_id, $active_session_id);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$user_role = (string)($_SESSION['role'] ?? '');
$user_email = $_SESSION['email'] ?? '';
$can_manage_global_classes = hasInstitutionWideAcademicScopeForRole($user_role);

$message = '';
$messageType = '';

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];
        requirePageAction('manage_classes', $action);
        if (!$can_manage_global_classes && in_array($action, ['rename_class', 'create_class_section', 'remove_class_setup', 'remove_class_section_setup', 'rename_section'], true)) {
            http_response_code(403);
            $resp = ['status' => 'error', 'message' => 'Global class setup requires institution-wide academic access.'];
        } elseif ($action === 'rename_class') {
            $old_name = trim($_POST['old_class_name'] ?? '');
            $new_name = trim($_POST['new_class_name'] ?? '');
            $resp = $timetableService->renameClass($old_name, $new_name, $user_email);
            unset($_SESSION['filter_cache']);
        } elseif ($action === 'create_class_section') {
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $academic_year_no = isset($_POST['academic_year_no']) && $_POST['academic_year_no'] !== '' ? (int)$_POST['academic_year_no'] : null;
            $resp = $timetableService->createClassSection($class_name, $section, $academic_year_no);
            unset($_SESSION['filter_cache']);
        } elseif ($action === 'remove_class_setup') {
            $class_name = trim($_POST['class_name'] ?? '');
            $resp = $timetableService->removeClassSetup($class_name);
            unset($_SESSION['filter_cache']);
        } elseif ($action === 'remove_class_section_setup') {
            $class_name = trim($_POST['class_name'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $resp = $timetableService->removeClassSectionSetup($class_name, $section);
            unset($_SESSION['filter_cache']);
        } elseif ($action === 'rename_section') {
            $old_name = trim($_POST['old_section_name'] ?? '');
            $new_name = trim($_POST['new_section_name'] ?? '');
            $resp = $timetableService->renameSection($old_name, $new_name, $user_email);
            unset($_SESSION['filter_cache']);
        } elseif ($action === 'section_management_scope') {
            $resp = $sectionManagementService->getScope(
                trim((string)($_POST['class_name'] ?? '')),
                $user_id,
                $user_role
            );
        } elseif ($action === 'section_management_students') {
            $technologyIds = json_decode((string)($_POST['technology_ids'] ?? '[]'), true);
            $resp = $sectionManagementService->getStudents(
                trim((string)($_POST['class_name'] ?? '')),
                is_array($technologyIds) ? $technologyIds : [],
                $user_id,
                $user_role
            );
        } elseif ($action === 'assign_student_sections') {
            $assignments = json_decode((string)($_POST['assignments'] ?? '[]'), true);
            $resp = $sectionManagementService->assignSections(
                trim((string)($_POST['class_name'] ?? '')),
                is_array($assignments) ? $assignments : [],
                $user_id,
                $user_role,
                $user_email
            );
            unset($_SESSION['filter_cache']);
        } else {
            $resp = ['status' => 'error', 'message' => 'Unknown action.'];
        }
    }

    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($resp);
        exit;
    }

    $message = $resp['message'];
    $messageType = $resp['status'];
}

// Fetch Overview Data via Service Layer
$overviewData           = $timetableService->getClassManagementOverview(
    $can_manage_global_classes ? null : $timetableService->getUserTechnologyIds($user_id)
);
$classes                = $overviewData['classes'];
$sections               = $overviewData['sections'];
$class_student_counts   = $overviewData['class_student_counts'] ?? [];
$section_student_counts = $overviewData['section_student_counts'] ?? [];
$class_sections         = $overviewData['class_sections'] ?? [];
$class_meta             = $overviewData['class_meta'] ?? [];
$total_students         = $overviewData['total_students'];
$total_subjects         = $overviewData['total_subjects'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/classes/manage_classes_layout.php');
