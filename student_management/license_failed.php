<?php
/**
 * ScholarAIMS - License Activation & Required Controller
 * Refactored Orchestrator Controller (Step 71)
 */

$includes = [
    '../includes/security_headers.php', 
    '../includes/session_config.php', 
    '../includes/license_helper.php'
];
foreach($includes as $inc) { if (file_exists($inc)) require_once($inc); }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$error = $_GET['error'] ?? 'invalid_license';
$activation_error = '';

// Handle Manual Activation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_license'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Security Violation.");
    }
    
    $license_key = trim($_POST['license_key'] ?? '');
    $email = trim($_POST['email'] ?? '');
    
    try {
        if (file_exists('../connection/db_config.php')) require_once('../connection/db_config.php');
        if (LicenseHelper::activate($license_key, $email)) {
            $_SESSION['license_v_session'] = true;
            header("Location: ../dashboard?activated=1");
            exit;
        }
    } catch (Exception $e) {
        $activation_error = $e->getMessage();
        $error = 'invalid_license';
    }
}

$error_map = [
    'invalid_license' => 'The license key provided is not registered or has been revoked.',
    'domain_mismatch' => 'This license is locked to another domain. Please contact support.',
    'expired' => 'Your subscription or support period has expired.',
    'server_error' => 'Unable to reach the license verification server.'
];

$error_detail = $error_map[$error] ?? 'Your license could not be verified at this time.';

if (!empty($activation_error)) {
    $error_detail = $activation_error;
} elseif (isset($_SESSION['sync_error'])) {
    $error_detail = $_SESSION['sync_error'];
    unset($_SESSION['sync_error']);
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/license/license_failed_layout.php');
