<?php
require_once('../../includes/security_headers.php');
require_once('../../includes/session_config.php');
include('../../connection/db_config.php');
require_once('../../includes/app_context.php');

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
if (!checkPermission('staff_management')) {
    header("Location: ../../index.php"); 
    exit();
}

$institution = requireInstitutionApproval($conn, getLoginUrl());
$institution_id = $institution['id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. GET STAFF DATA
$staff_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$stmt = $conn->prepare("SELECT id, name, email, phone, role, permissions, cnic, joining_date, gender, dob, designation, employment_type, base_salary, bank_account, emergency_contact, address, qualifications, subjects, profile_photo, created_at FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student')");
$stmt->bind_param("ii", $staff_id, $institution_id);
$stmt->execute();
$staff = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$staff) {
    echo '<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm">Staff member not found or access denied.</div></div>';
    exit;
}

// 2b. CSV EXPORT LOGIC
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export_csv') {
    // CSRF Protection (Audit Issue 48)
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        echo '<div class="alert alert-danger">Security Verification Failed (CSRF). Export denied.</div>';
        exit;
    }

    if (!function_exists('staffProfileCsvCell')) {
        function staffProfileCsvCell($value) {
            $value = (string)$value;
            return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
        }
    }

    logAdminAction($conn, $institution_id, $_SESSION['email'], "HR_DOSSIER_EXPORT", "Exported full HR record for: " . $staff['name'] . " (ID: " . $staff['id'] . ")");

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
    fputcsv($output, []); // Spacer
    fputcsv($output, ['Field', 'Details']);
    fputcsv($output, ['Full Name', staffProfileCsvCell($staff['name'])]);
    fputcsv($output, ['System Role', staffProfileCsvCell($staff['role'])]);
    fputcsv($output, ['Designation', staffProfileCsvCell($staff['designation'] ?: 'Faculty Member')]);
    fputcsv($output, ['Joined Date', staffProfileCsvCell($staff['joining_date'] ?: $staff['created_at'])]);
    fputcsv($output, ['CNIC / Identity', staffProfileCsvCell($masked_cnic)]);
    fputcsv($output, ['Email', staffProfileCsvCell($staff['email'])]);
    fputcsv($output, ['Phone', staffProfileCsvCell($staff['phone'] ?: 'N/A')]);
    fputcsv($output, ['Gender', staffProfileCsvCell($staff['gender'] ?: 'N/A')]);
    fputcsv($output, ['Birth Date', staffProfileCsvCell($staff['dob'] ?: 'N/A')]);
    fputcsv($output, ['Address', staffProfileCsvCell($staff['address'] ?: 'N/A')]);
    fputcsv($output, ['Base Salary', staffProfileCsvCell(INST_CURRENCY_SYMBOL . ' ' . ($staff['base_salary'] ?? '0.00'))]);
    fputcsv($output, ['Bank Account', staffProfileCsvCell($masked_bank)]);
    fputcsv($output, ['Permissions', staffProfileCsvCell($staff['permissions'] ?: 'N/A')]);
    fputcsv($output, ['Academic Qualifications', staffProfileCsvCell($staff['qualifications'] ?: 'N/A')]);
    fputcsv($output, ['Subject Expertise', staffProfileCsvCell($staff['subjects'] ?: 'N/A')]);
    fputcsv($output, ['Emergency Contact', staffProfileCsvCell($staff['emergency_contact'] ?: 'N/A')]);
    
    fclose($output);
    exit();
}

// Experience calculation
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

// ── Permissions Resolution (Sync with checkPermission logic) ──
$perms = array_filter(array_map('trim', explode(',', $staff['permissions'] ?? '')));

if (empty($perms)) {
    $role = $staff['role'] ?? 'staff';
    
    // 1. Check Centralized Dynamic Roles Table
    $r_stmt = $conn->prepare("SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ?");
    $r_stmt->bind_param("si", $role, $institution_id);
    $r_stmt->execute();
    $r_res = $r_stmt->get_result();
    if ($r_row = $r_res->fetch_assoc()) {
        $perms = !empty($r_row['permissions']) ? array_filter(array_map('trim', explode(',', $r_row['permissions']))) : [];
    } else {
        // 2. Fallback to Hardcoded Platform Defaults (Sync with app_context.php)
        if ($role === 'admin' || $role === 'super_admin' || $role === 'institution_admin' || $role === 'owner') {
            $perms = ['students', 'attendance', 'performance', 'departments', 'manage_classes', 'finance', 'subjects', 'timetable', 'homework', 'online_classes', 'quizzes', 'announcements', 'registration_form', 'registration_records', 'admit_card_builder'];
        } elseif (in_array($role, ['teacher', 'staff', 'hod'])) {
            $perms = ['students', 'attendance', 'performance', 'subjects', 'homework', 'quizzes', 'online_classes'];
        }
    }
    $r_stmt->close();
}

