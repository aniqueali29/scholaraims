<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/OnlineClassService.php');

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$isAjax = isset($_GET['ajax']);

// Fetch Student Metadata
$stmt = $conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$class_name = $student['class_name'] ?? '';
$section    = $student['section'] ?? '';
$sess_id    = (int)($student['session_id'] ?? 0);
$dept_id    = (int)($student['department_id'] ?? 0);
$tech_id    = (int)($student['technology_id'] ?? 0);

$ocService = new OnlineClassService($conn, $institution_id);
$classData = $ocService->getStudentOnlineClasses($student_id, $class_name, $section, $sess_id, $dept_id, $tech_id);
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Classes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/student_online_classes.css">
</head>
<body class="bg-light p-4">
<?php endif; ?>

<div class="student-online-classes-page">
    <!-- Breadcrumb -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 text-muted classes-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                <i class="fas fa-chevron-right mx-2 text-muted classes-breadcrumb-icon"></i> Online Classes
            </div>
        </div>
    </div>

    <!-- Stat Cards -->
    <?php include __DIR__ . '/views/student_online_classes/stats.php'; ?>

    <!-- Classes Schedule Table -->
    <?php include __DIR__ . '/views/student_online_classes/table.php'; ?>

    <!-- View Class Modal -->
    <?php include __DIR__ . '/views/student_online_classes/modal_view.php'; ?>
</div>

<script src="assets/js/student_online_classes.js"></script>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
