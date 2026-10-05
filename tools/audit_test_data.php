<?php

require_once __DIR__ . '/cli_only.php';
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

$ambiguous = in_array('--ambiguous', $argv ?? [], true);
$pattern = $ambiguous
    ? '(^|[^a-z0-9])(test|testing|demo)([^a-z0-9]|$)|@test[.]local$'
    : '(^|[^a-z0-9])(e2e([_ -]|$)|dev_test([_ -]|$)|release_test([_ -]|$)|playwright([_ -]|$))|@(example[.]invalid|scholaraims[.]test)$';
$tables = $conn->query(
    "SELECT TABLE_NAME
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
     ORDER BY TABLE_NAME"
)->fetch_all(MYSQLI_ASSOC);

$hits = [];
foreach ($tables as $tableRow) {
    $table = (string)$tableRow['TABLE_NAME'];
    $stmt = $conn->prepare(
        "SELECT COLUMN_NAME
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
           AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','enum','set','json')"
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $columns = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'COLUMN_NAME');
    $stmt->close();
    if (!$columns) continue;

    $where = implode(' OR ', array_map(
        static fn(string $column): string => 'LOWER(COALESCE(`' . str_replace('`', '``', $column) . '`,\'\')) REGEXP ?',
        $columns
    ));
    $tableSql = '`' . str_replace('`', '``', $table) . '`';
    $types = str_repeat('s', count($columns));
    $params = array_fill(0, count($columns), $pattern);
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM {$tableSql} WHERE {$where}");
    if (!$stmt) continue;
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    if ($count === 0) continue;

    $stmt = $conn->prepare(
        "SELECT COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME='PRIMARY'
         ORDER BY ORDINAL_POSITION"
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $primary = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'COLUMN_NAME');
    $stmt->close();
    $sampleColumns = array_values(array_unique(array_merge($primary, array_slice($columns, 0, 5))));
    $select = implode(', ', array_map(
        static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`',
        $sampleColumns
    ));
    $stmt = $conn->prepare("SELECT {$select} FROM {$tableSql} WHERE {$where} LIMIT 3");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $samples = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $hits[] = ['table' => $table, 'count' => $count, 'samples' => $samples];
}

$demoInstitutions = [];
$demoColumn = $conn->query("SHOW COLUMNS FROM institutions LIKE 'is_demo'");
if ($demoColumn && $demoColumn->num_rows > 0) {
    $demoInstitutions = $conn->query(
        'SELECT id, institution_name, institution_code, email FROM institutions WHERE is_demo=1 ORDER BY id'
    )->fetch_all(MYSQLI_ASSOC);
}

$testInstitutionIds = [];
foreach ($hits as $hit) {
    if ($hit['table'] !== 'institutions') continue;
    foreach ($hit['samples'] as $sample) {
        if (isset($sample['id'])) $testInstitutionIds[] = (int)$sample['id'];
    }
}
foreach ($demoInstitutions as $institution) $testInstitutionIds[] = (int)$institution['id'];
$institutionRows = $conn->query(
    "SELECT id FROM institutions
     WHERE LOWER(COALESCE(institution_name,'')) REGEXP '{$pattern}'
        OR LOWER(COALESCE(email,'')) REGEXP '{$pattern}'
        OR is_demo=1"
)->fetch_all(MYSQLI_ASSOC);
foreach ($institutionRows as $institution) $testInstitutionIds[] = (int)$institution['id'];
$testInstitutionIds = array_values(array_unique(array_filter($testInstitutionIds)));

$testInstitutionScope = [];
if ($testInstitutionIds) {
    $idList = implode(',', $testInstitutionIds);
    foreach ($tables as $tableRow) {
        $table = (string)$tableRow['TABLE_NAME'];
        $safeTable = '`' . str_replace('`', '``', $table) . '`';
        $column = $conn->query("SHOW COLUMNS FROM {$safeTable} LIKE 'institution_id'");
        if (!$column || $column->num_rows === 0) continue;
        $count = (int)$conn->query("SELECT COUNT(*) FROM {$safeTable} WHERE institution_id IN ({$idList})")->fetch_row()[0];
        if ($count > 0) $testInstitutionScope[$table] = $count;
    }
}

echo json_encode([
    'database' => $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? null,
    'mode' => $ambiguous ? 'ambiguous' : 'strong',
    'strong_signature_tables' => $hits,
    'demo_institutions' => $demoInstitutions,
    'test_institution_ids' => $testInstitutionIds,
    'test_institution_scope_counts' => $testInstitutionScope,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
