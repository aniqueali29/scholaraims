<?php

require_once __DIR__ . '/../includes/Mail/MailConfig.php';
require_once __DIR__ . '/../includes/Mail/MailTemplate.php';
require_once __DIR__ . '/../includes/Mail/MailLogger.php';
require_once __DIR__ . '/../includes/SmtpClient.php';
require_once __DIR__ . '/../includes/Mail/MailService.php';

function email_security_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$keys = [
    'SMTP_ENABLED',
    'SMTP_AUTH_SEC',
    'MAIL_HOST',
    'MAIL_PORT',
    'MAIL_USER',
    'MAIL_PASS',
    'MAIL_FROM',
    'MAIL_TIMEOUT_SECONDS',
    'APP_URL',
    'PUBLIC_APP_URL',
    'APP_ENV',
    'SMTP_ENROLLMENT',
    'SMTP_ADMISSIONS',
    'SMTP_FINANCE',
    'SMTP_LIBRARY',
    'SMTP_STAFF_MGMT',
    'MAIL_MODE',
];
$previous = [];

foreach ($keys as $key) {
    $environmentValue = getenv($key);
    $previous[$key] = [
        'env' => $_ENV[$key] ?? null,
        'process' => $environmentValue === false ? null : $environmentValue,
    ];
    unset($_ENV[$key]);
    putenv($key);
}

