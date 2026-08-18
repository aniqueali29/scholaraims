<?php
/**
 * ScholarAIMS - Campus Announcement Attachment Streamer API
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/AnnouncementService.php');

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
