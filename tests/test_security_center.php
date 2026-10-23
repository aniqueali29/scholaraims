<?php
declare(strict_types=1);

$failures = [];
function securityCenterAssert(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
}

$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $content = file_get_contents($root . '/' . $path);
    if ($content === false) throw new RuntimeException("Unable to read {$path}");
    return $content;
};

$migration = $read('includes/migrations/list/m220_active_login_security.php');
$deliveryMigration = $read('includes/migrations/list/m221_security_alert_deliveries.php');
$schema = $read('install/schema.sql');
$sessionService = $read('includes/AuthSessionService.php');
$alertService = $read('includes/SecurityAlertService.php');
$mailConfig = $read('includes/Mail/MailConfig.php');
$institutionService = $read('includes/InstitutionService.php');
$smtpView = $read('student_management/views/settings/institution_profile/tab_smtp.php');
$endpoint = $read('student_management/security_center_ajax.php');
$controller = $read('student_management/security_center.php');
$catalog = $read('includes/RolePermissionCatalog.php');
$auth = $read('includes/AuthenticationEventService.php');
$audit = $read('includes/AuditEventService.php');
$registry = $read('includes/AuditActionRegistry.php');
$worker = $read('tools/run_email_queue_worker.php');
$template = $read('includes/Mail/templates/security_alert.php');
$css = $read('student_management/assets/css/security_center.css');
$geoIp = $read('includes/GeoIpService.php');
$composer = json_decode($read('composer.json'), true);
$sessionView = $read('student_management/views/security_center/active_sessions.php');
$alertView = $read('student_management/views/security_center/security_alerts.php');
$layout = $read('student_management/views/security_center/security_center_layout.php');
$clientScript = $read('student_management/assets/js/security_center.js');
$routeAudit = $read('tools/audit_route_security.php');
$retention = $read('includes/AuditRetentionService.php');
$htaccess = $read('.htaccess');

require_once $root . '/includes/Mail/MailConfig.php';
$mailConfigValues = new ReflectionProperty(MailConfig::class, 'databaseValues');
$mailConfigValues->setValue(null, [
    'SECURITY_ALERT_EMAILS_ENABLED' => 'true',
    'SECURITY_ALERT_NEW_DEVICE' => 'false',
    'SECURITY_ALERT_NEW_NETWORK' => 'true',
]);
securityCenterAssert(!MailConfig::isSecurityAlertEmailEnabled('new_device'), 'A disabled alert type fails closed.');
securityCenterAssert(MailConfig::isSecurityAlertEmailEnabled('new_network'), 'An enabled alert type remains deliverable.');
$mailConfigValues->setValue(null, ['SECURITY_ALERT_EMAILS_ENABLED' => 'false', 'SECURITY_ALERT_NEW_NETWORK' => 'true']);
securityCenterAssert(!MailConfig::isSecurityAlertEmailEnabled('new_network'), 'The master alert-email switch overrides individual alert types.');
$mailConfigValues->setValue(null, []);