try {
    email_security_assert(!MailConfig::isEnabled(), 'Missing SMTP_ENABLED did not fail closed.');
    email_security_assert(MailConfig::mode() === 'log', 'Missing MAIL_MODE did not select the safe log-only mode.');

    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_AUTH_SEC'] = 'true';
    $_ENV['MAIL_MODE'] = 'invalid-mode';
    email_security_assert(MailConfig::isEnabled('AUTH_SEC'), 'Known enabled channel was rejected.');
    email_security_assert(!MailConfig::isEnabled('MISSPELLED_CHANNEL'), 'Unknown mail channel did not fail closed.');
    email_security_assert(MailConfig::mode() === 'log', 'Invalid MAIL_MODE did not fail closed.');

    $_ENV['MAIL_PASS'] = 'secret with spaces';
    email_security_assert(MailConfig::smtp()['pass'] === 'secret with spaces', 'SMTP password was mutated while parsing configuration.');
    $_ENV['MAIL_TIMEOUT_SECONDS'] = '999';
    email_security_assert(MailConfig::smtp()['timeout'] === 10, 'SMTP I/O timeout exceeded the worker safety ceiling.');
    $_ENV['MAIL_TIMEOUT_SECONDS'] = '1';
    email_security_assert(MailConfig::smtp()['timeout'] === 5, 'SMTP I/O timeout fell below the supported minimum.');
    email_security_assert(
        in_array('MAIL_HOST', MailConfig::smtpValidationErrors(), true),
        'Incomplete SMTP configuration was accepted as ready.'
    );

    $capabilities = SmtpClient::capabilitiesFromEhlo(
        "250-smtp.example.test\r\n250-STARTTLS\r\n250-AUTH LOGIN PLAIN\r\n250 SIZE 10485760\r\n"
    );
    email_security_assert(isset($capabilities['STARTTLS']), 'EHLO STARTTLS capability was not parsed.');
    email_security_assert(($capabilities['AUTH'] ?? '') === 'LOGIN PLAIN', 'EHLO authentication mechanisms were not parsed.');
    $downgradedCapabilities = SmtpClient::capabilitiesFromEhlo("250-smtp.example.test\r\n250 SIZE 10485760\r\n");
    email_security_assert(!isset($downgradedCapabilities['STARTTLS'], $downgradedCapabilities['AUTH']), 'Missing secure SMTP capabilities were invented by the parser.');
    $smtpSource = file_get_contents(__DIR__ . '/../includes/SmtpClient.php');
    email_security_assert(
        $smtpSource !== false && str_contains($smtpSource, "'Message-ID: <' . \$messageId"),
        'Application message identity is not carried into the RFC Message-ID header.'
    );
    email_security_assert(
        $smtpSource !== false && str_contains($smtpSource, "'X-Mailin-custom: scholaraims_message_id:' . \$messageId"),
        'Application message identity is not carried in the Brevo webhook correlation header.'
    );
    email_security_assert(
        str_contains((string)$smtpSource, "preg_match('/\\bqueued\\s+as\\s+<?([^>\\s]+)>?/i'"),
        'Brevo SMTP queue identifiers are not captured for webhook fallback correlation.'
    );
    $mime = SmtpClient::buildMimeEntity(
        '<h1>Account ready</h1><p>Open <a href="https://example.test/login">the portal</a>.</p>',
        true,
        '=_ScholarAIMS_1234567890abcdef'
    );
    email_security_assert(
        str_starts_with($mime['content_type'], 'multipart/alternative;'),
        'HTML mail is not emitted as multipart/alternative.'
    );
    email_security_assert(
        str_contains($mime['body'], 'Content-Type: text/plain; charset=UTF-8')
        && str_contains($mime['body'], 'Content-Type: text/html; charset=UTF-8')
        && str_contains(quoted_printable_decode($mime['body']), 'the portal (https://example.test/login)'),
        'Multipart mail lacks a meaningful plain-text alternative with its action URL.'
    );

    $rendered = MailTemplate::render('auth_verify', [
        'institution_name' => 'DEV_TEST Institution',
        'verify_url' => 'https://example.test/verify?a=1&b=2',
    ]);
    email_security_assert(
        str_contains($rendered['html'], 'href="https://example.test/verify?a=1&amp;b=2"'),
        'Action URL was not escaped exactly once.'
    );
    email_security_assert(!str_contains($rendered['html'], '&amp;amp;'), 'Action URL was double encoded.');

    $studentEmailOtp = MailTemplate::render('student_email_change_otp', [
        'institution_name' => 'DEV_TEST Institution',
        'otp' => '482731',
        'expires_in' => '10 minutes',
    ]);
    email_security_assert(
        str_contains($studentEmailOtp['html'], '482731')
        && str_contains($studentEmailOtp['html'], '10 minutes'),
        'Student email-change OTP template did not render its expiring code.'
    );
    $immediatePolicy = new ReflectionMethod(MailService::class, 'requiresImmediateDelivery');
    $immediatePolicy->setAccessible(true);
    email_security_assert(
        $immediatePolicy->invoke(null, 'student_email_change_otp') === true,
        'Student email-change OTP was not assigned to immediate delivery.'
    );

    $paymentReceipt = MailTemplate::render('payment_confirmation', [
        'institution_name' => 'DEV_TEST Institution',
        'student_name' => 'DEV_TEST Student',
        'invoice_id' => '123',
        'invoice_title' => 'DEV_TEST Fee',
        'amount_paid' => 'PKR 1,000.00',
        'status' => 'Paid',
        'payment_date' => 'October 15, 2026',
        'login_url' => 'https://example.test/print-fee-payment-receipt?payment_id=456',
    ]);
    email_security_assert(
        str_contains($paymentReceipt['html'], '>View receipt<')
        && str_contains($paymentReceipt['html'], 'href="https://example.test/print-fee-payment-receipt?payment_id=456"'),
        'Payment confirmation does not link to the professional payment receipt.'
    );

    $feePaymentSource = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
    $formVoucherSource = file_get_contents(__DIR__ . '/../includes/AdmissionFormVoucherService.php');
    email_security_assert(
        $feePaymentSource !== false
        && (
            str_contains($feePaymentSource, "print-fee-payment-receipt?payment_id=' . \$paymentId")
            || str_contains($feePaymentSource, "print-fee-payment-receipt?payment_id=' . \$allocationPaymentId")
        ),
        'Normal payment confirmation still links to an invoice or challan.'
    );
    email_security_assert(
        $formVoucherSource !== false
        && str_contains($formVoucherSource, "&document=receipt"),
        'Admission-form payment confirmation does not link to its token-protected receipt.'
    );

    $sanitizedOverride = MailTemplate::render('welcome', [
        'institution_name' => 'DEV_TEST Institution',
        'login_url' => 'https://example.test/login',
    ], [
        'intro' => '<img src=x onerror=alert(1)>Hello {{institution_name}}',
        'note' => '<a href="https://evil.example">Click me</a>',
    ]);
    email_security_assert(
        !str_contains($sanitizedOverride['html'], '<img')
        && !str_contains($sanitizedOverride['html'], '<a href="https://evil.example"')
        && str_contains($sanitizedOverride['html'], '&lt;img src=x onerror=alert(1)&gt;'),
        'Tenant template prose override was rendered as executable HTML.'
    );

    $unsafeRejected = false;
    try {
        MailTemplate::render('welcome', [
            'institution_name' => 'DEV_TEST Institution',
            'login_url' => 'https://example.test/login',
        ], [
            'subject' => 'Welcome',
            'intro' => 'Welcome',
            'button_text' => 'Open',
            'button_url' => 'javascript:alert(1)',
        ]);
    } catch (InvalidArgumentException $e) {
        $unsafeRejected = true;
    }
    email_security_assert($unsafeRejected, 'Unsafe template button URL was accepted.');

    $legacyError = 'SMTP Error for command [c2VjcmV0LXNtdHAtcGFzc3dvcmQ=]: 535 authentication failed';
    $safeError = MailLogger::safeErrorMessage($legacyError);
    email_security_assert(!str_contains((string)$safeError, 'c2VjcmV0'), 'Legacy SMTP credential value was not redacted.');
    email_security_assert(str_contains((string)$safeError, '[redacted]'), 'Redacted SMTP error lacks a safe marker.');

    $client = new SmtpClient('smtp.example.test', 25, 'user', 'secret');
    $client->setFrom('sender@example.test', 'DEV_TEST Sender');
    $result = $client->send('recipient@example.test', 'DEV_TEST Subject', 'Body', false);
    email_security_assert(empty($result['success']), 'Unsupported plaintext SMTP port was accepted.');
    email_security_assert(($result['status'] ?? '') === 'invalid', 'Unsafe SMTP port returned the wrong state.');

    $smtpFailure = new SmtpCommandException('SMTP recipient failed: 550 rejected', '550');
    email_security_assert($smtpFailure->responseCode() === '550', 'Sanitized SMTP failure code was not retained for delivery audit.');
    $invalidSmtpFailure = new SmtpCommandException('Connection failed', 'not-a-code');
    email_security_assert($invalidSmtpFailure->responseCode() === null, 'Invalid provider response code entered the delivery audit contract.');
    $client->setPersistent(true);
    $client->disconnect();
    $client->disconnect();

    $client = new SmtpClient('smtp.example.test', 587, 'user', 'secret');
    $client->setFrom('sender@example.test', "Injected\r\nBcc: victim@example.test");
    $result = $client->send('recipient@example.test', 'DEV_TEST Subject', 'Body', false);
    email_security_assert(empty($result['success']), 'Header injection value was accepted.');

    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_AUTH_SEC'] = 'true';
    $_ENV['MAIL_MODE'] = 'queue';
    $misconfiguredDelivery = MailService::sendTemplateResult(1, 'recipient@example.test', 'custom_notification', [
        'subject' => 'DEV_TEST invalid transport configuration',
        'message_html' => 'DEV_TEST invalid transport configuration',
    ]);
    email_security_assert(
        ($misconfiguredDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($misconfiguredDelivery['message'] ?? ''), 'MAIL_HOST'),
        'Queue mode accepted a message before SMTP configuration was valid.'
    );
    email_security_assert(
        array_key_exists('message_id', $misconfiguredDelivery)
        && ($misconfiguredDelivery['mode'] ?? '') === 'queue'
        && ($misconfiguredDelivery['channel'] ?? '') === 'GENERAL'
        && array_key_exists('retryable', $misconfiguredDelivery)
        && array_key_exists('provider_message_id', $misconfiguredDelivery)
        && !empty($misconfiguredDelivery['error_code']),
        'Structured delivery result is missing lifecycle metadata.'
    );
    $_ENV['MAIL_HOST'] = 'smtp.example.test';
    $_ENV['MAIL_PORT'] = '25';
    $_ENV['MAIL_USER'] = 'user@example.test';
    $_ENV['MAIL_PASS'] = 'secret';
    $_ENV['MAIL_FROM'] = 'sender@example.test';
    $secureDelivery = MailService::sendTemplateResult(1, 'recipient@example.test', 'password_reset_otp', [
        'otp' => '123456',
        'expires_in' => '5 minutes',
    ], 'AUTH_SEC');
    email_security_assert(
        ($secureDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($secureDelivery['message'] ?? ''), 'MAIL_PORT'),
        'Password-reset OTP did not reject invalid queue transport configuration.'
    );
    $_ENV['MAIL_PORT'] = '587';
    $ordinaryDelivery = MailService::sendTemplateResult(1, 'recipient@example.test', 'custom_notification', [
        'subject' => 'DEV_TEST queued priority',
        'message_html' => 'DEV_TEST queued priority',
    ], null, 'high');
    email_security_assert(
        ($ordinaryDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($ordinaryDelivery['message'] ?? ''), 'suppression policy'),
        'High priority ordinary email bypassed queue mode.'
    );
    $renderedSecretDelivery = MailService::sendTemplateResult(1, 'recipient@example.test', 'staff_password_reset', [
        'name' => 'DEV_TEST Staff',
        'reset_url' => 'https://example.test/reset?token=DEV_TEST_SECRET',
        'expires_in' => '30 minutes',
    ], 'AUTH_SEC');
    email_security_assert(
        ($renderedSecretDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($renderedSecretDelivery['message'] ?? ''), 'secure intent'),
        'Generic mail API accepted a rendered security-token template.'
    );
    $oversizedDelivery = MailService::sendTemplateResult(1, 'recipient@example.test', 'custom_notification', [
        'subject' => 'DEV_TEST oversized payload',
        'message_html' => str_repeat('x', 1048576),
    ]);
    email_security_assert(
        ($oversizedDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($oversizedDelivery['message'] ?? ''), '1 MiB'),
        'Oversized rendered email crossed the service boundary.'
    );

    $_ENV['MAIL_MODE'] = 'log';
    foreach (['SMTP_AUTH_SEC', 'SMTP_ENROLLMENT', 'SMTP_ADMISSIONS', 'SMTP_FINANCE', 'SMTP_LIBRARY', 'SMTP_STAFF_MGMT'] as $flag) {
        $_ENV[$flag] = 'true';
    }
    $modeData = [
        'institution_name' => 'DEV_TEST Institution', 'name' => 'DEV_TEST User',
        'reason' => 'DEV_TEST reason', 'filename' => 'DEV_TEST.sql', 'otp' => '123456',
        'expires_in' => '5 minutes', 'subject' => 'DEV_TEST subject',
        'message_html' => '<p>DEV_TEST message</p>', 'invoice_id' => '1',
        'student_name' => 'DEV_TEST Student', 'roll_no' => 'DEV-1',
        'invoice_title' => 'DEV_TEST invoice', 'amount' => '100.00',
        'due_date' => '2026-10-03', 'login_url' => 'https://example.test/login',
        'amount_paid' => '100.00', 'status' => 'paid', 'payment_date' => '2026-10-02',
        'provisional_reference' => 'DEV-REF', 'program_title' => 'DEV_TEST Program',
        'reservation_expires' => '2026-10-03', 'challan_url' => 'https://example.test/challan',
        'tracking_id' => 'DEV-TRACK', 'track_url' => 'https://example.test/track',
        'patron_name' => 'DEV_TEST Patron', 'book_title' => 'DEV_TEST Book',
        'library_url' => 'https://example.test/library', 'holding_hours' => '24',
        'expires_at' => '2026-10-03',
    ];
    $policyTemplates = [
        'admission_rejected' => 'ADMISSIONS', 'backup_restore_otp' => 'AUTH_SEC',
        'custom_notification' => null, 'fee_invoice' => 'FINANCE',
        'library_book_due_tomorrow' => 'LIBRARY', 'library_book_overdue' => 'LIBRARY',
        'library_reservation_available' => 'LIBRARY', 'password_changed' => 'AUTH_SEC',
        'password_reset_otp' => 'AUTH_SEC', 'payment_confirmation' => 'FINANCE',
        'provisional_reserved' => 'ADMISSIONS', 'registration_received' => 'ENROLLMENT',
        'session_delete_otp' => 'AUTH_SEC', 'welcome' => 'AUTH_SEC',
    ];
    foreach ($policyTemplates as $templateKey => $channel) {
        $policyResult = MailService::sendTemplateResult(1, 'recipient@example.test', $templateKey, $modeData, $channel);
        email_security_assert(
            ($policyResult['status'] ?? '') === 'simulated'
            && empty($policyResult['accepted'])
            && ($policyResult['mode'] ?? '') === 'log',
            "Template {$templateKey} bypassed log-only System Email Mode."
        );
    }

    $root = realpath(__DIR__ . '/..');
    $legacyCalls = [];
    $legacyPattern = '/\b(?:EmailService|MailService)::(?:sendTemplate|queueTemplate|sendVerificationLink|sendWelcomeEmail|sendPasswordResetOTP|queuePasswordResetOTP|sendSessionDeleteOTP|sendPasswordChanged|sendStaffCredentials|sendStaffPasswordReset|queueStaffPasswordReset|sendCustomEmail)\s*\(/';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if ($file->getExtension() !== 'php'
            || str_contains($path, '/tests/')
            || str_contains($path, '/license_server/')
            || str_contains($path, '/vendor/')
            || str_ends_with($path, '/includes/Mail/MailService.php')) {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        if ($source !== false && preg_match($legacyPattern, $source)) {
            $legacyCalls[] = $path;
        }
    }
    email_security_assert($legacyCalls === [], 'Production code still consumes boolean email APIs: ' . implode(', ', $legacyCalls));

    unset($_ENV['APP_URL'], $_ENV['PUBLIC_APP_URL']);
    putenv('APP_URL');
    putenv('PUBLIC_APP_URL');
    $_SERVER['HTTP_HOST'] = 'attacker.example';
    $_SERVER['SCRIPT_NAME'] = '/scholaraims/auth/login.php';
    $_ENV['APP_ENV'] = 'development';
    $developmentUrl = getAbsoluteAppBaseUrl('auth/login.php');
    email_security_assert(
        $developmentUrl === 'http://localhost/scholaraims/auth/login.php',
        'Development absolute URL trusted the request Host header.'
    );
    $_ENV['APP_ENV'] = 'production';
    $missingProductionUrlRejected = false;
    try {
        getAbsoluteAppBaseUrl('auth/login.php');
    } catch (RuntimeException $e) {
        $missingProductionUrlRejected = true;
    }
    email_security_assert($missingProductionUrlRejected, 'Production absolute URL did not require APP_URL.');

    $smtpSettingsView = file_get_contents(__DIR__ . '/../student_management/views/settings/institution_profile/tab_smtp.php');
    email_security_assert($smtpSettingsView !== false, 'SMTP settings view could not be inspected.');
    email_security_assert(
        !str_contains($smtpSettingsView, "htmlspecialchars(\$_ENV['MAIL_PASS']"),
        'SMTP password is still rendered into the browser.'
    );
    email_security_assert(
        str_contains($smtpSettingsView, 'name="smtp_password_replacement"')
        && str_contains($smtpSettingsView, 'autocomplete="new-password"')
        && str_contains($smtpSettingsView, 'value=""'),
        'SMTP password field is not replacement-only or may be browser-autofilled.'
    );
    email_security_assert(
        str_contains($smtpSettingsView, 'id="brevoApiKey"')
        && str_contains($smtpSettingsView, 'id="brevoPublicUrl"')
        && str_contains($smtpSettingsView, 'The API key is sent directly to Brevo and is not stored.'),
        'Installation owner is missing the one-click Brevo delivery-tracking setup.'
    );
    $institutionController = file_get_contents(__DIR__ . '/../student_management/institution_profile.php');
    email_security_assert(
        $institutionController !== false
        && str_contains($institutionController, "=== 'super_admin'")
        && str_contains($institutionController, '!MailConfig::isEnvironmentLocked()'),
        'Installation SMTP controls are not restricted to the unlocked installation owner.'
    );
    $institutionService = file_get_contents(__DIR__ . '/../includes/InstitutionService.php');
    email_security_assert(
        $institutionService !== false
        && str_contains($institutionService, "'X-ScholarAIMS-Webhook-Token'"),
        'Brevo webhook setup is missing the proxy-safe custom authentication header.'
    );
    email_security_assert(
        $institutionService !== false
        && !str_contains($institutionService, "file_put_contents(\$envPath")
        && str_contains($institutionService, 'SecurityHelper::encrypt($password)'),
        'Installation SMTP settings are not using encrypted database storage.'
    );

    $emailCenterService = file_get_contents(__DIR__ . '/../includes/EmailCenterService.php');
    email_security_assert(
        $emailCenterService !== false
        && !str_contains($emailCenterService, 'testSettings(')
        && !str_contains($emailCenterService, 'new SmtpClient('),
        'Email Center still owns a duplicate SMTP diagnostic flow.'
    );
    email_security_assert(
        $institutionService !== false
        && str_contains($institutionService, 'MailService::sendTransportDiagnostic('),
        'Institution Profile SMTP diagnostics do not use the centralized audited mail flow.'
    );
    $emailCenterController = file_get_contents(__DIR__ . '/../student_management/email_center.php');
    $emailCenterSidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
    email_security_assert(
        $emailCenterController !== false
        && $emailCenterSidebar !== false
        && str_contains($emailCenterController, "checkPermission('email_administration')")
        && str_contains($emailCenterSidebar, "checkPermission('email_administration')"),
        'Email Center is not protected by its dedicated permission.'
    );
    email_security_assert(
        str_contains($emailCenterController, 'DatabaseRateLimiter')
        && str_contains($emailCenterController, "'email_center_' . \$action")
        && str_contains($emailCenterController, '$service->dispatchQueue()')
        && !str_contains($emailCenterController, '$service->processQueue('),
        'Email administration endpoints are not throttled or still process queue batches in web requests.'
    );
    $smsService = file_get_contents(__DIR__ . '/../includes/SmsService.php');
    email_security_assert(
        $smsService !== false
        && str_contains($smsService, 'EmailService::sendCustomEmailResult(')
        && str_contains($smsService, "'provider_accepted' => 'Message accepted by the provider; final delivery is not yet confirmed.'")
        && str_contains($smsService, "'delivery_status' => \$deliveryStatus")
        && !str_contains($smsService, "\$emailStatus"),
        'Messaging email fallback still collapses queued acceptance into sent delivery.'
    );
    $queueSource = file_get_contents(__DIR__ . '/../includes/Mail/MailQueue.php');
    email_security_assert(
        $queueSource !== false
        && substr_count($queueSource, 'new SmtpClient(') === 1
        && str_contains($queueSource, "\$smtp['timeout']")
        && str_contains($queueSource, '$mailer->setPersistent(true);')
        && str_contains($queueSource, '$mailer->disconnect(true);'),
        'Queue worker does not reuse and close one authenticated SMTP transport per batch.'
    );

    echo "Email transport security checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    foreach ($previous as $key => $values) {
        putenv($key);
        if ($values['process'] !== null) {
            putenv($key . '=' . $values['process']);
        }
        if ($values['env'] === null) {
            unset($_ENV[$key]);
        } else {
            $_ENV[$key] = $values['env'];
        }
    }
}
