<?php
/**
 * Student Management Portal - One-Click Installer
 * Ultra-Clean, Professional & Fully Responsive Setup Studio
 */

error_reporting(E_ALL);
$is_dev = in_array(strtolower((string)getenv('APP_ENV')), ['development', 'testing'], true);
ini_set('display_errors', $is_dev ? 1 : 0);
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

$lock_file = __DIR__ . '/install.lock';
define('SCHOLARAIMS_STATELESS_PUBLIC_REQUEST', true);
require_once __DIR__ . '/../includes/security_headers.php';

if (file_exists($lock_file)) {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        http_response_code(403);
        exit('Installer is locked.');
    }
    header('Location: ../', true, 302);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || $forwardedProto === 'https'
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('Scholaraims_install_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
if (empty($_SESSION['installer_csrf_token'])) {
    $_SESSION['installer_csrf_token'] = bin2hex(random_bytes(32));
}
$installerCsrfToken = (string)$_SESSION['installer_csrf_token'];

require_once __DIR__ . '/../includes/license_helper.php';
require_once __DIR__ . '/../includes/version.php';
require_once __DIR__ . '/../includes/BackupEngine.php';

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

function verify_installer_csrf(): void {
    $expected = (string)($_SESSION['installer_csrf_token'] ?? '');
    $provided = (string)($_POST['csrf_token'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        throw new Exception('Installer security token expired. Reload the page and try again.');
    }
}

function installer_ini_bytes(string $value): int {
    $value = trim($value);
    if ($value === '') return 0;
    $unit = strtolower(substr($value, -1));
    $number = (float)$value;
    if ($unit === 'g') return (int)($number * 1024 * 1024 * 1024);
    if ($unit === 'm') return (int)($number * 1024 * 1024);
    if ($unit === 'k') return (int)($number * 1024);
    return (int)$number;
}

function installer_upload_limit(): int {
    $limits = array_filter([
        installer_ini_bytes((string)ini_get('upload_max_filesize')),
        installer_ini_bytes((string)ini_get('post_max_size')),
    ], static fn(int $bytes): bool => $bytes > 0);
    return $limits === [] ? PHP_INT_MAX : min($limits);
}

function validate_installer_db_host(string $host): string {
    $host = trim($host) ?: 'localhost';
    if (!preg_match('/^(?:localhost|[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?)(?::([0-9]{1,5}))?$/i', $host, $match)) {
        throw new Exception('Invalid database host. Use a hostname or IPv4 address, optionally followed by a port.');
    }
    if (isset($match[1]) && ((int)$match[1] < 1 || (int)$match[1] > 65535)) {
        throw new Exception('Invalid database port.');
    }
    return $host;
}

function probe_installer_database_privileges(mysqli $conn): void {
    $suffix = bin2hex(random_bytes(4));
    $table = "sa_install_probe_{$suffix}";
    $trigger = "sa_install_probe_trigger_{$suffix}";
    try {
        if (!$conn->query("CREATE TABLE `{$table}` (id INT PRIMARY KEY, value_text VARCHAR(20)) ENGINE=InnoDB")) {
            throw new Exception('Database user cannot create tables in this database.');
        }
        if (!$conn->query("ALTER TABLE `{$table}` ADD INDEX idx_value_text (value_text)")) {
            throw new Exception('Database user cannot alter tables in this database.');
        }
        if (!$conn->query("CREATE TRIGGER `{$trigger}` BEFORE INSERT ON `{$table}` FOR EACH ROW SET NEW.value_text = TRIM(NEW.value_text)")) {
            throw new Exception('Database user cannot create triggers in this database.');
        }
    } finally {
        $conn->query("DROP TRIGGER IF EXISTS `{$trigger}`");
        $conn->query("DROP TABLE IF EXISTS `{$table}`");
    }
}

function build_install_env_content($db_host, $db_name, $db_user, $db_pass, $session_name, $app_key, $registration_institution_id = 0, $app_url = '') {
    $registrationLine = (int)$registration_institution_id > 0
        ? 'REGISTRATION_INSTITUTION_ID=' . (int)$registration_institution_id . "\n"
        : '';

    return "# Database Configuration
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
APP_URL=$app_url

$registrationLine
# Licensing
LICENSE_SERVER_URL=https://scholaraims.pro/
LICENSE_VERIFY_URL=https://scholaraims.pro/api/verify-license.php
";
}

function import_installer_schema(mysqli $conn): void {
    $schema_file = __DIR__ . '/schema.sql';
    if (!file_exists($schema_file)) {
        throw new Exception("Schema file missing at " . $schema_file);
    }

    $sql = file_get_contents($schema_file);
    if (!$conn->multi_query($sql)) {
        throw new Exception("Schema Import Failed: " . $conn->error);
    }
    while ($conn->more_results() && $conn->next_result()) {
        if ($res = $conn->store_result()) {
            $res->free();
        }
    }
    if ($conn->errno) {
        throw new Exception("Schema Import Failed: " . $conn->error);
    }
}

function install_clear_verified_empty_database(mysqli $conn): void {
    $objects = $conn->query('SHOW FULL TABLES');
    if (!$objects) return;
    $tables = [];
    $views = [];
    while ($row = $objects->fetch_row()) {
        $name = str_replace('`', '``', (string)$row[0]);
        if (strtoupper((string)($row[1] ?? '')) === 'VIEW') $views[] = "`{$name}`";
        else $tables[] = "`{$name}`";
    }
    $conn->query('SET FOREIGN_KEY_CHECKS=0');
    if ($views) $conn->query('DROP VIEW IF EXISTS ' . implode(', ', $views));
    if ($tables) $conn->query('DROP TABLE IF EXISTS ' . implode(', ', $tables));
    $conn->query('SET FOREIGN_KEY_CHECKS=1');
}

function install_set_runtime_key(string $app_key): void {
    putenv("APP_KEY=$app_key");
    $_ENV['APP_KEY'] = $app_key;
    $_SERVER['APP_KEY'] = $app_key;
    if (defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== $app_key) {
        throw new Exception('Runtime APP_KEY mismatch. Restart PHP and retry restore.');
    }
    if (!defined('APP_ENCRYPTION_KEY')) {
        define('APP_ENCRYPTION_KEY', $app_key);
    }
}

function install_store_uploaded_file(string $tmpPath, string $target): bool {
    if (is_uploaded_file($tmpPath)) {
        return move_uploaded_file($tmpPath, $target);
    }
    return PHP_SAPI === 'cli' && rename($tmpPath, $target);
}

function install_provision_queue_workers(): array {
    if (PHP_OS_FAMILY !== 'Linux') {
        return ['attempted' => false, 'success' => false, 'message' => 'Use the included Windows scheduler installers after setup.'];
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        return ['attempted' => false, 'success' => false, 'message' => 'Automatic worker setup is blocked by this host. Configure the included queue workers in the hosting cron panel.'];
    }
    $script = realpath(__DIR__ . '/../tools/install_queue_workers.sh');
    $root = realpath(__DIR__ . '/..');
    if (!$script || !$root) {
        return ['attempted' => true, 'success' => false, 'message' => 'Queue worker installer is unavailable.'];
    }
    $output = [];
    $exitCode = 1;
    exec('sh ' . escapeshellarg($script) . ' ' . escapeshellarg($root) . ' 2>&1', $output, $exitCode);
    return [
        'attempted' => true,
        'success' => $exitCode === 0,
        'message' => $exitCode === 0
            ? 'Email, messaging, and admission maintenance workers were scheduled automatically.'
            : 'Automatic worker setup was blocked by this host. Configure the included queue workers in the hosting cron panel.',
    ];
}

// Pre-flight Diagnostics Check
$system_checks = [
    'php' => [
        'name' => 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        'pass' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'req' => '>= 8.0'
    ],
    'mysqli' => [
        'name' => 'MySQLi',
        'pass' => extension_loaded('mysqli'),
        'req' => 'Required'
    ],
    'curl' => [
        'name' => 'cURL',
        'pass' => extension_loaded('curl'),
        'req' => 'Required'
    ],
    'openssl' => [
        'name' => 'OpenSSL',
        'pass' => extension_loaded('openssl'),
        'req' => 'Required'
    ],
    'zip' => [
        'name' => 'ZIP',
        'pass' => class_exists('ZipArchive'),
        'req' => 'Required'
    ],
    'zlib' => [
        'name' => 'zlib',
        'pass' => extension_loaded('zlib'),
        'req' => 'Required'
    ],
    'upload_limit' => [
        'name' => 'Restore Upload Limit',
        'pass' => installer_upload_limit() >= (64 * 1024 * 1024),
        'req' => '>= 64 MB'
    ],
    'storage' => [
        'name' => 'Storage',
        'pass' => is_writable(__DIR__ . '/..') && is_writable(__DIR__ . '/../storage') && is_writable(__DIR__ . '/../config'),
        'req' => 'Writable'
    ]
];

// AJAX: Real-Time Database Connection Test
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'test_db') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        verify_installer_csrf();
        $lastTest = (float)($_SESSION['installer_last_db_test'] ?? 0);
        if ($lastTest > 0 && microtime(true) - $lastTest < 2.0) {
            http_response_code(429);
            throw new Exception('Please wait two seconds before testing again.');
        }
        $_SESSION['installer_last_db_test'] = microtime(true);
        $db_host = validate_installer_db_host(sanitize_env_input($_POST['db_host'] ?? '', 'Database Host'));
        $db_user = sanitize_env_input($_POST['db_user'] ?? '', 'Database User');
        $db_pass = sanitize_env_input($_POST['db_pass'] ?? '', 'Database Password');
        $db_name = sanitize_env_input($_POST['db_name'] ?? '', 'Database Name');

        if (empty($db_user)) {
            echo json_encode(['success' => false, 'message' => 'DB User is required']);
            exit;
        }

        $driver = new mysqli_driver();
        $driver->report_mode = MYSQLI_REPORT_OFF;

        $conn = @new mysqli($db_host, $db_user, $db_pass);
        if ($conn->connect_error) {
            echo json_encode(['success' => false, 'message' => 'Connection failed. Verify the database host, user, password, and assigned privileges.']);
            exit;
        }

        $db_msg = "MySQL connection successful!";
        $dbReady = true;
        if (!empty($db_name)) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
                echo json_encode(['success' => false, 'message' => 'Invalid DB Name. Use alphanumeric characters only.']);
                exit;
            }
            $escaped_db_name = $conn->real_escape_string($db_name);
            $check_res = $conn->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '{$escaped_db_name}'");
            if ($check_res && $check_res->num_rows > 0) {
                if (!$conn->select_db($db_name)) {
                    throw new Exception("Connected, but database `{$db_name}` is not accessible to this user.");
                }
                $tables = $conn->query('SHOW TABLES');
                if (!$tables) {
                    throw new Exception("Connected, but database `{$db_name}` could not be inspected.");
                }
                $db_msg = $tables->num_rows === 0
                    ? "Connected! Empty database `{$db_name}` is ready."
                    : "Connected, but database `{$db_name}` is not empty.";
                $dbReady = $tables->num_rows === 0;
                if ($dbReady) probe_installer_database_privileges($conn);
            } else {
                $db_msg = "Connected. Create empty database `{$db_name}` in your hosting panel, or grant this user CREATE DATABASE permission.";
                $dbReady = false;
            }
        }
        $conn->close();
        echo json_encode(['success' => $dbReady, 'message' => $db_msg]);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}



