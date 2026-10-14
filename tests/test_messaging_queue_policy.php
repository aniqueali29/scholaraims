<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';

function mqp_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$createdQueueIds = [];
$reservedQueueIds = [];
$settings = null;

try {
    $settingsStmt = $conn->prepare('SELECT * FROM global_attendance_settings WHERE institution_id = ?');
    $settingsStmt->bind_param('i', $institutionId);
    $settingsStmt->execute();
    $settings = $settingsStmt->get_result()->fetch_assoc();
    $settingsStmt->close();
    mqp_assert(is_array($settings), 'test institution has messaging settings');

    $conn->query("UPDATE global_attendance_settings
                  SET enable_sms = 1, auto_send_sms = 1, messaging_mode = 'sms', enable_sms_checkin = 1,
                      enable_sms_checkout = 1, enable_sms_absent = 1,
                      enable_sms_announcement = 1, enable_sms_fees = 1
                  WHERE institution_id = {$institutionId}");
    MessagingQueueService::clearSettingsCache();

    $key = 'DEV_TEST_POLICY_' . bin2hex(random_bytes(6));
    $first = MessagingQueueService::enqueue(
        $conn, $institutionId, null, '03001234567', 'DEV_TEST messaging policy', 'sms', 'custom',
        ['idempotency_key' => $key]
    );
    mqp_assert(!empty($first['success']) && !empty($first['queued']), 'valid SMS is queued');
    mqp_assert($first['phone'] === '+923001234567', 'recipient is stored in normalized E.164 form');
    $firstId = (int)$conn->query("SELECT id FROM sms_queue WHERE message_uuid = '" . $conn->real_escape_string($first['message_uuid']) . "'")->fetch_assoc()['id'];
    $createdQueueIds[] = $firstId;
    $reservedQueueIds[] = $firstId;

    $duplicate = MessagingQueueService::enqueue(
        $conn, $institutionId, null, '+923001234567', 'DEV_TEST messaging policy', 'sms', 'custom',
        ['idempotency_key' => $key]
    );
    mqp_assert(!empty($duplicate['success']) && !empty($duplicate['duplicate']) && empty($duplicate['queued']), 'duplicate logical message is suppressed');

    $policyNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi'));
    $quietStart = $policyNow->modify('-1 minute')->format('H:i:s');
    $quietEnd = $policyNow->modify('+30 minutes')->format('H:i:s');
    $policyUpdate = $conn->prepare(
        "UPDATE global_attendance_settings
         SET sms_default_country_calling_code='44', sms_timezone='Asia/Karachi',
             sms_quiet_hours_enabled=1, sms_quiet_start=?, sms_quiet_end=?
         WHERE institution_id=?"
    );
    $policyUpdate->bind_param('ssi', $quietStart, $quietEnd, $institutionId);
    $policyUpdate->execute();
    $policyUpdate->close();
    MessagingQueueService::clearSettingsCache();
    $quietNormal = MessagingQueueService::enqueue(
        $conn, $institutionId, null, '020 7946 0958', 'DEV_TEST quiet normal', 'sms', 'custom',
        ['idempotency_key' => $key . '_quiet', 'priority' => 5]
    );
    $quietUrgent = MessagingQueueService::enqueue(
        $conn, $institutionId, null, '020 7946 0958', 'DEV_TEST quiet urgent', 'sms', 'custom',
        ['idempotency_key' => $key . '_urgent', 'priority' => 9]
    );
    mqp_assert(($quietNormal['phone'] ?? '') === '+442079460958', 'tenant country code normalizes local recipients without Pakistan assumptions');
    mqp_assert(!empty($quietNormal['queued']) && !empty($quietUrgent['queued']), 'normal and urgent quiet-hour messages are persisted');
    foreach ([$quietNormal, $quietUrgent] as $queuedPolicy) {
        $id = (int)$conn->query("SELECT id FROM sms_queue WHERE message_uuid='" . $conn->real_escape_string($queuedPolicy['message_uuid']) . "'")->fetch_assoc()['id'];
        $createdQueueIds[] = $id;
        $reservedQueueIds[] = $id;
    }
    $normalPolicyRow = $conn->query("SELECT priority,scheduled_at FROM sms_queue WHERE message_uuid='" . $conn->real_escape_string($quietNormal['message_uuid']) . "'")->fetch_assoc();
    $urgentPolicyRow = $conn->query("SELECT priority,scheduled_at FROM sms_queue WHERE message_uuid='" . $conn->real_escape_string($quietUrgent['message_uuid']) . "'")->fetch_assoc();
    $policyTimezone = new DateTimeZone('Asia/Karachi');
    $normalScheduled = new DateTimeImmutable($normalPolicyRow['scheduled_at'], $policyTimezone);
    $urgentScheduled = new DateTimeImmutable($urgentPolicyRow['scheduled_at'], $policyTimezone);
    mqp_assert((int)$normalPolicyRow['priority'] === 5 && $normalScheduled >= $policyNow->modify('+20 minutes'), 'normal priority is held until quiet hours end');
    mqp_assert((int)$urgentPolicyRow['priority'] === 9 && $urgentScheduled <= $policyNow->modify('+1 minute'), 'priority 9 bypasses quiet-hour scheduling');

    $conn->query("UPDATE global_attendance_settings SET sms_default_country_calling_code='92', sms_quiet_hours_enabled=0 WHERE institution_id={$institutionId}");
    MessagingQueueService::clearSettingsCache();

    $email = MessagingQueueService::enqueue($conn, $institutionId, null, '+923001234567', 'No email here', 'email', 'custom');
    mqp_assert(($email['error_code'] ?? '') === 'INVALID_CHANNEL', 'email cannot enter SMS/WhatsApp queue');

    $foreignStudent = MessagingQueueService::enqueue($conn, $institutionId, 2147483647, '+923001234567', 'Wrong tenant student', 'sms', 'custom');
    mqp_assert(($foreignStudent['error_code'] ?? '') === 'RECIPIENT_TENANT_MISMATCH', 'unknown or foreign student is rejected');

    $tooLong = MessagingQueueService::enqueue($conn, $institutionId, null, '+923001234567', str_repeat('x', 1601), 'sms', 'custom');
    mqp_assert(($tooLong['error_code'] ?? '') === 'MESSAGE_TOO_LONG', 'server enforces message length cap');

    $conn->query("UPDATE global_attendance_settings SET enable_sms_announcement = 0 WHERE institution_id = {$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $eventDisabled = MessagingQueueService::enqueue(
        $conn, $institutionId, null, '+923001234567', 'Disabled event', 'sms', 'announcement', ['event_key' => 'announcement']
    );
    mqp_assert(($eventDisabled['error_code'] ?? '') === 'EVENT_DISABLED', 'per-event toggle fails closed');

    $conn->query("UPDATE global_attendance_settings SET enable_sms = 0, enable_sms_announcement = 1 WHERE institution_id = {$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $globalDisabled = MessagingQueueService::enqueue($conn, $institutionId, null, '+923001234567', 'Disabled globally', 'sms', 'custom');
    mqp_assert(($globalDisabled['error_code'] ?? '') === 'MESSAGING_DISABLED', 'global messaging toggle fails closed');

    $conn->query("UPDATE global_attendance_settings SET enable_sms = 1, messaging_mode = 'sms' WHERE institution_id = {$institutionId}");
    MessagingQueueService::clearSettingsCache();
    $wrongMode = MessagingQueueService::enqueue($conn, $institutionId, null, '+923001234567', 'Wrong channel', 'whatsapp', 'custom');
    mqp_assert(($wrongMode['error_code'] ?? '') === 'CHANNEL_DISABLED', 'inactive channel fails closed');

    require_once __DIR__ . '/../includes/SmsService.php';

    $conn->query("UPDATE sms_queue SET status='canceled' WHERE id IN ({$firstId}," . (int)$createdQueueIds[2] . ")");
    $discoveredTenants = SmsService::dueInstitutionIds($conn);
    mqp_assert(in_array($institutionId, $discoveredTenants, true), 'future tenant work remains discoverable across tenant timezone boundaries');
    $normalId = (int)$createdQueueIds[1];
    $conn->query("UPDATE sms_queue SET created_at=DATE_SUB(NOW(), INTERVAL 10 MINUTE), scheduled_at=DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE id={$normalId}");
    $queueHealth = SmsService::queueHealth($conn, $institutionId);
    mqp_assert(!empty($queueHealth['backlog_stale']) && (int)$queueHealth['oldest_pending_age_seconds'] >= 500, 'stale pending backlog raises a truthful health alert');
    $conn->query("UPDATE sms_queue SET status='provider_accepted', provider='twilio', provider_message_id='SM-health-test', accepted_at=DATE_SUB(NOW(), INTERVAL 20 MINUTE), reconciliation_next_at=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id={$firstId}");
    $deliveryHealth = SmsService::queueHealth($conn, $institutionId);
    mqp_assert(!empty($deliveryHealth['accepted_stale']) && (int)$deliveryHealth['accepted_unconfirmed'] >= 1, 'stale provider acceptance raises a separate delivery-health alert');

    $leaseUuidA = sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(1, 0x7fffffff), 1, 1, 1, random_int(1, 0x7fffffff));
    $leaseUuidB = sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(1, 0x7fffffff), 2, 2, 2, random_int(1, 0x7fffffff));
    $leaseInsert = $conn->prepare(
        "INSERT INTO sms_queue
         (message_uuid,institution_id,source,phone_number,message,messaging_mode,status,priority,claim_token,claimed_at,lease_expires_at,delivery_started_at,scheduled_at)
         VALUES (?,?,'fee','+923001234567','DEV_TEST expired lease','sms','processing',5,'expired-claim',DATE_SUB(NOW(),INTERVAL 5 MINUTE),DATE_SUB(NOW(),INTERVAL 3 MINUTE),?,NOW())"
    );
    $notStarted = null;
    $startedAt = date('Y-m-d H:i:s', time() - 240);
    $leaseInsert->bind_param('sis', $leaseUuidA, $institutionId, $notStarted);
    $leaseInsert->execute();
    $createdQueueIds[] = $leaseInsert->insert_id;
    $leaseInsert->bind_param('sis', $leaseUuidB, $institutionId, $startedAt);
    $leaseInsert->execute();
    $createdQueueIds[] = $leaseInsert->insert_id;
    $leaseInsert->close();
    $workerSettings = SmsService::getInstitutionSettings($conn, $institutionId);
    $recovery = SmsService::processSmsQueue($conn, $institutionId, $workerSettings, 5, 'announcement');
    mqp_assert(!empty($recovery['success']) && (int)($recovery['batch_size'] ?? -1) === 0, 'expired leases recover without dispatching unrelated sources');
    $leaseRows = $conn->query("SELECT message_uuid,status FROM sms_queue WHERE message_uuid IN ('{$leaseUuidA}','{$leaseUuidB}')")->fetch_all(MYSQLI_ASSOC);
    $leaseStates = array_column($leaseRows, 'status', 'message_uuid');
    mqp_assert(($leaseStates[$leaseUuidA] ?? '') === 'retry', 'crash before provider dispatch safely returns the row to retry');
    mqp_assert(($leaseStates[$leaseUuidB] ?? '') === 'uncertain', 'crash after dispatch begins is quarantined instead of resent');

    $ownerToken = bin2hex(random_bytes(32));
    $ownsWorker = SmsService::acquireWorker($conn, $ownerToken);
    if ($ownsWorker) {
        mqp_assert(true, 'messaging worker acquires singleton lock');
        $secondConnection = new mysqli($servername, $username, $password, $dbname);
        mqp_assert(!$secondConnection->connect_error, 'second worker test connection opens');
        mqp_assert(!SmsService::acquireWorker($secondConnection, bin2hex(random_bytes(32))), 'overlapping worker cannot acquire singleton lock');
        $secondConnection->close();
        SmsService::heartbeatWorker($conn, $ownerToken, 2);
        $runningHealth = SmsService::workerHealth($conn);
        mqp_assert(!empty($runningHealth['healthy']) && ($runningHealth['status'] ?? '') === 'running', 'running worker heartbeat is healthy');
        SmsService::releaseWorker($conn, $ownerToken);
        unset($ownerToken);
        $idleHealth = SmsService::workerHealth($conn);
        mqp_assert(!empty($idleHealth['healthy']) && ($idleHealth['status'] ?? '') === 'idle', 'recent idle worker remains healthy');
        $conn->query("UPDATE sms_worker_heartbeats SET heartbeat_at=DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE worker_key='sms_queue'");
        $staleHealth = SmsService::workerHealth($conn);
        mqp_assert(empty($staleHealth['healthy']), 'stalled worker heartbeat is reported unhealthy');
        $conn->query("UPDATE sms_worker_heartbeats SET heartbeat_at=NOW(), status='idle' WHERE worker_key='sms_queue'");
    } else {
        $runningHealth = SmsService::workerHealth($conn);
        mqp_assert(!empty($runningHealth['healthy']) && ($runningHealth['status'] ?? '') === 'running', 'active scheduler owns the singleton lock and reports a healthy heartbeat');
        unset($ownerToken);
    }
} finally {
    if (isset($ownerToken) && is_string($ownerToken)) SmsService::releaseWorker($conn, $ownerToken);
    if (!empty($reservedQueueIds)) {
        $reservedIds = implode(',', array_map('intval', $reservedQueueIds));
        $reservedRows = $conn->query("SELECT messaging_mode,segment_count,(DATE(created_at)=CURDATE()) AS reserved_today FROM sms_queue WHERE id IN ({$reservedIds})");
        if ($reservedRows) {
            while ($reservedRow = $reservedRows->fetch_assoc()) {
                if (!empty($reservedRow['reserved_today'])) MessagingQueueService::releaseDailyQuota($conn, $institutionId, (string)$reservedRow['messaging_mode'], max(1, (int)$reservedRow['segment_count']));
            }
        }
    }
    if (!empty($createdQueueIds)) {
        $ids = implode(',', array_map('intval', $createdQueueIds));
        $conn->query("DELETE FROM sms_queue WHERE id IN ({$ids})");
    }
    if (is_array($settings)) {
        $restore = $conn->prepare(
            'UPDATE global_attendance_settings
             SET enable_sms = ?, auto_send_sms = ?, messaging_mode = ?, enable_sms_checkin = ?, enable_sms_checkout = ?,
                 enable_sms_absent = ?, enable_sms_announcement = ?, enable_sms_fees = ?,
                 sms_default_country_calling_code = ?, sms_timezone = ?, sms_quiet_hours_enabled = ?,
                 sms_quiet_start = ?, sms_quiet_end = ?
             WHERE institution_id = ?'
        );
        $enable = (int)$settings['enable_sms'];
        $autoSend = (int)$settings['auto_send_sms'];
        $mode = (string)$settings['messaging_mode'];
        $checkin = (int)$settings['enable_sms_checkin'];
        $checkout = (int)$settings['enable_sms_checkout'];
        $absent = (int)$settings['enable_sms_absent'];
        $announcement = (int)$settings['enable_sms_announcement'];
        $fees = (int)$settings['enable_sms_fees'];
        $countryCode = (string)($settings['sms_default_country_calling_code'] ?? '92');
        $timezone = (string)($settings['sms_timezone'] ?? 'Asia/Karachi');
        $quietEnabled = (int)($settings['sms_quiet_hours_enabled'] ?? 0);
        $quietStartRestore = (string)($settings['sms_quiet_start'] ?? '21:00:00');
        $quietEndRestore = (string)($settings['sms_quiet_end'] ?? '07:00:00');
        $restore->bind_param('iisiiiiississi', $enable, $autoSend, $mode, $checkin, $checkout, $absent, $announcement, $fees,
            $countryCode, $timezone, $quietEnabled, $quietStartRestore, $quietEndRestore, $institutionId);
        $restore->execute();
        $restore->close();
        MessagingQueueService::clearSettingsCache();
    }
}

echo "Messaging queue policy checks passed.\n";
