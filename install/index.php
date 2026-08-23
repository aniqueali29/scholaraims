<?php
/**
 * Student Management Portal - One-Click Installer
 * Updated for Gumroad & Scholaraims Licensing
 */

error_reporting(E_ALL);
$is_dev = (getenv('APP_ENV') === 'development' || (isset($_SERVER['SERVER_NAME']) && ($_SERVER['SERVER_NAME'] === 'localhost' || strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false)));
ini_set('display_errors', $is_dev ? 1 : 0);

$lock_file = __DIR__ . '/install.lock';
require_once __DIR__ . '/../includes/license_helper.php';
require_once __DIR__ . '/../includes/version.php';

if (file_exists($lock_file)) {
    http_response_code(403);
    die("<h3>Installation Locked</h3><p>For security reasons, the installer has been locked. Please remove <code>install/install.lock</code> to re-run the setup.</p><a href='../index.php'>Go to Portal</a>");
}

$message = '';
$messageType = '';

function read_install_env_value($name) {
    $value = getenv($name) ?: ($_ENV[$name] ?? '');
    if ($value !== '') return $value;

    $envFile = __DIR__ . '/../.env';
    if (!file_exists($envFile)) return '';

    $env = file_get_contents($envFile);
    if (preg_match('/^' . preg_quote($name, '/') . '=(.*)$/m', $env, $m)) {
        return trim($m[1]);
    }
    return '';
}

