<?php
/**
 * ScholarAIMS - User Profile Avatar Streamer API
 * Refactored Orchestrator Controller (Step 111)
 */

require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/StaffService.php');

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
