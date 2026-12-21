<?php

function brandingResetAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/institution_profile.php');
$service = file_get_contents($root . '/includes/InstitutionService.php');
$view = file_get_contents($root . '/student_management/views/settings/institution_profile/tab_branding.php');
$script = file_get_contents($root . '/student_management/assets/js/institution_profile.js');

brandingResetAssert(str_contains($controller, "isset(\$_POST['ajax_brand_remove'])") && str_contains($controller, 'verifyCSRFToken()'), 'Brand reset endpoint must require CSRF validation.');
brandingResetAssert(str_contains($service, 'SET logo_path = NULL') && str_contains($service, 'SET logo_small_path = NULL') && str_contains($service, 'SET favicon_path = NULL'), 'All three branding paths must be resettable through the allowlist.');
brandingResetAssert(str_contains($service, 'WHERE id = ?'), 'Brand reset must remain institution scoped.');
brandingResetAssert(substr_count($view, 'js-brand-remove') === 3, 'Each custom branding card must provide a reset control.');
brandingResetAssert(str_contains($view, 'htmlspecialchars($displayFavicon)'), 'The branding card must preview the default ScholarAIMS favicon after reset.');
brandingResetAssert(str_contains($script, "fd.append('csrf_token', iphCsrfToken())") && str_contains($script, 'Use Default Branding'), 'Brand reset client must send CSRF and use the custom confirmation dialog.');

echo "Branding reset checks passed.\n";
