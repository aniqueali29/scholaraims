<?php
/**
 * ScholarAIMS - Secure Homework Assignment & Submission File Streaming API Controller
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/student_security_helpers.php');
require_once(__DIR__ . '/../includes/HomeworkService.php');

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

// Delegate File Authorization & Streaming to Service Layer
HomeworkService::serveHomeworkFile($conn, $institutionId, $kind, $id, $role, $userId, $studentId);
