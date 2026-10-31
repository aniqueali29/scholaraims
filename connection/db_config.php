<?php
// Include error handler for proper error management (only if not already suppressed)
if (!defined('SUPPRESS_ERROR_HANDLER')) {
    require_once(__DIR__ . '/../includes/error_handler.php');
}

// Load Environment Variables
require_once(__DIR__ . '/../includes/EnvLoader.php');
$envFilePath = EnvLoader::getEnvPath(__DIR__ . '/../.env');

// 1. Force Installer if not set up
$is_installing = (strpos($_SERVER['PHP_SELF'] ?? '', '/install/') !== false);
if (!$is_installing && (!$envFilePath || !file_exists(__DIR__ . '/../install/install.lock'))) {
    header("Location: " . (file_exists('install/index.php') ? 'install/index.php' : '../install/index.php'));
    exit();
}

if ($envFilePath) {
    EnvLoader::load($envFilePath);
}

// Database credentials
$servername = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: "localhost";
$dbport = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$username = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: "root";
$password = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: "";
$dbname = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: "";

// Ensure MySQLi extension is enabled
if (!function_exists('mysqli_connect')) {
    if (ob_get_level()) {
        ob_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    die(json_encode(['success' => false, 'message' => 'MySQLi extension is not enabled.']));
}

// Disable mysqli exceptions to handle errors manually (Legacy & PHP 8.1+ support)
mysqli_report(MYSQLI_REPORT_OFF);

// Create connection
$conn = @new mysqli($servername, $username, $password, $dbname, $dbport);

// Check connection
if ($conn->connect_error) {
    if (ob_get_level()) {
        ob_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    die(json_encode(['success' => false, 'message' => 'Database connection failed.']));
}

// Set character set and MySQL Session Timezone
$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '+05:00'");

// Global Encryption Key
if (!defined('APP_ENCRYPTION_KEY')) {
    $appKey = $_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '';
    if ($appKey === '') {
        die(json_encode(['success' => false, 'message' => 'Application encryption key is not configured.']));
    }
    define('APP_ENCRYPTION_KEY', $appKey);
}

// GUI-installed portals keep installation email settings in encrypted database
// storage. Managed deployments may force environment-only configuration with
// MAIL_CONFIG_LOCKED=true.
require_once(__DIR__ . '/../includes/Mail/MailConfig.php');
MailConfig::bootstrap($conn);
?>
