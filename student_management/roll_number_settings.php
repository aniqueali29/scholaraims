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
require_once(__DIR__ . '/../includes/security.php');

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Session expired. Please log in again.']);

require_once(__DIR__ . '/../includes/app_context.php');
require_once(__DIR__ . '/../includes/RollNumberService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage = checkPermission('roll_number_settings');
if (!$can_manage) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access Denied: Insufficient permissions for Roll Number & Shift.']);
        exit;
    }
    http_response_code(403);
    die("Access Denied: Insufficient permissions.");
}

$canManageShifts = hasInstitutionWideAcademicScopeForRole($user_role);
$rollService = new RollNumberService($conn, $institution_id, (int)($_SESSION['user_id'] ?? 0));

// Handle AJAX POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? '';

    // Verify CSRF for mutating actions
    if (in_array($action, ['save_config', 'save_technology_codes', 'reset_sequence', 'save_academic_shifts'], true)) {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
            echo json_encode(['success' => false, 'message' => 'Invalid or expired CSRF security token.']);
            exit;
        }
    }

    if ($action === 'save_academic_shifts') {
        if (!$canManageShifts) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Institution-wide academic access is required to edit shifts.']);
            exit;
        }
        try {
            $rows = json_decode((string)($_POST['catalog'] ?? '[]'), true, 8, JSON_THROW_ON_ERROR);
            $result = AcademicShiftService::save($conn, $institution_id, $rows, (string)($_SESSION['email'] ?? ''),
                (string)($_POST['removed'] ?? ''), (string)($_POST['revision'] ?? ''));
            if ($result['status'] === 'success') {
                $result['shifts'] = AcademicShiftService::catalog($conn, $institution_id);
                $result['studentCounts'] = AcademicShiftService::studentCounts($conn, $institution_id);
                $result['revision'] = AcademicShiftService::revision($result['shifts']);
            }
        } catch (Throwable $e) {
            $result = ['status' => 'error', 'message' => 'Could not save shifts. Reload and try again.'];
        }
        echo json_encode($result);
        exit;
    }

    if ($action === 'preview') {
        $template = trim($_POST['template'] ?? '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}');
        $padding = max(1, min(6, intval($_POST['padding'] ?? 1)));
        $previewSeq = max(1, intval($_POST['preview_seq'] ?? 1));
        $config = [
            'default_program_code' => trim($_POST['default_program_code'] ?? 'GEN'),
            'shift_template_map' => $_POST['shift_template_map'] ?? '',
            'shift_code_map' => $_POST['shift_code_map'] ?? '',
            'admission_type_code_map' => $_POST['admission_type_code_map'] ?? '',
            'class_code_map' => $_POST['class_code_map'] ?? '',
            'old_roll_template' => trim($_POST['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}'),
            'old_roll_template_direct' => trim($_POST['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}')
        ];
        $context = [
            'technology_id'  => intval($_POST['technology_id'] ?? 0),
            'tech_code'      => trim($_POST['tech_code'] ?? 'GEN'),
            'program_code'   => trim($_POST['program_code'] ?? $_POST['default_program_code'] ?? 'GEN'),
            'class_name'     => trim($_POST['class_name'] ?? '1st Year'),
            'shift'          => trim($_POST['shift'] ?? 'Morning'),
            'admission_type' => trim($_POST['admission_type'] ?? 'regular'),
            'section'        => trim($_POST['section'] ?? 'A'),
            'session_id'     => intval($_POST['session_id'] ?? 0)
        ];

        $config['format_template'] = $template;
        if ($error = RollNumberService::templateError($template)) {
            echo json_encode(['success' => false, 'message' => $error]);
            exit;
        }
        $preview = $rollService->previewRollNumber($template, $context, $padding, $previewSeq, $config);
        $oldPreview = $rollService->previewOldRollNumber($context, $padding, $previewSeq, $config);
        echo json_encode(['success' => true, 'preview' => $preview, 'old_preview' => $oldPreview]);
        exit;
    }

    if ($action === 'save_config') {
        $res = $rollService->saveConfiguration($_POST);
        echo json_encode($res);
        exit;
    }

    if ($action === 'save_technology_codes') {
        $res = $rollService->updateTechnologyCodes($_POST['technology_codes'] ?? []);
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
            'tech_code'      => trim($_POST['tech_code'] ?? 'GEN'),
            'program_code'   => trim($_POST['program_code'] ?? $_POST['default_program_code'] ?? 'GEN'),
            'class_name'     => trim($_POST['class_name'] ?? '1st Year'),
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
require_once __DIR__ . '/../includes/AcademicClassService.php';
$rollClasses = (new AcademicClassService($conn, $institution_id))->getActiveClasses();
$shiftCatalog = AcademicShiftService::catalog($conn, $institution_id);
$shiftStudentCounts = $canManageShifts ? AcademicShiftService::studentCounts($conn, $institution_id) : [];
$shiftCodes = AcademicShiftService::codes($shiftCatalog);
$activeShifts = array_keys(array_filter($shiftCatalog, fn($row) => $row['active']));

// Fetch dropdown options and sequence state via service
$technologies = $rollService->getTechnologiesForDropdown();
$sessions = $rollService->getAcademicSessions();
$activeSequences = $rollService->getActiveSequences(30);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Render Presentation View Layout
require_once(__DIR__ . '/views/settings/roll_number_settings_layout.php');
ob_end_flush();
