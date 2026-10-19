<?php

require_once __DIR__ . '/../includes/AuthService.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(AuthService::requiresMandatory2FA('super_admin', []), 'Super admins must use 2FA.');
$assert(!AuthService::requiresMandatory2FA('admin', ['all']), 'Normal admins may opt in to 2FA.');
$assert(!AuthService::requiresMandatory2FA('staff', ['fee_payment_collect']), 'Finance accounts may opt in to 2FA.');
$assert(!AuthService::requiresMandatory2FA('staff', 'security_alerts_manage'), 'Security accounts may opt in to 2FA.');
$assert(!AuthService::requiresMandatory2FA('teacher', ['attendance']), 'Ordinary teaching accounts are not forced into 2FA.');

$sessionConfig = file_get_contents(__DIR__ . '/../includes/session_config.php');
$navbar = file_get_contents(__DIR__ . '/../student_management/views/layout/navbar.php');
$setupController = file_get_contents(__DIR__ . '/../auth/setup_2fa.php');
$assert(str_contains((string)$sessionConfig, "'force_2fa_setup'"), 'The global request gate must enforce required 2FA setup.');
$assert(str_contains((string)$navbar, 'Two-Factor Security'), 'The profile menu must expose 2FA setup.');
$assert(str_contains((string)$setupController, "'policy_required'"), 'Mandatory accounts must not disable 2FA.');

echo "Two-factor policy tests passed.\n";
