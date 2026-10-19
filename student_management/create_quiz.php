<?php
/**
 * Controller: Quiz Question Builder & Creator (Previous UI Restored)
 * Refactored Orchestrator Controller (Step 55)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/QuizService.php');
require_once('../includes/SecurityHelper.php');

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
$error = (string)($_SESSION['quiz_form_error'] ?? '');
$quiz_form_state = is_array($_SESSION['quiz_form_state'] ?? null) ? $_SESSION['quiz_form_state'] : [];
unset($_SESSION['quiz_form_error']);
unset($_SESSION['quiz_form_state']);

// 3. Permission Check
if (!checkPermission('quizzes')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("Location: index.php?error=unauthorized");
    }
    exit;
}

// 4. Handle Template Download Endpoint
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    $csvContent = "Question Text,Option A,Option B,Option C,Option D,Correct Option (A/B/C/D),Marks\n" . 
                   "What is the SI unit of force?,Newton,Joule,Pascal,Watt,A,1\n" .
                   "\"Which planet is known as the Red Planet?\",Venus,Mars,Jupiter,Saturn,B,2";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="quiz_questions_template.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $csvContent;
    exit;
}

// 5. Standard SPA Redirect for Direct Browser Requests
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=create_quiz.php" . $queryString);
    exit;
}

// 6. CSRF Token Initialization
if (function_exists('generateCSRFToken')) {
    $csrf_token = generateCSRFToken();
} else {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrf_token = $_SESSION['csrf_token'];
}

// 7. Initialize Service Layer & Role Restrictions
$quizService = new QuizService($conn, $institution_id, $active_session_id, $user_id);
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'faculty', 'instructor', 'professor', 'staff', 'hod', 'coordinator'], true);
$user_tech_ids = $quizService->getUserAssignedTechnologyIds($user_id);

// 8. Edit Mode Loading
$edit_quiz_id = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
$quiz_data = null;
$existing_questions = [];

if ($edit_quiz_id > 0) {
    $quiz_data = $quizService->getQuizById($edit_quiz_id, $user_tech_ids, $is_restricted_role);
    if (!$quiz_data) {
        if ($isAjax) die(json_encode(['error' => 'Quiz not found.']));
        header("Location: quizzes.php?error=not_found");
        exit;
    }
    $editTechnologyId = (int)($quiz_data['technology_id'] ?? 0);
    if ($is_restricted_role && ($editTechnologyId <= 0 || !in_array($editTechnologyId, array_map('intval', $user_tech_ids), true))) {
        if ($isAjax) die(json_encode(['error' => 'This quiz is read-only for your assigned scope.']));
        header("Location: quizzes.php?error=read_only");
        exit;
    }
    $existing_questions = $quizService->getQuizQuestions($edit_quiz_id);
}

if (!empty($quiz_form_state)) {
    $quiz_data = array_merge($quiz_data ?? [], $quiz_form_state['quiz'] ?? []);
    $existing_questions = is_array($quiz_form_state['questions'] ?? null) ? $quiz_form_state['questions'] : $existing_questions;
}
$is_editing_quiz = (int)($quiz_data['id'] ?? 0) > 0;

// 9. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if ($isAjax) die(json_encode(['error' => 'Invalid CSRF token.']));
        die("Invalid security token.");
    }

    $dt_input = $_POST['dept_tech'] ?? '';
    $dt_parts = explode('_', $dt_input);
    $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
    $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

    if (($_POST['action'] ?? '') === 'preview_quiz_audience') {
        $res = $quizService->getAudiencePreview([
            'class_name' => $_POST['class_name'] ?? '',
            'section' => $_POST['section'] ?? '',
            'department_id' => $dept_id,
            'technology_id' => $tech_id
        ], $user_tech_ids, $is_restricted_role);
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }

    $quizData = [
        'title' => trim($_POST['title'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'class_name' => trim($_POST['class_name'] ?? ''),
        'section' => trim($_POST['section'] ?? ''),
        'department_id' => $dept_id,
        'technology_id' => $tech_id,
        'subject_id' => intval($_POST['subject_id'] ?? 0),
        'assessment_event_id' => intval($_POST['assessment_event_id'] ?? 0),
        'start_time' => ($_POST['start_date'] ?? date('Y-m-d')) . ' ' . ($_POST['start_time'] ?? '09:00:00'),
        'end_time' => ($_POST['end_date'] ?? date('Y-m-d')) . ' ' . ($_POST['end_time'] ?? '17:00:00'),
        'duration_minutes' => intval($_POST['duration'] ?? 30),
        'passing_percentage' => intval($_POST['passing_percentage'] ?? 50)
    ];

    $submitted_questions = $_POST['questions'] ?? [];
    $questionPayloadError = null;
    if (isset($_POST['questions_json']) && is_string($_POST['questions_json'])) {
        try {
            $decodedQuestions = json_decode($_POST['questions_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decodedQuestions)) throw new JsonException('Question payload must be an array.');
            $submitted_questions = $decodedQuestions;
        } catch (JsonException $e) {
            $questionPayloadError = 'The quiz questions could not be read. Please review them and publish again.';
        }
    }
    $edit_id = !empty($_POST['edit_quiz_id'])
        ? intval($_POST['edit_quiz_id'])
        : (!empty($_GET['edit_id']) ? intval($_GET['edit_id']) : null);

    try {
        if ($questionPayloadError !== null) throw new InvalidArgumentException($questionPayloadError);
        $saved_id = $quizService->saveQuiz($quizData, $submitted_questions, $edit_id, $user_tech_ids, $is_restricted_role);

        $redirectQuery = ($edit_id ? "msg=updated" : "msg=created");
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if ($isAjax) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'redirect',
                'redirect' => 'quizzes.php?' . $redirectQuery,
            ]);
            exit;
        } else {
            header('Location: ' . getAppBaseUrl() . 'quizzes?' . $redirectQuery, true, 303);
            exit;
        }
    } catch (Exception $e) {
        error_log("Quiz Save Error: " . $e->getMessage());
        $publicMessage = $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'Quiz could not be published. Please try again or contact support if the problem continues.';
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $publicMessage]);
            exit;
        }
        $_SESSION['quiz_form_error'] = $publicMessage;
        $_SESSION['quiz_form_state'] = [
            'quiz' => $edit_id ? array_merge($quizData, ['id' => $edit_id]) : $quizData,
            'questions' => $submitted_questions,
        ];
        $editQuery = $edit_id ? '?edit_id=' . $edit_id : '';
        header('Location: ' . getAppBaseUrl() . 'create-quiz' . $editQuery, true, 303);
        exit;
    }
}

// 10. Fetch Dropdown Helper Data via Service Layer
$classes = $quizService->getClasses();
$class_sections = $quizService->getClassSections();
$departments = $quizService->getDepartmentsWithPrograms();
$subjects = $quizService->getSubjects();
$grade_events = $quizService->getGradeAssessmentEvents();

// 11. Render Presentation Layout Shell
require_once(__DIR__ . '/views/quizzes/create_quiz_layout.php');
