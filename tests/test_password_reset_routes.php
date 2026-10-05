<?php

function resetRouteAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$root = dirname(__DIR__);
$htaccess = file_get_contents($root . '/.htaccess');
$resetController = file_get_contents($root . '/auth/reset_pass.php');
$verifyController = file_get_contents($root . '/auth/verify_reset_otp.php');
$passwordController = file_get_contents($root . '/auth/new_password.php');
$loginController = file_get_contents($root . '/auth/login.php');
$loginLayout = file_get_contents($root . '/auth/views/login_layout.php');
$mailService = file_get_contents($root . '/includes/Mail/MailService.php');

foreach (['password-reset', 'password-reset/verify', 'password-reset/new-password'] as $route) {
    resetRouteAssert(str_contains($htaccess, 'RewriteRule ^' . $route), "Missing clean route: {$route}");
}
resetRouteAssert(str_contains($resetController, "enforceCleanPublicRoute('reset_pass.php', 'password-reset')"), 'Reset request does not canonicalize its legacy URL.');
resetRouteAssert(str_contains($verifyController, "enforceCleanPublicRoute('verify_reset_otp.php', 'password-reset/verify')"), 'OTP verification does not canonicalize its legacy URL.');
resetRouteAssert(str_contains($passwordController, "enforceCleanPublicRoute('new_password.php', 'password-reset/new-password')"), 'New-password page does not canonicalize its legacy URL.');
resetRouteAssert(str_contains($loginController, "enforceCleanPublicRoute('login.php', 'login')"), 'Login page does not canonicalize its legacy URL.');
resetRouteAssert(str_contains($loginLayout, "'password-reset'"), 'Login page still links to the legacy reset script.');
resetRouteAssert(!str_contains($resetController, 'Your password reset code has been queued and should arrive shortly.'), 'OTP verification still receives the queued-delivery banner.');

$immediateMethod = substr(
    $mailService,
    strpos($mailService, 'private static function requiresImmediateDelivery'),
    strpos($mailService, 'private static function requiresSecureIntent') - strpos($mailService, 'private static function requiresImmediateDelivery')
);
resetRouteAssert(!str_contains($immediateMethod, "'password_reset_otp'"), 'Password-reset OTP is still configured for immediate SMTP delivery.');
resetRouteAssert(str_contains($mailService, 'self::databaseExpiry(300)'), 'Password-reset OTP queue expiry is missing or does not use the database clock convention.');

echo "Password-reset clean-route checks passed.\n";
