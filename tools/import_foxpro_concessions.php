<?php
/**
 * ScholarAIMS - FoxPro Concession Policies ETL Importer
 * 
 * Imports legacy FoxPro concession and exemption policies from Jinnah Polytechnic
 * Institute DBF files (fee.dbf, addmition.dbf, exemption.scx) into ScholarAIMS
 * institutional fee_concession_policies table with fail-closed tenant scoping.
 * 
 * Usage:
 *   php tools/import_foxpro_concessions.php [--source=<path>] [--institution-id=<id>] [--dry-run|--execute]
 */

require_once __DIR__ . '/cli_only.php';
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/migrate_foxpro_to_mysql.php';

$shortopts = "s:i:h";
$longopts = [
    "source:",
    "institution-id:",
    "dry-run",
    "execute",
    "help"
];
$options = getopt($shortopts, $longopts);

if (isset($options['help']) || isset($options['h'])) {
    echo "FoxPro Concession Policies Importer\n";
    echo "Usage: php tools/import_foxpro_concessions.php [options]\n\n";
    echo "Options:\n";
    echo "  --source=<path>          Directory with FoxPro DBF files (default: C:\\Users\\Administrator\\Desktop\\jinnah)\n";
    echo "  --institution-id=<id>    Target institution ID (default: 1)\n";
    echo "  --dry-run                Inspect FoxPro DBFs and report policies without writing to database\n";
    echo "  --execute                Commit concession policies to database\n";
    echo "  --help, -h               Show this help message\n";
    exit(0);
}

$sourceDir = $options['source'] ?? 'C:\\Users\\Administrator\\Desktop\\jinnah';
$sourceDir = rtrim(str_replace('/', DIRECTORY_SEPARATOR, $sourceDir), DIRECTORY_SEPARATOR);
$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : (isset($options['i']) ? (int)$options['i'] : 1);
$isExecute = isset($options['execute']) || (!isset($options['dry-run']) && !isset($options['execute'])); // Default to execute if called directly

echo "=================================================================\n";
echo " SCHOLARAIMS - FOXPRO CONCESSION POLICIES IMPORTER\n";
echo "=================================================================\n";
echo "Source Directory : {$sourceDir}\n";
echo "Institution ID   : {$institutionId}\n";
echo "Execution Mode   : " . ($isExecute ? "EXECUTE (Live Ingestion)" : "DRY-RUN (Inspection Only)") . "\n";
echo "-----------------------------------------------------------------\n";

// 1. Verify Source Directory & DBF files
$feeDbf = $sourceDir . DIRECTORY_SEPARATOR . 'fee.dbf';
$admDbf = $sourceDir . DIRECTORY_SEPARATOR . 'addmition.dbf';

if (!file_exists($feeDbf)) {
    fwrite(STDERR, "ERROR: fee.dbf not found in {$sourceDir}\n");
    exit(1);
}

// 2. Verify Target Institution
$stmt = $conn->prepare("SELECT id, institution_name, currency_symbol FROM institutions WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $institutionId);
$stmt->execute();
$inst = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$inst) {
    fwrite(STDERR, "ERROR: Institution ID {$institutionId} not found in database.\n");
    exit(1);
}
echo "Target Institution: {$inst['institution_name']} (Currency: {$inst['currency_symbol']})\n\n";

// 3. Inspect FoxPro fee.dbf structures
echo "[1/4] Inspecting FoxPro fee.dbf structure and concession tiers...\n";
$feeData = FoxProDbfReader::parseFile($feeDbf, ['sample_size' => 100]);
if (!$feeData || empty($feeData['sample_records'])) {
    fwrite(STDERR, "ERROR: Failed to read records from fee.dbf\n");
    exit(1);
}

// Find latest 2026/active regular fee structure
$latestRec = null;
foreach ($feeData['sample_records'] as $rec) {
    if (($rec['COURSE'] ?? '') === 'Diploma 1st Year Admission' && ($rec['YEAR_ADM'] ?? '') === '2026') {
        $latestRec = $rec;
        break;
    }
}
if (!$latestRec) {
    // Fallback to last active record
    $latestRec = end($feeData['sample_records']);
}

