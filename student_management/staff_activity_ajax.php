<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/StaffActivityService.php';
require_once __DIR__ . '/../includes/StaffWorkspaceService.php';
require_once __DIR__ . '/../includes/StaffTransfer.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null, true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET','POST'], true) || empty($_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    http_response_code(403);
    exit;
}
$institution = requireInstitutionApproval($conn);
try {
    $workspace = new StaffWorkspaceService($conn, (int)$institution['id']);
    if ($method === 'POST') {
        $limit = new DatabaseRateLimiter($conn);
        $actor = $institution['id'] . ':' . $_SESSION['user_id'];
        if (!$limit->check($actor, 'staff_workspace', 90, 60)['allowed']) {
            http_response_code(429);
            exit;
        }
        $payload = json_decode(file_get_contents('php://input', false, null, 0, 131072), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) throw new InvalidArgumentException();
        if (isset($payload['event']) && is_string($payload['event'])) {
            StaffTransfer::browser($conn, $payload['event'], is_string($payload['preview'] ?? null) ? $payload['preview'] : '');
        } elseif (!$workspace->save($payload)) {
            http_response_code(409);
            echo json_encode($workspace->preferences(), JSON_THROW_ON_ERROR);
            exit;
        }
        echo '{"success":true}';
    } else {
        $feed = StaffActivityService::feed($conn, $institution);
        $feed['preferences'] = $workspace->preferences();
        $feed['tasks'] = array_merge($feed['tasks'], $workspace->transfers());
        echo json_encode($feed, JSON_INVALID_UTF8_SUBSTITUTE);
    }
} catch (InvalidArgumentException|JsonException $e) {
    http_response_code(422);
} catch (DomainException $e) {
    http_response_code(403);
} catch (Throwable $e) {
    error_log('Staff activity could not load: ' . get_class($e));
    http_response_code(500);
}
