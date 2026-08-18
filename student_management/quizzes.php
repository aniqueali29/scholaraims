<?php
/**
 * Controller: Quizzes Management (Step 49 Refactored Thin Orchestrator)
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
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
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

// 4. Standard SPA Redirect for Direct Browser Requests
if (!$isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
    header("Location: index.php?module=quizzes.php" . $queryString);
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

// 6. Access Restriction Handling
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

// 7. Initialize Service Layer
$quizService = new QuizService($conn, $institution_id, $active_session_id, $user_id);

// 8. Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid']);
        exit;
    }

    if ($_POST['action'] === 'delete_quiz') {
        $quiz_id = intval($_POST['quiz_id'] ?? 0);
        $deleted = $quizService->deleteQuiz($quiz_id, $user_tech_ids, $is_restricted_role);
        if ($deleted) {
            logAdminAction($conn, $institution_id, $_SESSION['email'] ?? '', "QUIZ_DELETE", "Deleted quiz ID: $quiz_id");
            echo json_encode(['success' => true, 'message' => 'Quiz deleted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete quiz or access denied.']);
        }
        exit;
    }
}

// 9. Fetch Filtered Data
$class_filter = trim($_GET['class'] ?? $_GET['class_name'] ?? '');
$filter_dt = trim($_GET['filter_dt'] ?? '');
$search_filter = trim($_GET['search'] ?? '');

$filters = [
    'search' => $search_filter,
    'class_name' => $class_filter,
];

if (!empty($filter_dt)) {
    $dt_parts = explode('_', $filter_dt);
    if (!empty($dt_parts[0])) $filters['department_id'] = intval($dt_parts[0]);
    if (!empty($dt_parts[1])) $filters['technology_id'] = intval($dt_parts[1]);
}

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;

$data = $quizService->getQuizzesList($filters, $page, $limit, $user_tech_ids, $is_restricted_role);
$quizzes = $data['quizzes'];
$total_records = $data['total'];
$current_page = $data['page'];
$total_pages = $data['total_pages'];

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

$msg = $_GET['msg'] ?? '';
$flash_text = '';
if ($msg === 'created') $flash_text = 'Quiz created successfully!';
elseif ($msg === 'updated') $flash_text = 'Quiz updated successfully!';

// 10. Render Presentation Layout Shell
require __DIR__ . '/views/quizzes/quizzes_layout.php';
