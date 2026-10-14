<?php
/**
 * ScholarAIMS - Attachment Download & Viewer Endpoint Controller
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/AttachmentService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access denied');

// Security Check: Authenticated user institution approval
$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

if (!isset($_GET['file']) || empty(trim($_GET['file']))) {
    http_response_code(400);
    exit('Missing file parameter');
}

// Sanitize filename to prevent path traversal
$filename = basename($_GET['file']);
$filepath = AttachmentService::resolveFilePath($filename, __DIR__ . '/../');

if (!$filepath || !is_file($filepath)) {
    http_response_code(404);
    exit('File not found');
}

// Ensure the file belongs to this institution
$userId = (int)$_SESSION['user_id'];
$role = (string)($_SESSION['role'] ?? '');
if (!AttachmentService::verifyAttachmentAccess($conn, $inst_id, $filename, $userId, $role)) {
    http_response_code(403);
    exit('Unauthorized access to this file');
}

// Canonical clean URL redirect if accessed directly via script filename in browser navigation
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
if (strpos($reqUri, 'view_attachment.php') !== false) {
    $cleanUrl = getAppBaseUrl() . 'attachment/' . rawurlencode($filename);
    header("Location: " . $cleanUrl, true, 302);
    exit;
}

// Send secure MIME headers and stream output
AttachmentService::serveAttachment($filepath, $filename);
