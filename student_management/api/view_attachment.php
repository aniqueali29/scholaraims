<?php
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Access denied');
}

// Security Check: Only authenticated users in this institution can view attachments
$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

if (!isset($_GET['file']) || empty(trim($_GET['file']))) {
    http_response_code(400);
    exit('Missing file parameter');
}

// Sanitize filename to prevent path traversal
$filename = basename($_GET['file']);
$uploadDirReg = "../../registration-portal/uploads/";
$uploadDirPrivateReg = "../../storage/registration_uploads/";
$uploadDirStaff = "../../uploads/";
$filepath = "";

if (file_exists($uploadDirPrivateReg . $filename)) {
    $filepath = $uploadDirPrivateReg . $filename;
} elseif (file_exists($uploadDirStaff . $filename)) {
    $filepath = $uploadDirStaff . $filename;
} elseif (file_exists($uploadDirReg . $filename)) {
    $filepath = $uploadDirReg . $filename;
}

if (!$filepath || !is_file($filepath)) {
    http_response_code(404);
    exit('File not found');
}

// 2c. Whitelist for common system files (Placeholders)
$whitelist = ['default_staff.png', 'placeholder.png', 'student_default.png'];
$isWhitelisted = in_array($filename, $whitelist, true);

if (!$isWhitelisted) {
    // Ensure the file belongs to this institution
    // We check registration data, student records, AND staff records
    $stmt = $conn->prepare("
        SELECT 1 FROM (
            SELECT s.id 
            FROM reg_submissions s 
            JOIN academic_sessions sess ON s.session_id = sess.id 
            LEFT JOIN reg_submission_data d ON s.id = d.submission_id AND d.field_value = ?
            WHERE sess.institution_id = ? 
            AND (d.field_value IS NOT NULL OR s.payment_proof = ?)
        UNION
            SELECT id 
            FROM students 
            WHERE institution_id = ? AND student_image = ?
        UNION
            SELECT id
            FROM users
            WHERE institution_id = ? AND profile_photo = ?
        ) as auth_check LIMIT 1
    ");
    $stmt->bind_param("sisisis", $filename, $inst_id, $filename, $inst_id, $filename, $inst_id, $filename);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        http_response_code(403);
        exit('Unauthorized access to this file');
    }

    $stmt->close();
}

// Determine MIME type securely
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $filepath);
finfo_close($finfo);

// Fallback for common extensions if finfo fails
if (!$mimeType || $mimeType === 'application/octet-stream') {
    $ext = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
    $mime_map = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp'=> 'image/webp',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    ];
    if (isset($mime_map[$ext])) {
        $mimeType = $mime_map[$ext];
    }
}

// Serve images inline; force download for all other types to reduce XSS/plugin risk
$inlineTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$disposition = in_array($mimeType, $inlineTypes, true) ? 'inline' : 'attachment';
$safeFilename = preg_replace('/[^\w.\-]/', '_', $filename);

header("Content-Type: " . $mimeType);
header("X-Content-Type-Options: nosniff");
header("Content-Disposition: " . $disposition . "; filename=\"" . $safeFilename . "\"");
header("Content-Length: " . filesize($filepath));
header("Cache-Control: private, max-age=86400, immutable");

readfile($filepath);
exit;
