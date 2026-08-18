<?php
/**
 * ScholarAIMS - Attachment Download & Viewer Endpoint Controller
 * Refactored Orchestrator Controller (Step 76)
 */

require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/AttachmentService.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

// Security Check: Authenticated user institution approval
$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

if (!isset($_GET['file']) || empty(trim($_GET['file']))) {
    http_response_code(400);
    exit('Missing file parameter');
}

// Sanitize filename to prevent path traversal
$filename = basename($_GET['file']);
$filepath = AttachmentService::resolveFilePath($filename, '../../');

if (!$filepath || !is_file($filepath)) {
    http_response_code(404);
    exit('File not found');
}

// Ensure the file belongs to this institution
if (!AttachmentService::verifyAttachmentAccess($conn, $inst_id, $filename)) {
    http_response_code(403);
    exit('Unauthorized access to this file');
}

// Send secure MIME headers and stream output
AttachmentService::serveAttachment($filepath, $filename);
