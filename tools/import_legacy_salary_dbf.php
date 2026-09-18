<?php
/**
 * ScholarAIMS - Pure PHP Streaming DBF Importer for Historical Payroll Archive
 * Parity: FoxPro salary.DBF, salary1-6.DBF, annual.DBF
 *
 * Usage:
 *   php tools/import_legacy_salary_dbf.php --file="C:\Users\Administrator\Desktop\jinnah\salary.DBF" --institution-id=1 [--sample=50] [--dry-run] [--execute]
 */

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run from the command line.\n");
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

$options = getopt('', [
    'file:',
    'institution-id:',
    'sample::',
    'dry-run',
    'execute',
    'include-deleted'
]);

$filePath = $options['file'] ?? null;
$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$sampleLimit = isset($options['sample']) ? (int)$options['sample'] : 0;
$dryRun = isset($options['dry-run']) || !isset($options['execute']);
$includeDeleted = isset($options['include-deleted']);

if (!$filePath || !file_exists($filePath)) {
    echo "ERROR: Valid DBF file path required.\n";
    echo "Usage: php tools/import_legacy_salary_dbf.php --file=\"path/to/file.dbf\" --institution-id=1 [--sample=100] [--execute]\n";
    exit(1);
}

echo "=== ScholarAIMS Legacy Payroll DBF Importer ===\n";
echo "File:           $filePath\n";
echo "Institution ID: $institutionId\n";
echo "Mode:           " . ($dryRun ? "DRY-RUN (no database writes)" : "EXECUTE (inserting records)") . "\n";
if ($sampleLimit > 0) {
    echo "Sample Limit:   $sampleLimit records\n";
}
echo "------------------------------------------------\n";

$handle = fopen($filePath, 'rb');
if (!$handle) {
    echo "ERROR: Unable to open file: $filePath\n";
    exit(1);
}

// 1. Read 32-byte header
$headerRaw = fread($handle, 32);
if (strlen($headerRaw) < 32) {
    echo "ERROR: Invalid DBF header length.\n";
    fclose($handle);
    exit(1);
}

$header = unpack('Cversion/Cy/Cm/Cd/VrecordCount/vheaderLength/vrecordLength', $headerRaw);
$version = $header['version'];
$recordCount = $header['recordCount'];
$headerLength = $header['headerLength'];
$recordLength = $header['recordLength'];

echo "DBF Version:    0x" . dechex($version) . "\n";
echo "Total Records:  $recordCount\n";
echo "Header Length:  $headerLength bytes\n";
echo "Record Length:  $recordLength bytes\n\n";

// 2. Read Field Descriptors
$fields = [];
$offset = 32;
while ($offset < $headerLength) {
    $fieldByte = fread($handle, 1);
    if ($fieldByte === "\r" || $fieldByte === "\x0D" || $fieldByte === '') {
        break; // End of field descriptor array
    }
    $restOfField = fread($handle, 31);
    if (strlen($restOfField) < 31) break;
    $fieldRaw = $fieldByte . $restOfField;
    $fieldName = rtrim(substr($fieldRaw, 0, 11), "\0 \x00");
    $fieldType = substr($fieldRaw, 11, 1);
    $fieldLen = ord(substr($fieldRaw, 16, 1));
    $fieldDec = ord(substr($fieldRaw, 17, 1));

    $fields[] = [
        'name' => strtoupper($fieldName),
        'type' => $fieldType,
        'length' => $fieldLen,
        'decimal' => $fieldDec
    ];
    $offset += 32;
}

// Seek to the beginning of record data (headerLength)
fseek($handle, $headerLength);

echo "Detected Fields (" . count($fields) . "):\n";
$fieldNames = array_column($fields, 'name');
echo implode(', ', $fieldNames) . "\n\n";

$payrollService = new PayrollService($conn);
$processed = 0;
$skippedDeleted = 0;
$inserted = 0;
$resolvedCount = 0;
$baseFileName = basename($filePath);

if (!$dryRun) {
    $conn->begin_transaction();
}

