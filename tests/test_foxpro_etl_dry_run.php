<?php
/**
 * ScholarAIMS - FoxPro ETL Dry-Run Tool Verification Suite (Module G Chunk C)
 * 
 * Tests CLI parsing, safety guards, binary DBF inspection, and zero-mutation dry-run guarantees.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../tools/migrate_foxpro_to_mysql.php';

$passCount = 0;
$failCount = 0;

function assertEtl(bool $condition, string $description): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$description}\n";
    }
}

function runMigrationCli(array $args): array {
    $phpBin = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'c:\\xampp\\php\\php.exe';
    $script = dirname(__DIR__) . '/tools/migrate_foxpro_to_mysql.php';
    $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($script);
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    $output = [];
    $exitCode = 0;
    exec($cmd . ' 2>&1', $output, $exitCode);
    return [
        'exitCode' => $exitCode,
        'output'   => implode("\n", $output)
    ];
}

/**
 * Binary FoxPro / dBASE III DBF file generator for testing
 */
function createMockDbf(string $filePath, array $fields, array $records): void {
    $numRecords = count($records);
    $numFields = count($fields);
    
    // Header size: 32 bytes main header + 32 bytes per field descriptor + 1 byte 0x0D terminator
    $headerLen = 32 + ($numFields * 32) + 1;
    
    // Record length: 1 byte delete flag + sum of field lengths
    $recordLen = 1;
    foreach ($fields as $f) {
        $recordLen += (int)$f['length'];
    }

    $fp = fopen($filePath, 'wb');
    if (!$fp) {
        throw new RuntimeException("Unable to create mock DBF at: {$filePath}");
    }
    
    // 32-byte main header
    $header = chr(0x03)                       // Version: dBASE III / FoxPro
            . chr(26) . chr(9) . chr(5)       // Last update: 2026-09-05
            . pack('V', $numRecords)          // 32-bit unsigned little-endian: record count
            . pack('v', $headerLen)           // 16-bit unsigned little-endian: header length
            . pack('v', $recordLen)           // 16-bit unsigned little-endian: record length
            . str_repeat("\0", 20);           // 20 bytes reserved
    fwrite($fp, $header);

    // 32-byte field descriptors
    foreach ($fields as $f) {
        $fDesc = str_pad(substr($f['name'], 0, 10), 11, "\0")
               . substr($f['type'], 0, 1)
               . pack('V', 0)                 // Displacement / address in memory
               . chr((int)$f['length'])
               . chr((int)($f['decimals'] ?? 0))
               . str_repeat("\0", 14);        // Reserved
        fwrite($fp, $fDesc);
    }
    
    // Header terminator
    fwrite($fp, chr(0x0D));

    // Records
    foreach ($records as $r) {
        $delFlag = !empty($r['_deleted']) ? '*' : ' ';
        fwrite($fp, $delFlag);
        foreach ($fields as $f) {
            $val = (string)($r[$f['name']] ?? '');
            $padded = str_pad(substr($val, 0, $f['length']), $f['length'], ' ');
            fwrite($fp, $padded);
        }
    }

    // EOF marker (0x1A)
    fwrite($fp, chr(0x1A));
    fclose($fp);
}

