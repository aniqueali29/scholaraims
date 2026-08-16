<?php
/**
 * ScholarAIMS - Student Management Module
 * Architectural Optimization: Clean Controller delegating to StudentService
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php'); 
require_once('../includes/student_security_helpers.php'); 
require_once('../includes/security.php');
require_once('../includes/StudentService.php');

$rateLimiter = new DatabaseRateLimiter($conn);

// Require Login
if (!isset($_SESSION['email']) || empty($_SESSION['email'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$isAjax = isset($_GET['ajax']);

// Permission Check
if (!checkPermission('students')) {
    if ($isAjax || isset($_REQUEST['action_fetch'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Access Denied']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied: You do not have permission to access the Students module.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

// Check Institution Approval
$check = checkInstitutionApproval($conn);
$is_suspended = false;
$suspension_message = '';

if (!$check['approved']) {
    if ($check['institution'] && $check['institution']['approval_status'] === 'suspended') {
        $is_suspended = true;
        $suspension_message = $check['message'];
        $institution = $check['institution'];
    } else {
        if (!isset($_REQUEST['action_fetch'])) {
            $_SESSION['error_message'] = $check['message'];
            header("Location: institution_register.php");
            exit;
        }
    }
} else {
    $institution = $check['institution'];
}

$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// User Context & Tech Restrictions
$email = $_SESSION['email'];
$user_role = strtolower($_SESSION['role'] ?? '');
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

$user_tech_ids = [];
if ($user_id > 0) {
    $ut_stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    if ($ut_stmt) {
        $ut_stmt->bind_param("i", $user_id);
        $ut_stmt->execute();
        $ut_res = $ut_stmt->get_result();
        while ($ut_row = $ut_res->fetch_assoc()) {
            $user_tech_ids[] = (int)$ut_row['technology_id'];
        }
        $ut_stmt->close();
    }
}
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Instantiate Service
$studentService = new StudentService($conn, $institution_id, $active_session_id, $inst_tz);

// -------------------------------------------------------------
// 1. AJAX FETCH ENDPOINTS (JSON responses)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_fetch'])) {
    header('Content-Type: application/json');
    $fetch_action = $_POST['action_fetch'];

    if ($fetch_action === 'promotion_history') {
        echo json_encode($studentService->getPromotionHistory($is_restricted_role, $user_tech_id));
        exit;
    }

    if ($fetch_action === 'students_by_class') {
        $class_name = trim($_POST['class'] ?? '');
        echo json_encode($studentService->getStudentsByClass($class_name, $is_restricted_role, $user_tech_id));
        exit;
    }

    echo json_encode(['error' => 'Invalid action']);
    exit;
}

// -------------------------------------------------------------
// 2. FORM ACTION HANDLERS (POST)
// -------------------------------------------------------------
$message = '';
$messageType = '';
$auto_download_csv = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Security token mismatch. Please reload the page.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];

        if ($action === 'add_student') {
            $res = $studentService->addStudent($_POST, $_FILES, $user_tech_id, $is_restricted_role, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'update_student') {
            $res = $studentService->updateStudent($_POST, $_FILES, $user_tech_id, $is_restricted_role, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'delete_student') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $res = $studentService->deleteStudent($sid, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_status_update') {
            $selected = $_POST['selected_students'] ?? [];
            $statusVal = trim($_POST['status_value'] ?? 'active');
            $reason = trim($_POST['reason'] ?? '');
            $res = $studentService->bulkStatusUpdate($selected, $statusVal, $reason, $email);
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_delete') {
            $selected = $_POST['selected_students'] ?? [];
            $res = $studentService->bulkDelete($selected, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'bulk_reset_export') {
            $selected = $_POST['selected_students'] ?? [];
            $customPass = trim($_POST['custom_password'] ?? '');
            $res = $studentService->bulkResetExport($selected, $customPass, $email);
            
            if ($res['status'] === 'success' && !empty($res['csv'])) {
                if (ob_get_level()) ob_end_clean();
                $filename = 'Student_Credentials_' . date('Y-m-d_H-i-s') . '.csv';
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo "\xEF\xBB\xBF"; // BOM
                echo $res['csv'];
                exit;
            } else {
                $message = $res['message'] ?? 'Failed to export credentials';
                $messageType = 'error';
            }
        } elseif ($action === 'import_csv') {
            $filterOpts = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
            $res = $studentService->importCsv($_FILES['csv_file'] ?? [], $user_tech_id, $is_restricted_role, $email, $filterOpts['technologies'], $filterOpts['departments']);
            $message = $res['message'];
            $messageType = $res['status'];
            if (!empty($res['csv'])) {
                $auto_download_csv = $res['csv'];
            }
        } elseif ($action === 'bulk_promote') {
            $selected = $_POST['selected_students'] ?? [];
            $promoteType = trim($_POST['promote_type'] ?? 'promote');
            $targetClass = trim($_POST['promote_class'] ?? '');
            $targetSection = trim($_POST['promote_section'] ?? '');
            $targetSessionId = !empty($_POST['target_session']) ? (int)$_POST['target_session'] : $active_session_id;
            
            $res = $studentService->bulkPromote($selected, $promoteType, $targetClass, $targetSection, $targetSessionId, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'save_bulk_performance') {
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $examDate = trim($_POST['exam_date'] ?? date('Y-m-d'));
            $examType = trim($_POST['exam_type'] ?? 'Exam');
            $scores = $_POST['scores'] ?? [];
            $res = $studentService->saveBulkPerformance($subjectId, $examDate, $examType, $scores, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'change_password') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $newPass = trim($_POST['new_password'] ?? '');
            $res = $studentService->changePassword($sid, $newPass, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        } elseif ($action === 'suspend_account') {
            $sid = (int)($_POST['student_id'] ?? 0);
            $suspType = trim($_POST['suspension_type'] ?? 'suspend');
            $reason = trim($_POST['reason'] ?? '');
            $res = $studentService->suspendAccount($sid, $suspType, $reason, $email);
            $message = $res['message'];
            $messageType = $res['status'];
        }
    }
}

// -------------------------------------------------------------
// 3. RETRIEVE FILTER OPTIONS & PAGINATED STUDENTS
// -------------------------------------------------------------
$class_filter = trim($_GET['class'] ?? '');
$section_filter = trim($_GET['section'] ?? '');
$status_filter = trim($_GET['status'] ?? 'active');
$technology_filter = !empty($_GET['technology']) ? (int)$_GET['technology'] : '';
$search_roll = trim($_GET['search_roll'] ?? '');
$students_page = max(1, (int)($_GET['page'] ?? 1));
$students_limit = (int)($_GET['limit'] ?? 24);
if (!in_array($students_limit, [12, 24, 48, 96], true)) $students_limit = 24;

$filterData = $studentService->getStudentsPaginated([
    'class' => $class_filter,
    'section' => $section_filter,
    'status' => $status_filter,
    'technology' => $technology_filter,
    'search_roll' => $search_roll,
    'page' => $students_page,
    'limit' => $students_limit
], $user_tech_ids, $is_restricted_role);

$students = $filterData['students'];
$students_total = $filterData['total'];
$students_total_pages = $filterData['totalPages'];
$students_offset = $filterData['offset'];

$filterOptions = $studentService->getFilterOptions($user_tech_ids, $is_restricted_role);
$classes = $filterOptions['classes'];
$sections = $filterOptions['sections'];
$all_technologies = $filterOptions['technologies'];
$all_departments = $filterOptions['departments'];
$all_fee_plans = $filterOptions['fee_plans'];
$sessions = $filterOptions['sessions'];
$subjects = $filterOptions['subjects'];

$isOverLimit = false;

// -------------------------------------------------------------
// 4. VIEW RENDERING
// -------------------------------------------------------------
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Directory - ScholarAIMS</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/css/intlTelInput.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php endif; ?>

<!-- External Module Stylesheets (Loaded for both Full Page & AJAX) -->
<link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">

<?php
// Include View Partials
include(__DIR__ . '/views/students/filters.php');
include(__DIR__ . '/views/students/student_table.php');
include(__DIR__ . '/views/students/modals.php');
?>

<!-- Dependencies & Module JavaScript -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/intlTelInput.min.js"></script>
<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>

<script nonce="<?php echo CSP_NONCE; ?>">
    window.currentCsrfToken = "<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>";
    window.USER_TECH_ID = "<?php echo $is_restricted_role ? (int)$user_tech_id : ''; ?>";
    
    <?php if (!empty($message)): ?>
    (function() {
        const msg = <?php echo json_encode($message); ?>;
        const type = <?php echo json_encode($messageType === 'success' ? 'success' : 'error'); ?>;
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            console.log(type + ": " + msg);
        }
    })();
    <?php endif; ?>

    <?php if (!empty($auto_download_csv)): ?>
    (function() {
        const csvContent = <?php echo json_encode($auto_download_csv); ?>;
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.setAttribute("href", url);
        link.setAttribute("download", "Imported_Credentials_<?php echo date('Y-m-d'); ?>.csv");
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    })();
    <?php endif; ?>
</script>
<script src="assets/js/students.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
