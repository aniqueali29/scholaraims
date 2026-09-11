<?php
/**
 * ScholarAIMS - License Activation & Required Controller
 * Refactored Enterprise Licensing Architecture
 */

$includes = [
    '../includes/security_headers.php', 
    '../includes/session_config.php', 
    '../includes/license_helper.php',
    '../includes/version.php'
];
foreach($includes as $inc) { if (file_exists($inc)) require_once($inc); }

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function license_page_host_without_port($host) {
    $host = strtolower(trim((string)$host));
    $parts = @parse_url(strpos($host, '://') === false ? 'http://' . $host : $host);
    return strtolower((string)($parts['host'] ?? $host));
}

function license_page_is_domain_conflict($message) {
    $message = strtolower((string)$message);
    return strpos($message, 'another installation') !== false
        || strpos($message, 'another domain') !== false
        || strpos($message, 'active elsewhere') !== false
        || strpos($message, 'migration_required') !== false;
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$error = $_GET['error'] ?? 'domain_mismatch';
$activation_error = '';

// Handle Manual Activation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Security Violation.");
    }
    
    $license_key = trim($_POST['license_key'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $activation_token = trim($_POST['activation_token'] ?? '');
    
    try {
        if (file_exists('../connection/db_config.php')) require_once('../connection/db_config.php');
        if (LicenseHelper::activate($license_key, $email, $activation_token)) {
            $_SESSION['license_v_session'] = true;
            header("Location: ../dashboard?activated=1");
            exit;
        }
    } catch (Exception $e) {
        $activation_error = $e->getMessage();
        $error = license_page_is_domain_conflict($activation_error) ? 'domain_mismatch' : 'invalid_license';
    }
}

// Enterprise Status & Error Meta Definitions
$error_meta_map = [
    'domain_mismatch' => [
        'title'       => 'License Already Active Elsewhere',
        'subtitle'    => 'This project is bound to another installation',
        'heading'     => 'License Already Active Elsewhere',
        'detail'      => 'Enter the same license key and registered email to transfer this license to the current host.',
        'icon'        => 'fa-triangle-exclamation',
        'theme'       => 'warning',
        'badge'       => 'Domain Lock'
    ],
    'invalid_license' => [
        'title'       => 'Invalid License Key',
        'subtitle'    => 'Enter a valid purchase code to activate',
        'heading'     => 'License Verification Failed',
        'detail'      => 'The license key provided is unrecognized, invalid, or has been revoked by the license authority. Please verify your purchase code and admin email.',
        'icon'        => 'fa-circle-xmark',
        'theme'       => 'danger',
        'badge'       => 'Unverified'
    ],
    'expired' => [
        'title'       => 'License Subscription Expired',
        'subtitle'    => 'Renewal or updated key required',
        'heading'     => 'Maintenance Period Concluded',
        'detail'      => 'Your ScholarAIMS subscription or support maintenance period has concluded. Please renew your license or enter a valid activation code to resume full access.',
        'icon'        => 'fa-clock-rotate-left',
        'theme'       => 'warning',
        'badge'       => 'Expired'
    ],
    'server_error' => [
        'title'       => 'Licensing Server Unavailable',
        'subtitle'    => 'Verify connection and re-synchronize',
        'heading'     => 'Authority Connection Timeout',
        'detail'      => 'Unable to reach the authoritative licensing verification endpoint. Please verify server internet connectivity or re-enter your license key to sync locally.',
        'icon'        => 'fa-server',
        'theme'       => 'secondary',
        'badge'       => 'Network Issue'
    ],
    'missing_license' => [
        'title'       => 'License Activation Required',
        'subtitle'    => 'New installation setup',
        'heading'     => 'Activate Your Installation',
        'detail'      => 'No active license registration was detected for this installation. Please enter your purchase code and registered admin email to activate ScholarAIMS.',
        'icon'        => 'fa-key',
        'theme'       => 'primary',
        'badge'       => 'Activation Required'
    ],
    'suspended' => [
        'title'       => 'License Suspended',
        'subtitle'    => 'Administrative account notice',
        'heading'     => 'Installation Suspended',
        'detail'      => 'This installation has been suspended by the central license authority. Please contact customer support for resolution.',
        'icon'        => 'fa-ban',
        'theme'       => 'danger',
        'badge'       => 'Suspended'
    ]
];

$local_license = class_exists('LicenseHelper') ? LicenseHelper::getLicenseData() : null;
$current_raw_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$current_host_compare = license_page_host_without_port($current_raw_host);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && is_array($local_license) && !empty($local_license['domain'])) {
    $cached_domain = (string)$local_license['domain'];
    if (license_page_host_without_port($cached_domain) !== $current_host_compare) {
        if ($error !== 'domain_mismatch' && !headers_sent()) {
            header('Location: license_failed.php?error=domain_mismatch&t=' . time(), true, 302);
            exit;
        }
        $error = 'domain_mismatch';
        $activation_error = 'This license is currently active on another host (' . $cached_domain . '). Enter the same license key and registered email to transfer it here.';
    }
}

$meta = $error_meta_map[$error] ?? $error_meta_map['domain_mismatch'];
$error_title    = $meta['title'];
$error_subtitle = $meta['subtitle'];
$status_heading = $meta['heading'];
$error_detail   = $meta['detail'];
$error_icon     = $meta['icon'];
$error_theme    = $meta['theme'];
$error_badge    = $meta['badge'];

if (!empty($activation_error)) {
    $error_detail = $activation_error;
    if ($error === 'domain_mismatch') {
        $status_heading = 'License Already Active Elsewhere';
        $error_theme = 'warning';
    } else {
        $status_heading = 'Activation Request Failed';
        $error_theme = 'danger';
    }
} elseif (isset($_SESSION['sync_error'])) {
    $error_detail = $_SESSION['sync_error'];
    unset($_SESSION['sync_error']);
}

// Brand Hierarchy Resolution
$product_name     = 'ScholarAIMS';
$product_logo     = 'assets/img/scholaraims_logo.png';
$institution_name = null;

if (file_exists('../connection/db_config.php')) {
    @require_once('../connection/db_config.php');
    if (isset($conn) && $conn instanceof mysqli) {
        if (file_exists('../includes/AuthService.php')) {
            require_once('../includes/AuthService.php');
            $inst = AuthService::getAuthBrandName($conn);
            if ($inst !== '' && strcasecmp($inst, 'ScholarAIMS') !== 0) {
                $institution_name = $inst;
            }
        }
    }
}

$current_host = htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost', ENT_QUOTES, 'UTF-8');
$app_version  = defined('SA_VERSION') ? SA_VERSION : '4.3.0';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/license/license_failed_layout.php');
