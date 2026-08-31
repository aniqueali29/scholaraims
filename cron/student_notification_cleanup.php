<?php

require_once __DIR__ . '/../tools/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentNotificationService.php';

$options = getopt('', ['days::', 'dry-run']);
$days = max(30, min(730, (int)($options['days'] ?? 90)));
$dryRun = array_key_exists('dry-run', $options);

$result = $conn->query('SELECT id FROM institutions ORDER BY id');
$total = 0;
while ($row = $result->fetch_assoc()) {
    $service = new StudentNotificationService($conn, (int)$row['id']);
    $total += $dryRun ? $service->countReadOlderThan($days) : $service->deleteReadOlderThan($days);
}

echo ($dryRun ? 'Would delete ' : 'Deleted ') . $total . " read student notification(s) older than {$days} days.\n";
