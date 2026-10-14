<?php
/**
 * ScholarAIMS - Institutional Timetable Printout Controller
 * Refactored Orchestrator Controller (Step 99)
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!checkPermission('timetable') && !checkPermission('subjects')) {
    http_response_code(403);
    die("Access denied.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Invalid security token.");
}

$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
syncInstitutionTimezone($conn, $institution_tz);

$active_session_id = (int)($institution['active_session_id'] ?? getEffectiveSessionId($conn, $institution_id));
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

$user_id   = (int)($_SESSION['user_id'] ?? 0);
$user_role = (string)($_SESSION['role'] ?? '');

$printData = $timetableService->getPrintTimetableData($_POST, $institution, $user_id, $user_role);

$view_mode           = $printData['view_mode'];
$selected_class      = $printData['selected_class'];
$selected_section    = $printData['selected_section'];
$selected_teacher    = $printData['selected_teacher'];
$selected_technology = $printData['selected_technology'];
$logo_type           = $printData['logo_type'];
$session_name        = $printData['session_name'];
$all_classes         = $printData['all_classes'];
$all_teachers        = $printData['all_teachers'];
$all_technologies    = $printData['all_technologies'];
$tech_name           = $printData['tech_name'];
$teacher_name        = $printData['teacher_name'];
$slots_by_day        = $printData['slots_by_day'];
$display_days        = $printData['display_days'];
$doc_title           = $printData['doc_title'];
$target_label        = $printData['target_label'];
$target_value        = $printData['target_value'];
$sub_details         = $printData['sub_details'];
$logo_src            = $printData['logo_src'];
$portalBaseUrl       = getAppBaseUrl() . 'student_management/';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/timetables/print_timetable_layout.php');
