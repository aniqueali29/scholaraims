<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/email_service.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';

function assertQueuePolicy(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

class QueuePolicyFakeTransport extends SmtpClient
{
    public int $sendCount = 0;

    public function __construct() {}
    public function setFrom($email, $name = '') {}
    public function setPersistent(bool $persistent): void {}
    public function disconnect(bool $sendQuit = true): void {}
    public function send($to, $subject, $message, $isHtml = true, ?string $messageId = null): array
    {
        $this->sendCount++;
        return [
            'success' => true,
            'status' => 'provider_accepted',
            'response_code' => '250',
            'provider_message_id' => 'DEV_TEST_PROVIDER_' . $this->sendCount,
        ];
    }
}

$institution = $conn->query("SELECT id FROM institutions WHERE approval_status = 'approved' ORDER BY id LIMIT 1")->fetch_assoc();
$institutionId = (int)($institution['id'] ?? 0);
assertQueuePolicy($institutionId > 0, 'An approved institution is required for this test.');

$suffix = bin2hex(random_bytes(6));
$normalRecipient = "e2e_queue_normal_{$suffix}@example.invalid";
$highRecipient = "e2e_queue_high_{$suffix}@example.invalid";
$orphanRecipient = "e2e_queue_orphan_{$suffix}@example.invalid";
$ids = [];
$retentionLogId = 0;
$retentionTokenId = 0;
$transitionLogId = 0;
$transitionAttemptId = 0;
$failureAttemptId = 0;
$retentionAttemptId = 0;
$retentionEventId = 0;
$uncertainAttemptId = 0;
$reconciliationAdminLogId = 0;
$metricQueueIds = [];
$metricLogIds = [];
$clockQueueIds = [];
$policyStudentId = 0;
$policyInvoiceId = 0;
$policyAdmissionId = 0;
$policyUserId = 0;
$policyTokenId = 0;
$policySubmissionId = 0;
$onceMessageId = '';
$originalMode = getenv('MAIL_MODE');
$originalEnabled = getenv('SMTP_ENABLED');
$originalConfigLocked = getenv('MAIL_CONFIG_LOCKED');
$originalTimezone = date_default_timezone_get();

try {
    putenv('MAIL_CONFIG_LOCKED=true');
    putenv('SMTP_ENABLED=true');
    putenv('MAIL_MODE=sync');
    $_ENV['MAIL_CONFIG_LOCKED'] = 'true';
    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['MAIL_MODE'] = 'sync';

    $atomicRecipient = "e2e_atomic_outbox_{$suffix}@example.invalid";
    $conn->begin_transaction();
    $atomicDelivery = MailService::sendTemplateResult($institutionId, $atomicRecipient, 'custom_notification', [
        'subject' => 'E2E atomic outbox ' . $suffix,
        'message_html' => 'E2E atomic outbox rollback proof',
    ], null, 'normal', [
        'transactional_outbox' => true,
        'business_type' => 'snapshot',
        'business_id' => 'e2e-atomic-' . $suffix,
        'recipient_owner_type' => 'external',
        'idempotency_key' => 'e2e-atomic-' . $suffix,
    ]);
    assertQueuePolicy(($atomicDelivery['status'] ?? '') === 'queued', 'Transactional email was not staged in the outbox.');
    $visibilityConn = new mysqli($servername, $username, $password, $dbname);
    assertQueuePolicy(!$visibilityConn->connect_error, 'Could not open outbox visibility connection.');
    $escapedAtomicRecipient = $visibilityConn->real_escape_string($atomicRecipient);
    $visibleBeforeCommit = (int)($visibilityConn->query("SELECT COUNT(*) AS total FROM email_queue WHERE recipient = '{$escapedAtomicRecipient}'")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($visibleBeforeCommit === 0, 'Uncommitted outbox row leaked to another worker connection.');
    $visibilityConn->close();
    $conn->rollback();
    $escapedAtomicRecipient = $conn->real_escape_string($atomicRecipient);
    $visibleAfterRollback = (int)($conn->query("SELECT COUNT(*) AS total FROM email_queue WHERE recipient = '{$escapedAtomicRecipient}'")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($visibleAfterRollback === 0, 'Rolled-back business transaction left an orphaned outbox row.');

    $otpRecipient = "e2e_reset_otp_{$suffix}@example.invalid";
    $otpUsername = 'e2e_reset_' . substr($suffix, 0, 8);
    $otpPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $conn->begin_transaction();
    $otpUser = $conn->prepare(
        "INSERT INTO users (institution_id, name, email, username, password, role, staff_status, blocked)
         VALUES (?, 'E2E Reset OTP', ?, ?, ?, 'staff', 'active', 0)"
    );
    $otpUser->bind_param('isss', $institutionId, $otpRecipient, $otpUsername, $otpPassword);
    assertQueuePolicy($otpUser->execute(), 'Reset-OTP user fixture must be created.');
    $otpUserId = (int)$conn->insert_id;
    $otpUser->close();
    $otpDelivery = MailService::sendPasswordResetOTPResult($otpRecipient, '123456', $institutionId, [
        'transactional_outbox' => true,
        'business_type' => 'user_password_reset',
        'business_id' => (string)$otpUserId,
        'recipient_owner_type' => 'user',
        'recipient_owner_id' => (string)$otpUserId,
    ]);
    assertQueuePolicy(($otpDelivery['status'] ?? '') === 'queued', 'Password-reset OTP bypassed the email queue.');
    $otpMessageId = $conn->real_escape_string((string)($otpDelivery['message_id'] ?? ''));
    $otpRow = $conn->query(
        "SELECT template_key, channel, priority, status, business_type, business_id,
                recipient_owner_type, recipient_owner_id, expires_at,
                TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS expires_in_seconds
         FROM email_queue WHERE institution_id = {$institutionId} AND message_id = '{$otpMessageId}' LIMIT 1"
    )->fetch_assoc() ?: [];
    assertQueuePolicy(($otpRow['template_key'] ?? '') === 'password_reset_otp', 'Queued reset code lost its template identity.');
    assertQueuePolicy(($otpRow['channel'] ?? '') === 'AUTH_SEC' && ($otpRow['priority'] ?? '') === 'high', 'Queued reset code lost its security channel or priority.');
    assertQueuePolicy(($otpRow['business_type'] ?? '') === 'user_password_reset' && (int)($otpRow['business_id'] ?? 0) === $otpUserId, 'Queued reset code lost its business identity.');
    assertQueuePolicy(($otpRow['recipient_owner_type'] ?? '') === 'user' && (int)($otpRow['recipient_owner_id'] ?? 0) === $otpUserId, 'Queued reset code lost recipient ownership.');
    assertQueuePolicy((int)($otpRow['expires_in_seconds'] ?? 0) > 0 && (int)$otpRow['expires_in_seconds'] <= 300, 'Queued reset code does not expire within five minutes.');
    $otpAttempts = (int)($conn->query("SELECT COUNT(*) AS total FROM email_delivery_attempts WHERE message_id = '{$otpMessageId}'")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($otpAttempts === 0, 'Password-reset request attempted SMTP instead of only staging the queue row.');
    $conn->rollback();

    $secureRecipient = "e2e_secure_intent_{$suffix}@example.invalid";
    $secureUsername = 'e2e_secure_' . substr($suffix, 0, 8);
    $securePassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $conn->begin_transaction();
    $secureUser = $conn->prepare(
        "INSERT INTO users (institution_id, name, email, username, password, role, staff_status, blocked)
         VALUES (?, 'E2E Secure Intent', ?, ?, ?, 'staff', 'active', 0)"
    );
    $secureUser->bind_param('isss', $institutionId, $secureRecipient, $secureUsername, $securePassword);
    assertQueuePolicy($secureUser->execute(), 'Secure-intent user fixture must be created.');
    $secureUserId = (int)$conn->insert_id;
    $secureUser->close();
    $secureDelivery = MailService::stageSecureIntentResult($institutionId, $secureRecipient, 'staff_password_reset', $secureUserId);
    assertQueuePolicy(($secureDelivery['status'] ?? '') === 'queued', 'Secure email intent was not staged transactionally.');
    $secureMessageId = $conn->real_escape_string((string)$secureDelivery['message_id']);
    $secureRow = $conn->query("SELECT * FROM email_queue WHERE message_id = '{$secureMessageId}' AND institution_id = {$institutionId}")->fetch_assoc() ?: [];
    assertQueuePolicy(($secureRow['template_key'] ?? '') === 'secure_intent_staff_password_reset', 'Secure intent did not retain its typed policy key.');
    assertQueuePolicy(
        !str_contains((string)($secureRow['body_html'] ?? ''), 'token=')
        && !str_contains((string)($secureRow['body_html'] ?? ''), 'staff_set_password'),
        'Secure intent persisted a token or setup URL before delivery.'
    );
    $secureTokenCount = (int)($conn->query("SELECT COUNT(*) AS total FROM staff_password_tokens WHERE institution_id = {$institutionId} AND user_id = {$secureUserId}")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($secureTokenCount === 0, 'Secure intent generated a password token before delivery.');
    $preparedIntent = MailSecureIntent::prepare($conn, $secureRow);
    assertQueuePolicy(
        str_contains((string)($preparedIntent['body_html'] ?? ''), 'staff_set_password.php?token='),
        'Secure intent did not generate its setup link at delivery time.'
    );
    $preparedTokenCount = (int)($conn->query("SELECT COUNT(*) AS total FROM staff_password_tokens WHERE institution_id = {$institutionId} AND user_id = {$secureUserId} AND used_at IS NULL")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($preparedTokenCount === 1, 'Secure intent did not create exactly one delivery-time token.');
    assertQueuePolicy(
        MailSecureIntent::finalize($conn, $institutionId, $secureUserId, (int)$preparedIntent['token_id'], false),
        'Failed secure delivery could not discard its fresh token.'
    );
    $discardedTokenCount = (int)($conn->query("SELECT COUNT(*) AS total FROM staff_password_tokens WHERE institution_id = {$institutionId} AND user_id = {$secureUserId}")->fetch_assoc()['total'] ?? -1);
    assertQueuePolicy($discardedTokenCount === 0, 'Failed secure delivery left its token usable.');
    $conn->rollback();

    $insert = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, attempts, scheduled_at)
         VALUES (UUID(), ?, ?, ?, 'custom_notification', '<p>E2E queue policy</p>', ?, 'pending', ?, ?)"
    );
    $normalSubject = 'E2E queue normal ' . $suffix;
    $normalPriority = 'normal';
    $attempts = 0;
    $oldTime = date('Y-m-d H:i:s', time() - 120);
    $insert->bind_param('isssis', $institutionId, $normalRecipient, $normalSubject, $normalPriority, $attempts, $oldTime);
    assertQueuePolicy($insert->execute(), 'Normal queue fixture must be created.');
    $normalId = (int)$conn->insert_id;
    $ids[] = $normalId;

    $highSubject = 'E2E queue high ' . $suffix;
    $highPriority = 'high';
    $newTime = date('Y-m-d H:i:s', time() - 60);
    $insert->bind_param('isssis', $institutionId, $highRecipient, $highSubject, $highPriority, $attempts, $newTime);
    assertQueuePolicy($insert->execute(), 'High queue fixture must be created.');
    $highId = (int)$conn->insert_id;
    $ids[] = $highId;
    $insert->close();

    $syncResult = MailQueue::processPending($conn, 10, $institutionId);
    assertQueuePolicy(($syncResult['status'] ?? '') === 'inactive', 'Queue worker must refuse to send outside queue mode.');
    assertQueuePolicy((new EmailCenterService($conn, $institutionId))->processQueue()['success'] === false, 'Email Center must not report a blocked worker run as successful.');

    $onceMessageId = MailLogger::newMessageId();
    $onceRecipient = "e2e_queue_once_{$suffix}@example.invalid";
    $onceResult = MailQueue::enqueueResult($conn, [
        'message_id' => $onceMessageId,
        'institution_id' => $institutionId,
        'recipient' => $onceRecipient,
        'subject' => 'E2E queue exactly once ' . $suffix,
        'template_key' => 'custom_notification',
        'body_html' => '<p>exactly once</p>',
        'channel' => 'GENERAL',
        'business_type' => 'snapshot',
        'business_id' => 'e2e-once-' . $suffix,
        'recipient_owner_type' => 'external',
        'idempotency_key' => 'e2e-once-' . $suffix,
    ]);
    assertQueuePolicy(!empty($onceResult['accepted']), 'Exactly-once queue fixture was not accepted.');
    $escapedOnceMessageId = $conn->real_escape_string($onceMessageId);
    $onceQueueId = (int)($conn->query(
        "SELECT id FROM email_queue WHERE institution_id = {$institutionId} AND message_id = '{$escapedOnceMessageId}' LIMIT 1"
    )->fetch_assoc()['id'] ?? 0);
    assertQueuePolicy($onceQueueId > 0, 'Exactly-once queue fixture identity could not be resolved.');
    $ids[] = $onceQueueId;
    $fakeTransport = new QueuePolicyFakeTransport();
    putenv('MAIL_MODE=queue');
    $_ENV['MAIL_MODE'] = 'queue';
    $firstWorkerRun = MailQueue::processPending($conn, 1, $institutionId, $onceMessageId, false, $fakeTransport);
    $secondWorkerRun = MailQueue::processPending($conn, 1, $institutionId, $onceMessageId, false, $fakeTransport);
    assertQueuePolicy((int)($firstWorkerRun['sent'] ?? 0) === 1, 'Queue worker did not submit the durable message.');
    assertQueuePolicy((int)($secondWorkerRun['processed'] ?? -1) === 0, 'Terminal queue message was claimed a second time.');
    assertQueuePolicy($fakeTransport->sendCount === 1, 'Queue worker submitted one durable message more than once.');
    $onceRow = $conn->query("SELECT status, provider_message_id, tracking_mode, final_confirmation_due_at FROM email_queue WHERE id = {$onceQueueId}")->fetch_assoc() ?: [];
    $expectedAcceptedStatus = MailConfig::deliveryTrackingMode() === 'webhook' ? 'provider_accepted' : 'sent';
    assertQueuePolicy(
        ($onceRow['status'] ?? '') === $expectedAcceptedStatus
        && ($onceRow['provider_message_id'] ?? '') === 'DEV_TEST_PROVIDER_1',
        'Queue worker did not persist the transport-aware accepted state.'
    );
    assertQueuePolicy(
        ($onceRow['tracking_mode'] ?? '') === MailConfig::deliveryTrackingMode(),
        'Queue worker did not snapshot delivery-tracking capability.'
    );
    $duplicateOnceResult = MailQueue::enqueueResult($conn, [
        'message_id' => MailLogger::newMessageId(),
        'institution_id' => $institutionId,
        'recipient' => $onceRecipient,
        'subject' => 'E2E duplicate exactly once ' . $suffix,
        'template_key' => 'custom_notification',
        'body_html' => '<p>must not replace the durable message</p>',
        'channel' => 'GENERAL',
        'business_type' => 'snapshot',
        'business_id' => 'e2e-once-' . $suffix,
        'recipient_owner_type' => 'external',
        'idempotency_key' => 'e2e-once-' . $suffix,
    ]);
    assertQueuePolicy(
        !empty($duplicateOnceResult['duplicate'])
        && ($duplicateOnceResult['message_id'] ?? '') === $onceMessageId
        && ($duplicateOnceResult['status'] ?? '') === $expectedAcceptedStatus,
        'Duplicate immediate request did not reuse the persisted terminal delivery.'
    );
    $conn->query("UPDATE email_queue SET status='provider_accepted', tracking_mode='webhook', final_confirmation_due_at=DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id={$onceQueueId}");
    assertQueuePolicy(MailQueue::claimPending($conn, 1, $institutionId, $onceMessageId) === [], 'Expired provider confirmation was reclaimed for duplicate delivery.');
    $timedOut = $conn->query("SELECT status, last_error FROM email_queue WHERE id={$onceQueueId}")->fetch_assoc() ?: [];
    assertQueuePolicy(
        ($timedOut['status'] ?? '') === 'uncertain'
        && str_contains((string)($timedOut['last_error'] ?? ''), 'tracking deadline'),
        'Tracked provider acceptance did not terminate as uncertain after its deadline.'
    );
    putenv('MAIL_MODE=sync');
    $_ENV['MAIL_MODE'] = 'sync';

    $fixtureOrder = $conn->query(
        "SELECT id, message_id FROM email_queue
         WHERE id IN ({$normalId}, {$highId})
         ORDER BY scheduled_at ASC, FIELD(priority, 'high', 'normal', 'low'), id ASC"
    );
    $firstFixture = $fixtureOrder ? $fixtureOrder->fetch_assoc() : [];
    assertQueuePolicy((int)($firstFixture['id'] ?? 0) === $normalId, 'Oldest due fixture must rank before newer high-priority fixture.');
    $claimed = MailQueue::claimPending($conn, 1, $institutionId, (string)($firstFixture['message_id'] ?? ''));
    assertQueuePolicy((int)($claimed[0]['id'] ?? 0) === $normalId, 'The explicitly selected oldest due mail must be claimable.');

    $conn->query("UPDATE email_queue SET status = 'failed', attempts = 3 WHERE id = {$normalId}");
    $retry = (new EmailCenterService($conn, $institutionId))->retryQueued($normalId);
    assertQueuePolicy(empty($retry['success']), 'Exhausted queue rows must not have attempts reset indefinitely.');
    assertQueuePolicy(MailQueue::isRetryableFailure('451 4.3.0 Temporary provider failure'), 'SMTP 4xx failure must be classified as transient.');
    assertQueuePolicy(!MailQueue::isRetryableFailure('535 5.7.8 Authentication failed'), 'SMTP authentication failure must not be retried.');
    assertQueuePolicy(!MailQueue::isRetryableFailure('Invalid recipient email address.'), 'Invalid recipient must not be retried.');
    assertQueuePolicy(MailQueue::failureState('451 4.3.0 Temporary provider failure', 1) === 'failed', 'Transient failure was not scheduled for bounded retry.');
    assertQueuePolicy(MailQueue::failureState('535 5.7.8 Authentication failed', 1) === 'dead_letter', 'Permanent SMTP failure did not enter dead letter.');
    assertQueuePolicy(MailQueue::failureState('451 4.3.0 Temporary provider failure', 3) === 'dead_letter', 'Exhausted transient failure did not enter dead letter.');

    $workerOwner = bin2hex(random_bytes(32));
    $acquiredWorker = MailQueue::acquireWorker($conn, $workerOwner);
    if ($acquiredWorker) {
        $competingConn = new mysqli($servername, $username, $password, $dbname);
        assertQueuePolicy(!$competingConn->connect_error, 'Could not create competing worker connection.');
        assertQueuePolicy(
            !MailQueue::acquireWorker($competingConn, bin2hex(random_bytes(32))),
            'A second queue worker acquired the singleton lock concurrently.'
        );
        $competingConn->close();
        MailQueue::heartbeatWorker($conn, $workerOwner, 0);
        $workerHealth = MailQueue::workerHealth($conn);
        assertQueuePolicy(
            ($workerHealth['status'] ?? '') === 'running' && (int)($workerHealth['heartbeat_age_seconds'] ?? 999) <= 120,
            'Queue worker heartbeat was not reported as current.'
        );
        MailQueue::releaseWorker($conn, $workerOwner);
        $releasedHealth = MailQueue::workerHealth($conn);
    assertQueuePolicy(($releasedHealth['status'] ?? '') === 'idle', 'Queue worker lock was not released cleanly.');
    $conn->query("UPDATE email_worker_heartbeats SET last_wake_requested_at = NULL WHERE worker_key = 'email_queue'");
    assertQueuePolicy(MailQueue::requestWorkerWake($conn), 'First queue wake request was not accepted.');
    assertQueuePolicy(!MailQueue::requestWorkerWake($conn), 'Burst queue wake request was not debounced.');
    $fair = MailQueue::fairCandidateOrder([
        ['id' => 1, 'institution_id' => 10],
        ['id' => 2, 'institution_id' => 10],
        ['id' => 3, 'institution_id' => 10],
        ['id' => 4, 'institution_id' => 20],
        ['id' => 5, 'institution_id' => 20],
    ], 4);
    assertQueuePolicy(
        array_column($fair, 'id') === [1, 4, 2, 5],
        'Queue candidate ordering does not provide tenant round-robin fairness.'
    );
    } else {
        $workerHealth = MailQueue::workerHealth($conn);
        assertQueuePolicy(
            ($workerHealth['status'] ?? '') === 'running' && (int)($workerHealth['heartbeat_age_seconds'] ?? 999) <= 120,
            'Active scheduler lock lacked a current heartbeat.'
        );
    }
    $overview = (new EmailCenterService($conn, $institutionId))->overview();
    assertQueuePolicy(isset($overview['backlog']['due_count'], $overview['backlog']['oldest_due_age_seconds']), 'Email Center does not expose queue SLO metrics.');

    $baselineLifecycle = $overview['lifecycle'] ?? [];
    $metricMessageId = MailLogger::newMessageId();
    $metricRecipient = "e2e_metric_{$suffix}@example.invalid";
    $metricQueue = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, attempts, scheduled_at)
         VALUES (?, ?, ?, 'E2E metric queue', 'custom_notification', '<p>metric</p>', 'normal', 'pending', 0, NOW())"
    );
    $metricQueue->bind_param('sis', $metricMessageId, $institutionId, $metricRecipient);
    assertQueuePolicy($metricQueue->execute(), 'Canonical metric queue fixture must be created.');
    $metricQueueIds[] = (int)$conn->insert_id;
    $metricQueue->close();

    assertQueuePolicy(MailLogger::log($conn, [
        'message_id' => $metricMessageId,
        'institution_id' => $institutionId,
        'recipient' => $metricRecipient,
        'subject' => 'E2E metric correlated log',
        'template_key' => 'custom_notification',
        'status' => 'sent',
    ]), 'Canonical metric correlated log fixture must be created.');
    $metricLogIds[] = (int)$conn->insert_id;

    $legacyMetricMessageId = MailLogger::newMessageId();
    assertQueuePolicy(MailLogger::log($conn, [
        'message_id' => $legacyMetricMessageId,
        'institution_id' => $institutionId,
        'recipient' => "e2e_metric_legacy_{$suffix}@example.invalid",
        'subject' => 'E2E metric log-only',
        'template_key' => 'custom_notification',
        'status' => 'simulated',
    ]), 'Canonical metric log-only fixture must be created.');
    $metricLogIds[] = (int)$conn->insert_id;

    $metricLifecycle = (new EmailCenterService($conn, $institutionId))->overview()['lifecycle'] ?? [];
    assertQueuePolicy(
        (int)($metricLifecycle['pending'] ?? 0) === (int)($baselineLifecycle['pending'] ?? 0) + 1,
        'Email Center did not count the canonical queue lifecycle row exactly once.'
    );
    assertQueuePolicy(
        (int)($metricLifecycle['sent'] ?? 0) === (int)($baselineLifecycle['sent'] ?? 0),
        'Email Center double-counted a correlated log instead of using the queue lifecycle state.'
    );
    assertQueuePolicy(
        (int)($metricLifecycle['simulated'] ?? 0) === (int)($baselineLifecycle['simulated'] ?? 0) + 1,
        'Email Center omitted an uncorrelated log-only lifecycle row.'
    );

    $clockInsert = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, attempts, scheduled_at)
         VALUES (?, ?, ?, ?, 'custom_notification', '<p>clock</p>', 'normal', 'pending', 0, ?)"
    );
    $dueClockMessageId = MailLogger::newMessageId();
    $dueClockRecipient = "e2e_clock_due_{$suffix}@example.invalid";
    $dueClockSubject = 'E2E database clock due ' . $suffix;
    $dueClockAt = $conn->query("SELECT DATE_SUB(NOW(), INTERVAL 1 SECOND) AS due_at")->fetch_assoc()['due_at'];
    $clockInsert->bind_param('sisss', $dueClockMessageId, $institutionId, $dueClockRecipient, $dueClockSubject, $dueClockAt);
    assertQueuePolicy($clockInsert->execute(), 'Due database-clock fixture must be created.');
    $clockQueueIds[] = (int)$conn->insert_id;

    $futureClockMessageId = MailLogger::newMessageId();
    $futureClockRecipient = "e2e_clock_future_{$suffix}@example.invalid";
    $futureClockSubject = 'E2E database clock future ' . $suffix;
    $futureClockAt = $conn->query("SELECT DATE_ADD(NOW(), INTERVAL 10 MINUTE) AS due_at")->fetch_assoc()['due_at'];
    $clockInsert->bind_param('sisss', $futureClockMessageId, $institutionId, $futureClockRecipient, $futureClockSubject, $futureClockAt);
    assertQueuePolicy($clockInsert->execute(), 'Future database-clock fixture must be created.');
    $clockQueueIds[] = (int)$conn->insert_id;
    $clockInsert->close();

    date_default_timezone_set('Pacific/Kiritimati');
    $dueClockClaim = MailQueue::claimPending($conn, 1, $institutionId, $dueClockMessageId);
    $futureClockClaim = MailQueue::claimPending($conn, 1, $institutionId, $futureClockMessageId);
    date_default_timezone_set($originalTimezone);
    assertQueuePolicy(count($dueClockClaim) === 1, 'A database-due message was affected by the PHP/CLI timezone.');
    assertQueuePolicy($futureClockClaim === [], 'A database-future message was claimed under a different PHP/CLI timezone.');

    $transitionMessageId = MailLogger::newMessageId();
    assertQueuePolicy(MailLogger::log($conn, [
        'message_id' => $transitionMessageId,
        'institution_id' => $institutionId,
        'recipient' => "e2e_audit_transition_{$suffix}@example.invalid",
        'subject' => 'E2E audit transition ' . $suffix,
        'template_key' => 'custom_notification',
        'status' => 'processing',
    ]), 'Processing audit fixture must be recorded.');
    $transitionLogId = (int)$conn->insert_id;
    assertQueuePolicy(MailLogger::log($conn, [
        'message_id' => $transitionMessageId,
        'institution_id' => $institutionId,
        'recipient' => "e2e_audit_transition_{$suffix}@example.invalid",
        'subject' => 'E2E audit transition ' . $suffix,
        'template_key' => 'custom_notification',
        'status' => 'processing',
    ]), 'Repeated audit update failed.');
    $singleAudit = $conn->query(
        "SELECT COUNT(*) AS total FROM email_logs WHERE institution_id = {$institutionId} AND message_id = '" . $conn->real_escape_string($transitionMessageId) . "'"
    )->fetch_assoc();
    assertQueuePolicy((int)($singleAudit['total'] ?? 0) === 1, 'Repeated audit logging created duplicate lifecycle rows.');
    assertQueuePolicy(
        MailLogger::transition($conn, $transitionMessageId, $institutionId, 'sent'),
        'Processing audit record did not transition to sent.'
    );
    $transitionAudit = $conn->query(
        "SELECT COUNT(*) AS total, MAX(status) AS status, MAX(sent_at) AS sent_at
         FROM email_logs WHERE institution_id = {$institutionId} AND message_id = '" . $conn->real_escape_string($transitionMessageId) . "'"
    )->fetch_assoc();
    assertQueuePolicy((int)($transitionAudit['total'] ?? 0) === 1, 'Audit transition created duplicate lifecycle rows.');
    assertQueuePolicy(($transitionAudit['status'] ?? '') === 'sent' && !empty($transitionAudit['sent_at']), 'Terminal audit state was not persisted.');
    $transitionAttemptId = MailLogger::startAttempt($conn, $transitionMessageId, $institutionId, 1);
    assertQueuePolicy($transitionAttemptId > 0, 'Delivery attempt could not be started.');
    assertQueuePolicy(
        MailLogger::finishAttempt($conn, $transitionAttemptId, 'provider_accepted', ['response_code' => '250', 'provider_message_id' => 'provider-e2e']),
        'Delivery attempt could not be finalized.'
    );
    $attempt = $conn->query("SELECT state, response_code, provider_message_id, completed_at FROM email_delivery_attempts WHERE id = {$transitionAttemptId}")->fetch_assoc();
    assertQueuePolicy(($attempt['state'] ?? '') === 'provider_accepted' && ($attempt['response_code'] ?? '') === '250' && !empty($attempt['completed_at']), 'Attempt lifecycle was not persisted.');
    $failureAttemptId = MailLogger::startAttempt($conn, $transitionMessageId, $institutionId, 2);
    assertQueuePolicy($failureAttemptId > 0, 'Failed delivery attempt could not be started.');
    assertQueuePolicy(
        MailLogger::finishAttempt($conn, $failureAttemptId, 'failed', ['response_code' => '550'], 'SMTP recipient rejected.'),
        'Failed delivery attempt could not be finalized.'
    );
    $failedAttempt = $conn->query("SELECT state, response_code, safe_error FROM email_delivery_attempts WHERE id = {$failureAttemptId}")->fetch_assoc();
    assertQueuePolicy(
        ($failedAttempt['state'] ?? '') === 'failed'
        && ($failedAttempt['response_code'] ?? '') === '550'
        && ($failedAttempt['safe_error'] ?? '') === 'SMTP recipient rejected.',
        'Sanitized SMTP failure code and error were not persisted for review.'
    );
    $auditColumns = $conn->query("SHOW COLUMNS FROM email_worker_heartbeats WHERE Field IN ('last_audit_failure_at', 'audit_failures_total')");
    assertQueuePolicy($auditColumns && $auditColumns->num_rows === 2, 'Audit persistence health counters are missing.');

    assertQueuePolicy(!MailQueue::enqueue($conn, [
        'institution_id' => null,
        'recipient' => $orphanRecipient,
        'subject' => 'Tenantless',
        'template_key' => 'custom_notification',
        'body_html' => '<p>no owner</p>',
    ]), 'New tenantless queue rows must be rejected.');
    assertQueuePolicy(!MailQueue::enqueue($conn, [
        'institution_id' => $institutionId,
        'recipient' => $orphanRecipient,
        'subject' => 'Oversized queue payload',
        'template_key' => 'custom_notification',
        'body_html' => str_repeat('x', 1048577),
    ]), 'Oversized payload must be rejected at the queue boundary.');
    assertQueuePolicy(!MailQueue::enqueue($conn, [
        'institution_id' => $institutionId,
        'recipient' => $orphanRecipient,
        'subject' => 'Unsupported business policy',
        'template_key' => 'custom_notification',
        'body_html' => '<p>unsupported policy</p>',
        'business_type' => 'future_unregistered_type',
        'business_id' => '1',
    ]), 'Unregistered business policy entered the durable queue.');

    foreach ([__DIR__ . '/../includes', __DIR__ . '/../auth', __DIR__ . '/../api', __DIR__ . '/../student_management'] as $root) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php'
                || $file->getPathname() === realpath(__DIR__ . '/../includes/Mail/MailQueue.php')) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            preg_match_all("/'business_type'\\s*=>\\s*'([^']+)'/", (string)$source, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[1] ?? [] as [$businessType, $offset]) {
                $prefix = substr((string)$source, max(0, $offset - 500), 500);
                if (strrpos($prefix, 'MessagingQueueService::enqueue(') !== false
                    && strrpos($prefix, 'MessagingQueueService::enqueue(') > strrpos($prefix, 'MailService::')) {
                    continue;
                }
                assertQueuePolicy(MailQueue::supportsBusinessType($businessType), "Production sender uses unregistered email business policy: {$businessType}");
            }
        }
    }

    $cleanupSource = file_get_contents(__DIR__ . '/../tools/execute_test_residue_cleanup.php');
    assertQueuePolicy($cleanupSource !== false, 'Could not inspect the test residue cleanup tool.');
    $attemptCleanupPosition = strpos($cleanupSource, "'table' => 'email_delivery_attempts'");
    $eventCleanupPosition = strpos($cleanupSource, "'table' => 'email_provider_events'");
    $queueCleanupPosition = strpos($cleanupSource, "'table' => 'email_queue'");
    assertQueuePolicy(
        $attemptCleanupPosition !== false
        && $eventCleanupPosition !== false
        && $queueCleanupPosition !== false
        && $attemptCleanupPosition < $queueCleanupPosition
        && $eventCleanupPosition < $queueCleanupPosition,
        'Email residue cleanup can orphan delivery attempts or provider events.'
    );

    $columns = $conn->query("SHOW COLUMNS FROM email_queue LIKE 'institution_id'")->fetch_assoc() ?: [];
    assertQueuePolicy(($columns['Null'] ?? 'YES') === 'NO', 'Queue ownership must be enforced by the database schema.');

    $policyEmail = "e2e_policy_owner_{$suffix}@example.invalid";
    $policyRoll = 'E2E_POLICY_' . $suffix;
    $studentInsert = $conn->prepare(
        "INSERT INTO students (institution_id, roll_no, name, email, status)
         VALUES (?, ?, 'E2E Queue Policy Student', ?, 'active')"
    );
    $studentInsert->bind_param('iss', $institutionId, $policyRoll, $policyEmail);
    assertQueuePolicy($studentInsert->execute(), 'Recipient policy student fixture must be created.');
    $policyStudentId = (int)$conn->insert_id;
    $studentInsert->close();

    $invoiceInsert = $conn->prepare(
        "INSERT INTO fee_invoices
            (institution_id, student_id, title, due_date, total_amount, paid_amount, status)
         VALUES (?, ?, 'E2E Queue Policy Invoice', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 1000, 0, 'unpaid')"
    );
    $invoiceInsert->bind_param('ii', $institutionId, $policyStudentId);
    assertQueuePolicy($invoiceInsert->execute(), 'Business policy invoice fixture must be created.');
    $policyInvoiceId = (int)$conn->insert_id;
    $invoiceInsert->close();

    $policyRow = [
        'institution_id' => $institutionId,
        'recipient' => $policyEmail,
        'recipient_owner_type' => 'student',
        'recipient_owner_id' => $policyStudentId,
        'business_type' => 'fee_invoice',
        'business_id' => (string)$policyInvoiceId,
        'is_expired' => 0,
    ];
    assertQueuePolicy(!empty(MailQueue::validateClaimForDelivery($conn, $policyRow)['valid']), 'Current recipient and invoice state were rejected.');
    $conn->query("UPDATE students SET email = 'changed_{$suffix}@example.invalid' WHERE id = {$policyStudentId} AND institution_id = {$institutionId}");
    assertQueuePolicy(empty(MailQueue::validateClaimForDelivery($conn, $policyRow)['valid']), 'Changed recipient ownership did not cancel queued delivery.');
    $conn->query("UPDATE students SET email = '" . $conn->real_escape_string($policyEmail) . "' WHERE id = {$policyStudentId} AND institution_id = {$institutionId}");
    $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = {$policyInvoiceId} AND institution_id = {$institutionId}");
    assertQueuePolicy(empty(MailQueue::validateClaimForDelivery($conn, $policyRow)['valid']), 'Paid invoice remained eligible for a stale invoice notice.');
    $expiredPolicy = $policyRow;
    $expiredPolicy['is_expired'] = 1;
    assertQueuePolicy(empty(MailQueue::validateClaimForDelivery($conn, $expiredPolicy)['valid']), 'Expired queued message remained eligible for delivery.');

    $sessionId = (int)($conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY is_active DESC, id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $departmentId = (int)($conn->query("SELECT id FROM departments WHERE institution_id = {$institutionId} ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $academicClass = $conn->query("SELECT id, class_name FROM academic_classes WHERE institution_id = {$institutionId} AND is_active = 1 ORDER BY id LIMIT 1")->fetch_assoc();
    $academicClassId = (int)($academicClass['id'] ?? 0);
    $academicClassName = (string)($academicClass['class_name'] ?? '');
    assertQueuePolicy($sessionId > 0 && $departmentId > 0 && $academicClassId > 0, 'Provisional delivery policy requires tenant session, department, and active-class fixtures.');
    $policyAdmissionRoll = 'E2E_PA_' . $suffix;
    $policyImportKey = 'E2E_TEST_EMAIL_POLICY_' . $suffix;
    $admissionInsert = $conn->prepare(
        "INSERT INTO student_admissions
            (institution_id, student_id, roll_number, academic_session_id, department_id,
             academic_class_id, class_name, status, admission_date, seat_reserved_at, seat_reserved_until, legacy_import_key)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'pending_payment', CURDATE(), NOW(), DATE_ADD(NOW(), INTERVAL 1 DAY), ?)"
    );
    $admissionInsert->bind_param('iisiiiss', $institutionId, $policyStudentId, $policyAdmissionRoll, $sessionId, $departmentId, $academicClassId, $academicClassName, $policyImportKey);
    assertQueuePolicy($admissionInsert->execute(), 'Provisional admission policy fixture must be created.');
    $policyAdmissionId = (int)$conn->insert_id;
    $admissionInsert->close();
    $conn->query("UPDATE fee_invoices SET status = 'unpaid', paid_amount = 0, email_sent = 0 WHERE id = {$policyInvoiceId} AND institution_id = {$institutionId}");
    $provisionalRow = [
        'institution_id' => $institutionId,
        'recipient' => $policyEmail,
        'recipient_owner_type' => 'student',
        'recipient_owner_id' => $policyStudentId,
        'business_type' => 'provisional_admission',
        'business_id' => (string)$policyAdmissionId,
        'is_expired' => 0,
    ];
    assertQueuePolicy(!empty(MailQueue::validateClaimForDelivery($conn, $provisionalRow)['valid']), 'Current pending-payment reservation was rejected before delivery.');
    assertQueuePolicy(MailQueue::recordBusinessAccepted($conn, $provisionalRow), 'Provider acceptance did not update provisional invoice state.');
    $invoiceEmailed = (int)($conn->query("SELECT email_sent FROM fee_invoices WHERE id = {$policyInvoiceId}")->fetch_assoc()['email_sent'] ?? 0);
    assertQueuePolicy($invoiceEmailed === 1, 'Accepted provisional reservation email did not mark its invoice emailed.');
    $conn->query("UPDATE student_admissions SET status = 'expired' WHERE id = {$policyAdmissionId} AND institution_id = {$institutionId}");
    assertQueuePolicy(empty(MailQueue::validateClaimForDelivery($conn, $provisionalRow)['valid']), 'Expired provisional reservation remained eligible for delivery.');

    $policyUserEmail = "e2e_policy_user_{$suffix}@example.invalid";
    $policyUsername = 'e2e_policy_' . substr($suffix, 0, 10);
    $policyPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $userInsert = $conn->prepare(
        "INSERT INTO users (institution_id, name, email, username, password, role, staff_status, blocked, is_verified)
         VALUES (?, 'E2E Queue Policy User', ?, ?, ?, 'staff', 'active', 0, 1)"
    );
    $userInsert->bind_param('isss', $institutionId, $policyUserEmail, $policyUsername, $policyPassword);
    assertQueuePolicy($userInsert->execute(), 'Account-notification policy user fixture must be created.');
    $policyUserId = (int)$conn->insert_id;
    $userInsert->close();
    $accountRow = [
        'institution_id' => $institutionId,
        'recipient' => $policyUserEmail,
        'recipient_owner_type' => 'user',
        'recipient_owner_id' => $policyUserId,
        'business_id' => (string)$policyUserId,
        'is_expired' => 0,
    ];
    foreach (['user_password_reset', 'staff_password_change', 'email_verification'] as $businessType) {
        $accountRow['business_type'] = $businessType;
        assertQueuePolicy(!empty(MailQueue::validateClaimForDelivery($conn, $accountRow)['valid']), "{$businessType} policy rejected its current tenant-owned account.");
    }

    $tokenHash = hash('sha256', 'E2E_TEST_POLICY_TOKEN_' . $suffix);
    $tokenInsert = $conn->prepare(
        "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at, used_at)
         VALUES (?, ?, ?, 'reset', DATE_ADD(NOW(), INTERVAL 1 DAY), NOW())"
    );
    $tokenInsert->bind_param('iis', $institutionId, $policyUserId, $tokenHash);
    assertQueuePolicy($tokenInsert->execute(), 'Consumed password-token policy fixture must be created.');
    $policyTokenId = (int)$conn->insert_id;
    $tokenInsert->close();
    $tokenRow = $accountRow;
    $tokenRow['business_type'] = 'staff_password_token';
    $tokenRow['business_id'] = (string)$policyTokenId;
    assertQueuePolicy(!empty(MailQueue::validateClaimForDelivery($conn, $tokenRow)['valid']), 'Consumed password-token notice was rejected.');

    $registrationReference = 'E2E-' . strtoupper(substr($suffix, 0, 12));
    $submissionInsert = $conn->prepare(
        "INSERT INTO reg_submissions (session_id, reference_id, status) VALUES (?, ?, 'pending')"
    );
    $submissionInsert->bind_param('is', $sessionId, $registrationReference);
    assertQueuePolicy($submissionInsert->execute(), 'Registration-submission policy fixture must be created.');
    $policySubmissionId = (int)$conn->insert_id;
    $submissionInsert->close();
    $submissionData = $conn->prepare(
        "INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, 'email', ?)"
    );
    $submissionData->bind_param('is', $policySubmissionId, $orphanRecipient);
    assertQueuePolicy($submissionData->execute(), 'Registration recipient policy fixture must be created.');
    $submissionData->close();
    $registrationRow = [
        'institution_id' => $institutionId,
        'recipient' => $orphanRecipient,
        'recipient_owner_type' => 'external',
        'recipient_owner_id' => 0,
        'business_type' => 'registration_submission',
        'business_id' => (string)$policySubmissionId,
        'is_expired' => 0,
    ];
    assertQueuePolicy(!empty(MailQueue::validateClaimForDelivery($conn, $registrationRow)['valid']), 'Current registration confirmation was rejected.');
    $conn->query("UPDATE reg_submissions SET status = 'withdrawn' WHERE id = {$policySubmissionId}");
    assertQueuePolicy(empty(MailQueue::validateClaimForDelivery($conn, $registrationRow)['valid']), 'Withdrawn registration remained eligible for confirmation delivery.');

    $oldClaim = bin2hex(random_bytes(32));
    $conn->query("UPDATE email_queue SET status = 'processing', claim_token = '{$oldClaim}', lease_expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = {$highId}");

    $uncertainClaim = bin2hex(random_bytes(32));
    $uncertainRecipient = "e2e_queue_uncertain_{$suffix}@example.invalid";
    $uncertainSubject = 'E2E queue uncertain ' . $suffix;
    $uncertainInsert = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority,
             business_type, business_id, recipient_owner_type,
             status, attempts, claim_token, lease_expires_at, delivery_started_at, scheduled_at)
         VALUES (UUID(), ?, ?, ?, 'custom_notification', '<p>uncertain body</p>', 'normal',
                 'snapshot', 'uncertain-reconciliation', 'external',
                 'processing', 1, ?, DATE_SUB(NOW(), INTERVAL 1 MINUTE),
                 DATE_SUB(NOW(), INTERVAL 2 MINUTE), DATE_SUB(NOW(), INTERVAL 3 MINUTE))"
    );
    $uncertainInsert->bind_param('isss', $institutionId, $uncertainRecipient, $uncertainSubject, $uncertainClaim);
    assertQueuePolicy($uncertainInsert->execute(), 'Uncertain-delivery fixture must be created.');
    $uncertainId = (int)$conn->insert_id;
    $ids[] = $uncertainId;
    $uncertainInsert->close();
    $uncertainIdentity = $conn->query("SELECT message_id FROM email_queue WHERE id = {$uncertainId}")->fetch_assoc();
    $uncertainMessageId = (string)($uncertainIdentity['message_id'] ?? '');
    assertQueuePolicy($uncertainMessageId !== '', 'Uncertain-delivery identity was not created.');
    $uncertainAttemptId = MailLogger::startAttempt($conn, $uncertainMessageId, $institutionId, 1);
    assertQueuePolicy($uncertainAttemptId > 0, 'Uncertain delivery attempt was not recorded.');
    assertQueuePolicy(MailLogger::log($conn, [
        'message_id' => $uncertainMessageId,
        'institution_id' => $institutionId,
        'recipient' => $uncertainRecipient,
        'subject' => $uncertainSubject,
        'template_key' => 'custom_notification',
        'status' => 'processing',
    ]), 'Uncertain delivery audit row was not recorded.');
    $escapedUncertainMessageId = $conn->real_escape_string($uncertainMessageId);
    $uncertainLogId = (int)($conn->query("SELECT id FROM email_logs WHERE message_id = '{$escapedUncertainMessageId}' ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $metricLogIds[] = $uncertainLogId;

    $reclaimed = MailQueue::claimPending($conn, 10, $institutionId);
    $reclaimedRow = array_values(array_filter($reclaimed, static fn(array $row): bool => (int)$row['id'] === $highId))[0] ?? [];
    assertQueuePolicy($reclaimedRow !== [] && ($reclaimedRow['claim_token'] ?? '') !== $oldClaim, 'Expired lease must be reclaimed with a new claim token.');
    $uncertainRow = $conn->query("SELECT status, body_html FROM email_queue WHERE id = {$uncertainId}")->fetch_assoc();
    assertQueuePolicy(($uncertainRow['status'] ?? '') === 'uncertain', 'Abandoned in-flight delivery was made retryable instead of uncertain.');
    assertQueuePolicy(($uncertainRow['body_html'] ?? '') === '[redacted uncertain delivery]', 'Uncertain delivery body was not redacted.');
    $uncertainAttempt = $conn->query("SELECT state, completed_at FROM email_delivery_attempts WHERE id = {$uncertainAttemptId}")->fetch_assoc();
    assertQueuePolicy(
        ($uncertainAttempt['state'] ?? '') === 'uncertain' && !empty($uncertainAttempt['completed_at']),
        'Lease recovery left its delivery attempt permanently processing.'
    );
    assertQueuePolicy(
        !array_filter($reclaimed, static fn(array $row): bool => (int)$row['id'] === $uncertainId),
        'Uncertain delivery was reclaimed and could be duplicated.'
    );
    $operatorRow = $conn->query(
        "SELECT email FROM users
         WHERE institution_id = {$institutionId} AND role IN ('super_admin', 'admin')
           AND email IS NOT NULL AND email <> ''
         ORDER BY id LIMIT 1"
    )->fetch_assoc();
    $operatorEmail = (string)($operatorRow['email'] ?? '');
    assertQueuePolicy((bool)filter_var($operatorEmail, FILTER_VALIDATE_EMAIL), 'Uncertain-delivery reconciliation requires a real tenant administrator fixture.');
    $wrongTenantReconciliation = MailQueue::reconcileUncertain(
        $conn,
        $institutionId + 999,
        $uncertainMessageId,
        'delivered',
        'provider-manual-e2e',
        'DEV_TEST verified Brevo delivery event reference 1001',
        $operatorEmail
    );
    assertQueuePolicy(empty($wrongTenantReconciliation['success']), 'Another tenant reconciled an uncertain message.');
    $reconciled = MailQueue::reconcileUncertain(
        $conn,
        $institutionId,
        $uncertainMessageId,
        'delivered',
        'provider-manual-e2e',
        'DEV_TEST verified Brevo delivery event reference 1001',
        $operatorEmail
    );
    assertQueuePolicy(!empty($reconciled['success']), 'Verified uncertain delivery could not be reconciled: ' . ($reconciled['message'] ?? 'unknown error'));
    $reconciledQueue = $conn->query("SELECT status, body_html, provider_message_id, delivered_at FROM email_queue WHERE id = {$uncertainId}")->fetch_assoc();
    assertQueuePolicy(
        ($reconciledQueue['status'] ?? '') === 'delivered'
        && ($reconciledQueue['body_html'] ?? '') === '[redacted uncertain delivery]'
        && ($reconciledQueue['provider_message_id'] ?? '') === 'provider-manual-e2e'
        && !empty($reconciledQueue['delivered_at']),
        'Reconciliation did not preserve redaction and apply verified delivery state.'
    );
    $reconciledAttempt = $conn->query("SELECT state, completed_at FROM email_delivery_attempts WHERE id = {$uncertainAttemptId}")->fetch_assoc();
    assertQueuePolicy(($reconciledAttempt['state'] ?? '') === 'delivered' && !empty($reconciledAttempt['completed_at']), 'Reconciliation did not close the delivery attempt.');
    $reconciliationAdminLogId = (int)($conn->query("SELECT id FROM admin_logs WHERE institution_id = {$institutionId} AND details LIKE '%{$escapedUncertainMessageId}%' ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    assertQueuePolicy($reconciliationAdminLogId > 0, 'Reconciliation did not create an administrative audit record.');
    $stale = $conn->prepare("UPDATE email_queue SET status = 'sent' WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?");
    $stale->bind_param('iis', $highId, $institutionId, $oldClaim);
    $stale->execute();
    assertQueuePolicy($stale->affected_rows === 0, 'A stale worker token must not complete a reclaimed message.');
    $stale->close();

    $retainedRecipient = "e2e_retention_{$suffix}@example.invalid";
    $retainedSubject = 'E2E retention ' . $suffix;
    $retentionQueue = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, attempts, scheduled_at, created_at, updated_at)
         VALUES (UUID(), ?, ?, ?, 'custom_notification', '<p>sensitive canceled body</p>', 'normal', 'canceled', 0, NOW(), NOW(), NOW())"
    );
    $retentionQueue->bind_param('iss', $institutionId, $retainedRecipient, $retainedSubject);
    assertQueuePolicy($retentionQueue->execute(), 'Canceled retention fixture must be created.');
    $canceledRetentionId = (int)$conn->insert_id;
    $ids[] = $canceledRetentionId;

    $retentionQueue = $conn->prepare(
        "INSERT INTO email_queue
            (message_id, institution_id, recipient, subject, template_key, body_html, priority, status, attempts, scheduled_at, sent_at, created_at, updated_at)
         VALUES (UUID(), ?, ?, ?, 'custom_notification', '<p>expired terminal body</p>', 'normal', 'sent', 1,
                 DATE_SUB(NOW(), INTERVAL 100 DAY), DATE_SUB(NOW(), INTERVAL 100 DAY),
                 DATE_SUB(NOW(), INTERVAL 100 DAY), DATE_SUB(NOW(), INTERVAL 100 DAY))"
    );
    $retentionQueue->bind_param('iss', $institutionId, $retainedRecipient, $retainedSubject);
    assertQueuePolicy($retentionQueue->execute(), 'Expired terminal queue fixture must be created.');
    $expiredQueueId = (int)$conn->insert_id;
    $ids[] = $expiredQueueId;
    $retentionQueue->close();

    $retentionLog = $conn->prepare(
        "INSERT INTO email_logs
            (message_id, institution_id, recipient, subject, template_key, status, sent_at, created_at)
         VALUES (UUID(), ?, ?, ?, 'custom_notification', 'sent',
                 DATE_SUB(NOW(), INTERVAL 366 DAY), DATE_SUB(NOW(), INTERVAL 366 DAY))"
    );
    $retentionLog->bind_param('iss', $institutionId, $retainedRecipient, $retainedSubject);
    assertQueuePolicy($retentionLog->execute(), 'Expired email log fixture must be created.');
    $retentionLogId = (int)$conn->insert_id;
    $retentionLog->close();

    $user = $conn->query("SELECT id FROM users WHERE institution_id = {$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    assertQueuePolicy((int)($user['id'] ?? 0) > 0, 'A tenant-owned user is required for the token retention check.');
    $retentionUserId = (int)$user['id'];
    $tokenHash = hash('sha256', 'E2E_TEST_RETENTION_' . $suffix);
    $retentionToken = $conn->prepare(
        "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at)
         VALUES (?, ?, ?, 'reset', DATE_SUB(NOW(), INTERVAL 1 DAY))"
    );
    $retentionToken->bind_param('iis', $institutionId, $retentionUserId, $tokenHash);
    assertQueuePolicy($retentionToken->execute(), 'Expired password token fixture must be created.');
    $retentionTokenId = (int)$conn->insert_id;
    $retentionToken->close();

    $oldAttemptMessageId = MailLogger::newMessageId();
    $oldAttempt = $conn->prepare(
        "INSERT INTO email_delivery_attempts
            (message_id, institution_id, attempt_no, state, started_at, completed_at)
         VALUES (?, ?, 1, 'failed', DATE_SUB(NOW(), INTERVAL 366 DAY), DATE_SUB(NOW(), INTERVAL 366 DAY))"
    );
    $oldAttempt->bind_param('si', $oldAttemptMessageId, $institutionId);
    assertQueuePolicy($oldAttempt->execute(), 'Expired attempt fixture must be created.');
    $retentionAttemptId = (int)$conn->insert_id;
    $oldAttempt->close();

    $oldEventId = 'E2E_RETENTION_' . $suffix;
    $oldEvent = $conn->prepare(
        "INSERT INTO email_provider_events
            (provider, provider_event_id, message_id, institution_id, event_type, recipient, payload_hash, occurred_at)
         VALUES ('brevo', ?, ?, ?, 'delivered', ?, ?, DATE_SUB(NOW(), INTERVAL 366 DAY))"
    );
    $oldEventHash = hash('sha256', $oldEventId);
    $oldEvent->bind_param('ssiss', $oldEventId, $oldAttemptMessageId, $institutionId, $retainedRecipient, $oldEventHash);
    assertQueuePolicy($oldEvent->execute(), 'Expired provider-event fixture must be created.');
    $retentionEventId = (int)$conn->insert_id;
    $oldEvent->close();

    $retention = MailQueue::applyRetention($conn);
    assertQueuePolicy((int)$retention['bodies_redacted'] >= 1, 'Retention must redact terminal sensitive bodies.');
    assertQueuePolicy((int)$retention['queue_deleted'] >= 1, 'Retention must delete expired terminal queue rows.');
    assertQueuePolicy((int)$retention['logs_deleted'] >= 1, 'Retention must delete expired email logs.');
    assertQueuePolicy((int)$retention['attempts_deleted'] >= 1, 'Retention must delete expired delivery attempts.');
    assertQueuePolicy((int)$retention['events_deleted'] >= 1, 'Retention must delete expired provider events.');
    assertQueuePolicy((int)$retention['tokens_deleted'] >= 1, 'Retention must delete expired secure-link tokens.');

    $redacted = $conn->query("SELECT body_html FROM email_queue WHERE id = {$canceledRetentionId}")->fetch_assoc();
    assertQueuePolicy(($redacted['body_html'] ?? '') === '[redacted by retention policy]', 'Canceled queue body was not redacted.');
    assertQueuePolicy($conn->query("SELECT id FROM email_queue WHERE id = {$expiredQueueId}")->num_rows === 0, 'Expired terminal queue row was retained.');
    assertQueuePolicy($conn->query("SELECT id FROM email_logs WHERE id = {$retentionLogId}")->num_rows === 0, 'Expired email log was retained.');
    assertQueuePolicy($conn->query("SELECT id FROM staff_password_tokens WHERE id = {$retentionTokenId}")->num_rows === 0, 'Expired password token was retained.');
    $retentionHealth = MailQueue::workerHealth($conn);
    assertQueuePolicy(!empty($retentionHealth['last_retention_at']), 'Retention execution was not recorded in worker health.');

    $queueSource = file_get_contents(__DIR__ . '/../includes/Mail/MailQueue.php');
    assertQueuePolicy(
        $queueSource !== false
        && str_contains($queueSource, '$committed = false;')
        && str_contains($queueSource, "Provider accepted message but queue completion could not be recorded."),
        'Provider acceptance must fail closed when the terminal queue update is not proven.'
    );

    $mailServiceSource = file_get_contents(__DIR__ . '/../includes/Mail/MailService.php');
    $schedulerSource = file_get_contents(__DIR__ . '/../tools/install_email_queue_scheduler.ps1');
    $packagerSource = file_get_contents(__DIR__ . '/../tools/build_release_package.php');
    assertQueuePolicy(
        $mailServiceSource !== false
        && str_contains($mailServiceSource, '&& MailConfig::mode() === \'sync\'')
        && str_contains($mailServiceSource, '? self::dispatchStagedResult($institutionId, $delivery)')
        && str_contains($mailServiceSource, "['queued', 'provider_accepted', 'sent', 'delivered']"),
        'Synchronous idempotent email must use the durable outbox and report its canonical terminal state.'
    );
    assertQueuePolicy(
        $mailServiceSource !== false
        && str_contains($mailServiceSource, 'Staged email dispatch failed after business commit for message ')
        && str_contains($mailServiceSource, 'durable queue state retained.'),
        'A post-commit dispatch exception must preserve the accepted durable outbox result.'
    );
    assertQueuePolicy(
        $mailServiceSource !== false
        && str_contains($mailServiceSource, 'schtasks /Run /TN "ScholarAIMS Email Queue Worker"')
        && !str_contains($mailServiceSource, 'start /B ""'),
        'Windows queue wake-up must use the durable scheduled task instead of a competing background daemon.'
    );
    assertQueuePolicy(
        $schedulerSource !== false && str_contains($schedulerSource, "'php-win.exe'"),
        'Windows scheduler must prefer the console-free PHP executable when it is available.'
    );
    assertQueuePolicy(
        $packagerSource !== false && str_contains($packagerSource, 'reconcile_uncertain_email\\.php$'),
        'Production packages must include the protected uncertain-email reconciliation tool.'
    );

    echo "Email queue policy checks passed.\n";
} finally {
    if ($onceMessageId !== '') {
        $escapedOnceMessageId = $conn->real_escape_string($onceMessageId);
        $conn->query("DELETE FROM email_delivery_attempts WHERE institution_id = {$institutionId} AND message_id = '{$escapedOnceMessageId}'");
        $conn->query("DELETE FROM email_provider_events WHERE institution_id = {$institutionId} AND message_id = '{$escapedOnceMessageId}'");
        $conn->query("DELETE FROM email_logs WHERE institution_id = {$institutionId} AND message_id = '{$escapedOnceMessageId}'");
    }
    $queueCleanupIds = array_values(array_unique(array_merge($ids, $metricQueueIds, $clockQueueIds)));
    if ($queueCleanupIds) {
        $queueIdList = implode(',', array_map('intval', $queueCleanupIds));
        $messageIds = [];
        $messageRows = $conn->query("SELECT message_id FROM email_queue WHERE id IN ({$queueIdList})");
        while ($messageRows && ($messageRow = $messageRows->fetch_assoc())) {
            $messageIds[] = "'" . $conn->real_escape_string((string)$messageRow['message_id']) . "'";
        }
        if ($messageIds) {
            $messageIdList = implode(',', $messageIds);
            $conn->query("DELETE FROM email_delivery_attempts WHERE institution_id = {$institutionId} AND message_id IN ({$messageIdList})");
            $conn->query("DELETE FROM email_provider_events WHERE institution_id = {$institutionId} AND message_id IN ({$messageIdList})");
            $conn->query("DELETE FROM email_logs WHERE institution_id = {$institutionId} AND message_id IN ({$messageIdList})");
        }
    }
    if ($ids) {
        $conn->query('DELETE FROM email_queue WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
    }
    if ($metricQueueIds) {
        $conn->query('DELETE FROM email_queue WHERE id IN (' . implode(',', array_map('intval', $metricQueueIds)) . ')');
    }
    if ($metricLogIds) {
        $conn->query('DELETE FROM email_logs WHERE id IN (' . implode(',', array_map('intval', $metricLogIds)) . ')');
    }
    if ($clockQueueIds) {
        $conn->query('DELETE FROM email_queue WHERE id IN (' . implode(',', array_map('intval', $clockQueueIds)) . ')');
    }
    if ($retentionLogId > 0) {
        $conn->query('DELETE FROM email_logs WHERE id = ' . $retentionLogId);
    }
    if ($retentionTokenId > 0) {
        $conn->query('DELETE FROM staff_password_tokens WHERE id = ' . $retentionTokenId);
    }
    if ($transitionLogId > 0) {
        $conn->query('DELETE FROM email_logs WHERE id = ' . $transitionLogId);
    }
    if ($transitionAttemptId > 0) {
        $conn->query('DELETE FROM email_delivery_attempts WHERE id = ' . $transitionAttemptId);
    }
    if ($failureAttemptId > 0) {
        $conn->query('DELETE FROM email_delivery_attempts WHERE id = ' . $failureAttemptId);
    }
    if ($retentionAttemptId > 0) {
        $conn->query('DELETE FROM email_delivery_attempts WHERE id = ' . $retentionAttemptId);
    }
    if ($retentionEventId > 0) {
        $conn->query('DELETE FROM email_provider_events WHERE id = ' . $retentionEventId);
    }
    if ($uncertainAttemptId > 0) {
        $conn->query('DELETE FROM email_delivery_attempts WHERE id = ' . $uncertainAttemptId);
    }
    if ($reconciliationAdminLogId > 0) {
        $conn->query('DELETE FROM admin_logs WHERE id = ' . $reconciliationAdminLogId);
    }
    if ($policyInvoiceId > 0) {
        $conn->query('DELETE FROM fee_invoices WHERE id = ' . $policyInvoiceId);
    }
    if ($policyAdmissionId > 0) {
        $conn->query('DELETE FROM student_admissions WHERE id = ' . $policyAdmissionId);
    }
    if ($policySubmissionId > 0) {
        $conn->query('DELETE FROM reg_submission_data WHERE submission_id = ' . $policySubmissionId);
        $conn->query('DELETE FROM reg_submissions WHERE id = ' . $policySubmissionId);
    }
    if ($policyTokenId > 0) {
        $conn->query('DELETE FROM staff_password_tokens WHERE id = ' . $policyTokenId);
    }
    if ($policyUserId > 0) {
        $conn->query('DELETE FROM users WHERE id = ' . $policyUserId);
    }
    if ($policyStudentId > 0) {
        $conn->query('DELETE FROM students WHERE id = ' . $policyStudentId);
    }
    foreach ([['SMTP_ENABLED', $originalEnabled], ['MAIL_MODE', $originalMode], ['MAIL_CONFIG_LOCKED', $originalConfigLocked]] as [$key, $value]) {
        if ($value === false) {
            putenv($key);
            unset($_ENV[$key]);
        } else {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
    date_default_timezone_set($originalTimezone);
}
