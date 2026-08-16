<?php
/**
 * Institutional Timetable Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from 2,648-line monolith into clean MVC/Service Architecture.
 */

ob_start();
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/TimetableService.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_tz = !empty($institution['timezone']) ? $institution['timezone'] : 'UTC';
date_default_timezone_set($institution_tz);

$can_edit = checkPermission('timetable');
if (!$can_edit) {
    error_log("Timetable Access Denied: Role=" . ($_SESSION['role'] ?? 'none') . " Permissions=" . (isset($_SESSION['permissions']) ? implode(',', $_SESSION['permissions']) : 'none'));
    if (ob_get_level() > 0) ob_clean();
    header('Content-Type: application/json');
    die(json_encode(['status' => 'error', 'message' => 'Access Denied']));
}

$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$active_session_id = (int)($institution['active_session_id'] ?? 0);
$timetableService = new TimetableService($conn, $institution_id, $active_session_id);

if (!function_exists('jsonResponse')) {
    function jsonResponse(string $status, string $msg, array $extra = []): void {
        while (ob_get_level()) ob_end_clean(); 
        header('Content-Type: application/json');
        echo json_encode(array_merge(['status' => $status, 'message' => $msg], $extra));
        exit;
    }
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// -------------------------------------------------------------
// 1. AJAX ENDPOINT DISPATCHER
// -------------------------------------------------------------
if ($action === 'get_sections') {
    $class_name = $_GET['class_name'] ?? $_POST['class_name'] ?? '';
    $sections = $timetableService->getSectionsForClass($class_name);
    jsonResponse('success', '', ['sections' => $sections]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        jsonResponse('error', 'CSRF verification failed.');
    }

    if ($action === 'check_conflicts') {
        $result = $timetableService->checkSlotConflicts($_POST);
        jsonResponse($result['status'], $result['message'], ['conflicts' => $result['conflicts'] ?? []]);
    }

    if ($action === 'save_slot') {
        $result = $timetableService->saveSlot((int)$_SESSION['user_id'], $_SESSION['email'] ?? '', $_POST);
        jsonResponse($result['status'], $result['message']);
    }

    if ($action === 'delete_slot') {
        $slot_id = (int)($_POST['id'] ?? 0);
        $result = $timetableService->deleteSlot($slot_id, $_SESSION['email'] ?? '');
        jsonResponse($result['status'], $result['message']);
    }

    if ($action === 'duplicate_slot') {
        $slot_id = (int)($_POST['id'] ?? 0);
        $result = $timetableService->duplicateSlot($slot_id, $_SESSION['email'] ?? '');
        jsonResponse($result['status'], $result['message']);
    }

    if ($action === 'copy_timetable') {
        $result = $timetableService->copyTimetable($_SESSION['email'] ?? '', $_POST);
        jsonResponse($result['status'], $result['message']);
    }

    if ($action === 'update_slot_drop') {
        $slot_id = (int)($_POST['slot_id'] ?? 0);
        $new_day = $_POST['new_day'] ?? '';
        $result = $timetableService->updateSlotDayOnDrop($slot_id, $new_day, $_SESSION['email'] ?? '');
        jsonResponse($result['status'], $result['message']);
    }

    if (!empty($action)) {
        jsonResponse('error', 'Invalid or unrecognized action.');
    }
}

// -------------------------------------------------------------
// 2. VIEW DATA PREPARATION
// -------------------------------------------------------------
$filterOptions = $timetableService->getFilterOptions($_SESSION['user_id'] ?? null, $_SESSION['role'] ?? '');
$classes            = $filterOptions['classes'];
$technologies       = $filterOptions['technologies'];
$subjects           = $filterOptions['subjects'];
$staff              = $filterOptions['staff'];
$is_restricted_role = $filterOptions['is_restricted_role'];
$user_tech_ids      = $filterOptions['user_tech_ids'];

$view_mode = $_GET['view'] ?? 'class'; // 'class', 'teacher', 'availability'
$selected_class = $_GET['class'] ?? ($classes[0] ?? '');
$selected_section = $_GET['section'] ?? '';
$selected_teacher = (int)($_GET['teacher'] ?? 0);
if ($view_mode === 'teacher' && empty($selected_teacher) && !empty($staff)) {
    $selected_teacher = (int)$staff[0]['id'];
}
$selected_technology = (int)($_GET['technology'] ?? 0);
if ($selected_technology === 0 && !empty($technologies)) {
    $selected_technology = (int)$technologies[0]['id'];
}
$availability_day = $_GET['day'] ?? date('l'); 

$sections = [];
if ($view_mode === 'class' && !empty($selected_class)) {
    $sections = $timetableService->getSectionsForClass($selected_class);
    if (empty($selected_section) && !empty($sections)) {
        $selected_section = $sections[0];
    }
}

$entries = [];
$avail_entries = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$today_day = date('l'); 

if ($view_mode === 'availability') {
    $avail_entries = $timetableService->getAvailabilityHeatmap($availability_day, $staff);
} elseif ($view_mode === 'class' && !empty($selected_class)) {
    $entries = $timetableService->getClassTimetable($selected_class, $selected_section, $selected_technology, $is_restricted_role, $user_tech_ids);
} elseif ($view_mode === 'teacher' && !empty($selected_teacher)) {
    $entries = $timetableService->getTeacherTimetable($selected_teacher, $selected_technology, $is_restricted_role, $user_tech_ids);
}

// -------------------------------------------------------------
// 3. VIEW RENDERING
// -------------------------------------------------------------
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Institutional Timetable - ScholarAIMS</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js" integrity="sha512-zYXldzJsDrNKV+odAwFYiDXV2Cy37cwizT+NkuiPGsa9X1dOz04eHvUWVuxaJ299GvcJT31ug2zO4itXBjFx4w==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<!-- External Module Stylesheets (Loaded for both Full Page & AJAX) -->
<link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">

<?php
// Include View Partials
include(__DIR__ . '/views/timetables/filters.php');
if ($view_mode === 'availability') {
    include(__DIR__ . '/views/timetables/availability_view.php');
} else {
    include(__DIR__ . '/views/timetables/grid_view.php');
}
include(__DIR__ . '/views/timetables/modals.php');
?>

<!-- Module JavaScript & Config -->
<script nonce="<?php echo CSP_NONCE; ?>">
    window.TIMETABLE_CONFIG = {
        csrfToken: "<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>",
        viewMode: "<?php echo htmlspecialchars($view_mode, ENT_QUOTES, 'UTF-8'); ?>",
        selectedClass: <?php echo json_encode($selected_class); ?>,
        selectedSection: <?php echo json_encode($selected_section); ?>,
        selectedTechnology: <?php echo (int)$selected_technology; ?>,
        selectedTeacher: <?php echo (int)$selected_teacher; ?>,
        availabilityDay: <?php echo json_encode($availability_day); ?>,
        canEdit: <?php echo $can_edit ? 'true' : 'false'; ?>,
        institutionId: <?php echo $institution_id; ?>
    };
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js" integrity="sha512-zYXldzJsDrNKV+odAwFYiDXV2Cy37cwizT+NkuiPGsa9X1dOz04eHvUWVuxaJ299GvcJT31ug2zO4itXBjFx4w==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="assets/js/timetables.js?v=<?php echo getAssetVersion(); ?>" nonce="<?php echo CSP_NONCE; ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
