<?php
/**
 * ScholarAIMS - Dashboard Live Real-Time Updates Endpoint Controller
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../includes/session_config.php');
include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/DashboardService.php');

header('Content-Type: application/json');

// 1. Consistent Auth Check
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Unauthorized']);

// 2. Institution Approval & ID Sourcing
$check_inst = checkInstitutionApproval($conn);
if (!$check_inst['approved']) {
    die(json_encode(['success' => false, 'message' => $check_inst['message']]));
}
$institution    = $check_inst['institution'];
$institution_id = intval($institution['id']);
$active_sess    = intval($institution['active_session_id'] ?? -1);
if ($active_sess <= 0) $active_sess = -1;
$canViewDashboard = checkPermission('dashboard_executive')
    || checkPermission('dashboard_faculty')
    || checkPermission('dashboard_finance')
    || checkPermission('dashboard_admissions')
    || checkPermission('dashboard_examinations');
if (!$canViewDashboard) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Dashboard permission required.']));
}

// 3. Sensitive finance, messaging, and storage metrics require an explicit dashboard grant.
$is_admin = checkPermission('dashboard_executive') || checkPermission('dashboard_finance');

// 4. Delegate Live Data Fetching to Service Layer
$include_storage = checkPermission('dashboard_executive') && isset($_GET['include_storage']) && $_GET['include_storage'] === '1';
$response = DashboardService::getLiveDashboardUpdates($conn, $institution_id, $active_sess, $is_admin, $include_storage);

if (isset($_GET['executive']) && checkPermission('dashboard_executive')) {
    require_once __DIR__ . '/../includes/ExecutiveOverviewService.php';
    $response['executive'] = ExecutiveOverviewService::load($conn, $institution_id, $active_sess, false);
}

echo json_encode($response);
