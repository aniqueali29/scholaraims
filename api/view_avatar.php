<?php
/**
 * ScholarAIMS - User Profile Avatar Streamer API
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/StaffService.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$targetUserId = (int)($_GET['user_id'] ?? $_SESSION['user_id']);
$sessionUserId = (int)$_SESSION['user_id'];
$role = strtolower($_SESSION['role'] ?? '');

// Serve Avatar via Domain Service
StaffService::serveUserAvatar($conn, $institutionId, $targetUserId, $sessionUserId, $role);
