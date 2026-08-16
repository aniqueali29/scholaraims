<?php
/**
 * Controller: Quiz Question Builder & Creator (Previous UI Restored)
 * ScholarAIMS Service-Layer Architecture
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/QuizService.php');
require_once('../includes/SecurityHelper.php');

// 1. Require Authentication
if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    header("Location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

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

// 7. Role & Technology Restrictions
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    if ($tech_stmt) {
        $tech_stmt->bind_param("i", $_SESSION['user_id']);
        $tech_stmt->execute();
        $t_res = $tech_stmt->get_result();
        while ($t_row = $t_res->fetch_assoc()) {
            $user_tech_ids[] = intval($t_row['technology_id']);
        }
        $tech_stmt->close();
    }
}

// 8. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $user_id);

// 9. Edit Mode Loading
$edit_quiz_id = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
$quiz_data = null;
$existing_questions = [];

if ($edit_quiz_id > 0) {
    $quiz_data = $quizService->getQuizById($edit_quiz_id);
    if (!$quiz_data) {
        if ($isAjax) die(json_encode(['error' => 'Quiz not found.']));
        header("Location: quizzes.php?error=not_found");
        exit;
    }
    $existing_questions = $quizService->getQuizQuestions($edit_quiz_id);
}

// 10. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if ($isAjax) die(json_encode(['error' => 'Invalid CSRF token.']));
        die("Invalid security token.");
    }

    $dt_input = $_POST['dept_tech'] ?? '';
    $dt_parts = explode('_', $dt_input);
    $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
    $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

    $quizData = [
        'title' => trim($_POST['title'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'class_name' => trim($_POST['class_name'] ?? ''),
        'section' => trim($_POST['section'] ?? ''),
        'department_id' => $dept_id,
        'technology_id' => $tech_id,
        'subject_id' => intval($_POST['subject_id'] ?? 0),
        'start_time' => ($_POST['start_date'] ?? date('Y-m-d')) . ' ' . ($_POST['start_time'] ?? '09:00:00'),
        'end_time' => ($_POST['end_date'] ?? date('Y-m-d')) . ' ' . ($_POST['end_time'] ?? '17:00:00'),
        'duration_minutes' => intval($_POST['duration'] ?? 30),
        'passing_percentage' => intval($_POST['passing_percentage'] ?? 50)
    ];

    $submitted_questions = $_POST['questions'] ?? [];
    $edit_id = !empty($_POST['edit_quiz_id']) ? intval($_POST['edit_quiz_id']) : null;

    try {
        $saved_id = $quizService->saveQuiz($quizData, $submitted_questions, $edit_id);
        logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', $edit_id ? "QUIZ_UPDATE" : "QUIZ_CREATE", ($edit_id ? "Updated" : "Created") . " quiz ID: $saved_id");

        $redirectQuery = ($edit_id ? "msg=updated" : "msg=created");
        if ($isAjax) {
            header("Location: quizzes.php?ajax=1&" . $redirectQuery);
            exit;
        } else {
            header("Location: index.php?module=quizzes.php&" . $redirectQuery);
            exit;
        }
    } catch (Exception $e) {
        error_log("Quiz Save Error: " . $e->getMessage());
        $error = "Error saving quiz. " . $e->getMessage();
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $error]);
            exit;
        }
    }
}

// Dropdown Helper Data
$classes = [];
$c_res = $conn->query("SELECT DISTINCT class_name FROM students WHERE institution_id = $institution_id AND status = 'active'");
if ($c_res) while ($r = $c_res->fetch_assoc()) $classes[] = $r['class_name'];

// Departments & Programs
$departments = [];
$dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
$dept_stmt->bind_param("i", $institution_id);
$dept_stmt->execute();
$dept_res = $dept_stmt->get_result();
while ($r = $dept_res->fetch_assoc()) {
    $r['programs'] = [];
    $departments[$r['id']] = $r;
}
$dept_stmt->close();

$prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
$prog_stmt->bind_param("i", $institution_id);
$prog_stmt->execute();
$prog_res = $prog_stmt->get_result();
while ($r = $prog_res->fetch_assoc()) {
    if (isset($departments[$r['dept_id']])) {
        $departments[$r['dept_id']]['programs'][] = $r;
    }
}
$prog_stmt->close();

$subjects = [];
$s_res = $conn->query("SELECT id, subject_name FROM subjects WHERE institution_id = $institution_id ORDER BY subject_name ASC");
if ($s_res) while ($r = $s_res->fetch_assoc()) $subjects[] = $r;
?>

<link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo file_exists('assets/css/quiz.css') ? filemtime('assets/css/quiz.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<!-- Question Builder Partial (Previous UI Restored) -->
<?php include('views/quizzes/question_builder.php'); ?>
