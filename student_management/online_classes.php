<?php
/**
 * ScholarAIMS - Live & Online Classes Subsystem Controller
 * Modular Controller Layer
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/OnlineClassService.php');
require_once('../includes/security.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);
$user_id = (int)$_SESSION['user_id'];
$isAjax = isset($_GET['ajax']);

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = " . intval($_SESSION['user_id']));
    if ($tech_res) {
        while ($t_row = $tech_res->fetch_assoc()) {
            $user_tech_ids[] = intval($t_row['technology_id']);
        }
    }
}
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : intval($_SESSION['technology_id'] ?? 0);

// PERMISSION CHECK
if (!checkPermission('homework') && !checkPermission('quizzes') && !checkPermission('timetable')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

$onlineClassService = new OnlineClassService($conn, $institution_id, $active_session_id, $user_id);
$csrf_token = $_SESSION['csrf_token'] ?? '';
$flash_text = '';
$flash_type = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $flash_text = "Invalid CSRF token.";
        $flash_type = 'danger';
    } else {
        $action = $_POST['action'];

        if ($action === 'add_online_class') {
            $res = $onlineClassService->scheduleOnlineClass($_POST);
            $flash_text = $res['message'] ?? '';
            $flash_type = !empty($res['success']) ? 'success' : 'danger';
        } elseif ($action === 'delete_online_class') {
            $id = intval($_POST['id'] ?? 0);
            $res = $onlineClassService->deleteOnlineClass($id);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            $flash_text = $res['message'] ?? '';
            $flash_type = !empty($res['success']) ? 'success' : 'danger';
        }
    }
}

// Fetch Filters
$class_filter = $_GET['class_name'] ?? '';
$status_filter = $_GET['status'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;

// Query via Service Layer
$classes = $onlineClassService->getClasses();
$class_sections = $onlineClassService->getClassSections();
$departments = $onlineClassService->getDepartmentsWithPrograms();
$subjects = $onlineClassService->getSubjects();

$data = $onlineClassService->getOnlineClassesList($page, $limit, $class_filter, $status_filter, $f_tech, $f_dept, $user_tech_ids, $is_restricted_role);
$online_classes = $data['items'];
$total_records = $data['total_records'];
$total_pages = $data['total_pages'];
$current_page = $data['current_page'];
$offset = $data['offset'];
?>

<link rel="stylesheet" href="assets/css/online_classes.css?v=<?php echo file_exists('assets/css/online_classes.css') ? filemtime('assets/css/online_classes.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<div class="container-fluid pt-4 mb-5 px-4">
    <?php if (!empty($flash_text)): ?>
    <script>
    if (typeof window.showToast === 'function') {
        window.showToast(<?php echo json_encode($flash_text); ?>, <?php echo json_encode($flash_type); ?>);
    }
    </script>
    <?php endif; ?>

    <!-- Page Header & Single-Row Controls Toolbar -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-video text-primary"></i>
                Online Classes
            </h2>
            <p class="text-info fw-medium mb-0 page-subtitle">Live virtual classes and interactive learning sessions</p>
        </div>
        <div class="online-classes-controls-row">
            <select id="filterClass" class="pro-filter-select shadow-none">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
                <select id="filterDeptTech" class="pro-filter-select shadow-none">
                    <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Departs/Progs'; ?></option>
                    <?php foreach ($departments as $dept): 
                        if ($is_restricted_role) {
                            $has_prog = false;
                            foreach ($dept['programs'] as $prog) {
                                if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                            }
                            if (!$has_prog) continue;
                        }
                    ?>
                        <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                            <?php if (!$is_restricted_role): ?>
                                <option value="<?php echo $dept['id']; ?>_" <?php echo ($filter_dt == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endif; ?>
                            <?php foreach ($dept['programs'] as $prog): 
                                if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                            ?>
                                <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($filter_dt == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prog['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <div class="pro-search-box">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search classes...">
                <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
            </div>
        </div>
    </div>

    <!-- Classes List Table Partial -->
    <?php include('views/online_classes/list_table.php'); ?>

    <!-- Floating Action Button -->
    <button class="floating-add-btn shadow-lg" id="btnFloatingAddOnlineClass" title="Schedule Online Class">
        <i class="fas fa-plus"></i>
    </button>
</div>

<!-- Schedule Modal Partial -->
<?php include('views/online_classes/add_modal.php'); ?>

<script src="assets/js/online_classes.js?v=<?php echo file_exists('assets/js/online_classes.js') ? filemtime('assets/js/online_classes.js') : time(); ?>"></script>
<script>
if (typeof window.initOnlineClasses === 'function') {
    window.initOnlineClasses({
        classSections: <?php echo json_encode($class_sections); ?>,
        subjects: <?php echo json_encode($subjects); ?>,
        csrfToken: <?php echo json_encode($csrf_token); ?>
    });
}
</script>
