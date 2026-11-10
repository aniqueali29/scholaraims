<?php

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/AlumniService.php';
require_once __DIR__ . '/../includes/AttachmentService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

$isAjax = isset($_GET['ajax']) || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax);
$institution = requireInstitutionApproval($conn);

if (($_SESSION['role'] ?? '') === 'student' || !checkPermission('students')) {
    http_response_code(403);
    if ($isAjax) {
        header('Content-Type: application/json');
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    die('Access Denied: Students permission is required.');
}

enforceCleanAppRoute('alumni.php');
$institution_id = (int)$institution['id'];
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = strtolower((string)($_SESSION['role'] ?? ''));
$isRestrictedRole = !hasInstitutionWideAcademicScopeForRole($role);
$userTechIds = DepartmentService::getUserTechnologyIds($conn, $user_id);

// This is a read-only directory request. Release PHP's session lock before the
// heavier directory queries so shell polling and announcement requests do not
// queue behind it in the same browser session.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$filters = [
    'search' => trim((string)($_GET['search'] ?? '')),
    'year' => trim((string)($_GET['year'] ?? '')),
    'technology' => trim((string)($_GET['technology'] ?? '')),
    'department' => trim((string)($_GET['department'] ?? '')),
    'class' => trim((string)($_GET['class'] ?? '')),
    'session' => trim((string)($_GET['session'] ?? '')),
    'entry_route' => trim((string)($_GET['entry_route'] ?? '')),
    'shift' => trim((string)($_GET['shift'] ?? '')),
    'gender' => trim((string)($_GET['gender'] ?? '')),
    'relationship' => trim((string)($_GET['relationship'] ?? '')),
    'quality' => trim((string)($_GET['quality'] ?? '')),
    'page' => max(1, (int)($_GET['page'] ?? 1)),
    'limit' => ($_GET['limit'] ?? '24') === 'all' ? 'all' : (int)($_GET['limit'] ?? 24),
];

$service = new AlumniService($conn, $institution_id);
$directory = $service->getDirectory($filters, $userTechIds, $isRestrictedRole);
$filterOptions = $service->getFilterOptions($userTechIds, $isRestrictedRole);
$canViewLifecycle = checkPermission('view_lifecycle_history');
$canReadmit = checkPermission('readmit_student');

require __DIR__ . '/views/alumni/alumni_layout.php';
