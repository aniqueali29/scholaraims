<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/PerformanceService.php');

$isAjax = isset($_GET['ajax']);

// 1. Require Login
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-lock fa-4x mb-3 opacity-25"></i><h5>Session Expired</h5><p class="small">Please <a href="../auth/login.php">log in</a> again.</p></div>';
        exit();
    }
    header("Location: ../auth/login.php");
    exit();
}

// 2. Require Institution Approval & Performance Permission
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];

if (!checkPermission('performance')) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-ban fa-4x mb-3 opacity-25"></i><h5>Access Denied</h5><p class="small">You do not have permission to view performance data.</p></div>';
        exit();
    }
    header("Location: ../index.php"); 
    exit();
}

// 3. Resolve Target Student ID
$student_id = 0;
if (isset($_GET['student_token'])) {
    $token = $_GET['student_token'];
    $stmt = $conn->prepare("SELECT id FROM students WHERE username = ? AND institution_id = ?");
    if ($stmt) {
        $stmt->bind_param("si", $token, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        if ($res) $student_id = (int)$res['id'];
        $stmt->close();
    }
}

if ($student_id === 0 && isset($_GET['student_id'])) {
    $sid = (int)$_GET['student_id'];
    $stmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
    if ($stmt) {
        $stmt->bind_param("ii", $sid, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        if ($res) $student_id = (int)$res['id'];
        $stmt->close();
    }
}

if ($student_id <= 0) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-user-slash fa-4x mb-3 opacity-25"></i><h5>Student Not Found</h5><p class="small">The requested student could not be located.</p></div>';
        exit;
    }
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Access Denied: Student not found or invalid token.</div></div>';
    exit;
}

// 4. Fetch Comprehensive Dossier
$dossier = PerformanceService::getStudentPerformanceDossier($conn, $student_id, $institution_id);
if (!$dossier) {
    if ($isAjax) {
        echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-user-slash fa-4x mb-3 opacity-25"></i><h5>Student Record Error</h5></div>';
        exit;
    }
    die("Student record error.");
}

// 5. Resolve Return Context
$back_module = 'students.php';
$back_label  = 'Back to List';
$back_url    = 'students.php';

$raw_from = trim($_GET['from'] ?? '');
if ($raw_from === 'performance' || $raw_from === 'performance.php') {
    $back_module = 'performance.php';
    $back_label  = 'Back to Performance';
    $back_url    = 'performance.php';
} elseif ($raw_from === 'sms_report' || $raw_from === 'sms_report.php') {
    $back_module = 'sms_report.php';
    $back_label  = 'Back to SMS Report';
    $back_url    = 'sms_report.php';
} elseif ($raw_from === 'students' || $raw_from === 'students.php') {
    $back_module = 'students.php';
    $back_label  = 'Back to Students';
    $back_url    = 'students.php';
}

// 6. Resolve Student Avatar
$avatar = 'assets/img/student_default.png';
if (!empty($dossier['student']['student_image']) && $dossier['student']['student_image'] !== 'placeholder.png') {
    if (file_exists('../registration-portal/uploads/' . $dossier['student']['student_image'])) {
        $avatar = 'api/view_attachment.php?file=' . urlencode($dossier['student']['student_image']);
    }
}
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($dossier['student']['name']); ?> - Student Dossier</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo getAssetVersion(); ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-light">
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<div class="container-fluid py-4 student-performance-view-page" id="performanceViewContainer" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>" data-export-end-date="<?php echo date('Y-m-d'); ?>">
    <!-- Header Demographic Dossier Card -->
    <?php include __DIR__ . '/views/student_performance_view/header_card.php'; ?>

    <!-- 4 Overview KPI Cards -->
    <?php include __DIR__ . '/views/student_performance_view/kpis.php'; ?>

    <!-- Interactive Charts (Subject Mastery Bar & Attendance Doughnut) -->
    <?php include __DIR__ . '/views/student_performance_view/charts.php'; ?>

    <!-- Academic Subject Breakdown & Timeline Trend -->
    <?php include __DIR__ . '/views/student_performance_view/academic_summary.php'; ?>

    <!-- Contextual Widgets: Fee Account, Homework, Quizzes -->
    <?php include __DIR__ . '/views/student_performance_view/widgets.php'; ?>

    <!-- Document Attachments Grid -->
    <?php include __DIR__ . '/views/student_performance_view/attachments.php'; ?>
</div>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
<script src="assets/js/student_performance_view.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
