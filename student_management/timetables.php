<?php
/**
 * Institutional Timetable Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed into MVC & Service Architecture delegating to TimetableService.
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once('../includes/TimetableService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
syncInstitutionTimezone($conn, $institution_tz);

$can_view = checkPermission('timetable');
$can_manage = checkPermission('timetable_manage');
$can_edit = $can_manage;
if (!$can_view) {
    error_log("Timetable Access Denied: Role=" . ($_SESSION['role'] ?? 'none') . " Permissions=" . (isset($_SESSION['permissions']) ? implode(',', $_SESSION['permissions']) : 'none'));
    if (ob_get_level() > 0) ob_clean();
    header('Content-Type: application/json');
    die(json_encode(['status' => 'error', 'message' => 'Access Denied']));
}

$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? 0);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

function timetableJsonResponse(string $status, string $msg, array $extra = []): void {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(array_merge(['status' => $status, 'message' => $msg], $extra));
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// 1. AJAX ENDPOINT DISPATCHER
if ($action === 'get_sections') {
    $class_name = $_GET['class_name'] ?? $_POST['class_name'] ?? '';
    $technology_id = (int)($_GET['technology_id'] ?? $_POST['technology_id'] ?? 0);
    $session_id = (int)($_GET['session_id'] ?? $_POST['session_id'] ?? $active_session_id);
    $scope = $timetableService->getFilterOptions((int)$_SESSION['user_id'], $_SESSION['role'] ?? '');
    $sections = $timetableService->getSectionsForClass($class_name, $scope['is_restricted_role'], $scope['user_tech_ids'], $technology_id, $session_id);
    timetableJsonResponse('success', '', ['sections' => $sections]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_manage) {
        timetableJsonResponse('error', 'You do not have permission to modify timetables.');
    }
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        timetableJsonResponse('error', 'CSRF verification failed.');
    }
    $scope = $timetableService->getFilterOptions((int)$_SESSION['user_id'], $_SESSION['role'] ?? '');

    if ($action === 'check_conflicts') {
        $result = $timetableService->checkSlotConflicts($_POST, $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message'], ['conflicts' => $result['conflicts'] ?? []]);
    }

    if ($action === 'save_slot') {
        $result = $timetableService->saveSlot((int)$_SESSION['user_id'], $_SESSION['email'] ?? '', $_POST, $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message']);
    }

    if ($action === 'delete_slot') {
        $slot_id = (int)($_POST['id'] ?? 0);
        $result = $timetableService->deleteSlot($slot_id, $_SESSION['email'] ?? '', $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message']);
    }

    if ($action === 'duplicate_slot') {
        $slot_id = (int)($_POST['id'] ?? 0);
        $result = $timetableService->duplicateSlot($slot_id, $_SESSION['email'] ?? '', $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message']);
    }

    if ($action === 'copy_timetable') {
        $result = $timetableService->copyTimetable($_SESSION['email'] ?? '', $_POST, $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message'], ['confirmation' => $result['confirmation'] ?? null]);
    }

    if ($action === 'update_slot_drop') {
        $slot_id = (int)($_POST['slot_id'] ?? 0);
        $new_day = $_POST['new_day'] ?? '';
        $result = $timetableService->updateSlotDayOnDrop($slot_id, $new_day, $_SESSION['email'] ?? '', $scope['is_restricted_role'], $scope['user_tech_ids']);
        timetableJsonResponse($result['status'], $result['message']);
    }

    if (!empty($action)) {
        timetableJsonResponse('error', 'Invalid or unrecognized action.');
    }
}

// 2. VIEW DATA PREPARATION & DISPATCH
$dashboardData = $timetableService->getTimetableDashboardData($_GET, $_SESSION['user_id'] ?? null, $_SESSION['role'] ?? '');
extract($dashboardData);

// 3. RENDER LAYOUT
include(__DIR__ . '/views/timetables/timetable_layout.php');
