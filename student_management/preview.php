<?php
/**
 * ScholarAIMS - Unified Document & Data Preview Orchestrator Controller
 * Supports interactive preview of PDF sheets and CSV data tables before printing or downloading.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PreviewService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

// 1. Require Authenticated Login
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized: Please log in.']);
        exit;
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// 2. Require Active & Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
if (!$institution) {
    exit;
}
$institution_id = (int)$institution['id'];
$institution_name = $institution['institution_name'] ?? 'ScholarAIMS';
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
$institution_logo = '';
foreach (['logo_small_path', 'logo_path'] as $logoKey) {
    $logoPath = trim((string)($institution[$logoKey] ?? ''));
    if ($logoPath === '') {
        continue;
    }

    $cleanLogoPath = ltrim(str_replace('\\', '/', $logoPath), '/');
    $absoluteLogoPath = realpath(__DIR__ . '/../' . $cleanLogoPath);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($absoluteLogoPath && $uploadsRoot && str_starts_with($absoluteLogoPath, $uploadsRoot)) {
        $institution_logo = '../' . $cleanLogoPath;
        break;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if ($csrfToken === '' || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(403);
        die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Invalid or expired security token. Please reopen the preview.</div></div>");
    }
}

// 3. Resolve & Whitelist Source and Mode
$source = strtolower(trim($_POST['source'] ?? $_GET['source'] ?? 'invoices'));
$doc_type = strtolower(trim($_POST['doc_type'] ?? $_GET['doc_type'] ?? 'pdf'));

// Whitelist checks for supported preview sources.
$allowedSources = [
    'invoices' => ['permission' => 'fee_invoices'],
    'fee_reports' => ['permission' => null],
    'performance' => ['permission' => 'performance'],
    'attendance_records' => ['permission' => 'attendance'],
    'global_attendance' => ['permission' => 'attendance'],
    'global_session_details' => ['permission' => 'attendance'],
    'students_directory' => ['permission' => 'students']
];

if (!isset($allowedSources[$source])) {
    http_response_code(400);
    die("<div class='container py-5 text-center'><div class='alert alert-warning shadow-sm fw-bold'>Invalid preview source requested.</div></div>");
}

$hasPreviewPermission = $source === 'fee_reports'
    ? (checkPermission('finance') || checkPermission('fee_invoices'))
    : checkPermission($allowedSources[$source]['permission']);
if (!$hasPreviewPermission) {
    http_response_code(403);
    die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Access Denied: You do not have permission to view or export {$source} records.</div></div>");
}

if (!in_array($doc_type, ['pdf', 'csv'], true)) {
    $doc_type = 'pdf';
}

// 4. Resolve Filter Parameters
$params = array_merge($_GET, $_POST);

// 5. Fetch Preview Payload via Service Layer
$previewService = new PreviewService($conn, $institution_id, $active_session_id, $inst_tz);
$previewData = $previewService->resolvePreviewData($source, $doc_type, $params, $institution_name);

if (!$previewData) {
    http_response_code(404);
    die("<div class='container py-5 text-center'><div class='alert alert-danger shadow-sm fw-bold'>Unable to generate preview for the requested report.</div></div>");
}

// Extract variables for layout
$doc_title       = $previewData['title'];
$doc_subtitle    = $previewData['subtitle'];
$doc_filename    = $previewData['filename'];
$columns         = $previewData['columns'];
$rows            = $previewData['rows'];
$total_records   = $previewData['total_records'];
$metrics         = $previewData['metrics'];
$summary_cards   = $previewData['summary_cards'] ?? [];
$pdf_columns     = $previewData['pdf_columns'] ?? $columns;
$filters         = $previewData['filters'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/preview/preview_layout.php');
