<?php
/**
 * ScholarAIMS - License Intelligence & Subscription Studio
 * Refactored Orchestrator Controller (Step 72)
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/license_helper.php');
require_once(__DIR__ . '/../includes/app_context.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// Access Control
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['institution_admin', 'super_admin'], true)) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied']));
    }
    http_response_code(403);
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only Superadmins can view and manage system licenses.</p>
          </div>";
    exit;
}

$license = LicenseHelper::getLicenseData();
$license_key = $license['license_key'] ?? $license['purchase_code'] ?? '';
$email = $license['email'] ?? $license['envato_username'] ?? '';

// Handle AJAX License Synchronization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_license') {
    header('Content-Type: application/json');

    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Invalid or expired security token']));
    }

    if (!$license) {
        http_response_code(500);
        exit(json_encode(['success' => false, 'message' => 'No local license data found']));
    }
    
    $success = LicenseHelper::remoteVerify($license_key, $email);

    echo json_encode([
        'success' => $success,
        'message' => $success ? 'License details synchronized successfully.' : ($_SESSION['sync_error'] ?? 'Synchronization failed. Please check your connection.'),
    ]);
    exit;
}

function mask_license_key($code) {
    if (!$code) return "N/A";
    $parts = explode('-', $code);
    if (count($parts) < 2) return substr($code, 0, 8) . '....';
    return "XXXX-XXXX-XXXX-" . end($parts);
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/license/license_status_layout.php');
