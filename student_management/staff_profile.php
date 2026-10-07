<?php
/**
 * ScholarAIMS - Staff & Faculty 360° Profile Studio Controller (Step 51 Refactored)
 * Unified thin controller handling both Personal Profile Studio and Staff HR Dossier.
 * Delegates presentation layout shell to views/staff/profile_layout.php.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/StaffProfileService.php');
require_once('../includes/StaffService.php');
require_once('../includes/AuditEventService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Unauthorized']);

// Redirect GET requests to App Shell if accessed directly in the browser
if (!$isAjax && !defined('APP_SHELL_LOADED') && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $targetParam = isset($_GET['id']) ? '&id=' . (int)$_GET['id'] : '';
    $profileTokenParam = isset($_GET['profile_token']) ? '&profile_token=' . urlencode((string)$_GET['profile_token']) : '';
    $focusParam  = isset($_GET['focus']) ? '&focus=' . urlencode((string)$_GET['focus']) : '';
    header("Location: index.php?module=staff_profile.php" . $targetParam . $profileTokenParam . $focusParam);
    exit;
}

$institution    = requireInstitutionApproval($conn, getLoginUrl());
$institution_id = (int)$institution['id'];
$current_uid    = (int)$_SESSION['user_id'];
$admin_email    = $_SESSION['email'] ?? '';

// Determine target user and view mode
$target_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : $current_uid);
$isSelf    = ($target_id === $current_uid);
$profile_token = trim((string)($_POST['profile_token'] ?? ($_GET['profile_token'] ?? '')));

// If viewing another staff member's dossier, verify permissions
if (!$isSelf && !checkPermission('staff_management')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: Staff Management permission required.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view other staff dossiers.</div>");
}

if (!$isSelf && !StaffService::verifyStaffProfileToken($target_id, $institution_id, $profile_token)) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Staff profile link is invalid or expired. Please open the dossier from Staff Directory.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Staff profile link is invalid or expired. Please open the dossier from Staff Directory.</div>");
}

// Ensure CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Handle AJAX Avatar Upload (Self or Authorized Admin) ───────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Invalid security token.']));
    }
    if (!$isSelf) {
        if (!checkPermission('staff_management')) {
            http_response_code(403);
            exit(json_encode(['success' => false, 'message' => 'Permission denied: Staff Management permission required.']));
        }
        if (!StaffService::verifyStaffProfileToken($target_id, $institution_id, $profile_token)) {
            http_response_code(403);
            exit(json_encode(['success' => false, 'message' => 'Staff profile link is invalid or expired. Please open the dossier from Staff Directory.']));
        }
    }
    $res = StaffProfileService::uploadAvatar($conn, $target_id, $institution_id, $_FILES['avatar'] ?? [], $admin_email);
    exit(json_encode($res));
}

// ── Handle Profile Update (Self only) ──────────────────────────
$feedback = null;
if ($isSelf && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $feedback = ['type' => 'error', 'message' => 'Invalid security token. Please refresh.'];
    } else {
        $res = StaffProfileService::updateProfile($conn, $current_uid, $institution_id, $_POST, $admin_email);
        $feedback = ['type' => $res['success'] ? 'success' : 'error', 'message' => $res['message']];
    }
}

// ── Handle Password Change (Self only) ─────────────────────────
if ($isSelf && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $feedback = ['type' => 'error', 'message' => 'Invalid security token. Please refresh.'];
    } else {
        $res = StaffProfileService::changePassword($conn, $current_uid, $institution_id, $_POST, $admin_email);
        $feedback = ['type' => $res['success'] ? 'success' : 'error', 'message' => $res['message']];
    }
}

// ── Handle CSV Export (Dossier Mode) ───────────────────────────
if (!$isSelf && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export_csv') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die('<div class="alert alert-danger">Security Verification Failed (CSRF). Export denied.</div>');
    }

    $staff = StaffProfileService::getProfileData($conn, $target_id, $institution_id);
    if ($staff) {
        $auditService = new AuditEventService($conn);
        $auditService->record([
            'institution_id' => $institution_id,
            'actor_user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            'actor_email' => $admin_email,
            'action_code' => 'STAFF_DOSSIER_EXPORTED',
            'module' => 'staff',
            'target_type' => 'staff',
            'target_id' => (string)$staff['id'],
            'target_label' => $staff['name'],
            'outcome' => 'success',
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Exported full HR dossier for staff: {$staff['name']} (ID: {$staff['id']})",
            'metadata' => [
                'staff_id' => (int)$staff['id'],
                'staff_name' => $staff['name'],
                'staff_role' => $staff['role'] ?? null,
            ],
        ]);
        if (function_exists('logAdminAction')) {
            logAdminAction($conn, $institution_id, $admin_email, "HR_DOSSIER_EXPORT", "Exported full HR record for: " . $staff['name'] . " (ID: " . $staff['id'] . ")");
        }

        $safe_name = preg_replace('/[^a-zA-Z0-9]/', '_', $staff['name']);
        $filename = "HR_Record_" . $safe_name . "_" . date('Y-m-d') . ".csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');

        $raw_cnic = $staff['cnic'] ?? 'N/A';
        $raw_bank = $staff['bank_account'] ?? 'N/A';

        fputcsv($output, ['HR DOSSIER RECORD', '', 'Generated On:', date('Y-m-d H:i:s')]);
        fputcsv($output, []);
        fputcsv($output, ['Field', 'Details']);
        fputcsv($output, ['Full Name', $staff['name']]);
        fputcsv($output, ['System Role', $staff['role']]);
        fputcsv($output, ['Designation', $staff['designation'] ?: 'Faculty Member']);
        fputcsv($output, ['Joined Date', $staff['joining_date'] ?: $staff['created_at']]);
        fputcsv($output, ['CNIC / Identity', $raw_cnic]);
        fputcsv($output, ['Email', $staff['email']]);
        fputcsv($output, ['Phone', $staff['phone'] ?: 'N/A']);
        fputcsv($output, ['Gender', $staff['gender'] ?: 'N/A']);
        fputcsv($output, ['Birth Date', $staff['dob'] ?: 'N/A']);
        fputcsv($output, ['Address', $staff['address'] ?: 'N/A']);
        fputcsv($output, ['Base Salary', (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : '$') . ' ' . ($staff['base_salary'] ?? '0.00')]);
        fputcsv($output, ['Bank Account', $raw_bank]);
        fputcsv($output, ['Permissions', $staff['permissions'] ?: 'N/A']);
        fputcsv($output, ['Academic Qualifications', $staff['qualifications'] ?: 'N/A']);
        fputcsv($output, ['Subject Expertise', $staff['subjects'] ?: 'N/A']);
        fputcsv($output, ['Emergency Contact', $staff['emergency_contact'] ?: 'N/A']);
        
        fclose($output);
        exit();
    }
}

// ── Fetch Profile Data ────────────────────────────────────────
$user = StaffProfileService::getProfileData($conn, $target_id, $institution_id, $institution);
if (!$user) {
    http_response_code(404);
    die("<div class='alert alert-danger m-4'>Staff profile record not found or access restricted.</div>");
}

// Prepare Dossier Variables
$staff = $user;
$staff_id = $target_id;
$staff_profile_token = !$isSelf ? StaffService::getStaffProfileToken($staff_id, $institution_id) : '';
$permsList = $user['permissions_list'] ?? [];
$permsCount = count(array_filter($permsList, fn($p) => !empty($p['has_access'])));

$joining_date_val = $staff['joining_date'] ?? '';
$experience = "N/A";
if (!empty($joining_date_val)) {
    try {
        $joining_date = new DateTime($joining_date_val);
        $today = new DateTime();
        $diff = $today->diff($joining_date);
        $experience = ($diff->y > 0 ? $diff->y . 'y ' : '') . $diff->m . 'm';
    } catch (Exception $e) {
        $experience = "Invalid Date";
    }
}

// ── Render Presentation Layout Shell ──────────────────────────
require __DIR__ . '/views/staff/profile_layout.php';