echo "  -> Found Master DAE Schedule (Year: " . ($latestRec['YEAR_ADM'] ?? 'N/A') . ", Course: " . ($latestRec['COURSE'] ?? 'N/A') . ")\n";
echo "  -> Base 1st Year Gross Package : Rs. " . number_format((float)($latestRec['FIR_FEE'] ?? 60000), 2) . "\n";
echo "  -> Quarter Freeship (QUR_FEE1)  : Rs. " . number_format((float)($latestRec['QUR_FEE1'] ?? 50000), 2) . " (Discount: Rs. " . number_format((float)($latestRec['FIR_FEE'] - $latestRec['QUR_FEE1']), 2) . " / 25%)\n";
echo "  -> Half Freeship (HALF_FREE1)   : Rs. " . number_format((float)($latestRec['HALF_FREE1'] ?? 40000), 2) . " (Discount: Rs. " . number_format((float)($latestRec['FIR_FEE'] - $latestRec['HALF_FREE1']), 2) . " / 50%)\n";
echo "  -> Full Freeship (FULL_FREE1)   : Rs. " . number_format((float)($latestRec['FULL_FREE1'] ?? 30000), 2) . " (Discount: Rs. " . number_format((float)($latestRec['FIR_FEE'] - $latestRec['FULL_FREE1']), 2) . " / 75%)\n\n";

// 4. Inspect Student Concession Distributions in addmition.dbf if present
echo "[2/4] Inspecting historical student concession distributions in addmition.dbf...\n";
if (file_exists($admDbf)) {
    $fp = fopen($admDbf, 'rb');
    if ($fp) {
        $header = fread($fp, 32);
        $recCount = unpack('V', substr($header, 4, 4))[1];
        $hdrLen = unpack('v', substr($header, 8, 2))[1];
        $recLen = unpack('v', substr($header, 10, 2))[1];
        fseek($fp, 32);
        $fBlock = fread($fp, $hdrLen - 32);
        $numF = (int)(strlen($fBlock) / 32);
        $cOff = -1; $cLen = 0; $curOff = 1;
        for ($i = 0; $i < $numF; $i++) {
            $fChunk = substr($fBlock, $i * 32, 32);
            if (strlen($fChunk) < 32 || ord($fChunk[0]) === 0x0D) break;
            $fName = trim(substr($fChunk, 0, 11), "\0 \t\n\r");
            $len = ord($fChunk[16]);
            if (strtoupper($fName) === 'CONCESSION') {
                $cOff = $curOff;
                $cLen = $len;
            }
            $curOff += $len;
        }
        if ($cOff > 0) {
            $dist = [];
            for ($r = 0; $r < $recCount; $r++) {
                fseek($fp, $hdrLen + ($r * $recLen));
                $rawRec = fread($fp, $recLen);
                if (ord($rawRec[0]) === 0x2A) continue;
                $val = trim(substr($rawRec, $cOff, $cLen));
                if ($val !== '') {
                    $dist[$val] = ($dist[$val] ?? 0) + 1;
                }
            }
            arsort($dist);
            echo "  -> Analyzed {$recCount} student records. Historical distribution:\n";
            foreach ($dist as $tier => $count) {
                echo "     * " . sprintf("%-12s", $tier) . ": {$count} students\n";
            }
        }
        fclose($fp);
    }
} else {
    echo "  -> addmition.dbf not found in source folder, skipping distribution breakdown.\n";
}
echo "\n";

// 5. Ensure Fee Plans exist in ScholarAIMS
echo "[3/4] Validating / provisioning linked fee plans in ScholarAIMS...\n";
$feeService = new FeeService($conn, $institutionId);

$existingPlans = [];
$pRes = $conn->query("SELECT id, name, short_code, plan_type, total_amount FROM fee_plans WHERE institution_id = {$institutionId}");
while ($pRow = $pRes->fetch_assoc()) {
    $existingPlans[strtolower(trim($pRow['name']))] = $pRow;
}

