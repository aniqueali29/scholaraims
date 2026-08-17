<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/HomeworkService.php');

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$message = '';
$messageType = '';

$hwService = new HomeworkService($conn, $institution_id);

// --- 1. HANDLE SUBMISSIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_assignment') {
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('<div class="alert alert-danger">Security Check Failed (CSRF). Please refresh the page.</div>');
    }

    $hw_id = (int)($_POST['homework_id'] ?? 0);
    $link  = trim($_POST['submission_link'] ?? '');
    $text  = trim($_POST['submission_text'] ?? '');
    $file  = $_FILES['submission_file'] ?? null;

    $res = $hwService->submitStudentAssignment($student_id, $institution_id, $hw_id, $link, $text, $file);
    $message = $res['message'];
    $messageType = $res['success'] ? 'success' : 'danger';
}

// --- 2. FETCH STUDENT CONTEXT & ASSIGNMENTS ---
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

$assignments = $hwService->getStudentAssignments($student_id, $institution_id, $class_name, $section, $sess_id, $dept_id, $tech_id);

$stats = [
    'total'     => count($assignments),
    'submitted' => 0,
    'approved'  => 0,
    'rejected'  => 0
];

foreach ($assignments as $hw) {
    $st = $hw['sub_status'] ?? '';
    if ($st === 'submitted') $stats['submitted']++;
    elseif ($st === 'approved') $stats['approved']++;
    elseif ($st === 'rejected') $stats['rejected']++;
}
?>

<div class="student-homework-page">
    <!-- Breadcrumb -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center text-muted small mb-2">
                <i class="fas fa-home me-2"></i> Home 
                <i class="fas fa-chevron-right mx-2 text-muted homework-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                <i class="fas fa-chevron-right mx-2 text-muted homework-breadcrumb-icon"></i> Homework
            </div>
        </div>
    </div>

    <!-- Alert Message -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($messageType); ?> alert-dismissible fade show rounded-4" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Stat Cards -->
    <?php include __DIR__ . '/views/student_homework/stats.php'; ?>

    <!-- Assignment Table -->
    <?php include __DIR__ . '/views/student_homework/table.php'; ?>

    <!-- Modals -->
    <?php include __DIR__ . '/views/student_homework/modals.php'; ?>
</div>

<script src="assets/js/student_homework.js"></script>
