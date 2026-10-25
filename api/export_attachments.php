<?php
/**
 * ScholarAIMS - Admissions Attachment Export API Controller
 * Centralized Global API Endpoint
 */
ob_start();
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/AdmissionsService.php');

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
       || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

function sendExportError($msg, $code = 400, $isAjax = false) {
    while (ob_get_level()) ob_end_clean();
    http_response_code($code);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $msg]);
        exit;
    }
    exit($msg);
}

// 1. Authentication, authorization, and institution gate
requireLogin(null, true, ['success' => false, 'message' => 'Please sign in with an admissions account.']);
if (($_SESSION['role'] ?? '') === 'student' || !checkPermission('registration_records')) {
    sendExportError('You do not have permission to export applicant attachments.', 403, $isAjax);
}
$institution = requireInstitutionApproval($conn);
$inst_id = (int)$institution['id'];

// 2. HTTP Method Gate
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendExportError('Attachment export requires POST.', 405, $isAjax);
}

// 3. CSRF Validation Gate
$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    sendExportError('Invalid security token.', 403, $isAjax);
}

// 4. Validate Input Parameter
if (!isset($_POST['id']) || empty($_POST['id'])) {
    sendExportError('Missing Application ID parameter.', 400, $isAjax);
}
$submissionId = intval($_POST['id']);

// 5. Delegate to AdmissionsService
$admissionsService = new AdmissionsService($conn, $inst_id);
$result = $admissionsService->exportAttachments($submissionId);

if (!$result['success']) {
    sendExportError($result['message'], $result['code'] ?? 400, $isAjax);
}

// 6. Stream ZIP Download Response
$filepath = $result['filepath'];
$filename = $result['filename'];
$tempDir = sys_get_temp_dir();

while (ob_get_level()) ob_end_clean();

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Transfer-Encoding: binary');
header('Content-Length: ' . filesize($filepath));
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Expires: 0');

readfile($filepath);
if (strpos(realpath($filepath) ?: '', realpath($tempDir)) === 0) {
    @unlink($filepath);
}
exit;
