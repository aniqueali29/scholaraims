<?php
/**
 * ScholarAIMS - Student Credentials & Security Policy Settings Controller
 * Orchestrator Controller & AJAX Gateway
 */

ob_start();

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security_headers.php');
include(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/url_helpers.php');

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Session expired. Please log in again.']);

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/StudentCredentialService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';
$admin_email = $_SESSION['email'] ?? 'system@scholaraims';

// Permission check (Dedicated sensitive permission or institution administrator)
$can_manage = in_array($user_role, ['admin', 'institution_admin', 'super_admin'], true) 
    || checkPermission('student_credentials');

if (!$can_manage) {
    if ($isAjax) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Student Credentials.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

if (($_GET['action'] ?? '') !== 'print_slips') {
    enforceCleanAppRoute('student_credential_settings.php');
}

$credService = new StudentCredentialService($conn, $institution_id);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Preview Pattern (Live Sandbox)
    if ($action === 'preview_pattern') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $res = $credService->previewPattern($_POST);
        echo json_encode($res);
        exit;
    }

    // CSRF verification for mutating operations
    if (in_array($action, ['save_settings', 'single_reset', 'batch_reset'], true)) {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid or expired security token. Please refresh the page.']);
            exit;
        }
    }

    // 2. Save Policy Settings
    if ($action === 'save_settings') {
        $res = $credService->saveSettings($_POST, $admin_email);
        if ($isAjax) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode($res);
            exit;
        }
        $_SESSION['toast_message'] = $res['message'];
        $_SESSION['toast_type'] = $res['status'] === 'success' ? 'success' : 'danger';
        header("Location: " . getCleanModuleRoute('student_credential_settings.php'));
        exit;
    }

    // 3. Single Student Password Reset
    if ($action === 'single_reset') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $sid = intval($_POST['student_id'] ?? 0);
        $custom = trim((string)($_POST['custom_password'] ?? ''));
        $usePattern = !empty($_POST['use_pattern']);
        $res = $credService->resetStudentPassword($sid, $custom, $usePattern, $admin_email);

        if (($res['status'] ?? '') === 'success') {
            if (!isset($_SESSION['sc_recent_resets']) || !is_array($_SESSION['sc_recent_resets'])) {
                $_SESSION['sc_recent_resets'] = [];
            }
            $_SESSION['sc_recent_resets'][$sid] = [
                'password'   => $res['password'] ?? '',
                'username'   => $res['username'] ?? '',
                'timestamp'  => time(),
                'is_custom'  => !empty($custom)
            ];
            $res['print_url'] = 'student_credential_settings.php?action=print_slips&student_id=' . $sid;
        }

        echo json_encode($res);
        exit;
    }

    // 4. Batch Reset & Optional Direct CSV Export / Print Slips
    if ($action === 'batch_reset') {
        $overridePass = trim((string)($_POST['override_password'] ?? ''));
        $res = $credService->batchResetCredentials($_POST, $overridePass, $admin_email);

        if (($res['status'] ?? '') === 'success') {
            if (!isset($_SESSION['sc_recent_resets']) || !is_array($_SESSION['sc_recent_resets'])) {
                $_SESSION['sc_recent_resets'] = [];
            }
            $batchKey = bin2hex(random_bytes(16));
            $slips = $res['slips'] ?? [];
            foreach ($slips as $sl) {
                if (!empty($sl['id'])) {
                    $_SESSION['sc_recent_resets'][(int)$sl['id']] = [
                        'password'  => $sl['password'] ?? '',
                        'username'  => $sl['username'] ?? '',
                        'timestamp' => time()
                    ];
                }
            }
            $_SESSION['sc_print_batch'] = [
                'key'       => $batchKey,
                'slips'     => $slips,
                'timestamp' => time()
            ];
            $res['print_key'] = $batchKey;
            $res['print_url'] = 'student_credential_settings.php?action=print_slips&batch=' . $batchKey;
        }

        if (!empty($_POST['download_csv']) && ($res['status'] ?? '') === 'success' && !empty($res['csv'])) {
            while (ob_get_level()) ob_end_clean();
            $filename = 'Student_Credentials_' . date('Y-m-d_His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo "\xEF\xBB\xBF"; // UTF-8 BOM
            echo $res['csv'];
            exit;
        }

        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }

    // 5. Search Students (AJAX)
    if ($action === 'search_students') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        $q = trim((string)($_POST['query'] ?? ''));
        $list = $credService->searchStudentCredentials($q, 30);
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit;
    }
}

