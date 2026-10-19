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
requireLogin($_SERVER['REQUEST_URI'] ?? null, isset($_POST['action']), ['status' => 'error', 'message' => 'Access Denied']);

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
$institution = requireInstitutionApproval($conn, getLoginUrl());
requireStudentPortalModuleEnabled('quizzes', $institution, isset($_POST['action']));
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);

// 3. CSRF Token Initialization
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 4. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $student_id);

// 5. Handle POST Actions (Start, Save Answer, Violation, Submit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // CSRF Check
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Security token invalid']);
        exit;
    }

    if ($action === 'start_quiz') {
        $startToken = trim((string)($_POST['token'] ?? ''));
        $startQuizId = $startToken !== '' ? $quizService->getQuizIdByToken($startToken) : 0;
        $startResult = $startQuizId > 0 ? $quizService->startOrResumeAttempt($startQuizId, $student_id) : ['status' => 'error'];
        if (($startResult['status'] ?? 'error') === 'error') {
            http_response_code(400);
            die('<div class="alert alert-danger m-4">The quiz could not be started. Return to the portal and try again.</div>');
        }
        header('Location: ' . getAppBaseUrl() . 'take-quiz?token=' . rawurlencode($startToken), true, 303);
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');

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
        $res = $quizService->submitQuizAttempt($attempt_id, $student_id);
        echo json_encode($res);
        exit;
    }

    if ($action === 'flag_question') {
        $question_id = intval($_POST['question_id'] ?? 0);
        $res = $quizService->toggleQuestionFlag($attempt_id, $student_id, $question_id);
        echo json_encode($res);
        exit;
    }

    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Unsupported quiz action.']);
    exit;
}

// 6. Resolve Quiz by Token or ID for the initial exam-room request.
$token = $_GET['token'] ?? '';
$quiz_id = $token ? $quizService->getQuizIdByToken($token) : intval($_GET['quiz_id'] ?? $_GET['id'] ?? 0);

if (!$quiz_id) {
    header('Location: ' . getAppBaseUrl() . 'portal#quizzes');
    exit;
}

// Direct GET requests may resume an owned attempt, but must never create one.
if (!$quizService->hasOwnedAttempt($quiz_id, $student_id)) {
    header('Location: ' . getAppBaseUrl() . 'portal#quizzes');
    exit;
}

// 7. GET: Resume Attempt
$attemptResult = $quizService->startOrResumeAttempt($quiz_id, $student_id);
if ($attemptResult['status'] === 'error') {
    die('<div class="alert alert-danger m-4">' . htmlspecialchars($attemptResult['message']) . '</div>');
}

if ($attemptResult['status'] === 'completed') {
    header('Location: ' . getAppBaseUrl() . 'portal#quizzes?msg=already_completed');
    exit;
}

$attempt = $attemptResult['attempt'];
$quiz = $attemptResult['quiz'];

$raw_questions = $quizService->getStudentExamQuestions($quiz_id);
$saved_answers = $quizService->getSavedAttemptAnswers((int)$attempt['id']);

$questions = $raw_questions;
$assetBase = getAppBaseUrl() . 'student_management/assets/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Assessment: <?php echo htmlspecialchars($quiz['title']); ?></title>
    
    <link href="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>css/quiz.css?v=<?php echo filemtime(__DIR__ . '/assets/css/quiz.css'); ?>">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body class="bg-light exam-room-page" data-quiz-endpoint="<?php echo htmlspecialchars(getAppBaseUrl() . 'take-quiz', ENT_QUOTES, 'UTF-8'); ?>" data-quiz-return-url="<?php echo htmlspecialchars(getAppBaseUrl() . 'portal#quizzes', ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Interactive Exam Room Partial -->
    <?php include('views/quizzes/exam_room.php'); ?>

    <?php require __DIR__ . '/../includes/toast_notifications.php'; ?>
    <script src="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>vendors/jquery/jquery.min.js"></script>
    <script src="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8'); ?>js/quiz.js?v=<?php echo filemtime(__DIR__ . '/assets/js/quiz.js'); ?>"></script>
</body>
</html>
