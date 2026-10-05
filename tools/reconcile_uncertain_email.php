<?php
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/email_service.php';

$options = getopt('', [
    'institution:',
    'message:',
    'outcome:',
    'provider-id::',
    'evidence:',
    'operator:',
]);

$institutionId = (int)($options['institution'] ?? 0);
$messageId = strtolower(trim((string)($options['message'] ?? '')));
$outcome = strtolower(trim((string)($options['outcome'] ?? '')));
$providerMessageId = isset($options['provider-id']) ? trim((string)$options['provider-id']) : null;
$evidence = trim((string)($options['evidence'] ?? ''));
$operatorEmail = strtolower(trim((string)($options['operator'] ?? '')));

$operator = $conn->prepare(
    "SELECT 1 FROM users
     WHERE institution_id = ? AND LOWER(email) = ? AND blocked = 0
       AND role IN ('admin', 'super_admin') LIMIT 1"
);
if (!$operator) {
    fwrite(STDERR, "Operator validation is unavailable.\n");
    exit(1);
}
$operator->bind_param('is', $institutionId, $operatorEmail);
$operator->execute();
$authorized = $operator->get_result()->num_rows === 1;
$operator->close();
if (!$authorized) {
    fwrite(STDERR, "A matching active institution administrator is required.\n");
    exit(1);
}

$result = MailQueue::reconcileUncertain(
    $conn,
    $institutionId,
    $messageId,
    $outcome,
    $providerMessageId,
    $evidence,
    $operatorEmail
);
if (empty($result['success'])) {
    fwrite(STDERR, (string)($result['message'] ?? 'Reconciliation failed.') . PHP_EOL);
    exit(1);
}

echo 'Reconciled message ' . $result['message_id'] . ' as ' . $result['status'] . ".\n";
