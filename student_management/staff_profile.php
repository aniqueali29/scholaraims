<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

$institution   = requireInstitutionApproval($conn, getLoginUrl());
$institution_id = $institution['id'];
$user_id        = (int) $_SESSION['user_id'];

// ── Self-healing DB migration (add columns if not yet present) ──
// ── Ensure CSRF ──────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Handle Avatar Upload (AJAX) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }
    if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
        exit;
    }
    $ext  = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];
    $detected_mime = mime_content_type($_FILES['avatar']['tmp_name']) ?: '';
    if (!isset($allowed[$ext]) || $allowed[$ext] !== $detected_mime) {
        echo json_encode(['success' => false, 'message' => 'Invalid file type.']);
        exit;
    }
    $email_hash = md5($_SESSION['email'] ?? '');
    $upload_dir = '../uploads/avatars/';
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
    // Remove old avatar
    $real_dir = realpath($upload_dir);
    foreach (glob($upload_dir . $email_hash . '.*') as $old) {
        $real_old = realpath($old);
        if ($real_dir && $real_old && strpos($real_old, $real_dir) === 0 && file_exists($real_old)) {
            @unlink($real_old); // nosemgrep
        }
    }
    $filename = $email_hash . '.' . $ext;
    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $upload_dir . $filename)) {
        $profilePhotoName = 'avatar_' . $filename;
        $staffPhotoPath = '../uploads/' . $profilePhotoName;
        if (@copy($upload_dir . $filename, $staffPhotoPath)) {
            $photo_stmt = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ? AND institution_id = ?");
            $photo_stmt->bind_param("sii", $profilePhotoName, $user_id, $institution_id);
            $photo_stmt->execute();
            $photo_stmt->close();
        }
        logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_AVATAR_UPDATE", "Updated their own profile avatar/photo.");
        echo json_encode(['success' => true, 'path' => 'api/view_attachment.php?file=' . rawurlencode($profilePhotoName) . '&v=' . time()]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Upload failed.']);
    }
    exit;
}

// ── Handle Profile Update ────────────────────────────────────
$msg      = '';
$msgType  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $msg = 'Invalid security token. Please refresh.';
        $msgType = 'error';
    } else {
        $name         = trim($_POST['name'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $bio          = trim($_POST['bio'] ?? '');

        if (empty($name)) {
            $msg = 'Name cannot be empty.';
            $msgType = 'error';
        } else {
            // Check username uniqueness (exclude self)
            $ucheck = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ? AND institution_id = ?");
            $ucheck->bind_param("sii", $username, $user_id, $institution_id);
            $ucheck->execute();
            $ucheck->store_result();
            if ($ucheck->num_rows > 0) {
                $msg = 'That username is already taken by another staff member.';
                $msgType = 'error';
            } else {
                $stmt = $conn->prepare("UPDATE users SET name=?, username=?, phone=?, bio=? WHERE id=? AND institution_id=?");
                $stmt->bind_param("ssssii", $name, $username, $phone, $bio, $user_id, $institution_id);
                if ($stmt->execute()) {
                    $_SESSION['name'] = $name;
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_PROFILE_UPDATE", "Updated their own profile information.");
                    $msg = 'Profile updated successfully!';
                    $msgType = 'success';
                } else {
                    $msg = 'Failed to update profile.';
                    $msgType = 'error';
                }
                $stmt->close();
            }
            $ucheck->close();
        }
    }
}

// ── Handle Password Change ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $msg = 'Invalid security token.';
        $msgType = 'error';
    } else {
        $current_pass = $_POST['current_password'] ?? '';
        $new_pass     = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        $phash_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $phash_stmt->bind_param("i", $user_id);
        $phash_stmt->execute();
        $phash_res = $phash_stmt->get_result()->fetch_assoc();
        $phash_stmt->close();

        if (!$phash_res || !password_verify($current_pass, $phash_res['password'])) {
            $msg = 'Current password is incorrect.';
            $msgType = 'error';
        } elseif (strlen($new_pass) < 8) {
            $msg = 'New password must be at least 8 characters.';
            $msgType = 'error';
        } elseif ($new_pass !== $confirm_pass) {
            $msg = 'New passwords do not match.';
            $msgType = 'error';
        } else {
            $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $up = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $up->bind_param("si", $new_hash, $user_id);
            if ($up->execute()) {
                logAdminAction($conn, $institution_id, $_SESSION['email'], "STAFF_PASSWORD_CHANGE", "Changed their own password.");
                $msg = 'Password changed successfully!';
                $msgType = 'success';
            } else {
                $msg = 'Failed to change password.';
                $msgType = 'error';
            }
            $up->close();
        }
    }
}

