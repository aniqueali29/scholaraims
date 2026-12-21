<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$options = getopt('', ['institution:','database:']);
$tenant = filter_var($options['institution'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$expected = $options['database'] ?? '';
if (!$tenant || !is_string($expected) || !preg_match('/^(DEV_TEST_|RELEASE_TEST_)[a-z0-9_]+$/iD',$expected)) {
    fwrite(STDERR,"Usage: php tools/exam_policy_inventory.php --database=DEV_TEST_name --institution=1\n");
    exit(2);
}
require_once __DIR__.'/../connection/db_config.php';
require_once __DIR__.'/../includes/ExamPolicyReadinessService.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (!in_array($servername,['localhost','127.0.0.1'],true)
    || strcasecmp($conn->query('SELECT DATABASE()')->fetch_row()[0],$expected)!==0) {
    fwrite(STDERR,"Select the matching local test database via DB_NAME first.\n");
    exit(2);
}
$conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
try {
    $stmt=$conn->prepare('SELECT id FROM institutions WHERE id=?');
    $stmt->bind_param('i',$tenant);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_row()) throw new RuntimeException('Unknown test institution.');
    $inventory=(new ExamPolicyReadinessService($conn,$tenant))->inventory();
    echo json_encode($inventory, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    $conn->rollback();
}