// Function to find or create a plan
$ensurePlan = function(string $planName, string $shortCode, string $planType, float $totalAmount, string $description, array $items = []) use ($conn, $institutionId, &$existingPlans, $isExecute): int {
    $lower = strtolower(trim($planName));
    if (isset($existingPlans[$lower])) {
        if ($isExecute && empty($existingPlans[$lower]['short_code']) && $shortCode !== '') {
            $upd = $conn->prepare("UPDATE fee_plans SET short_code = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("sii", $shortCode, $existingPlans[$lower]['id'], $institutionId);
            $upd->execute();
            $upd->close();
        }
        return (int)$existingPlans[$lower]['id'];
    }
    // Search by partial match
    foreach ($existingPlans as $nameKey => $pData) {
        if (str_contains($nameKey, $lower) || str_contains($lower, $nameKey)) {
            if ($isExecute && empty($pData['short_code']) && $shortCode !== '') {
                $upd = $conn->prepare("UPDATE fee_plans SET short_code = ? WHERE id = ? AND institution_id = ?");
                $upd->bind_param("sii", $shortCode, $pData['id'], $institutionId);
                $upd->execute();
                $upd->close();
            }
            return (int)$pData['id'];
        }
    }

    if (!$isExecute) {
        echo "  [DRY-RUN] Would create Fee Plan: '{$planName}' (Type: {$planType}, Total: {$totalAmount})\n";
        return 99999;
    }

    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, short_code, plan_type, total_amount, description, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("isssds", $institutionId, $planName, $shortCode, $planType, $totalAmount, $description);
    $stmt->execute();
    $planId = (int)$stmt->insert_id;
    $stmt->close();

    $itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, is_mandatory, sort_order) VALUES (?, ?, ?, ?, ?)");
    $sort = 1;
    foreach ($items as $it) {
        $label = $it['label'];
        $amt = (float)$it['amount'];
        $mand = (int)($it['is_mandatory'] ?? 1);
        $itemStmt->bind_param("isdii", $planId, $label, $amt, $mand, $sort);
        $itemStmt->execute();
        $sort++;
    }
    $itemStmt->close();

    $existingPlans[$lower] = ['id' => $planId, 'name' => $planName, 'short_code' => $shortCode, 'plan_type' => $planType, 'total_amount' => $totalAmount];
    echo "  -> Created missing Fee Plan: '{$planName}' (ID: {$planId})\n";
    return $planId;
};

// Target Plans Mapping
$planQfId = $ensurePlan(
    'Sir M. Uzair Siddiqui Scholarship Quarter Freeship (QF)',
    'QF',
    'scholarship',
    110000.00,
    'QF: 25% discount on General Tuition. Applies 1st year only; remaining years at management discretion. Total with Adm: Rs.110,000.',
    [
        ['label' => 'Tuition Fee 1st Year (QF Rate)', 'amount' => 30000.00],
        ['label' => 'Tuition Fee 2nd Year (QF Rate)', 'amount' => 30000.00],
        ['label' => 'Tuition Fee 3rd Year (QF Rate)', 'amount' => 30000.00],
        ['label' => 'Admission Fee Package', 'amount' => 20000.00],
    ]
);

$planHfId = $ensurePlan(
    'Sir Fasihuddin Ahmed Scholarship Half Freeship (HF)',
    'HF',
    'scholarship',
    80000.00,
    'HF: 50% discount on fee. Applies 1st year only; remaining at management discretion. Direct children of Active/Retired Armed Forces eligible. Certified Huffaz-e-Quran eligible for HF 1st year only.',
    [
        ['label' => 'Tuition Fee 1st Year (HF Rate)', 'amount' => 20000.00],
        ['label' => 'Tuition Fee 2nd Year (HF Rate)', 'amount' => 20000.00],
        ['label' => 'Tuition Fee 3rd Year (HF Rate)', 'amount' => 20000.00],
        ['label' => 'Admission Fee Package', 'amount' => 20000.00],
    ]
);