// GET Handling: Print Slips View (STRICTLY READ-ONLY - NO PASSWORD MUTATIONS)
if (($_GET['action'] ?? '') === 'print_slips') {
    $singleId = intval($_GET['student_id'] ?? 0);
    $batchKey = trim((string)($_GET['batch'] ?? ''));
    $slips = [];
    $settings = $credService->getSettings();
    $now = time();

    // 1. Check Session Print Batch (From recent POST batch reset with exact generated passwords)
    if (!empty($batchKey) && !empty($_SESSION['sc_print_batch']) && is_array($_SESSION['sc_print_batch'])) {
        if (hash_equals((string)($_SESSION['sc_print_batch']['key'] ?? ''), $batchKey) && ($now - (int)($_SESSION['sc_print_batch']['timestamp'] ?? 0)) < 1800) {
            $slips = $_SESSION['sc_print_batch']['slips'] ?? [];
        }
    }

    // 2. Single Student Slip
    if (empty($slips) && $singleId > 0) {
        $sStmt = $conn->prepare("
            SELECT s.id, s.name, s.roll_no, s.class_name, s.section, s.username, s.dob,
                   u.force_password_change, u.password AS password_hash,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            LEFT JOIN users u ON u.institution_id = s.institution_id AND (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email))
            WHERE s.id = ? AND s.institution_id = ?
            LIMIT 1
        ");
        if ($sStmt) {
            $sStmt->bind_param("ii", $singleId, $institution_id);
            $sStmt->execute();
            $row = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();
            if ($row) {
                $displayPassword = '';
                // Check recent session reset first (exact password just generated)
                if (isset($_SESSION['sc_recent_resets'][$singleId]) && ($now - (int)($_SESSION['sc_recent_resets'][$singleId]['timestamp'] ?? 0)) < 1800) {
                    $displayPassword = $_SESSION['sc_recent_resets'][$singleId]['password'];
                } elseif ((int)($row['force_password_change'] ?? 1) === 1 && in_array($settings['password_pattern'], ['prefix_roll', 'roll_number', 'dob', 'fixed'], true)) {
                    $displayPassword = $credService->generateDefaultPassword($row, $settings);
                } else {
                    $displayPassword = '•••••••• (Private / Set by Student)';
                }

                $slips[] = [
                    'id'               => $row['id'],
                    'name'             => $row['name'],
                    'roll_no'          => $row['roll_no'],
                    'class_name'       => $row['class_name'],
                    'section'          => $row['section'],
                    'username'         => $row['username'],
                    'password'         => $displayPassword,
                    'institution_name' => $row['institution_name'] ?? ($institution['name'] ?? 'ScholarAIMS Academy'),
                    'force_change'     => (int)($row['force_password_change'] ?? $settings['force_password_change']),
                ];
            }
        }
    }

    // 3. Filter-based Read-Only Batch Slips (Without mutating any student passwords)
    if (empty($slips) && empty($singleId) && empty($batchKey)) {
        $where = ["s.institution_id = ?"];
        $params = [$institution_id];
        $types = "i";

        if (!empty($_GET['session_id'])) {
            $where[] = "s.session_id = ?";
            $params[] = intval($_GET['session_id']);
            $types .= "i";
        }
        if (!empty($_GET['technology_id'])) {
            $where[] = "s.technology_id = ?";
            $params[] = intval($_GET['technology_id']);
            $types .= "i";
        }
        if (!empty($_GET['class_name'])) {
            $where[] = "s.class_name = ?";
            $params[] = trim($_GET['class_name']);
            $types .= "s";
        }
        if (!empty($_GET['section'])) {
            $where[] = "s.section = ?";
            $params[] = trim($_GET['section']);
            $types .= "s";
        }
        if (!empty($_GET['status'])) {
            $where[] = "s.status = ?";
            $params[] = trim($_GET['status']);
            $types .= "s";
        } else {
            $where[] = "s.status IN ('active', 'pending_payment')";
        }

        $sql = "
            SELECT s.id, s.name, s.roll_no, s.class_name, s.section, s.username, s.dob,
                   u.force_password_change, u.password AS password_hash,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            LEFT JOIN users u ON u.institution_id = s.institution_id AND (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email))
            WHERE " . implode(" AND ", $where) . "
            ORDER BY s.roll_no ASC
            LIMIT 500
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $sid = (int)$row['id'];
                $displayPassword = '';
                if (isset($_SESSION['sc_recent_resets'][$sid]) && ($now - (int)($_SESSION['sc_recent_resets'][$sid]['timestamp'] ?? 0)) < 1800) {
                    $displayPassword = $_SESSION['sc_recent_resets'][$sid]['password'];
                } elseif ((int)($row['force_password_change'] ?? 1) === 1 && in_array($settings['password_pattern'], ['prefix_roll', 'roll_number', 'dob', 'fixed'], true)) {
                    $displayPassword = $credService->generateDefaultPassword($row, $settings);
                } else {
                    $displayPassword = '•••••••• (Private / Set by Student)';
                }

                $slips[] = [
                    'id'               => $row['id'],
                    'name'             => $row['name'],
                    'roll_no'          => $row['roll_no'],
                    'class_name'       => $row['class_name'],
                    'section'          => $row['section'],
                    'username'         => $row['username'],
                    'password'         => $displayPassword,
                    'institution_name' => $row['institution_name'] ?? ($institution['name'] ?? 'ScholarAIMS Academy'),
                    'force_change'     => (int)($row['force_password_change'] ?? $settings['force_password_change']),
                ];
            }
            $stmt->close();
        }
    }

    require_once(__DIR__ . '/views/settings/student_credentials/print_slips.php');
    exit;
}

