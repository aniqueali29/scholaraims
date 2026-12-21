<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';
require_once __DIR__ . '/../includes/SmsService.php';

function messaging_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$queueIds = [];
$smsQueueIds = [];
$smsPhones = [];
$userIds = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Messaging ' . $label . ' ' . $suffix;
        $email = 'e2e-messaging-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        messaging_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($institutionIds as $institutionId) {
        $settings = $conn->prepare("INSERT INTO global_attendance_settings
            (institution_id, scanner_class_name, enable_scanning, checkin_start, checkin_end, checkout_start, checkout_end,
             enable_sms, messaging_mode, auto_send_sms, sms_require_consent, sms_daily_segment_limit)
            VALUES (?, 'E2E_TEST_class', 1, '07:00:00', '10:00:00', '13:00:00', '18:00:00', 1, 'sms', 1, 0, 100)");
        $settings->bind_param('i', $institutionId);
        messaging_assert($settings->execute(), 'Could not create test messaging settings.');
        $settings->close();

        $staffName = 'E2E_TEST Staff ' . $institutionId;
        $staffEmail = 'e2e-staff-' . $institutionId . '-' . strtolower($suffix) . '@example.invalid';
        $staffUser = 'e2e_staff_' . $institutionId . '_' . strtolower($suffix);
        $staffPhone = '+9239988' . str_pad((string)$institutionId, 5, '0', STR_PAD_LEFT);
        $password = password_hash('E2E_TEST_password', PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, phone, is_verified) VALUES (?, ?, ?, ?, ?, 'staff', ?, 1)");
        $stmt->bind_param('isssss', $institutionId, $staffName, $staffEmail, $staffUser, $password, $staffPhone);
        messaging_assert($stmt->execute(), 'Could not create test staff recipient.');
        $userIds[] = (int)$stmt->insert_id;
        $staffEmails[] = $staffEmail;
        $stmt->close();

        $recipient = 'E2E_TEST_queue_' . $institutionId . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO email_queue (message_id, institution_id, recipient, subject, template_key, body_html, status, last_error, scheduled_at) VALUES (UUID(), ?, ?, 'E2E Queue', 'e2e_test', '<p>Test</p>', 'failed', 'Temporary connection timeout', NOW())");
        $stmt->bind_param('is', $institutionId, $recipient);
        messaging_assert($stmt->execute(), 'Could not create test email queue item.');
        $queueIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $sharedPhone = '+9239988' . str_pad((string)$institutionIds[0], 5, '0', STR_PAD_LEFT);
    $sharedName = 'E2E_TEST Staff Shared ' . $institutionIds[0];
    $sharedEmail = 'e2e-staff-shared-' . strtolower($suffix) . '@example.invalid';
    $sharedUser = 'e2e_staff_shared_' . strtolower($suffix);
    $sharedPassword = password_hash('E2E_TEST_password', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, phone, is_verified) VALUES (?, ?, ?, ?, ?, 'staff', ?, 1)");
    $stmt->bind_param('isssss', $institutionIds[0], $sharedName, $sharedEmail, $sharedUser, $sharedPassword, $sharedPhone);
    messaging_assert($stmt->execute(), 'Could not create shared-phone test staff recipient.');
    $stmt->close();

    $sharedReport = SmsService::getSmsReportData($conn, $institutionIds[0], null, $sharedPhone, '', 1, 20);
    messaging_assert(($sharedReport['person_name'] ?? '') === 'Shared phone number', 'Shared phone report guessed a recipient identity.');

    $service = new EmailCenterService($conn, $institutionIds[0]);
    $foreignRetry = $service->retryQueued($queueIds[1]);
    messaging_assert(($foreignRetry['success'] ?? true) === false, 'Foreign email queue item was retried.');

    $localRetry = $service->retryQueued($queueIds[0]);
    messaging_assert(($localRetry['success'] ?? false) === true, 'Local failed email was not retried.');
    $localCancel = $service->cancelQueued($queueIds[0]);
    messaging_assert(($localCancel['success'] ?? false) === true, 'Local pending email was not canceled.');

    foreach ($institutionIds as $index => $institutionId) {
        $smsPhones[$index] = '+9239912' . str_pad((string)$institutionId, 6, '0', STR_PAD_LEFT);
        foreach (['cancel', 'retry'] as $operation) {
            $queued = MessagingQueueService::enqueue(
                $conn,
                $institutionId,
                null,
                $smsPhones[$index],
                "E2E tenant {$index} {$operation}",
                'sms',
                'custom',
                ['idempotency_key' => $suffix . '|' . $operation]
            );
            messaging_assert(!empty($queued['queued']), "Could not create tenant {$index} SMS queue item.");
            $uuid = $conn->real_escape_string((string)$queued['message_uuid']);
            $smsQueueIds[$index][$operation] = (int)$conn->query("SELECT id FROM sms_queue WHERE message_uuid='{$uuid}'")->fetch_assoc()['id'];
        }
    }

    $foreignCancel = SmsService::cancelPendingMessages($conn, $institutionIds[0], $smsQueueIds[1]['cancel']);
    messaging_assert(($foreignCancel['canceled'] ?? -1) === 0, 'Foreign SMS queue item was canceled.');
    $localSmsCancel = SmsService::cancelPendingMessages($conn, $institutionIds[0], $smsQueueIds[0]['cancel']);
    messaging_assert(($localSmsCancel['canceled'] ?? 0) === 1, 'Local SMS queue item was not canceled.');

    foreach ($smsQueueIds as $rows) {
        $id = (int)$rows['retry'];
        $conn->query("UPDATE sms_queue SET status='failed', failed_at=NOW() WHERE id={$id}");
    }
    $foreignSmsRetry = SmsService::retryFailedMessages($conn, $institutionIds[0], $smsQueueIds[1]['retry']);
    messaging_assert(($foreignSmsRetry['retried'] ?? -1) === 0, 'Foreign SMS queue item was retried.');
    $localSmsRetry = SmsService::retryFailedMessages($conn, $institutionIds[0], $smsQueueIds[0]['retry']);
    messaging_assert(($localSmsRetry['retried'] ?? 0) === 1, 'Local SMS queue item was not retried.');

    $foreignStaff = MessagingQueueService::enqueue(
        $conn,
        $institutionIds[0],
        null,
        '+923990000001',
        'E2E foreign staff identity',
        'sms',
        'custom',
        ['recipient_user_id' => $userIds[1], 'idempotency_key' => $suffix . '|foreign-staff']
    );
    messaging_assert(($foreignStaff['error_code'] ?? '') === 'RECIPIENT_TENANT_MISMATCH', 'Foreign staff identity was accepted by the messaging queue.');

    $ownedStaff = MessagingQueueService::enqueue(
        $conn,
        $institutionIds[0],
        null,
        '+923990000002',
        'E2E owned staff identity',
        'sms',
        'custom',
        ['recipient_user_id' => $userIds[0], 'idempotency_key' => $suffix . '|owned-staff']
    );
    messaging_assert(!empty($ownedStaff['queued']), 'Owned staff identity was not queued.');
    $ownedUuid = $conn->real_escape_string((string)$ownedStaff['message_uuid']);
    $ownedRow = $conn->query("SELECT id, recipient_user_id, recipient_name_snapshot FROM sms_queue WHERE message_uuid='{$ownedUuid}'")->fetch_assoc();
    messaging_assert((int)($ownedRow['recipient_user_id'] ?? 0) === $userIds[0], 'Queued message lost its staff identity.');
    messaging_assert(str_starts_with((string)($ownedRow['recipient_name_snapshot'] ?? ''), 'E2E_TEST Staff'), 'Queued message lost its recipient name snapshot.');
    $smsQueueIds[0]['staff'] = (int)$ownedRow['id'];

    $ownedReport = SmsService::getSmsReportData($conn, $institutionIds[0], null, null, '', 1, 20, $userIds[0]);
    messaging_assert(($ownedReport['total_rows'] ?? 0) === 1, 'Staff report was not scoped by immutable user identity.');

    $report = SmsService::getSmsReportData($conn, $institutionIds[0], null, $smsPhones[0], '', 1, 20);
    messaging_assert(($report['total_rows'] ?? 0) === 2, 'Tenant SMS report did not return exactly its own rows.');
    messaging_assert(count($report['logs'] ?? []) === 2, 'Tenant SMS report page did not contain exactly its own rows.');
    messaging_assert(count(array_filter($report['logs'] ?? [], static fn(array $row): bool => $row['phone_number'] === $smsPhones[1])) === 0, 'Tenant SMS report exposed a foreign recipient.');

    messaging_assert(!empty(MessagingQueueService::setConsent($conn, $institutionIds[0], $smsPhones[0], 'sms', 'granted', 'test', $staffEmails[0])['success']), 'Could not create tenant consent.');
    messaging_assert(!empty(MessagingQueueService::suppressRecipient($conn, $institutionIds[0], $smsPhones[0], 'sms', 'test opt-out', 'test', $staffEmails[0])['success']), 'Could not create tenant suppression.');
    messaging_assert(count(MessagingQueueService::listRecipientPolicies($conn, $institutionIds[0])) === 1, 'Owner tenant policy was not visible.');
    messaging_assert(count(MessagingQueueService::listRecipientPolicies($conn, $institutionIds[1])) === 0, 'Recipient policy leaked to another tenant.');

    echo "Email and SMS queue isolation checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($queueIds as $queueId) {
        $stmt = $conn->prepare('DELETE FROM email_queue WHERE id = ?');
        $stmt->bind_param('i', $queueId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($smsQueueIds as $rows) {
        foreach ($rows as $queueId) {
            $stmt = $conn->prepare('DELETE FROM sms_queue WHERE id = ?');
            $stmt->bind_param('i', $queueId);
            $stmt->execute();
            $stmt->close();
        }
    }
    foreach ($institutionIds as $institutionId) {
        $conn->query('DELETE FROM messaging_suppressions WHERE institution_id=' . (int)$institutionId);
        $conn->query('DELETE FROM messaging_consents WHERE institution_id=' . (int)$institutionId);
        $conn->query('DELETE FROM messaging_daily_usage WHERE institution_id=' . (int)$institutionId);
        $conn->query('DELETE FROM global_attendance_settings WHERE institution_id=' . (int)$institutionId);
        $conn->query('DELETE FROM users WHERE institution_id=' . (int)$institutionId . " AND name LIKE 'E2E_TEST Staff %'");
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
