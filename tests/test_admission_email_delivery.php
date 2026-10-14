<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionApplicantIdentity.php';
require_once __DIR__ . '/../includes/email_service.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';
require_once __DIR__ . '/../includes/Mail/MailQueue.php';
require_once __DIR__ . '/../includes/InstitutionService.php';
require_once __DIR__ . '/../includes/StaffPasswordTokenService.php';

function admission_mail_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtolower(bin2hex(random_bytes(5)));
$institutionIds = [];
$userId = 0;
$queueIds = [];
$logIds = [];
$exitCode = 0;
$previousEnv = [];

foreach (['MAIL_CONFIG_LOCKED', 'SMTP_ENABLED', 'SMTP_ENROLLMENT', 'SMTP_ADMISSIONS', 'MAIL_MODE', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USER', 'MAIL_PASS', 'MAIL_FROM'] as $key) {
    $previousEnv[$key] = $_ENV[$key] ?? null;
}

try {
    $_ENV['MAIL_CONFIG_LOCKED'] = 'true';
    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_ENROLLMENT'] = 'true';
    $_ENV['MAIL_MODE'] = 'sync';

    $_ENV['SMTP_ADMISSIONS'] = 'false';
    admission_mail_assert(MailConfig::isEnabled('ENROLLMENT'), 'Online Admissions should remain enabled independently.');
    admission_mail_assert(!MailConfig::isEnabled('ADMISSIONS'), 'Admissions channel ignored its own disabled setting.');
    unset($_ENV['SMTP_ADMISSIONS']);
    $_ENV['SMTP_ENROLLMENT'] = 'false';
    admission_mail_assert(!MailConfig::isEnabled('ADMISSIONS'), 'Legacy Admissions fallback did not follow SMTP_ENROLLMENT.');

    $_ENV['SMTP_ENABLED'] = 'false';
    $_ENV['SMTP_ENROLLMENT'] = 'true';
    $_ENV['SMTP_ADMISSIONS'] = 'true';

    $identity = AdmissionApplicantIdentity::resolve(
        ['full_name' => 'DEV_TEST Applicant', 'contact_email' => 'Applicant@Example.invalid', 'program' => 'Artificial Intelligence'],
        [
            'full_name' => ['field_type' => 'text'],
            'contact_email' => ['field_type' => 'email'],
            'program' => ['field_type' => 'dropdown'],
        ]
    );
    admission_mail_assert($identity['email'] === 'Applicant@Example.invalid', 'Dynamic contact_email was not resolved as the applicant email.');
    admission_mail_assert($identity['program'] === 'Artificial Intelligence', 'Program value was not resolved semantically.');
    $legacyIdentity = AdmissionApplicantIdentity::resolve(['email' => 'legacy@example.invalid'], []);
    admission_mail_assert($legacyIdentity['email'] === 'legacy@example.invalid', 'Legacy email aliases require unavailable form metadata.');
    admission_mail_assert(
        MailQueue::retryDelayMinutes(1) === 2
        && MailQueue::retryDelayMinutes(2) === 4
        && MailQueue::retryDelayMinutes(6) === 60,
        'Queue retry backoff is not exponential or capped.'
    );

    foreach (['Primary', 'Foreign'] as $label) {
        $name = "DEV_TEST Admission Mail {$label} {$suffix}";
        $email = "dev_test_admission_mail_{$label}_{$suffix}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        admission_mail_assert($stmt->execute(), 'Could not create admission-mail test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$institutionId, $foreignInstitutionId] = $institutionIds;

    $templateKey = 'registration_received';
    $subject = 'DEV_TEST {{institution_name}} - {{program_title}} - {{tracking_id}}';
    $intro = 'DEV_TEST receipt for {{name}}';
    $updatedBy = 'DEV_TEST admission mail suite';
    $envPath = __DIR__ . '/../.env';
    $envHash = is_file($envPath) ? hash_file('sha256', $envPath) : null;
    $settingsResult = (new InstitutionService($conn))->updateSmtpSettings($institutionId, [
        'mail_host' => 'DEV_TEST_FORBIDDEN_GLOBAL_CHANGE.invalid',
        'mail_user' => 'DEV_TEST_FORBIDDEN',
        'mail_pass' => 'DEV_TEST_FORBIDDEN',
        'email_templates' => [
            $templateKey => [
                'subject' => $subject,
                'intro' => $intro,
                'note' => '',
                'button_text' => '',
                'button_url' => '',
            ],
        ],
    ], $updatedBy, false);
    admission_mail_assert(!empty($settingsResult['success']), 'Tenant could not save its admission email template.');
    if ($envHash !== null) {
        admission_mail_assert(hash_file('sha256', $envPath) === $envHash, 'Tenant SMTP settings changed the global .env transport.');
    }

    $invalidTemplateResult = (new InstitutionService($conn))->updateSmtpSettings($institutionId, [
        'email_templates' => [
            $templateKey => [
                'subject' => 'DEV_TEST SHOULD ROLL BACK',
                'intro' => $intro,
            ],
            'dev_test_unknown_template' => [
                'subject' => 'DEV_TEST Unknown',
                'intro' => 'DEV_TEST Unknown',
            ],
        ],
    ], $updatedBy, true);
    admission_mail_assert(empty($invalidTemplateResult['success']), 'Invalid template batch was reported as saved.');
    $stmt = $conn->prepare('SELECT subject FROM email_template_overrides WHERE institution_id = ? AND template_key = ?');
    $stmt->bind_param('is', $institutionId, $templateKey);
    $stmt->execute();
    $storedTemplate = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    admission_mail_assert(($storedTemplate['subject'] ?? '') === $subject, 'Invalid template batch was only partially rolled back.');

    $externalUrlResult = (new InstitutionService($conn))->updateSmtpSettings($institutionId, [
        'email_templates' => [
            $templateKey => [
                'subject' => $subject,
                'intro' => $intro,
                'note' => '',
                'button_text' => 'Open',
                'button_url' => 'https://unapproved.example.invalid/action',
            ],
        ],
    ], $updatedBy, true);
    admission_mail_assert(empty($externalUrlResult['success']), 'Unapproved external template button URL was persisted.');

    $smtpTestResult = (new InstitutionService($conn))->sendSmtpTest($institutionId, 'not-an-email', $updatedBy);
    admission_mail_assert(empty($smtpTestResult['success']), 'SMTP test accepted an invalid recipient.');

    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_ENROLLMENT'] = 'true';
    $_ENV['MAIL_MODE'] = 'queue';
    $_ENV['MAIL_HOST'] = 'smtp.example.test';
    $_ENV['MAIL_PORT'] = '25';
    $_ENV['MAIL_USER'] = 'dev-test@example.test';
    $_ENV['MAIL_PASS'] = 'DEV_TEST_secret';
    $_ENV['MAIL_FROM'] = 'dev-test@example.test';
    $securePolicyRecipient = "dev_test_secure_policy_{$suffix}@example.invalid";
    $securePolicyDelivery = EmailService::sendApplicationApproved(
        $institutionId,
        $securePolicyRecipient,
        'DEV_TEST Secure Policy',
        'DEVTESTUSER',
        'https://example.test/setup?token=DEV_TEST',
        '30 minutes'
    );
    admission_mail_assert(
        ($securePolicyDelivery['status'] ?? '') === 'failed'
        && str_contains((string)($securePolicyDelivery['message'] ?? ''), 'recipient'),
        'Legacy secure approval API accepted an unowned rendered-token payload.'
    );
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM email_queue WHERE institution_id = ? AND recipient = ?');
    $stmt->bind_param('is', $institutionId, $securePolicyRecipient);
    $stmt->execute();
    $securePolicyQueueCount = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    admission_mail_assert($securePolicyQueueCount === 0, 'Fresh secure approval was queued for later cancellation.');

    $_ENV['MAIL_MODE'] = 'sync';
    $legacyQueueApiRecipient = "dev_test_legacy_queue_api_{$suffix}@example.invalid";
    $legacyQueueAccepted = EmailService::queueTemplate($institutionId, $legacyQueueApiRecipient, 'custom_notification', [
        'subject' => 'DEV_TEST Legacy Queue API',
        'message_html' => 'DEV_TEST Legacy Queue API',
    ], null, 'high');
    admission_mail_assert(!$legacyQueueAccepted, 'Legacy queue API reported a failed sync delivery as accepted.');
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM email_queue WHERE institution_id = ? AND recipient = ?');
    $stmt->bind_param('is', $institutionId, $legacyQueueApiRecipient);
    $stmt->execute();
    $legacyQueueApiCount = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    admission_mail_assert($legacyQueueApiCount === 0, 'Legacy queue API bypassed sync System Email Mode.');
    $_ENV['SMTP_ENABLED'] = 'false';
    $_ENV['MAIL_MODE'] = 'sync';

    $_SESSION['institution_id'] = $foreignInstitutionId;
    $_SESSION['institution_cache'] = ['institution_name' => 'DEV_TEST Wrong Session Tenant'];
    $recipient = "dev_test_applicant_{$suffix}@example.invalid";
    $delivery = EmailService::sendRegistrationConfirmation(
        $institutionId,
        $recipient,
        'DEV_TEST Applicant',
        'DEV-TRACK-' . $suffix,
        'Artificial Intelligence'
    );
    admission_mail_assert(($delivery['status'] ?? '') === 'skipped' && empty($delivery['accepted']), 'Disabled mail was not reported as skipped.');

    $stmt = $conn->prepare(
        "SELECT id, institution_id, recipient, subject, status
         FROM email_logs
         WHERE institution_id = ? AND recipient = ? AND template_key = 'registration_received'
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->bind_param('is', $institutionId, $recipient);
    $stmt->execute();
    $mailLog = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    admission_mail_assert((int)($mailLog['institution_id'] ?? 0) === $institutionId, 'Registration mail log lost its explicit tenant.');
    admission_mail_assert(($mailLog['status'] ?? '') === 'skipped', 'Registration mail log did not preserve the skipped state.');
    admission_mail_assert(str_contains((string)$mailLog['subject'], 'DEV_TEST Admission Mail Primary'), 'Explicit tenant branding was replaced by session tenant branding.');
    admission_mail_assert(str_contains((string)$mailLog['subject'], 'Artificial Intelligence'), 'Registration receipt rendered the wrong program value.');
    $logIds[] = (int)$mailLog['id'];

    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['MAIL_MODE'] = 'log';
    $simulatedRecipient = "dev_test_sim_{$suffix}@example.invalid";
    $simulatedDelivery = EmailService::sendRegistrationConfirmation(
        $institutionId,
        $simulatedRecipient,
        'DEV_TEST Simulated Applicant',
        'DEV-SIM-' . $suffix,
        'Artificial Intelligence'
    );
    admission_mail_assert(($simulatedDelivery['status'] ?? '') === 'simulated' && empty($simulatedDelivery['accepted']), 'Log-only mail was not reported as simulated and undelivered.');
    $stmt = $conn->prepare("SELECT id, status FROM email_logs WHERE institution_id = ? AND recipient = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('is', $institutionId, $simulatedRecipient);
    $stmt->execute();
    $simulatedLog = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    admission_mail_assert(($simulatedLog['status'] ?? '') === 'simulated', 'Email Center history mislabeled simulated mail as queued.');
    $logIds[] = (int)($simulatedLog['id'] ?? 0);
    $simulatedLogs = (new EmailCenterService($conn, $institutionId))->logs(['status' => 'simulated', 'q' => $simulatedRecipient]);
    admission_mail_assert(count($simulatedLogs['logs'] ?? []) === 1, 'Email Center could not filter simulated delivery records.');
    $_ENV['SMTP_ENABLED'] = 'false';
    $_ENV['MAIL_MODE'] = 'sync';
    unset($_SESSION['institution_id'], $_SESSION['institution_cache']);

    $insertQueue = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, scheduled_at)
         VALUES (UUID(), ?, ?, 'DEV_TEST Queue', ?, '<p>DEV_TEST</p>', 'normal', ?, NOW())"
    );
    $normalTemplate = 'dev_test_admission_mail';
    $pending = 'pending';
    $insertQueue->bind_param('isss', $institutionId, $recipient, $normalTemplate, $pending);
    admission_mail_assert($insertQueue->execute(), 'Could not create claim test row.');
    $claimId = (int)$insertQueue->insert_id;
    $queueIds[] = $claimId;

    $foreignRecipient = "dev_test_foreign_{$suffix}@example.invalid";
    $insertQueue->bind_param('isss', $foreignInstitutionId, $foreignRecipient, $normalTemplate, $pending);
    admission_mail_assert($insertQueue->execute(), 'Could not create foreign queue row.');
    $foreignQueueId = (int)$insertQueue->insert_id;
    $queueIds[] = $foreignQueueId;
    $insertQueue->close();

    $disabledRun = MailQueue::processPending($conn, 10, $institutionId);
    admission_mail_assert(($disabledRun['status'] ?? '') === 'disabled', 'Disabled delivery did not stop the queue worker.');
    $disabledStatus = (string)($conn->query("SELECT status FROM email_queue WHERE id = {$claimId}")->fetch_assoc()['status'] ?? '');
    admission_mail_assert($disabledStatus === 'pending', 'Disabled delivery consumed or changed a pending queue row.');

    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['MAIL_MODE'] = 'log';
    $logOnlyRun = MailQueue::processPending($conn, 10, $institutionId);
    admission_mail_assert(($logOnlyRun['status'] ?? '') === 'simulated', 'Log-only delivery did not stop the queue worker.');
    $logOnlyStatus = (string)($conn->query("SELECT status FROM email_queue WHERE id = {$claimId}")->fetch_assoc()['status'] ?? '');
    admission_mail_assert($logOnlyStatus === 'pending', 'Log-only delivery consumed or changed a pending queue row.');
    $_ENV['SMTP_ENABLED'] = 'false';
    $_ENV['MAIL_MODE'] = 'sync';

    $secondConn = new mysqli($servername, $username, $password, $dbname);
    admission_mail_assert(!$secondConn->connect_error, 'Could not open second worker database connection.');
    $firstClaim = MailQueue::claimPending($conn, 10, $institutionId);
    $secondClaim = MailQueue::claimPending($secondConn, 10, $institutionId);
    admission_mail_assert(count(array_filter($firstClaim, static fn(array $row): bool => (int)$row['id'] === $claimId)) === 1, 'First worker did not claim the eligible row.');
    admission_mail_assert(count(array_filter($secondClaim, static fn(array $row): bool => (int)$row['id'] === $claimId)) === 0, 'Second worker claimed a row already owned by another worker.');
    $foreignStatus = (string)($conn->query("SELECT status FROM email_queue WHERE id = {$foreignQueueId}")->fetch_assoc()['status'] ?? '');
    admission_mail_assert($foreignStatus === 'pending', 'Tenant-scoped worker changed another tenant queue row.');

    $secureRecipient = "dev_test_secure_{$suffix}@example.invalid";
    $secureTemplate = 'admission_confirmed';
    $insertSecure = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, scheduled_at)
         VALUES (UUID(), ?, ?, 'DEV_TEST Secure', ?, '<p>secret-token</p>', 'high', 'pending', NOW())"
    );
    $insertSecure->bind_param('iss', $institutionId, $secureRecipient, $secureTemplate);
    admission_mail_assert($insertSecure->execute(), 'Could not create legacy stale secure queue row.');
    $secureQueueId = (int)$insertSecure->insert_id;
    $queueIds[] = $secureQueueId;
    $insertSecure->close();
    MailQueue::claimPending($conn, 10, $institutionId);
    $secureRow = $conn->query("SELECT status, body_html FROM email_queue WHERE id = {$secureQueueId}")->fetch_assoc() ?: [];
    admission_mail_assert(($secureRow['status'] ?? '') === 'canceled', 'Legacy stored secure-link email was not canceled before delivery.');
    admission_mail_assert(!str_contains((string)($secureRow['body_html'] ?? ''), 'secret-token'), 'Legacy canceled secure-link HTML was not redacted.');

    $staleRecipient = "dev_test_stale_{$suffix}@example.invalid";
    $staleStatus = 'processing';
    $stmt = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, scheduled_at, claim_token, lease_expires_at)
         VALUES (UUID(), ?, ?, 'DEV_TEST Stale', ?, '<p>stale</p>', 'normal', ?, NOW(), 'dev-test-expired-lease', DATE_SUB(NOW(), INTERVAL 1 MINUTE))"
    );
    $stmt->bind_param('isss', $institutionId, $staleRecipient, $normalTemplate, $staleStatus);
    admission_mail_assert($stmt->execute(), 'Could not create stale processing row.');
    $staleId = (int)$stmt->insert_id;
    $queueIds[] = $staleId;
    $stmt->close();
    $staleClaim = MailQueue::claimPending($conn, 10, $institutionId);
    admission_mail_assert(count(array_filter($staleClaim, static fn(array $row): bool => (int)$row['id'] === $staleId)) === 1, 'Expired processing lease was not recovered and reclaimed.');

    $passwordHash = password_hash('DEV_TEST_mail_only', PASSWORD_DEFAULT);
    $usernameValue = 'DEVMAIL' . substr($suffix, 0, 8);
    $studentName = 'DEV_TEST Secure Applicant';
    $stmt = $conn->prepare(
        "INSERT INTO users (institution_id, name, email, username, password, role, is_verified)
         VALUES (?, ?, ?, ?, ?, 'student', 1)"
    );
    $stmt->bind_param('issss', $institutionId, $studentName, $secureRecipient, $usernameValue, $passwordHash);
    admission_mail_assert($stmt->execute(), 'Could not create admission secure-retry account.');
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $failed = 'failed';
    $error = 'DEV_TEST temporary connection timeout';
    $stmt = $conn->prepare(
        "INSERT INTO email_logs
            (message_id, institution_id, recipient, subject, template_key, status, error_message)
         VALUES (UUID(), ?, ?, 'DEV_TEST Admission Confirmed', 'admission_confirmed', ?, ?)"
    );
    $stmt->bind_param('isss', $institutionId, $secureRecipient, $failed, $error);
    admission_mail_assert($stmt->execute(), 'Could not create secure retry log.');
    $failedLogId = (int)$stmt->insert_id;
    $logIds[] = $failedLogId;
    $stmt->close();

    $emailCenter = new EmailCenterService($conn, $institutionId);
    $existingToken = StaffPasswordTokenService::issue($conn, $institutionId, $userId, StaffPasswordTokenService::PURPOSE_SETUP);
    admission_mail_assert($existingToken !== null, 'Could not create the existing secure setup token.');
    $firstRetry = $emailCenter->retryMatchingFailedLog($failedLogId);
    admission_mail_assert(
        ($firstRetry['delivery']['status'] ?? '') === 'skipped',
        'Fresh secure retry did not report disabled delivery accurately: ' . json_encode($firstRetry, JSON_UNESCAPED_SLASHES)
    );
    admission_mail_assert(StaffPasswordTokenService::findValid($conn, $existingToken['token']) !== null, 'Failed secure retry invalidated the existing setup token.');
    $secureIntentKey = 'secure_intent_admission_confirmed';
    $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM email_queue WHERE institution_id = ? AND recipient = ? AND template_key = ?');
    $stmt->bind_param('iss', $institutionId, $secureRecipient, $secureIntentKey);
    $stmt->execute();
    $secureIntentRows = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    admission_mail_assert($secureIntentRows === 0, 'Disabled secure retry persisted a queue row.');

    $secondRetry = $emailCenter->retryMatchingFailedLog($failedLogId);
    admission_mail_assert(($secondRetry['delivery']['status'] ?? '') === 'skipped', 'Second secure retry did not use structured delivery state.');
    $tokens = $conn->query("SELECT id, used_at FROM staff_password_tokens WHERE institution_id = {$institutionId} AND user_id = {$userId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    admission_mail_assert(count($tokens) === 1 && empty($tokens[0]['used_at']), 'Failed secure retries did not discard only their replacement tokens.');
    $secondConn->close();

    echo "Admission email delivery checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    unset($_SESSION['institution_id'], $_SESSION['institution_cache']);
    foreach ($previousEnv as $key => $value) {
        if ($value === null) {
            unset($_ENV[$key]);
        } else {
            $_ENV[$key] = $value;
        }
    }
    if ($userId > 0) {
        $conn->query("DELETE FROM staff_password_tokens WHERE user_id = {$userId}");
        $conn->query("DELETE FROM users WHERE id = {$userId}");
    }
    foreach (array_unique(array_filter($institutionIds)) as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM email_logs WHERE institution_id = ? AND (recipient LIKE ? OR subject LIKE ?)');
        $recipientLike = '%_' . $suffix . '@example.invalid';
        $subjectLike = 'DEV_TEST%';
        $stmt->bind_param('iss', $institutionId, $recipientLike, $subjectLike);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM email_queue WHERE institution_id = ? AND (recipient LIKE ? OR subject LIKE ?)');
        $stmt->bind_param('iss', $institutionId, $recipientLike, $subjectLike);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM email_template_overrides WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND details LIKE ?');
        $detailsLike = '%email template%';
        $stmt->bind_param('is', $institutionId, $detailsLike);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
