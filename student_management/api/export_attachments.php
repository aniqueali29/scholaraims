<?php
ob_start();
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
       || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

function sendExportError($msg, $code = 400, $isAjax = false) {
    ob_end_clean();
    http_response_code($code);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $msg]);
        exit;
    }
    exit($msg);
}

// Security Check: Only institution admins/staff can export
$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendExportError('Attachment export requires POST.', 405, $isAjax);
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    sendExportError('Invalid security token.', 403, $isAjax);
}

if (!class_exists('ZipArchive')) {
    sendExportError('ZipArchive extension is not enabled on this server.', 500, $isAjax);
}

if (!isset($_POST['id']) || empty($_POST['id'])) {
    sendExportError('Missing Application ID parameter.', 400, $isAjax);
}
$submissionId = intval($_POST['id']);

// Fetch submission details and verify ownership
$refStmt = $conn->prepare("
    SELECT s.id, s.reference_id, s.payment_proof, sess.institution_id 
    FROM reg_submissions s 
    JOIN academic_sessions sess ON s.session_id = sess.id 
    WHERE s.id = ? AND sess.institution_id = ?
");
if (!$refStmt) {
    sendExportError('Database query preparation failed.', 500, $isAjax);
}

$refStmt->bind_param("ii", $submissionId, $inst_id);
$refStmt->execute();
$refResult = $refStmt->get_result();

if ($refResult->num_rows === 0) {
    sendExportError('Application record not found or access denied.', 404, $isAjax);
}
$subData = $refResult->fetch_assoc();
$refId = $subData['reference_id'] ?: ('SUB_' . $submissionId);
$refStmt->close();

$filename = "Attachments_" . preg_replace('/[^\w.-]/', '_', $refId) . "_" . date('Y-m-d') . ".zip";
$filepath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sa_zip_') . ".zip";

$zip = new ZipArchive();
if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    sendExportError('Failed to create temporary ZIP storage on server.', 500, $isAjax);
}

$uploadDirs = [
    __DIR__ . "/../../registration-portal/uploads/",
    __DIR__ . "/../../storage/registration_uploads/",
    __DIR__ . "/../../uploads/",
    __DIR__ . "/../../uploads/submissions/",
    __DIR__ . "/../../uploads/students/",
];

function resolveRegistrationAttachmentPath($filename, array $uploadDirs) {
    if (empty($filename) || !is_string($filename)) return null;
    $safeName = basename(trim($filename));
    if (empty($safeName) || in_array($safeName, ['.', '..', 'placeholder.png', 'student_default.png', 'default_staff.png'])) {
        return null;
    }
    foreach ($uploadDirs as $dir) {
        $fullPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($fullPath)) {
            $realBase = realpath($dir);
            $realPath = realpath($fullPath);
            if ($realBase && $realPath && strpos($realPath, $realBase) === 0) {
                return $realPath;
            }
        }
    }
    return null;
}

$filesAdded = 0;
$addedFileNames = [];

// 1. Fetch all submission custom and standard field values
$stmt = $conn->prepare("
    SELECT d.field_name, d.field_value 
    FROM reg_submission_data d 
    WHERE d.submission_id = ?
");
if ($stmt) {
    $stmt->bind_param("i", $submissionId);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $fieldValue = $row['field_value'];
        if (empty($fieldValue)) continue;

        $sourcePath = resolveRegistrationAttachmentPath($fieldValue, $uploadDirs);
        if ($sourcePath) {
            $entryName = basename($sourcePath);
            if (!isset($addedFileNames[$entryName])) {
                $zip->addFile($sourcePath, $refId . "/" . $entryName);
                $addedFileNames[$entryName] = true;
                $filesAdded++;
            }
        }
    }
    $stmt->close();
}

// 2. Include payment proof if present
if (!empty($subData['payment_proof'])) {
    $sourcePath = resolveRegistrationAttachmentPath($subData['payment_proof'], $uploadDirs);
    if ($sourcePath) {
        $entryName = basename($sourcePath);
        if (!isset($addedFileNames[$entryName])) {
            $zip->addFile($sourcePath, $refId . "/payment_proof_" . $entryName);
            $addedFileNames[$entryName] = true;
            $filesAdded++;
        }
    }
}

// Close the zip file
$zip->close();
$temp_dir = sys_get_temp_dir();

if ($filesAdded === 0) {
    if (file_exists($filepath) && strpos(realpath($filepath) ?: '', realpath($temp_dir)) === 0) {
        @unlink($filepath);
    }
    ob_end_clean();

    sendExportError("No uploaded attachments found for application {$refId}.", 404, $isAjax);
}

if (file_exists($filepath)) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Transfer-Encoding: binary');
    header('Content-Length: ' . filesize($filepath));
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Expires: 0');
    
    readfile($filepath);
    if (strpos(realpath($filepath) ?: '', realpath($temp_dir)) === 0) {
        @unlink($filepath);
    }
    exit;
} else {
    sendExportError('Failed to locate generated ZIP file.', 500, $isAjax);
}
