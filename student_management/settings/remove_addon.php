<?php
define('SUPPRESS_ERROR_HANDLER', true);
ini_set('display_errors', 0);

header('Content-Type: application/json');
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// 1. Auth check
// ACCESS CONTROL: Authorized staff with 'module_management' permission.
if (!checkPermission('module_management')) {
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

// 2. CSRF Check
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || $csrf_token !== ($_SESSION['csrf_token'] ?? '')) {
    die(json_encode(['success' => false, 'message' => 'Invalid security token.']));
}

$addon = $_POST['addon'] ?? '';
if ($addon !== 'sms_pro') {
    die(json_encode(['success' => false, 'message' => 'Invalid addon specified.']));
}

// 3. Deletion Logic
$addon_path = realpath('../../student_management/addons/sms_pro');
if ($addon_path && is_dir($addon_path)) {
    // Delete folder recursively
    function rrmdir($dir) {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir. DIRECTORY_SEPARATOR .$object) && !is_link($dir. DIRECTORY_SEPARATOR .$object))
                        rrmdir($dir. DIRECTORY_SEPARATOR .$object);
                    else
                        unlink($dir. DIRECTORY_SEPARATOR .$object);
                }
            }
            rmdir($dir);
        }
    }
    rrmdir($addon_path);
}

// 4. DB Reset
if ($conn->query("UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = $institution_id")) {
    // Clear session cache
    if (isset($_SESSION['institution_cache'])) {
        unset($_SESSION['institution_cache']);
    }
    logAdminAction($conn, $institution_id, $_SESSION['email'], "ADDON_REMOVE", "Permanently removed Pro SMS Addon and reset institutional flags.");
}

echo json_encode(['success' => true, 'message' => 'Addon removed and flag reset successfully.']);
?>
