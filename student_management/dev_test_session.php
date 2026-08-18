<?php
/**
 * ScholarAIMS - Development & Automated Test Session Initializer
 * Refactored Orchestrator delegating to StaffService (Step 131)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/StaffService.php');

$user = StaffService::getUserById($conn, 1);

if ($user) {
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['institution_id'] = (int)$user['institution_id'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['logged_in'] = true;
    
    // Generate CSRF token if missing
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    
    echo "SESSION_INITIALIZED: User " . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . " (Role: " . htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') . ", Inst: " . (int)$user['institution_id'] . ")";
} else {
    echo "USER_NOT_FOUND";
}