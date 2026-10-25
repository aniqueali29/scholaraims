<?php
/**
 * ScholarAIMS - Promotion Management Controller
 * Strict Controller -> Service Layer -> View Partials architecture.
 * Handles Student Promotion, Alumni Graduation, Re-admission, and Class Transitions.
 */

ob_start();

require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/security_headers.php';
include __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/security.php';

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_REQUEST['ajax']) && $_REQUEST['ajax'] == '1')
    || (isset($_POST['action']) && in_array($_POST['action'], ['launch', 'get_sections', 'preview_students', 'apply_promotion', 'get_history'], true));

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['status' => 'error', 'message' => 'Session expired. Please log in again.']);

require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/PromotionService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

// User Context & Permissions
$email = (string)($_SESSION['email'] ?? '');
$user_role = strtolower((string)($_SESSION['role'] ?? ''));
$user_id = (int)($_SESSION['user_id'] ?? 0);

$is_admin_role = in_array($user_role, ['admin', 'super_admin', 'owner'], true);
$is_restricted_role = !$is_admin_role;

$user_tech_ids = DepartmentService::getUserTechnologyIds($conn, $user_id);
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : 0;

$can_manage_promotion = checkPermission('promotion_management') || $is_admin_role;

if (!$can_manage_promotion) {
    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: You do not have permission to access Promotion Management.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: You do not have permission to access Promotion Management.");
}

// Instantiate Service
$promotionService = new PromotionService($conn, $institution_id, $active_session_id, $inst_tz);

// -------------------------------------------------------------
// 1. AJAX / API HANDLERS
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');

    $action = trim((string)$_POST['action']);

    // CSRF verification helper for state-mutating actions
    $verifyCsrf = static function() {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            echo json_encode(['status' => 'error', 'message' => 'Security token mismatch. Please reload the page.']);
            exit;
        }
    };

    // Action A: Launch from Students Page (Store selected student IDs in session)
    if ($action === 'launch') {
        $verifyCsrf();
        $selectedIds = $_POST['selected_students'] ?? [];
        if (!is_array($selectedIds)) {
            $selectedIds = explode(',', (string)$selectedIds);
        }
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0)));

        if (empty($cleanIds)) {
            echo json_encode(['status' => 'error', 'message' => 'Please select at least one student.']);
            exit;
        }

        // Filter out students outside assigned programs for restricted roles
        if ($is_restricted_role) {
            $allowedStudents = $promotionService->getStudentsByIds($cleanIds, $user_tech_ids, $is_restricted_role);
            $cleanIds = array_column($allowedStudents, 'id');
            if (empty($cleanIds)) {
                echo json_encode(['status' => 'error', 'message' => 'No eligible students selected within your assigned programs.']);
                exit;
            }
        }

        // Store selected IDs in session temporarily
        $_SESSION['promotion_selected_ids'] = $cleanIds;
        echo json_encode([
            'status' => 'success',
            'message' => count($cleanIds) . ' student(s) selected.',
            'count' => count($cleanIds),
            'redirect' => getCleanModuleRoute('promotion_management.php')
        ]);
        exit;
    }

    // Action B: Fetch Configured Sections for a Class
    if ($action === 'get_sections') {
        $className = trim((string)($_POST['class_name'] ?? ''));
        $sections = $promotionService->getConfiguredSectionsForClass($className);
        echo json_encode([
            'status' => 'success',
            'class_name' => $className,
            'sections' => $sections
        ]);
        exit;
    }

    // Action C: Preview Matched Students based on Source Filters
    if ($action === 'preview_students') {
        $filters = [
            'session_id' => $_POST['session_id'] ?? '',
            'class_name' => trim((string)($_POST['class_name'] ?? '')),
            'section' => trim((string)($_POST['section'] ?? '')),
            'technology_id' => !empty($_POST['technology_id']) ? (int)$_POST['technology_id'] : 0,
            'status' => trim((string)($_POST['status'] ?? 'active')),
            'search' => trim((string)($_POST['search'] ?? ''))
        ];

        if (!empty($_POST['student_ids']) && is_array($_POST['student_ids'])) {
            $filters['student_ids'] = array_filter(array_map('intval', $_POST['student_ids']), fn($id) => $id > 0);
        }

        $students = $promotionService->previewStudents($filters, $user_tech_ids, $is_restricted_role);
        echo json_encode([
            'status' => 'success',
            'count' => count($students),
            'students' => $students
        ]);
        exit;
    }

    // Action D: Execute Promotion / Transition (State Mutating)
    if ($action === 'apply_promotion') {
        $verifyCsrf();

        $studentIds = $_POST['student_ids'] ?? [];
        if (!is_array($studentIds)) {
            $studentIds = explode(',', (string)$studentIds);
        }

        $actionType = trim((string)($_POST['action_type'] ?? 'promote'));
        if ($actionType === 'readmit' && !checkPermission('readmit_student') && !$is_admin_role) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Readmit Student permission is required for this action.']);
            exit;
        }
        $targetClass = trim((string)($_POST['target_class'] ?? ''));
        $targetSection = trim((string)($_POST['target_section'] ?? ''));
        $targetSessionId = !empty($_POST['target_session']) ? (int)$_POST['target_session'] : null;

        $result = $promotionService->applyPromotion(
            $studentIds,
            $actionType,
            $targetClass,
            $targetSection,
            $targetSessionId,
            $email,
            $user_tech_ids,
            $is_restricted_role,
            trim((string)($_POST['completion_date'] ?? '')) ?: null,
            trim((string)($_POST['completion_remarks'] ?? ''))
        );

        echo json_encode($result);
        exit;
    }

    // Action E: Fetch Promotion Audit Logs / History
    if ($action === 'get_history') {
        $limit = !empty($_POST['limit']) ? (int)$_POST['limit'] : 100;
        $history = $promotionService->getPromotionHistory($limit, $user_tech_ids, $is_restricted_role);
        echo json_encode([
            'status' => 'success',
            'count' => count($history),
            'history' => $history
        ]);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Unknown action requested.']);
    exit;
}