// ── Fetch Current User Data ──────────────────────────────────
$user_stmt = $conn->prepare("SELECT u.id, u.name, u.email, u.username, u.role, u.phone, u.bio, u.created_at, u.blocked, u.permissions, u.profile_photo, d.name AS dept_name, t.name AS tech_name FROM users u LEFT JOIN departments d ON u.department_id = d.id LEFT JOIN technologies t ON u.technology_id = t.id WHERE u.id = ? AND u.institution_id = ?");
$user_stmt->bind_param("ii", $user_id, $institution_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if (!$user) {
    echo "<div class='alert alert-danger'>User not found.</div>";
    exit;
}

// ── Avatar Path ──────────────────────────────────────────────
$email_hash = md5($user['email']);
$avatar_dir_abs = __DIR__ . '/../uploads/avatars/';
$avatarFiles = glob($avatar_dir_abs . $email_hash . '.*');
$avatarSrc = '../includes/favicon_icon.php';
if (!empty($user['profile_photo'])) {
    $staffPhoto = basename((string)$user['profile_photo']);
    $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none'], true);
    $staffPhotoPath = __DIR__ . '/../uploads/' . $staffPhoto;
    if (!$isPlaceholderPhoto && is_file($staffPhotoPath)) {
        $avatarSrc = 'api/view_attachment.php?file=' . rawurlencode($staffPhoto) . '&v=' . filemtime($staffPhotoPath);
    }
}
if ($avatarSrc === '../includes/favicon_icon.php' && !empty($avatarFiles)) {
    $avatarSrc = 'api/view_avatar.php?user_id=' . $user_id . '&v=' . time();
}

// ── Permissions (Unified Session Logic) ──────────────────────
$perms = $_SESSION['permissions'] ?? [];

// If user has 'all' permission (Admins/Super Admins), include all available modules
if (in_array('all', $perms)) {
    $perms = [
        'students', 'attendance', 'performance', 'departments', 'manage_classes', 
        'finance', 'fee_invoices', 'subjects', 'timetable', 'homework', 'online_classes', 
        'quizzes', 'announcements', 'registration_form', 'registration_records', 
        'admit_card_builder'
    ];
}
// ─────────────────────────────────────────────────────────────
$perm_labels = [
    'students'            => ['Students',        'ti-users',         '#6366f1'],
    'attendance'          => ['Attendance',       'ti-calendar',      '#0ea5e9'],
    'performance'         => ['Performance',      'ti-chart-bar',     '#10b981'],
    'departments'         => ['Departments',      'ti-building',      '#f59e0b'],
    'manage_classes'      => ['Classes',          'ti-school',        '#8b5cf6'],
    'finance'             => ['Finance',          'ti-coin',          '#ec4899'],
    'fee_invoices'        => ['Fee Invoices',     'ti-file-invoice',  '#4338ca'],
    'subjects'            => ['Subjects',         'ti-book',          '#14b8a6'],
    'timetable'           => ['Timetable',        'ti-layout-grid',   '#e11d48'],
    'homework'            => ['Homework',         'ti-pencil',        '#d97706'],
    'online_classes'      => ['Online Classes',   'ti-video',         '#7c3aed'],
    'quizzes'             => ['Quizzes',          'ti-help',          '#059669'],
    'announcements'       => ['Announcements',    'ti-bell',          '#0284c7'],
    'registration_form'   => ['Reg. Form',        'ti-forms',         '#be185d'],
    'registration_records'=> ['Reg. Records',     'ti-list',          '#b45309'],
    'admit_card_builder'  => ['Admit Card',       'ti-id-badge',      '#4338ca'],
];

// ── Role Badge ───────────────────────────────────────────────
$role_colors = [
    'staff'       => ['#6366f1','#eef2ff'],
    'teacher'     => ['#0ea5e9','#e0f2fe'],
    'hod'         => ['#10b981','#ecfdf5'],
    'coordinator' => ['#f59e0b','#fffbeb'],
    'admin'       => ['#ef4444','#fef2f2'],
];
$rc = $role_colors[$user['role']] ?? ['#64748b','#f8fafc'];
$roleLabel = ucfirst(str_replace('_',' ', $user['role']));

$joinedDate = date('F j, Y', strtotime($user['created_at']));
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

.sp-wrap * { box-sizing: border-box; }
.sp-wrap { font-family: 'Inter', system-ui, sans-serif; padding: 24px 0 48px; }
.sp-wrap .d-none { display:none !important; }

/* ── HERO ── */
.sp-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 60%, #60a5fa 100%);
    border-radius: 24px;
    padding: 36px;
    position: relative;
    overflow: hidden;
    margin-bottom: 28px;
    box-shadow: 0 16px 48px rgba(37,99,235,.28);
}
.sp-hero::before {
    content:''; position:absolute; top:-80px; right:-80px;
    width:280px; height:280px;
    background: radial-gradient(circle, rgba(255,255,255,.14) 0%, transparent 70%);
    border-radius:50%;
}
.sp-hero::after {
    content:''; position:absolute; bottom:-60px; left:35%;
    width:200px; height:200px;
    background: rgba(255,255,255,.05);
    border-radius:50%;
}
.sp-hero-inner { position:relative; z-index:2; display:flex; align-items:center; gap:28px; flex-wrap:wrap; }