while (!feof($handle) && ($sampleLimit <= 0 || $processed < $sampleLimit)) {
    $recordRaw = fread($handle, $recordLength);
    if (strlen($recordRaw) < $recordLength) {
        break; // Reached EOF
    }

    $processed++;
    $deleteFlag = substr($recordRaw, 0, 1);
    if ($deleteFlag === '*' && !$includeDeleted) {
        $skippedDeleted++;
        continue;
    }

    // Unpack fields
    $record = [];
    $pos = 1; // skip delete flag byte
    foreach ($fields as $f) {
        $val = trim(substr($recordRaw, $pos, $f['length']));
        $record[$f['name']] = $val;
        $pos += $f['length'];
    }

    // Helper to find field value across common FoxPro naming variants
    $findVal = function (array $candidates, $default = '') use ($record) {
        foreach ($candidates as $c) {
            if (isset($record[$c]) && $record[$c] !== '') {
                return $record[$c];
            }
        }
        return $default;
    };

    $supcode = (string)$findVal(['SUPCODE', 'S_CODE'], '');
    $empCode = (string)$findVal(['EMP_ID', 'CODE', 'EMP_NO', 'EMPID', 'ID', 'STAFF_ID'], 'EMP-' . $processed);
    $empName = (string)$findVal(['NAME', 'EMP_NAME', 'EMPLOYEE', 'FULL_NAME', 'ST_NAME'], 'Unknown Employee');
    $dept = (string)$findVal(['DEPT', 'DEPARTMENT', 'SECTION', 'SEC'], '');
    $desig = (string)$findVal(['DESIG', 'DESIGNATIO', 'DESIGNAT', 'DESIGNATION', 'POST', 'ROLE'], '');
    $cnic = (string)$findVal(['CNIC_NO', 'CNIC', 'NIC_NO', 'NIC'], '');

    $month = (string)$findVal(['MONTH', 'MON', 'SAL_MONTH', 'M_NAME'], date('F'));
    $mNum = (int)$findVal(['MONTH_NO', 'M_NO', 'MNO'], date('n'));
    $yearVal = $findVal(['YEAR', 'YR', 'SAL_YEAR', 'Y_NAME'], date('Y'));
    $year = is_numeric($yearVal) ? (int)$yearVal : (int)date('Y');
    if ($year < 100) {
        $year += 2000;
    }

    $mode = (string)$findVal(['MODE', 'DISB_MODE', 'PAY_MODE'], 'Bank');
    $accNo = (string)$findVal(['ACC_NO', 'ACCOUNT_NO', 'BANK_ACC'], '');

    $basic = (float)$findVal(['BASIC', 'BASIC_PAY', 'B_PAY', 'BASICSAL'], 0.0);
    $house = (float)$findVal(['HOUSE', 'H_RENT', 'HOUSE_RENT'], 0.0);
    $med = (float)$findVal(['MEDICA', 'MEDICAL', 'MED_ALLOW'], 0.0);
    $conv = (float)$findVal(['CONV', 'CONVEY', 'CONVEYANCE'], 0.0);
    $util = (float)$findVal(['UTILITY', 'UTIL'], 0.0);
    $morningGross = (float)$findVal(['MOR', 'MORN_GROSS', 'MORNING'], $basic);
    $eve = (float)$findVal(['EVE', 'EVENING'], 0.0);
    $spec = (float)$findVal(['SPECIAL', 'SPEC_ALLOW'], 0.0);
    $arrears = (float)$findVal(['ARREAR', 'ARREARS'], 0.0);
    $bonus = (float)$findVal(['BONUS'], 0.0);
    $pLoad = (float)$findVal(['P_LOAD', 'PERIOD_LOAD'], 0.0);

    $gross = (float)$findVal(['GROSS', 'GROSS_PAY', 'TOTAL_SAL1', 'TOTAL_PAY', 'TOT_PAY', 'G_PAY'], ($basic + $house + $med + $conv + $util + $eve + $spec + $arrears + $bonus + $pLoad));

    $eobiEmp = (float)$findVal(['EOBI', 'EOBI_EMP', 'EOBI_DED'], 0.0);
    $eobiEmpr = (float)$findVal(['EOBIJ', 'EOBI_EMPR', 'EOBI_COMP'], 0.0);
    $sessi = (float)$findVal(['SESSI', 'SESSI_DED'], 0.0);
    $tax = (float)$findVal(['INC_T', 'TAX', 'ITAX', 'INC_TAX', 'TAX_DED'], 0.0);
    $pf = (float)$findVal(['PF', 'PF_AMOUNT', 'PF_EMP', 'PROVIDENT'], 0.0);
    $loan = (float)$findVal(['LOAN_ADV', 'LOAN', 'ADVANCE', 'LOAN_DED', 'ADV_DED'], 0.0);
    $exLeave = (float)$findVal(['E_LEAVE', 'EX_LEAVE', 'LEAVE_DED'], 0.0);
    $lateJoin = (float)$findVal(['LATE_JOIN', 'LATE_JOINING'], 0.0);
    $otherDed = (float)$findVal(['OTHER_P', 'OTHER_DED', 'MISC', 'DEDUCTION'], 0.0);
    $totDed = (float)$findVal(['TOTAL_DED', 'TOT_DED', 'DEDUCT', 'T_DED'], ($eobiEmp + $tax + $pf + $loan + $exLeave + $lateJoin + $otherDed));
    $net = (float)$findVal(['N_SALARY', 'NET', 'NET_PAY', 'PAYABLE', 'NET_SAL'], max(0.0, $gross - $totDed));
    $loanBal = (float)$findVal(['TOTAL_LOAN', 'LOAN_BAL', 'LOAN_BALANCE'], 0.0);

    $casLeaves = (float)$findVal(['CASUAL_M', 'C_LEAVES'], 0.0);
    $earnLeaves = (float)$findVal(['EARNED_M', 'E_LEAVES'], 0.0);
    $medLeaves = (float)$findVal(['MEDICAL_M', 'M_LEAVES'], 0.0);
    $absentDays = (float)$findVal(['ABSENT_M', 'ABSENT_DAYS'], 0.0);
    $isSpec = !empty($record['SEP']) || !empty($record['SPECIAL']) ? 1 : 0;

    $resolvedStaffId = $payrollService->resolveLegacyStaffId($institutionId, $supcode, $empCode, $baseFileName);
    if ($resolvedStaffId) {
        $resolvedCount++;
    }

    if ($dryRun) {
        if ($processed <= 5 || $processed % 1000 === 0) {
            $linkInfo = $resolvedStaffId ? " -> Linked Staff #$resolvedStaffId" : " -> Unlinked";
            echo "Record #$processed: [$empCode] $empName$linkInfo | Period: $month $year | Gross: $gross | Net: $net\n";
        }
    } else {
        $recordData = [
            'source_table'           => $baseFileName,
            'staff_id'               => $resolvedStaffId,
            'supcode'                => $supcode,
            'employee_code'          => $empCode,
            'staff_name'             => $empName,
            'department'             => $dept,
            'designation'            => $desig,
            'cnic_no'                => $cnic,
            'payroll_month'          => $month,
            'payroll_year'           => $year,
            'month_number'           => $mNum,
            'disbursement_mode'      => $mode,
            'bank_account_no'        => $accNo,
            'basic_salary'           => $basic,
            'house_rent'             => $house,
            'medical_allowance'      => $med,
            'conveyance_allowance'   => $conv,
            'utility_allowance'      => $util,
            'morning_gross'          => $morningGross,
            'evening_allowance'      => $eve,
            'special_allowance'      => $spec,
            'arrears'                => $arrears,
            'bonus'                  => $bonus,
            'period_load'            => $pLoad,
            'total_gross'            => $gross,
            'eobi_employee'          => $eobiEmp,
            'eobi_employer'          => $eobiEmpr,
            'sessi_amount'           => $sessi,
            'income_tax'             => $tax,
            'provident_fund'         => $pf,
            'loan_deduction'         => $loan,
            'excess_leave_deduction' => $exLeave,
            'late_joining_deduction' => $lateJoin,
            'other_deductions'       => $otherDed,
            'total_deductions'       => $totDed,
            'net_salary'             => $net,
            'loan_balance'           => $loanBal,
            'casual_leaves'          => $casLeaves,
            'earned_leaves'          => $earnLeaves,
            'medical_leaves'         => $medLeaves,
            'absent_days'            => $absentDays,
            'is_special'             => $isSpec
        ];

        if ($payrollService->importLegacyPayrollRecord($institutionId, $recordData)) {
            $inserted++;
        }

        if ($inserted % 500 === 0 && $inserted > 0) {
            $conn->commit();
            $conn->begin_transaction();
            echo "Committed $inserted records ($resolvedCount linked to staff)...\n";
        }
    }
}

if (!$dryRun) {
    $conn->commit();
}

fclose($handle);

echo "\n------------------------------------------------\n";
echo "Finished processing $filePath\n";
echo "Total Records Scanned: $processed\n";
echo "Deleted Skipped:       $skippedDeleted\n";
echo "Staff Linkages Found:  $resolvedCount\n";
if (!$dryRun) {
    echo "Records Inserted:      $inserted\n";
}
echo "Done!\n";
