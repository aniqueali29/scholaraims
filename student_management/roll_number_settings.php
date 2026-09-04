<?php
/**
 * ScholarAIMS - Customizable Roll Numbering & Lateral Admission Settings Controller
 * Orchestrator Controller & AJAX Endpoint
 * Implements reverse-engineered FoxPro logic (creat_old_roll_no.scx & direct2ndyear.scx)
 */

ob_start();

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../includes/security_headers.php');
include(__DIR__ . '/../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }
    header("Location: ../auth/login.php");
    exit;
}

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/security.php');
require_once(__DIR__ . '/../includes/RollNumberService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage = checkPermission('admissions') || checkPermission('student_management') || in_array($user_role, ['admin', 'institution_admin'], true);
if (!$can_manage) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Roll Number Settings.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

$rollService = new RollNumberService($conn, $institution_id);

// Handle AJAX POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? '';

    // Verify CSRF for mutating actions
    if (in_array($action, ['save_config', 'reset_sequence'], true)) {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
            echo json_encode(['success' => false, 'message' => 'Invalid or expired CSRF security token.']);
            exit;
        }
    }

    if ($action === 'preview') {
        $template = trim($_POST['template'] ?? '{YEAR_2}-DAE-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}');
        $padding = max(1, min(6, intval($_POST['padding'] ?? 1)));
        $previewSeq = max(1, intval($_POST['preview_seq'] ?? 1));
        $context = [
            'technology_id'  => intval($_POST['technology_id'] ?? 0),
            'tech_code'      => trim($_POST['tech_code'] ?? 'MEC'),
            'program_code'   => trim($_POST['program_code'] ?? 'DAE'),
            'shift'          => trim($_POST['shift'] ?? 'Morning'),
            'admission_type' => trim($_POST['admission_type'] ?? 'regular'),
            'section'        => trim($_POST['section'] ?? 'A'),
            'session_id'     => intval($_POST['session_id'] ?? 0)
        ];

        $preview = $rollService->previewRollNumber($template, $context, $padding, $previewSeq);
        echo json_encode(['success' => true, 'preview' => $preview]);
        exit;
    }

    if ($action === 'save_config') {
        $res = $rollService->saveConfiguration($_POST);
        echo json_encode($res);
        exit;
    }

    if ($action === 'reset_sequence') {
        $configId = intval($_POST['config_id'] ?? 0);
        $scopeKey = !empty($_POST['scope_key']) ? trim($_POST['scope_key']) : null;
        $res = $rollService->resetSequence($configId, $scopeKey);
        echo json_encode(['success' => $res, 'message' => $res ? 'Sequence counter successfully reset.' : 'Failed to reset sequence counter.']);
        exit;
    }

    if ($action === 'test_generate') {
        $configId = !empty($_POST['config_id']) ? intval($_POST['config_id']) : null;
        $context = [
            'technology_id'  => intval($_POST['technology_id'] ?? 0),
            'tech_code'      => trim($_POST['tech_code'] ?? 'MEC'),
            'program_code'   => trim($_POST['program_code'] ?? 'DAE'),
            'shift'          => trim($_POST['shift'] ?? 'Morning'),
            'admission_type' => trim($_POST['admission_type'] ?? 'regular'),
            'section'        => trim($_POST['section'] ?? 'A'),
            'session_id'     => intval($_POST['session_id'] ?? 0)
        ];
        $res = $rollService->generateRollNumber($context, $configId, false);
        echo json_encode($res);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action requested.']);
    exit;
}

// Fetch data for view presentation
$configurations = $rollService->getConfigurations();
$defaultConfig = $rollService->getDefaultConfiguration();

// Fetch technologies for preview dropdowns
$technologies = [];
$tStmt = $conn->prepare("SELECT t.id, t.name, t.code, d.name as dept_name 
                         FROM technologies t 
                         JOIN departments d ON d.id = t.dept_id 
                         WHERE d.institution_id = ? 
                         ORDER BY t.name ASC");
if ($tStmt) {
    $tStmt->bind_param("i", $institution_id);
    $tStmt->execute();
    $technologies = $tStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tStmt->close();
}

// Fetch academic sessions
$sessions = [];
$sessStmt = $conn->prepare("SELECT id, name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC");
if ($sessStmt) {
    $sessStmt->bind_param("i", $institution_id);
    $sessStmt->execute();
    $sessions = $sessStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $sessStmt->close();
}

// Active sequence states
$activeSequences = [];
$seqStmt = $conn->prepare("SELECT s.*, c.name as config_name 
                           FROM roll_number_sequences s 
                           JOIN roll_number_configurations c ON c.id = s.config_id 
                           WHERE s.institution_id = ? 
                           ORDER BY s.updated_at DESC LIMIT 30");
if ($seqStmt) {
    $seqStmt->bind_param("i", $institution_id);
    $seqStmt->execute();
    $activeSequences = $seqStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $seqStmt->close();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Render Presentation View Layout
require_once(__DIR__ . '/views/settings/roll_number_settings_layout.php');
ob_end_flush();
