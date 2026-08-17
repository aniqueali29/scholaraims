<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/AttendanceService.php');

$student_id = getStudentIdForSession($conn);
$institution_id = (int)($_SESSION['institution_id'] ?? 0);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Security: Verify student exists and belongs to institution
$stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Student record not found.</div>');
}
$className = $res->fetch_assoc()['class_name'] ?? 'Class';
$stmt->close();

$att_type = ($_GET['type'] ?? '') === 'subject' ? 'subject' : 'daily';
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 50;

$attendanceService = new AttendanceService($conn, $institution_id);
$attData = $attendanceService->getStudentAttendanceSummary($student_id, $att_type, $page, $limit);
?>

<div class="student-attendance-page">
    <!-- Header & Type Switcher -->
    <?php include __DIR__ . '/views/student_attendance/header_switcher.php'; ?>

    <!-- Stat Cards -->
    <?php include __DIR__ . '/views/student_attendance/stats.php'; ?>

    <!-- Progress Indicator -->
    <?php include __DIR__ . '/views/student_attendance/progress.php'; ?>

    <!-- History Table -->
    <?php include __DIR__ . '/views/student_attendance/table.php'; ?>
</div>

<script src="assets/js/student_attendance.js"></script>
