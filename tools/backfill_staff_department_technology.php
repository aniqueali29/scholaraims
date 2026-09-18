<?php
/**
 * ScholarAIMS - Staff Department & Technology Backfill Tool
 *
 * Scoped, tenant-isolated CLI tool for populating department and technology
 * mappings from legacy FoxPro DBF archives.
 *
 * Usage:
 *   php tools/backfill_staff_department_technology.php --file="path/to/employee.dbf" [--institution-id=1] [--execute]
 */

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run from the command line.\n");
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PayrollService.php';

$options = getopt('', [
    'file::',
    'institution-id::',
    'execute'
]);

$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;
$execute = isset($options['execute']);

$candidatePaths = array_values(array_filter([
    $options['file'] ?? null,
    getenv('FOXPRO_EMPLOYEE_DBF') ?: null,
    'C:/Users/hp/Desktop/jinnah/employee.dbf',
    'C:/Users/Administrator/Desktop/jinnah/employee.dbf',
    dirname(__DIR__) . '/employee.dbf'
]));

$dbfFile = null;
foreach ($candidatePaths as $p) {
    if (!empty($p) && file_exists($p)) {
        $dbfFile = $p;
        break;
    }
}

echo "========================================================================\n";
echo "       ScholarAIMS Staff Department & Technology Backfill Tool          \n";
echo "========================================================================\n";
echo "Institution ID:  $institutionId\n";
echo "Source DBF:      " . ($dbfFile ?: 'None found (run with --file="path/to/employee.dbf")') . "\n";
echo "Execution Mode:  " . ($execute ? "EXECUTE (WRITING TO DATABASE)" : "DRY-RUN (AUDIT ONLY)") . "\n";
echo "------------------------------------------------------------------------\n\n";

