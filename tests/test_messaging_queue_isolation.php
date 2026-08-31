<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';

function messaging_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$queueIds = [];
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
        $recipient = 'E2E_TEST_queue_' . $institutionId . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO email_queue (institution_id, recipient, subject, template_key, body_html, status, scheduled_at) VALUES (?, ?, 'E2E Queue', 'e2e_test', '<p>Test</p>', 'failed', NOW())");
        $stmt->bind_param('is', $institutionId, $recipient);
        messaging_assert($stmt->execute(), 'Could not create test email queue item.');
        $queueIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $service = new EmailCenterService($conn, $institutionIds[0]);
    $foreignRetry = $service->retryQueued($queueIds[1]);
    messaging_assert(($foreignRetry['success'] ?? true) === false, 'Foreign email queue item was retried.');

    $localRetry = $service->retryQueued($queueIds[0]);
    messaging_assert(($localRetry['success'] ?? false) === true, 'Local failed email was not retried.');
    $localCancel = $service->cancelQueued($queueIds[0]);
    messaging_assert(($localCancel['success'] ?? false) === true, 'Local pending email was not canceled.');

    echo "Messaging queue isolation checks passed.\n";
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
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
