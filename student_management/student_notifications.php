<?php

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/StudentNotificationService.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Session expired. Please login again.']);

if (($_SESSION['role'] ?? '') !== 'student') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

$studentId = (int)getStudentIdForSession($conn);
$institutionCheck = checkInstitutionApproval($conn);
$institution = $institutionCheck['institution'] ?? null;
$institutionId = (int)($institution['id'] ?? 0);
if ($studentId <= 0 || $institutionId <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Student not found.']);
    exit;
}

$service = new StudentNotificationService($conn, $institutionId);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $moduleBySource = ['quiz' => 'quizzes', 'online_class' => 'online_classes', 'homework' => 'homework', 'announcement' => 'announcements'];
    $notifications = array_values(array_filter($service->getForStudent($studentId), static function(array $notice) use ($moduleBySource, $institution): bool {
        $module = $moduleBySource[$notice['source_type'] ?? ''] ?? null;
        return $module === null || isStudentPortalModuleEnabled($module, $institution);
    }));
    echo json_encode([
        'success' => true,
        'unread_count' => count(array_filter($notifications, static fn(array $notice): bool => empty($notice['is_read']))),
        'announcement_unread_count' => count(array_filter($notifications, static fn(array $notice): bool => empty($notice['is_read']) && ($notice['source_type'] ?? '') === 'announcement')),
        'notifications' => $notifications
    ]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security check failed.']);
    exit;
}

$action = $_POST['action'] ?? 'mark_read';
$notificationId = (int)($_POST['notification_id'] ?? 0);
if ($action === 'mark_read' && $notificationId <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid notification.']);
    exit;
}

if ($action === 'mark_all_read') {
    $updated = $service->markAllRead($studentId, 'announcement');
    echo json_encode([
        'success' => true,
        'updated' => $updated,
        'unread_count' => $service->getUnreadCount($studentId),
        'announcement_unread_count' => $service->getUnreadCountBySource($studentId, 'announcement'),
    ]);
    exit;
}
if ($action !== 'mark_read') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid action.']);
    exit;
}
$success = $service->markRead($notificationId, $studentId);
echo json_encode([
    'success' => $success,
    'unread_count' => $service->getUnreadCount($studentId),
    'announcement_unread_count' => $service->getUnreadCountBySource($studentId, 'announcement'),
]);
