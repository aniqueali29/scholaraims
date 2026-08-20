<?php
/**
 * ScholarAIMS - Registration Portal Admit Card Document Controller
 * Refactored Orchestrator Controller (Step 68)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/version.php');
require_once('../includes/RegistrationPortalService.php');

// 1. Get Reference ID
$refId = isset($_GET['ref_id']) ? trim($_GET['ref_id']) : '';
if (empty($refId)) die("Reference ID required");

if ($refId !== 'PREVIEW' && !preg_match('/^[A-Z0-9\-]+$/i', $refId)) {
    die("Invalid Reference ID format");
}

if ($refId === 'PREVIEW' && (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') === 'student')) {
    die("Unauthorized access to preview mode");
}

// 2. Fetch Submission & Field Data via Service Layer
$regService = new RegistrationPortalService($conn);
$admitResult = $regService->getAdmitCardData($refId);

if (!$admitResult) die("Invalid Reference ID");

$data      = $admitResult['data'];
$fieldData = $admitResult['fieldData'];
$isRejected = (strtolower($data['status'] ?? '') === 'rejected');

$applicantName = 'Applicant';
foreach (['fullName','full_name','name','student_name'] as $nk) {
    if (!empty($fieldData[$nk])) {
        $applicantName = $fieldData[$nk];
        break;
    }
}

$instName     = !empty($data['institution_name']) ? $data['institution_name'] : 'ScholarAims Institute';
$instAddress  = !empty($data['address']) ? $data['address'] : '';
$instPhone    = !empty($data['phone']) ? $data['phone'] : '';
$sessionTitle = !empty($data['session_name']) ? $data['session_name'] : 'Active Session';
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
$portalDir = realpath(__DIR__) ?: '';
$portalHome = '/registration-portal/';
if ($docRoot !== '' && $portalDir !== '' && strpos($portalDir, $docRoot) === 0) {
    $portalHome = '/' . trim(str_replace('\\', '/', substr($portalDir, strlen($docRoot))), '/') . '/';
}
$appBase = preg_replace('#registration-portal/$#', '', $portalHome);
$pageTitle    = $isRejected ? ("Application Status | " . $instName) : ("Admit Card | " . $instName);

$logoSrc = '';
if (!empty($data['logo_path'])) {
    $localLogo = realpath(__DIR__ . '/../' . ltrim($data['logo_path'], '/'));
    if ($localLogo && file_exists($localLogo)) {
        $ext = strtolower(pathinfo($localLogo, PATHINFO_EXTENSION));
        $mime = ($ext === 'svg') ? 'image/svg+xml' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
        $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($localLogo));
    }
}

if ($isRejected) {
    http_response_code(403);
}

// 3. Render Presentation Layout Shell
require_once(__DIR__ . '/views/print_admit_card_layout.php');
