<?php
ob_start();
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// Security Check: Only institution admins/staff can export
$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!class_exists('ZipArchive')) {
    ob_end_clean();
    exit('ZipArchive extension is not enabled on this server.');
}

if (!isset($_GET['id'])) {
    ob_end_clean();
    exit('Missing Application ID');
}
$submissionId = intval($_GET['id']);

// Fetch reference ID for filename
$refStmt = $conn->prepare("SELECT reference_id FROM reg_submissions WHERE id = ?");
$refStmt->bind_param("i", $submissionId);
$refStmt->execute();
$refResult = $refStmt->get_result();
if ($refResult->num_rows === 0) {
    ob_end_clean();
    exit('Application not found');
}
$refId = $refResult->fetch_assoc()['reference_id'];
$refStmt->close();

$filename = "Attachments_" . $refId . "_" . date('Y-m-d') . ".zip";
// Use a more reliable temp directory or project temp
$filepath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sa_zip_') . ".zip";

$zip = new ZipArchive();
if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    ob_end_clean();
    exit("Failed to create temporary ZIP storage.");
}

// Fetch files from submission data
// We'll be more inclusive here: join with form fields but if it fails, we still have payment proof
$stmt = $conn->prepare("SELECT s.reference_id, d.field_name, d.field_value 
                     FROM reg_submissions s 
                     JOIN reg_submission_data d ON s.id = d.submission_id 
                     JOIN academic_sessions sess ON s.session_id = sess.id
                     JOIN reg_form_fields f ON d.field_name = f.field_name
                     WHERE s.id = ? AND sess.institution_id = ? AND f.field_type = 'file'");
$stmt->bind_param("ii", $submissionId, $inst_id);
$stmt->execute();
$res = $stmt->get_result();

$uploadDirs = [
    "../../storage/registration_uploads/",
    "../../registration-portal/uploads/",
];
$filesAdded = 0;

function resolveRegistrationAttachmentPath($filename, array $uploadDirs) {
    $safeName = basename($filename);
    foreach ($uploadDirs as $dir) {
        $base = realpath($dir);
        $path = realpath($dir . $safeName);
        if ($base && $path && strpos($path, $base) === 0 && is_file($path)) {
            return $path;
        }
    }
    return null;
}

while ($row = $res->fetch_assoc()) {
    $fieldValue = $row['field_value'];
    if (empty($fieldValue)) continue;

    $sourcePath = resolveRegistrationAttachmentPath($fieldValue, $uploadDirs);
    if ($sourcePath) {
        if ($zip->addFile($sourcePath, $row['reference_id'] . "/" . $fieldValue)) {
            $filesAdded++;
        }
    }
}

// Include payment proofs
$proofStmt = $conn->prepare("SELECT s.reference_id, s.payment_proof 
                         FROM reg_submissions s 
                         JOIN academic_sessions sess ON s.session_id = sess.id
                         WHERE s.id = ? AND s.payment_proof IS NOT NULL AND s.payment_proof != '' AND sess.institution_id = ?");
$proofStmt->bind_param("ii", $submissionId, $inst_id);
$proofStmt->execute();
$proofRes = $proofStmt->get_result();

while ($row = $proofRes->fetch_assoc()) {
    $sourcePath = resolveRegistrationAttachmentPath($row['payment_proof'], $uploadDirs);
    if ($sourcePath) {
        if ($zip->addFile($sourcePath, $row['reference_id'] . "/" . $row['payment_proof'])) {
            $filesAdded++;
        }
    }
}

// Close the zip file
$zip->close();

$temp_dir = sys_get_temp_dir();

if ($filesAdded === 0) {
    if (file_exists($filepath) && strpos(realpath($filepath) ?: '', realpath($temp_dir)) === 0) {
        @unlink($filepath); // nosemgrep
    }
    ob_end_clean();
    echo "<script>alert('No attachments found for this application.'); window.close();</script>";
    exit;
}

if (file_exists($filepath)) {
    // Clear any potential previous output
    if (ob_get_length()) ob_clean();
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Transfer-Encoding: binary');
    header('Content-Length: ' . filesize($filepath));
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Expires: 0');
    
    readfile($filepath);
    if (strpos(realpath($filepath) ?: '', realpath($temp_dir)) === 0) {
        @unlink($filepath); // nosemgrep
    }
    ob_end_flush();
    exit;
} else {
    ob_end_clean();
    exit('Failed to generate ZIP file.');
}
?>
