<?php
/**
 * Controller: Interactive Student Exam Room
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/session_config.php');
ini_set('display_errors', 0);
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/security_headers.php');
require_once('../includes/app_context.php');
require_once('../includes/QuizService.php');

// 1. Identify Student
$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    if (isset($_POST['action'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied']);
    } else {
        header("Location: student_portal.php");
    }
    exit;
}

// 2. Require Approved Institution
$institution = requireInstitutionApproval($conn, '../auth/login.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);

// 3. CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 4. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $student_id);

// 5. Resolve Quiz by Token or ID
$token = $_REQUEST['token'] ?? '';
$quiz_id = 0;
if ($token) {
    $stmt = $conn->prepare("SELECT id FROM quizzes WHERE token = ? AND institution_id = ?");
    if ($stmt) {
        $stmt->bind_param("si", $token, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        if ($res) $quiz_id = intval($res['id']);
        $stmt->close();
    }
} else {
    $quiz_id = intval($_REQUEST['quiz_id'] ?? $_REQUEST['id'] ?? 0);
}

if (!$quiz_id) {
    header("Location: student_portal.php#student_quizzes.php");
    exit;
}

// 6. Handle POST Actions (Save Answer, Violation, Submit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // CSRF Check
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['status' => 'error', 'message' => 'Security token invalid']);
        exit;
    }

    $attempt_id = intval($_POST['attempt_id'] ?? 0);

    if ($action === 'save_answer') {
        $question_id = intval($_POST['question_id'] ?? 0);
        $option = trim($_POST['option'] ?? '');
        $res = $quizService->saveQuestionAnswer($attempt_id, $student_id, $question_id, $option);
        echo json_encode($res);
        exit;
    }

    if ($action === 'record_violation') {
        $res = $quizService->recordViolation($attempt_id, $student_id);
        echo json_encode($res);
        exit;
    }

    if ($action === 'submit_quiz') {
        $forced = isset($_POST['forced_timeout']) && $_POST['forced_timeout'] == '1';
        $res = $quizService->submitQuizAttempt($attempt_id, $student_id, $forced);
        echo json_encode($res);
        exit;
    }

    if ($action === 'flag_question') {
        $question_id = intval($_POST['question_id'] ?? 0);
        $res = $quizService->toggleQuestionFlag($attempt_id, $student_id, $question_id);
        echo json_encode($res);
        exit;
    }
}

// 7. GET: Start or Resume Attempt
$attemptResult = $quizService->startOrResumeAttempt($quiz_id, $student_id);
if ($attemptResult['status'] === 'error') {
    die('<div class="alert alert-danger m-4">' . htmlspecialchars($attemptResult['message']) . '</div>');
}

if ($attemptResult['status'] === 'completed') {
    header("Location: student_quizzes.php?msg=already_completed");
    exit;
}

$attempt = $attemptResult['attempt'];
$quiz = $attemptResult['quiz'];

// Fetch Questions and saved student answers
$raw_questions = $quizService->getQuizQuestions($quiz_id);
$saved_answers = [];

$ans_stmt = $conn->prepare("SELECT question_id, selected_option FROM quiz_answers WHERE attempt_id = ?");
if ($ans_stmt) {
    $ans_stmt->bind_param("i", $attempt['id']);
    $ans_stmt->execute();
    $ans_res = $ans_stmt->get_result();
    while ($r = $ans_res->fetch_assoc()) {
        $saved_answers[$r['question_id']] = $r['selected_option'];
    }
    $ans_stmt->close();
}

$questions = $raw_questions;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Assessment: <?php echo htmlspecialchars($quiz['title']); ?></title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body class="bg-light">

    <!-- Interactive Exam Room Partial -->
    <?php include('views/quizzes/exam_room.php'); ?>

    <script src="assets/js/quiz.js?v=<?php echo file_exists('assets/js/quiz.js') ? filemtime('assets/js/quiz.js') : time(); ?>"></script>
</body>
</html>
