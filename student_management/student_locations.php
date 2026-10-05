<?php
/**
 * Student Location Master
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/url_helpers.php';
require_once __DIR__ . '/../includes/StudentLocationService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$role = $_SESSION['role'] ?? '';
$canManage = checkPermission('admission_locations') || checkPermission('students') || in_array($role, ['admin', 'super_admin'], true);

if (!$canManage) {
    http_response_code(403);
    die('Access Denied.');
}

enforceCleanAppRoute('student_locations.php');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$service = new StudentLocationService($conn, $institution_id);

if (($_GET['action'] ?? '') === 'data') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success', 'locations' => $service->tree(true)]);
    exit;
}

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken()) {
        $message = 'Invalid security token. Please refresh and try again.';
        $messageType = 'danger';
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'add_location') {
            $result = $service->create($_POST);
            $message = $result['message'];
            $messageType = $result['ok'] ? 'success' : 'danger';
        } elseif ($action === 'edit_location') {
            $result = $service->update((int)($_POST['id'] ?? 0), $_POST);
            $message = $result['message'];
            $messageType = $result['ok'] ? 'success' : 'danger';
        } elseif ($action === 'toggle_location') {
            $ok = $service->setActive((int)($_POST['id'] ?? 0), (int)($_POST['is_active'] ?? 0) === 1);
            $message = $ok ? 'Location status updated.' : 'Unable to update location.';
            $messageType = $ok ? 'success' : 'danger';
        }
    }
}

$locations = $service->list();
$locationTree = $service->tree(false);
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

require __DIR__ . '/views/student_locations/location_layout.php';
