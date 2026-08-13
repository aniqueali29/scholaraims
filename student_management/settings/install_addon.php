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
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => "Access Denied: Administrative privileges required."]);
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = $institution['id'];

// 2. CSRF Check
$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || $csrf_token !== ($_SESSION['csrf_token'] ?? '')) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Security token invalid.']));
}

// 3. File Check
if (!isset($_FILES['addon_zip']) || $_FILES['addon_zip']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'No file uploaded or upload error.']));
}

$file = $_FILES['addon_zip'];
$temp_path = $file['tmp_name'];
$info = pathinfo($file['name']);

if (strtolower($info['extension'] ?? '') !== 'zip') {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Only .zip files are allowed.']));
}

if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Addon package exceeds maximum allowed size (10MB).']));
}

// 5. Secure Verification & Integrity Scan
$addons_dir = str_replace('/', DIRECTORY_SEPARATOR, realpath('../../student_management/addons'));
$extract_temp = $addons_dir . DIRECTORY_SEPARATOR . 'tmp_' . uniqid();
mkdir($extract_temp, 0777, true);

if (!class_exists('ZipArchive')) {
    rrmdir($extract_temp);
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Addon installation requires the PHP Zip extension.']));
}

$zip = new ZipArchive;
if ($zip->open($temp_path) !== TRUE) {
    rrmdir($extract_temp);
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Invalid or Corrupted Addon File.']));
}

if ($zip->numFiles > 200) {
    $zip->close();
    rrmdir($extract_temp);
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Security Error: Too many entries in addon package (max 200 files allowed).']));
}

$totalDecompressedBytes = 0;
$maxDecompressedBytes = 50 * 1024 * 1024; // 50MB

for ($i = 0; $i < $zip->numFiles; $i++) {
    $stat = $zip->statIndex($i);
    if ($stat && isset($stat['size'])) {
        $totalDecompressedBytes += $stat['size'];
        if ($totalDecompressedBytes > $maxDecompressedBytes) {
            $zip->close();
            rrmdir($extract_temp);
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Security Error: Addon package decompressed volume exceeds 50MB limit.']));
        }
    }

    $filename = $zip->getNameIndex($i);
    if (!isSafeAddonEntry($filename)) {
        $zip->close();
        rrmdir($extract_temp);
        http_response_code(400);
        die(json_encode(['success' => false, 'message' => 'Security Error: Unsafe addon archive entry.']));
    }
}
$zip->extractTo($extract_temp . DIRECTORY_SEPARATOR);
$zip->close();

// --- DIGITAL SIGNATURE VERIFICATION ---
$manifestPath = $extract_temp . DIRECTORY_SEPARATOR . 'scholaraims_addon.json';
if (!file_exists($manifestPath)) {
    rrmdir($extract_temp);
    http_response_code(400);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

$manifest = json_decode(file_get_contents($manifestPath), true);
$module_name = $manifest['module'] ?? '';
$inst_id = $manifest['institution_id'] ?? 0;
$provided_sig = $manifest['signature'] ?? '';

$addonSigningSecret = getenv('ADDON_SIGNING_SECRET') ?: ($_ENV['ADDON_SIGNING_SECRET'] ?? '');
if ($addonSigningSecret === '' || strlen($addonSigningSecret) < 32) {
    rrmdir($extract_temp);
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Addon signing secret is not configured.']));
}

// Verify Signature: HMAC-SHA256(module + institution_id, dedicated add-on signing secret)
$expected_sig = hash_hmac('sha256', $module_name . '|' . $inst_id, $addonSigningSecret);

if ($provided_sig !== $expected_sig) {
    rrmdir($extract_temp);
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

if ($inst_id !== 0 && (int)$inst_id !== (int)$institution_id) {
    rrmdir($extract_temp);
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.']));
}

$is_sms_pro = ($module_name === 'sms_pro');

// 6. Malware Sanitize & Finalize
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extract_temp), RecursiveIteratorIterator::LEAVES_ONLY);
foreach ($files as $name => $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (in_array($ext, ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'], true)) @unlink($filePath); // nosemgrep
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

function isSafeAddonEntry($filename) {
    if ($filename === '' || strpos($filename, "\0") !== false) return false;
    $normalized = str_replace('\\', '/', $filename);
    if ($normalized[0] === '/' || preg_match('/^[a-zA-Z]:\//', $normalized)) return false;
    $parts = array_filter(explode('/', $normalized), 'strlen');
    foreach ($parts as $part) {
        if ($part === '..' || $part === '.') return false;
    }
    $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
    return !in_array($ext, ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'], true);
}
?>