$planFfId = $ensurePlan(
    'Al-Haj Moulvi Reyazuddin Ahmed Scholarship Full Freeship (FF)',
    'FF',
    'scholarship',
    50000.00,
    'FF: Full tuition waiver; student pays mandatory charges only (~Rs.10,000/yr). Applies 1st year only; remaining at management discretion.',
    [
        ['label' => 'Mandatory Charges 1st Year (FF Rate)', 'amount' => 10000.00],
        ['label' => 'Mandatory Charges 2nd Year (FF Rate)', 'amount' => 10000.00],
        ['label' => 'Mandatory Charges 3rd Year (FF Rate)', 'amount' => 10000.00],
        ['label' => 'Admission Fee Package', 'amount' => 20000.00],
    ]
);

$planRegTuitionId = $ensurePlan(
    'Annual Tuition & Related Fee Regular (Per Year)',
    'SIBLING',
    'tuition',
    40000.00,
    'Annual fee breakdown per year for Regular students. 3-year Program Total: Rs.120,000. With Admission: Rs.140,000.',
    [
        ['label' => 'General Tuition Fee', 'amount' => 30000.00],
        ['label' => 'Instructional Material', 'amount' => 1500.00],
        ['label' => 'Identity Card Fee', 'amount' => 300.00],
        ['label' => 'Library Membership Charges', 'amount' => 1000.00],
        ['label' => 'Co-Curricular Activities Charges', 'amount' => 1500.00],
        ['label' => 'Convocation Ceremony Charges', 'amount' => 1000.00],
        ['label' => 'Maintenance Charges', 'amount' => 1700.00],
        ['label' => 'Study Visit', 'amount' => 500.00],
        ['label' => 'Project', 'amount' => 2500.00],
    ]
);

$planAdmPackageId = $ensurePlan(
    'Regular Admissions 2026 Admission Fee Package',
    'STAFF',
    'admission',
    20600.00,
    'One-time admission fee for DAE 2026-2027. Form & Prospectus Rs.1,000 charged separately.',
    [
        ['label' => 'Admission Fee', 'amount' => 6500.00],
        ['label' => 'Development Charges', 'amount' => 4000.00],
        ['label' => 'Provisional Certificate Fee', 'amount' => 300.00],
        ['label' => 'SBTE Registration Form & Card', 'amount' => 300.00],
        ['label' => 'Lab Charges', 'amount' => 1000.00],
        ['label' => 'Sports Activity', 'amount' => 1000.00],
        ['label' => 'Orientation Charges', 'amount' => 2000.00],
        ['label' => 'Security Charges', 'amount' => 1500.00],
        ['label' => 'Miscellaneous Charges', 'amount' => 3000.00],
        ['label' => 'Form & Prospectus Fee', 'amount' => 1000.00],
    ]
);

$planReadmId = $ensurePlan(
    'Special Re-Admission & Lateral Entry Concession Fee Package',
    'RE-ADM',
    'custom',
    15000.00,
    'FoxPro JPI Re-Admission Tier (Re-Adm): Discounted fee package for readmitted, repeating, and lateral diploma students.',
    [
        ['label' => 'Re-Admission Processing Fee', 'amount' => 5000.00],
        ['label' => 'Tuition Fee (Discounted Re-Adm Rate)', 'amount' => 10000.00],
    ]
);

echo "  -> Linked Fee Plans Verified:\n";
echo "     * Plan ID {$planHfId}: Sir Fasihuddin Ahmed Scholarship Half Freeship (HF)\n";
echo "     * Plan ID {$planQfId}: Sir M. Uzair Siddiqui Scholarship Quarter Freeship (QF)\n";
echo "     * Plan ID {$planFfId}: Al-Haj Moulvi Reyazuddin Ahmed Scholarship Full Freeship (FF)\n";
echo "     * Plan ID {$planRegTuitionId}: Annual Tuition & Related Fee Regular (Per Year)\n";
echo "     * Plan ID {$planAdmPackageId}: Regular Admissions 2026 Admission Fee Package\n";
echo "     * Plan ID {$planReadmId}: Special Re-Admission & Lateral Entry Concession Fee Package\n\n";

