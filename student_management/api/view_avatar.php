<?php
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$targetUserId = (int)($_GET['user_id'] ?? $_SESSION['user_id']);
$sessionUserId = (int)$_SESSION['user_id'];
$role = strtolower($_SESSION['role'] ?? '');

if ($targetUserId <= 0) {
    http_response_code(400);
    exit('Invalid avatar request');
}

if ($targetUserId !== $sessionUserId && !in_array($role, ['admin', 'owner', 'super_admin', 'institution_admin'], true)) {
    http_response_code(403);
    exit('Access denied');
}

$stmt = $conn->prepare('SELECT email FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
$stmt->bind_param('ii', $targetUserId, $institutionId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || empty($user['email'])) {
    http_response_code(404);
    exit('Avatar not found');
}

$avatarDir = realpath(__DIR__ . '/../../uploads/avatars');
if (!$avatarDir) {
    http_response_code(404);
    exit('Avatar not found');
}

$hash = md5($user['email']);
$target = null;
foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $ext) {
    $candidate = realpath($avatarDir . DIRECTORY_SEPARATOR . $hash . '.' . $ext);
    if ($candidate && strpos($candidate, $avatarDir . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
        $target = $candidate;
        break;
    }
}

if (!$target) {
    http_response_code(404);
    exit('Avatar not found');
}

$mime = 'application/octet-stream';
$finfo = finfo_open(FILEINFO_MIME_TYPE);
if ($finfo) {
    $detected = finfo_file($finfo, $target);
    finfo_close($finfo);
    if ($detected) $mime = $detected;
}

if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
    http_response_code(415);
    exit('Unsupported avatar type');
}

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="avatar.' . pathinfo($target, PATHINFO_EXTENSION) . '"');
header('Content-Length: ' . filesize($target));
header('Cache-Control: private, max-age=3600');
readfile($target);
exit;