securityCenterAssert(str_contains($migration, 'active_login_sessions') && str_contains($migration, 'security_alerts'), 'Migration creates both security stores.');
securityCenterAssert(str_contains($schema, 'CREATE TABLE `active_login_sessions`') && str_contains($schema, 'CREATE TABLE `security_alerts`'), 'Fresh-install schema includes both security stores.');
securityCenterAssert(str_contains($deliveryMigration, 'security_alert_deliveries') && str_contains($schema, 'CREATE TABLE `security_alert_deliveries`'), 'Upgrade and fresh-install schemas include per-recipient alert delivery state.');
securityCenterAssert(str_contains($sessionService, 'session_key_hash') && str_contains($sessionService, 'device_key_hash'), 'Session registry persists only hashed session/device keys.');
securityCenterAssert(!str_contains($migration, 'session_id VARCHAR') && !str_contains($migration, 'device_token VARCHAR'), 'Schema does not persist raw session IDs or device tokens.');
securityCenterAssert(str_contains($sessionService, 'owner_user_id') && str_contains($sessionService, 'effective_user_id'), 'Session model separates owner and effective impersonation identity.');
securityCenterAssert(str_contains($sessionService, 'WHERE id = ? AND institution_id = ?') && str_contains($sessionService, 'WHERE institution_id = ? AND owner_user_id = ?'), 'Revocation mutations are tenant scoped.');
securityCenterAssert(str_contains($endpoint, "REQUEST_METHOD'] !== 'POST'") && str_contains($endpoint, 'validateCSRFToken') && str_contains($endpoint, 'checkRateLimit'), 'Security actions require POST, CSRF and rate limiting.');
securityCenterAssert(str_contains($endpoint, "checkPermission('security_sessions_revoke')") && str_contains($endpoint, "checkPermission('security_alerts_manage')"), 'State changes require dedicated server-side permissions.');
securityCenterAssert(str_contains($endpoint, "\$_SESSION['auth_session_owner_id'] ?? \$_SESSION['user_id']"), 'Security actions retain the original session owner as actor during impersonation.');
foreach (['security_sessions_view', 'security_sessions_revoke', 'security_alerts_view', 'security_alerts_manage'] as $permission) {
    securityCenterAssert(str_contains($catalog, "'{$permission}'"), "Permission catalog includes {$permission}.");
}
foreach (['LOGIN_SESSION_REVOKED', 'ACCOUNT_SESSIONS_REVOKED', 'SECURITY_ALERT_ACKNOWLEDGED', 'SECURITY_ALERT_RESOLVED'] as $action) {
    securityCenterAssert(str_contains($registry, "'{$action}'"), "Audit registry includes {$action}.");
}
securityCenterAssert(str_contains($auth, 'observeAuthenticationEvent') && str_contains($audit, 'observeAuditEvent'), 'Canonical authentication and audit writers feed alert detection.');
foreach (['repeated_login_failure', 'new_device', 'new_network', 'mass_export', 'permission_change'] as $type) {
    securityCenterAssert(str_contains($alertService, "'{$type}'"), "Alert service implements {$type} detection.");
}
securityCenterAssert(str_contains($alertService, "EmailService::sendTemplateResult") && str_contains($alertService, "'security_alert'") && str_contains($alertService, "'AUTH_SEC'"), 'Alert mail uses the centralized security email channel.');
securityCenterAssert(str_contains($alertService, 'isSecurityAlertEmailEnabled') && str_contains($alertService, "'disabled'"), 'Disabled alert email policy preserves the alert while skipping delivery.');
foreach (['NEW_DEVICE', 'NEW_NETWORK', 'REPEATED_LOGIN_FAILURE', 'MASS_EXPORT', 'PERMISSION_CHANGE'] as $type) {
    securityCenterAssert(str_contains($mailConfig, "SECURITY_ALERT_{$type}"), "Mail policy includes {$type} control.");
}
securityCenterAssert(str_contains($institutionService, 'getSecurityEmailSummary') && str_contains($smtpView, 'Security Alert Emails'), 'Institution Profile exposes security email controls and delivery summary.');
securityCenterAssert(str_contains($smtpView, "'security_alert' =>") && str_contains($smtpView, "'student_permanent_delete_otp' =>"), 'Security alert and destructive-action templates are manageable from Institution Profile.');
securityCenterAssert(str_contains($alertService, 'recipient_hash') && str_contains($alertService, 'reconcileRecipientDeliveries'), 'Multiple Super Admin recipients retain independent, reconcilable delivery states.');
securityCenterAssert(str_contains($worker, 'dispatchPending') && strpos($worker, 'dispatchPending') < strpos($worker, 'EmailService::processQueue'), 'Existing email worker stages alert email before processing the durable queue.');
securityCenterAssert(str_contains($template, 'IP address') && str_contains($template, 'Approximate location') && str_contains($template, 'Occurrences') && !preg_match('/password|otp|session_key/i', $template), 'Alert template contains operational evidence and no secrets.');
securityCenterAssert(str_contains($geoIp, 'GEOIP_DB_PATH') && str_contains($geoIp, "source' => 'local_maxmind'") && !preg_match('/curl|https?:\\/\\//i', $geoIp), 'GeoIP is optional, local-only, and does not call a network service.');
securityCenterAssert(str_contains($geoIp, 'withDisplayLocation') && str_contains($sessionService, 'GeoIpService::withDisplayLocation') && str_contains($alertService, 'GeoIpService::withDisplayLocation'), 'Legacy sessions and alerts receive a non-persistent local GeoIP display fallback.');
require_once __DIR__ . '/../vendor/autoload.php';
securityCenterAssert(($composer['require']['maxmind-db/reader'] ?? '') !== '' && class_exists('MaxMind\\Db\\Reader'), 'The packaged MaxMind reader is available for local MMDB lookups.');
securityCenterAssert(str_contains($sessionView, 'Location unavailable') && str_contains($sessionView, '(approximate)') && str_contains($alertView, 'Location unavailable') && str_contains($alertView, '(approximate)'), 'Security Center labels location as approximate or unavailable.');
securityCenterAssert(str_contains($controller, "checkPermission('security_sessions_view')") && str_contains($controller, "checkPermission('security_alerts_view')"), 'Security Center read access is permission-gated.');
securityCenterAssert(str_contains($css, '@media(max-width:900px)') && str_contains($css, '@media(max-width:640px)'), 'Security Center includes tablet and mobile responsive layouts.');
securityCenterAssert(str_contains($layout, 'role="tab"') && str_contains($layout, 'role="tabpanel"') && str_contains($clientScript, "setAttribute('aria-selected'"), 'Security Center tabs expose synchronized accessible state.');
securityCenterAssert(str_contains($layout, 'head-header sa-page-title') && str_contains($layout, 'page-title-icon'), 'Security Center uses the shared inline page-title pattern.');
securityCenterAssert(str_contains($sessionView, 'aria-label="Search account sessions"') && str_contains($alertView, 'aria-label="Search security alerts"'), 'Security Center searches have accessible names.');
securityCenterAssert(str_contains($routeAudit, "['GET',  '/student_management/security_center.php']") && str_contains($routeAudit, "['POST', '/student_management/security_center_ajax.php'"), 'Route-security audit covers the Security Center and its state-changing endpoint.');
securityCenterAssert(str_contains($retention, 'deleteEndedLoginSessions') && str_contains($retention, 'deleteResolvedSecurityAlerts'), 'Existing audit retention removes only eligible operational security records.');
securityCenterAssert(str_contains($htaccess, 'RewriteRule ^security-center$') && str_contains($htaccess, 'module=security_center.php'), 'Clean Security Center route is available through Apache routing.');

if ($failures) {
    fwrite(STDERR, count($failures) . " security-center assertion(s) failed.\n");
    exit(1);
}
echo "Security Center checks passed.\n";
