<?php
/**
 * ScholarAIMS - Registration Portal Admit Card Document Controller
 * Refactored Orchestrator Controller (Step 68)
 */

require_once('../connection/db_config.php');
require_once('../includes/session_config.php');
require_once('../includes/version.php');
require_once('../includes/registration_context.php');
require_once('../includes/RegistrationPortalService.php');
require_once('../includes/AdmitCardService.php');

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
$institution = resolveRegistrationInstitution($conn);
if (!$institution) die("Registration portal not found");
$regService = new RegistrationPortalService($conn);
$admitResult = $regService->getAdmitCardData($refId, (int)$institution['id']);

if (!$admitResult) die("Invalid Reference ID");

$data      = $admitResult['data'];
$fieldData = $admitResult['fieldData'];
$isRejected = (strtolower($data['status'] ?? '') === 'rejected');

// Extract Candidate Fields
$applicantName = 'Muhammad Ali (Sample Applicant)';
foreach (['fullName','full_name','name','student_name'] as $nk) {
    if (!empty($fieldData[$nk])) {
        $applicantName = $fieldData[$nk];
        break;
    }
}

$applicantFather = 'Tariq Mahmood';
foreach (['fatherName','father_name','guardian_name','father'] as $fk) {
    if (!empty($fieldData[$fk])) {
        $applicantFather = $fieldData[$fk];
        break;
    }
}

$applicantCourse = 'Computer Science';
foreach (['course','program','technology','dept_name','applied_course'] as $ck) {
    if (!empty($fieldData[$ck])) {
        $applicantCourse = $fieldData[$ck];
        break;
    }
}

$applicantPhone = '+92 300 9876543';
foreach (['phone','contact','mobile','phone_number','emergency_contact'] as $pk) {
    if (!empty($fieldData[$pk])) {
        $applicantPhone = $fieldData[$pk];
        break;
    }
}

$applicantPhoto = '';
foreach (['photo','profile_photo','student_photo','avatar'] as $phk) {
    if (!empty($fieldData[$phk]) && $fieldData[$phk] !== 'N/A') {
        $localPhoto = realpath(__DIR__ . '/../' . ltrim($fieldData[$phk], '/'));
        if ($localPhoto && file_exists($localPhoto)) {
            $ext = strtolower(pathinfo($localPhoto, PATHINFO_EXTENSION));
            $mime = ($ext === 'svg') ? 'image/svg+xml' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
            $applicantPhoto = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($localPhoto));
        }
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

// 3. Fetch Admit Card Designer Configuration
$inst_id = (int)($data['institution_id'] ?? 1);
$admitConfigData = AdmitCardService::getAdmitCardBuilderData($conn, $inst_id, $data);
$config = $admitConfigData['config'];

// Select standard logo vs small / compact logo
$logoPathToUse = $data['logo_path'] ?? '';
if (($config['logo_style'] ?? 'normal') === 'small' && !empty($data['logo_small_path'])) {
    $logoPathToUse = $data['logo_small_path'];
}

$logoSrc = '';
if (!empty($logoPathToUse)) {
    $localLogo = realpath(__DIR__ . '/../' . ltrim($logoPathToUse, '/'));
    if ($localLogo && file_exists($localLogo)) {
        $ext = strtolower(pathinfo($localLogo, PATHINFO_EXTENSION));
        $mime = ($ext === 'svg') ? 'image/svg+xml' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
        $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($localLogo));
    }
}

// 4. Generate Live Verification QR Code
require_once('../includes/phpqrcode.php');
if (!function_exists('admitCardQrBase64')) {
    function admitCardQrBase64(string $data): string {
        if (empty($data)) return '';
        ob_start();
        QRcode::png($data, null, QR_ECLEVEL_L, 4, 1);
        $imageData = ob_get_clean();
        if (!$imageData) return '';
        return 'data:image/png;base64,' . base64_encode($imageData);
    }
}
$verifyUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $portalHome . 'track/' . urlencode($refId);
$qrCodeBase64 = admitCardQrBase64($verifyUrl);

if ($isRejected) {
    http_response_code(403);
}

// 5. Render Presentation Layout Shell
require_once(__DIR__ . '/views/print_admit_card_layout.php');
