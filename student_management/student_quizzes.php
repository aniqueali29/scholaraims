<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/QuizService.php');

$institution = requireInstitutionApproval($conn, '../auth/login.php');
$institution_id = (int)$institution['id'];

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied: Students only.</div>');
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Redirect to portal if accessed directly (non-AJAX)
if (!isset($_GET['ajax'])) {
    header("Location: student_portal.php#student_quizzes.php");
    exit;
}

// Fetch Student Metadata
$stmt = $conn->prepare("SELECT class_name, section, session_id, department_id, technology_id FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student_data = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$class_name      = $student_data['class_name'] ?? '';
$section         = $student_data['section'] ?? '';
$session_id      = (int)($student_data['session_id'] ?? 0);
$student_dept_id = (int)($student_data['department_id'] ?? 0);
$student_tech_id = (int)($student_data['technology_id'] ?? 0);

$quizService = new QuizService($conn, $institution_id, $session_id, $student_id);
$quizzes = $quizService->getStudentQuizzes($student_id, $class_name, $session_id, $section, $student_dept_id, $student_tech_id);

$available_quizzes = [];
$completed_quizzes = [];

foreach ($quizzes as $q) {
    if ($q['attempt_status'] === 'completed') {
        $completed_quizzes[] = $q;
    } else {
        $available_quizzes[] = $q;
    }
}
?>

<div class="student-quizzes-page">
    <div class="row">
        <div class="col-12">
            <!-- Breadcrumb -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="fas fa-home me-2"></i> Home 
                        <i class="fas fa-chevron-right mx-2 text-muted quiz-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
                        <i class="fas fa-chevron-right mx-2 text-muted quiz-breadcrumb-icon"></i> Quizzes
                    </div>
                </div>
            </div>

            <!-- Tab Headers -->
            <?php include __DIR__ . '/views/student_quizzes/tabs.php'; ?>

            <!-- Tab Panes -->
            <div class="tab-content" id="quizTabsContent">
                <!-- Available Quizzes Pane -->
                <div class="tab-pane fade show active" id="available-pane" role="tabpanel">
                    <?php include __DIR__ . '/views/student_quizzes/available_table.php'; ?>
                </div>

                <!-- Completed Quizzes History Pane -->
                <div class="tab-pane fade" id="history-pane" role="tabpanel">
                    <?php include __DIR__ . '/views/student_quizzes/history_table.php'; ?>
                </div>
            </div>
        </div>
    </div>
</div>
