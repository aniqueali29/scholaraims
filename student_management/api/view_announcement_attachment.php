<?php
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/student_security_helpers.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$id = (int)($_GET['id'] ?? 0);
$role = strtolower($_SESSION['role'] ?? '');

if ($id <= 0) {
    http_response_code(400);
    exit('Invalid attachment request');
}

if ($role === 'student') {
    $studentId = (int)getStudentIdForSession($conn);
    if (!$studentId) {
        http_response_code(403);
        exit('Access denied');
    }

    $studentStmt = $conn->prepare('SELECT class_name FROM students WHERE id = ? AND institution_id = ?');
    $studentStmt->bind_param('ii', $studentId, $institutionId);
    $studentStmt->execute();
    $student = $studentStmt->get_result()->fetch_assoc();
    $studentStmt->close();

    if (!$student) {
        http_response_code(403);
        exit('Access denied');
    }

    $stmt = $conn->prepare("
        SELECT attachment_path
        FROM announcements
        WHERE id = ?
          AND institution_id = ?
          AND (audience = 'all' OR audience = 'students')
          AND (target_class = 'all' OR target_class = ?)
    ");
    $stmt->bind_param('iis', $id, $institutionId, $student['class_name']);
} else {
    if (!checkPermission('announcements')) {
        http_response_code(403);
        exit('Access denied');
    }

    $stmt = $conn->prepare('SELECT attachment_path FROM announcements WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $id, $institutionId);
}

$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$filePath = $row['attachment_path'] ?? '';
if (!$filePath) {
    http_response_code(404);
    exit('File not found');
}

$baseDir = realpath(__DIR__ . '/../../uploads/announcements');
$target = realpath(__DIR__ . '/../../' . ltrim($filePath, '/\\'));
if (!$baseDir || !$target || strpos($target, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($target)) {
    http_response_code(404);
    exit('File not found');
}

$mime = 'application/octet-stream';
$finfo = finfo_open(FILEINFO_MIME_TYPE);
if ($finfo) {
    $detected = finfo_file($finfo, $target);
    finfo_close($finfo);
    if ($detected) $mime = $detected;
}

$inlineTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
$disposition = in_array($mime, $inlineTypes, true) ? 'inline' : 'attachment';
$safeName = preg_replace('/[^\w.\-]/', '_', basename($target));

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($target));
header('Cache-Control: private, max-age=3600');
readfile($target);
exit;
