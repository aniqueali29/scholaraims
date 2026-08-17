<?php
require_once('../includes/session_config.php');
include('../connection/db_config.php');

$stmt = $conn->prepare("SELECT * FROM users WHERE id = 1 LIMIT 1");
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($user) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['institution_id'] = $user['institution_id'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['logged_in'] = true;
    
    // Generate CSRF token if missing
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    
    echo "SESSION_INITIALIZED: User " . htmlspecialchars($user['name']) . " (Role: " . htmlspecialchars($user['role']) . ", Inst: " . htmlspecialchars($user['institution_id']) . ")";
} else {
    echo "USER_NOT_FOUND";
}