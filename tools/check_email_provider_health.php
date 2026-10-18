<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/Mail/MailProviderEventService.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$health = MailProviderEventService::health($conn);
$counts = ['provider_events_24h' => 0, 'accepted_messages_24h' => 0];
$queries = [
    'provider_events_24h' => "SELECT COUNT(*) FROM email_provider_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
    'accepted_messages_24h' => "SELECT COUNT(*) FROM email_logs WHERE status = 'provider_accepted' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
];
foreach ($queries as $key => $sql) {
    $result = $conn->query($sql);
    if ($result) {
        $counts[$key] = (int)$result->fetch_row()[0];
    }
}

echo json_encode([
    'webhook_status' => (string)($health['status'] ?? 'not_observed'),
    'received_at_utc' => (string)($health['received_at_utc'] ?? ''),
] + $counts, JSON_UNESCAPED_SLASHES) . PHP_EOL;