/* Avatar */
.sp-avatar-wrap { position:relative; flex-shrink:0; }
.sp-avatar {
    width: 100px; height: 100px; border-radius: 22px;
    object-fit: cover;
    border: 3px solid rgba(255,255,255,.4);
    box-shadow: 0 8px 30px rgba(0,0,0,.22);
    background: #fff;
    display: block;
}
.sp-avatar-edit {
    position: absolute; bottom:-6px; right:-6px;
    width:32px; height:32px; border-radius:50%;
    background:#fff; border:none;
    color:#2563eb; font-size:.85rem;
    display:flex; align-items:center; justify-content:center;
    cursor:pointer; box-shadow:0 3px 10px rgba(0,0,0,.2);
    transition:all .2s;
}
.sp-avatar-edit:hover { background:#2563eb; color:#fff; transform:scale(1.1); }

/* Meta text */
.sp-meta { flex:1; min-width:0; }
.sp-name { font-size:1.9rem; font-weight:800; color:#fff; margin:0 0 8px; letter-spacing:-0.5px; line-height:1.2; }
.sp-chips { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
.sp-chip {
    display:inline-flex; align-items:center; gap:6px;
    background:rgba(255,255,255,.18); backdrop-filter:blur(8px);
    border:1px solid rgba(255,255,255,.3); color:#fff;
    border-radius:100px; padding:5px 14px; font-size:.76rem; font-weight:600;
}
.sp-role-badge {
    display:inline-flex; align-items:center; gap:6px;
    padding:6px 16px; border-radius:100px; font-size:.8rem; font-weight:700;
    background:rgba(255,255,255,.92);
    color: <?php echo $rc[0]; // nosemgrep: php.lang.security.taint-unsafe-echo-tag -- $rc[0] comes from hardcoded $role_colors array ?>;
}

/* ── GRID LAYOUT ── */
.sp-grid {
    display:grid;
    grid-template-columns: 1fr 300px;
    gap:24px;
    align-items:start;
}
@media(max-width:900px) { .sp-grid { grid-template-columns:1fr; } }
.sp-tabs-container {
    display:flex;
    gap:8px;
    overflow-x:auto;
    background:#fff;
    border:1px solid #e8ecf4;
    border-radius:18px;
    padding:8px;
    margin-bottom:22px;
    box-shadow:0 2px 12px rgba(0,0,0,.04);
    scrollbar-width:none;
}
.sp-tabs-container::-webkit-scrollbar { display:none; }
.sp-tab-btn {
    border:0;
    background:transparent;
    color:#64748b;
    border-radius:12px;
    padding:12px 18px;
    font-size:.84rem;
    font-weight:800;
    font-family:'Inter',sans-serif;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    cursor:pointer;
    white-space:nowrap;
    transition:all .2s;
}
.sp-tab-btn:hover { background:#f5f7fb; color:#2563eb; }
.sp-tab-btn.active { background:#2563eb; color:#fff; box-shadow:0 8px 22px rgba(37,99,235,.22); }
.sp-tab-pane { display:none; }
.sp-tab-pane.active { display:block; }
.sp-side-stack { display:flex; flex-direction:column; gap:20px; }
@media(max-width:560px) {
    .sp-tabs-container { border-radius:14px; padding:6px; }
    .sp-tab-btn { flex:1; padding:11px 12px; }
}

/* ── PANEL ── */
.sp-panel {
    background:#fff;
    border-radius:20px;
    border:1px solid #e8ecf4;
    box-shadow:0 2px 12px rgba(0,0,0,.05);
    overflow:hidden;
    margin-bottom:20px;
}
.sp-panel-header {
    display:flex; align-items:center; gap:12px;
    padding:18px 24px;
    border-bottom:1px solid #e8ecf4;
}
.sp-panel-icon {
    width:40px; height:40px; border-radius:11px;
    display:flex; align-items:center; justify-content:center;
    font-size:1rem; flex-shrink:0;
}
.sp-panel-title { font-size:.82rem; font-weight:800; text-transform:uppercase; letter-spacing:.8px; color:#374151; margin:0; }
.sp-panel-body { padding:24px; }

/* ── FORM FIELDS ── */
.sp-field { margin-bottom:18px; }
.sp-field:last-child { margin-bottom:0; }
.sp-label { display:block; font-size:.75rem; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:#6b7280; margin-bottom:7px; }
.sp-input, .sp-textarea {
    width:100%; border:1.5px solid #dee3ed; border-radius:11px;
    padding:11px 15px; font-size:.92rem; font-family:'Inter',sans-serif;
    color:#111827; background:#fff; outline:none; transition:all .2s;
}
.sp-input:focus, .sp-textarea:focus { border-color:#2563eb; box-shadow:0 0 0 4px rgba(37,99,235,.09); }
.sp-input[readonly], .sp-input:disabled { background:#f9fafb; color:#9ca3af; cursor:not-allowed; }
.sp-textarea { resize:vertical; min-height:90px; line-height:1.6; }
.sp-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
@media(max-width:560px) { .sp-row-2 { grid-template-columns:1fr; } }
.sp-hint { font-size:.72rem; color:#9ca3af; margin-top:5px; }
.sp-hint i { color:#2563eb; }

/* ── SAVE BTN ── */
.sp-save-btn {
    display:inline-flex; align-items:center; gap:9px;
    background:linear-gradient(135deg,#2563eb,#1d4ed8);
    color:#fff; border:none; border-radius:12px;
    padding:13px 28px; font-weight:700; font-size:.88rem;
    cursor:pointer; font-family:'Inter',sans-serif;
    box-shadow:0 6px 20px rgba(37,99,235,.3);
    transition:all .25s ease;
}
.sp-save-btn:hover { transform:translateY(-2px); box-shadow:0 10px 28px rgba(37,99,235,.4); }

/* ── INFO ROWS ── */
.sp-info-row {
    display:flex; align-items:center; justify-content:space-between;
    padding:10px 0; border-bottom:1px solid #f3f4f8;
}
.sp-info-row:last-child { border-bottom:none; }
.sp-info-key { font-size:.73rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:#9ca3af; }
.sp-info-val { font-size:.83rem; font-weight:700; color:#111827; text-align:right; max-width:60%; word-break:break-all; }

/* ── PERMISSIONS ── */
.sp-perm-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(120px,1fr)); gap:10px; }
.sp-perm-badge {
    display:flex; flex-direction:column; align-items:center; gap:5px;
    background:#f8faff; border:1.5px solid #e0e8ff;
    border-radius:12px; padding:10px 8px; text-align:center;
    transition:all .2s;
}
.sp-perm-badge:hover { border-color: currentColor; transform:translateY(-2px); box-shadow:0 6px 16px rgba(0,0,0,.07); }
.sp-perm-badge i { font-size:1.2rem; }
.sp-perm-badge span { font-size:.65rem; font-weight:700; color:#374151; text-transform:uppercase; letter-spacing:.4px; }

/* Password eye */
.sp-pass-wrap { position:relative; }
.sp-pass-eye {
    position:absolute; right:14px; top:50%; transform:translateY(-50%);
    cursor:pointer; color:#94a3b8; font-size:.9rem;
    background:none; border:none; padding:0;
}

/* Status dot */
.sp-status-dot { width:8px; height:8px; border-radius:50%; background:#10b981; box-shadow:0 0 0 3px rgba(16,185,129,.15); display:inline-block; margin-right:5px; }
.sp-status-blocked { background:#ef4444; box-shadow:0 0 0 3px rgba(239,68,68,.15); }
</style>

<div class="sp-wrap">

    <?php if ($msg): ?>
    <script nonce="<?php echo CSP_NONCE; ?>">
        (function() {
            const fire = () => {
                if (typeof window.showToast === 'function') {
                    // nosemgrep: php.lang.security.taint-unsafe-echo-tag -- $msg/$msgType are hardcoded server strings
                    window.showToast("<?php echo addslashes($msg); ?>", "<?php echo $msgType; ?>");
                }
            };
            document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fire) : fire();
        })();
    </script>
    <?php endif; ?>

    <!-- ── HERO ── -->
    <div class="sp-hero">
        <div class="sp-hero-inner">
            <!-- Avatar -->
            <div class="sp-avatar-wrap">
                <img src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" class="sp-avatar" id="spAvatarImg">
                <button type="button" class="sp-avatar-edit" title="Change Photo" id="btnEditAvatar">
                    <i class="ti ti-camera"></i>
                </button>
                <input type="file" id="spAvatarFile" accept="image/*" hidden>
            </div>

            <!-- Info -->
            <div class="sp-meta">
                <h1 class="sp-name"><?php echo htmlspecialchars($user['name']); ?></h1>
                <div class="sp-chips">
                    <span class="sp-role-badge">
                        <i class="ti ti-shield-check"></i> <?php echo htmlspecialchars($roleLabel); ?>
                    </span>
                    <?php if ($user['dept_name']): ?>
                    <span class="sp-chip"><i class="ti ti-building"></i> <?php echo htmlspecialchars($user['dept_name']); ?></span>
                    <?php endif; ?>
                    <span class="sp-chip"><i class="ti ti-calendar"></i> Joined <?php echo htmlspecialchars($joinedDate); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- ── GRID ── -->
    <div class="sp-tabs-container" role="tablist" aria-label="Profile sections">
        <button type="button" class="sp-tab-btn active" data-sp-tab="profile" role="tab" aria-selected="true">
            <i class="ti ti-user-circle"></i> Profile
        </button>
        <button type="button" class="sp-tab-btn" data-sp-tab="security" role="tab" aria-selected="false">
            <i class="ti ti-lock"></i> Security
        </button>
        <button type="button" class="sp-tab-btn" data-sp-tab="access" role="tab" aria-selected="false">
            <i class="ti ti-shield-check"></i> Access
        </button>
    </div>

    <div class="sp-grid">

        <!-- ════ LEFT COLUMN ════ -->
        <div>

            <!-- Edit Profile Panel -->
            <div class="sp-panel" data-sp-section="profile">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#eff4ff;color:#2563eb;"><i class="ti ti-pencil"></i></div>
                    <h5 class="sp-panel-title">Edit Profile</h5>
                </div>
                <div class="sp-panel-body">
                    <form method="POST">
                        <?php echo getCSRFTokenField(); ?>
                        <input type="hidden" name="update_profile" value="1">

                        <div class="sp-field">
                            <label class="sp-label">Full Name</label>
                            <input type="text" name="name" class="sp-input" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                        </div>

                        <div class="sp-row-2">
                            <div class="sp-field">
                                <label class="sp-label">Username</label>
                                <input type="text" name="username" class="sp-input" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" placeholder="e.g. john_doe">
                            </div>
                            <div class="sp-field">
                                <label class="sp-label">Phone Number</label>
                                <input type="text" name="phone" class="sp-input" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="+1 234 567 890">
                            </div>
                        </div>

                        <div class="sp-field">
                            <label class="sp-label">Email Address</label>
                            <input type="email" class="sp-input" value="<?php echo htmlspecialchars($user['email']); ?>" readonly disabled>
                            <p class="sp-hint"><i class="ti ti-lock fs-6"></i> Email linked to your account — contact admin to change.</p>
                        </div>

                        <div class="sp-field">
                            <label class="sp-label">Short Bio</label>
                            <textarea name="bio" class="sp-textarea" placeholder="Tell a bit about yourself..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                        </div>

                        <button type="submit" class="sp-save-btn">
                            <i class="ti ti-device-floppy"></i> Save Changes
                        </button>
                    </form>
                </div>
            </div>

            <!-- Change Password Panel -->
            <div class="sp-panel" id="spPasswordPanel" data-sp-section="security">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#fff0f0;color:#ef4444;"><i class="ti ti-lock"></i></div>
                    <h5 class="sp-panel-title">Change Password</h5>
                </div>
                <div class="sp-panel-body">
                    <form method="POST">
                        <?php echo getCSRFTokenField(); ?>
                        <input type="hidden" name="change_password" value="1">

                        <div class="sp-field">
                            <label class="sp-label">Current Password</label>
                            <div class="sp-pass-wrap">
                                <input type="password" name="current_password" id="spCurrPass" class="sp-input" placeholder="••••••••" required>
                                <button type="button" class="sp-pass-eye" data-field="spCurrPass" data-eye="spEye1"><i class="ti ti-eye" id="spEye1"></i></button>
                            </div>
                        </div>

                        <div class="sp-row-2">
                            <div class="sp-field">
                                <label class="sp-label">New Password</label>
                                <div class="sp-pass-wrap">
                                    <input type="password" name="new_password" id="spNewPass" class="sp-input" placeholder="Min. 8 characters" required>
                                    <button type="button" class="sp-pass-eye" data-field="spNewPass" data-eye="spEye2"><i class="ti ti-eye" id="spEye2"></i></button>
                                </div>
                            </div>
                            <div class="sp-field">
                                <label class="sp-label">Confirm New Password</label>
                                <div class="sp-pass-wrap">
                                    <input type="password" name="confirm_password" id="spConfPass" class="sp-input" placeholder="Repeat new password" required>
                                    <button type="button" class="sp-pass-eye" data-field="spConfPass" data-eye="spEye3"><i class="ti ti-eye" id="spEye3"></i></button>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="sp-save-btn" style="background:linear-gradient(135deg,#ef4444,#dc2626);box-shadow:0 6px 20px rgba(239,68,68,.28);">
                            <i class="ti ti-key"></i> Update Password
                        </button>
                    </form>
                </div>
            </div>

            <!-- Permissions Panel -->
            <div class="sp-panel" data-sp-section="access">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#f0fdf4;color:#059669;"><i class="ti ti-shield"></i></div>
                    <h5 class="sp-panel-title">My Permissions</h5>
                    <span style="margin-left:auto;font-size:.72rem;font-weight:600;color:#94a3b8;"><?php echo (int)count($perms); // nosemgrep ?> modules</span>
                </div>
                <div class="sp-panel-body">
                    <?php if (empty($perms)): ?>
                    <div style="text-align:center;padding:20px 0;color:#94a3b8;">
                        <i class="ti ti-shield-off" style="font-size:2.5rem;display:block;margin-bottom:8px;"></i>
                        <p style="font-size:.82rem;margin:0;">No module permissions have been assigned yet. Contact your administrator.</p>
                    </div>
                    <?php else: ?>
                    <div class="sp-perm-grid">
                        <?php foreach ($perms as $perm):
                            if (!isset($perm_labels[$perm])) continue;
                            [$label, $icon, $color] = $perm_labels[$perm];
                        ?>
                        <div class="sp-perm-badge" style="color:<?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>;">
                            <i class="ti <?php echo htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'); ?>"></i>
                            <span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- /left -->

        <!-- ════ RIGHT SIDEBAR ════ -->
        <div style="display:flex;flex-direction:column;gap:20px;">

            <!-- Account Info Card -->
            <div class="sp-panel" data-sp-section="profile">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#fefce8;color:#d97706;"><i class="ti ti-id-badge"></i></div>
                    <h5 class="sp-panel-title">Account Info</h5>
                </div>
                <div class="sp-panel-body">
                    <div class="sp-info-row">
                        <span class="sp-info-key">Status</span>
                        <span class="sp-info-val">
                            <?php if ($user['blocked']): ?>
                            <span class="sp-status-dot sp-status-blocked"></span> Suspended
                            <?php else: ?>
                            <span class="sp-status-dot"></span> Active
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="sp-info-row">
                        <span class="sp-info-key">Role</span>
                        <span class="sp-info-val" style="color:<?php echo $rc[0]; ?>;font-weight:700;"><?php echo htmlspecialchars($roleLabel); ?></span>
                    </div>
                    <?php if ($user['dept_name']): ?>
                    <div class="sp-info-row">
                        <span class="sp-info-key">Department</span>
                        <span class="sp-info-val"><?php echo htmlspecialchars($user['dept_name']); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($user['tech_name']): ?>
                    <div class="sp-info-row">
                        <span class="sp-info-key">Program</span>
                        <span class="sp-info-val"><?php echo htmlspecialchars($user['tech_name']); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="sp-info-row">
                        <span class="sp-info-key">Institution</span>
                        <span class="sp-info-val"><?php echo htmlspecialchars($institution['institution_name']); ?></span>
                    </div>
                    <div class="sp-info-row">
                        <span class="sp-info-key">Member Since</span>
                        <span class="sp-info-val"><?php echo htmlspecialchars($joinedDate); ?></span>
                    </div>
                </div>
            </div>

            <!-- Quick Access Card -->
            <div class="sp-panel" data-sp-section="access">
                <div class="sp-panel-header">
                    <div class="sp-panel-icon" style="background:#f0fdf4;color:#059669;"><i class="ti ti-bolt"></i></div>
                    <h5 class="sp-panel-title">Quick Access</h5>
                </div>
                <div class="sp-panel-body" style="padding:16px;">
                    <?php
                    $module_links = [
                        'students'             => ['students.php',             'Students',       'ti-users',       '#6366f1'],
                        'attendance'           => ['attendance.php',           'Attendance',     'ti-calendar',    '#0ea5e9'],
                        'performance'          => ['performance.php',          'Performance',    'ti-chart-bar',   '#10b981'],
                        'departments'          => ['departments.php',          'Departments',    'ti-building',    '#f59e0b'],
                        'manage_classes'       => ['manage_classes.php',       'Classes',        'ti-school',      '#8b5cf6'],
                        'finance'              => ['fees.php',                 'Finance',        'ti-coin',        '#ec4899'],
                        'fee_invoices'         => ['fee_invoices.php',         'Fee Invoices',   'ti-file-invoice','#4338ca'],
                        'subjects'             => ['subjects.php',             'Subjects',       'ti-book',        '#14b8a6'],
                        'timetable'            => ['timetables.php',           'Timetable',      'ti-layout-grid', '#e11d48'],
                        'homework'             => ['homework.php',             'Homework',       'ti-pencil',      '#d97706'],
                        'online_classes'       => ['online_classes.php',       'Online Classes', 'ti-video',       '#7c3aed'],
                        'quizzes'              => ['quizzes.php',              'Quizzes',        'ti-help',        '#059669'],
                        'announcements'        => ['announcements.php',        'Announcements',  'ti-bell',        '#0284c7'],
                        'registration_form'    => ['registration_builder.php', 'Reg. Form',      'ti-forms',       '#be185d'],
                        'registration_records' => ['student_admissions.php',   'Reg. Records',   'ti-list',        '#b45309'],
                        'admit_card_builder'   => ['admit_card_builder.php',   'Admit Cards',    'ti-id-badge',    '#4338ca'],
                    ];
                    ?>
                    <div style="display:flex;flex-direction:column;gap:8px;margin-bottom: 20px;">
                        <!-- Core Library Access for Staff -->
                        <button type="button"
                            class="js-btn-load-module sp-module-btn"
                            data-module="staff_library.php"
                            style="display:flex;align-items:center;gap:12px;width:100%;background:none;border:1.5px solid #f1f5f9;border-radius:10px;padding:10px 14px;cursor:pointer;text-align:left;transition:all .2s;font-family:'Inter',sans-serif;">
                            <span style="width:30px;height:30px;border-radius:8px;background:#6366f118;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <i class="ti ti-book" style="color:#6366f1;font-size:.95rem;"></i>
                            </span>
                            <span style="font-size:.82rem;font-weight:600;color:#374151;">My Library Portal</span>
                            <i class="ti ti-arrow-right" style="margin-left:auto;color:#cbd5e1;font-size:.8rem;"></i>
                        </button>

                        <?php if (!empty($perms)): ?>
                            <?php foreach ($perms as $perm):
                                if (!isset($module_links[$perm])) continue;
                                [$url, $label, $icon, $color] = $module_links[$perm];
                            ?>
                            <button type="button"
                                class="js-btn-load-module sp-module-btn"
                                data-module="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>"
                                style="display:flex;align-items:center;gap:12px;width:100%;background:none;border:1.5px solid #f1f5f9;border-radius:10px;padding:10px 14px;cursor:pointer;text-align:left;transition:all .2s;font-family:'Inter',sans-serif;">
                                <span style="width:30px;height:30px;border-radius:8px;background:<?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>18;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                    <i class="ti <?php echo htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'); ?>" style="color:<?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>;font-size:.95rem;"></i>
                                </span>
                                <span style="font-size:.82rem;font-weight:600;color:#374151;"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
                                <i class="ti ti-arrow-right" style="margin-left:auto;color:#cbd5e1;font-size:.8rem;"></i>
                            </button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div><!-- /right sidebar -->

    </div><!-- /grid -->

</div><!-- /sp-wrap -->

<script nonce="<?php echo CSP_NONCE; ?>">
function spTogglePass(fieldId, eyeId) {
    const f = document.getElementById(fieldId);
    const e = document.getElementById(eyeId);
    if (f.type === 'password') {
        f.type = 'text';
        e.className = 'ti ti-eye-off';
    } else {
        f.type = 'password';
        e.className = 'ti ti-eye';
    }
}

function uploadAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    if (file.size > 2 * 1024 * 1024) {
        if (typeof showToast === 'function') showToast('Photo must be less than 2MB.', 'error');
        return;
    }
    const form = new FormData();
    form.append('avatar', file);
    form.append('action', 'upload_avatar');
    form.append('csrf_token', <?php echo json_encode($_SESSION['csrf_token']); ?>);

    // Preview instantly
    const reader = new FileReader();
    reader.onload = function(e) {
        document.querySelectorAll('#spAvatarImg, #spSideAvatarImg, .sa-profile-photo, .profile-avatar-wrap img').forEach(img => {
            img.src = e.target.result;
        });
    };
    reader.readAsDataURL(file);

    const uploadUrl = (typeof getAjaxTargetUrl === 'function')
        ? getAjaxTargetUrl('staff_profile.php')
        : (window.location.pathname.includes('/student_management/') ? 'staff_profile.php' : 'student_management/staff_profile.php');

    fetch(uploadUrl, { method: 'POST', body: form })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                if (d.path) {
                    document.querySelectorAll('#spAvatarImg, #spSideAvatarImg, .sa-profile-photo, .profile-avatar-wrap img').forEach(img => {
                        img.src = d.path;
                    });
                }
                if (typeof showToast === 'function') showToast('Profile photo updated!', 'success');
            } else {
                if (typeof showToast === 'function') showToast(d.message || 'Upload failed.', 'error');
            }
        })
        .catch(() => {
            if (typeof showToast === 'function') showToast('Upload failed. Try again.', 'error');
        });
}

(function() {
    if (window.location.search.includes('focus=password') || '<?php echo $_GET['focus'] ?? ''; ?>' === 'password') {
        setTimeout(function() {
            const passEl = document.getElementById('spPasswordPanel');
            if (passEl) {
                passEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                passEl.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.3)';
                setTimeout(() => { passEl.style.boxShadow = ''; }, 2500);
            }
        }, 150);
    }
})();

// CSP Event Listener Bindings for staff_profile.php
document.getElementById('btnEditAvatar')?.addEventListener('click', () => {
    document.getElementById('spAvatarFile')?.click();
});

document.getElementById('spAvatarFile')?.addEventListener('change', function() {
    if (typeof uploadAvatar === 'function') uploadAvatar(this);
});

function spActivateTab(tab, pushUrl) {
    tab = ['profile', 'security', 'access'].includes(tab) ? tab : 'profile';
    document.querySelectorAll('.sp-tab-btn').forEach(btn => {
        const active = btn.dataset.spTab === tab;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    document.querySelectorAll('[data-sp-section]').forEach(panel => {
        panel.classList.toggle('d-none', panel.dataset.spSection !== tab);
    });
    if (pushUrl !== false && typeof getCleanDisplayUrl === 'function') {
        const suffix = tab === 'profile' ? '' : '?tab=' + encodeURIComponent(tab);
        history.replaceState(history.state || {}, '', getCleanDisplayUrl('staff_profile.php' + suffix));
    }
}

var spParams = new URLSearchParams(window.location.search);
spActivateTab(spParams.get('tab') || (spParams.get('focus') === 'password' ? 'security' : 'profile'), false);

document.addEventListener('click', function(e) {
    const tabBtn = e.target.closest('.sp-tab-btn[data-sp-tab]');
    if (tabBtn) {
        spActivateTab(tabBtn.dataset.spTab);
        return;
    }

    const passEye = e.target.closest('.sp-pass-eye[data-field]');
    if (passEye) {
        const fieldId = passEye.dataset.field;
        const eyeId = passEye.dataset.eye;
        if (typeof spTogglePass === 'function') spTogglePass(fieldId, eyeId);
        return;
    }

    const modBtn = e.target.closest('.js-btn-load-module');
    if (modBtn) {
        const modUrl = modBtn.dataset.module;
        if (modUrl && typeof loadModule === 'function') loadModule(modUrl, null);
        return;
    }
});
</script>
