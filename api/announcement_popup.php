<?php

require_once __DIR__ . '/../includes/security_headers.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/database_rate_limiter.php';
require_once __DIR__ . '/../includes/AnnouncementPopupService.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin($_SERVER['REQUEST_URI'] ?? null, true, null, 'Access denied');
$approval = checkInstitutionApproval($conn);
if (empty($approval['approved']) || empty($approval['institution'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Institution is unavailable.']);
    exit;
}
$institution = $approval['institution'];
$institutionId = (int)$institution['id'];
$userId = (int)($_SESSION['user_id'] ?? 0);
$role = strtolower((string)($_SESSION['role'] ?? ''));

if ($userId <= 0 || !empty($_SESSION['is_demo'])) {
    echo json_encode(['status' => 'success', 'announcement' => null]);
    exit;
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'acknowledge' : 'next';
$limit = (new DatabaseRateLimiter($conn))->check($institutionId . ':' . $userId, 'announcement_popup_' . $action, $action === 'next' ? 120 : 30, 60);
if (empty($limit['allowed'])) {
    http_response_code(429);
    echo json_encode(['status' => 'error', 'message' => 'Too many requests. Please try again shortly.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCSRFToken()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Security token mismatch.']);
    exit;
}

$studentId = $role === 'student' ? (int)getStudentIdForSession($conn) : null;
$sessionId = $role === 'student' ? 0 : getEffectiveSessionId($conn, $institutionId);
if (empty($_SESSION['announcement_login_token'])) {
    $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));
}
$loginSessionHash = hash('sha256', (string)$_SESSION['announcement_login_token']);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

try {
    if ($action === 'acknowledge') {
        $result = AnnouncementPopupService::acknowledge(
            $conn, $institutionId, $userId, $role, $studentId, $sessionId,
            (int)($_POST['announcement_id'] ?? 0), $loginSessionHash
        );
        if (empty($result['acknowledged'])) http_response_code(409);
        echo json_encode(['status' => empty($result['acknowledged']) ? 'error' : 'success'] + $result);
        exit;
    }

    $announcement = AnnouncementPopupService::next(
        $conn, $institutionId, $userId, $role, $studentId, $sessionId, $loginSessionHash
    );
    if ($announcement) {
        $announcement['attachment_url'] = $announcement['has_attachment']
            ? getAppBaseUrl() . 'api/view_announcement_attachment.php?id=' . (int)$announcement['id']
            : null;
    }
    echo json_encode(['status' => 'success', 'announcement' => $announcement]);
} catch (Throwable $e) {
    error_log('[ANNOUNCEMENT_POPUP] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Unable to load the announcement.']);
}
