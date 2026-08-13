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
$kind = $_GET['kind'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$role = strtolower($_SESSION['role'] ?? '');
$userId = (int)($_SESSION['user_id'] ?? 0);
$studentId = 0;
if ($role === 'student') {
    $studentId = (int)getStudentIdForSession($conn);
}

if (!in_array($kind, ['assignment', 'submission'], true) || $id <= 0) {
    http_response_code(400);
    exit('Invalid file request');
}

$filePath = '';

if ($kind === 'assignment') {
    if ($role === 'student') {
        $stmt = $conn->prepare("
            SELECT h.file_path, h.created_by, h.technology_id
            FROM homework h
            JOIN students s ON s.id = ? AND s.institution_id = h.institution_id
            WHERE h.id = ?
              AND h.institution_id = ?
              AND h.class_name = s.class_name
              AND (h.section = s.section OR h.section = '0' OR h.section = '' OR h.section IS NULL)
              AND h.session_id = s.session_id
              AND (h.department_id = s.department_id OR h.department_id IS NULL OR h.department_id = 0)
              AND (h.technology_id = s.technology_id OR h.technology_id IS NULL OR h.technology_id = 0)
        ");
        $stmt->bind_param('iii', $studentId, $id, $institutionId);
    } else {
        if (!checkPermission('homework')) {
            http_response_code(403);
            exit('Access denied');
        }
        $stmt = $conn->prepare("SELECT file_path, created_by, technology_id FROM homework WHERE id = ? AND institution_id = ?");
        $stmt->bind_param('ii', $id, $institutionId);
    }
} else {
    if ($role === 'student') {
        $stmt = $conn->prepare("
            SELECT hs.file_path, h.created_by, h.technology_id
            FROM homework_submissions hs
            JOIN homework h ON h.id = hs.homework_id
            WHERE hs.id = ? AND hs.student_id = ? AND h.institution_id = ?
        ");
        $stmt->bind_param('iii', $id, $studentId, $institutionId);
    } else {
        if (!checkPermission('homework')) {
            http_response_code(403);
            exit('Access denied');
        }
        $stmt = $conn->prepare("
            SELECT hs.file_path, h.created_by, h.technology_id
            FROM homework_submissions hs
            JOIN homework h ON h.id = hs.homework_id
            WHERE hs.id = ? AND h.institution_id = ?
        ");
        $stmt->bind_param('ii', $id, $institutionId);
    }
}

$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$filePath = $row['file_path'] ?? '';
if (!$filePath) {
    http_response_code(404);
    exit('File not found');
}

if ($role !== 'student') {
    $adminRoles = ['admin', 'owner', 'super_admin'];
    $restrictedRoles = ['teacher', 'staff', 'hod', 'coordinator'];
    $createdBy = (int)($row['created_by'] ?? 0);
    $fileTechId = (int)($row['technology_id'] ?? 0);
    $userTechId = (int)($_SESSION['technology_id'] ?? 0);

    if (!in_array($role, $adminRoles, true) && $createdBy !== $userId) {
        http_response_code(403);
        exit('Access denied');
    }

    if (in_array($role, $restrictedRoles, true) && $userTechId > 0 && $fileTechId !== $userTechId) {
        http_response_code(403);
        exit('Access denied');
    }
}

$baseDir = realpath(__DIR__ . '/../../uploads');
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
