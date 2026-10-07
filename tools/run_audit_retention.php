<?php

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditRetentionService.php';

$institutionId = isset($argv[1]) ? (int)$argv[1] : 0;
$batchSize = isset($argv[2]) ? (int)$argv[2] : null;
if ($institutionId <= 0) {
    fwrite(STDERR, "Usage: php tools/run_audit_retention.php <institution_id> [batch_size]\n");
    exit(2);
}

try {
    $retentionService = new AuditRetentionService($conn);
    $result = $retentionService->apply($institutionId, $batchSize);

    // Retention owns checkpoint creation; the CLI only verifies the result.
    $auditService = new AuditEventService($conn);
    $cpVer = $auditService->verifyLedgerCheckpoints($institutionId);

    $result['checkpoints_verified'] = (bool)($cpVer['checkpoints_verified'] ?? false);
    $result['checkpoint_state'] = (string)($cpVer['checkpoint_state'] ?? 'unknown');
    $result['checkpoints_checked'] = (int)($cpVer['checkpoints_checked'] ?? 0);

    echo json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Audit retention failed safely: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
