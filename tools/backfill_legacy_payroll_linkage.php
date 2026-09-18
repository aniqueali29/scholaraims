<?php
/**
 * ScholarAIMS - Tenant-Scoped Historical Payroll Linkage Backfill Tool
 * Resolves and links unlinked records in legacy_payroll_archive to staff users.
 *
 * Usage:
 *   php tools/backfill_legacy_payroll_linkage.php --institution-id=1 [--dry-run] [--execute]
 */

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run from the command line.\n");
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

$options = getopt('', [
    'institution-id:',
    'dry-run',
    'execute'
]);

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$execute = isset($options['execute']) && !isset($options['dry-run']);

if ($institutionId <= 0) {
    echo "ERROR: Valid --institution-id required.\n";
    exit(1);
}

$payrollService = new PayrollService($conn);

echo "========================================================================\n";
echo "      ScholarAIMS Historical Payroll Linkage Backfill Tool             \n";
echo "========================================================================\n";
echo "Institution ID: $institutionId\n";
echo "Execution Mode: " . ($execute ? "EXECUTE (Updating Database)" : "DRY-RUN (Safe - Zero Writes)") . "\n";
echo "------------------------------------------------------------------------\n\n";

// 1. Fetch total archive counts
$totalStmt = $conn->prepare("SELECT COUNT(*) as total, COUNT(CASE WHEN staff_id IS NOT NULL THEN 1 END) as linked, COUNT(CASE WHEN staff_id IS NULL THEN 1 END) as unlinked FROM legacy_payroll_archive WHERE institution_id = ?");
$totalStmt->bind_param("i", $institutionId);
$totalStmt->execute();
$stats = $totalStmt->get_result()->fetch_assoc();
$totalStmt->close();

$totalRows = (int)$stats['total'];
$alreadyLinked = (int)$stats['linked'];
$unlinked = (int)$stats['unlinked'];

echo "=== 1. CURRENT ARCHIVE STATUS ===\n";
echo "  Total Archive Rows:      $totalRows\n";
echo "  Already Linked Rows:     $alreadyLinked\n";
echo "  Unlinked Rows to Check:  $unlinked\n\n";

if ($unlinked === 0) {
    echo "All historical archive rows are already linked to staff users. No action needed.\n";
    exit(0);
}

// 2. Scan unlinked rows
$unlinkedStmt = $conn->prepare("SELECT id, supcode, employee_code, staff_name, source_table FROM legacy_payroll_archive WHERE institution_id = ? AND staff_id IS NULL");
$unlinkedStmt->bind_param("i", $institutionId);
$unlinkedStmt->execute();
$res = $unlinkedStmt->get_result();

$resolvedByAlias = 0;
$resolvedByName = 0;
$unresolvable = 0;
$updates = []; // [id => staff_id]
$sampleUnresolved = [];

// Preload active staff names for tenant to perform safe fuzzy name matching
$usersRes = $conn->prepare("SELECT id, name FROM users WHERE institution_id = ? AND role IN ('staff','teacher','admin','principal','accountant')");
$usersRes->bind_param("i", $institutionId);
$usersRes->execute();
$uRows = $usersRes->get_result()->fetch_all(MYSQLI_ASSOC);
$usersRes->close();

$staffByName = [];
foreach ($uRows as $u) {
    $clean = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/^(mr\.|mrs\.|ms\.|dr\.|engr\.|syed|prof\.)\s+/i', '', trim($u['name']))));
    if ($clean !== '') {
        $staffByName[$clean] = (int)$u['id'];
    }
}

while ($r = $res->fetch_assoc()) {
    $rowId = (int)$r['id'];
    $supcode = $r['supcode'];
    $empCode = $r['employee_code'];
    $staffName = $r['staff_name'];
    $src = $r['source_table'];

    // Tier 1: Try alias table resolution (SUPCODE / EMP_ID)
    $staffId = $payrollService->resolveLegacyStaffId($institutionId, $supcode, $empCode, $src);
    if ($staffId) {
        $resolvedByAlias++;
        $updates[$rowId] = $staffId;
        continue;
    }

    // Tier 2: Try normalized name matching
    $rawNorm = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/^(mr\.|mrs\.|ms\.|dr\.|engr\.|syed|prof\.)\s+/i', '', trim($staffName))));
    $strippedNorm = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/^(mr\.|mrs\.|ms\.|dr\.|engr\.|syed|prof\.)\s+/i', '', trim(preg_replace('/\([^)]*\)/', '', $staffName)))));
    $variantNorm = str_replace('shehbaz', 'shahbaz', $strippedNorm);

    $matchedStaffId = null;
    foreach ([$rawNorm, $strippedNorm, $variantNorm] as $cand) {
        if ($cand !== '' && isset($staffByName[$cand])) {
            $matchedStaffId = $staffByName[$cand];
            break;
        }
    }

    if ($matchedStaffId) {
        $resolvedByName++;
        $updates[$rowId] = $matchedStaffId;
        continue;
    }

    $unresolvable++;
    if (count($sampleUnresolved) < 10) {
        $sampleUnresolved[] = [
            'id' => $rowId,
            'supcode' => $supcode ?: 'BLANK',
            'code' => $empCode ?: 'BLANK',
            'name' => $staffName
        ];
    }
}
$unlinkedStmt->close();

echo "=== 2. RESOLUTION ANALYSIS ===\n";
echo "  Resolved via Aliases (SUPCODE/EMP_ID): $resolvedByAlias\n";
echo "  Resolved via Staff Name Matching:      $resolvedByName\n";
echo "  Total Newly Resolvable:                " . ($resolvedByAlias + $resolvedByName) . "\n";
echo "  Remaining Unresolvable:                $unresolvable\n\n";

if (!empty($sampleUnresolved)) {
    echo "=== Sample Unresolvable Rows ===\n";
    foreach ($sampleUnresolved as $su) {
        echo sprintf("  ID #%-5d | SUP: %-6s | Code: %-12s | Name: %s\n", $su['id'], $su['supcode'], $su['code'], $su['name']);
    }
    echo "\n";
}

if (!$execute) {
    echo "========================================================================\n";
    echo "DRY-RUN COMPLETE: Zero database modifications performed.\n";
    echo "To execute actual database update, run with --execute:\n";
    echo "  php tools/backfill_legacy_payroll_linkage.php --institution-id=$institutionId --execute\n";
    echo "========================================================================\n";
} else {
    $conn->begin_transaction();
    try {
        $updStmt = $conn->prepare("UPDATE legacy_payroll_archive SET staff_id = ? WHERE id = ? AND institution_id = ?");
        $updated = 0;
        foreach ($updates as $rowId => $staffId) {
            $updStmt->bind_param("iii", $staffId, $rowId, $institutionId);
            $updStmt->execute();
            $updated++;
            if ($updated % 500 === 0 && $updated > 0) {
                $conn->commit();
                $conn->begin_transaction();
                echo "Committed $updated backfill updates...\n";
            }
        }
        $conn->commit();
        $updStmt->close();

        echo "========================================================================\n";
        echo "BACKFILL EXECUTION COMPLETE!\n";
        echo "  Successfully updated $updated rows with resolved staff_id.\n";
        echo "  Remaining unlinked rows: $unresolvable.\n";
        echo "========================================================================\n";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "ERROR during backfill: " . $e->getMessage() . "\n";
        exit(1);
    }
}