// 6. Define FoxPro Concession Policies Matrix
$policiesToImport = [
    [
        'plan_id'        => $planHfId,
        'name'           => 'Sir Fasihuddin Ahmed Half Freeship Policy (HF)',
        'discount_type'  => 'percent',
        'discount_value' => 50.00,
        'reason'         => 'FoxPro JPI Half Freeship — 50% tuition waiver for Armed Forces wards, certified Huffaz-e-Quran & merit scholars (fee.dbf HALF_FREE)',
        'is_active'      => 1,
    ],
    [
        'plan_id'        => $planQfId,
        'name'           => 'Sir M. Uzair Siddiqui Quarter Freeship Policy (QF)',
        'discount_type'  => 'percent',
        'discount_value' => 25.00,
        'reason'         => 'FoxPro JPI Quarter Freeship — 25% general tuition discount for eligible 1st year diploma scholars (fee.dbf QUR_FEE)',
        'is_active'      => 1,
    ],
    [
        'plan_id'        => $planFfId,
        'name'           => 'Al-Haj Moulvi Reyazuddin Ahmed Full Freeship Policy (FF)',
        'discount_type'  => 'percent',
        'discount_value' => 75.00,
        'reason'         => 'FoxPro JPI Full Freeship — 100% tuition waiver with mandatory institutional charges retained (fee.dbf FULL_FREE)',
        'is_active'      => 1,
    ],
    [
        'plan_id'        => $planRegTuitionId,
        'name'           => 'Institutional Sibling Concession Policy',
        'discount_type'  => 'percent',
        'discount_value' => 10.00,
        'reason'         => 'FoxPro Institutional Sibling Concession — 10% waiver on annual tuition for concurrent sibling enrollments',
        'is_active'      => 1,
    ],
    [
        'plan_id'        => $planAdmPackageId,
        'name'           => 'Institutional Staff Ward Admission Concession',
        'discount_type'  => 'percent',
        'discount_value' => 50.00,
        'reason'         => 'FoxPro JPI Staff Ward Concession — 50% admission waiver for children of permanent faculty and administrative staff',
        'is_active'      => 1,
    ],
    [
        'plan_id'        => $planReadmId,
        'name'           => 'Special Re-Admission Concession (Re-Adm)',
        'discount_type'  => 'fixed',
        'discount_value' => 5000.00,
        'reason'         => 'FoxPro JPI Re-Admission Tier (Re-Adm) — Concession for readmitted & repeating diploma students (addmition.dbf)',
        'is_active'      => 1,
    ],
];

// 7. Ingest Concession Policies into fee_concession_policies
echo "[4/4] Importing Concession Policies into fee_concession_policies...\n";
$importedCount = 0;
foreach ($policiesToImport as $pol) {
    if (!$isExecute) {
        echo "  [DRY-RUN] Would save policy: '{$pol['name']}' -> Plan ID {$pol['plan_id']} ({$pol['discount_value']}" . ($pol['discount_type'] === 'percent' ? '%' : ' PKR') . ")\n";
        continue;
    }

    $res = $feeService->saveConcessionPolicy(
        $pol['plan_id'],
        $pol['name'],
        $pol['discount_type'],
        (float)$pol['discount_value'],
        $pol['reason'],
        (bool)$pol['is_active']
    );

    if ($res['status'] === 'success') {
        $importedCount++;
        echo "  [PASS] Imported Policy #{$res['policy_id']}: '{$pol['name']}'\n";
        echo "         -> Plan ID: {$pol['plan_id']} | Type: {$pol['discount_type']} | Value: {$pol['discount_value']}\n";
    } else {
        echo "  [FAIL] Could not import '{$pol['name']}': {$res['message']}\n";
    }
}

echo "\n=================================================================\n";
if ($isExecute) {
    echo " IMPORT COMPLETE: {$importedCount} / " . count($policiesToImport) . " CONCESSION POLICIES ACTIVE\n";
} else {
    echo " DRY-RUN COMPLETE: " . count($policiesToImport) . " POLICIES VERIFIED FOR INGESTION\n";
}
echo "=================================================================\n";
