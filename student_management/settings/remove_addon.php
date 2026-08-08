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
    function rrmdir_clean($dir) {
        if (is_dir($dir)) {
            $real_dir = realpath($dir);
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    $target = $dir . DIRECTORY_SEPARATOR . $object;
                    if (is_dir($target) && !is_link($target)) {
                        rrmdir_clean($target);
                    } else {
                        $real_target = realpath($target);
                        if ($real_dir && $real_target && strpos($real_target, $real_dir) === 0 && file_exists($real_target)) {
                            @unlink($real_target); // nosemgrep
                        }
                    }
                }
            }
            @rmdir($dir);
        }
    }
    rrmdir_clean($addon_path);
}

// 4. DB Reset
$stmt_r = $conn->prepare("UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = ?");
$stmt_r->bind_param("i", $institution_id);
if ($stmt_r->execute()) {
    // Clear session cache
    if (isset($_SESSION['institution_cache'])) {
        unset($_SESSION['institution_cache']);
    }
    logAdminAction($conn, $institution_id, $_SESSION['email'], "ADDON_REMOVE", "Permanently removed Pro SMS Addon and reset institutional flags.");
}
$stmt_r->close();

echo json_encode(['success' => true, 'message' => 'Addon removed and flag reset successfully.']);
?>
