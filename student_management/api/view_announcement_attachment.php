<?php
/**
 * ScholarAIMS - Campus Announcement Attachment Streamer API
 * Refactored Orchestrator Controller (Step 109)
 */

require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/AnnouncementService.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$id = (int)($_GET['id'] ?? 0);
$role = strtolower($_SESSION['role'] ?? '');
$userId = (int)$_SESSION['user_id'];

// Serve Attachment via Domain Service
AnnouncementService::serveAnnouncementAttachment($conn, $institutionId, $id, $role, $userId);
