<?php

require_once __DIR__ . '/../includes/AuthService.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
};

$original = [];
foreach (['APP_ENV', 'CAPTCHA_PROVIDER', 'TURNSTILE_SITE_KEY', 'TURNSTILE_SECRET_KEY'] as $key) {
    $original[$key] = getenv($key);
}

try {
    putenv('APP_ENV=development');
    putenv('CAPTCHA_PROVIDER=turnstile');
    putenv('TURNSTILE_SITE_KEY=DEV_TEST_SITE_KEY');
    putenv('TURNSTILE_SECRET_KEY=DEV_TEST_SECRET_KEY');

    $assert(AuthService::getEffectiveCaptchaProvider() === 'turnstile', 'A complete Turnstile configuration is honored in every environment.');
    $assert(AuthService::isTurnstileEnabled(), 'Turnstile is enabled when its provider and both keys are configured.');

    putenv('TURNSTILE_SECRET_KEY=');
    $assert(AuthService::getEffectiveCaptchaProvider() === 'math', 'An incomplete Turnstile configuration safely falls back to Math.');

    $view = file_get_contents(__DIR__ . '/../student_management/views/settings/institution_profile/tab_captcha.php');
    $assert(!str_contains($view, 'value="<?php echo htmlspecialchars($turnstileSecretKey)'), 'The stored Turnstile secret is never rendered back into the page.');
    $assert(str_contains($view, 'autocomplete="new-password"'), 'The secret field opts out of credential autofill.');
} finally {
    foreach ($original as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}

echo "CAPTCHA configuration checks passed.\n";