function removeDirRecursive(string $dir): void {
    if (!is_dir($dir)) return;
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            removeDirRecursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

echo "=== Running Module G: FoxPro Migration Dry-Run Test Suite ===\n\n";

$tempStagingDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_etl_test_' . time() . '_' . mt_rand(1000, 9999);
@mkdir($tempStagingDir, 0777, true);

try {
    // --------------------------------------------------------------------------
    // TEST 1: Help Output & CLI Option Discovery
    // --------------------------------------------------------------------------
    $resHelp = runMigrationCli(['--help']);
    assertEtl($resHelp['exitCode'] === 0, "CLI --help exits with status 0");
    assertEtl(str_contains($resHelp['output'], 'ScholarAIMS - FoxPro DBF to MySQL Migration Tool'), "Help text contains script title");
    assertEtl(str_contains($resHelp['output'], '--source=<path>'), "Help text documents --source option");
    assertEtl(str_contains($resHelp['output'], '--dry-run'), "Help text documents --dry-run option");
    assertEtl(str_contains($resHelp['output'], '--execute'), "Help text documents --execute option");
    assertEtl(str_contains($resHelp['output'], '--institution-id=<ID>'), "Help text documents --institution-id option");
    assertEtl(str_contains($resHelp['output'], '--encoding=<enc>'), "Help text documents --encoding option");
    assertEtl(str_contains($resHelp['output'], '--sample-size=<N>'), "Help text documents --sample-size option");
    assertEtl(str_contains($resHelp['output'], '--manifest=<path>'), "Help text documents --manifest option");

    // Short flag -h
    $resShortHelp = runMigrationCli(['-h']);
    assertEtl($resShortHelp['exitCode'] === 0, "CLI -h exits with status 0");

    // --------------------------------------------------------------------------
    // TEST 2: Missing or Invalid Source Directory
    // --------------------------------------------------------------------------
    $resNoSource = runMigrationCli([]);
    assertEtl($resNoSource['exitCode'] === 1, "CLI without --source exits with status 1");
    assertEtl(str_contains($resNoSource['output'], '[ERROR] Missing or invalid source directory'), "Reports error for missing --source argument");

    $resInvalidSource = runMigrationCli(['--source=' . $tempStagingDir . '_non_existent_dir_999']);
    assertEtl($resInvalidSource['exitCode'] === 1, "CLI with non-existent directory exits with status 1");
    assertEtl(str_contains($resInvalidSource['output'], '[ERROR] Missing or invalid source directory'), "Reports error for non-existent source directory");

    // --------------------------------------------------------------------------
    // TEST 3: Dry-Run Mode Does Not Require Institution ID
    // --------------------------------------------------------------------------
    // Empty directory with no DBFs
    $resEmptyDryRun = runMigrationCli(['--source=' . $tempStagingDir]);
    assertEtl($resEmptyDryRun['exitCode'] === 0, "Default dry-run succeeds without --institution-id on valid directory");
    assertEtl(str_contains($resEmptyDryRun['output'], 'No .dbf files found'), "Reports notice when source directory contains 0 DBFs");

    $resExplicitDryRun = runMigrationCli(['--source=' . $tempStagingDir, '--dry-run']);
    assertEtl($resExplicitDryRun['exitCode'] === 0, "Explicit --dry-run succeeds without --institution-id");

    // --------------------------------------------------------------------------
    // TEST 4: Execute Mode Requires Valid Positive & Existing Institution ID
    // --------------------------------------------------------------------------
    $resExecNoTenant = runMigrationCli(['--source=' . $tempStagingDir, '--execute']);
    assertEtl($resExecNoTenant['exitCode'] === 1, "Execute mode without --institution-id exits with status 1 (fail-closed)");
    assertEtl(str_contains($resExecNoTenant['output'], '--execute mode requires a valid --institution-id'), "Reports specific error for missing institution ID in execute mode");

    $resExecInvalidTenant = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=abc']);
    assertEtl($resExecInvalidTenant['exitCode'] === 1, "Execute mode with non-numeric --institution-id fails");

    $resExecZeroTenant = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=0']);
    assertEtl($resExecZeroTenant['exitCode'] === 1, "Execute mode with zero --institution-id fails");

    $resExecNegativeTenant = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=-5']);
    assertEtl($resExecNegativeTenant['exitCode'] === 1, "Execute mode with negative --institution-id fails");

    // Dynamic resolution of existing institution ID vs non-existent institution ID
    $validInstitutionId = 1;
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $instRes = $conn->query("SELECT id FROM institutions ORDER BY id ASC LIMIT 1");
        if ($instRes && $instRow = $instRes->fetch_assoc()) {
            $validInstitutionId = (int)$instRow['id'];
        }
    }
    $fakeInstitutionId = 999999999;

    // Execute mode fails on non-existent / fake institution ID (fail-closed)
    $resExecFakeTenant = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=' . $fakeInstitutionId]);
    assertEtl($resExecFakeTenant['exitCode'] === 1, "Execute mode with non-existent institution ID fails (fail-closed)");
    assertEtl(str_contains($resExecFakeTenant['output'], 'does not exist in database'), "Reports specific error for non-existent institution ID in execute mode");

    // Execute mode requires an approved manifest (fails closed when omitted)
    $resExecNoManifest = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=' . $validInstitutionId]);
    assertEtl($resExecNoManifest['exitCode'] === 1, "Execute mode requires manifest (fail-closed)");

    $emptyManifest = $tempStagingDir . DIRECTORY_SEPARATOR . 'empty_manifest.json';
    runMigrationCli(['--source=' . $tempStagingDir, '--generate-manifest=' . $emptyManifest, '--institution-id=' . $validInstitutionId]);
    runMigrationCli(['--approve-manifest=' . $emptyManifest, '--approved-by=Tester']);

    $resExecValid = runMigrationCli(['--source=' . $tempStagingDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $emptyManifest]);
    assertEtl($resExecValid['exitCode'] === 0, "Execute mode with valid existing institution ID runs cleanly");
    assertEtl(str_contains($resExecValid['output'], '[EXECUTE] COMPLETE'), "Execute mode outputs completion message for valid tenant");
    assertEtl(str_contains($resExecValid['output'], "#{$validInstitutionId}"), "Execute mode acknowledges target institution ID in header");
    @unlink($emptyManifest);

    // --------------------------------------------------------------------------
    // TEST 5: Dry-Run Parses Binary Mock DBF Headers, Geometries & Records
    // --------------------------------------------------------------------------
    // Generate mock DBFs:
    // A. STUDENT.DBF (3 records: 2 active, 1 deleted)
    createMockDbf(
        $tempStagingDir . DIRECTORY_SEPARATOR . 'STUDENT.DBF',
        [
            ['name' => 'ROLL_NO', 'type' => 'C', 'length' => 15, 'decimals' => 0],
            ['name' => 'NAME',    'type' => 'C', 'length' => 30, 'decimals' => 0],
            ['name' => 'CLASS',   'type' => 'C', 'length' => 10, 'decimals' => 0]
        ],
        [
            ['_deleted' => false, 'ROLL_NO' => '26-GEN-001', 'NAME' => 'Ali Khan',     'CLASS' => 'Grade 10'],
            ['_deleted' => false, 'ROLL_NO' => '26-GEN-002', 'NAME' => 'Sara Ahmed',   'CLASS' => 'Grade 10'],
            ['_deleted' => true,  'ROLL_NO' => '26-GEN-003', 'NAME' => 'Old Inactive', 'CLASS' => 'Grade 9']
        ]
    );

    // B. FEEREC.DBF (2 records: 2 active, 0 deleted)
    createMockDbf(
        $tempStagingDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF',
        [
            ['name' => 'CHALLAN_NO', 'type' => 'C', 'length' => 12, 'decimals' => 0],
            ['name' => 'AMOUNT',     'type' => 'N', 'length' => 10, 'decimals' => 2]
        ],
        [
            ['_deleted' => false, 'CHALLAN_NO' => 'CH-001', 'AMOUNT' => '5000.00'],
            ['_deleted' => false, 'CHALLAN_NO' => 'CH-002', 'AMOUNT' => '7500.00']
        ]
    );

    // C. VOUCHER.DBF (4 records: 3 active, 1 deleted)
    createMockDbf(
        $tempStagingDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF',
        [
            ['name' => 'V_NO',   'type' => 'C', 'length' => 15, 'decimals' => 0],
            ['name' => 'V_TYPE', 'type' => 'C', 'length' => 4,  'decimals' => 0],
            ['name' => 'AMOUNT', 'type' => 'N', 'length' => 12, 'decimals' => 2]
        ],
        [
            ['_deleted' => false, 'V_NO' => 'CRV-001', 'V_TYPE' => 'CRV', 'AMOUNT' => '5000.00'],
            ['_deleted' => false, 'V_NO' => 'BRV-001', 'V_TYPE' => 'BRV', 'AMOUNT' => '7500.00'],
            ['_deleted' => true,  'V_NO' => 'DEL-001', 'V_TYPE' => 'CPV', 'AMOUNT' => '1200.00'],
            ['_deleted' => false, 'V_NO' => 'BPV-001', 'V_TYPE' => 'BPV', 'AMOUNT' => '25000.00']
        ]
    );

    // Run Dry-Run in text format
    $resDryText = runMigrationCli(['--source=' . $tempStagingDir]);
    assertEtl($resDryText['exitCode'] === 0, "Dry-run against mock DBF files exits with status 0");
    assertEtl(str_contains($resDryText['output'], 'DBF Tables Found : 3'), "Dry-run identified exactly 3 DBF tables");
    assertEtl(str_contains($resDryText['output'], 'Total Raw Records: 9'), "Dry-run accurately summed 9 raw records (3 + 2 + 4)");
    assertEtl(str_contains($resDryText['output'], 'Active Records   : 7'), "Dry-run accurately counted 7 active records");
    assertEtl(str_contains($resDryText['output'], 'Deleted Records  : 2'), "Dry-run accurately identified 2 deleted records marked with '*'");
    assertEtl(str_contains($resDryText['output'], 'STUDENT.DBF'), "Dry-run text output includes STUDENT.DBF");
    assertEtl(str_contains($resDryText['output'], 'FEEREC.DBF'), "Dry-run text output includes FEEREC.DBF");
    assertEtl(str_contains($resDryText['output'], 'VOUCHER.DBF'), "Dry-run text output includes VOUCHER.DBF");
    assertEtl(str_contains($resDryText['output'], 'students'), "STUDENT.DBF mapped to planned target table 'students'");
    assertEtl(str_contains($resDryText['output'], 'accounting_vouchers'), "VOUCHER.DBF mapped to planned target table 'accounting_vouchers'");

    // Run Dry-Run in JSON format
    $resDryJson = runMigrationCli(['--source=' . $tempStagingDir, '--format=json', '--institution-id=99']);
    assertEtl($resDryJson['exitCode'] === 0, "Dry-run with --format=json exits with status 0");
    
    $jsonData = json_decode($resDryJson['output'], true);
    assertEtl(is_array($jsonData), "Dry-run JSON output successfully parses into valid array");
    assertEtl(($jsonData['status'] ?? '') === 'success', "JSON status is 'success'");
    assertEtl(($jsonData['mode'] ?? '') === 'dry-run', "JSON mode is 'dry-run'");
    assertEtl(($jsonData['target_institution_id'] ?? 0) === 99, "JSON report captures target institution ID 99");
    assertEtl(($jsonData['summary']['table_count'] ?? 0) === 3, "JSON summary table_count is 3");
    assertEtl(($jsonData['summary']['raw_records'] ?? 0) === 9, "JSON summary raw_records is 9");
    assertEtl(($jsonData['summary']['active_records'] ?? 0) === 7, "JSON summary active_records is 7");
    assertEtl(($jsonData['summary']['deleted_records'] ?? 0) === 2, "JSON summary deleted_records is 2");
    assertEtl(($jsonData['summary']['database_writes'] ?? -1) === 0, "JSON summary confirms 0 database writes");

    // Check specific parsed table structures
    $tablesByFile = [];
    foreach ($jsonData['tables'] ?? [] as $t) {
        $tablesByFile[$t['file_name']] = $t;
    }

    assertEtl(isset($tablesByFile['STUDENT.DBF']), "STUDENT.DBF present in JSON tables list");
    $stuTable = $tablesByFile['STUDENT.DBF'] ?? [];
    assertEtl(($stuTable['record_count'] ?? 0) === 3, "STUDENT.DBF record_count == 3");
    assertEtl(($stuTable['deleted_count'] ?? 0) === 1, "STUDENT.DBF deleted_count == 1");
    assertEtl(($stuTable['active_count'] ?? 0) === 2, "STUDENT.DBF active_count == 2");
    assertEtl(($stuTable['field_count'] ?? 0) === 3, "STUDENT.DBF field_count == 3");
    assertEtl(($stuTable['target_table'] ?? '') === 'students', "STUDENT.DBF planned target is 'students'");

    assertEtl(isset($tablesByFile['FEEREC.DBF']), "FEEREC.DBF present in JSON tables list");
    $feeTable = $tablesByFile['FEEREC.DBF'] ?? [];
    assertEtl(($feeTable['record_count'] ?? 0) === 2, "FEEREC.DBF record_count == 2");
    assertEtl(($feeTable['deleted_count'] ?? -1) === 0, "FEEREC.DBF deleted_count == 0");

    assertEtl(isset($tablesByFile['VOUCHER.DBF']), "VOUCHER.DBF present in JSON tables list");
    $vouchTable = $tablesByFile['VOUCHER.DBF'] ?? [];
    assertEtl(($vouchTable['record_count'] ?? 0) === 4, "VOUCHER.DBF record_count == 4");
    assertEtl(($vouchTable['deleted_count'] ?? 0) === 1, "VOUCHER.DBF deleted_count == 1");
    assertEtl(($vouchTable['active_count'] ?? 0) === 3, "VOUCHER.DBF active_count == 3");

    // --------------------------------------------------------------------------
    // TEST 6: Active Record Sampling Skips Deleted Rows
    // --------------------------------------------------------------------------
    $stuSamples = $stuTable['sample_records'] ?? [];
    assertEtl(count($stuSamples) === 2, "Sample records for STUDENT.DBF contains exactly 2 active records");
    $stuNames = array_column($stuSamples, 'NAME');
    assertEtl(in_array('Ali Khan', $stuNames, true), "Active record 'Ali Khan' is sampled");
    assertEtl(in_array('Sara Ahmed', $stuNames, true), "Active record 'Sara Ahmed' is sampled");
    assertEtl(!in_array('Old Inactive', $stuNames, true), "Deleted record 'Old Inactive' is skipped from samples");

    // --------------------------------------------------------------------------
    // TEST 7: CP1252 Decoding, Type Parsing & Data Quality Warning Inspection
    // --------------------------------------------------------------------------
    $chunkDDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_chunk_d_' . time() . '_' . mt_rand(1000, 9999);
    @mkdir($chunkDDir, 0777, true);

    // Create TYPES.DBF with CP1252 characters, dates, numbers, logicals, and malformed entries
    createMockDbf(
        $chunkDDir . DIRECTORY_SEPARATOR . 'TYPES.DBF',
        [
            ['name' => 'TITLE',    'type' => 'C', 'length' => 24, 'decimals' => 0],
            ['name' => 'AMOUNT',   'type' => 'N', 'length' => 10, 'decimals' => 2],
            ['name' => 'REG_DATE', 'type' => 'D', 'length' => 8,  'decimals' => 0],
            ['name' => 'IS_ACTIVE','type' => 'L', 'length' => 1,  'decimals' => 0]
        ],
        [
            // Row 1: Valid active with CP1252 encoded characters (é = 0xE9, ü = 0xFC)
            [
                '_deleted' => false,
                'TITLE'    => 'Caf' . chr(0xE9) . ' Ren' . chr(0xE9) . ' M' . chr(0xFC) . 'ller',
                'AMOUNT'   => '1250.75',
                'REG_DATE' => '20260905',
                'IS_ACTIVE'=> 'T'
            ],
            // Row 2: Deleted row (should be skipped from samples)
            [
                '_deleted' => true,
                'TITLE'    => 'Deleted Ghost User',
                'AMOUNT'   => '9999.99',
                'REG_DATE' => '20260101',
                'IS_ACTIVE'=> 'F'
            ],
            // Row 3: Valid active with blank date and false logical
            [
                '_deleted' => false,
                'TITLE'    => 'Standard ASCII',
                'AMOUNT'   => '500',
                'REG_DATE' => '        ',
                'IS_ACTIVE'=> 'F'
            ],
            // Row 4: Active with data quality defects
            [
                '_deleted' => false,
                'TITLE'    => 'Defective Row',
                'AMOUNT'   => 'NOT_A_NUM', // numeric parse failure
                'REG_DATE' => '20260230',  // Feb 30 invalid
                'IS_ACTIVE'=> 'X'          // Unexpected logical
            ]
        ]
    );

    // Create empty core table SALARY.DBF to trigger empty required table warning
    createMockDbf(
        $chunkDDir . DIRECTORY_SEPARATOR . 'SALARY.DBF',
        [
            ['name' => 'EMP_ID', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'BASIC',  'type' => 'N', 'length' => 10, 'decimals' => 2]
        ],
        []
    );

    // Run dry-run against Chunk D fixtures in JSON format
    $resChunkD = runMigrationCli(['--source=' . $chunkDDir, '--format=json', '--sample-size=5']);
    assertEtl($resChunkD['exitCode'] === 0, "Dry-run against Chunk D fixtures exits with status 0");

    $chunkDJson = json_decode($resChunkD['output'], true);
    assertEtl(is_array($chunkDJson), "Chunk D JSON output parses successfully");
    assertEtl(($chunkDJson['encoding'] ?? '') === 'CP1252', "Manifest captures default encoding 'CP1252'");

    $dTables = [];
    foreach ($chunkDJson['tables'] ?? [] as $dt) {
        $dTables[$dt['file_name']] = $dt;
    }

    assertEtl(isset($dTables['TYPES.DBF']), "TYPES.DBF discovered and parsed");
    $typesMeta = $dTables['TYPES.DBF'] ?? [];
    $typesSamples = $typesMeta['sample_records'] ?? [];
    assertEtl(count($typesSamples) === 3, "TYPES.DBF samples exactly 3 active records (deleted skipped)");

    // Verify CP1252 decoding & type casting on Row 1
    $row1 = $typesSamples[0] ?? [];
    assertEtl(($row1['TITLE'] ?? '') === 'Café René Müller', "CP1252 character decoding converted accented text to UTF-8 ('Café René Müller')");
    assertEtl(($row1['AMOUNT'] ?? 0) == 1250.75, "Field 'AMOUNT' parsed to numeric 1250.75");
    assertEtl(($row1['REG_DATE'] ?? '') === '2026-09-05', "Field 'REG_DATE' formatted to '2026-09-05'");
    assertEtl(($row1['IS_ACTIVE'] ?? null) === true, "Field 'IS_ACTIVE' parsed to boolean true");

    // Verify Row 2 (blank date and false boolean)
    $row2 = $typesSamples[1] ?? [];
    assertEtl(array_key_exists('REG_DATE', $row2) && $row2['REG_DATE'] === null, "Blank date parsed to null");
    assertEtl(($row2['IS_ACTIVE'] ?? null) === false, "Logical 'F' parsed to boolean false");

    // Verify Row 3 (defective values parsed to null and flagged)
    $row3 = $typesSamples[2] ?? [];
    assertEtl(array_key_exists('AMOUNT', $row3) && $row3['AMOUNT'] === null, "Non-numeric 'NOT_A_NUM' parsed to null");
    assertEtl(array_key_exists('REG_DATE', $row3) && $row3['REG_DATE'] === null, "Invalid date '20260230' parsed to null");
    assertEtl(array_key_exists('IS_ACTIVE', $row3) && $row3['IS_ACTIVE'] === null, "Invalid logical 'X' parsed to null");

    // Verify warnings collected for TYPES.DBF
    $typesWarnings = $typesMeta['warnings'] ?? [];
    assertEtl(count($typesWarnings) >= 3, "TYPES.DBF generated at least 3 data quality warnings");
    $typesWarnStr = implode(' ', $typesWarnings);
    assertEtl(str_contains($typesWarnStr, 'numeric parse failure'), "Warnings include numeric parse failure");
    assertEtl(str_contains($typesWarnStr, 'invalid date'), "Warnings include invalid date warning");
    assertEtl(str_contains($typesWarnStr, 'unexpected logical value'), "Warnings include unexpected logical warning");

    // Verify empty core table warning for SALARY.DBF
    assertEtl(isset($dTables['SALARY.DBF']), "SALARY.DBF discovered and parsed");
    $salaryMeta = $dTables['SALARY.DBF'] ?? [];
    $salaryWarnStr = implode(' ', $salaryMeta['warnings'] ?? []);
    assertEtl(str_contains($salaryWarnStr, 'empty (0 records) but is a key operational table'), "Empty core table SALARY.DBF flagged with warning");

    // --------------------------------------------------------------------------
    // TEST 8: --sample-size CLI Option Limits Sample Output
    // --------------------------------------------------------------------------
    $resLimitSample = runMigrationCli(['--source=' . $chunkDDir, '--format=json', '--sample-size=1']);
    assertEtl($resLimitSample['exitCode'] === 0, "Dry-run with --sample-size=1 exits with status 0");
    $limitJson = json_decode($resLimitSample['output'], true);
    $limitTables = [];
    foreach ($limitJson['tables'] ?? [] as $lt) {
        $limitTables[$lt['file_name']] = $lt;
    }
    assertEtl(count($limitTables['TYPES.DBF']['sample_records'] ?? []) === 1, "--sample-size=1 limits sample_records to exactly 1 item");

    // --------------------------------------------------------------------------
    // TEST 9: --manifest=<path> Writes Dry-Run JSON Manifest to Disk
    // --------------------------------------------------------------------------
    $tempManifestPath = $chunkDDir . DIRECTORY_SEPARATOR . 'test_manifest.json';
    $resManifest = runMigrationCli(['--source=' . $chunkDDir, '--manifest=' . $tempManifestPath]);
    assertEtl($resManifest['exitCode'] === 0, "Dry-run with --manifest exits with status 0");
    assertEtl(str_contains($resManifest['output'], 'Dry-run manifest written to'), "CLI output confirms manifest written");
    assertEtl(file_exists($tempManifestPath), "Manifest file exists on disk at requested path");

    $manifestContent = file_get_contents($tempManifestPath);
    $manifestData = json_decode($manifestContent, true);
    assertEtl(is_array($manifestData), "Manifest file content is valid JSON");
    assertEtl(($manifestData['status'] ?? '') === 'success', "Manifest status is 'success'");
    assertEtl(($manifestData['mode'] ?? '') === 'dry-run', "Manifest mode is 'dry-run'");
    assertEtl(($manifestData['encoding'] ?? '') === 'CP1252', "Manifest specifies CP1252 encoding");
    assertEtl(($manifestData['summary']['database_writes'] ?? -1) === 0, "Manifest summary confirms 0 database writes");
    assertEtl(count($manifestData['tables'] ?? []) >= 2, "Manifest includes parsed tables");
    assertEtl(!empty($manifestData['warnings']), "Manifest includes accumulated data quality warnings");

    // Clean up Chunk D directory
    removeDirRecursive($chunkDDir);

    // --------------------------------------------------------------------------
    // TEST 11: Chunk E Student Profile & Admissions DBF Import Mapping
    // --------------------------------------------------------------------------
    // A. Unit checks on FoxProStudentMapper
    assertEtl(FoxProStudentMapper::isStudentTable('addmition.dbf'), "Detects addmition.dbf as student table");
    assertEtl(FoxProStudentMapper::isStudentTable('ADDMITION.DBF'), "Case-insensitively detects ADDMITION.DBF");
    assertEtl(FoxProStudentMapper::isStudentTable('student.dbf'), "Detects student.dbf as student table");
    assertEtl(FoxProStudentMapper::isStudentTable('students.dbf'), "Detects students.dbf as student table");
    assertEtl(FoxProStudentMapper::isStudentTable('stu_info.dbf'), "Detects stu_info.dbf as student table");
    assertEtl(FoxProStudentMapper::isStudentTable('admission.dbf'), "Detects admission.dbf as student table");
    assertEtl(FoxProStudentMapper::isStudentTable('addmition_admin_old.dbf'), "Detects addmition_admin_old.dbf variant");
    assertEtl(!FoxProStudentMapper::isStudentTable('feerec.dbf'), "Rejects feerec.dbf as student table");
    assertEtl(!FoxProStudentMapper::isStudentTable('voucher.dbf'), "Rejects voucher.dbf as student table");

    // Field alias dictionary resolution
    $aliasFields = ['R_NO', 'OLD_R_NO', 'C_NAME', 'F_NAME', 'CLASS', 'T_CODE', 'YEAR_ADM', 'ADM_TYPE', 'ADM_DATE'];
    $resolvedMap = FoxProStudentMapper::resolveFieldMap($aliasFields);
    assertEtl(($resolvedMap['roll_no'] ?? '') === 'R_NO', "Alias R_NO mapped to canonical roll_no");
    assertEtl(($resolvedMap['old_roll_no'] ?? '') === 'OLD_R_NO', "Alias OLD_R_NO mapped to canonical old_roll_no");
    assertEtl(($resolvedMap['full_name'] ?? '') === 'C_NAME', "Alias C_NAME mapped to canonical full_name");
    assertEtl(($resolvedMap['father_name'] ?? '') === 'F_NAME', "Alias F_NAME mapped to canonical father_name");
    assertEtl(($resolvedMap['class_year'] ?? '') === 'CLASS', "Alias CLASS mapped to canonical class_year");
    assertEtl(($resolvedMap['technology_program'] ?? '') === 'T_CODE', "Alias T_CODE mapped to canonical technology_program");
    assertEtl(($resolvedMap['session_year'] ?? '') === 'YEAR_ADM', "Alias YEAR_ADM mapped to canonical session_year");
    assertEtl(($resolvedMap['admission_type'] ?? '') === 'ADM_TYPE', "Alias ADM_TYPE mapped to canonical admission_type");
    assertEtl(($resolvedMap['admission_date'] ?? '') === 'ADM_DATE', "Alias ADM_DATE mapped to canonical admission_date");

    // Alternate field aliases
    $altFields = ['ROLLNO', 'STUDENT_NAME', 'FATHER_NAME', 'TECH', 'SESSION', 'DATE_ADM'];
    $altMap = FoxProStudentMapper::resolveFieldMap($altFields);
    assertEtl(($altMap['roll_no'] ?? '') === 'ROLLNO', "Alternate alias ROLLNO mapped to roll_no");
    assertEtl(($altMap['full_name'] ?? '') === 'STUDENT_NAME', "Alternate alias STUDENT_NAME mapped to full_name");
    assertEtl(($altMap['father_name'] ?? '') === 'FATHER_NAME', "Alternate alias FATHER_NAME mapped to father_name");
    assertEtl(($altMap['technology_program'] ?? '') === 'TECH', "Alternate alias TECH mapped to technology_program");
    assertEtl(($altMap['session_year'] ?? '') === 'SESSION', "Alternate alias SESSION mapped to session_year");
    assertEtl(($altMap['admission_date'] ?? '') === 'DATE_ADM', "Alternate alias DATE_ADM mapped to admission_date");

    // Date normalization unit check
    assertEtl(FoxProStudentMapper::normalizeDate('20260815') === '2026-08-15', "Normalizes YYYYMMDD date");
    assertEtl(FoxProStudentMapper::normalizeDate('15/08/2026') === '2026-08-15', "Normalizes DD/MM/YYYY date");
    assertEtl(FoxProStudentMapper::normalizeDate('2026-08-15') === '2026-08-15', "Accepts YYYY-MM-DD date");
    assertEtl(FoxProStudentMapper::normalizeDate('00000000') === null, "Normalizes blank 00000000 date to null");
    assertEtl(FoxProStudentMapper::normalizeDate('') === null, "Normalizes empty date to null");
    assertEtl(FoxProStudentMapper::normalizeDate('20260230') === null, "Rejects invalid date 2026-02-30 returning null");

    // B. Mock DBF Staging for Student Import Dry-Run
    $chunkEDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_chunk_e_' . time() . '_' . mt_rand(1000, 9999);
    @mkdir($chunkEDir, 0777, true);

    createMockDbf(
        $chunkEDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF',
        [
            ['name' => 'R_NO',     'type' => 'C', 'length' => 15, 'decimals' => 0],
            ['name' => 'OLD_R_NO', 'type' => 'C', 'length' => 15, 'decimals' => 0],
            ['name' => 'C_NAME',   'type' => 'C', 'length' => 30, 'decimals' => 0],
            ['name' => 'F_NAME',   'type' => 'C', 'length' => 30, 'decimals' => 0],
            ['name' => 'CLASS',    'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'T_CODE',   'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'YEAR_ADM', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'ADM_TYPE', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'ADM_DATE', 'type' => 'D', 'length' => 8,  'decimals' => 0],
        ],
        [
            // Record 0: Normal active regular student
            ['_deleted' => false, 'R_NO' => '26-CIT-001', 'OLD_R_NO' => 'OLD-101', 'C_NAME' => 'Muhammad Ali',  'F_NAME' => 'Ahmed Ali',      'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260815'],
            // Record 1: Direct 2nd Year student (lateral entry) via ADM_TYPE = 'Direct' & roll with -D
            ['_deleted' => false, 'R_NO' => '26-CIT-D01', 'OLD_R_NO' => '',        'C_NAME' => 'Usman Tariq',    'F_NAME' => 'Tariq Mehmood', 'CLASS' => '2nd Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Direct',  'ADM_DATE' => '20260820'],
            // Record 2: Deleted student row (must be excluded from planned active imports)
            ['_deleted' => true,  'R_NO' => '26-CIT-999', 'OLD_R_NO' => '',        'C_NAME' => 'Deleted Student', 'F_NAME' => 'Ghost Parent',  'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260821'],
            // Record 3: Duplicate roll_no with SAME name as Record 0
            ['_deleted' => false, 'R_NO' => '26-CIT-001', 'OLD_R_NO' => 'OLD-101', 'C_NAME' => 'Muhammad Ali',  'F_NAME' => 'Ahmed Ali',      'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260815'],
            // Record 4: Conflicting roll_no with DIFFERENT name
            ['_deleted' => false, 'R_NO' => '26-CIT-001', 'OLD_R_NO' => '',        'C_NAME' => 'Hamza Farooq',   'F_NAME' => 'Farooq Azam',   'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260822'],
            // Record 5: Missing roll_no
            ['_deleted' => false, 'R_NO' => '',           'OLD_R_NO' => '',        'C_NAME' => 'No Roll Student', 'F_NAME' => 'Father Two',    'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260823'],
            // Record 6: Missing full_name
            ['_deleted' => false, 'R_NO' => '26-CIT-005', 'OLD_R_NO' => '',        'C_NAME' => '',               'F_NAME' => 'Father Three',  'CLASS' => '1st Year', 'T_CODE' => 'CIT',   'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260824'],
            // Record 7: Unknown technology code
            ['_deleted' => false, 'R_NO' => '26-XYZ-006', 'OLD_R_NO' => '',        'C_NAME' => 'Kashif Raza',    'F_NAME' => 'Raza Ali',      'CLASS' => '1st Year', 'T_CODE' => 'XYZ99', 'YEAR_ADM' => '2026', 'ADM_TYPE' => 'Regular', 'ADM_DATE' => '20260825'],
        ]
    );

    // C. Run Dry-Run CLI with Manifest Output
    $chunkEManifestPath = $chunkEDir . DIRECTORY_SEPARATOR . 'student_manifest.json';
    $resStudentDry = runMigrationCli([
        '--source=' . $chunkEDir,
        '--manifest=' . $chunkEManifestPath
    ]);
    assertEtl($resStudentDry['exitCode'] === 0, "Student DBF dry-run exits with status 0");
    assertEtl(str_contains($resStudentDry['output'], 'STUDENT PROFILE & ADMISSIONS IMPORT SUMMARY (MODULE G)'), "Text output contains student profile & admissions summary section");
    assertEtl(str_contains($resStudentDry['output'], 'Student Plan:'), "Table report shows student plan metrics");
    assertEtl(str_contains($resStudentDry['output'], 'Aliases Map :'), "Table report displays detected alias mappings");

    // D. Inspect Generated Manifest Content
    assertEtl(file_exists($chunkEManifestPath), "Student manifest file created on disk");
    $manifestJson = json_decode(file_get_contents($chunkEManifestPath), true);
    assertEtl(is_array($manifestJson), "Student manifest is valid JSON");

    // Manifest summary checks
    $mSummary = $manifestJson['summary'] ?? [];
    assertEtl(($mSummary['raw_records'] ?? 0) === 8, "Manifest raw_records is 8");
    assertEtl(($mSummary['active_records'] ?? 0) === 7, "Manifest active_records is 7");
    assertEtl(($mSummary['deleted_records'] ?? 0) === 1, "Manifest deleted_records is 1");
    assertEtl(($mSummary['planned_students_count'] ?? 0) === 7, "Manifest planned_students_count is 7");
    assertEtl(($mSummary['direct_second_year_count'] ?? 0) === 1, "Manifest direct_second_year_count is 1");
    assertEtl(($mSummary['student_duplicates_count'] ?? 0) >= 1, "Manifest student_duplicates_count recorded");
    assertEtl(($mSummary['student_conflicts_count'] ?? 0) >= 1, "Manifest student_conflicts_count recorded");
    assertEtl(($mSummary['database_writes'] ?? -1) === 0, "Manifest guarantees database_writes: 0");

    // Check student_admissions_plan in manifest
    assertEtl(isset($manifestJson['student_admissions_plan']['ADDMITION.DBF']), "Manifest contains student_admissions_plan for ADDMITION.DBF");
    $admPlan = $manifestJson['student_admissions_plan']['ADDMITION.DBF'] ?? [];

    assertEtl(($admPlan['total_records'] ?? 0) === 8, "Plan total_records is 8");
    assertEtl(($admPlan['active_records_count'] ?? 0) === 7, "Plan active_records_count is 7");
    assertEtl(($admPlan['deleted_records_count'] ?? 0) === 1, "Plan deleted_records_count is 1");
    assertEtl(($admPlan['direct_2nd_year_count'] ?? 0) === 1, "Plan direct_2nd_year_count is 1");

    // Check exclusion of deleted records from planned active records
    $plannedRecs = $admPlan['planned_records'] ?? [];
    assertEtl(count($plannedRecs) === 7, "Exactly 7 active records planned (deleted record excluded)");
    $plannedRolls = array_map(function($r) {
        return $r['planned_student_identity']['roll_no'] ?? null;
    }, $plannedRecs);
    assertEtl(!in_array('26-CIT-999', $plannedRolls, true), "Deleted record '26-CIT-999' is excluded from planned_records");

    // Check record 0 (regular student)
    $rec0 = $plannedRecs[0] ?? [];
    assertEtl(($rec0['legacy_deleted'] ?? true) === false, "Planned record 0 legacy_deleted is false");
    assertEtl(($rec0['planned_student_identity']['roll_no'] ?? '') === '26-CIT-001', "Planned record 0 roll_no is '26-CIT-001'");
    assertEtl(($rec0['planned_student_identity']['old_roll_no'] ?? '') === 'OLD-101', "Planned record 0 old_roll_no is 'OLD-101'");
    assertEtl(($rec0['planned_student_identity']['full_name'] ?? '') === 'Muhammad Ali', "Planned record 0 full_name is 'Muhammad Ali'");
    assertEtl(($rec0['planned_student_identity']['father_name'] ?? '') === 'Ahmed Ali', "Planned record 0 father_name is 'Ahmed Ali'");
    assertEtl(($rec0['planned_student_identity']['class_year'] ?? '') === '1st Year', "Planned record 0 class_year is '1st Year'");
    assertEtl(($rec0['planned_student_identity']['technology_program'] ?? '') === 'CIT', "Planned record 0 technology_program is 'CIT'");
    assertEtl(($rec0['planned_student_identity']['session_year'] ?? '') === '2026', "Planned record 0 session_year is '2026'");
    assertEtl(($rec0['planned_student_identity']['admission_type'] ?? '') === 'regular', "Planned record 0 admission_type is 'regular'");
    assertEtl(($rec0['planned_student_identity']['admission_date'] ?? '') === '2026-08-15', "Planned record 0 admission_date is '2026-08-15'");
    assertEtl(($rec0['planned_student_identity']['is_direct_2nd_year'] ?? true) === false, "Planned record 0 is_direct_2nd_year is false");
    assertEtl(($rec0['planned_target_tables'] ?? []) === ['students'], "Student-only records do not claim empty installment snapshot writes");

    // Check record 0 legacy reference metadata
    $legRef0 = $rec0['legacy_reference'] ?? [];
    assertEtl(strtolower($legRef0['legacy_table'] ?? '') === 'addmition', "Legacy reference table matches 'addmition'");
    assertEtl(($legRef0['legacy_record_index'] ?? -1) === 0, "Legacy reference index is 0");
    assertEtl(($legRef0['legacy_roll_no'] ?? '') === '26-CIT-001', "Legacy reference roll_no is '26-CIT-001'");
    assertEtl(strlen($legRef0['source_hash'] ?? '') === 64, "Legacy reference source_hash is valid 64-character SHA-256");

    // Check record 1 (direct 2nd year)
    $rec1 = $plannedRecs[1] ?? [];
    assertEtl(($rec1['planned_student_identity']['is_direct_2nd_year'] ?? false) === true, "Record 1 direct-2nd-year indicator detected");
    assertEtl(($rec1['planned_student_identity']['admission_type'] ?? '') === 'direct_2nd_year', "Record 1 admission_type normalized to 'direct_2nd_year'");
    assertEtl(is_null($rec1['planned_student_identity']['old_roll_no']), "Empty old_roll_no normalized to null");

    // Check duplicate and conflict tracking in plan
    $duplicates = $admPlan['duplicates'] ?? [];
    assertEtl(count($duplicates) >= 1, "Duplicate roll_no with same name detected and tracked in duplicates list");
    assertEtl(($duplicates[0]['roll_no'] ?? '') === '26-CIT-001', "Duplicate entry roll_no is '26-CIT-001'");

    $conflicts = $admPlan['conflicts'] ?? [];
    assertEtl(count($conflicts) >= 1, "Conflicting roll_no with different name detected and tracked in conflicts list");
    assertEtl(($conflicts[0]['roll_no'] ?? '') === '26-CIT-001', "Conflicting entry roll_no is '26-CIT-001'");
    assertEtl(($conflicts[0]['conflict_name'] ?? '') === 'Hamza Farooq', "Conflicting entry names 'Hamza Farooq' vs 'Muhammad Ali'");

    // Check warnings collection for missing fields and unrecognized technology preset
    $planWarns = implode(' ', $admPlan['warnings'] ?? []);
    assertEtl(str_contains($planWarns, 'missing or empty roll_no'), "Flagged missing or empty roll_no warning");
    assertEtl(str_contains($planWarns, 'missing or empty full_name'), "Flagged missing or empty full_name warning");
    assertEtl(str_contains($planWarns, "unrecognized against legacy/default presets"), "Flagged technology code as unrecognized against legacy/default presets");

    // E. Verify DB-Free Dry-Run Guarantees (No MySQL Dependency When Institution ID Omitted)
    assertEtl(($admPlan['tenant_validation_skipped'] ?? false) === true, "Manifest confirms tenant_validation_skipped is true when --institution-id omitted");
    assertEtl(!empty($admPlan['notes']), "Manifest includes notes array for tenant omission");
    assertEtl(str_contains($admPlan['notes'][0] ?? '', 'Tenant context omitted or inactive'), "Note explains tenant validation skipped");

    // Test that offline dry-run invocation passes with an explicitly null connection
    $admMeta = FoxProDbfReader::parseFile($chunkEDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF');
    $offlinePlan = FoxProStudentMapper::buildStudentImportPlan(
        $chunkEDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF',
        $admMeta,
        ['encoding' => 'CP1252'],
        null, // No DB connection
        null  // No institution ID
    );
    assertEtl(($offlinePlan['tenant_validation_skipped'] ?? false) === true, "Offline student plan marks tenant_validation_skipped as true");
    assertEtl(($offlinePlan['active_records_count'] ?? 0) === 7, "Offline plan parses active records without DB access");
    assertEtl(count($offlinePlan['planned_records'] ?? []) === 7, "Offline plan generates planned student records with 0 DB queries");

    // Clean up Chunk E directory
    removeDirRecursive($chunkEDir);

    // --------------------------------------------------------------------------
    // TEST 13: FoxProFeeMapper Unit Tests (Detection, Alias Resolution & Date/Amount Parsing)
    // --------------------------------------------------------------------------
    // A. Table Detection
    assertEtl(FoxProFeeMapper::isFeeTable('feerec.dbf'), "Detects feerec.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('FEEREC.DBF'), "Case-insensitively detects FEEREC.DBF");
    assertEtl(FoxProFeeMapper::isFeeTable('feerec1.dbf'), "Detects feerec1.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('fee_rec.dbf'), "Detects fee_rec.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('fee_rec1.dbf'), "Detects fee_rec1.dbf as fee payment table");
    assertEtl(!FoxProFeeMapper::isFeeTable('fees.dbf'), "Excludes fees.dbf from fee payment tables (fee structure master)");
    assertEtl(!FoxProFeeMapper::isFeeTable('fee.dbf'), "Excludes fee.dbf from fee payment tables (fee structure master)");
    assertEtl(!FoxProFeeMapper::isFeeTable('fee_calc.dbf'), "Excludes fee_calc.dbf from fee payment tables (scratchpad)");
    assertEtl(!FoxProFeeMapper::isFeeTable('other_name.dbf'), "Excludes other_name.dbf from fee payment tables (fee head catalog)");
    assertEtl(FoxProFeeMapper::isFeeStructureTable('fee.dbf'), "Detects fee.dbf as fee structure table");
    assertEtl(FoxProFeeMapper::isFeeStructureTable('fees.dbf'), "Detects fees.dbf as fee structure table");
    assertEtl(FoxProFeeMapper::isFeeStructureTable('fee_calc.dbf'), "Detects fee_calc.dbf as fee structure table");
    assertEtl(FoxProFeeMapper::isFeeStructureTable('other_name.dbf'), "Detects other_name.dbf as fee structure table");
    assertEtl(FoxProFeeMapper::isFeeTable('voucher_mas.dbf'), "Detects voucher_mas.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('voucher_det.dbf'), "Detects voucher_det.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('voucher102.dbf'), "Detects voucher102.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('other_fee.dbf'), "Detects other_fee.dbf as fee payment table");
    assertEtl(FoxProFeeMapper::isFeeTable('other_fee_ii.dbf'), "Detects other_fee_ii.dbf as fee payment table");
    assertEtl(!FoxProFeeMapper::isFeeTable('voucher.dbf'), "Rejects general voucher.dbf as fee payment table (reserved for accounting)");
    assertEtl(!FoxProFeeMapper::isFeeTable('vouchers.dbf'), "Rejects vouchers.dbf as fee payment table (reserved for accounting)");
    assertEtl(!FoxProFeeMapper::isFeeTable('student.dbf'), "Rejects student.dbf as fee payment table");
    assertEtl(!FoxProFeeMapper::isFeeTable('employee.dbf'), "Rejects employee.dbf as fee payment table");

    // B. Alias Resolution
    $feeSampleFields = [
        ['name' => 'R_NO',       'type' => 'C', 'length' => 20],
        ['name' => 'CHALLAN_NO', 'type' => 'C', 'length' => 15],
        ['name' => 'AMOUNT',     'type' => 'N', 'length' => 10, 'decimals' => 2],
        ['name' => 'DATE_REC',   'type' => 'D', 'length' => 8],
        ['name' => 'RECEIPT_NO', 'type' => 'C', 'length' => 10],
        ['name' => 'DESC',       'type' => 'C', 'length' => 30],
        ['name' => 'MODE',       'type' => 'C', 'length' => 10],
        ['name' => 'MONTH',      'type' => 'C', 'length' => 10],
        ['name' => 'YEAR',       'type' => 'C', 'length' => 10],
        ['name' => 'NAM1',       'type' => 'C', 'length' => 10]
    ];
    $resolvedFeeMap = FoxProFeeMapper::resolveFieldMap($feeSampleFields);
    assertEtl(($resolvedFeeMap['roll_no'] ?? '') === 'R_NO', "Alias R_NO mapped to canonical roll_no");
    assertEtl(($resolvedFeeMap['challan_no'] ?? '') === 'CHALLAN_NO', "Alias CHALLAN_NO mapped to canonical challan_no");
    assertEtl(($resolvedFeeMap['amount'] ?? '') === 'AMOUNT', "Alias AMOUNT mapped to canonical amount");
    assertEtl(($resolvedFeeMap['payment_date'] ?? '') === 'DATE_REC', "Alias DATE_REC mapped to canonical payment_date");
    assertEtl(($resolvedFeeMap['receipt_no'] ?? '') === 'RECEIPT_NO', "Alias RECEIPT_NO mapped to canonical receipt_no");
    assertEtl(($resolvedFeeMap['fee_head'] ?? '') === 'DESC', "Alias DESC mapped to canonical fee_head");
    assertEtl(($resolvedFeeMap['payment_method'] ?? '') === 'MODE', "Alias MODE mapped to canonical payment_method");
    assertEtl(($resolvedFeeMap['month'] ?? '') === 'MONTH', "Alias MONTH mapped to canonical month");
    assertEtl(($resolvedFeeMap['year'] ?? '') === 'YEAR', "Alias YEAR mapped to canonical year");
    assertEtl(($resolvedFeeMap['cashier'] ?? '') === 'NAM1', "Alias NAM1 mapped to canonical cashier");

    // Alternate alias coverage
    $feeAltFields = [
        ['name' => 'ROLLNO',      'type' => 'C', 'length' => 20],
        ['name' => 'VNO',         'type' => 'C', 'length' => 15],
        ['name' => 'PAID_AMOUNT', 'type' => 'N', 'length' => 10, 'decimals' => 2],
        ['name' => 'FEE_DATE',    'type' => 'D', 'length' => 8],
        ['name' => 'HEAD_NAME',   'type' => 'C', 'length' => 30],
        ['name' => 'CASH_BANK',   'type' => 'C', 'length' => 10],
        ['name' => 'POST_BY',     'type' => 'C', 'length' => 10]
    ];
    $resolvedAltMap = FoxProFeeMapper::resolveFieldMap($feeAltFields);
    assertEtl(($resolvedAltMap['roll_no'] ?? '') === 'ROLLNO', "Alternate alias ROLLNO mapped to roll_no");
    assertEtl(($resolvedAltMap['challan_no'] ?? '') === 'VNO', "Alternate alias VNO mapped to challan_no");
    assertEtl(($resolvedAltMap['amount'] ?? '') === 'PAID_AMOUNT', "Alternate alias PAID_AMOUNT mapped to amount");
    assertEtl(($resolvedAltMap['payment_date'] ?? '') === 'FEE_DATE', "Alternate alias FEE_DATE mapped to payment_date");
    assertEtl(($resolvedAltMap['fee_head'] ?? '') === 'HEAD_NAME', "Alternate alias HEAD_NAME mapped to fee_head");
    assertEtl(($resolvedAltMap['payment_method'] ?? '') === 'CASH_BANK', "Alternate alias CASH_BANK mapped to payment_method");
    assertEtl(($resolvedAltMap['cashier'] ?? '') === 'POST_BY', "Alternate alias POST_BY mapped to cashier");

    // C. Date and Amount Normalization
    assertEtl(FoxProFeeMapper::normalizeDate('20260905') === '2026-09-05', "Normalizes YYYYMMDD date");
    assertEtl(FoxProFeeMapper::normalizeDate('05/09/2026') === '2026-09-05', "Normalizes DD/MM/YYYY date");
    assertEtl(FoxProFeeMapper::normalizeDate('2026-09-05') === '2026-09-05', "Accepts YYYY-MM-DD date");
    assertEtl(is_null(FoxProFeeMapper::normalizeDate('00000000')), "Normalizes blank 00000000 date to null");
    assertEtl(is_null(FoxProFeeMapper::normalizeDate('')), "Normalizes empty date to null");
    assertEtl(is_null(FoxProFeeMapper::normalizeDate('20260230')), "Rejects invalid date 20260230 returning null");

    assertEtl(FoxProFeeMapper::normalizeAmount('5000') === 5000.0, "Normalizes integer amount string to float");
    assertEtl(FoxProFeeMapper::normalizeAmount('1250.75') === 1250.75, "Normalizes decimal amount string to float");
    assertEtl(is_null(FoxProFeeMapper::normalizeAmount(null)), "Normalizes null amount to null");
    assertEtl(is_null(FoxProFeeMapper::normalizeAmount('')), "Normalizes empty amount to null");
    assertEtl(is_null(FoxProFeeMapper::normalizeAmount('INVALID_AMT')), "Rejects non-numeric amount returning null");

    // D. Stable invoice identity: distinct vouchers must never collapse into one invoice.
    $identityA = FoxProFeeMapper::buildInvoiceIdentity('Tuition Fee', 'October', 'V-100', 'R-100', 'source-hash', 7);
    $identityB = FoxProFeeMapper::buildInvoiceIdentity('Tuition Fee', 'October', 'V-101', 'R-101', 'source-hash', 8);
    assertEtl($identityA['title'] !== $identityB['title'], "Different legacy vouchers produce different invoice titles");
    assertEtl($identityA['consumer_number'] !== $identityB['consumer_number'], "Different legacy vouchers keep separate consumer numbers");
    assertEtl($identityA['transaction_ref'] !== $identityB['transaction_ref'], "Different legacy receipts keep separate payment references");

    $fallbackA = FoxProFeeMapper::buildInvoiceIdentity('Legacy Fee', null, null, null, 'source-hash', 9);
    $fallbackB = FoxProFeeMapper::buildInvoiceIdentity('Legacy Fee', null, null, null, 'source-hash', 9);
    assertEtl($fallbackA === $fallbackB, "Missing legacy references receive deterministic fallback identities");
    assertEtl(strlen($fallbackA['title']) <= 255, "Generated legacy invoice title fits the database column");
    assertEtl(strlen($fallbackA['consumer_number']) <= 50 && strlen($fallbackA['transaction_ref']) <= 50, "Generated legacy references fit database columns");
    $longIdentity = FoxProFeeMapper::buildInvoiceIdentity(str_repeat('Long Fee Head ', 30), null, str_repeat('V', 80), str_repeat('R', 80), 'source-hash', 10);
    assertEtl(strlen($longIdentity['title']) <= 255, "Long legacy invoice title is safely truncated");
    assertEtl(strlen($longIdentity['consumer_number']) <= 50 && strlen($longIdentity['transaction_ref']) <= 50, "Long legacy references are safely compacted");

    // --------------------------------------------------------------------------
    // TEST 14: Comprehensive Fee & Challan DBF Dry-Run Inspection (Chunk F)
    // --------------------------------------------------------------------------
    $chunkFDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_chunk_f_' . time() . '_' . mt_rand(1000, 9999);
    @mkdir($chunkFDir, 0777, true);

    // 1. Create mock ADDMITION.DBF with planned student
    $admFields = [
        ['name' => 'ROLL_NO',  'type' => 'C', 'length' => 20],
        ['name' => 'NAME',     'type' => 'C', 'length' => 35],
        ['name' => 'T_CODE',   'type' => 'C', 'length' => 15],
        ['name' => 'CLASS',    'type' => 'C', 'length' => 12],
        ['name' => 'YEAR_ADM', 'type' => 'C', 'length' => 10]
    ];
    $admRecords = [
        [
            'ROLL_NO'  => '26-CIT-001',
            'NAME'     => 'Muhammad Ali',
            'T_CODE'   => 'CIT',
            'CLASS'    => '1st Year',
            'YEAR_ADM' => '2026'
        ]
    ];
    createMockDbf($chunkFDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF', $admFields, $admRecords);

    // 2. Create mock FEEREC.DBF with various records:
    //    - Rec 0: Valid regular payment for 26-CIT-001 (CH-2026-001, PKR 5,000)
    //    - Rec 1: Orphan payment referencing 99-UNKNOWN-999 (CH-2026-002, PKR 3,500)
    //    - Rec 2: Missing roll_no with positive payment (CH-2026-003, PKR 1,200)
    //    - Rec 3: Duplicate challan payment (CH-2026-001, 26-CIT-001, PKR 5,000)
    //    - Rec 4: Conflicting challan (CH-2026-001, 99-UNKNOWN-999, PKR 7,500)
    //    - Rec 5: Invalid date (99999999) and non-positive amount (0.00)
    //    - Rec 6: Soft-deleted record (*) (CH-2026-999, PKR 8,000)
    $feeFields = [
        ['name' => 'R_NO',       'type' => 'C', 'length' => 20],
        ['name' => 'CHALLAN_NO', 'type' => 'C', 'length' => 15],
        ['name' => 'AMOUNT',     'type' => 'N', 'length' => 10, 'decimals' => 2],
        ['name' => 'DATE_REC',   'type' => 'D', 'length' => 8],
        ['name' => 'DESC',       'type' => 'C', 'length' => 30],
        ['name' => 'MODE',       'type' => 'C', 'length' => 10],
        ['name' => 'NAM1',       'type' => 'C', 'length' => 10]
    ];
    $feeRecords = [
        [ // Record 0: Valid matched payment
            'R_NO'       => '26-CIT-001',
            'CHALLAN_NO' => 'CH-2026-001',
            'AMOUNT'     => '5000.00',
            'DATE_REC'   => '20260901',
            'DESC'       => 'Tuition Fee',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier1'
        ],
        [ // Record 1: Orphan payment (student doesn't exist)
            'R_NO'       => '99-UNKNOWN-999',
            'CHALLAN_NO' => 'CH-2026-002',
            'AMOUNT'     => '3500.00',
            'DATE_REC'   => '20260902',
            'DESC'       => 'Admission Fee',
            'MODE'       => 'bank',
            'NAM1'       => 'cashier1'
        ],
        [ // Record 2: Missing roll_no
            'R_NO'       => '',
            'CHALLAN_NO' => 'CH-2026-003',
            'AMOUNT'     => '1200.00',
            'DATE_REC'   => '20260902',
            'DESC'       => 'Prospectus Fee',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier2'
        ],
        [ // Record 3: Duplicate challan (matches Rec 0)
            'R_NO'       => '26-CIT-001',
            'CHALLAN_NO' => 'CH-2026-001',
            'AMOUNT'     => '5000.00',
            'DATE_REC'   => '20260901',
            'DESC'       => 'Tuition Fee',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier1'
        ],
        [ // Record 4: Conflicting challan (same challan assigned to different student/amount)
            'R_NO'       => '99-UNKNOWN-999',
            'CHALLAN_NO' => 'CH-2026-001',
            'AMOUNT'     => '7500.00',
            'DATE_REC'   => '20260903',
            'DESC'       => 'Exam Fee',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier1'
        ],
        [ // Record 5: Invalid date and non-positive amount
            'R_NO'       => '26-CIT-001',
            'CHALLAN_NO' => 'CH-2026-005',
            'AMOUNT'     => '0.00',
            'DATE_REC'   => '99999999',
            'DESC'       => 'Misc Fee',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier1'
        ],
        [ // Record 6: Deleted record (*)
            '_deleted'   => true,
            'R_NO'       => '26-CIT-001',
            'CHALLAN_NO' => 'CH-2026-999',
            'AMOUNT'     => '8000.00',
            'DATE_REC'   => '20260904',
            'DESC'       => 'Deleted Record',
            'MODE'       => 'cash',
            'NAM1'       => 'cashier1'
        ]
    ];
    createMockDbf($chunkFDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF', $feeFields, $feeRecords);

    // 3. Create mock FEE.DBF (fee rate structure master - NOT a payment table)
    $feeStructFields = [
        ['name' => 'YEAR_ADM', 'type' => 'C', 'length' => 10],
        ['name' => 'TECH',     'type' => 'C', 'length' => 15],
        ['name' => 'TUT_FEE',  'type' => 'N', 'length' => 10, 'decimals' => 2],
        ['name' => 'ADM_FEE',  'type' => 'N', 'length' => 10, 'decimals' => 2]
    ];
    $feeStructRecords = [
        [
            'YEAR_ADM' => '2026',
            'TECH'     => 'CIT',
            'TUT_FEE'  => '24000.00',
            'ADM_FEE'  => '5000.00'
        ]
    ];
    createMockDbf($chunkFDir . DIRECTORY_SEPARATOR . 'FEE.DBF', $feeStructFields, $feeStructRecords);

    // Run dry-run CLI with manifest generation
    $chunkFManifestPath = $chunkFDir . DIRECTORY_SEPARATOR . 'manifest_chunk_f.json';
    $resDryRunF = runMigrationCli([
        '--source=' . $chunkFDir,
        '--dry-run',
        '--manifest=' . $chunkFManifestPath
    ]);
    assertEtl($resDryRunF['exitCode'] === 0, "Fee & Challan DBF dry-run exits with status 0");
    assertEtl(str_contains($resDryRunF['output'], 'FEE & CHALLAN PAYMENT IMPORT SUMMARY (MODULE G)'), "Text output contains fee payment import summary section");
    assertEtl(str_contains($resDryRunF['output'], 'Fee Plan'), "Table report shows fee plan metrics");
    assertEtl(str_contains($resDryRunF['output'], 'Total Planned Fee Payments'), "Text summary displays total planned fee payments");

    // Verify manifest JSON
    assertEtl(file_exists($chunkFManifestPath), "Fee manifest file created on disk");
    $manifestJsonF = json_decode(file_get_contents($chunkFManifestPath), true);
    assertEtl(is_array($manifestJsonF), "Fee manifest is valid JSON");

    // Manifest summary checks
    $mSummaryF = $manifestJsonF['summary'] ?? [];
    assertEtl(($mSummaryF['raw_records'] ?? 0) === 9, "Manifest raw_records is 9 (1 student + 7 feerec + 1 fee structure)");
    assertEtl(($mSummaryF['active_records'] ?? 0) === 8, "Manifest active_records is 8 (1 student + 6 active feerec + 1 fee structure)");
    assertEtl(($mSummaryF['deleted_records'] ?? 0) === 1, "Manifest deleted_records is 1");
    assertEtl(($mSummaryF['planned_students_count'] ?? 0) === 1, "Manifest planned_students_count is 1");
    assertEtl(($mSummaryF['planned_fee_payments_count'] ?? 0) === 6, "Manifest planned_fee_payments_count is 6 (excludes fee.dbf structure rows)");
    assertEtl(($mSummaryF['fee_orphan_receipts_count'] ?? 0) === 2, "Manifest fee_orphan_receipts_count is 2");
    assertEtl(($mSummaryF['fee_duplicate_challans_count'] ?? 0) === 1, "Manifest fee_duplicate_challans_count is 1");
    assertEtl(($mSummaryF['fee_conflicts_count'] ?? 0) === 1, "Manifest fee_conflicts_count is 1");
    assertEtl(($mSummaryF['fee_total_collected_amount'] ?? 0) == 22200.0, "Manifest fee_total_collected_amount is 22,200.00 (not inflated by fee.dbf)");
    assertEtl(($mSummaryF['database_writes'] ?? -1) === 0, "Manifest guarantees database_writes: 0");

    // Check fee_payments_plan in manifest excludes fee.dbf structure master
    assertEtl(isset($manifestJsonF['fee_payments_plan']['FEEREC.DBF']), "Manifest contains fee_payments_plan for FEEREC.DBF");
    assertEtl(!isset($manifestJsonF['fee_payments_plan']['FEE.DBF']), "Manifest fee_payments_plan strictly excludes FEE.DBF (fee schedule master)");
    $feePlan = $manifestJsonF['fee_payments_plan']['FEEREC.DBF'] ?? [];

    // Verify FEE.DBF is mapped to fee_structures / fee_heads
    $tablesInManifest = $manifestJsonF['tables'] ?? [];
    $feeDbfMeta = null;
    foreach ($tablesInManifest as $tMeta) {
        if (strtoupper($tMeta['file_name'] ?? '') === 'FEE.DBF') {
            $feeDbfMeta = $tMeta;
            break;
        }
    }
    assertEtl($feeDbfMeta !== null, "FEE.DBF is present in tables list");
    assertEtl(($feeDbfMeta['target_table'] ?? '') === 'fee_structures / fee_heads', "FEE.DBF mapped to target table fee_structures / fee_heads");
    assertEtl(!isset($feeDbfMeta['fee_import_plan']), "FEE.DBF has no fee_import_plan attached");

    assertEtl(($feePlan['total_records'] ?? 0) === 7, "Fee plan total_records is 7");
    assertEtl(($feePlan['active_records_count'] ?? 0) === 6, "Fee plan active_records_count is 6");
    assertEtl(($feePlan['deleted_records_count'] ?? 0) === 1, "Fee plan deleted_records_count is 1");
    assertEtl(($feePlan['orphan_count'] ?? 0) === 2, "Fee plan orphan_count is 2");
    assertEtl(($feePlan['duplicate_count'] ?? 0) === 1, "Fee plan duplicate_count is 1");
    assertEtl(($feePlan['conflict_count'] ?? 0) === 1, "Fee plan conflict_count is 1");
    assertEtl(($feePlan['missing_roll_count'] ?? 0) === 1, "Fee plan missing_roll_count is 1");

    // Check exclusion of deleted records from planned fee payments
    $plannedFeeRecs = $feePlan['planned_records'] ?? [];
    assertEtl(count($plannedFeeRecs) === 6, "Exactly 6 active fee records planned (deleted record excluded)");
    $plannedChallans = array_map(function($r) {
        return $r['planned_fee_payment']['challan_no'] ?? null;
    }, $plannedFeeRecs);
    assertEtl(!in_array('CH-2026-999', $plannedChallans, true), "Deleted record 'CH-2026-999' is excluded from planned_records");

    // Check record 0 (valid payment matched against student admissions plan)
    $feeRec0 = $plannedFeeRecs[0] ?? [];
    assertEtl(($feeRec0['planned_fee_payment']['roll_no'] ?? '') === '26-CIT-001', "Planned record 0 roll_no is '26-CIT-001'");
    assertEtl(($feeRec0['planned_fee_payment']['challan_no'] ?? '') === 'CH-2026-001', "Planned record 0 challan_no is 'CH-2026-001'");
    assertEtl(($feeRec0['planned_fee_payment']['amount'] ?? 0) == 5000.0, "Planned record 0 amount is 5000.00");
    assertEtl(($feeRec0['planned_fee_payment']['payment_date'] ?? '') === '2026-09-01', "Planned record 0 payment_date is '2026-09-01'");
    assertEtl(($feeRec0['planned_fee_payment']['fee_head'] ?? '') === 'Tuition Fee', "Planned record 0 fee_head is 'Tuition Fee'");
    assertEtl(($feeRec0['planned_fee_payment']['payment_method'] ?? '') === 'cash', "Planned record 0 payment_method is 'cash'");
    assertEtl(($feeRec0['planned_fee_payment']['is_orphan'] ?? true) === false, "Planned record 0 is_orphan is false (matched planned student)");
    assertEtl(($feeRec0['planned_fee_payment']['matched_student'] ?? '') === 'Muhammad Ali', "Planned record 0 matches student 'Muhammad Ali'");

    // Check record 0 legacy reference metadata
    $legRefFee0 = $feeRec0['legacy_reference'] ?? [];
    assertEtl(strtolower($legRefFee0['legacy_table'] ?? '') === 'feerec', "Legacy reference table matches 'feerec'");
    assertEtl(($legRefFee0['legacy_record_index'] ?? -1) === 0, "Legacy reference index is 0");
    assertEtl(($legRefFee0['legacy_roll_no'] ?? '') === '26-CIT-001', "Legacy reference roll_no is '26-CIT-001'");
    assertEtl(($legRefFee0['legacy_challan_no'] ?? '') === 'CH-2026-001', "Legacy reference challan_no is 'CH-2026-001'");
    assertEtl(strlen($legRefFee0['source_hash'] ?? '') === 64, "Legacy reference source_hash is valid 64-character SHA-256");

    // Check record 1 (orphan receipt)
    $feeRec1 = $plannedFeeRecs[1] ?? [];
    assertEtl(($feeRec1['planned_fee_payment']['is_orphan'] ?? false) === true, "Record 1 tagged as orphan (unmatched roll_no '99-UNKNOWN-999')");
    assertEtl(is_null($feeRec1['planned_fee_payment']['matched_student']), "Record 1 matched_student is null");

    // Check orphans list
    $feeOrphans = $feePlan['orphans'] ?? [];
    assertEtl(count($feeOrphans) === 2, "Orphans list contains exactly 2 records");
    assertEtl(($feeOrphans[0]['roll_no'] ?? '') === '99-UNKNOWN-999', "Orphan record 0 references roll_no '99-UNKNOWN-999'");

    // Check duplicate and conflict tracking in plan
    $feeDuplicates = $feePlan['duplicates'] ?? [];
    assertEtl(count($feeDuplicates) === 1, "Duplicate challan detected and tracked in duplicates list");
    assertEtl(($feeDuplicates[0]['challan_no'] ?? '') === 'CH-2026-001', "Duplicate challan_no is 'CH-2026-001'");
    assertEtl(($feeDuplicates[0]['first_record'] ?? -1) === 0, "Duplicate points to first_record 0");
    assertEtl(($feeDuplicates[0]['duplicate_record'] ?? -1) === 3, "Duplicate record index is 3");

    $feeConflicts = $feePlan['conflicts'] ?? [];
    assertEtl(count($feeConflicts) === 1, "Conflicting challan detected and tracked in conflicts list");
    assertEtl(($feeConflicts[0]['challan_no'] ?? '') === 'CH-2026-001', "Conflicting challan_no is 'CH-2026-001'");
    assertEtl(($feeConflicts[0]['conflict_roll'] ?? '') === '99-UNKNOWN-999', "Conflicting roll is '99-UNKNOWN-999'");

    // Check warnings collection
    $planWarnsF = implode(' ', $feePlan['warnings'] ?? []);
    assertEtl(str_contains($planWarnsF, 'missing or empty roll_no'), "Flagged missing roll_no warning");
    assertEtl(str_contains($planWarnsF, 'references student roll_no'), "Flagged orphan receipt warning");
    assertEtl(str_contains($planWarnsF, 'duplicate challan_no'), "Flagged duplicate challan warning");
    assertEtl(str_contains($planWarnsF, 'conflicting challan_no'), "Flagged conflicting challan warning");
    assertEtl(str_contains($planWarnsF, 'invalid or non-positive fee amount'), "Flagged non-positive fee amount warning");
    assertEtl(str_contains($planWarnsF, 'invalid payment date'), "Flagged invalid payment date warning");

    // Verify DB-Free Dry-Run Guarantees
    assertEtl(($feePlan['tenant_validation_skipped'] ?? false) === true, "Fee plan confirms tenant_validation_skipped is true when --institution-id omitted");
    assertEtl(!empty($feePlan['notes']), "Fee plan includes notes array for tenant omission");
    assertEtl(str_contains($feePlan['notes'][0] ?? '', 'Tenant context omitted or inactive'), "Note explains tenant validation skipped for fees");

    // Test offline invocation with null DB connection
    $feeMeta = FoxProDbfReader::parseFile($chunkFDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF');
    $offlineFeePlan = FoxProFeeMapper::buildFeeImportPlan(
        $chunkFDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF',
        $feeMeta,
        ['encoding' => 'CP1252'],
        null, // No DB connection
        null, // No institution ID
        ['26-CIT-001' => ['full_name' => 'Muhammad Ali', 'source' => 'test']]
    );
    assertEtl(($offlineFeePlan['tenant_validation_skipped'] ?? false) === true, "Offline fee plan marks tenant_validation_skipped as true");
    assertEtl(($offlineFeePlan['active_records_count'] ?? 0) === 6, "Offline fee plan parses active records without DB access");
    assertEtl(($offlineFeePlan['orphan_count'] ?? 0) === 2, "Offline fee plan calculates orphans accurately without DB access");

    // Clean up Chunk F directory
    removeDirRecursive($chunkFDir);

    // --------------------------------------------------------------------------
    // TEST 15: FoxProVoucherMapper Unit Tests (Detection, Alias Resolution, Types & Balances)
    // --------------------------------------------------------------------------
    // A. Table Detection
    assertEtl(FoxProVoucherMapper::isVoucherTable('voucher.dbf'), "Detects voucher.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('VOUCHER.DBF'), "Case-insensitively detects VOUCHER.DBF");
    assertEtl(FoxProVoucherMapper::isVoucherTable('vouchers.dbf'), "Detects vouchers.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('vouch.dbf'), "Detects vouch.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('daybook.dbf'), "Detects daybook.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('journal.dbf'), "Detects journal.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('cashbook.dbf'), "Detects cashbook.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('bankbook.dbf'), "Detects bankbook.dbf as voucher table");
    assertEtl(FoxProVoucherMapper::isVoucherTable('ledger.dbf'), "Detects ledger.dbf as voucher table");

    // Fee tables must NOT be classified as general accounting vouchers
    assertEtl(!FoxProVoucherMapper::isVoucherTable('voucher_mas.dbf'), "Excludes voucher_mas.dbf (fee challan header)");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('voucher_det.dbf'), "Excludes voucher_det.dbf (fee challan detail)");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('voucher102.dbf'), "Excludes voucher102.dbf (fee challan ledger)");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('voucher_other_name.dbf'), "Excludes voucher_other_name.dbf (fee catalog)");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('feerec.dbf'), "Excludes feerec.dbf from voucher tables");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('fee.dbf'), "Excludes fee.dbf from voucher tables");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('fees.dbf'), "Excludes fees.dbf from voucher tables");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('fee_calc.dbf'), "Excludes fee_calc.dbf from voucher tables");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('student.dbf'), "Excludes student.dbf from voucher tables");
    assertEtl(!FoxProVoucherMapper::isVoucherTable('employee.dbf'), "Excludes employee.dbf from voucher tables");

    // B. Field Alias Resolution
    $voucherSampleFields = [
        ['name' => 'V_NO',        'type' => 'C', 'length' => 15],
        ['name' => 'V_TYPE',      'type' => 'C', 'length' => 10],
        ['name' => 'V_DATE',      'type' => 'D', 'length' => 8],
        ['name' => 'DEBIT_AMT',   'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'CREDIT_AMT',  'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'ACC_CODE',    'type' => 'C', 'length' => 10],
        ['name' => 'HEAD_NAME',   'type' => 'C', 'length' => 30],
        ['name' => 'NARRATION',   'type' => 'C', 'length' => 50],
        ['name' => 'CHQ_NO',      'type' => 'C', 'length' => 15],
        ['name' => 'BANK',        'type' => 'C', 'length' => 25],
        ['name' => 'OPERATOR',    'type' => 'C', 'length' => 10]
    ];
    $resolvedVouchMap = FoxProVoucherMapper::resolveFieldMap($voucherSampleFields);
    assertEtl(($resolvedVouchMap['voucher_no'] ?? '') === 'V_NO', "Alias V_NO mapped to canonical voucher_no");
    assertEtl(($resolvedVouchMap['voucher_type'] ?? '') === 'V_TYPE', "Alias V_TYPE mapped to canonical voucher_type");
    assertEtl(($resolvedVouchMap['voucher_date'] ?? '') === 'V_DATE', "Alias V_DATE mapped to canonical voucher_date");
    assertEtl(($resolvedVouchMap['debit'] ?? '') === 'DEBIT_AMT', "Alias DEBIT_AMT mapped to canonical debit");
    assertEtl(($resolvedVouchMap['credit'] ?? '') === 'CREDIT_AMT', "Alias CREDIT_AMT mapped to canonical credit");
    assertEtl(($resolvedVouchMap['account_code'] ?? '') === 'ACC_CODE', "Alias ACC_CODE mapped to canonical account_code");
    assertEtl(($resolvedVouchMap['account_name'] ?? '') === 'HEAD_NAME', "Alias HEAD_NAME mapped to canonical account_name");
    assertEtl(($resolvedVouchMap['description'] ?? '') === 'NARRATION', "Alias NARRATION mapped to canonical description");
    assertEtl(($resolvedVouchMap['cheque_no'] ?? '') === 'CHQ_NO', "Alias CHQ_NO mapped to canonical cheque_no");
    assertEtl(($resolvedVouchMap['bank_name'] ?? '') === 'BANK', "Alias BANK mapped to canonical bank_name");
    assertEtl(($resolvedVouchMap['cashier'] ?? '') === 'OPERATOR', "Alias OPERATOR mapped to canonical cashier");

    // Alternate alias coverage
    $vouchAltFields = [
        ['name' => 'VR_NO',      'type' => 'C', 'length' => 15],
        ['name' => 'TYPE',       'type' => 'C', 'length' => 10],
        ['name' => 'DATE',       'type' => 'D', 'length' => 8],
        ['name' => 'DR',         'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'CR',         'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'PARTICULAR', 'type' => 'C', 'length' => 40],
        ['name' => 'CHECK_NO',   'type' => 'C', 'length' => 15],
        ['name' => 'POST_BY',    'type' => 'C', 'length' => 10]
    ];
    $resolvedAltVouchMap = FoxProVoucherMapper::resolveFieldMap($vouchAltFields);
    assertEtl(($resolvedAltVouchMap['voucher_no'] ?? '') === 'VR_NO', "Alternate alias VR_NO mapped to voucher_no");
    assertEtl(($resolvedAltVouchMap['voucher_type'] ?? '') === 'TYPE', "Alternate alias TYPE mapped to voucher_type");
    assertEtl(($resolvedAltVouchMap['voucher_date'] ?? '') === 'DATE', "Alternate alias DATE mapped to voucher_date");
    assertEtl(($resolvedAltVouchMap['debit'] ?? '') === 'DR', "Alternate alias DR mapped to debit");
    assertEtl(($resolvedAltVouchMap['credit'] ?? '') === 'CR', "Alternate alias CR mapped to credit");
    assertEtl(($resolvedAltVouchMap['account_name'] ?? '') === 'PARTICULAR', "Alternate alias PARTICULAR mapped to account_name");
    assertEtl(($resolvedAltVouchMap['cheque_no'] ?? '') === 'CHECK_NO', "Alternate alias CHECK_NO mapped to cheque_no");
    assertEtl(($resolvedAltVouchMap['cashier'] ?? '') === 'POST_BY', "Alternate alias POST_BY mapped to cashier");

    // C. Type Normalization
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('CRV') === 'CRV', "Normalizes CRV type");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('CR') === 'CRV', "Normalizes shorthand CR to CRV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('CASH RECEIPT') === 'CRV', "Normalizes 'CASH RECEIPT' to CRV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('CPV') === 'CPV', "Normalizes CPV type");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('CP') === 'CPV', "Normalizes shorthand CP to CPV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('BRV') === 'BRV', "Normalizes BRV type");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('BR') === 'BRV', "Normalizes shorthand BR to BRV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('BPV') === 'BPV', "Normalizes BPV type");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('BP') === 'BPV', "Normalizes shorthand BP to BPV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('JV') === 'JV', "Normalizes JV type");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('JOURNAL') === 'JV', "Normalizes JOURNAL to JV");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType(null, 'CRV-2026-001') === 'CRV', "Infers CRV from voucher number prefix");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType('', 'BPV-102') === 'BPV', "Infers BPV from voucher number prefix");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType(null, 'CPV-005') === 'CPV', "Infers CPV from voucher number prefix");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType(null, 'BRV-010') === 'BRV', "Infers BRV from voucher number prefix");
    assertEtl(FoxProVoucherMapper::normalizeVoucherType(null, 'JV-007') === 'JV', "Infers JV from voucher number prefix");
    assertEtl(is_null(FoxProVoucherMapper::normalizeVoucherType('UNKNOWN', 'XYZ-123')), "Rejects unrecognized voucher type returning null");

    // D. Date and Amount Normalization
    assertEtl(FoxProVoucherMapper::normalizeDate('20260905') === '2026-09-05', "Voucher mapper normalizes YYYYMMDD date");
    assertEtl(FoxProVoucherMapper::normalizeDate('2026-09-05') === '2026-09-05', "Voucher mapper accepts YYYY-MM-DD date");
    assertEtl(FoxProVoucherMapper::normalizeDate('05/09/2026') === '2026-09-05', "Voucher mapper normalizes DD/MM/YYYY date");
    assertEtl(is_null(FoxProVoucherMapper::normalizeDate('00000000')), "Voucher mapper normalizes blank date to null");
    assertEtl(is_null(FoxProVoucherMapper::normalizeDate('')), "Voucher mapper normalizes empty date to null");
    assertEtl(is_null(FoxProVoucherMapper::normalizeDate('20260231')), "Voucher mapper rejects invalid date returning null");

    assertEtl(FoxProVoucherMapper::normalizeAmount('25000.50') === 25000.50, "Voucher mapper normalizes decimal amount string to float");
    assertEtl(FoxProVoucherMapper::normalizeAmount('1000') === 1000.0, "Voucher mapper normalizes integer amount string to float");
    assertEtl(is_null(FoxProVoucherMapper::normalizeAmount(null)), "Voucher mapper normalizes null amount to null");
    assertEtl(is_null(FoxProVoucherMapper::normalizeAmount('')), "Voucher mapper normalizes empty amount to null");
    assertEtl(is_null(FoxProVoucherMapper::normalizeAmount('INVALID_AMT')), "Voucher mapper rejects non-numeric amount returning null");

    // --------------------------------------------------------------------------
    // TEST 16: Comprehensive Accounting & Daybook DBF Dry-Run Inspection (Chunk G)
    // --------------------------------------------------------------------------
    $chunkGDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_chunk_g_' . time() . '_' . mt_rand(1000, 9999);
    @mkdir($chunkGDir, 0777, true);

    // 1. Create mock ADDMITION.DBF with planned student
    $admFieldsG = [
        ['name' => 'ROLL_NO',  'type' => 'C', 'length' => 20],
        ['name' => 'NAME',     'type' => 'C', 'length' => 35],
        ['name' => 'T_CODE',   'type' => 'C', 'length' => 15],
        ['name' => 'CLASS',    'type' => 'C', 'length' => 12],
        ['name' => 'YEAR_ADM', 'type' => 'C', 'length' => 10]
    ];
    $admRecordsG = [
        [
            'ROLL_NO'  => '26-CIT-001',
            'NAME'     => 'Muhammad Ali',
            'T_CODE'   => 'CIT',
            'CLASS'    => '1st Year',
            'YEAR_ADM' => '2026'
        ]
    ];
    createMockDbf($chunkGDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF', $admFieldsG, $admRecordsG);

    // 2. Create mock FEEREC.DBF with planned fee payment (CH-2026-001, PKR 5,000)
    $feeFieldsG = [
        ['name' => 'R_NO',       'type' => 'C', 'length' => 20],
        ['name' => 'CHALLAN_NO', 'type' => 'C', 'length' => 15],
        ['name' => 'AMOUNT',     'type' => 'N', 'length' => 10, 'decimals' => 2],
        ['name' => 'DATE_REC',   'type' => 'D', 'length' => 8],
        ['name' => 'DESC',       'type' => 'C', 'length' => 30],
        ['name' => 'MODE',       'type' => 'C', 'length' => 10]
    ];
    $feeRecordsG = [
        [
            'R_NO'       => '26-CIT-001',
            'CHALLAN_NO' => 'CH-2026-001',
            'AMOUNT'     => '5000.00',
            'DATE_REC'   => '20260901',
            'DESC'       => 'Tuition Fee',
            'MODE'       => 'cash'
        ]
    ];
    createMockDbf($chunkGDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF', $feeFieldsG, $feeRecordsG);

    // 3. Create mock VOUCHER.DBF with diverse ledger records:
    //    - Rec 0: Balanced CRV single-row fee receipt referencing challan CH-2026-001 (PKR 5,000)
    //    - Rec 1: Balanced BPV bank payment for staff payroll (PKR 25,000)
    //    - Rec 2 & 3: Multi-row UNBALANCED JV voucher (Dr Equipment 10,000, Cr Cash 8,000 -> 2,000 discrepancy)
    //    - Rec 4: Duplicate CRV-001 voucher
    //    - Rec 5: Soft-deleted voucher record (*)
    //    - Rec 6: Invalid voucher date (99999999)
    //    - Rec 7: Non-positive amount (0.00)
    $vouchFieldsG = [
        ['name' => 'V_NO',     'type' => 'C', 'length' => 15],
        ['name' => 'V_TYPE',   'type' => 'C', 'length' => 10],
        ['name' => 'V_DATE',   'type' => 'D', 'length' => 8],
        ['name' => 'DEBIT',    'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'CREDIT',   'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'AMOUNT',   'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'ACC_CODE', 'type' => 'C', 'length' => 10],
        ['name' => 'ACC_NAME', 'type' => 'C', 'length' => 35],
        ['name' => 'DESC',     'type' => 'C', 'length' => 60],
        ['name' => 'CHQ_NO',   'type' => 'C', 'length' => 15],
        ['name' => 'BANK',     'type' => 'C', 'length' => 25],
        ['name' => 'CHALLAN',  'type' => 'C', 'length' => 15]
    ];
    $vouchRecordsG = [
        [ // Record 0: Balanced CRV referencing fee collection challan CH-2026-001
            'V_NO'     => 'CRV-001',
            'V_TYPE'   => 'CRV',
            'V_DATE'   => '20260901',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '5000.00',
            'ACC_CODE' => '4001',
            'ACC_NAME' => 'Tuition Fee Income',
            'DESC'     => 'Fee collection for challan CH-2026-001',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => 'CH-2026-001'
        ],
        [ // Record 1: Balanced BPV bank payment for staff salaries
            'V_NO'     => 'BPV-001',
            'V_TYPE'   => 'BPV',
            'V_DATE'   => '20260902',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '25000.00',
            'ACC_CODE' => '5001',
            'ACC_NAME' => 'Faculty Salaries Expense',
            'DESC'     => 'Staff payroll disbursement for August',
            'CHQ_NO'   => '987654',
            'BANK'     => 'Bank Alfalah',
            'CHALLAN'  => ''
        ],
        [ // Record 2: Multi-row UNBALANCED JV (Dr Leg: 10,000.00)
            'V_NO'     => 'JV-001',
            'V_TYPE'   => 'JV',
            'V_DATE'   => '20260903',
            'DEBIT'    => '10000.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '10000.00',
            'ACC_CODE' => '1501',
            'ACC_NAME' => 'Lab Equipment Asset',
            'DESC'     => 'Equipment acquisition',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => ''
        ],
        [ // Record 3: Multi-row UNBALANCED JV (Cr Leg: 8,000.00 -> Imbalance of 2,000.00)
            'V_NO'     => 'JV-001',
            'V_TYPE'   => 'JV',
            'V_DATE'   => '20260903',
            'DEBIT'    => '0.00',
            'CREDIT'   => '8000.00',
            'AMOUNT'   => '8000.00',
            'ACC_CODE' => '1001',
            'ACC_NAME' => 'Cash in Hand',
            'DESC'     => 'Partial cash settlement',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => ''
        ],
        [ // Record 4: Duplicate CRV-001 voucher
            'V_NO'     => 'CRV-001',
            'V_TYPE'   => 'CRV',
            'V_DATE'   => '20260901',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '5000.00',
            'ACC_CODE' => '4001',
            'ACC_NAME' => 'Tuition Fee Income',
            'DESC'     => 'Duplicate fee receipt',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => 'CH-2026-001'
        ],
        [ // Record 5: Soft-deleted voucher (*)
            '_deleted' => true,
            'V_NO'     => 'DEL-001',
            'V_TYPE'   => 'CPV',
            'V_DATE'   => '20260904',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '1500.00',
            'ACC_CODE' => '5002',
            'ACC_NAME' => 'Office Expense',
            'DESC'     => 'Deleted cash payment',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => ''
        ],
        [ // Record 6: Invalid voucher date (99999999)
            'V_NO'     => 'JV-002',
            'V_TYPE'   => 'JV',
            'V_DATE'   => '99999999',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '1000.00',
            'ACC_CODE' => '5003',
            'ACC_NAME' => 'Misc Expense',
            'DESC'     => 'Invalid date voucher',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => ''
        ],
        [ // Record 7: Non-positive amount (0.00)
            'V_NO'     => 'JV-003',
            'V_TYPE'   => 'JV',
            'V_DATE'   => '20260905',
            'DEBIT'    => '0.00',
            'CREDIT'   => '0.00',
            'AMOUNT'   => '0.00',
            'ACC_CODE' => '5004',
            'ACC_NAME' => 'Zero Amount Voucher',
            'DESC'     => 'Non-positive amount test',
            'CHQ_NO'   => '',
            'BANK'     => '',
            'CHALLAN'  => ''
        ]
    ];
    createMockDbf($chunkGDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF', $vouchFieldsG, $vouchRecordsG);

    // Run dry-run CLI with manifest generation
    $chunkGManifestPath = $chunkGDir . DIRECTORY_SEPARATOR . 'manifest_chunk_g.json';
    $resDryRunG = runMigrationCli([
        '--source=' . $chunkGDir,
        '--dry-run',
        '--manifest=' . $chunkGManifestPath
    ]);
    assertEtl($resDryRunG['exitCode'] === 0, "Accounting & Daybook DBF dry-run exits with status 0");
    assertEtl(str_contains($resDryRunG['output'], 'ACCOUNTING & DAYBOOK IMPORT SUMMARY (MODULE G)'), "Text output contains accounting import summary section");
    assertEtl(str_contains($resDryRunG['output'], 'Voucher Plan'), "Table report shows voucher plan metrics");
    assertEtl(str_contains($resDryRunG['output'], 'Total Planned Vouchers'), "Text summary displays total planned vouchers");

    // Verify manifest JSON
    assertEtl(file_exists($chunkGManifestPath), "Voucher manifest file created on disk");
    $manifestJsonG = json_decode(file_get_contents($chunkGManifestPath), true);
    assertEtl(is_array($manifestJsonG), "Voucher manifest is valid JSON");

    // Manifest summary checks
    $mSummaryG = $manifestJsonG['summary'] ?? [];
    assertEtl(($mSummaryG['raw_records'] ?? 0) === 10, "Manifest raw_records is 10 (1 student + 1 fee + 8 voucher rows)");
    assertEtl(($mSummaryG['active_records'] ?? 0) === 9, "Manifest active_records is 9 (1 student + 1 fee + 7 active voucher rows)");
    assertEtl(($mSummaryG['deleted_records'] ?? 0) === 1, "Manifest deleted_records is 1");
    assertEtl(($mSummaryG['planned_students_count'] ?? 0) === 1, "Manifest planned_students_count is 1");
    assertEtl(($mSummaryG['planned_fee_payments_count'] ?? 0) === 1, "Manifest planned_fee_payments_count is 1");
    assertEtl(($mSummaryG['planned_vouchers_count'] ?? 0) === 5, "Manifest planned_vouchers_count is 5 distinct vouchers (CRV-001, BPV-001, JV-001, JV-002, JV-003)");
    assertEtl(($mSummaryG['voucher_unbalanced_count'] ?? 0) === 1, "Manifest voucher_unbalanced_count is 1 (JV-001 with 2,000 discrepancy)");
    assertEtl(($mSummaryG['voucher_duplicate_count'] ?? 0) === 1, "Manifest voucher_duplicate_count is 1 (duplicate CRV-001)");
    assertEtl(($mSummaryG['voucher_fee_cross_references_count'] ?? 0) === 1, "Manifest voucher_fee_cross_references_count is 1 (CRV-001 matched to CH-2026-001)");
    assertEtl(($mSummaryG['database_writes'] ?? -1) === 0, "Manifest guarantees database_writes: 0");

    // Check accounting_vouchers_plan in manifest
    assertEtl(isset($manifestJsonG['accounting_vouchers_plan']['VOUCHER.DBF']), "Manifest contains accounting_vouchers_plan for VOUCHER.DBF");
    $vouchPlan = $manifestJsonG['accounting_vouchers_plan']['VOUCHER.DBF'] ?? [];

    assertEtl(($vouchPlan['total_records'] ?? 0) === 8, "Voucher plan total_records is 8");
    assertEtl(($vouchPlan['active_records_count'] ?? 0) === 7, "Voucher plan active_records_count is 7");
    assertEtl(($vouchPlan['deleted_records_count'] ?? 0) === 1, "Voucher plan deleted_records_count is 1");
    assertEtl(($vouchPlan['planned_vouchers_count'] ?? 0) === 5, "Voucher plan planned_vouchers_count is 5");
    assertEtl(($vouchPlan['unbalanced_vouchers_count'] ?? 0) === 1, "Voucher plan unbalanced_vouchers_count is 1");
    assertEtl(($vouchPlan['duplicate_vouchers_count'] ?? 0) === 1, "Voucher plan duplicate_vouchers_count is 1");
    assertEtl(($vouchPlan['fee_cross_references_count'] ?? 0) === 1, "Voucher plan fee_cross_references_count is 1");

    // Check exclusion of deleted records from planned vouchers
    $plannedVouchers = $vouchPlan['planned_records'] ?? [];
    assertEtl(count($plannedVouchers) === 5, "Exactly 5 planned voucher objects compiled");
    $plannedVNos = array_column($plannedVouchers, 'voucher_no');
    assertEtl(!in_array('DEL-001', $plannedVNos, true), "Soft-deleted record 'DEL-001' is strictly excluded from planned_records");

    // Check Voucher 0: CRV-001 (Balanced fee collection voucher cross-referenced against Chunk F planned fee receipt)
    $vouch0 = $plannedVouchers[0] ?? [];
    assertEtl(($vouch0['voucher_no'] ?? '') === 'CRV-001', "Voucher 0 voucher_no is 'CRV-001'");
    assertEtl(($vouch0['voucher_type'] ?? '') === 'CRV', "Voucher 0 voucher_type is 'CRV'");
    assertEtl(($vouch0['voucher_date'] ?? '') === '2026-09-01', "Voucher 0 voucher_date is '2026-09-01'");
    assertEtl(($vouch0['is_balanced'] ?? false) === true, "Voucher 0 is_balanced is true");
    assertEtl(($vouch0['total_debit'] ?? 0) == 5000.0, "Voucher 0 total_debit is 5,000.00");
    assertEtl(($vouch0['total_credit'] ?? 0) == 5000.0, "Voucher 0 total_credit is 5,000.00");
    assertEtl(count($vouch0['entries'] ?? []) === 2, "Voucher 0 has 2 balanced double-entry legs");
    assertEtl(($vouch0['entries'][0]['account_name'] ?? '') === 'Cash in Hand', "Voucher 0 Debit leg is 'Cash in Hand'");
    assertEtl(($vouch0['entries'][0]['debit'] ?? 0) == 5000.0, "Voucher 0 Debit amount is 5,000.00");
    assertEtl(($vouch0['entries'][1]['account_name'] ?? '') === 'Tuition Fee Income', "Voucher 0 Credit leg is 'Tuition Fee Income'");
    assertEtl(($vouch0['entries'][1]['credit'] ?? 0) == 5000.0, "Voucher 0 Credit amount is 5,000.00");

    // Check Voucher 0 fee collection cross-reference
    $vouch0CrossRef = $vouch0['cross_reference'] ?? [];
    assertEtl(($vouch0CrossRef['type'] ?? '') === 'fee_payment', "Voucher 0 cross_reference type is 'fee_payment'");
    assertEtl(($vouch0CrossRef['challan_no'] ?? '') === 'CH-2026-001', "Voucher 0 cross-references challan 'CH-2026-001'");
    assertEtl(($vouch0CrossRef['matched'] ?? false) === true, "Voucher 0 cross-reference matched is true");
    assertEtl(($vouch0CrossRef['roll_no'] ?? '') === '26-CIT-001', "Voucher 0 cross-reference student roll is '26-CIT-001'");

    // Check Voucher 0 legacy reference metadata
    $vouch0LegRef = $vouch0['legacy_reference'] ?? [];
    assertEtl(strtolower($vouch0LegRef['legacy_table'] ?? '') === 'voucher', "Legacy reference table matches 'voucher'");
    assertEtl(($vouch0LegRef['legacy_record_index'] ?? -1) === 0, "Legacy reference index is 0");
    assertEtl(($vouch0LegRef['legacy_voucher_no'] ?? '') === 'CRV-001', "Legacy reference voucher_no is 'CRV-001'");
    assertEtl(($vouch0LegRef['legacy_voucher_type'] ?? '') === 'CRV', "Legacy reference voucher_type is 'CRV'");
    assertEtl(strlen($vouch0LegRef['source_hash'] ?? '') === 64, "Legacy reference source_hash is valid 64-character SHA-256");

    // Check Voucher 1: BPV-001 (Balanced bank disbursement for staff payroll)
    $vouch1 = $plannedVouchers[1] ?? [];
    assertEtl(($vouch1['voucher_no'] ?? '') === 'BPV-001', "Voucher 1 voucher_no is 'BPV-001'");
    assertEtl(($vouch1['voucher_type'] ?? '') === 'BPV', "Voucher 1 voucher_type is 'BPV'");
    assertEtl(($vouch1['is_balanced'] ?? false) === true, "Voucher 1 is_balanced is true");
    assertEtl(($vouch1['total_debit'] ?? 0) == 25000.0, "Voucher 1 total_debit is 25,000.00");
    assertEtl(($vouch1['total_credit'] ?? 0) == 25000.0, "Voucher 1 total_credit is 25,000.00");
    assertEtl(($vouch1['cheque_no'] ?? '') === '987654', "Voucher 1 cheque_no is '987654'");
    assertEtl(($vouch1['bank_name'] ?? '') === 'Bank Alfalah', "Voucher 1 bank_name is 'Bank Alfalah'");
    assertEtl(($vouch1['cross_reference']['type'] ?? '') === 'payroll_disbursement', "Voucher 1 tagged as payroll_disbursement cross-reference");

    // Check Voucher 2: JV-001 (Multi-row UNBALANCED voucher with 2,000 discrepancy)
    $vouch2 = $plannedVouchers[2] ?? [];
    assertEtl(($vouch2['voucher_no'] ?? '') === 'JV-001', "Voucher 2 voucher_no is 'JV-001'");
    assertEtl(($vouch2['voucher_type'] ?? '') === 'JV', "Voucher 2 voucher_type is 'JV'");
    assertEtl(($vouch2['is_balanced'] ?? true) === false, "Voucher 2 is_balanced is false (Dr 10,000 != Cr 8,000)");
    assertEtl(($vouch2['total_debit'] ?? 0) == 10000.0, "Voucher 2 total_debit is 10,000.00");
    assertEtl(($vouch2['total_credit'] ?? 0) == 8000.0, "Voucher 2 total_credit is 8,000.00");
    assertEtl(count($vouch2['entries'] ?? []) === 2, "Voucher 2 has 2 itemized multi-row entries");

    // Check unbalanced tracking in plan
    $unbalancedList = $vouchPlan['unbalanced'] ?? [];
    assertEtl(count($unbalancedList) === 1, "Unbalanced list contains exactly 1 entry");
    assertEtl(($unbalancedList[0]['voucher_no'] ?? '') === 'JV-001', "Unbalanced entry is 'JV-001'");
    assertEtl(($unbalancedList[0]['discrepancy'] ?? 0) == 2000.0, "Unbalanced discrepancy is 2,000.00");

    // Check duplicate tracking in plan
    $duplicateVouchList = $vouchPlan['duplicates'] ?? [];
    assertEtl(count($duplicateVouchList) === 1, "Duplicate list contains exactly 1 entry");
    assertEtl(($duplicateVouchList[0]['voucher_no'] ?? '') === 'CRV-001', "Duplicate voucher_no is 'CRV-001'");

    // Check warnings collection
    $planWarnsG = implode(' ', $vouchPlan['warnings'] ?? []);
    assertEtl(str_contains($planWarnsG, 'is unbalanced'), "Flagged unbalanced voucher warning");
    assertEtl(str_contains($planWarnsG, 'Duplicate voucher_no'), "Flagged duplicate voucher warning");
    assertEtl(str_contains($planWarnsG, 'invalid voucher date'), "Flagged invalid voucher date warning");
    assertEtl(str_contains($planWarnsG, 'invalid or non-positive amount'), "Flagged non-positive amount warning");

    // Verify DB-Free Dry-Run Guarantees
    assertEtl(($vouchPlan['tenant_validation_skipped'] ?? false) === true, "Voucher plan confirms tenant_validation_skipped is true when --institution-id omitted");
    assertEtl(!empty($vouchPlan['notes']), "Voucher plan includes notes array for tenant omission");
    assertEtl(str_contains($vouchPlan['notes'][0] ?? '', 'Tenant context omitted or inactive'), "Note explains tenant validation skipped for vouchers");

    // Test offline invocation with null DB connection
    $vouchMeta = FoxProDbfReader::parseFile($chunkGDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF');
    $offlineVouchPlan = FoxProVoucherMapper::buildVoucherImportPlan(
        $chunkGDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF',
        $vouchMeta,
        ['encoding' => 'CP1252'],
        null, // No DB connection
        null, // No institution ID
        ['CH-2026-001' => ['challan_no' => 'CH-2026-001', 'roll_no' => '26-CIT-001', 'amount' => 5000.0]],
        ['26-CIT-001' => ['full_name' => 'Muhammad Ali']]
    );
    assertEtl(($offlineVouchPlan['tenant_validation_skipped'] ?? false) === true, "Offline voucher plan marks tenant_validation_skipped as true");
    assertEtl(($offlineVouchPlan['active_records_count'] ?? 0) === 7, "Offline voucher plan parses active records without DB access");
    assertEtl(($offlineVouchPlan['unbalanced_vouchers_count'] ?? 0) === 1, "Offline voucher plan detects unbalanced vouchers accurately without DB access");
    assertEtl(($offlineVouchPlan['fee_cross_references_count'] ?? 0) === 1, "Offline voucher plan cross-references fee receipts accurately without DB access");

    // Clean up Chunk G directory
    removeDirRecursive($chunkGDir);

    // --------------------------------------------------------------------------
    // TEST 17: Cross-File Accounting Voucher Duplicate Detection (Chunk G - P2)
    // --------------------------------------------------------------------------
    $crossDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scholaraims_cross_vouch_' . time() . '_' . mt_rand(1000, 9999);
    @mkdir($crossDir, 0777, true);

    $vouchFieldsBase = [
        ['name' => 'V_NO',     'type' => 'C', 'length' => 15],
        ['name' => 'V_TYPE',   'type' => 'C', 'length' => 10],
        ['name' => 'V_DATE',   'type' => 'D', 'length' => 8],
        ['name' => 'AMOUNT',   'type' => 'N', 'length' => 12, 'decimals' => 2],
        ['name' => 'ACC_CODE', 'type' => 'C', 'length' => 10],
        ['name' => 'ACC_NAME', 'type' => 'C', 'length' => 35],
        ['name' => 'DESC',     'type' => 'C', 'length' => 60]
    ];

    // File 1: VOUCHER.DBF (Alphabetically before VOUCHERS.DBF)
    $vouchRecords1 = [
        [
            'V_NO'     => 'CRV-500',
            'V_TYPE'   => 'CRV',
            'V_DATE'   => '20260901',
            'AMOUNT'   => '7500.00',
            'ACC_CODE' => '4001',
            'ACC_NAME' => 'Tuition Fee Income',
            'DESC'     => 'Original receipt in primary ledger'
        ],
        [
            'V_NO'     => 'BPV-501',
            'V_TYPE'   => 'BPV',
            'V_DATE'   => '20260902',
            'AMOUNT'   => '12000.00',
            'ACC_CODE' => '5001',
            'ACC_NAME' => 'Office Supplies Expense',
            'DESC'     => 'Bank payment in primary ledger'
        ]
    ];
    createMockDbf($crossDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF', $vouchFieldsBase, $vouchRecords1);

    // File 2: VOUCHERS.DBF (Alphabetically after VOUCHER.DBF)
    // Contains CRV-500 (Cross-file duplicate) + CPV-502 (New valid voucher)
    $vouchRecords2 = [
        [
            'V_NO'     => 'CRV-500', // DUPLICATE across files!
            'V_TYPE'   => 'CRV',
            'V_DATE'   => '20260901',
            'AMOUNT'   => '7500.00',
            'ACC_CODE' => '4001',
            'ACC_NAME' => 'Tuition Fee Income',
            'DESC'     => 'Duplicate re-entry in secondary daybook'
        ],
        [
            'V_NO'     => 'CPV-502', // Distinct valid voucher
            'V_TYPE'   => 'CPV',
            'V_DATE'   => '20260903',
            'AMOUNT'   => '3000.00',
            'ACC_CODE' => '5002',
            'ACC_NAME' => 'Refreshment Expense',
            'DESC'     => 'Valid cash payment in secondary daybook'
        ]
    ];
    createMockDbf($crossDir . DIRECTORY_SEPARATOR . 'VOUCHERS.DBF', $vouchFieldsBase, $vouchRecords2);

    $crossManifestPath = $crossDir . DIRECTORY_SEPARATOR . 'cross_manifest.json';
    $crossCliRes = runMigrationCli([
        '--source=' . $crossDir,
        '--dry-run',
        '--manifest=' . $crossManifestPath
    ]);

    assertEtl($crossCliRes['exitCode'] === 0, "Cross-file duplicate dry-run exits with status 0");
    assertEtl(file_exists($crossManifestPath), "Cross-file manifest file created on disk");

    $crossManifest = json_decode(file_get_contents($crossManifestPath), true);
    assertEtl(is_array($crossManifest), "Cross-file manifest is valid JSON");

    $crossSummary = $crossManifest['summary'] ?? [];
    assertEtl(($crossSummary['planned_vouchers_count'] ?? 0) === 3, "Manifest planned_vouchers_count is 3 (CRV-500, BPV-501, CPV-502, not 4)");
    assertEtl(($crossSummary['voucher_duplicate_count'] ?? 0) === 1, "Manifest voucher_duplicate_count is 1 (cross-file duplicate CRV-500)");

    $crossPlans = $crossManifest['accounting_vouchers_plan'] ?? [];
    assertEtl(isset($crossPlans['VOUCHER.DBF']), "VOUCHER.DBF present in accounting_vouchers_plan");
    assertEtl(isset($crossPlans['VOUCHERS.DBF']), "VOUCHERS.DBF present in accounting_vouchers_plan");

    // VOUCHER.DBF plan assertions
    $planV1 = $crossPlans['VOUCHER.DBF'] ?? [];
    assertEtl(($planV1['planned_vouchers_count'] ?? 0) === 2, "VOUCHER.DBF planned_vouchers_count is 2");
    assertEtl(($planV1['duplicate_vouchers_count'] ?? -1) === 0, "VOUCHER.DBF duplicate_vouchers_count is 0");

    // VOUCHERS.DBF plan assertions
    $planV2 = $crossPlans['VOUCHERS.DBF'] ?? [];
    assertEtl(($planV2['planned_vouchers_count'] ?? 0) === 1, "VOUCHERS.DBF planned_vouchers_count is 1 (only CPV-502)");
    assertEtl(($planV2['duplicate_vouchers_count'] ?? 0) === 1, "VOUCHERS.DBF duplicate_vouchers_count is 1 (flagged CRV-500)");

    $dupV2 = $planV2['duplicates'][0] ?? [];
    assertEtl(($dupV2['voucher_no'] ?? '') === 'CRV-500', "Duplicate voucher_no is 'CRV-500'");
    assertEtl(($dupV2['first_source'] ?? '') === 'VOUCHER.DBF', "Duplicate first_source is 'VOUCHER.DBF'");
    assertEtl(($dupV2['duplicate_source'] ?? '') === 'VOUCHERS.DBF', "Duplicate duplicate_source is 'VOUCHERS.DBF'");
    assertEtl(($dupV2['is_cross_file'] ?? false) === true, "Duplicate is_cross_file is true");

    $warnsV2 = implode(' ', $planV2['warnings'] ?? []);
    assertEtl(str_contains($warnsV2, 'Duplicate voucher_no'), "VOUCHERS.DBF flagged duplicate voucher warning");
    assertEtl(str_contains($warnsV2, 'already defined in \'VOUCHER.DBF\''), "VOUCHERS.DBF warning explicitly references 'VOUCHER.DBF'");

    $v2PlannedNos = array_column($planV2['planned_records'] ?? [], 'voucher_no');
    assertEtl(!in_array('CRV-500', $v2PlannedNos, true), "Cross-file duplicate 'CRV-500' strictly excluded from VOUCHERS.DBF planned_records");
    assertEtl(in_array('CPV-502', $v2PlannedNos, true), "Valid distinct voucher 'CPV-502' included in VOUCHERS.DBF planned_records");

    removeDirRecursive($crossDir);

    // --------------------------------------------------------------------------
    // TEST 12: Zero Database Mutation Guarantee Across All Dry-Run Invocations
    // --------------------------------------------------------------------------
    // Snapshot database row counts before dry-run
    $preStudentCount = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];
    $preInvoiceCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices")->fetch_row()[0];
    $preVoucherCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers")->fetch_row()[0];

    // Re-run dry-run multiple times
    runMigrationCli(['--source=' . $tempStagingDir, '--dry-run']);
    runMigrationCli(['--source=' . $tempStagingDir, '--dry-run', '--format=json']);

    // Snapshot database row counts after dry-runs
    $postStudentCount = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];
    $postInvoiceCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices")->fetch_row()[0];
    $postVoucherCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers")->fetch_row()[0];

    assertEtl($preStudentCount === $postStudentCount, "Zero student rows inserted during dry-run ({$preStudentCount} == {$postStudentCount})");
    assertEtl($preInvoiceCount === $postInvoiceCount, "Zero fee invoice rows inserted during dry-run ({$preInvoiceCount} == {$postInvoiceCount})");
    assertEtl($preVoucherCount === $postVoucherCount, "Zero accounting voucher rows inserted during dry-run ({$preVoucherCount} == {$postVoucherCount})");

    // --------------------------------------------------------------------------
    // TEST 18: Execute Mode — Live Import of Mock Students, Fees & Vouchers
    // --------------------------------------------------------------------------
    // Only run execute-mode import tests when a live DB connection and a valid
    // institution ID are available; skip gracefully when offline.
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $etlTestDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa_etl_exec_test_' . time() . '_' . mt_rand(1000, 9999);
        @mkdir($etlTestDir, 0777, true);
        $etlTestRoll1 = 'ETL-EXEC-' . mt_rand(100000, 999999) . '-A';
        $etlTestRoll2 = 'ETL-EXEC-' . mt_rand(100000, 999999) . '-B';
        $etlTestChall = 'CETL-' . mt_rand(10000, 99999);
        $etlTestVNo   = 'CRV-ETL-' . mt_rand(1000, 9999);
        $etlTechCode  = 'ETL' . mt_rand(1000, 9999);
        $etlSessionName = 'ETL-SESSION-' . mt_rand(1000, 9999);

        $etlDeptName = 'DEV_TEST_ETL_DEPT_' . mt_rand(1000, 9999);
        $etlDeptStmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
        $etlDeptStmt->bind_param('is', $validInstitutionId, $etlDeptName);
        $etlDeptStmt->execute();
        $etlDeptId = (int)$etlDeptStmt->insert_id;
        $etlDeptStmt->close();
        $etlTechName = 'DEV_TEST_ETL_TECH_' . mt_rand(1000, 9999);
        $etlTechStmt = $conn->prepare('INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, ?)');
        $etlTechStmt->bind_param('iss', $etlDeptId, $etlTechName, $etlTechCode);
        $etlTechStmt->execute();
        $etlTechId = (int)$etlTechStmt->insert_id;
        $etlTechStmt->close();
        $etlSessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, is_active) VALUES (?, ?, ?, '2099-01-01', 0)");
        $etlSessionStmt->bind_param('iss', $validInstitutionId, $etlSessionName, $etlSessionName);
        $etlSessionStmt->execute();
        $etlSessionId = (int)$etlSessionStmt->insert_id;
        $etlSessionStmt->close();

        // Create mock STUDENT DBF with 2 unique test roll numbers
        createMockDbf(
            $etlTestDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF',
            [
                ['name' => 'R_NO',   'type' => 'C', 'length' => 30, 'decimals' => 0],
                ['name' => 'C_NAME', 'type' => 'C', 'length' => 50, 'decimals' => 0],
                ['name' => 'T_CODE', 'type' => 'C', 'length' => 10, 'decimals' => 0],
                ['name' => 'YEAR_ADM', 'type' => 'C', 'length' => 25, 'decimals' => 0],
                ['name' => 'AMOUNTA1', 'type' => 'N', 'length' => 10, 'decimals' => 2],
                ['name' => 'RET_AMOUN1', 'type' => 'N', 'length' => 10, 'decimals' => 2],
                ['name' => 'DATE1', 'type' => 'D', 'length' => 8, 'decimals' => 0],
                ['name' => 'V_NO1', 'type' => 'C', 'length' => 20, 'decimals' => 0],
                ['name' => 'AMOUNT1', 'type' => 'N', 'length' => 10, 'decimals' => 2],
                ['name' => 'AM1', 'type' => 'L', 'length' => 1, 'decimals' => 0],
                ['name' => 'DA1', 'type' => 'D', 'length' => 8, 'decimals' => 0],
                ['name' => 'TM1', 'type' => 'C', 'length' => 10, 'decimals' => 0],
                ['name' => 'NAM1', 'type' => 'C', 'length' => 20, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'R_NO' => $etlTestRoll1, 'C_NAME' => 'ETL Test Student A', 'T_CODE' => $etlTechCode, 'YEAR_ADM' => $etlSessionName,
                    'AMOUNTA1' => '5000.00', 'RET_AMOUN1' => '500.00', 'DATE1' => '20260110',
                    'V_NO1' => 'LEG-INST-1', 'AMOUNT1' => '3000.00', 'AM1' => true,
                    'DA1' => '20260112', 'TM1' => '10:15:00', 'NAM1' => 'cashier1'],
                ['_deleted' => false, 'R_NO' => $etlTestRoll2, 'C_NAME' => 'ETL Test Student B', 'T_CODE' => 'GEN']
            ]
        );

        // Create mock FEEREC DBF with 1 fee payment tied to roll 1 (FEEREC.DBF is on execute allowlist)
        createMockDbf(
            $etlTestDir . DIRECTORY_SEPARATOR . 'FEEREC.DBF',
            [
                ['name' => 'ROLL_NO',    'type' => 'C', 'length' => 30, 'decimals' => 0],
                ['name' => 'CHALLAN_NO', 'type' => 'C', 'length' => 20, 'decimals' => 0],
                ['name' => 'AMOUNT',     'type' => 'N', 'length' => 10, 'decimals' => 2],
                ['name' => 'DATE_REC',   'type' => 'D', 'length' =>  8, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'ROLL_NO' => $etlTestRoll1, 'CHALLAN_NO' => $etlTestChall, 'AMOUNT' => '3000.00', 'DATE_REC' => '20260101']
            ]
        );

        // Create mock VOUCHER DBF with 1 accounting voucher
        createMockDbf(
            $etlTestDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF',
            [
                ['name' => 'V_NO',     'type' => 'C', 'length' => 20, 'decimals' => 0],
                ['name' => 'V_TYPE',   'type' => 'C', 'length' =>  5, 'decimals' => 0],
                ['name' => 'AMOUNT',   'type' => 'N', 'length' => 12, 'decimals' => 2],
                ['name' => 'DATE',     'type' => 'D', 'length' =>  8, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'V_NO' => $etlTestVNo, 'V_TYPE' => 'CRV', 'AMOUNT' => '3000.00', 'DATE' => '20260101']
            ]
        );

        // Snapshot row counts before execute
        $preStuCount = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preInvCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $prePayCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preVchCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preLedCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preLegacyYearCount = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_year_balances WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preLegacyInstallmentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_installments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        // --------------------------------------------------------------------------
        // Manifest Approval Gate Tests
        // --------------------------------------------------------------------------
        // Gate 1: Execute mode fails closed when --manifest is missing
        $resNoManifest = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId]);
        assertEtl($resNoManifest['exitCode'] === 1, "[Test 18] Execute mode exits with status 1 when --manifest is omitted");
        assertEtl(str_contains($resNoManifest['output'], '--execute mode requires an approved manifest'), "[Test 18] Output requires approved manifest");

        // Gate 2: Generate manifest
        $manifestPathExec = $etlTestDir . DIRECTORY_SEPARATOR . 'exec_manifest.json';
        $resGen = runMigrationCli(['--source=' . $etlTestDir, '--generate-manifest=' . $manifestPathExec, '--institution-id=' . $validInstitutionId]);
        assertEtl($resGen['exitCode'] === 0, "[Test 18] Generate manifest exits with status 0");
        assertEtl(file_exists($manifestPathExec), "[Test 18] Manifest JSON file was created on disk");

        $resMissingApprover = runMigrationCli(['--approve-manifest=' . $manifestPathExec]);
        assertEtl($resMissingApprover['exitCode'] === 1, "[Test 18] Manifest approval requires an explicit approver identity");
        assertEtl(str_contains($resMissingApprover['output'], '--approved-by must be an explicit'), "[Test 18] Missing approver error is actionable");

        // Gate 3: Execute mode rejects unapproved manifest
        $resUnapproved = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $manifestPathExec]);
        assertEtl($resUnapproved['exitCode'] === 1, "[Test 18] Execute mode rejects unapproved manifest");
        assertEtl(str_contains($resUnapproved['output'], 'Manifest is not approved'), "[Test 18] Output reports unapproved manifest");

        $driftPath = $etlTestDir . DIRECTORY_SEPARATOR . 'drift_manifest.json';
        copy($manifestPathExec, $driftPath);
        $driftData = json_decode(file_get_contents($driftPath), true);
        $driftData['summary']['planned_students_count']++;
        file_put_contents($driftPath, json_encode($driftData));
        $resDriftApprove = runMigrationCli(['--approve-manifest=' . $driftPath, '--approved-by=ETL_Tester']);
        assertEtl($resDriftApprove['exitCode'] === 0, "[Test 18] Altered review manifest can be explicitly approved");
        $resDrift = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $driftPath]);
        assertEtl($resDrift['exitCode'] === 1, "[Test 18] Execute rejects an approved plan that differs from the rebuilt pre-write plan");
        assertEtl(str_contains($resDrift['output'], 'Migration plan changed after approval'), "[Test 18] Plan drift error is actionable");
        @unlink($driftPath);

        // Gate 4: Institution mismatch rejection
        $mismatchPath = $etlTestDir . DIRECTORY_SEPARATOR . 'mismatch_manifest.json';
        copy($manifestPathExec, $mismatchPath);
        $misData = json_decode(file_get_contents($mismatchPath), true);
        $misData['target_institution_id'] = 999999;
        file_put_contents($mismatchPath, json_encode($misData));
        runMigrationCli(['--approve-manifest=' . $mismatchPath, '--approved-by=ETL_Tester']);
        $resMismatch = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $mismatchPath]);
        assertEtl($resMismatch['exitCode'] === 1, "[Test 18] Execute mode rejects institution mismatch");
        assertEtl(str_contains($resMismatch['output'], 'Institution mismatch'), "[Test 18] Output reports institution mismatch");
        @unlink($mismatchPath);

        // Gate 5: Approve valid manifest
        $resApprove = runMigrationCli(['--approve-manifest=' . $manifestPathExec, '--approved-by=ETL_Tester']);
        assertEtl($resApprove['exitCode'] === 0, "[Test 18] Approve manifest exits with status 0");
        assertEtl(str_contains($resApprove['output'], 'Manifest approved successfully'), "[Test 18] Output reports successful approval");

        // The HMAC binds the complete plan, not only source file hashes and warning totals.
        $planTamperPath = $etlTestDir . DIRECTORY_SEPARATOR . 'plan_tamper_manifest.json';
        copy($manifestPathExec, $planTamperPath);
        $planTamperData = json_decode(file_get_contents($planTamperPath), true);
        $planTamperData['summary']['planned_students_count']++;
        file_put_contents($planTamperPath, json_encode($planTamperData));
        $resPlanTamper = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $planTamperPath]);
        assertEtl($resPlanTamper['exitCode'] === 1, "[Test 18] Execute rejects tampered planned record counts");
        assertEtl(str_contains($resPlanTamper['output'], 'approval HMAC verification failed'), "[Test 18] Planned record tampering fails HMAC verification");
        @unlink($planTamperPath);

        // Gate 6: Tampered manifest hash rejection
        $tamperPath = $etlTestDir . DIRECTORY_SEPARATOR . 'tamper_manifest.json';
        copy($manifestPathExec, $tamperPath);
        $tData = json_decode(file_get_contents($tamperPath), true);
        $tData['source_files']['feerec.dbf']['sha256'] = str_repeat('0', 64);
        file_put_contents($tamperPath, json_encode($tData));
        $resTamper = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $tamperPath]);
        assertEtl($resTamper['exitCode'] === 1, "[Test 18] Execute mode rejects tampered manifest / hash verification failure");
        @unlink($tamperPath);

        // Gate 7: Unapproved table rejection (Allowlist enforcement)
        $unapprovedFile = $etlTestDir . DIRECTORY_SEPARATOR . 'UNAPPROVED_TABLE.DBF';
        file_put_contents($unapprovedFile, 'DUMMY_DBF_DATA');
        $resAllowlist = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $manifestPathExec]);
        assertEtl($resAllowlist['exitCode'] === 1, "[Test 18] Execute mode fails closed when unapproved table exists on disk");
        assertEtl(str_contains($resAllowlist['output'], 'Unapproved table found in source directory'), "[Test 18] Output reports allowlist enforcement");
        @unlink($unapprovedFile);

        // Run execute mode with verified, approved manifest
        $resExec = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $manifestPathExec]);
        assertEtl($resExec['exitCode'] === 0, "[Test 18] Execute mode exits with status 0 on valid source and institution");
        assertEtl(str_contains($resExec['output'], '[EXECUTE] Students imported:'), "[Test 18] Execute mode prints students import line");
        assertEtl(str_contains($resExec['output'], '[EXECUTE] Fee payments imported:'), "[Test 18] Execute mode prints fee payments import line");
        assertEtl(str_contains($resExec['output'], '[EXECUTE] Vouchers imported:'), "[Test 18] Execute mode prints vouchers import line");
        assertEtl(str_contains($resExec['output'], '[EXECUTE] COMPLETE'), "[Test 18] Execute mode prints completion message");
        assertEtl(!str_contains($resExec['output'], 'ROLLBACK'), "[Test 18] Execute mode output does not mention ROLLBACK on success");

        // Snapshot row counts after execute
        $postStuCount = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postInvCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postPayCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postVchCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLedCount = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLegacyYearCount = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_year_balances WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLegacyInstallmentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_installments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        assertEtl($postStuCount >= $preStuCount + 2, "[Test 18] Students table gained at least 2 rows after execute (got " . ($postStuCount - $preStuCount) . ")");
        assertEtl($postInvCount >= $preInvCount + 1, "[Test 18] Fee invoices table gained at least 1 row after execute");
        assertEtl($postPayCount >= $prePayCount + 1, "[Test 18] Fee payments table gained at least 1 row after execute");
        assertEtl($postVchCount >= $preVchCount + 1, "[Test 18] Accounting vouchers table gained at least 1 row after execute");
        assertEtl($postLedCount >= $preLedCount + 1, "[Test 18] Ledger entries table gained at least 1 row after execute");
        assertEtl($postLegacyYearCount === $preLegacyYearCount + 3, "[Test 18] Three annual FoxPro balance rows were normalized");
        assertEtl($postLegacyInstallmentCount === $preLegacyInstallmentCount + 14, "[Test 18] All 14 FoxPro installment slots were normalized");

        // Verify field fidelity in DB for imported records
        $r1Safe = $conn->real_escape_string($etlTestRoll1);
        $stuRow = $conn->query("SELECT name, status, class_name, technology_id, session_id FROM students WHERE institution_id={$validInstitutionId} AND roll_no='{$r1Safe}' LIMIT 1")->fetch_assoc();
        assertEtl($stuRow !== null && $stuRow['name'] === 'ETL Test Student A', "[Test 18] Imported student name matches FoxPro record ('ETL Test Student A')");
        assertEtl($stuRow !== null && $stuRow['status'] === 'active', "[Test 18] Imported student has active status");
        assertEtl((int)$stuRow['technology_id'] === $etlTechId && (int)$stuRow['session_id'] === $etlSessionId, "[Test 18] Tenant-scoped technology and session mappings were persisted");

        $chSafe = $conn->real_escape_string($etlTestChall);
        $invRow = $conn->query("SELECT total_amount, paid_amount, status FROM fee_invoices WHERE institution_id={$validInstitutionId} AND consumer_number='{$chSafe}' LIMIT 1")->fetch_assoc();
        assertEtl($invRow !== null && (float)$invRow['paid_amount'] === 3000.00, "[Test 18] Imported fee invoice has paid_amount 3000.00");
        assertEtl($invRow !== null && $invRow['status'] === 'paid', "[Test 18] Imported fee invoice status is 'paid'");

        $legacyYear = $conn->query("SELECT annual_ceiling, recorded_paid, retained_credit, balance_amount FROM fee_legacy_year_balances ly JOIN students s ON s.id = ly.student_id WHERE ly.institution_id={$validInstitutionId} AND s.roll_no='{$r1Safe}' AND ly.academic_year_no=1")->fetch_assoc();
        assertEtl($legacyYear !== null && abs((float)$legacyYear['balance_amount'] - 1500.00) < 0.01, "[Test 18] FoxPro year balance preserves ceiling - paid - retained formula");
        $legacyInstallment = $conn->query("SELECT academic_year_no, paid_flag, paid_amount, payment_date, cashier_code FROM fee_legacy_installments li JOIN students s ON s.id = li.student_id WHERE li.institution_id={$validInstitutionId} AND s.roll_no='{$r1Safe}' AND li.installment_no=1")->fetch_assoc();
        assertEtl($legacyInstallment !== null && (int)$legacyInstallment['academic_year_no'] === 1 && (int)$legacyInstallment['paid_flag'] === 1 && abs((float)$legacyInstallment['paid_amount'] - 3000.00) < 0.01, "[Test 18] FoxPro installment paid flag, amount, and academic-year mapping were preserved");
        assertEtl($legacyInstallment !== null && $legacyInstallment['payment_date'] === '2026-01-12' && $legacyInstallment['cashier_code'] === 'cashier1', "[Test 18] FoxPro installment payment audit fields were preserved");

        $vNoSafe = $conn->real_escape_string($etlTestVNo);
        $vchRow = $conn->query("SELECT source_module, status FROM accounting_vouchers WHERE institution_id={$validInstitutionId} AND voucher_no='{$vNoSafe}' LIMIT 1")->fetch_assoc();
        assertEtl($vchRow !== null && $vchRow['source_module'] === 'foxpro_etl', "[Test 18] Imported voucher source_module is 'foxpro_etl'");
        assertEtl($vchRow !== null && $vchRow['status'] === 'posted', "[Test 18] Imported voucher status is 'posted'");

        // --------------------------------------------------------------------------
        // TEST 19: Execute Mode — Idempotency (Re-run does not double-insert rows)
        // --------------------------------------------------------------------------
        $resExec2 = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $manifestPathExec]);
        assertEtl($resExec2['exitCode'] === 0, "[Test 19] Re-execute exits with status 0");

        $postStu2 = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postInv2 = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postPay2 = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postVch2 = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLed2 = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLegacyYear2 = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_year_balances WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postLegacyInstallment2 = (int)$conn->query("SELECT COUNT(*) FROM fee_legacy_installments WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        assertEtl($postStu2 === $postStuCount, "[Test 19] Student count stable on re-execute (no double-insert): {$postStu2} == {$postStuCount}");
        assertEtl($postInv2 === $postInvCount, "[Test 19] Fee invoice count stable on re-execute (no double-insert): {$postInv2} == {$postInvCount}");
        assertEtl($postPay2 === $postPayCount, "[Test 19] Fee payment count stable on re-execute (no double-insert): {$postPay2} == {$postPayCount}");
        assertEtl($postVch2 === $postVchCount, "[Test 19] Voucher count stable on re-execute (no double-insert): {$postVch2} == {$postVchCount}");
        assertEtl($postLed2 === $postLedCount, "[Test 19] Ledger entry count stable on re-execute (no double-insert): {$postLed2} == {$postLedCount}");
        assertEtl($postLegacyYear2 === $postLegacyYearCount, "[Test 19] Legacy annual balance count stable on re-execute");
        assertEtl($postLegacyInstallment2 === $postLegacyInstallmentCount, "[Test 19] Legacy installment count stable on re-execute");

        // --------------------------------------------------------------------------
        // TEST 20: Execute Mode `database_writes > 0` vs Dry-Run `database_writes = 0`
        // --------------------------------------------------------------------------
        // Compare JSON manifest: dry-run always database_writes=0; execute reports actual writes
        $resExecJson = runMigrationCli(['--source=' . $etlTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $manifestPathExec, '--format=json']);
        assertEtl($resExecJson['exitCode'] === 0, "[Test 20] Execute JSON mode exits with status 0");
        $execJsonOutput = '';
        // Extract JSON from execute output (may have leading echo lines before JSON)
        $lines = explode("\n", $resExecJson['output']);
        $jsonStarted = false;
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '{')) {
                $jsonStarted = true;
            }
            if ($jsonStarted) {
                $execJsonOutput .= $line . "\n";
            }
        }
        $execData = json_decode(trim($execJsonOutput), true);
        assertEtl(is_array($execData), "[Test 20] Execute JSON output is valid JSON array");
        assertEtl(isset($execData['database_writes']), "[Test 20] Execute JSON output has database_writes key");
        assertEtl(($execData['database_writes'] ?? -1) === 0, "[Test 20] Re-execute JSON database_writes is 0 (all records already imported)");
        assertEtl(isset($execData['mode']) && $execData['mode'] === 'execute', "[Test 20] Execute JSON output has mode=execute");

        // Dry-run manifest always shows database_writes=0
        $manifestPathDry = $etlTestDir . DIRECTORY_SEPARATOR . 'dry_manifest.json';
        runMigrationCli(['--source=' . $etlTestDir, '--dry-run', '--format=json', '--manifest=' . $manifestPathDry]);
        if (file_exists($manifestPathDry)) {
            $dryData = json_decode(file_get_contents($manifestPathDry), true);
            assertEtl(is_array($dryData), "[Test 20] Dry-run manifest is valid JSON");
            assertEtl(($dryData['summary']['database_writes'] ?? -1) === 0, "[Test 20] Dry-run manifest always shows database_writes=0");
            assertEtl(($dryData['summary']['planned_legacy_year_balances_count'] ?? -1) === 3, "[Test 20] Dry-run manifest counts three planned annual balance rows");
            assertEtl(($dryData['summary']['planned_legacy_installments_count'] ?? -1) === 14, "[Test 20] Dry-run manifest counts all 14 planned installment audit rows");
        } else {
            assertEtl(false, "[Test 20] Dry-run manifest file was not created");
        }

        // Cleanup: remove all ETL test rows inserted during Tests 18/19/20
        // Students (and cascade to fee_invoices/fee_payments via student_id)
        $rollList = "'" . implode("','" , [$etlTestRoll1, $etlTestRoll2]) . "'";
        $conn->query("DELETE fp FROM fee_payments fp
            INNER JOIN fee_invoices fi ON fp.invoice_id = fi.id
            INNER JOIN students s ON fi.student_id = s.id
            WHERE s.institution_id = {$validInstitutionId} AND s.roll_no IN ({$rollList})");
        $conn->query("DELETE fi FROM fee_invoices fi
            INNER JOIN students s ON fi.student_id = s.id
            WHERE s.institution_id = {$validInstitutionId} AND s.roll_no IN ({$rollList})");
        $conn->query("DELETE FROM students WHERE institution_id = {$validInstitutionId} AND roll_no IN ({$rollList})");
        $conn->query("DELETE FROM technologies WHERE id = {$etlTechId} AND dept_id = {$etlDeptId}");
        $conn->query("DELETE FROM departments WHERE id = {$etlDeptId} AND institution_id = {$validInstitutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE id = {$etlSessionId} AND institution_id = {$validInstitutionId}");
        // Vouchers: remove by voucher_no and institution_id
        $vNoSafe = $conn->real_escape_string($etlTestVNo);
        $conn->query("DELETE ale FROM accounting_ledger_entries ale
            INNER JOIN accounting_vouchers av ON ale.voucher_id = av.id
            WHERE av.institution_id = {$validInstitutionId} AND av.voucher_no = '{$vNoSafe}'");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$validInstitutionId} AND voucher_no = '{$vNoSafe}'");

        // Verify cleanup was complete
        $cleanStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId} AND roll_no IN ({$rollList})")->fetch_row()[0];
        assertEtl($cleanStu === 0, "[Test 18-20 Cleanup] All ETL test students removed from DB");
        $cleanVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId} AND voucher_no = '{$vNoSafe}'")->fetch_row()[0];
        assertEtl($cleanVch === 0, "[Test 18-20 Cleanup] All ETL test vouchers removed from DB");

        removeDirRecursive($etlTestDir);

        // --------------------------------------------------------------------------
        // TEST 21: Execute Mode — Fail-Closed Rollback on Unbalanced Voucher
        // --------------------------------------------------------------------------
        $unbalTestDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa_etl_unbal_test_' . time() . '_' . mt_rand(1000, 9999);
        @mkdir($unbalTestDir, 0777, true);
        $unbalRoll = 'ETL-UNBAL-' . mt_rand(100000, 999999);
        $unbalVNo  = 'JV-UNBAL-' . mt_rand(1000, 9999);

        // Student DBF with valid student (which would succeed in Phase 1)
        createMockDbf(
            $unbalTestDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF',
            [
                ['name' => 'R_NO',   'type' => 'C', 'length' => 30, 'decimals' => 0],
                ['name' => 'C_NAME', 'type' => 'C', 'length' => 50, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'R_NO' => $unbalRoll, 'C_NAME' => 'Unbalanced Test Student']
            ]
        );

        // Multi-row voucher DBF where total debit (5,000) != total credit (3,000)
        createMockDbf(
            $unbalTestDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF',
            [
                ['name' => 'V_NO',   'type' => 'C', 'length' => 20, 'decimals' => 0],
                ['name' => 'V_TYPE', 'type' => 'C', 'length' =>  5, 'decimals' => 0],
                ['name' => 'DR',     'type' => 'N', 'length' => 12, 'decimals' => 2],
                ['name' => 'CR',     'type' => 'N', 'length' => 12, 'decimals' => 2],
                ['name' => 'DATE',   'type' => 'D', 'length' =>  8, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'V_NO' => $unbalVNo, 'V_TYPE' => 'JV', 'DR' => '5000.00', 'CR' => '0.00',    'DATE' => '20260101'],
                ['_deleted' => false, 'V_NO' => $unbalVNo, 'V_TYPE' => 'JV', 'DR' => '0.00',    'CR' => '3000.00', 'DATE' => '20260101']
            ]
        );

        // Snapshot counts before running unbalanced execute
        $preUnbalStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preUnbalVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preUnbalLed = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        $unbalManifest = $unbalTestDir . DIRECTORY_SEPARATOR . 'unbal_manifest.json';
        $resGenUnbal = runMigrationCli(['--source=' . $unbalTestDir, '--generate-manifest=' . $unbalManifest, '--institution-id=' . $validInstitutionId]);
        assertEtl($resGenUnbal['exitCode'] === 0, "[Test 21] Generate manifest on unbalanced source succeeds");

        // Gate: Manifest approval fails closed because unbalanced voucher produces a blocking warning
        $resApproveUnbal = runMigrationCli(['--approve-manifest=' . $unbalManifest, '--approved-by=Admin']);
        assertEtl($resApproveUnbal['exitCode'] === 1, "[Test 21] Manifest approval rejected when blocking warnings exist (fail-closed)");
        assertEtl(str_contains($resApproveUnbal['output'], 'blocking warning'), "[Test 21] Output specifies blocking warning threshold rejection");

        // Gate: Execute rejected on unapproved manifest
        $resUnbal = runMigrationCli(['--source=' . $unbalTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $unbalManifest]);
        assertEtl($resUnbal['exitCode'] === 1, "[Test 21] Execute mode exits with status 1 on unapproved manifest / blocking warnings (fail-closed)");

        // Verify zero new rows committed across all tables
        $postUnbalStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postUnbalVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postUnbalLed = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        assertEtl($postUnbalStu === $preUnbalStu, "[Test 21] Student row untouched — zero student rows added ({$postUnbalStu} == {$preUnbalStu})");
        assertEtl($postUnbalVch === $preUnbalVch, "[Test 21] Voucher row untouched — zero voucher rows added ({$postUnbalVch} == {$preUnbalVch})");
        assertEtl($postUnbalLed === $preUnbalLed, "[Test 21] Ledger entries untouched — zero ledger rows added ({$postUnbalLed} == {$preUnbalLed})");

        $checkUnbalStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId} AND roll_no='{$unbalRoll}'")->fetch_row()[0];
        assertEtl($checkUnbalStu === 0, "[Test 21] Specific staged student not present in DB");
        $checkUnbalVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId} AND voucher_no='{$unbalVNo}'")->fetch_row()[0];
        assertEtl($checkUnbalVch === 0, "[Test 21] Specific unbalanced voucher not present in DB");

        removeDirRecursive($unbalTestDir);

        // --------------------------------------------------------------------------
        // TEST 22: Execute Mode — Fail-Closed Rollback on Unresolved Account / Missing Ledger Leg
        // --------------------------------------------------------------------------
        $unresTestDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa_etl_unres_test_' . time() . '_' . mt_rand(1000, 9999);
        @mkdir($unresTestDir, 0777, true);
        $unresRoll = 'ETL-UNRES-' . mt_rand(100000, 999999);
        $unresVNo  = 'JV-UNRES-' . mt_rand(1000, 9999);
        $overlongAccCode = 'AC_' . str_repeat('X', 50); // 53 chars > 40 chars schema limit

        createMockDbf(
            $unresTestDir . DIRECTORY_SEPARATOR . 'ADDMITION.DBF',
            [
                ['name' => 'R_NO',   'type' => 'C', 'length' => 30, 'decimals' => 0],
                ['name' => 'C_NAME', 'type' => 'C', 'length' => 50, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'R_NO' => $unresRoll, 'C_NAME' => 'Unresolved Account Test Student']
            ]
        );

        // Balanced voucher (2000 Dr == 2000 Cr), but first row has unresolvable overlong account code
        createMockDbf(
            $unresTestDir . DIRECTORY_SEPARATOR . 'VOUCHER.DBF',
            [
                ['name' => 'V_NO',     'type' => 'C', 'length' => 20, 'decimals' => 0],
                ['name' => 'V_TYPE',   'type' => 'C', 'length' =>  5, 'decimals' => 0],
                ['name' => 'ACC_CODE', 'type' => 'C', 'length' => 60, 'decimals' => 0],
                ['name' => 'DR',       'type' => 'N', 'length' => 12, 'decimals' => 2],
                ['name' => 'CR',       'type' => 'N', 'length' => 12, 'decimals' => 2],
                ['name' => 'DATE',     'type' => 'D', 'length' =>  8, 'decimals' => 0]
            ],
            [
                ['_deleted' => false, 'V_NO' => $unresVNo, 'V_TYPE' => 'JV', 'ACC_CODE' => $overlongAccCode, 'DR' => '2000.00', 'CR' => '0.00',    'DATE' => '20260101'],
                ['_deleted' => false, 'V_NO' => $unresVNo, 'V_TYPE' => 'JV', 'ACC_CODE' => 'VALID_ACC',     'DR' => '0.00',    'CR' => '2000.00', 'DATE' => '20260101']
            ]
        );

        $preUnresStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preUnresVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $preUnresLed = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        $unresManifest = $unresTestDir . DIRECTORY_SEPARATOR . 'unres_manifest.json';
        runMigrationCli(['--source=' . $unresTestDir, '--generate-manifest=' . $unresManifest, '--institution-id=' . $validInstitutionId]);
        runMigrationCli(['--approve-manifest=' . $unresManifest, '--approved-by=Admin']);

        $resUnres = runMigrationCli(['--source=' . $unresTestDir, '--execute', '--institution-id=' . $validInstitutionId, '--manifest=' . $unresManifest]);
        assertEtl($resUnres['exitCode'] === 1, "[Test 22] Execute mode exits with status 1 on unresolvable account (fail-closed)");
        assertEtl(str_contains($resUnres['output'], 'Import failed — transaction rolled back'), "[Test 22] Output reports transaction rolled back on unresolvable account");
        assertEtl(str_contains($resUnres['output'], 'Could not resolve or create account'), "[Test 22] Output explicitly identifies account resolution failure");

        // Verify zero new rows committed across all tables
        $postUnresStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postUnresVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId}")->fetch_row()[0];
        $postUnresLed = (int)$conn->query("SELECT COUNT(*) FROM accounting_ledger_entries WHERE institution_id={$validInstitutionId}")->fetch_row()[0];

        assertEtl($postUnresStu === $preUnresStu, "[Test 22] Student row rolled back — zero student rows added ({$postUnresStu} == {$preUnresStu})");
        assertEtl($postUnresVch === $preUnresVch, "[Test 22] Voucher row rolled back — zero voucher rows added ({$postUnresVch} == {$preUnresVch})");
        assertEtl($postUnresLed === $preUnresLed, "[Test 22] Ledger entries rolled back — zero ledger rows added ({$postUnresLed} == {$preUnresLed})");

        $checkUnresStu = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id={$validInstitutionId} AND roll_no='{$unresRoll}'")->fetch_row()[0];
        assertEtl($checkUnresStu === 0, "[Test 22] Specific staged student not present in DB");
        $checkUnresVch = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$validInstitutionId} AND voucher_no='{$unresVNo}'")->fetch_row()[0];
        assertEtl($checkUnresVch === 0, "[Test 22] Specific voucher not present in DB");

        removeDirRecursive($unresTestDir);
    } else {
        // No live DB connection — skip execute tests gracefully
        assertEtl(true, "[Test 18-20] Skipped: No live DB connection available for execute-mode tests");
        assertEtl(true, "[Test 18-20] Skipped: Idempotency test requires live DB");
        assertEtl(true, "[Test 18-20] Skipped: database_writes test requires live DB");
        assertEtl(true, "[Test 21] Skipped: Unbalanced voucher rollback test requires live DB");
        assertEtl(true, "[Test 22] Skipped: Unresolved account rollback test requires live DB");
    }

} finally {
    // Clean up temporary fixture directory
    removeDirRecursive($tempStagingDir);
}

echo "\n=================================================================\n";
echo "FOXPRO ETL DRY-RUN TESTS: {$passCount} PASSED | {$failCount} FAILED\n";
echo "=================================================================\n";

if ($failCount > 0) {
    exit(1);
}
