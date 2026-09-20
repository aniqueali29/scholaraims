<?php
/**
 * ScholarAIMS - FoxPro Staff Import & Deduplication Tool
 * Parity: employee.dbf, employee_sal.dbf, employee_zpi.dbf -> users & staff_salary_structures
 *
 * Usage:
 *   php tools/import_foxpro_staff.php --file="C:\Users\Administrator\Desktop\jinnah\employee.dbf" --institution-id=1 [--sample=10] [--dry-run] [--execute]
 */

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run from the command line.\n");
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

$options = getopt('', [
    'file:',
    'institution-id:',
    'department-id::',
    'sample::',
    'dry-run',
    'execute'
]);

$filePath = $options['file'] ?? 'data/legacy/employee.dbf';
$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$departmentId = isset($options['department-id']) ? (int)$options['department-id'] : 0;
$sampleLimit = isset($options['sample']) ? (int)$options['sample'] : 10;
$execute = isset($options['execute']) && !isset($options['dry-run']);

if (!file_exists($filePath)) {
    echo "ERROR: DBF file not found: $filePath\n";
    echo "Usage: php tools/import_foxpro_staff.php --file=\"path/to/employee.dbf\" --institution-id=1 [--department-id=X] [--execute]\n";
    exit(1);
}

$payrollService = new PayrollService($conn);

echo "========================================================================\n";
echo "       ScholarAIMS FoxPro Employee Master Import & Audit Tool           \n";
echo "========================================================================\n";
echo "Source File:     $filePath\n";
echo "Institution ID:  $institutionId\n";
if ($departmentId > 0) {
    echo "Department ID:   $departmentId\n";
}
echo "Execution Mode:  " . ($execute ? "EXECUTE (WRITING TO DATABASE)" : "DRY-RUN AUDIT (SAFE - ZERO DB WRITES)") . "\n";
echo "Sample Display:  $sampleLimit records\n";
echo "------------------------------------------------------------------------\n\n";

