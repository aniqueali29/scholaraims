<?php

$root = dirname(__DIR__);
$service = file_get_contents($root . '/includes/UserImpersonationService.php');
$controller = file_get_contents($root . '/student_management/impersonation.php');
$audit = file_get_contents($root . '/includes/AuditEventService.php');
$registry = file_get_contents($root . '/includes/AuditActionRegistry.php');
$bannerCss = file_get_contents($root . '/student_management/assets/css/impersonation.css');
$adminLayout = file_get_contents($root . '/student_management/views/layout/app_shell_layout.php');
$studentPortal = file_get_contents($root . '/student_management/student_portal.php');
$studentPortalLayout = file_get_contents($root . '/student_management/views/student_portal/student_portal_layout.php');
$staffJs = file_get_contents($root . '/student_management/assets/js/staff_management.js');
$studentsJs = file_get_contents($root . '/student_management/assets/js/students.js');
$authService = file_get_contents($root . '/includes/AuthService.php');

$checks = [
    'Only super_admin can start impersonation' => str_contains($service, '$actorRole !== \'super_admin\''),
    'Target user lookup is institution scoped' => str_contains($service, 'WHERE id = ? AND institution_id = ?'),
    'Target student lookup is institution scoped' => str_contains($service, 'WHERE s.id = ? AND s.institution_id = ?'),
    'Effective role replaces the session role' => str_contains($service, "\$_SESSION['role'] = \$targetRole"),
    'Target permissions replace the session permissions' => str_contains($service, "\$_SESSION['permissions'] = \$permissions"),
    'Impersonation does not reject an active account only because setup is unverified' => !str_contains($service, 'is_verified'),
    'Real password login remains verification gated' => str_contains($authService, '$is_verified != 1')
        && str_contains($authService, 'isLoginVerificationBypassActive'),
    'Original Super Admin identity is retained server-side' => str_contains($service, "'actor_user_id' => \$actorUserId"),
    'Session ID rotates entering and leaving user view' => substr_count($service, 'session_regenerate_id(true)') === 2,
    'State changes require POST and CSRF' => str_contains($controller, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") && str_contains($controller, '!verifyCSRFToken()'),
    'Staff Login as User targets the real controller from clean routes' => str_contains($staffJs, "window.getAjaxTargetUrl('impersonation.php')"),
    'Student Login as User targets the real controller from clean routes' => str_contains($studentsJs, "window.getAjaxTargetUrl('impersonation.php')"),
    'Audit events retain the original actor during impersonation' => str_contains($audit, "\$event['actor_user_id'] = (int)(\$impersonation['actor_user_id']"),
    'Start and end actions are registered' => str_contains($registry, "'USER_IMPERSONATION_STARTED'") && str_contains($registry, "'USER_IMPERSONATION_ENDED'"),
    'Impersonation banner remains fixed while scrolling' => str_contains($bannerCss, '.body-wrapper > .sa-impersonation-banner') && substr_count($bannerCss, 'position: fixed') >= 2,
    'Admin shell activates impersonation layout on normal pages' => substr_count($adminLayout, 'sa-is-impersonating') >= 2,
    'Student first-login password modal is bypassed only during impersonation' => str_contains($studentPortal, "&& !is_array(\$_SESSION['impersonation'] ?? null)"),
    'Student portal does not render the password modal during impersonation' => str_contains($studentPortalLayout, "if (!\$isImpersonating)")
        && str_contains($studentPortalLayout, "include __DIR__ . '/force_password_change_modal.php'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}

echo count($checks) . ' checks, ' . count($failed) . ' failed.' . PHP_EOL;
exit($failed ? 1 : 0);
