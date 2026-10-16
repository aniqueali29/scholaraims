<?php

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/UserImpersonationService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCSRFToken()) {
    http_response_code(403);
    exit('Invalid security request.');
}

$service = new UserImpersonationService($conn);
$action = strtolower(trim((string)($_POST['action'] ?? '')));
$result = $action === 'stop'
    ? $service->stop()
    : $service->start((int)($_POST['user_id'] ?? 0), (int)($_POST['student_id'] ?? 0));

if (empty($result['success'])) {
    http_response_code((int)($result['code'] ?? 400));
    $_SESSION['error_message'] = (string)($result['message'] ?? 'Unable to open the selected account.');
    header('Location: ' . getAppBaseUrl() . 'dashboard');
    exit;
}

$_SESSION['success_message'] = (string)$result['message'];
header('Location: ' . getAppBaseUrl() . (string)$result['redirect']);
exit;