// 1. Check employment_type normalization candidates strictly scoped to staff roles
$empCheck = $conn->query("
    SELECT COUNT(*) as cnt
    FROM users
    WHERE institution_id = $institutionId
      AND (employment_type IS NULL OR employment_type = '' OR employment_type NOT IN ('full_time','part_time','contract'))
      AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
");
$empFixCount = $empCheck ? (int)$empCheck->fetch_assoc()['cnt'] : 0;
echo "1. Invalid/Blank employment_type staff records to normalize: $empFixCount\n";

// 2. Check missing department_id candidates
$deptCheck = $conn->query("
    SELECT COUNT(*) as cnt
    FROM users
    WHERE institution_id = $institutionId
      AND (department_id IS NULL OR department_id = 0)
      AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
");
$deptFixCount = $deptCheck ? (int)$deptCheck->fetch_assoc()['cnt'] : 0;

// Resolve default DAE department for this tenant
$dStmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? AND (name LIKE '%D.A.E%' OR name LIKE '%DAE%' OR description LIKE '%DAE%') ORDER BY id ASC LIMIT 1");
$defaultDeptId = null;
$defaultDeptName = '';
if ($dStmt) {
    $dStmt->bind_param("i", $institutionId);
    $dStmt->execute();
    $dRow = $dStmt->get_result()->fetch_assoc();
    $dStmt->close();
    if ($dRow) {
        $defaultDeptId = (int)$dRow['id'];
        $defaultDeptName = $dRow['name'];
    }
}
echo "2. Staff missing Program Group: $deptFixCount -> Target Default: " . ($defaultDeptId ? "ID $defaultDeptId ($defaultDeptName)" : "None") . "\n";

// 3. Technologies mapping preview with strict tenant isolation
$techAssignedCount = 0;
$techMappings = [];

if ($dbfFile && $defaultDeptId) {
    $ps = new PayrollService($conn);
    $ref = new ReflectionMethod($ps, 'parseDbfFile');
    $ref->setAccessible(true);
    $parsed = $ref->invoke($ps, $dbfFile);
    $records = $parsed['records'] ?? [];

    $techLookup = [];
    $tRes = $conn->query("SELECT id, name FROM technologies WHERE dept_id = $defaultDeptId");
    while ($tr = $tRes->fetch_assoc()) {
        $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $tr['name']));
        $techLookup[$norm] = (int)$tr['id'];
    }

    // Tenant-isolated alias lookup joined to users to guarantee institution match
    $aliasStmt = $conn->prepare("
        SELECT a.staff_id, a.legacy_code
        FROM payroll_staff_legacy_aliases a
        JOIN users u ON a.staff_id = u.id AND u.institution_id = a.institution_id
        WHERE a.institution_id = ?
          AND a.legacy_code_type = 'SUPCODE'
          AND u.role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
    ");
    $staffBySupcode = [];
    if ($aliasStmt) {
        $aliasStmt->bind_param("i", $institutionId);
        $aliasStmt->execute();
        $aRes = $aliasStmt->get_result();
        while ($ar = $aRes->fetch_assoc()) {
            $staffBySupcode[(string)$ar['legacy_code']] = (int)$ar['staff_id'];
        }
        $aliasStmt->close();
    }

    foreach ($records as $r) {
        if (!empty($r['_is_deleted'])) continue;
        $supcode = trim((string)($r['SUPCODE'] ?? ''));
        if ($supcode === '' || !isset($staffBySupcode[$supcode])) continue;
        $staffId = $staffBySupcode[$supcode];

        $rawDept = trim((string)($r['DEPARTMENT'] ?? ''));
        if ($rawDept === '') continue;
        $normDept = strtolower(preg_replace('/[^a-z0-9]/i', '', $rawDept));

        if (isset($techLookup[$normDept])) {
            $techId = $techLookup[$normDept];
            $techMappings[] = [
                'staff_id' => $staffId,
                'name'     => $r['NAME'],
                'supcode'  => $supcode,
                'raw_dept' => $rawDept,
                'tech_id'  => $techId
            ];
            $techAssignedCount++;
        }
    }
}

echo "3. Technology assignments detected from DBF: $techAssignedCount\n";
echo "   Sample mappings:\n";
foreach (array_slice($techMappings, 0, 5) as $tm) {
    echo "   - Staff #{$tm['staff_id']} ({$tm['name']}, SUP {$tm['supcode']}): DBF '{$tm['raw_dept']}' -> Tech ID {$tm['tech_id']}\n";
}
echo "------------------------------------------------------------------------\n\n";

if (!$execute) {
    echo "DRY-RUN completed. To execute changes, run:\n";
    echo "  php tools/backfill_staff_department_technology.php --file=\"path/to/employee.dbf\" --execute\n";
    exit(0);
}

// EXECUTE
$conn->begin_transaction();
try {
    // 1. Normalize employment_type strictly scoped to staff
    $conn->query("
        UPDATE users
        SET employment_type = 'full_time'
        WHERE institution_id = $institutionId
          AND (employment_type IS NULL OR employment_type = '' OR employment_type NOT IN ('full_time','part_time','contract'))
          AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
    ");
    echo "-> Normalized employment_type for $empFixCount users.\n";

    // 2. Assign default DAE department
    if ($defaultDeptId) {
        $uStmt = $conn->prepare("
            UPDATE users
            SET department_id = ?
            WHERE institution_id = ?
              AND (department_id IS NULL OR department_id = 0)
              AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
        ");
        $uStmt->bind_param("ii", $defaultDeptId, $institutionId);
        $uStmt->execute();
        $uStmt->close();
        echo "-> Assigned department_id = $defaultDeptId ($defaultDeptName) to $deptFixCount users.\n";
    }

    // 3. Assign technologies scoped to tenant
    $insCount = 0;
    if (!empty($techMappings)) {
        $insTech = $conn->prepare("
            INSERT IGNORE INTO user_technologies (user_id, technology_id)
            SELECT ?, t.id
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id
            WHERE t.id = ? AND d.institution_id = ?
        ");
        foreach ($techMappings as $tm) {
            $insTech->bind_param("iii", $tm['staff_id'], $tm['tech_id'], $institutionId);
            $insTech->execute();
            if ($conn->affected_rows > 0) {
                $insCount++;
            }
        }
        $insTech->close();
        echo "-> Assigned $insCount new technology mappings in user_technologies.\n";
    }

    $conn->commit();
    echo "\nSUCCESS: Backfill completed cleanly and committed to database!\n";
} catch (Throwable $e) {
    $conn->rollback();
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