$message = '';
$messageType = '';
$workerSetup = null;
$errorStep = 1;

function restore_from_uploaded_backup(): string {
    verify_installer_csrf();
    $db_host = validate_installer_db_host(sanitize_env_input($_POST['restore_db_host'] ?? '', 'Database Host'));
    $db_user = sanitize_env_input($_POST['restore_db_user'] ?? '', 'Database User');
    $db_pass = sanitize_env_input($_POST['restore_db_pass'] ?? '', 'Database Password');
    $db_name = sanitize_env_input($_POST['restore_db_name'] ?? '', 'Database Name');
    $session_name = preg_replace('/[^a-zA-Z0-9_]/', '', sanitize_env_input($_POST['restore_session_name'] ?? 'Scholaraims_session', 'Session Name'));

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
        throw new Exception("Invalid database name. Only letters, digits, and underscores are allowed.");
    }
    if (empty($_POST['restore_confirm'])) {
        throw new Exception("Please confirm that the target database is empty and reserved for restore.");
    }
    if (($_FILES['restore_archive']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception("Please upload a valid .slbackup archive.");
    }
    if (($_FILES['restore_key_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception("Please upload the ScholarAIMS recovery key file.");
    }

    $archiveName = basename((string)($_FILES['restore_archive']['name'] ?? ''));
    if (strtolower(pathinfo($archiveName, PATHINFO_EXTENSION)) !== 'slbackup') {
        throw new Exception("Disaster restore accepts .slbackup archives only.");
    }
    $archiveTmp = (string)($_FILES['restore_archive']['tmp_name'] ?? '');
    $archiveSize = is_file($archiveTmp) ? (int)filesize($archiveTmp) : 0;
    if ($archiveSize < 58 || substr((string)file_get_contents($archiveTmp, false, null, 0, 9), 0, 9) !== 'SA_ENC_V1') {
        throw new Exception("The uploaded archive is not a valid ScholarAIMS backup.");
    }

    $keyTmp = (string)($_FILES['restore_key_file']['tmp_name'] ?? '');
    $keySize = is_file($keyTmp) ? (int)filesize($keyTmp) : 0;
    if ($keySize < 1 || $keySize > 16384) {
        throw new Exception("Recovery key file is invalid or too large.");
    }
    $keyText = (string)file_get_contents($keyTmp);
    $keyBundle = BackupEngine::parseRecoveryKeyText($keyText);
    $recoveryKey = $keyBundle['backup_recovery_key'] ?? '';
    $app_key = $keyBundle['app_key'] ?? '';
    if ($recoveryKey === '' || $app_key === '') {
        throw new Exception("Recovery key file must contain BACKUP_RECOVERY_KEY and APP_KEY.");
    }

    $admin = @new mysqli($db_host, $db_user, $db_pass);
    if ($admin->connect_error) {
        throw new Exception("Database Connection Failed: " . $admin->connect_error);
    }
    $escaped_db_name = str_replace('`', '``', $db_name);
    $databaseCreatedByInstaller = false;
    $databaseWasVerifiedEmpty = false;
    $storedArchivePath = null;
    $temp_env = null;

    try {
        // Shared hosts normally require an empty database to be created in their
        // control panel and do not grant CREATE DATABASE to application users.
        if (!$admin->select_db($db_name)) {
            if (!$admin->query("CREATE DATABASE `$escaped_db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
                throw new Exception("Could not select or create restore database: " . $admin->error);
            }
            $databaseCreatedByInstaller = true;
            if (!$admin->select_db($db_name)) {
                throw new Exception("Could not select the newly created restore database: " . $admin->error);
            }
        }

        $tables = $admin->query("SHOW TABLES");
        if (!$tables) {
            throw new Exception("Could not verify that the target database is empty: " . $admin->error);
        }
        if ($tables->num_rows > 0) {
            throw new Exception("Target database is not empty. Use an empty database for installer restore.");
        }
        $databaseWasVerifiedEmpty = true;
        probe_installer_database_privileges($admin);

        install_set_runtime_key($app_key);
        putenv("DB_HOST=$db_host");
        putenv("DB_NAME=$db_name");
        putenv("DB_USER=$db_user");
        putenv("DB_PASS=$db_pass");
        $_ENV['DB_HOST'] = $db_host;
        $_ENV['DB_NAME'] = $db_name;
        $_ENV['DB_USER'] = $db_user;
        $_ENV['DB_PASS'] = $db_pass;
        putenv("BACKUP_RECOVERY_KEY=$recoveryKey");
        $_ENV['BACKUP_RECOVERY_KEY'] = $recoveryKey;

        $configDir = __DIR__ . '/../config';
        if (!is_dir($configDir) && !mkdir($configDir, 0755, true)) {
            throw new Exception("Could not create config directory.");
        }

        $backupDir = __DIR__ . '/../storage/backups';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true)) {
            throw new Exception("Could not create backup storage directory.");
        }
        $storedArchive = 'installer-restore-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.slbackup';
        $storedArchivePath = $backupDir . '/' . $storedArchive;
        if (!install_store_uploaded_file($archiveTmp, $storedArchivePath)) {
            throw new Exception("Could not store uploaded backup archive.");
        }

        BackupEngine::restoreBackup($storedArchive, $admin);

        if (file_put_contents($configDir . '/backup_recovery.key', $recoveryKey . PHP_EOL, LOCK_EX) === false) {
            throw new Exception("Failed to write backup recovery key.");
        }

        $env_content = build_install_env_content($db_host, $db_name, $db_user, $db_pass, $session_name, $app_key);
        $temp_env = __DIR__ . '/../.env.tmp.' . bin2hex(random_bytes(8));
        if (file_put_contents($temp_env, $env_content) === false) {
            throw new Exception("Failed to write temporary configuration file.");
        }
        if (!rename($temp_env, __DIR__ . '/../.env')) {
            @unlink($temp_env);
            throw new Exception("Failed to finalize .env configuration file.");
        }

        if (file_put_contents(__DIR__ . '/install.lock', date('c')) === false) {
            throw new Exception("Failed to lock installer after restore.");
        }
        return "Backup restored successfully. Portal configuration has been recovered.";
    } catch (Throwable $e) {
        if ($storedArchivePath) {
            @unlink($storedArchivePath);
        }
        if ($temp_env && file_exists($temp_env)) {
            @unlink($temp_env);
        }
        if ($databaseCreatedByInstaller) {
            $admin->query("DROP DATABASE IF EXISTS `$escaped_db_name`");
        } elseif ($databaseWasVerifiedEmpty) {
            install_clear_verified_empty_database($admin);
        }
        throw $e;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install_restore'])) {
    try {
        $message = restore_from_uploaded_backup();
        $messageType = 'success';
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install'])) {
    $temp_env = null;
    $freshDatabaseCreatedByInstaller = false;
    $freshDatabaseWasVerifiedEmpty = false;
    $freshDatabaseName = '';
    $freshDatabaseConnection = null;
    $freshTransactionStarted = false;
    $licenseActivated = false;
    $licenseCachePath = __DIR__ . '/../config/license.key';
    $previousLicenseCache = is_file($licenseCachePath) ? file_get_contents($licenseCachePath) : null;
    $pendingKeyPath = __DIR__ . '/../config/install.pending.key';
    $tempLock = null;
    $envPath = __DIR__ . '/../.env';
    $previousEnv = is_file($envPath) ? file_get_contents($envPath) : null;
    $envFinalized = false;
    try {
        verify_installer_csrf();
        $db_host = validate_installer_db_host(sanitize_env_input($_POST['db_host'] ?? '', 'Database Host'));
        $db_user = sanitize_env_input($_POST['db_user'] ?? '', 'Database User');
        $db_pass = sanitize_env_input($_POST['db_pass'] ?? '', 'Database Password');
        $db_name = sanitize_env_input($_POST['db_name'] ?? '', 'Database Name');
        
        $admin_email = sanitize_env_input($_POST['admin_email'] ?? '', 'Administrator Email');
        $admin_pass  = (string)($_POST['admin_pass'] ?? '');
        if (preg_match('/[\r\n\x00]/', $admin_pass)) {
            $errorStep = 2;
            throw new Exception("Invalid Administrator Password: Line breaks are not allowed.");
        }
        $session_name = preg_replace('/[^a-zA-Z0-9_]/', '', sanitize_env_input($_POST['session_name'] ?? 'portal_session', 'Session Name'));
        $inst_name = sanitize_env_input($_POST['inst_name'] ?? '', 'Institution Name') ?: 'Institution Name';
        $app_url = rtrim(sanitize_env_input($_POST['app_url'] ?? '', 'Public Portal URL'), '/');
        $app_parts = parse_url($app_url);
        $app_host = strtolower((string)($app_parts['host'] ?? ''));
        $local_http = strtolower((string)($app_parts['scheme'] ?? '')) === 'http'
            && in_array($app_host, ['localhost', '127.0.0.1'], true);
        if (!is_array($app_parts) || empty($app_parts['host']) || isset($app_parts['user']) || isset($app_parts['pass'])
            || isset($app_parts['query']) || isset($app_parts['fragment'])
            || (strtolower((string)($app_parts['scheme'] ?? '')) !== 'https' && !$local_http)) {
            $errorStep = 2;
            throw new Exception('Public Portal URL must be HTTPS. Localhost may use HTTP for development.');
        }
        
        if (!extension_loaded('curl')) {
            $errorStep = 3;
            throw new Exception("Installation aborted: The 'curl' extension is required for license verification.");
        }

        // 1. Strict Input Validation
        if (!preg_match('/^[a-z0-9_]+$/i', $db_name)) {
            $errorStep = 1;
            throw new Exception("Invalid database name. Use only alphanumeric characters and underscores.");
        }

        if (!filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
            $errorStep = 2;
            throw new Exception("Invalid administrator email address.");
        }

        if (strlen($admin_pass) < 8) {
            $errorStep = 2;
            throw new Exception("Administrator password must be at least 8 characters long.");
        }

        // 2. License Inputs Validation
        $license_key = sanitize_env_input($_POST['license_key'] ?? '', 'License Key');
        $license_email = sanitize_env_input($_POST['license_email'] ?? '', 'License Email');
        $activation_token = sanitize_env_input($_POST['activation_token'] ?? '', 'Activation Secret');
        
        if (!preg_match('/^(SAP|SLP)-[A-Z0-9]{5}-[A-Z0-9]{5}-[A-Z0-9]{5}$/i', $license_key)) {
            $errorStep = 3;
            throw new Exception("Invalid License Key format. It should be SAP-XXXXX-XXXXX-XXXXX.");
        }
        
        if (!filter_var($license_email, FILTER_VALIDATE_EMAIL)) {
            $errorStep = 3;
            throw new Exception("Invalid registered license email address.");
        }

        // A fresh schema can exceed the common 30-second request limit on slower disks.
        // Check before creating tables, so a locked PHP limit cannot leave a partial install.
        $requestLimit = (int)ini_get('max_execution_time');
        if ($requestLimit > 0 && $requestLimit < 240
            && (!function_exists('set_time_limit') || !@set_time_limit(240))) {
            throw new Exception('Set PHP max_execution_time to at least 240 seconds for installation and retry.');
        }
        // Migrations may need the installation key for deterministic hashing.
        $pendingKey = is_file($pendingKeyPath) ? trim((string)file_get_contents($pendingKeyPath)) : '';
        $app_key = read_install_env_value('APP_KEY') ?: (preg_match('/^SA_[a-f0-9]{32}$/', $pendingKey) ? $pendingKey : 'SA_' . bin2hex(random_bytes(16)));
        if (!is_dir(dirname($pendingKeyPath)) && !mkdir(dirname($pendingKeyPath), 0755, true) && !is_dir(dirname($pendingKeyPath))) {
            throw new Exception('Could not create installer key directory.');
        }
        if (file_put_contents($pendingKeyPath, $app_key . PHP_EOL, LOCK_EX) === false) {
            throw new Exception('Could not stage the installation key.');
        }
        @chmod($pendingKeyPath, 0600);
        install_set_runtime_key($app_key);

        // 3. Test Database connection BEFORE writing .env
        $conn = @new mysqli($db_host, $db_user, $db_pass);
        if ($conn->connect_error) {
            $errorStep = 1;
            throw new Exception("Database Connection Failed: " . $conn->connect_error);
        }
        $freshDatabaseConnection = $conn;
        $freshDatabaseName = $db_name;

        $escaped_db_name = str_replace('`', '``', $db_name);
        if (!$conn->select_db($db_name)) {
            if (!$conn->query("CREATE DATABASE `$escaped_db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
                throw new Exception("Could not select or create installation database: " . $conn->error);
            }
            $freshDatabaseCreatedByInstaller = true;
            if (!$conn->select_db($db_name)) {
                throw new Exception("Could not select the newly created installation database: " . $conn->error);
            }
        }
        $existingTables = $conn->query('SHOW TABLES');
        if (!$existingTables) {
            throw new Exception("Could not verify that the installation database is empty: " . $conn->error);
        }
        if ($existingTables->num_rows > 0) {
            throw new Exception('Installation database is not empty. Use an empty database reserved for ScholarAIMS.');
        }
        $freshDatabaseWasVerifiedEmpty = true;
        probe_installer_database_privileges($conn);

        // 4. Import Schema
        import_installer_schema($conn);
        require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';
        if (!MigrationRunner::run($conn) || !MigrationRunner::isUpToDate($conn)) {
            throw new Exception('Schema migrations failed during installation. No portal data was created.');
        }

        // 5. Stage institution, admin, and configuration locally before remote activation.
        $conn->begin_transaction();
        $freshTransactionStarted = true;
        $hashed_pass = password_hash($admin_pass, PASSWORD_DEFAULT);
        $inst_code = 'SA-' . strtoupper(substr(md5((string)time()), 0, 6));
        $logo_path = 'student_management/assets/img/scholaraims_logo.png'; 
        
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, institution_code, approval_status, plan_type, logo_path) VALUES (?, ?, ?, 'approved', 'unlimited', ?)");
        $stmt->bind_param("ssss", $inst_name, $admin_email, $inst_code, $logo_path);
        if (!$stmt->execute()) throw new Exception('Institution creation failed: ' . $stmt->error);
        $inst_id = $conn->insert_id;
        $stmt->close();
        
        $username = 'admin_' . substr(md5((string)time()), 0, 5);
        $stmt = $conn->prepare("INSERT INTO users (name, email, username, password, role, institution_id, is_verified) VALUES ('Administrator', ?, ?, ?, 'super_admin', ?, 1)");
        $stmt->bind_param("sssi", $admin_email, $username, $hashed_pass, $inst_id);
        if (!$stmt->execute()) throw new Exception('Administrator creation failed: ' . $stmt->error);
        $stmt->close();

        require_once __DIR__ . '/../includes/RoleService.php';
        if (!RoleService::seedInitialRoles($conn, (int)$inst_id)) {
            throw new Exception('Initial role provisioning failed.');
        }

        // 6. Stage the finalized .env file before binding the license.
        $env_content = build_install_env_content($db_host, $db_name, $db_user, $db_pass, $session_name, $app_key, $inst_id, $app_url);
        $temp_env = __DIR__ . '/../.env.tmp.' . bin2hex(random_bytes(8));
        if (file_put_contents($temp_env, $env_content) === false) {
            throw new Exception("Failed to write temporary configuration file.");
        }
        $tempLock = $lock_file . '.tmp.' . bin2hex(random_bytes(8));
        if (file_put_contents($tempLock, date('c'), LOCK_EX) === false) {
            throw new Exception('Failed to stage installer lock file.');
        }
        // 7. License activation is the last external mutation.
        LicenseHelper::activate($license_key, $license_email, $activation_token);
        $licenseActivated = true;
        $conn->commit();
        $freshTransactionStarted = false;

        if (!rename($temp_env, $envPath)) {
            @unlink($temp_env);
            throw new Exception("Failed to finalize .env configuration file.");
        }
        $temp_env = null;
        $envFinalized = true;

        // 8. Provision autonomous queue workers where the host permits it.
        $workerSetup = install_provision_queue_workers();

        // 9. Create Lock File
        if (!rename($tempLock, $lock_file)) {
            throw new Exception('Failed to finalize installer lock file.');
        }
        $tempLock = null;
        @unlink($pendingKeyPath);

        $message = "Success! Portal has been installed successfully.";
        $messageType = 'success';
        
    } catch (Throwable $e) {
        if ($freshTransactionStarted && $freshDatabaseConnection instanceof mysqli) {
            $freshDatabaseConnection->rollback();
        }
        if (!empty($temp_env) && file_exists($temp_env)) {
            @unlink($temp_env);
        }
        if (!empty($tempLock) && file_exists($tempLock)) {
            @unlink($tempLock);
        }
        if ($envFinalized) {
            if (is_string($previousEnv)) file_put_contents($envPath, $previousEnv, LOCK_EX);
            else @unlink($envPath);
        }
        if ($freshDatabaseConnection instanceof mysqli && $freshDatabaseName !== '') {
            if ($freshDatabaseCreatedByInstaller) {
                $escapedFailedDb = str_replace('`', '``', $freshDatabaseName);
                $freshDatabaseConnection->query("DROP DATABASE IF EXISTS `$escapedFailedDb`");
            } elseif ($freshDatabaseWasVerifiedEmpty) {
                install_clear_verified_empty_database($freshDatabaseConnection);
            }
        }
        if ($licenseActivated) {
            if (is_string($previousLicenseCache)) file_put_contents($licenseCachePath, $previousLicenseCache, LOCK_EX);
            else @unlink($licenseCachePath);
        } else {
            @unlink($pendingKeyPath);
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>ScholarAims &bull; Setup Wizard</title>
    <link href="../student_management/assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../student_management/assets/vendors/font-awesome-6/css/all.min.css">
    <style>
        @font-face {
            font-family: 'Manrope';
            src: url('../student_management/assets/fonts/Manrope/Manrope-Regular.woff2') format('woff2');
            font-weight: 400;
            font-style: normal;
            font-display: swap;
        }
        @font-face {
            font-family: 'Manrope';
            src: url('../student_management/assets/fonts/Manrope/Manrope-Bold.woff2') format('woff2');
            font-weight: 700 800;
            font-style: normal;
            font-display: swap;
        }
        :root {
            --brand-primary: #1e3a8a;
            --brand-accent: #2563eb;
            --surface: #ffffff;
            --surface-subtle: #f8fafc;
            --border: #e2e8f0;
            --text-heading: #0f172a;
            --text-body: #334155;
            --text-muted: #64748b;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            width: 100vw;
            background-color: #f8fafc;
            background-image: 
                radial-gradient(at 10% 10%, rgba(37, 99, 235, 0.04) 0px, transparent 50%),
                radial-gradient(at 90% 90%, rgba(30, 58, 138, 0.05) 0px, transparent 50%),
                radial-gradient(#e2e8f0 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 20px 20px;
            font-family: 'Manrope', system-ui, -apple-system, sans-serif;
            color: var(--text-body);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px 10px;
            overflow-x: hidden;
        }

        .setup-wrapper {
            width: 100%;
            max-width: 630px;
            margin: auto;
        }

        .setup-card {
            background: var(--surface);
            border-radius: 20px;
            border: 1px solid var(--border);
            box-shadow: 0 20px 35px -10px rgba(15, 23, 42, 0.07), 0 0 1px rgba(15, 23, 42, 0.08);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        /* Top Brand Header Bar */
        .card-header-bar {
            padding: 16px 22px 14px 22px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            gap: 12px;
        }

        .brand-block {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .brand-logo {
            height: 28px;
            width: auto;
            display: block;
        }

        .version-chip {
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid #dbeafe;
            white-space: nowrap;
        }

        /* Mode Switcher */
        .mode-segmented {
            display: inline-flex;
            background: #f1f5f9;
            padding: 3px;
            border-radius: 9px;
            gap: 2px;
        }

        .mode-tab {
            border: none;
            background: transparent;
            font-size: 0.74rem;
            font-weight: 600;
            color: #64748b;
            padding: 5px 10px;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.18s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }

        .mode-tab.active {
            background: #ffffff;
            color: var(--text-heading);
            font-weight: 700;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
        }

        /* BALANCED EQUAL-WIDTH STEPPER BAR */
        .stepper-nav {
            padding: 6px 12px;
            background: #f8fafc;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }

        .step-item {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 7px 6px;
            border-radius: 9px;
            background: transparent;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            user-select: none;
            border: 1px solid transparent;
            min-width: 0;
            text-align: center;
        }

        .step-item:hover:not(.active) {
            background: #f1f5f9;
        }

        .step-item.active {
            background: #ffffff;
            border-color: #e2e8f0;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }

        .step-badge {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: #edf2f7;
            color: #94a3b8;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            flex-shrink: 0;
        }

        .step-item.active .step-badge {
            background: #eff6ff;
            color: #2563eb;
            border: 1px solid #bfdbfe;
        }

        .step-item.completed .step-badge {
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
        }

        .step-label {
            font-size: 0.76rem;
            font-weight: 600;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .step-item.active .step-label {
            color: #0f172a;
            font-weight: 700;
        }

        .step-item.completed .step-label {
            color: #334155;
        }

        /* Body & Content */
        .card-body-content {
            padding: 18px 22px;
            background: #ffffff;
        }

        .panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            gap: 8px;
        }

        .panel-title {
            font-size: 0.86rem;
            font-weight: 700;
            color: var(--text-heading);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .panel-desc {
            font-size: 0.72rem;
            color: var(--text-muted);
            margin: 0;
        }

        /* Form Inputs */
        .field-group {
            margin-bottom: 10px;
        }

        .field-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .input-box {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 11px;
            color: #94a3b8;
            font-size: 0.78rem;
            pointer-events: none;
        }

        .field-input {
            width: 100%;
            height: 38px;
            font-size: 0.84rem;
            font-family: inherit;
            border-radius: 9px;
            border: 1px solid var(--border);
            padding: 6px 12px 6px 32px;
            color: var(--text-heading);
            background: #ffffff;
            transition: all 0.18s ease;
        }

        .field-input:focus {
            outline: none;
            border-color: var(--brand-accent);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }

        .input-toggle-btn {
            position: absolute;
            right: 8px;
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            padding: 4px 6px;
            font-size: 0.78rem;
        }

        .input-toggle-btn:hover {
            color: var(--brand-accent);
        }

        /* Test DB Button */
        .btn-test-db {
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 7px;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            cursor: pointer;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .btn-test-db:hover {
            background: #dbeafe;
        }

        .db-status-pill {
            display: none;
            font-size: 0.74rem;
            padding: 6px 10px;
            border-radius: 8px;
            margin-bottom: 12px;
            align-items: center;
            gap: 6px;
        }

        .alert-bar {
            padding: 7px 12px;
            font-size: 0.76rem;
            border-radius: 8px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Footer Action Bar */
        .card-footer-bar {
            padding: 12px 22px;
            background: #f8fafc;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .btn-prev {
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
            background: #ffffff;
            border: 1px solid var(--border);
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-prev:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .btn-next {
            font-size: 0.78rem;
            font-weight: 700;
            color: #ffffff;
            background: var(--brand-primary);
            border: none;
            padding: 7px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.18s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 6px rgba(30, 58, 138, 0.2);
        }

        .btn-next:hover {
            background: #1e40af;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(30, 58, 138, 0.3);
        }

        /* System Health Bar */
        .system-health-bar {
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .health-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.66rem;
            font-weight: 600;
            color: #64748b;
            background: #ffffff;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
        }

        .health-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #10b981;
        }

        .health-dot.fail {
            background: #ef4444;
        }

        /* Step Panels */
        .step-panel {
            display: none;
            animation: panelFade 0.2s ease-out;
        }

        .step-panel.active {
            display: block;
        }

        @keyframes panelFade {
            from { opacity: 0; transform: translateY(3px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Success Screen */
        .success-hero {
            text-align: center;
            padding: 20px 10px;
        }

        .success-icon-wrap {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #ecfdf5;
            color: #10b981;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            margin-bottom: 12px;
            border: 2px solid #a7f3d0;
        }

        /* RESPONSIVENESS (Mobile & Narrow Viewports) */
        @media (max-width: 576px) {
            html, body {
                padding: 8px 4px;
                align-items: flex-start;
            }
            .setup-wrapper {
                padding: 0;
            }
            .setup-card {
                border-radius: 16px;
            }
            .card-header-bar {
                padding: 12px 14px 10px 14px;
                flex-wrap: wrap;
                gap: 8px;
            }
            .brand-block {
                width: 100%;
                justify-content: space-between;
            }
            .mode-segmented {
                width: 100%;
                display: flex;
            }
            .mode-tab {
                flex: 1;
                justify-content: center;
                text-align: center;
                padding: 5px 6px;
                font-size: 0.72rem;
            }
            .stepper-nav {
                padding: 6px 8px;
                gap: 4px;
            }
            .step-item {
                padding: 6px 4px;
                gap: 5px;
            }
            .step-label {
                font-size: 0.72rem;
            }
            .card-body-content {
                padding: 14px 14px;
            }
            .card-footer-bar {
                padding: 10px 14px;
            }
        }
    </style>
</head>
<body>

<div class="setup-wrapper">
    <div class="setup-card">
        <!-- Top Brand Header Bar -->
        <div class="card-header-bar">
            <div class="brand-block">
                <img src="../student_management/assets/img/scholaraims_logo.png" alt="ScholarAims" class="brand-logo">
                <span class="version-chip">v<?php echo SA_VERSION; ?></span>
            </div>
            
            <div class="mode-segmented">
                <button type="button" class="mode-tab active" id="btnModeFresh">
                    <i class="fas fa-sparkles"></i> Fresh Setup
                </button>
                <button type="button" class="mode-tab" id="btnModeRestore">
                    <i class="fas fa-rotate-left"></i> Restore Backup
                </button>
            </div>
        </div>

        <?php if ($messageType === 'success'): ?>
            <div class="card-body-content">
                <div class="success-hero">
                    <div class="success-icon-wrap"><i class="fas fa-check"></i></div>
                    <h5 class="fw-bold text-dark mb-1">Installation Successful!</h5>
                    <p class="text-muted small mb-4" style="max-width: 380px; margin: 0 auto;"><?php echo htmlspecialchars($message); ?> Your system is ready to use.</p>
                    <?php if (is_array($workerSetup)): ?>
                        <p class="small mb-4 <?php echo !empty($workerSetup['success']) ? 'text-success' : 'text-warning'; ?>" role="status">
                            <i class="fas <?php echo !empty($workerSetup['success']) ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?> me-1"></i>
                            <?php echo htmlspecialchars((string)($workerSetup['message'] ?? '')); ?>
                        </p>
                    <?php endif; ?>
                    <div>
                        <a href="../auth/login.php" class="btn btn-next px-4 py-2" style="text-decoration: none;">
                            Go to Administrator Portal <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- BALANCED 3-SEGMENT STEPPER BAR -->
            <div class="stepper-nav" id="stepperNav">
                <div class="step-item active" data-step="1">
                    <div class="step-badge" id="stepIcon1">
                        <i class="fas fa-database"></i>
                    </div>
                    <span class="step-label">Database</span>
                </div>
                <div class="step-item" data-step="2">
                    <div class="step-badge" id="stepIcon2">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <span class="step-label">Admin</span>
                </div>
                <div class="step-item" data-step="3">
                    <div class="step-badge" id="stepIcon3">
                        <i class="fas fa-key"></i>
                    </div>
                    <span class="step-label">License</span>
                </div>
            </div>

            <!-- Body Form Content -->
            <div class="card-body-content">
                <?php if ($message && $messageType === 'error'): ?>
                    <div class="alert-bar bg-danger-subtle text-danger border border-danger-subtle">
                        <i class="fas fa-circle-exclamation"></i>
                        <span class="flex-grow-1"><?php echo htmlspecialchars($message); ?></span>
                    </div>
                <?php endif; ?>

                <!-- FRESH INSTALL FORM -->
                <form method="POST" id="freshForm">
                    <input type="hidden" name="session_name" value="Scholaraims_session">
                    <input type="hidden" name="install" value="1">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($installerCsrfToken) ?>">

                    <!-- STEP 1: Database -->
                    <div class="step-panel active" id="stepPanel1">
                        <div class="panel-heading">
                            <div>
                                <h6 class="panel-title"><i class="fas fa-database text-primary"></i> Database Configuration</h6>
                                <p class="panel-desc">Enter your MySQL database server details.</p>
                            </div>
                            <button type="button" class="btn-test-db" id="btnTestDb">
                                <i class="fas fa-bolt text-primary"></i> Test Connection
                            </button>
                        </div>

                        <div id="dbStatusPill" class="db-status-pill"></div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">DB Host</label>
                                    <div class="input-box">
                                        <i class="fas fa-server input-icon"></i>
                                        <input type="text" name="db_host" id="db_host" class="field-input" value="localhost" placeholder="localhost" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">Database Name</label>
                                    <div class="input-box">
                                        <i class="fas fa-database input-icon"></i>
                                        <input type="text" name="db_name" id="db_name" class="field-input" value="scholaraims_db" placeholder="scholaraims_db" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">DB User</label>
                                    <div class="input-box">
                                        <i class="fas fa-user input-icon"></i>
                                        <input type="text" name="db_user" id="db_user" class="field-input" value="root" placeholder="root" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">DB Password</label>
                                    <div class="input-box">
                                        <i class="fas fa-lock input-icon"></i>
                                        <input type="password" name="db_pass" id="db_pass" class="field-input" placeholder="Leave blank if none">
                                        <button type="button" class="input-toggle-btn" id="toggledbPassword">
                                            <i class="fas fa-eye" id="dbPassEye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Administrator & Institution -->
                    <div class="step-panel" id="stepPanel2">
                        <div class="panel-heading">
                            <div>
                                <h6 class="panel-title"><i class="fas fa-user-shield text-primary"></i> Administrator & Branding</h6>
                                <p class="panel-desc">Set up the super-admin account and institution name.</p>
                            </div>
                        </div>

                        <div class="field-group">
                            <label class="field-label">Institution / School Name</label>
                            <div class="input-box">
                                <i class="fas fa-school input-icon"></i>
                                <input type="text" name="inst_name" id="inst_name" class="field-input" value="" placeholder="e.g. Your Institution Name" required>
                            </div>
                        </div>

                        <div class="field-group">
                            <label class="field-label">Public Portal URL</label>
                            <div class="input-box">
                                <i class="fas fa-globe input-icon"></i>
                                <input type="url" name="app_url" id="app_url" class="field-input" placeholder="https://school.example.com/scholaraims" required>
                            </div>
                            <div class="form-text" style="font-size: 0.7rem; color: #64748b;">Used for secure email links and automatic delivery tracking.</div>
                        </div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">Admin Email</label>
                                    <div class="input-box">
                                        <i class="fas fa-envelope input-icon"></i>
                                        <input type="email" name="admin_email" id="admin_email" class="field-input" placeholder="admin@scholaraims.com" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">Admin Password</label>
                                    <div class="input-box">
                                        <i class="fas fa-key input-icon"></i>
                                        <input type="password" name="admin_pass" id="admin_pass" class="field-input" placeholder="Min. 6 characters" required>
                                        <button type="button" class="input-toggle-btn" id="toggleadminPassword">
                                            <i class="fas fa-eye" id="adminPassEye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 3: License & Activation -->
                    <div class="step-panel" id="stepPanel3">
                        <div class="panel-heading">
                            <div>
                                <h6 class="panel-title"><i class="fas fa-shield-halved text-primary"></i> License Verification</h6>
                                <p class="panel-desc">Activate your copy of ScholarAims with your purchase key.</p>
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">License Key</label>
                                    <div class="input-box">
                                        <i class="fas fa-key input-icon"></i>
                                        <input type="text" name="license_key" id="license_key" class="field-input font-monospace" placeholder="SAP-XXXXX-XXXXX-XXXXX" maxlength="23" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="field-group">
                                    <label class="field-label">Registered Email</label>
                                    <div class="input-box">
                                        <i class="fas fa-at input-icon"></i>
                                        <input type="email" name="license_email" id="license_email" class="field-input" placeholder="buyer@email.com" required>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="field-group">
                                    <label class="field-label">Activation Secret (if provided)</label>
                                    <div class="input-box">
                                        <i class="fas fa-shield-halved input-icon"></i>
                                        <input type="text" name="activation_token" id="activation_token" class="field-input font-monospace" placeholder="e.g. ACT-XXXXXX (or leave blank if none)">
                                    </div>
                                    <div class="form-text" style="font-size: 0.7rem; color: #64748b;">Out-of-band activation secret delivered with your license.</div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="p-2 rounded-3 bg-light border text-muted" style="font-size: 0.73rem;">
                                    <i class="fas fa-circle-check text-success me-1"></i>
                                    Ready to install. Schema tables, default academic session, and security keys will be initialized.
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- DISASTER RECOVERY FORM -->
                <form method="POST" enctype="multipart/form-data" id="restoreForm" style="display: none;">
                    <input type="hidden" name="restore_session_name" value="Scholaraims_session">
                    <input type="hidden" name="install_restore" value="1">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($installerCsrfToken) ?>">

                    <div class="panel-heading">
                        <div>
                            <h6 class="panel-title"><i class="fas fa-rotate-left text-warning"></i> Disaster Recovery</h6>
                            <p class="panel-desc">Restore an entire portal snapshot from a <code>.slbackup</code> archive.</p>
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">DB Host</label>
                                <div class="input-box">
                                    <i class="fas fa-server input-icon"></i>
                                    <input type="text" name="restore_db_host" id="restore_db_host" class="field-input" value="localhost" required>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">Empty DB Name</label>
                                <div class="input-box">
                                    <i class="fas fa-database input-icon"></i>
                                    <input type="text" name="restore_db_name" id="restore_db_name" class="field-input" placeholder="restored_portal_db" required>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.68rem;">Shared hosting: create this empty database and assign its user in your hosting panel first.</div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">DB User</label>
                                <div class="input-box">
                                    <i class="fas fa-user input-icon"></i>
                                    <input type="text" name="restore_db_user" id="restore_db_user" class="field-input" value="root" required>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">DB Password</label>
                                <div class="input-box">
                                    <i class="fas fa-lock input-icon"></i>
                                    <input type="password" name="restore_db_pass" id="restore_db_pass" class="field-input" placeholder="Blank if none">
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">Backup Archive (.slbackup)</label>
                                <input type="file" name="restore_archive" class="form-control form-control-sm" accept=".slbackup" required style="font-size: 0.78rem; border-radius: 8px;">
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <div class="field-group">
                                <label class="field-label">Recovery Key File (.txt / .key)</label>
                                <input type="file" name="restore_key_file" class="form-control form-control-sm" accept=".txt,.key" required style="font-size: 0.78rem; border-radius: 8px;">
                            </div>
                        </div>
                        <div class="col-12 mt-1">
                            <div class="form-check" style="font-size: 0.74rem;">
                                <input class="form-check-input" type="checkbox" name="restore_confirm" id="restoreConfirm" value="1" required>
                                <label class="form-check-label text-muted" for="restoreConfirm">
                                    I confirm this database is empty and reserved for restore.
                                </label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Footer Action Controls -->
            <div class="card-footer-bar">
                <button type="button" class="btn-prev" id="btnPrevStep" style="visibility: hidden;">
                    <i class="fas fa-arrow-left"></i> Back
                </button>
                <div class="text-muted small" style="font-size: 0.73rem;" id="stepIndicatorText">
                    Step 1 of 3
                </div>
                <button type="button" class="btn-next" id="btnNextStep">
                    <span id="nextBtnText">Continue</span> <i class="fas fa-arrow-right ms-1" id="nextBtnIcon"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bottom Pre-flight Diagnostics Chips -->
    <div class="system-health-bar">
        <?php foreach ($system_checks as $check): ?>
            <span class="health-chip" title="<?php echo $check['name'] . ': ' . ($check['pass'] ? 'Pass' : 'Fail'); ?>">
                <span class="health-dot <?php echo $check['pass'] ? '' : 'fail'; ?>"></span>
                <?php echo $check['name']; ?>
            </span>
        <?php endforeach; ?>
    </div>
</div>

<script>
let currentMode = 'fresh';
let currentStep = 1;

const STORAGE_KEY_MODE = 'sa_installer_mode';
const STORAGE_KEY_STEP = 'sa_installer_step';
const STORAGE_KEY_DRAFT = 'sa_installer_draft';

function saveDraft() {
    const draft = {
        db_host: document.getElementById('db_host')?.value || '',
        db_name: document.getElementById('db_name')?.value || '',
        db_user: document.getElementById('db_user')?.value || '',
        inst_name: document.getElementById('inst_name')?.value || '',
        app_url: document.getElementById('app_url')?.value || '',
        admin_email: document.getElementById('admin_email')?.value || '',
        license_key: document.getElementById('license_key')?.value || '',
        license_email: document.getElementById('license_email')?.value || '',
        restore_db_host: document.getElementById('restore_db_host')?.value || '',
        restore_db_name: document.getElementById('restore_db_name')?.value || '',
        restore_db_user: document.getElementById('restore_db_user')?.value || '',
    };
    try {
        sessionStorage.setItem(STORAGE_KEY_DRAFT, JSON.stringify(draft));
    } catch(e) {}
}

function loadDraft() {
    try {
        const raw = sessionStorage.getItem(STORAGE_KEY_DRAFT);
        if (!raw) return;
        const draft = JSON.parse(raw);
        for (const [id, val] of Object.entries(draft)) {
            const el = document.getElementById(id);
            if (el && val && !el.value) {
                el.value = val;
            }
        }
    } catch(e) {}
}

const installerActions = {
    btnModeFresh: () => switchMode('fresh'),
    btnModeRestore: () => switchMode('restore'),
    btnTestDb: testDbConnection,
    toggledbPassword: () => togglePass('db_pass', 'dbPassEye'),
    toggleadminPassword: () => togglePass('admin_pass', 'adminPassEye'),
    btnPrevStep: prevStep,
    btnNextStep: nextStep
};
Object.entries(installerActions).forEach(([id, handler]) => {
    document.getElementById(id)?.addEventListener('click', handler);
});
document.querySelectorAll('.step-item[data-step]').forEach(item => {
    item.addEventListener('click', () => goToStep(Number(item.dataset.step)));
});

function switchMode(mode) {
    currentMode = mode;
    localStorage.setItem(STORAGE_KEY_MODE, mode);
    window.location.hash = mode;

    const btnFresh = document.getElementById('btnModeFresh');
    const btnRestore = document.getElementById('btnModeRestore');
    const freshForm = document.getElementById('freshForm');
    const restoreForm = document.getElementById('restoreForm');
    const stepperNav = document.getElementById('stepperNav');
    const btnPrev = document.getElementById('btnPrevStep');
    const btnNext = document.getElementById('btnNextStep');
    const nextText = document.getElementById('nextBtnText');
    const nextIcon = document.getElementById('nextBtnIcon');
    const stepText = document.getElementById('stepIndicatorText');

    if (!freshForm || !restoreForm) return;

    if (mode === 'restore') {
        btnFresh.classList.remove('active');
        btnRestore.classList.add('active');
        freshForm.style.display = 'none';
        restoreForm.style.display = 'block';
        if (stepperNav) stepperNav.style.display = 'none';
        if (btnPrev) btnPrev.style.visibility = 'hidden';
        if (stepText) stepText.textContent = 'Recovery Mode';
        if (nextText && nextIcon) {
            nextText.textContent = 'Restore Backup';
            nextIcon.className = 'fas fa-rotate-left ms-1';
        }
    } else {
        btnRestore.classList.remove('active');
        btnFresh.classList.add('active');
        restoreForm.style.display = 'none';
        freshForm.style.display = 'block';
        if (stepperNav) stepperNav.style.display = 'flex';
        updateStepUI();
    }
}

function goToStep(step) {
    if (currentMode !== 'fresh') return;
    if (step > currentStep) {
        if (!validateStep(currentStep)) return;
    }
    currentStep = step;
    localStorage.setItem(STORAGE_KEY_STEP, step);
    updateStepUI();
}

function nextStep() {
    if (currentMode === 'restore') {
        const restoreForm = document.getElementById('restoreForm');
        const nextBtn = document.getElementById('btnNextStep');
        const nextText = document.getElementById('nextBtnText');
        const nextIcon = document.getElementById('nextBtnIcon');

        if (!restoreForm.reportValidity()) return;
        nextBtn.disabled = true;
        nextBtn.style.opacity = '0.75';
        nextText.textContent = 'Restoring...';
        nextIcon.className = 'fas fa-spinner fa-spin ms-1';
        restoreForm.submit();
        return;
    }

    if (currentStep < 3) {
        if (!validateStep(currentStep)) return;
        currentStep++;
        localStorage.setItem(STORAGE_KEY_STEP, currentStep);
        updateStepUI();
    } else {
        if (!validateStep(3)) return;
        const freshForm = document.getElementById('freshForm');
        const nextBtn = document.getElementById('btnNextStep');
        const nextText = document.getElementById('nextBtnText');
        const nextIcon = document.getElementById('nextBtnIcon');

        nextBtn.disabled = true;
        nextBtn.style.opacity = '0.75';
        nextText.textContent = 'Installing...';
        nextIcon.className = 'fas fa-spinner fa-spin ms-1';
        freshForm.submit();
    }
}

function prevStep() {
    if (currentStep > 1) {
        currentStep--;
        localStorage.setItem(STORAGE_KEY_STEP, currentStep);
        updateStepUI();
    }
}

const STEP_ICONS = {
    1: 'fa-database',
    2: 'fa-user-shield',
    3: 'fa-key'
};

function updateStepUI() {
    for (let i = 1; i <= 3; i++) {
        const panel = document.getElementById('stepPanel' + i);
        const stepEl = document.querySelector('.step-item[data-step="' + i + '"]');
        const iconWrap = document.getElementById('stepIcon' + i);
        
        if (panel) {
            panel.classList.toggle('active', i === currentStep);
        }
        if (stepEl && iconWrap) {
            stepEl.classList.remove('active', 'completed');
            if (i === currentStep) {
                stepEl.classList.add('active');
                iconWrap.innerHTML = '<i class="fas ' + STEP_ICONS[i] + '"></i>';
            } else if (i < currentStep) {
                stepEl.classList.add('completed');
                iconWrap.innerHTML = '<i class="fas fa-check"></i>';
            } else {
                iconWrap.innerHTML = '<i class="fas ' + STEP_ICONS[i] + '"></i>';
            }
        }
    }

    const btnPrev = document.getElementById('btnPrevStep');
    const nextText = document.getElementById('nextBtnText');
    const nextIcon = document.getElementById('nextBtnIcon');
    const stepText = document.getElementById('stepIndicatorText');

    if (btnPrev) {
        btnPrev.style.visibility = (currentStep === 1) ? 'hidden' : 'visible';
    }
    if (stepText) {
        stepText.textContent = 'Step ' + currentStep + ' of 3';
    }
    if (nextText && nextIcon) {
        if (currentStep === 3) {
            nextText.textContent = 'Complete Setup';
            nextIcon.className = 'fas fa-sparkles ms-1';
        } else {
            nextText.textContent = 'Continue';
            nextIcon.className = 'fas fa-arrow-right ms-1';
        }
    }
}

function validateStep(step) {
    if (step === 1) {
        const host = document.getElementById('db_host');
        const name = document.getElementById('db_name');
        const user = document.getElementById('db_user');
        if (!host.value.trim()) { host.focus(); return false; }
        if (!name.value.trim()) { name.focus(); return false; }
        if (!user.value.trim()) { user.focus(); return false; }
        return true;
    }
    if (step === 2) {
        const inst = document.getElementById('inst_name');
        const appUrl = document.getElementById('app_url');
        const email = document.getElementById('admin_email');
        const pass = document.getElementById('admin_pass');
        if (!inst.value.trim()) { inst.focus(); return false; }
        if (!appUrl.value.trim() || !appUrl.checkValidity()) { appUrl.focus(); return false; }
        if (!email.value.trim() || !email.checkValidity()) { email.focus(); return false; }
        if (!pass.value || pass.value.length < 6) { 
            alert('Admin password must be at least 6 characters.');
            pass.focus(); 
            return false; 
        }
        return true;
    }
    if (step === 3) {
        const lic = document.getElementById('license_key');
        const email = document.getElementById('license_email');
        if (!lic.value.trim()) { lic.focus(); return false; }
        if (!email.value.trim() || !email.checkValidity()) { email.focus(); return false; }
        return true;
    }
    return true;
}

function togglePass(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!input || !icon) return;
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash text-primary';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const appUrl = document.getElementById('app_url');
    if (appUrl && !appUrl.value) {
        appUrl.value = window.location.origin + window.location.pathname.replace(/\/install\/?(?:index\.php)?$/, '');
    }
    loadDraft();

    document.querySelectorAll('input').forEach(inp => {
        inp.addEventListener('input', saveDraft);
    });

    const licInput = document.getElementById('license_key');
    if (licInput) {
        licInput.addEventListener('input', function(e) {
            let val = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (val.startsWith('SAP') || val.startsWith('SLP')) {
                let prefix = val.substring(0, 3);
                let rest = val.substring(3);
                let parts = [prefix];
                for (let i = 0; i < rest.length && i < 15; i += 5) {
                    parts.push(rest.substring(i, i + 5));
                }
                e.target.value = parts.join('-');
            }
        });
    }

    const hash = window.location.hash.replace('#', '');
    const savedMode = hash || localStorage.getItem(STORAGE_KEY_MODE) || 'fresh';
    const serverErrorStep = <?php echo (int)$errorStep; ?>;
    const isError = <?php echo ($message && $messageType === 'error') ? 'true' : 'false'; ?>;

    if (savedMode === 'restore') {
        switchMode('restore');
    } else {
        switchMode('fresh');
        if (isError && serverErrorStep) {
            currentStep = serverErrorStep;
        } else {
            const savedStep = parseInt(localStorage.getItem(STORAGE_KEY_STEP) || '1', 10);
            if (savedStep >= 1 && savedStep <= 3) currentStep = savedStep;
        }
        updateStepUI();
    }
});

async function testDbConnection() {
    const btn = document.getElementById('btnTestDb');
    const pill = document.getElementById('dbStatusPill');
    const host = document.getElementById('db_host').value.trim();
    const name = document.getElementById('db_name').value.trim();
    const user = document.getElementById('db_user').value.trim();
    const pass = document.getElementById('db_pass').value;

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Testing...';
    pill.style.display = 'none';

    try {
        const formData = new FormData();
        formData.append('action', 'test_db');
        formData.append('csrf_token', <?= json_encode($installerCsrfToken) ?>);
        formData.append('db_host', host);
        formData.append('db_name', name);
        formData.append('db_user', user);
        formData.append('db_pass', pass);

        const res = await fetch('index.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        pill.style.display = 'flex';
        if (data.success) {
            pill.className = 'db-status-pill bg-success-subtle text-success border border-success-subtle';
            pill.innerHTML = '<i class="fas fa-check-circle"></i> <span>' + data.message + '</span>';
        } else {
            pill.className = 'db-status-pill bg-danger-subtle text-danger border border-danger-subtle';
            pill.innerHTML = '<i class="fas fa-circle-xmark"></i> <span>' + data.message + '</span>';
        }
    } catch(err) {
        pill.style.display = 'flex';
        pill.className = 'db-status-pill bg-danger-subtle text-danger border border-danger-subtle';
        pill.innerHTML = '<i class="fas fa-circle-xmark"></i> <span>Could not reach installer endpoint</span>';
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-bolt text-primary"></i> Test Connection';
    }
}
</script>
</body>
</html>
