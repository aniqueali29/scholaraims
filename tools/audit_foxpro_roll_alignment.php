<?php

require_once dirname(__DIR__) . '/connection/db_config.php';

$source = $argv[1] ?? 'C:/Users/hp/Desktop/jinnah/addmition.dbf';
$institutionId = isset($argv[2]) ? (int)$argv[2] : 1;
$sessionId = isset($argv[3]) ? (int)$argv[3] : 3;
$year = isset($argv[4]) ? (int)$argv[4] : 2026;
$focusRolls = array_values(array_filter(array_map(
    static fn(string $roll): string => strtoupper(trim($roll)),
    explode(',', (string)($argv[5] ?? ''))
)));

if (!is_file($source) || $institutionId <= 0 || $sessionId <= 0 || $year <= 0) {
    fwrite(STDERR, "Usage: php tools/audit_foxpro_roll_alignment.php [addmition.dbf] [institution_id] [session_id] [year] [focus_rolls_csv]\n");
    exit(1);
}

function normalizedIdentity(string $value): string
{
    $value = strtoupper(trim($value));
    return preg_replace('/[^A-Z0-9]+/', '', $value) ?? '';
}

function readFoxProRollRows(string $path, int $year): array
{
    $fp = fopen($path, 'rb');
    if (!$fp) {
        throw new RuntimeException('Unable to open FoxPro source.');
    }

    $header = fread($fp, 32);
    $recordCount = unpack('V', substr($header, 4, 4))[1];
    $headerLength = unpack('v', substr($header, 8, 2))[1];
    $recordLength = unpack('v', substr($header, 10, 2))[1];
    $wanted = [
        'ROLL_NO', 'OLD_ROLL_N', 'ST_NO', 'NAME', 'F_NAME', 'YEAR_ADM', 'TECH', 'SYMBOL', 'SHIFT',
        'CONCESSION', 'AMOUNTA1', 'AMOUNTA2', 'AMOUNTA3', 'FEE_TYPE',
        'DATE1', 'V_NO1', 'AM1', 'DA1', 'AMOUNT1',
        'DATE2', 'V_NO2', 'AM2', 'DA2', 'AMOUNT2',
        'DATE3', 'V_NO3', 'AM3', 'DA3', 'AMOUNT3',
        'RET_AMOUN1', 'RET_AMOUN2', 'RET_AMOUN3', 'DELETE',
    ];

    fseek($fp, 32);
    $fields = [];
    $offset = 1;
    while (ftell($fp) < $headerLength) {
        $descriptor = fread($fp, 32);
        if ($descriptor === false || strlen($descriptor) < 32 || ord($descriptor[0]) === 0x0D) {
            break;
        }
        $name = strtoupper(trim(substr($descriptor, 0, 11), "\0 \t\r\n"));
        $length = ord($descriptor[16]);
        if (in_array($name, $wanted, true)) {
            $fields[$name] = ['offset' => $offset, 'length' => $length, 'type' => $descriptor[11]];
        }
        $offset += $length;
    }

    fseek($fp, $headerLength);
    $rows = [];
    $physicalDeleted = 0;
    $logicalDeleted = 0;
    for ($index = 1; $index <= $recordCount; $index++) {
        $raw = fread($fp, $recordLength);
        if ($raw === false || strlen($raw) < $recordLength) {
            break;
        }
        if ($raw[0] === '*') {
            $physicalDeleted++;
            continue;
        }

        $row = [];
        foreach ($fields as $name => $field) {
            $value = trim(substr($raw, $field['offset'], $field['length']), "\0 \t\r\n");
            $row[$name] = $field['type'] === 'L'
                ? in_array(strtoupper($value), ['T', 'Y', '1'], true)
                : trim(iconv('Windows-1252', 'UTF-8//IGNORE', $value) ?: $value);
        }
        if (!empty($row['DELETE'])) {
            $logicalDeleted++;
            continue;
        }
        if ((int)($row['YEAR_ADM'] ?? 0) !== $year) {
            continue;
        }

        $roll = strtoupper(trim((string)($row['OLD_ROLL_N'] ?? '')));
        if ($roll === '') {
            continue;
        }
        $row['_record'] = $index;
        $rows[] = $row;
    }
    fclose($fp);

    return [$rows, $recordCount, $physicalDeleted, $logicalDeleted];
}

[$foxRows, $recordCount, $physicalDeleted, $logicalDeleted] = readFoxProRollRows($source, $year);

