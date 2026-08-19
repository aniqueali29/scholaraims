<?php
/**
 * License Server Global Configuration — Scholar Aims
 * IMPORTANT: Host this on your own secure subdomain (e.g. license.scholaraims.pro),
 * never inside a publicly browsable folder of the main site.
 * IMPORTANT: Make sure this file itself cannot be requested directly by a browser —
 * add a deny rule for *.php config files at the web-server level if it ever sits
 * inside a public docroot, and keep it outside the docroot if at all possible.
 */

// ---- Branding ---------------------------------------------------------
define('APP_NAME', 'Scholar Aims');
define('APP_DOMAIN', 'scholaraims.pro');
define('APP_MAIL_FROM', 'noreply@scholaraims.pro');
define('APP_MAIL_SUPPORT', 'support@scholaraims.pro');
define('APP_ADMIN_EMAIL', 'aniquecodes@gmail.com'); // where activation / sale alerts are sent
define('L_KEY_PREFIX', 'SAP'); // prefix used for generated license keys

// ---- Database -----------------------------------------------------------
define('L_DB_HOST', 'localhost');
define('L_DB_USER', 'root');
define('L_DB_PASS', '');
define('L_DB_NAME', 'scholaraims_cms');

if (file_exists(__DIR__ . '/../includes/EnvLoader.php')) {
    require_once __DIR__ . '/../includes/EnvLoader.php';
    EnvLoader::load(__DIR__ . '/../.env');
}

$licenseSecret = getenv('LICENSE_SERVER_SECRET') ?: ($_ENV['LICENSE_SERVER_SECRET'] ?? (getenv('LICENSE_HMAC_SECRET') ?: ($_ENV['LICENSE_HMAC_SECRET'] ?? '')));
if ($licenseSecret === '' || strlen($licenseSecret) < 32) {
    http_response_code(500);
    die('LICENSE_SERVER_SECRET is not configured.');
}
define('L_SECRET_KEY', $licenseSecret);

date_default_timezone_set('Asia/Karachi');

require_once __DIR__ . '/functions.php';

// ---- Admin accounts --------------------------------------------------------
// Admin logins now live in the `admins` DB table (see schema.sql), not in
// this file. On first run, if that table is empty, login.php sends you to
// setup.php to create the first admin account. From then on, manage admins
// from the "Team & Access" page inside the portal.

// ---- Database connection -------------------------------------------------
// mysqli_report must be set BEFORE the connection is opened, otherwise
// connection failures are silent (mysqli does not throw by default) and the
// try/catch below never actually catches anything.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $l_conn = new mysqli(L_DB_HOST, L_DB_USER, L_DB_PASS, L_DB_NAME);
    $l_conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('[Scholar Aims License Server] DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('<h3>Service Unavailable</h3><p>Could not connect to the license database. Please contact the system administrator.</p>');
}
