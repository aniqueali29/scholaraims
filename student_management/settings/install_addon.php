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
    die(json_encode(['success' => false, 'message' => 'Security token invalid.']));
}

// 3. File Check
if (!isset($_FILES['addon_zip']) || $_FILES['addon_zip']['error'] !== UPLOAD_ERR_OK) {
    die(json_encode(['success' => false, 'message' => 'No file uploaded or upload error.']));
}

$file = $_FILES['addon_zip'];
$temp_path = $file['tmp_name'];
$info = pathinfo($file['name']);

if (strtolower($info['extension'] ?? '') !== 'zip') {
    die(json_encode(['success' => false, 'message' => 'Only .zip files are allowed.']));
}

// 5. Secure Verification & Integrity Scan
$addons_dir = str_replace('/', DIRECTORY_SEPARATOR, realpath('../../student_management/addons'));
$extract_temp = $addons_dir . DIRECTORY_SEPARATOR . 'tmp_' . uniqid();
mkdir($extract_temp, 0777, true);

// PowerShell Extraction Fallback
$success = false;
if (class_exists('ZipArchive')) {
    $zip = new ZipArchive;
    if ($zip->open($temp_path) === TRUE) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            if (strpos($filename, '..') !== false) {
                $zip->close();
                die(json_encode(['success' => false, 'message' => 'Security Error: Path Traversal Attempt.']));
            }
        }
        $zip->extractTo($extract_temp . DIRECTORY_SEPARATOR);
        $zip->close();
        $success = true;
    }
}

if (!$success) {
    // FALLBACK 1: Use Windows native 'tar' (Win10+)
    // $temp_path = $_FILES['addon_zip']['tmp_name'] (server-assigned temp path, not user input)
    // $extract_temp = server-controlled path built with realpath() + uniqid()
    // Both are wrapped with escapeshellarg() before use -- nosemgrep: php.lang.security.tainted-command-injection, php.lang.security.exec-use
    $safe_temp = escapeshellarg($temp_path);
    $safe_extract = escapeshellarg($extract_temp);
    $cmd = "tar -xf $safe_temp -C $safe_extract 2>&1";
    exec($cmd, $output, $return_var); // nosemgrep
    
    if ($return_var === 0) {
        $success = true;
    } else {
        // FALLBACK 2: PowerShell
        // Paths are server-controlled and sanitized with escapeshellarg() -- nosemgrep: php.lang.security.tainted-command-injection, php.lang.security.exec-use
        $ps_temp = escapeshellarg(str_replace(DIRECTORY_SEPARATOR, '/', $temp_path));
        $ps_dest = escapeshellarg(str_replace(DIRECTORY_SEPARATOR, '/', $extract_temp));
        $cmd = "powershell -Command \"Expand-Archive -Path $ps_temp -DestinationPath $ps_dest -Force\" 2>&1";
        exec($cmd, $output, $return_var); // nosemgrep
        
        if ($return_var === 0) {
            $success = true;
        } else {
            $error_log = implode("\n", $output);
        }
    }
}

if (!$success) {
    rrmdir($extract_temp);
    die(json_encode(['success' => false, 'message' => 'Invalid or Corrupted Addon File.']));
}

// --- DIGITAL SIGNATURE VERIFICATION ---
$manifestPath = $extract_temp . DIRECTORY_SEPARATOR . 'scholaraims_addon.json';
if (!file_exists($manifestPath)) {
    rrmdir($extract_temp);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

$manifest = json_decode(file_get_contents($manifestPath), true);
$module_name = $manifest['module'] ?? '';
$inst_id = $manifest['institution_id'] ?? 0;
$provided_sig = $manifest['signature'] ?? '';

// Verify Signature: HMAC-SHA256(module + institution_id, APP_ENCRYPTION_KEY)
$expected_sig = hash_hmac('sha256', $module_name . '|' . $inst_id, APP_ENCRYPTION_KEY);

if ($provided_sig !== $expected_sig) {
    rrmdir($extract_temp);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

if ($inst_id !== 0 && (int)$inst_id !== (int)$institution_id) {
    rrmdir($extract_temp);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

$is_sms_pro = ($module_name === 'sms_pro');

// 6. Malware Sanitize & Finalize
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extract_temp), RecursiveIteratorIterator::LEAVES_ONLY);
foreach ($files as $name => $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (in_array($ext, ['exe', 'bat', 'cmd', 'sh', 'vbs', 'com'])) @unlink($filePath); // nosemgrep
    }
}

recursive_copy($extract_temp, $addons_dir . DIRECTORY_SEPARATOR);
rrmdir($extract_temp);

// 7. Database Activation
if ($is_sms_pro) {
        if ($conn->query("UPDATE institutions SET has_pro_sms_addon = 1 WHERE id = $institution_id")) {
            // Clear session cache
            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }
            logAdminAction($conn, $institution_id, $_SESSION['email'], "ADDON_INSTALL", "Installed and activated Pro SMS Addon (Official Signature Verified)");
        }
    echo json_encode(['success' => true, 'message' => 'Addon Verified & Activated! (Official Digital Signature confirmed)']);
} else {
    echo json_encode(['success' => true, 'message' => 'Addon structure verified and extracted.']);
}
// Helper functions for secure file management
function recursive_copy($source, $dest) {
    if (is_dir($source)) {
        if (!is_dir($dest)) mkdir($dest, 0777, true);
        $dir = opendir($source);
        while (($file = readdir($dir)) !== false) {
            if ($file != '.' && $file != '..') {
                recursive_copy($source . DIRECTORY_SEPARATOR . $file, $dest . DIRECTORY_SEPARATOR . $file);
            }
        }
        closedir($dir);
    } else {
        copy($source, $dest);
    }
}

function rrmdir($dir) {
    if (is_dir($dir)) {
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object != "." && $object != "..") {
                if (is_dir($dir. DIRECTORY_SEPARATOR .$object) && !is_link($dir. DIRECTORY_SEPARATOR .$object))
                    rrmdir($dir. DIRECTORY_SEPARATOR .$object);
                else
                    unlink($dir. DIRECTORY_SEPARATOR .$object); // nosemgrep
            }
        }
        rmdir($dir);
    }
}
?>
