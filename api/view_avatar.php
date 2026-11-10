<?php
/**
 * ScholarAIMS - User Profile Avatar Streamer API
 * Centralized Global API Endpoint
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/StaffService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access denied');

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$targetUserId = (int)($_GET['user_id'] ?? $_SESSION['user_id']);
$sessionUserId = (int)$_SESSION['user_id'];
$canViewOtherAvatars = checkPermission('staff_management') || checkPermission('communication_logs');

// Serve Avatar via Domain Service
StaffService::serveUserAvatar($conn, $institutionId, $targetUserId, $sessionUserId, $canViewOtherAvatars);
