<?php
/**
 * ScholarAIMS - Staff & Faculty 360° Profile Studio Controller
 * Part of ScholarAIMS ERP Architectural Modularization (optimized.md)
 * Unified controller handling both Personal Profile Studio and Staff HR Dossier.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/StaffProfileService.php');

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        http_response_code(401);
        exit(json_encode(['success' => false, 'message' => 'Unauthorized']));
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

$institution    = requireInstitutionApproval($conn, getLoginUrl());
$institution_id = (int)$institution['id'];
$current_uid    = (int)$_SESSION['user_id'];
$admin_email    = $_SESSION['email'] ?? '';

// Determine target user and view mode
$target_id = isset($_GET['id']) ? (int)$_GET['id'] : $current_uid;
$isSelf    = ($target_id === $current_uid);

// If viewing another staff member's dossier, verify permissions
if (!$isSelf && !checkPermission('staff_management')) {
    if ($isAjax) {
        http_response_code(403);
        exit(json_encode(['success' => false, 'message' => 'Access Denied: Staff Management permission required.']));
    }
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view other staff dossiers.</div>");
}

// Ensure CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Handle AJAX Avatar Upload (Self or Authorized Admin) ───────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        exit(json_encode(['success' => false, 'message' => 'Invalid security token.']));
    }
    if (!$isSelf && !checkPermission('staff_management')) {
        exit(json_encode(['success' => false, 'message' => 'Permission denied.']));
    }
    $target_uid = isset($_POST['user_id']) ? (int)$_POST['user_id'] : $target_id;
    $res = StaffProfileService::uploadAvatar($conn, $target_uid, $institution_id, $_FILES['avatar'] ?? [], $admin_email);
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
        if (function_exists('logAdminAction')) {
            logAdminAction($conn, $institution_id, $admin_email, "HR_DOSSIER_EXPORT", "Exported full HR record for: " . $staff['name'] . " (ID: " . $staff['id'] . ")");
        }

        $safe_name = preg_replace('/[^a-zA-Z0-9]/', '_', $staff['name']);
        $filename = "HR_Record_" . $safe_name . "_" . date('Y-m-d') . ".csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');

        $raw_cnic = $staff['cnic'] ?? 'N/A';
        $masked_cnic = ($raw_cnic !== 'N/A' && strlen($raw_cnic) > 4) ? str_repeat('*', strlen($raw_cnic) - 4) . substr($raw_cnic, -4) : $raw_cnic;
        
        $raw_bank = $staff['bank_account'] ?? 'N/A';
        $masked_bank = ($raw_bank !== 'N/A' && strlen($raw_bank) > 4) ? str_repeat('*', strlen($raw_bank) - 4) . substr($raw_bank, -4) : $raw_bank;

        fputcsv($output, ['HR DOSSIER RECORD', '', 'Generated On:', date('Y-m-d H:i:s')]);
        fputcsv($output, []);
        fputcsv($output, ['Field', 'Details']);
        fputcsv($output, ['Full Name', $staff['name']]);
        fputcsv($output, ['System Role', $staff['role']]);
        fputcsv($output, ['Designation', $staff['designation'] ?: 'Faculty Member']);
        fputcsv($output, ['Joined Date', $staff['joining_date'] ?: $staff['created_at']]);
        fputcsv($output, ['CNIC / Identity', $masked_cnic]);
        fputcsv($output, ['Email', $staff['email']]);
        fputcsv($output, ['Phone', $staff['phone'] ?: 'N/A']);
        fputcsv($output, ['Gender', $staff['gender'] ?: 'N/A']);
        fputcsv($output, ['Birth Date', $staff['dob'] ?: 'N/A']);
        fputcsv($output, ['Address', $staff['address'] ?: 'N/A']);
        fputcsv($output, ['Base Salary', (defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : '$') . ' ' . ($staff['base_salary'] ?? '0.00')]);
        fputcsv($output, ['Bank Account', $masked_bank]);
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

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($user['name']) ?> - <?= $isSelf ? 'My Profile' : 'HR Dossier' ?> - ScholarAims</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">
</head>
<body>
<?php endif; ?>

<link rel="stylesheet" href="assets/css/staff_profile.css?v=<?= getAssetVersion(); ?>">
<link rel="stylesheet" href="assets/css/audit_logs.css?v=<?= getAssetVersion(); ?>">

<div class="sp-container">
    <?php if ($isSelf): ?>
        <!-- ================= PERSONAL PROFILE MODE ================= -->
        <?php if ($feedback): ?>
            <script nonce="<?= CSP_NONCE; ?>">
                if (typeof showToast === 'function') {
                    showToast("<?= addslashes($feedback['message']); ?>", "<?= $feedback['type']; ?>");
                }
            </script>
            <div class="alert alert-<?= $feedback['type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show mb-4" role="alert">
                <?= htmlspecialchars($feedback['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Hero Banner Partial -->
        <?php include(__DIR__ . '/views/staff/profile/hero_banner.php'); ?>

        <!-- 3-Column Studio Grid -->
        <div class="sp-studio-grid">
            <div class="sp-col">
                <?php include(__DIR__ . '/views/staff/profile/overview_card.php'); ?>
            </div>
            <div class="sp-col">
                <?php include(__DIR__ . '/views/staff/profile/edit_profile_form.php'); ?>
            </div>
            <div class="sp-col">
                <?php include(__DIR__ . '/views/staff/profile/security_card.php'); ?>
                <?php include(__DIR__ . '/views/staff/profile/permissions_card.php'); ?>
            </div>
        </div>

    <?php else: ?>
        <!-- ================= HR DOSSIER MODE ================= -->
        <!-- Top Back & Export Actions Partial -->
        <?php include(__DIR__ . '/views/staff/dossier/header_actions.php'); ?>

        <!-- Hero Dossier Banner Partial -->
        <?php include(__DIR__ . '/views/staff/dossier/hero_dossier.php'); ?>

        <!-- KPI Summary Cards Partial -->
        <?php include(__DIR__ . '/views/staff/dossier/kpi_dossier.php'); ?>

        <!-- Details Grid Partial -->
        <?php include(__DIR__ . '/views/staff/dossier/details_grid.php'); ?>

        <script nonce="<?= CSP_NONCE; ?>">
        document.getElementById('btnBackToStaffList')?.addEventListener('click', (e) => {
            e.preventDefault();
            if (typeof loadModule === 'function') loadModule('settings/staff_management.php', null);
            else window.location.href = 'staff-management';
        });
        </script>
    <?php endif; ?>
</div>

<script nonce="<?= CSP_NONCE; ?>" src="assets/js/staff_profile.js?v=<?= getAssetVersion(); ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
