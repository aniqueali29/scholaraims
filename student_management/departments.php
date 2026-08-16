<?php
/**
 * ScholarAIMS - Academic Departments & Technology Programs Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Deconstructed from monolithic script into Service-Layer Architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/DepartmentService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

$institution    = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

if (!checkPermission('departments')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    $_SESSION['error_message'] = "Access Denied.";
    header("Location: dashboard_home.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_email = $_SESSION['email'] ?? 'System';

// Handle POST actions via Service Layer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];
        switch ($action) {
            case 'add_department':
                $name        = trim($_POST['dept_name'] ?? '');
                $hod_id      = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;
                $description = trim($_POST['description'] ?? '');
                $resp = DepartmentService::addDepartment($conn, $institution_id, $name, $hod_id, $description, $user_email);
                break;

            case 'edit_department':
                $dept_id     = (int)($_POST['dept_id'] ?? 0);
                $name        = trim($_POST['dept_name'] ?? '');
                $hod_id      = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;
                $description = trim($_POST['description'] ?? '');
                $resp = DepartmentService::editDepartment($conn, $institution_id, $dept_id, $name, $hod_id, $description, $user_email);
                break;

            case 'delete_department':
                $dept_id = (int)($_POST['dept_id'] ?? 0);
                $resp = DepartmentService::deleteDepartment($conn, $institution_id, $dept_id, $user_email);
                break;

            case 'add_technology':
                $dept_id        = (int)($_POST['dept_id'] ?? 0);
                $name           = trim($_POST['tech_name'] ?? '');
                $coordinator_id = !empty($_POST['coordinator_id']) ? (int)$_POST['coordinator_id'] : null;
                $description    = trim($_POST['description'] ?? '');
                $resp = DepartmentService::addTechnology($conn, $institution_id, $dept_id, $name, $coordinator_id, $description, $user_email);
                break;

            case 'edit_technology':
                $tech_id        = (int)($_POST['tech_id'] ?? 0);
                $name           = trim($_POST['tech_name'] ?? '');
                $coordinator_id = !empty($_POST['coordinator_id']) ? (int)$_POST['coordinator_id'] : null;
                $description    = trim($_POST['description'] ?? '');
                $resp = DepartmentService::editTechnology($conn, $institution_id, $tech_id, $name, $coordinator_id, $description, $user_email);
                break;

            case 'delete_technology':
                $tech_id = (int)($_POST['tech_id'] ?? 0);
                $resp = DepartmentService::deleteTechnology($conn, $institution_id, $tech_id, $user_email);
                break;

            default:
                $resp = ['status' => 'error', 'message' => 'Unknown action.'];
                break;
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($resp);
        exit;
    }
}

// Pre-fetch Data via Service Layer
$dept_data      = DepartmentService::getDepartmentsData($conn, $institution_id, $institution);
$departments    = $dept_data['departments'];
$total_techs    = $dept_data['total_techs'];
$total_students = $dept_data['total_students'];
$staff_users    = $dept_data['staff_users'];

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Academic Departments - Student Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/departments.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/departments.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="container-fluid px-4 py-4" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <!-- Header Partial -->
    <?php include(__DIR__ . '/views/departments/header.php'); ?>

    <!-- Analytics Dashboard KPI Cards Partial -->
    <?php include(__DIR__ . '/views/departments/analytics_kpi.php'); ?>

    <!-- Department Cards & Programs Grid Partial -->
    <?php include(__DIR__ . '/views/departments/department_cards.php'); ?>
</div>

<!-- Modal Dialogs Partial (Add/Edit Dept & Tech) -->
<?php include(__DIR__ . '/views/departments/modals.php'); ?>

<script>var CSRF = '<?php echo $_SESSION['csrf_token']; ?>';</script>
<script src="assets/js/departments.js?v=<?php echo getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php require_once('../includes/layout/footer.php'); ?>
</body>
</html>
<?php endif; 
ob_end_flush();
?>
