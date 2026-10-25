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

// ---- Controller-only environment ----------------------------------------
// The central licensing controller never reads the customer portal's root .env.
function license_server_config_abort(string $message, int $status = 500): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, trim(strip_tags($message)) . PHP_EOL);
        exit(1);
    }
    http_response_code($status);
    exit($message);
}

$licenseEnvPath = __DIR__ . '/.env';
if (!is_file($licenseEnvPath)) {
    license_server_config_abort('License server environment file is missing.');
}
$licenseEnv = parse_ini_file($licenseEnvPath, false, INI_SCANNER_RAW);
if ($licenseEnv === false) {
    license_server_config_abort('License server environment file is invalid.');
}
function license_server_env_value(string $key, string $default = ''): string {
    global $licenseEnv;
    return trim((string)($licenseEnv[$key] ?? $default));
}

function license_server_apply_security_headers(): void {
    $nonce = base64_encode(random_bytes(18));
    define('LICENSE_SERVER_CSP_NONCE', $nonce);

    if (headers_sent()) {
        return;
    }

    header_remove('X-Powered-By');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'");
}

license_server_apply_security_headers();

// ---- Database -----------------------------------------------------------
$licenseDbHost = license_server_env_value('LICENSE_SERVER_DB_HOST');
$licenseDbUser = license_server_env_value('LICENSE_SERVER_DB_USER');
$licenseDbPass = license_server_env_value('LICENSE_SERVER_DB_PASS');
$licenseDbName = license_server_env_value('LICENSE_SERVER_DB_NAME');

if ($licenseDbHost === '' || $licenseDbUser === '' || $licenseDbName === '') {
    license_server_config_abort('License database configuration is incomplete.');
}

define('L_DB_HOST', $licenseDbHost);
define('L_DB_USER', $licenseDbUser);
define('L_DB_PASS', $licenseDbPass);
define('L_DB_NAME', $licenseDbName);

$licenseSecret = license_server_env_value('LICENSE_SERVER_SECRET');
if ($licenseSecret === '' || strlen($licenseSecret) < 32) {
    license_server_config_abort('LICENSE_SERVER_SECRET is not configured.');
}
define('L_SECRET_KEY', $licenseSecret);

$licenseSessionTimeout = (int)license_server_env_value('LICENSE_SERVER_SESSION_TIMEOUT', '1800');
define('L_SESSION_TIMEOUT', max(300, min($licenseSessionTimeout, 43200)));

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
    license_server_config_abort('<h3>Service Unavailable</h3><p>Could not connect to the license database. Please contact the system administrator.</p>', 503);
}