// -------------------------------------------------------------
// 2. PAGE VIEW ORCHESTRATION (GET)
// -------------------------------------------------------------
enforceCleanAppRoute('promotion_management.php');

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Load source filter options & target configuration options via Service Layer
$sourceOptions = $promotionService->getSourceFilterOptions($user_tech_ids, $is_restricted_role);
$targetOptions = $promotionService->getTargetConfigOptions();

// Check if preloaded students exist from Students page launch
$preloadedStudents = [];
$preloadedIds = [];
$initialSourceClass = '';
$initialSourceSection = '';
$initialSourceSession = $active_session_id;

if (!empty($_SESSION['promotion_selected_ids']) && is_array($_SESSION['promotion_selected_ids'])) {
    $launcherIds = array_filter(array_map('intval', $_SESSION['promotion_selected_ids']), fn($id) => $id > 0);
    unset($_SESSION['promotion_selected_ids']); // Clear immediately so subsequent direct visits start clean

    if (!empty($launcherIds)) {
        $preloadedStudents = $promotionService->getStudentsByIds($launcherIds, $user_tech_ids, $is_restricted_role);
        $preloadedIds = array_column($preloadedStudents, 'id');

        // Detect if all preloaded students share a common class/section/session
        if (!empty($preloadedStudents)) {
            $firstStudent = $preloadedStudents[0];
            $sameClass = true;
            $sameSection = true;
            $sameSession = true;

            foreach ($preloadedStudents as $st) {
                if ($st['class_name'] !== $firstStudent['class_name']) $sameClass = false;
                if ($st['section'] !== $firstStudent['section']) $sameSection = false;
                if ($st['session_id'] !== $firstStudent['session_id']) $sameSession = false;
            }

            if ($sameClass) $initialSourceClass = $firstStudent['class_name'];
            if ($sameSection) $initialSourceSection = $firstStudent['section'];
            if ($sameSession && $firstStudent['session_id']) $initialSourceSession = $firstStudent['session_id'];
        }
    }
}

// Render Presentation View Layout
require_once __DIR__ . '/views/promotion_management/index_layout.php';
ob_end_flush();