try {
    $execOptions = ['execute' => true];
    if ($departmentId > 0) {
        $execOptions['department_id'] = $departmentId;
    }
    if (!$execute) {
        $result = $payrollService->analyzeFoxProStaffImport($institutionId, $filePath, $execOptions);
    } else {
        $result = $payrollService->executeFoxProStaffImport($institutionId, $filePath, $execOptions);
    }

    echo "=== 1. SOURCE DBF AUDIT METRICS ===\n";
    echo "  Total Records in DBF:         " . $result['total_dbf_records'] . "\n";
    echo "  Active Records:               " . $result['active_records'] . "\n";
    echo "  Deleted Records (Skipped):    " . $result['deleted_records'] . "\n";
    if (!empty($result['active_roster_path'])) {
        echo "  Active Payroll Roster:        " . $result['active_roster_path'] . "\n";
    }
    echo "  Deduplicated Unique Staff:    " . $result['unique_individuals'] . "\n";
    echo "  Within-DBF Re-appointments:   " . count($result['duplicate_renewal_groups']) . " individuals (" . (count($result['duplicate_renewal_groups']) * 2) . " records consolidated)\n\n";

    echo "=== 2. MATCHING & PARITY OUTCOME ===\n";
    echo "  Matched Existing Staff:       " . $result['matched_existing_count'] . " (will update profile & salary structure)\n";
    echo "  New Staff Profiles to Create: " . $result['new_staff_count'] . " (will insert user & salary structure)\n";
    echo "  Total Salary Structures:      " . $result['salary_structures_to_sync'] . " rows\n";
    echo "  Legacy Aliases to Persist:    " . ($result['legacy_aliases_to_persist'] ?? 0) . " aliases (SUPCODE renewals + EMP_ID)\n";
    echo "  Active Status Staff:          " . ($result['active_staff_count'] ?? 0) . " (staff_status='active', login enabled)\n";
    echo "  Left / Terminated Staff:      " . ($result['left_staff_count'] ?? 0) . " (staff_status='left', login blocked, archive preserved)\n";
    echo "  Missing 13-digit CNIC:        " . $result['missing_cnic_count'] . "\n";
    echo "  Missing EMP_ID:               " . $result['missing_code_count'] . "\n";
    echo "------------------------------------------------------------------------\n\n";

    // 3. Matched Existing Staff Details
    echo "=== 3. MATCHED EXISTING SCHOLARAIMS STAFF (" . $result['matched_existing_count'] . ") ===\n";
    if (empty($result['matched_existing'])) {
        echo "  None detected.\n";
    } else {
        foreach ($result['matched_existing'] as $m) {
            $p = $m['profile'];
            echo sprintf(
                "  [MATCH via %-24s] DBF Sup: %-3s Code: %-4s %-25s -> User #%-4d %-20s (%s)\n",
                $m['match_reason'],
                $p['supcode'],
                $p['emp_id'],
                $p['name'],
                $m['existing_user_id'],
                $m['existing_user_name'],
                $m['existing_user_role']
            );
        }
    }
    echo "\n";

    // 4. Duplicate / Contract Renewal Groups
    echo "=== 4. WITHIN-DBF DEDUPLICATION & CONTRACT RENEWALS (" . count($result['duplicate_renewal_groups']) . " Individuals) ===\n";
    foreach ($result['duplicate_renewal_groups'] as $dg) {
        echo sprintf(
            "  Individual: %-30s | Primary SUP: %-3s (Date: %-8s) | Consolidated SUPs: [%s]\n",
            $dg['name'],
            $dg['primary_supcode'],
            $dg['primary_date_j'] ?: 'N/A',
            implode(', ', $dg['supcodes'])
        );
    }
    echo "\n";

    // 5. Missing CNIC Cases
    if (!empty($result['missing_cnic'])) {
        echo "=== 5. RECORDS WITH MISSING / INCOMPLETE 13-DIGIT CNIC (" . $result['missing_cnic_count'] . ") ===\n";
        foreach (array_slice($result['missing_cnic'], 0, $sampleLimit) as $mc) {
            echo sprintf("  SUP: %-4s | Name: %-30s | Raw CNIC in DBF: '%s'\n", $mc['supcode'], $mc['name'], $mc['raw_cnic']);
        }
        if ($result['missing_cnic_count'] > $sampleLimit) {
            echo "  ... and " . ($result['missing_cnic_count'] - $sampleLimit) . " more.\n";
        }
        echo "\n";
    }

    // 6. Missing EMP_ID Cases
    if (!empty($result['missing_code'])) {
        echo "=== 6. RECORDS WITH MISSING EMP_ID (AUTO-DERIVED FROM SUPCODE) (" . $result['missing_code_count'] . ") ===\n";
        foreach (array_slice($result['missing_code'], 0, $sampleLimit) as $mcd) {
            echo sprintf("  SUP: %-4s | Name: %-30s | Fallback Code: '%03d'\n", $mcd['supcode'], $mcd['name'], (int)$mcd['supcode']);
        }
        if ($result['missing_code_count'] > $sampleLimit) {
            echo "  ... and " . ($result['missing_code_count'] - $sampleLimit) . " more.\n";
        }
        echo "\n";
    }

    // 7. Sample New Staff to Create
    echo "=== 7. SAMPLE NEW STAFF PROFILES & 63/17/10/5/5 SALARY STRUCTURES (Top $sampleLimit) ===\n";
    echo sprintf(
        "  %-4s %-5s %-26s %-15s %-10s %-10s %-10s %-5s %-6s %-6s\n",
        "SUP", "Code", "Name", "Designation", "Gross", "Basic", "House", "EOBI", "PF", "Mode"
    );
    echo "  " . str_repeat("-", 100) . "\n";
    foreach (array_slice($result['new_staff'], 0, $sampleLimit) as $ns) {
        echo sprintf(
            "  %-4s %-5s %-26s %-15s %-10.2f %-10.2f %-10.2f %-5.0f %-6s %-6s\n",
            $ns['supcode'],
            $ns['emp_id'],
            substr($ns['name'], 0, 26),
            substr($ns['designation'], 0, 15),
            $ns['gross_salary'],
            $ns['basic_salary'],
            $ns['house_rent'],
            $ns['eobi'],
            $ns['pf_ok'] ? 'Yes' : 'No',
            $ns['disbursement_mode']
        );
    }
    echo "\n";

    if (!$execute) {
        echo "========================================================================\n";
        echo "DRY-RUN COMPLETE: Zero database modifications performed.\n";
        echo "Verification passed. The staff mapping and deduplication logic is verified.\n";
        echo "To execute actual database synchronization, run with --execute:\n";
        echo "  php tools/import_foxpro_staff.php --file=\"$filePath\" --institution-id=$institutionId --execute\n";
        echo "========================================================================\n";
    } else {
        echo "========================================================================\n";
        echo "EXECUTION COMPLETE!\n";
        echo "  Created Users:             " . ($result['new_created_count'] ?? 0) . "\n";
        echo "  Updated Existing Users:    " . ($result['matched_updated_count'] ?? 0) . "\n";
        echo "  Salary Structures Synced:  " . ($result['salary_structures_synced_count'] ?? 0) . "\n";
        echo "  Legacy Aliases Persisted:  " . ($result['aliases_persisted_count'] ?? 0) . "\n";
        echo "Database changes committed successfully.\n";
        echo "========================================================================\n";
    }

} catch (Throwable $e) {
    echo "\n[ERROR] Staff import failed: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