// ── Permissions Resolution (Sync with checkPermission logic) ──
// Issue 51: Handle 'all' keyword expansion for UI display
if (in_array('all', $perms)) {
    $perms = array_keys([
        'students' => 1, 'attendance' => 1, 'performance' => 1, 'departments' => 1, 'manage_classes' => 1, 
        'finance' => 1, 'subjects' => 1, 'timetable' => 1, 'homework' => 1, 'online_classes' => 1, 
        'quizzes' => 1, 'announcements' => 1, 'registration_form' => 1, 'registration_records' => 1, 'admit_card_builder' => 1
    ]);
}
// ─────────────────────────────────────────────────────────────
$perm_labels = [
    'students'            => ['Students',        'ti-users',         '#6366f1'],
    'attendance'          => ['Attendance',       'ti-calendar',      '#0ea5e9'],
    'performance'         => ['Performance',      'ti-chart-bar',     '#10b981'],
    'departments'         => ['Departments',      'ti-building',      '#f59e0b'],
    'manage_classes'      => ['Classes',          'ti-school',        '#8b5cf6'],
    'finance'             => ['Finance',          'ti-coin',          '#ec4899'],
    'subjects'            => ['Subjects',         'ti-book',          '#14b8a6'],
    'timetable'           => ['Timetable',        'ti-layout-grid',   '#e11d48'],
    'homework'            => ['Homework',         'ti-pencil',        '#d97706'],
    'online_classes'      => ['Online Classes',   'ti-video',         '#7c3aed'],
    'quizzes'             => ['Quizzes',          'ti-help',          '#059669'],
    'announcements'       => ['Announcements',    'ti-bell',          '#0284c7'],
    'registration_form'   => ['Reg. Form',        'ti-forms',         '#be185d'],
    'registration_records'=> ['Reg. Records',     'ti-list',          '#b45309'],
    'admit_card_builder'  => ['Admit Card',       'ti-id-badge',      '#4338ca'],
    'id_card_builder'     => ['ID Cards',         'ti-id-badge-2',    '#6366f1'],
    'fee_invoices'        => ['Invoices',         'ti-file-invoice',  '#f43f5e'],
    'edit_past_attendance'=> ['Attendance Edit',  'ti-edit',          '#0ea5e9'],
    'sms_monitoring'      => ['SMS Console',      'ti-message-report','#f59e0b'],
    'staff_management'    => ['Staff Mgmt',       'ti-users',         '#6366f1'],
    'module_management'   => ['Modules',          'ti-settings',      '#64748b'],
    'audit_logs'          => ['Audit Logs',       'ti-history',       '#4b5563'],
    'institution_profile' => ['Institution',     'ti-building-estate','#1e293b'],
];
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($staff['name']); ?> - HR Dossier</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<?php endif; ?>

    <style nonce="<?php echo CSP_NONCE; ?>">
        :root {
            --primary: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-700: #334155;
            --slate-800: #2a3042;
        }

        .prof-dossier-wrap { font-family: 'Plus Jakarta Sans', sans-serif !important; padding: 0 0 24px 0; }
        
        .glass-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            border-radius: 20px;
            padding: 24px;
        }

        /* ── Profile Card (Hero) Replicate ── */
        .profile-card-hero {
            background: linear-gradient(135deg, #3d4094 0%, #2a3042 100%);
            border-radius: 24px;
            padding: 30px;
            color: white;
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            margin-bottom: 2rem;
        }

        .profile-card-hero::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 200px;
            height: 200px;
            background: rgba(37, 99, 235, 0.15);
            border-radius: 50%;
            filter: blur(40px);
        }

        .avatar-lg {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.1);
            border: 2px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            backdrop-filter: blur(4px);
            overflow: hidden;
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .staff-avatar-img { object-fit: cover; }
        .staff-avatar-default { object-fit: cover; opacity: 0.8; }
        .active-profile-badge { font-size: 0.75rem; }
        .progress-full { width: 100%; }
        .staff-notes { font-size: 0.95rem; color: #4b5563; line-height: 1.8; white-space: pre-line; }
        .emergency-label { color: #ef4444; }
        .emergency-value { font-size: 1.1rem; }
        <?php foreach ($perm_labels as $permKey => $permMeta): 
            $permClass = preg_replace('/[^a-z0-9_-]/i', '-', $permKey);
            $color = $permMeta[2];
        ?>
        .perm-badge-<?php echo htmlspecialchars($permClass, ENT_QUOTES, 'UTF-8'); ?> { color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>; border-color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>20; background: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>05; }
        <?php endforeach; ?>

        .hero-name { font-size: 2.25rem; font-weight: 800; letter-spacing: -0.02em; color: #fff !important; margin-bottom: 0.25rem; }
        .hero-meta-row { display: flex; flex-wrap: wrap; gap: 15px; align-items: center; opacity: 0.75; font-size: 0.9rem; margin-top: 5px; }
        .hero-meta-row span { display: flex; align-items: center; gap: 6px; }

        .info-item { display: flex; flex-direction: column; gap: 2px; }
        .info-label { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.05em; color: #94a3b8; }
        .info-value { font-size: 0.9rem; color: #f8fafc; font-weight: 500; }

        /* ── Stat Cards Replicate ── */
        .stat-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid #f1f5f9;
            height: 100%;
            position: relative;
        }

        .stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 16px;
        }

        .bg-primary-soft { background: #eff6ff; color: #2563eb; }
        .bg-success-soft { background: #ecfdf5; color: #10b981; }
        .bg-warning-soft { background: #fffbeb; color: #f59e0b; }
        .bg-info-soft { background: #ecfeff; color: #06b6d4; }

        .stat-value { font-size: 1.5rem; font-weight: 700; color: var(--slate-800); line-height: 1; }
        .stat-label { color: #64748b; font-size: 0.8rem; margin-top: 8px; font-weight: 600; }

        .custom-progress { height: 6px; border-radius: 10px; background-color: #f1f5f9; overflow: hidden; margin-top: 12px; }
        .custom-progress-bar { height: 100%; border-radius: 10px; }

        .section-header {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--slate-800);
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
        }

        /* Access Tags */
        .perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 12px; }
        .perm-badge {
            background: #f8fafc;
            border: 1.5px solid #f1f5f9;
            border-radius: 12px;
            padding: 12px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 6px;
        }
        .perm-badge i { font-size: 1.3rem; }
        .perm-badge span { font-size: 0.7rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.05em; }

        .btn-modern-white {
            background: white; border: 1px solid #e2e8f0; color: #475569; border-radius: 12px; padding: 10px 24px; font-weight: 600;
        }

        .prof-info-row { display: flex; align-items: center; justify-content: space-between; padding: 12px 16px; border-radius: 12px; background: #f8fafc; border: 1px solid #f1f5f9; margin-bottom: 10px; }
        .prof-info-label { font-size: 0.65rem; text-transform: uppercase; font-weight: 700; color: #94a3b8; }
        .prof-info-value { font-size: 0.85rem; font-weight: 600; color: var(--slate-800); }

        @media print {
            .left-sidebar, .app-header, .no-print, .btn-modern-white, .btn-primary { display: none !important; }
            .page-wrapper, .body-wrapper { padding: 0 !important; margin: 0 !important; border: none !important; }
            #main-wrapper { display: block !important; }
            .prof-dossier-wrap { padding: 0 !important; margin: 0 !important; }
            .profile-card-hero {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                background: linear-gradient(135deg, #3d4094 0%, #2a3042 100%) !important;
                color: #ffffff !important;
            }
            .hero-name { color: #ffffff !important; }
            .hero-meta-row { color: #ffffff !important; opacity: 1 !important; }
            .info-value { color: #ffffff !important; } /* In dark card */
            .stat-value { color: #000000 !important; }
            .glass-panel { box-shadow: none !important; border: 1px solid #eee !important; }
            .card-inner-content { padding: 0 !important; }
            body { background: #fff !important; }
        }
    </style>

<div class="prof-dossier-wrap px-4">
    
    <!-- Top Actions -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print flex-wrap gap-3">
        <a href="#" id="btnBackToStaffList" class="btn btn-modern-white shadow-sm">
            <i class="fas fa-chevron-left me-2"></i> Back to List
        </a>
        <form method="POST" action="settings/staff_profile.php?id=<?php echo (int)$staff_id; // nosemgrep ?>" target="_blank" class="m-0">
            <input type="hidden" name="action" value="export_csv">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold">
            <i class="fas fa-file-export me-2"></i> Export HR Record (CSV)
            </button>
        </form>
    </div>

    <!-- ── Hero Profile Card Replicate ── -->
    <div class="profile-card-hero">
        <div class="row align-items-center">
            <div class="col-12 col-md-auto mb-4 mb-md-0 d-flex justify-content-center">
                <div class="avatar-lg">
                    <?php 
                    $photo = $staff['profile_photo'] ?? '';
                    $foundPhoto = false;
                    $photoSrc = "";

                    if (!empty($photo) && $photo !== 'Staff' && $photo !== 'placeholder.png') {
                        $photoSrc = "api/view_attachment.php?file=".urlencode($photo);
                        $foundPhoto = true;
                    } 

                    if (!$foundPhoto && !empty($staff['email'])) {
                        $email_hash = md5($staff['email']);
                        $avatar_dir_abs = __DIR__ . '/../../uploads/avatars/';
                        $exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                        foreach ($exts as $ext) {
                            $fullPath = $avatar_dir_abs . $email_hash . '.' . $ext;
                            if (file_exists($fullPath)) {
                                $photoSrc = "api/view_avatar.php?user_id=" . (int)$staff_id . "&v=" . filemtime($fullPath);
                                $foundPhoto = true;
                                break;
                            }
                        }
                    }

                    if ($foundPhoto) {
                        echo '<img src="'.htmlspecialchars($photoSrc).'" class="w-100 h-100 staff-avatar-img" alt="Staff">';
                    } else {
                        echo '<img src="api/view_attachment.php?file=default_staff.png" class="w-100 h-100 staff-avatar-default" alt="Staff">';
                    }
                    ?>
                </div>
            </div>
            <div class="col-12 col-md">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h1 class="hero-name"><?php echo htmlspecialchars($staff['name']); ?></h1>
                        <div class="hero-meta-row">
                            <span><i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($staff['designation'] ?: 'Faculty Member'); ?></span>
                            <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($staff['email']); ?></span>
                            <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($staff['phone'] ?: 'N/A'); ?></span>
                        </div>
                    </div>
                    <div>
                        <span class="badge bg-success rounded-pill px-3 py-2 fw-bold active-profile-badge">ACTIVE PROFILE</span>
                    </div>
                </div>

                <!-- HR Snapshot Row -->
                <div class="mt-4 pt-4 border-top border-white border-opacity-10">
                    <div class="row g-4">
                        <div class="col-6 col-md-3">
                            <div class="info-item">
                                <span class="info-label">Identity / CNIC</span>
                                <span class="info-value">
                                    <?php 
                                    $cnic = $staff['cnic'] ?? 'N/A';
                                    echo ($cnic !== 'N/A' && strlen($cnic) > 4) ? str_repeat('*', strlen($cnic)-4) . substr($cnic, -4) : htmlspecialchars($cnic);
                                    ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-6 col-md-2">
                            <div class="info-item">
                                <span class="info-label">Gender</span>
                                <span class="info-value"><?php echo ucfirst($staff['gender'] ?: 'N/A'); ?></span>
                            </div>
                        </div>
                        <div class="col-6 col-md-2">
                            <div class="info-item">
                                <span class="info-label">Birthday</span>
                                <span class="info-value"><?php echo $staff['dob'] ? date('M d, Y', strtotime($staff['dob'])) : 'N/A'; ?></span>
                            </div>
                        </div>
                        <div class="col-12 col-md-5">
                            <div class="info-item">
                                <span class="info-label">Residential Address</span>
                                <span class="info-value text-truncate" title="<?php echo htmlspecialchars($staff['address']); ?>">
                                    <?php echo htmlspecialchars($staff['address'] ?: 'Not Provided'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Stats Grid Replicate ── -->
    <div class="row g-4 mb-5">
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-icon bg-success-soft"><i class="fas fa-calendar-check"></i></div>
                <div class="stat-value"><?php echo $experience; ?></div>
                <div class="stat-label">Work Experience</div>
                <div class="custom-progress">
                    <div class="custom-progress-bar bg-success progress-full"></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-icon bg-primary-soft"><i class="fas fa-award"></i></div>
                <div class="stat-value"><?php echo ucfirst(str_replace('_',' ', $staff['employment_type'] ?? 'Full-time')); ?></div>
                <div class="stat-label">Employment Mode</div>
                <div class="small text-muted mt-2">Active contract</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-icon bg-warning-soft"><i class="fas fa-shield-alt"></i></div>
                <div class="stat-value"><?php echo count($perms); ?></div>
                <div class="stat-label">Active Modules</div>
                <div class="small text-muted mt-2">Verified permissions</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-icon bg-info-soft"><i class="fas fa-user-check"></i></div>
                <div class="stat-value"><?php echo htmlspecialchars(ucfirst($staff['role'] ?? 'Unknown')); ?></div>
                <div class="stat-label">System Role</div>
                <div class="small text-muted mt-2">Primary access log</div>
            </div>
        </div>
    </div>

    <!-- ── Details Grid ── -->
    <div class="row g-4">
        <!-- Main Content -->
        <div class="col-md-8">
            <!-- Qualifications -->
            <div class="glass-panel mb-4">
                <h5 class="section-header"><i class="fas fa-graduation-cap"></i> Academic Qualifications</h5>
                <div class="staff-notes">
                    <?php echo htmlspecialchars($staff['qualifications'] ?: 'No educational background recorded in the system.'); ?>
                </div>
            </div>

            <!-- Expertise -->
            <div class="glass-panel mb-4">
                <h5 class="section-header"><i class="fas fa-book"></i> Expert Subjects & Domain</h5>
                <div class="staff-notes">
                    <?php echo htmlspecialchars($staff['subjects'] ?: 'No specific subjects assigned to this faculty member.'); ?>
                </div>
            </div>

            <!-- Access Rights -->
            <div class="glass-panel">
                <h5 class="section-header"><i class="fas fa-lock"></i> Module Access Permissions</h5>
                <?php if (empty($perms)): ?>
                    <p class="text-muted small">Standard restricted access only.</p>
                <?php else: ?>
                    <div class="perm-grid">
                        <?php foreach ($perms as $perm): 
                            if (!isset($perm_labels[$perm])) continue;
                            [$label, $icon, $color] = $perm_labels[$perm];
                        ?>
                            <div class="perm-badge perm-badge-<?php echo htmlspecialchars(preg_replace('/[^a-z0-9_-]/i', '-', $perm), ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="ti <?php echo $icon; ?>"></i>
                                <span><?php echo $label; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Sidebar -->
        <div class="col-md-4">
            <!-- Financial & Employment -->
            <div class="glass-panel mb-4">
                <h5 class="section-header"><i class="fas fa-file-invoice-dollar"></i> HR & Payroll</h5>
                <div class="prof-info-row">
                    <span class="prof-info-label">Joining Date</span>
                    <span class="prof-info-value"><?php echo $staff['joining_date'] ? date('d M, Y', strtotime($staff['joining_date'])) : date('d M, Y', strtotime($staff['created_at'])); ?></span>
                </div>
                <div class="prof-info-row">
                    <span class="prof-info-label">Base Salary</span>
                    <span class="prof-info-value text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($staff['base_salary'] ?? 0, 2); ?></span>
                </div>
                <div class="prof-info-row">
                    <span class="prof-info-label">Bank Info</span>
                    <span class="prof-info-value">
                        <?php 
                        $bank = $staff['bank_account'] ?? 'N/A';
                        echo htmlspecialchars(($bank !== 'N/A' && strlen($bank) > 4) ? str_repeat('*', strlen($bank) - 4) . substr($bank, -4) : $bank);
                        ?>
                    </span>
                </div>
            </div>

            <!-- Emergency -->
            <div class="glass-panel">
                <h5 class="section-header text-danger"><i class="fas fa-heartbeat"></i> Emergency Contact</h5>
                <div class="p-3 bg-danger bg-opacity-10 border border-danger border-opacity-25 rounded-3">
                    <div class="prof-info-label mb-1 emergency-label">Name & Phone</div>
                    <div class="fw-bold text-dark emergency-value"><?php echo htmlspecialchars($staff['emergency_contact'] ?: 'NOT PROVIDED'); ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo CSP_NONCE; ?>">
document.getElementById('btnBackToStaffList')?.addEventListener('click', () => {
    if (typeof loadModule === 'function') loadModule('settings/staff_management.php', null);
});
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