function sanitize_env_input($val, $fieldName) {
    if ($val === null) return '';
    $val = (string)$val;
    if (preg_match('/[\r\n\x00]/', $val)) {
        throw new Exception("Invalid input for {$fieldName}: Line breaks and control characters are not allowed.");
    }
    return trim($val);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install'])) {
    $temp_env = null;
    try {
        // Collect & Sanitize Inputs against newline injection
        $db_host = sanitize_env_input($_POST['db_host'] ?? '', 'Database Host') ?: 'localhost';
        $db_user = sanitize_env_input($_POST['db_user'] ?? '', 'Database User');
        $db_pass = sanitize_env_input($_POST['db_pass'] ?? '', 'Database Password');
        $db_name = sanitize_env_input($_POST['db_name'] ?? '', 'Database Name');
        
        $admin_email = sanitize_env_input($_POST['admin_email'] ?? '', 'Administrator Email');
        $admin_pass  = (string)($_POST['admin_pass'] ?? '');
        if (preg_match('/[\r\n\x00]/', $admin_pass)) {
            throw new Exception("Invalid Administrator Password: Line breaks are not allowed.");
        }
        $session_name = preg_replace('/[^a-zA-Z0-9_]/', '', sanitize_env_input($_POST['session_name'] ?? 'portal_session', 'Session Name'));
        $inst_name = sanitize_env_input($_POST['inst_name'] ?? '', 'Institution Name') ?: 'ScholarAims Academy';
        
        if (!extension_loaded('curl')) {
            throw new Exception("Installation aborted: The 'curl' extension is required for license verification.");
        }

        // 1. Strict Input Validation
        if (!filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid administrator email address.");
        }

        if (strlen($admin_pass) < 6) {
            throw new Exception("Administrator password must be at least 6 characters long.");
        }

        if (!preg_match('/^[a-z0-9_]+$/i', $db_name)) {
            throw new Exception("Invalid database name. Use only alphanumeric characters and underscores.");
        }

        // 2. License Inputs Validation
        $license_key = sanitize_env_input($_POST['license_key'] ?? '', 'License Key');
        $license_email = sanitize_env_input($_POST['license_email'] ?? '', 'License Email');
        
        if (!preg_match('/^(SAP|SLP)-[A-Z0-9]{5}-[A-Z0-9]{5}-[A-Z0-9]{5}$/i', $license_key)) {
            throw new Exception("Invalid License Key format. It should be SAP-XXXXX-XXXXX-XXXXX.");
        }
        
        if (!filter_var($license_email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid registered email address.");
        }

        // 3. Test Database connection BEFORE writing .env
        $conn = @new mysqli($db_host, $db_user, $db_pass);
        if ($conn->connect_error) {
            throw new Exception("Database Connection Failed: " . $conn->connect_error);
        }

        // Security: Allowlist database name to prevent any SQL injection risk
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
            throw new Exception("Invalid database name. Only letters, digits, and underscores are allowed.");
        }
        $escaped_db_name = str_replace('`', '``', $db_name);
        $conn->query("CREATE DATABASE IF NOT EXISTS `$escaped_db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $conn->select_db($db_name);

        // 4. Import Schema
        $schema_file = __DIR__ . '/schema.sql';
        if (!file_exists($schema_file)) {
            throw new Exception("Schema file missing at " . $schema_file);
        }

        $sql = file_get_contents($schema_file);
        if (!$conn->multi_query($sql)) {
            throw new Exception("Schema Import Failed: " . $conn->error);
        }
        
        while ($conn->next_result()) {;} 

        // 5. License Activation (Remote Check with Scholaraims API)
        $app_key = read_install_env_value('APP_KEY') ?: 'SA_' . bin2hex(random_bytes(16));
        putenv("APP_KEY=$app_key");
        $_ENV['APP_KEY'] = $app_key;
        $_SERVER['APP_KEY'] = $app_key;
        LicenseHelper::activate($license_key, $license_email);

        // 6. Create Institution & Admin Account
        $hashed_pass = password_hash($admin_pass, PASSWORD_DEFAULT);
        $inst_code = 'SA-' . strtoupper(substr(md5(time()), 0, 6));
        $logo_path = 'student_management/assets/img/scholaraims_logo.png'; 
        
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, institution_code, approval_status, plan_type, logo_path) VALUES (?, ?, ?, 'approved', 'unlimited', ?)");
        $stmt->bind_param("ssss", $inst_name, $admin_email, $inst_code, $logo_path);
        $stmt->execute();
        $inst_id = $conn->insert_id;
        $stmt->close();
        
        $username = 'admin_' . substr(md5(time()), 0, 5);
        $stmt = $conn->prepare("INSERT INTO users (name, email, username, password, role, institution_id, is_verified) VALUES ('Administrator', ?, ?, ?, 'institution_admin', ?, 1)");
        $stmt->bind_param("sssi", $admin_email, $username, $hashed_pass, $inst_id);
        $stmt->execute();
        $stmt->close();

        // Create default active academic session for the new institution
        $current_year = (int)date('Y');
        $session_title = $current_year . '-' . ($current_year + 1);
        $start_date = $current_year . '-01-01';
        $end_date = ($current_year + 1) . '-12-31';
        
        $stmt_sess = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, 1)");
        $stmt_sess->bind_param("issss", $inst_id, $session_title, $session_title, $start_date, $end_date);
        $stmt_sess->execute();
        $sess_id = $conn->insert_id;
        $stmt_sess->close();

        $stmt_upd = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $stmt_upd->bind_param("ii", $sess_id, $inst_id);
        $stmt_upd->execute();
        $stmt_upd->close();

        // 7. Atomically write finalized .env file upon successful setup
        $env_content = "# Database Configuration
DB_HOST=$db_host
DB_NAME=$db_name
DB_USER=$db_user
DB_PASS=$db_pass

# Security
APP_KEY=$app_key
SESSION_SECURE_COOKIE=false
SESSION_NAME=$session_name

# Application
APP_ENV=production
APP_DEBUG=false

# Licensing
LICENSE_SERVER_URL=https://scholaraims.pro/
LICENSE_VERIFY_URL=https://scholaraims.pro/api/verify-license.php
";
        $temp_env = __DIR__ . '/../.env.tmp.' . bin2hex(random_bytes(8));
        if (file_put_contents($temp_env, $env_content) === false) {
            throw new Exception("Failed to write temporary configuration file.");
        }
        if (!rename($temp_env, __DIR__ . '/../.env')) {
            @unlink($temp_env);
            throw new Exception("Failed to finalize .env configuration file.");
        }

        // 8. Create Lock File immediately
        file_put_contents($lock_file, date('c'));

        $message = "Success! Portal has been installed successfully.";
        $messageType = 'success';
        
    } catch (Exception $e) {
        if (!empty($temp_env) && file_exists($temp_env)) {
            @unlink($temp_env);
        }
        $message = $e->getMessage();
        $messageType = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup - Scholaraims Portal</title>
    <link href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="../student_management/assets/css/app_shell.css">
    <style>
        :root {
            --primary-color: #1e3a8a;
            --primary-hover: #1e40af;
            --bg-gradient: linear-gradient(135deg, #1e3a8a 0%, #000000 100%);
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #f4f7fe;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }
        .install-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            max-width: 800px;
            width: 100%;
            overflow: hidden;
            display: flex;
        }
        .sidebar {
            background: var(--bg-gradient);
            padding: 50px 40px;
            color: white;
            width: 35%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .main-content {
            padding: 50px;
            width: 65%;
            background: white;
        }
        .form-control {
            border-radius: 12px;
            padding: 12px 16px;
            border: 2px solid #edf2f9;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: none;
        }
        .form-label {
            font-weight: 600;
            color: #4b5563;
            font-size: 0.85rem;
            margin-bottom: 6px;
        }
        .btn-install {
            background: var(--primary-color);
            color: white;
            border-radius: 12px;
            padding: 14px;
            font-weight: 700;
            width: 100%;
            margin-top: 20px;
            border: none;
            transition: transform 0.2s;
        }
        .btn-install:hover {
            background: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(30, 58, 138, 0.3);
            color: white;
        }
        .step-item {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
            opacity: 0.6;
        }
        .step-item.active {
            opacity: 1;
        }
        .step-num {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }
        .active .step-num {
            background: white;
            color: var(--primary-color);
        }
        .extra-small {
            font-size: 0.75rem !important;
            display: block;
            line-height: 1.2;
        }
        @media (max-width: 768px) {
            .install-card { flex-direction: column; }
            .sidebar { width: 100%; padding: 30px; }
            .main-content { width: 100%; padding: 30px; }
        }
    </style>
</head>
<body>

<div class="install-card">
    <div class="sidebar">
        <div>
            <div class="mb-5">
                <img src="../student_management/assets/img/scholaraims_logo.png" alt="Logo" style="max-width: 170px; filter: brightness(0) invert(1);">
            </div>
            <h2 class="fw-bold mb-4" style="font-size: 1.5rem; letter-spacing: -0.5px;">Portal Setup</h2>
            <div class="step-item active">
                <div class="step-num">1</div>
                <div>
                    <div class="fw-bold">Database</div>
                    <small>Connect storage</small>
                </div>
            </div>
            <div class="step-item active">
                <div class="step-num">2</div>
                <div>
                    <div class="fw-bold">Accounts</div>
                    <small>Setup admin</small>
                </div>
            </div>
            <div class="step-item active">
                <div class="step-num">3</div>
                <div>
                    <div class="fw-bold">License</div>
                    <small>Activate Portal</small>
                </div>
            </div>
        </div>
        <div class="small opacity-50">
            &copy; 2026 Scholaraims Portal Installer
        </div>
    </div>
    <div class="main-content">
        <?php if ($messageType === 'success'): ?>
            <div class="text-center py-5">
                <i class="fas fa-check-circle fa-5x text-success mb-4" style="font-size: 5rem;"></i>
                <h2 class="fw-bold mb-3" style="color: #1e3a8a;">Installation Successful!</h2>
                <p class="text-muted fs-5">Your portal has been configured correctly. You can now access your management headquarters.</p>
                <div class="mt-5">
                    <a href="../auth/login.php" class="btn btn-primary rounded-4 py-3 px-5 fw-bold shadow-lg" style="background: #1e3a8a; border: none;">Go to Dashboard <i class="fas fa-arrow-right ms-2"></i></a>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex align-items-center justify-content-between mb-4">
                <h4 class="fw-bold m-0" style="color: #1e3a8a;">Installer Wizard</h4>
                <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">v<?php echo SA_VERSION; ?></span>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-danger rounded-4 py-3 small mb-4">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="installForm">
                <div class="row g-3">
                    <div class="col-12"><h6 class="fw-bold text-muted small text-uppercase">Database Settings</h6></div>
                    <div class="col-md-6">
                        <label class="form-label">DB Host</label>
                        <input type="text" name="db_host" class="form-control" value="localhost">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">DB Name</label>
                        <input type="text" name="db_name" class="form-control" placeholder="portal_db" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">DB User</label>
                        <input type="text" name="db_user" class="form-control" value="root" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">DB Password</label>
                        <input type="password" name="db_pass" class="form-control" placeholder="Leave blank if none">
                    </div>

                    <div class="col-12 mt-4"><h6 class="fw-bold text-muted small text-uppercase">Admin & Branding</h6></div>
                    <div class="col-md-12">
                         <label class="form-label">Institution Name</label>
                         <input type="text" name="inst_name" class="form-control" placeholder="e.g., Scholaraims Academy" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Admin Email</label>
                        <input type="email" name="admin_email" class="form-control" placeholder="admin@example.com" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Admin Password</label>
                        <input type="password" name="admin_pass" class="form-control" required>
                    </div>

                    <div class="col-12 mt-4"><h6 class="fw-bold text-muted small text-uppercase">License Verification</h6></div>
                    <div class="col-md-6">
                        <label class="form-label">License Key</label>
                        <input type="text" name="license_key" class="form-control" placeholder="SAP-XXXXX-XXXXX-XXXXX" required>
                        <div class="form-text extra-small opacity-50 mt-1">Enter the unique key emailed to you upon purchase.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Registered Email</label>
                        <input type="email" name="license_email" class="form-control" placeholder="your@email.com" required>
                        <div class="form-text extra-small opacity-50 mt-1">The email address used during purchase on Gumroad.</div>
                    </div>
                </div>

                <input type="hidden" name="session_name" value="Scholaraims_session">
                <input type="hidden" name="install" value="1">

                <button type="submit" id="submitBtn" class="btn btn-install mt-4">
                    <span id="btnText">Complete Setup</span> <i id="btnIcon" class="fas fa-magic ms-2"></i>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script src="../student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const installForm = document.getElementById("installForm");
    if (installForm) {
        installForm.addEventListener("submit", function() {
            const submitBtn = document.getElementById("submitBtn");
            const btnText = document.getElementById("btnText");
            const btnIcon = document.getElementById("btnIcon");
            
            submitBtn.disabled = true;
            submitBtn.style.opacity = "0.8";
            submitBtn.style.cursor = "not-allowed";
            
            btnText.textContent = "Installing... Please wait";
            btnIcon.className = "fas fa-spinner fa-spin ms-2";
        });
    }
});
</script>
</body>
</html>
