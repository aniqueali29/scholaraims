<?php
/**
 * Production-safe technology transfer fee-package reconciliation.
 * Dry-run is the default. Apply repairs one request at a time.
 *
 * php tools/reconcile_technology_transfer_packages.php --institution-id=1
 * php tools/reconcile_technology_transfer_packages.php --institution-id=1 --apply --request-id=123 --user-id=1 --actor-email=admin@example.com
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';

$options = getopt('', ['institution-id:', 'limit::', 'apply', 'request-id::', 'user-id::', 'actor-email::']);
$institutionId = (int)($options['institution-id'] ?? 0);
$limit = (int)($options['limit'] ?? 500);
if ($institutionId <= 0) {
    fwrite(STDERR, "Provide --institution-id. No data was changed.\n");
    exit(1);
}

$service = new AdmissionTransferService($conn, $institutionId, null);
if (!isset($options['apply'])) {
    $rows = $service->auditCompletedTechnologyTransferPackages($limit);
    echo json_encode(['mode' => 'dry-run', 'count' => count($rows), 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

$requestId = (int)($options['request-id'] ?? 0);
$userId = (int)($options['user-id'] ?? 0);
$actorEmail = trim((string)($options['actor-email'] ?? ''));
if ($requestId <= 0 || $userId <= 0 || $actorEmail === '') {
    fwrite(STDERR, "Apply mode requires --request-id, --user-id, and --actor-email. Nothing was changed.\n");
    exit(1);
}

$result = $service->repairCompletedTechnologyTransferPackage($requestId, $userId, $actorEmail);
echo json_encode(['mode' => 'apply', 'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(!empty($result['success']) ? 0 : 1);
