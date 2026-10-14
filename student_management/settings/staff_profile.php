<?php
/**
 * ScholarAIMS - Staff & Faculty HR Dossier Profile Controller
 * Part of ScholarAIMS ERP Architectural Modernization (optimized.md)
 */

require_once('../../includes/security_headers.php');
require_once('../../includes/session_config.php');
require_once('../../includes/security.php');
require_once('../../connection/db_config.php');
require_once('../../includes/app_context.php');
require_once('../../includes/StaffProfileService.php');
require_once('../../includes/StaffService.php');
require_once('../../includes/AuditEventService.php');

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Unauthorized']);

if (!checkPermission('staff_management')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied']));
    }
    header("Location: ../../index.php"); 
    exit();
}

$institution    = requireInstitutionApproval($conn, getLoginUrl());
$institution_id = (int)$institution['id'];
$staff_id       = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$profile_token  = trim((string)($_GET['profile_token'] ?? ''));

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!StaffService::verifyStaffProfileToken($staff_id, $institution_id, $profile_token)) {
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Staff profile link is invalid or expired. Please open the dossier from Staff Directory.</div></div>';
    exit;
}

$staff_profile_token = StaffService::getStaffProfileToken($staff_id, $institution_id);

// Fetch Staff Data via Service Layer
$staff = StaffService::getStaffProfile($conn, $staff_id, $institution_id);

if (!$staff) {
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Staff member not found or access restricted.</div></div>';
    exit;
}

// Resolve Avatar URL
$email_hash = md5($staff['email']);
$avatar_dir_abs = __DIR__ . '/../../uploads/avatars/';
$avatarFiles = glob($avatar_dir_abs . $email_hash . '.*');
$avatarSrc = '';
$fallbackAvatarSrc = '';
$hasCustomAvatar = false;

$appBase = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/scholaraims/';
if (!empty($staff['profile_photo'])) {
    $staffPhoto = basename((string)$staff['profile_photo']);
    $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none', 'default_staff.png', 'placeholder.png'], true);
    $avatarAbs = __DIR__ . '/../../uploads/avatars/' . $staffPhoto;
    $legacyAbs = __DIR__ . '/../../uploads/' . $staffPhoto;
    if (!$isPlaceholderPhoto && (is_file($avatarAbs) || is_file($legacyAbs))) {
        $v = is_file($avatarAbs) ? filemtime($avatarAbs) : filemtime($legacyAbs);
        $avatarSrc = $appBase . 'api/view_avatar.php?user_id=' . $staff_id . '&v=' . rawurlencode((string)$v);
        $hasCustomAvatar = true;
    }
}
if (empty($avatarSrc) && !empty($avatarFiles)) {
    $avatarSrc = $appBase . 'api/view_avatar.php?user_id=' . $staff_id . '&v=' . time();
    $hasCustomAvatar = true;
}
foreach (['logo_small_path', 'logo_path'] as $logoKey) {
    if (!empty($institution[$logoKey])) {
        $logoRel = ltrim((string)$institution[$logoKey], '/\\');
        $logoAbs = __DIR__ . '/../../' . $logoRel;
        if (is_file($logoAbs)) {
            $fallbackAvatarSrc = '../' . $logoRel . '?v=' . filemtime($logoAbs);
            break;
        }
    }
}
if (empty($avatarSrc)) {
    $avatarSrc = $fallbackAvatarSrc;
}
$staff['avatar_url'] = $avatarSrc;
$staff['fallback_avatar_url'] = $fallbackAvatarSrc;
$staff['has_custom_photo'] = $hasCustomAvatar;

// CSV Export Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export_csv') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die('<div class="alert alert-danger">Security Verification Failed (CSRF). Export denied.</div>');
    }

    $auditService = new AuditEventService($conn);
    $auditService->record([
        'institution_id' => $institution_id,
        'actor_user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        'actor_email' => (string)($_SESSION['email'] ?? ''),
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
        logAdminAction($conn, $institution_id, $_SESSION['email'], "HR_DOSSIER_EXPORT", "Exported full HR record for: " . $staff['name'] . " (ID: " . $staff['id'] . ")");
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

// Experience Calculation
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

// Permissions Matrix
$rawPerms = !empty($staff['permissions']) ? explode(',', (string)$staff['permissions']) : [];
$rawPerms = array_map('trim', $rawPerms);
$permsList = StaffProfileService::getPermissionMatrix($rawPerms);
$permsCount = count(array_filter($permsList, fn($p) => !empty($p['has_access'])));

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($staff['name']) ?> - HR Dossier - ScholarAims</title>
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/student_owner_portal.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="../assets/css/app_shell.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="../assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="../assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<link rel="stylesheet" href="assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">

<div class="sp-container">
    <!-- Top Back & Export Actions Partial -->
    <?php include(__DIR__ . '/../views/staff/dossier/header_actions.php'); ?>

    <!-- Hero Dossier Banner Partial -->
    <?php include(__DIR__ . '/../views/staff/dossier/hero_dossier.php'); ?>

    <!-- KPI Summary Cards Partial -->
    <?php include(__DIR__ . '/../views/staff/dossier/kpi_dossier.php'); ?>

    <!-- Details Grid Partial -->
    <?php include(__DIR__ . '/../views/staff/dossier/details_grid.php'); ?>
</div>

<script nonce="<?= CSP_NONCE; ?>">
document.getElementById('btnBackToStaffList')?.addEventListener('click', (e) => {
    e.preventDefault();
    if (typeof loadModule === 'function') loadModule('settings/staff_management.php', null);
    else window.location.href = 'staff-management';
});
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
