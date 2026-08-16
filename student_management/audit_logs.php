<?php
/**
 * ScholarAIMS - Audit Logs & Security Trails Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic 598-line script into Service-Layer Architecture.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/rate_limiter.php');
require_once('../includes/AuditService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('audit_logs')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to view Audit Logs.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view Audit Logs.</div>");
}

if (isset($_GET['search'])) {
    checkRateLimit('audit_logs_search', 30, 60);
}

$institution    = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

// Query Parameters
$tab           = $_GET['tab'] ?? 'admin';
$search        = trim($_GET['search'] ?? '');
$action_filter = trim($_GET['action_filter'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$limit         = max(5, min(100, (int)($_GET['limit'] ?? 20)));

// Fetch Audit Data via Service Layer
$auditData = AuditService::getAuditData($conn, $institution_id, $tab, $search, $action_filter, $page, $limit);

$tab               = $auditData['tab'];
$page              = $auditData['page'];
$limit             = $auditData['limit'];
$total_records     = $auditData['total_records'];
$total_pages       = $auditData['total_pages'];
$search            = $auditData['search'];
$action_filter     = $auditData['action_filter'];
$available_actions = $auditData['available_actions'];
$logs              = $auditData['logs'];
$stats             = $auditData['stats'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Logs & Security Trails - ScholarAims</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo getAssetVersion(); ?>">

<div class="audit-container">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/views/audit_logs/header.php'); ?>

    <!-- KPI Metric Cards Partial -->
    <?php include(__DIR__ . '/views/audit_logs/kpi_cards.php'); ?>

    <!-- Unified Main Table Panel (Tabs + Filter + Table + Pagination) -->
    <?php include(__DIR__ . '/views/audit_logs/table_panel.php'); ?>
</div>

<script nonce="<?php echo CSP_NONCE; ?>" src="assets/js/audit_logs.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
