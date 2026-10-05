<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';

function emailPageAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$institution = $conn->query("SELECT id FROM institutions WHERE approval_status='approved' ORDER BY id LIMIT 1")->fetch_assoc();
$institutionId = (int)($institution['id'] ?? 0);
emailPageAssert($institutionId > 0, 'An approved institution is required.');
$suffix = bin2hex(random_bytes(6));
$prefix = "e2e_email_page_{$suffix}_";

try {
    $insert = $conn->prepare(
        "INSERT INTO email_queue
            (message_id,institution_id,recipient,subject,template_key,body_html,priority,status,scheduled_at)
         VALUES (UUID(),?,?,?,'custom_notification','<p>pagination</p>','normal','pending',NOW())"
    );
    for ($i = 1; $i <= 12; $i++) {
        $recipient = $prefix . $i . '@example.invalid';
        $subject = 'E2E pagination ' . $suffix . ' ' . $i;
        $insert->bind_param('iss', $institutionId, $recipient, $subject);
        emailPageAssert($insert->execute(), 'Pagination fixture could not be inserted.');
    }
    $insert->close();

    $service = new EmailCenterService($conn, $institutionId);
    $first = $service->activity(['page' => 1, 'per_page' => 10, 'q' => $prefix]);
    $second = $service->activity(['page' => 2, 'per_page' => 10, 'q' => $prefix]);
    emailPageAssert(!empty($first['success']) && count($first['activity'] ?? []) === 10, 'First server page is incorrect.');
    emailPageAssert((int)($first['pagination']['total'] ?? 0) === 12, 'Filtered total is incorrect.');
    emailPageAssert((int)($first['pagination']['total_pages'] ?? 0) === 2, 'Total pages are incorrect.');
    emailPageAssert(!empty($second['success']) && count($second['activity'] ?? []) === 2, 'Older activity is not reachable on page two.');

    echo "Email Center server pagination checks passed.\n";
} finally {
    $like = $conn->real_escape_string($prefix) . '%';
    $conn->query("DELETE FROM email_queue WHERE institution_id={$institutionId} AND recipient LIKE '{$like}'");
}
