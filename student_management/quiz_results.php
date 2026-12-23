<?php
/**
 * Controller: Quiz Results Analytics Dashboard
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/QuizService.php');
require_once('../includes/SecurityHelper.php');
require_once('../includes/AuditEventService.php');

// 1. Require Authentication
requireLogin($_SERVER['REQUEST_URI'] ?? null);

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)($_SESSION['user_id'] ?? 0);
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// 3. Permission Check
if (!checkPermission('quizzes')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Unauthorized']);
    } else {
        header("Location: index.php?error=unauthorized");
    }
    exit;
}

// 4. Standard SPA Redirect for Direct Browser Requests
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=quiz_results.php" . $queryString);
    exit;
}

// 5. CSRF Token Initialization
if (function_exists('generateCSRFToken')) {
    $csrf_token = generateCSRFToken();
} else {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrf_token = $_SESSION['csrf_token'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePageAction('quiz_results', $_POST['action'] ?? '');
}

$quiz_id = intval($_REQUEST['quiz_id'] ?? 0);
if (!$quiz_id) {
    header("Location: quizzes.php");
    exit;
}

// 6. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $user_id);
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = !hasInstitutionWideAcademicScope();
$user_tech_ids = $quizService->getUserAssignedTechnologyIds($user_id);
$quiz = $quizService->getQuizById($quiz_id, $user_tech_ids, $is_restricted_role);

if (!$quiz) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Quiz not found']);
        exit;
    }
    die("Quiz not found.");
}
$quiz_technology_id = (int)($quiz['technology_id'] ?? 0);
$can_manage_quiz = !$is_restricted_role
    || ($quiz_technology_id > 0 && in_array($quiz_technology_id, array_map('intval', $user_tech_ids), true));

// 6. Handle POST Actions (Bulk Delete, Review Data, CSV Export)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 6.1 CSV Export Action
    if (($_POST['export'] ?? '') === 'csv') {
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            die("Invalid security token.");
        }

        $batchSize = 500;
        if (!$conn->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            http_response_code(500);
            die('The export snapshot could not be started.');
        }
        $firstBatch = $quizService->getStudentAttempts($quiz_id, [], 1, $batchSize, $user_tech_ids, $is_restricted_role);
        $expectedCount = (int)($firstBatch['total'] ?? 0);
        $totalPages = max(1, (int)ceil($expectedCount / $batchSize));
        $exportedCount = 0;
        $exportBuffer = tmpfile();
        if ($exportBuffer === false) {
            $conn->rollback();
            http_response_code(500);
            die('The export could not be prepared.');
        }

        fputcsv($exportBuffer, ['Rank', 'Student Name', 'Roll No', 'Class', 'Score', 'Total Marks', 'Status', 'Violations', 'Date Taken']);
        $total_marks = max(1, intval($quiz['total_marks'] ?? 1));
        $passing_pct = intval($quiz['passing_percentage'] ?? 50);

        for ($page = 1; $page <= $totalPages; $page++) {
            $attemptsData = $page === 1
                ? $firstBatch
                : $quizService->getStudentAttempts($quiz_id, [], $page, $batchSize, $user_tech_ids, $is_restricted_role);
            foreach ($attemptsData['attempts'] ?? [] as $att) {
                $score = floatval($att['score'] ?? 0);
                $percentage = ($score / $total_marks) * 100;
                $completed = ($att['status'] ?? '') === 'completed';
                $status = ($att['completion_reason'] ?? '') === 'disqualified'
                    ? 'Disqualified'
                    : ($completed ? (($percentage >= $passing_pct) ? 'Passed' : 'Failed') : 'In Progress');
                $exportedCount++;
                fputcsv($exportBuffer, sanitizeCsvRow([
                    $att['result_rank'] ?? '-',
                    $att['student_name'],
                    $att['roll_no'],
                    $att['class_name'] . ($att['section'] ? ' - ' . $att['section'] : ''),
                    $score,
                    $total_marks,
                    $status,
                    intval($att['violations_count'] ?? 0),
                    $att['submit_time'] ?? $att['start_time'] ?? ''
                ]));
            }
        }
        if ($exportedCount !== $expectedCount) {
            fclose($exportBuffer);
            $conn->rollback();
            http_response_code(500);
            die('The results changed while the export was being prepared. Please try again.');
        }

        $auditService = new AuditEventService($conn);
        $auditRecorded = $auditService->record([
            'institution_id' => $institution_id,
            'actor_user_id' => $user_id > 0 ? $user_id : null,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'action_code' => 'QUIZ_RESULTS_EXPORTED',
            'module' => 'quizzes',
            'target_type' => 'quiz',
            'target_id' => (string)$quiz_id,
            'target_label' => $quiz['title'],
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Exported quiz results CSV for {$quiz['title']} ({$exportedCount} attempts)",
            'metadata' => [
                'quiz_id' => (int)$quiz_id,
                'quiz_title' => $quiz['title'],
                'attempt_count' => $exportedCount,
            ],
        ]);
        if (!$auditRecorded) {
            fclose($exportBuffer);
            $conn->rollback();
            http_response_code(500);
            die('The export could not be audited, so no data was released.');
        }
        if (!$conn->commit()) {
            fclose($exportBuffer);
            http_response_code(500);
            die('The export snapshot could not be finalized.');
        }
        $filename = "Quiz_Results_" . preg_replace('/[^a-zA-Z0-9]/', '_', $quiz['title']) . "_" . date('Y-m-d') . ".csv";

        if (ob_get_level()) ob_end_clean();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        rewind($exportBuffer);
        fpassthru($exportBuffer);
        fclose($exportBuffer);
        exit;
    }

    // 6.2 AJAX JSON Endpoints
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['error' => 'Security token invalid']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'delete_attempts') {
        if (!$can_manage_quiz) {
            http_response_code(403);
            echo json_encode(['error' => 'This institution-wide quiz is read-only for your assigned scope.']);
            exit;
        }
        $attempt_ids = isset($_POST['ids']) ? array_values(array_map('intval', $_POST['ids'])) : [];
        if (empty($attempt_ids)) {
            echo json_encode(['error' => 'No students selected']);
            exit;
        }

        $res = $quizService->deleteAttempts($attempt_ids, $quiz_id, $user_tech_ids, $is_restricted_role);
        if ($res) {

            echo json_encode(['success' => true, 'message' => 'Selected attempts reset successfully.']);
        } else {
            echo json_encode(['error' => 'Failed to delete attempts.']);
        }
        exit;
    }

    if ($action === 'get_review_data') {
        $attempt_id = intval($_POST['attempt_id'] ?? 0);
        $review = $quizService->getStudentAttemptReview($attempt_id, 0, $quiz_id, $user_tech_ids, $is_restricted_role);
        if ($review && !empty($review['questions'])) {
            echo json_encode([
                'success' => true,
                'data' => $review['questions'],
                'violation_events' => $review['violation_events'] ?? [],
            ]);
        } else {
            echo json_encode(['error' => 'Review data not found.']);
        }
        exit;
    }
}

// 7. GET: Fetch Analytics and Submissions
$analytics = $quizService->getQuizAnalytics($quiz_id, $user_tech_ids, $is_restricted_role);
$attemptsData = $quizService->getStudentAttempts($quiz_id, [], 1, 2000, $user_tech_ids, $is_restricted_role);
$attempts = $attemptsData['attempts'];
$attempts_total = (int)($attemptsData['total'] ?? count($attempts));
$attempts_truncated = $attempts_total > count($attempts);
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/learning_results.css?v=<?= filemtime(__DIR__ . '/assets/css/learning_results.css') ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<!-- Results Dashboard Partial -->
<?php include('views/quizzes/results_dashboard.php'); ?>
<script src="assets/js/quiz.js?v=<?php echo file_exists('assets/js/quiz.js') ? filemtime('assets/js/quiz.js') : time(); ?>"></script>
