<?php
/**
 * ScholarAIMS - Academic Subjects Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 984-line monolith into Service-Layer Architecture. (Step 46 Refactored Orchestrator)
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

// REQUIRE LOGIN
requireLogin($_SERVER['REQUEST_URI'] ?? null);

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// CHECK INSTITUTION APPROVAL
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        $_SESSION['error_message'] = $check['message'];
        header("Location: institution_register.php");
        exit;
    }
} else {
    $institution = $check['institution'];
}

// PERMISSION CHECK
if (!checkPermission('subjects')) {
    $_SESSION['error_message'] = "Access Denied: You do not have permission to manage subjects.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? -1);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

$user_id = (int)($_SESSION['user_id'] ?? 0);
$user_role = strtolower($_SESSION['role'] ?? '');
$user_email = $_SESSION['email'] ?? '';
$can_manage_subjects = $user_role !== 'teacher';

$dropdownData       = $timetableService->getSubjectDropdownData($user_id, $user_role);
$is_restricted_role = $dropdownData['is_restricted_role'];
$user_tech_ids      = $dropdownData['user_tech_ids'];
$can_manage_catalog = $can_manage_subjects && !$is_restricted_role;
$all_technologies   = $dropdownData['all_technologies'];
$all_sections       = $dropdownData['all_sections'];
$all_classes        = $dropdownData['all_classes'];
$subject_teachers   = $can_manage_subjects ? $timetableService->getSubjectTeachers($is_restricted_role, $user_tech_ids) : [];

$message = '';
$messageType = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !$is_suspended) {
    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } elseif (!$can_manage_subjects) {
        $resp = ['status' => 'error', 'message' => 'Teachers have read-only access to assigned subjects.'];
    } else {
        $action = $_POST['action'];

        if ($action === 'add_subject') {
            $resp = $timetableService->addSubject($user_id, $user_email, $_POST, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'add_catalog_subject') {
            $resp = $can_manage_catalog
                ? $timetableService->addSubjectCatalog($_POST, $user_email)
                : ['status' => 'error', 'message' => 'Only administrators can create global catalog subjects.'];
        } elseif ($action === 'preview_subjects') {
            unset($_SESSION['subject_csv_review']);
            $resp = $timetableService->previewSubjectsCsv($_FILES['subjects_csv'] ?? [], $is_restricted_role, $user_tech_ids);
            if ($resp['status'] === 'success') {
                $resp['review'] = bin2hex(random_bytes(24));
                $_SESSION['subject_csv_review'] = [
                    'token'=>$resp['review'], 'digest'=>$resp['digest'], 'institution'=>$institution_id, 'user'=>$user_id,
                ];
                unset($resp['digest']);
            }
        } elseif ($action === 'import_subjects') {
            $review = $_SESSION['subject_csv_review'] ?? [];
            if (($review['institution'] ?? null) !== $institution_id || ($review['user'] ?? null) !== $user_id
                || !is_string($_POST['review'] ?? null) || !hash_equals($review['token'], $_POST['review'])) {
                $resp = ['status'=>'error', 'message'=>'Scan this file again to review the latest mappings.'];
            } else {
                unset($_SESSION['subject_csv_review']);
                $resp = $timetableService->importSubjectsCsv($_FILES['subjects_csv'] ?? [], $user_email,
                    $is_restricted_role, $user_tech_ids, $review['digest'], ($_POST['apply_mapping_updates'] ?? '') === '1');
            }
        } elseif ($action === 'update_subject') {
            $resp = $timetableService->updateSubject((int)($_POST['subject_id'] ?? 0), $user_email, $_POST, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'archive_subject') {
            $resp = $timetableService->setSubjectArchiveStatus((int)($_POST['subject_id'] ?? 0), true, $user_email, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'restore_subject') {
            $resp = $timetableService->setSubjectArchiveStatus((int)($_POST['subject_id'] ?? 0), false, $user_email, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'delete_subject') {
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $resp = $timetableService->deleteSubject($subject_id, $user_email, $is_restricted_role, $user_tech_ids);
        } elseif ($action === 'force_delete_subject') {
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $resp = $timetableService->forceDeleteSubject($subject_id, $user_email, $is_restricted_role, $user_tech_ids);
        } else {
            $resp = ['status' => 'error', 'message' => 'Invalid action.'];
        }
    }

    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($resp, JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    $message = $resp['message'];
    $messageType = $resp['status'];
}

// Fetch Filtered Subjects
$class_filter = $_GET['class'] ?? '';
$section_filter = $_GET['section'] ?? '';
$technology_filter = !empty($_GET['technology']) ? (int)$_GET['technology'] : 0;
$search_filter = trim($_GET['search'] ?? '');
$archive_filter = ($_GET['archive'] ?? 'active') === 'archived' ? 'archived' : 'active';
$assigned_teacher_param = $_GET['assigned_teacher'] ?? '';
$assigned_teacher_filter = $user_role === 'teacher'
    ? $user_id
    : ($assigned_teacher_param === 'unassigned' ? -1 : max(0, (int)$assigned_teacher_param));

$filter_sections = $class_filter !== ''
    ? $timetableService->getSectionsForClass($class_filter, $is_restricted_role, $user_tech_ids, $technology_filter)
    : $all_sections;
if ($section_filter !== '' && !in_array($section_filter, $filter_sections, true)) {
    $section_filter = '';
}

$subject_template_url = getAppBaseUrl() . 'student_management/subjects.php?export=template';
$isSubjectTemplate = $can_manage_subjects && ($_GET['export'] ?? '') === 'template';
$subjects = $isSubjectTemplate ? [] : $timetableService->getSubjectsList([
    'class' => $class_filter,
    'section' => $section_filter,
    'technology' => $technology_filter,
    'search' => $search_filter,
    'archive' => $archive_filter,
    'assigned_teacher' => $assigned_teacher_filter,
], $is_restricted_role, $user_tech_ids);

$subject_export_url = getAppBaseUrl() . 'student_management/subjects.php?' . http_build_query(array_filter([
    'class' => $class_filter,
    'section' => $section_filter,
    'technology' => $technology_filter ?: null,
    'search' => $search_filter,
    'archive' => $archive_filter === 'archived' ? 'archived' : null,
    'assigned_teacher' => $assigned_teacher_filter === -1 ? 'unassigned' : ($assigned_teacher_filter ?: null),
    'export' => 'csv',
], static fn($value) => $value !== null && $value !== ''));
if ($isSubjectTemplate || ($_GET['export'] ?? '') === 'csv') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . ($isSubjectTemplate ? 'subjects-template.csv' : 'subjects.csv') . '"');
    $out = fopen('php://output', 'w');
    TimetableService::writeSubjectsCsv($out, $subjects);
    fclose($out);
    exit;
}

// Render View Layout Partial
$subject_catalog = $timetableService->getSubjectCatalog();
$subject_catalog_total = count($subject_catalog);
$subject_stats = $timetableService->summarizeSubjects($subjects);
require __DIR__ . '/views/subjects/subjects_layout.php';