// Prepare Data for Presentation Layout
$settings = $credService->getSettings();

// Load sessions
$sessions = [];
$sessionsQuery = $conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
if ($sessionsQuery) {
    $sessionsQuery->bind_param("i", $institution_id);
    $sessionsQuery->execute();
    $sessionsRes = $sessionsQuery->get_result();
    while ($row = $sessionsRes->fetch_assoc()) {
        $sessions[] = $row;
    }
    $sessionsQuery->close();
}

// Load technologies (scoped through departments)
$technologies = [];
$techQuery = $conn->prepare("
    SELECT t.id, t.name, t.code 
    FROM technologies t 
    JOIN departments d ON d.id = t.dept_id 
    WHERE d.institution_id = ? 
    ORDER BY t.name ASC
");
if ($techQuery) {
    $techQuery->bind_param("i", $institution_id);
    $techQuery->execute();
    $techRes = $techQuery->get_result();
    while ($row = $techRes->fetch_assoc()) {
        $technologies[] = $row;
    }
    $techQuery->close();
}

// Load distinct classes & sections
$classList = [];
$classQuery = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' ORDER BY class_name ASC");
if ($classQuery) {
    $classQuery->bind_param("i", $institution_id);
    $classQuery->execute();
    $cRes = $classQuery->get_result();
    while ($row = $cRes->fetch_assoc()) {
        $classList[] = $row['class_name'];
    }
    $classQuery->close();
}

$sectionList = [];
$secQuery = $conn->prepare("SELECT DISTINCT section FROM students WHERE institution_id = ? AND section != '' ORDER BY section ASC");
if ($secQuery) {
    $secQuery->bind_param("i", $institution_id);
    $secQuery->execute();
    $sRes = $secQuery->get_result();
    while ($row = $sRes->fetch_assoc()) {
        $sectionList[] = $row['section'];
    }
    $secQuery->close();
}

// Initial student roster
$initialStudents = $credService->searchStudentCredentials('', 15);

// Sample preview data
$previewData = $credService->previewPattern($settings);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/settings/student_credentials_layout.php');