$stmt = $conn->prepare(
    'SELECT id, roll_no, old_roll_no, name, father_name, created_at
     FROM students
     WHERE institution_id = ? AND session_id = ?
     ORDER BY roll_no, id'
);
$stmt->bind_param('ii', $institutionId, $sessionId);
$stmt->execute();
$mysqlRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$foxByRoll = [];
$foxDuplicates = [];
foreach ($foxRows as $row) {
    $roll = strtoupper(trim((string)$row['OLD_ROLL_N']));
    if (isset($foxByRoll[$roll])) {
        $foxDuplicates[$roll][] = $row;
        continue;
    }
    $foxByRoll[$roll] = $row;
}

$mysqlByRoll = [];
$mysqlDuplicates = [];
foreach ($mysqlRows as $row) {
    $roll = strtoupper(trim((string)$row['roll_no']));
    if (isset($mysqlByRoll[$roll])) {
        $mysqlDuplicates[$roll][] = $row;
        continue;
    }
    $mysqlByRoll[$roll] = $row;
}

$matched = [];
$identityMismatches = [];
$missingInMysql = [];
foreach ($foxByRoll as $roll => $fox) {
    $mysql = $mysqlByRoll[$roll] ?? null;
    if (!$mysql) {
        $missingInMysql[] = ['roll' => $roll, 'foxpro_name' => $fox['NAME'], 'foxpro_record' => $fox['_record']];
        continue;
    }
    $nameMatch = normalizedIdentity((string)$fox['NAME']) === normalizedIdentity((string)$mysql['name']);
    $fatherMatch = normalizedIdentity((string)$fox['F_NAME']) === normalizedIdentity((string)$mysql['father_name']);
    $fullRollMatch = strtoupper(trim((string)$fox['ROLL_NO'])) === strtoupper(trim((string)$mysql['old_roll_no']));
    $entry = [
        'roll' => $roll,
        'foxpro_name' => $fox['NAME'],
        'mysql_name' => $mysql['name'],
        'foxpro_father' => $fox['F_NAME'],
        'mysql_father' => $mysql['father_name'],
        'full_roll_match' => $fullRollMatch,
        'foxpro_record' => $fox['_record'],
        'student_id' => (int)$mysql['id'],
    ];
    if ($nameMatch && $fatherMatch && $fullRollMatch) {
        $matched[] = $entry;
    } else {
        $entry['name_match'] = $nameMatch;
        $entry['father_match'] = $fatherMatch;
        $identityMismatches[] = $entry;
    }
}

$extraInMysql = [];
foreach ($mysqlByRoll as $roll => $mysql) {
    if (!isset($foxByRoll[$roll])) {
        $extraInMysql[] = [
            'roll' => $roll,
            'mysql_name' => $mysql['name'],
            'student_id' => (int)$mysql['id'],
            'created_at' => $mysql['created_at'],
        ];
    }
}

$software = array_values(array_filter(
    array_merge($matched, $identityMismatches),
    static fn(array $row): bool => preg_match('/^26-SWT-\d+$/', $row['roll']) === 1
));
usort($software, static fn(array $a, array $b): int => (int)substr(strrchr($a['roll'], '-'), 1) <=> (int)substr(strrchr($b['roll'], '-'), 1));

$focusedFoxProRows = [];
if ($focusRolls !== []) {
    foreach ($focusRolls as $roll) {
        $focusedFoxProRows[$roll] = $foxByRoll[$roll] ?? null;
    }
}

echo json_encode([
    'scope' => [
        'mode' => 'read_only',
        'source' => realpath($source),
        'source_modified_at' => date(DATE_ATOM, filemtime($source)),
        'institution_id' => $institutionId,
        'session_id' => $sessionId,
        'admission_year' => $year,
    ],
    'source' => [
        'records' => $recordCount,
        'physical_deleted' => $physicalDeleted,
        'logical_deleted' => $logicalDeleted,
        'eligible_year_rows' => count($foxRows),
    ],
    'summary' => [
        'mysql_session_students' => count($mysqlRows),
        'exact_identity_matches' => count($matched),
        'identity_mismatches' => count($identityMismatches),
        'missing_in_mysql' => count($missingInMysql),
        'extra_in_mysql' => count($extraInMysql),
        'foxpro_duplicate_rolls' => count($foxDuplicates),
        'mysql_duplicate_rolls' => count($mysqlDuplicates),
        'software_compared' => count($software),
    ],
    'software_first_roll' => $software[0] ?? null,
    'focused_foxpro_rows' => $focusedFoxProRows,
    'identity_mismatches' => $identityMismatches,
    'missing_in_mysql' => $missingInMysql,
    'extra_in_mysql' => $extraInMysql,
    'foxpro_duplicate_rolls' => array_keys($foxDuplicates),
    'mysql_duplicate_rolls' => array_keys($mysqlDuplicates),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
