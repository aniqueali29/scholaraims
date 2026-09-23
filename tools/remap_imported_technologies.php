<?php
/**
 * ScholarAIMS — Technology Re-Mapping Tool for FoxPro Imported Students
 *
 * Resolves discipline key mismatches from legacy FoxPro addmition.dbf:
 * 1. "Artificial Inte" (15-char field limit in DBF) -> Technology ID 1000 ("Artificial Intelligence", Code: AI)
 * 2. "C I T" (spaced legacy string in DBF)          -> Technology ID 8 ("C.I.T", Code: CIT)
 * 3. "R A C T" (spaced legacy string in DBF)        -> Technology ID 7 ("R.A.C.T", Code: RAC)
 *
 * Updates:
 * - technologies (sets missing codes for RACT and CIT)
 * - students (technology_id)
 * - student_admissions (technology_id synchronized with students)
 */

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run from the command line.\n");
}

$longOptions = [
    'dry-run',
    'execute',
    'yes-i-really-mean-it',
    'institution-id::'
];
$options = getopt('', $longOptions);

$isDryRun = isset($options['dry-run']) || !isset($options['execute']);
$isExecute = isset($options['execute']);
$institutionId = isset($options['institution-id']) ? (int)$options['institution-id'] : 1;

if ($isExecute && !isset($options['yes-i-really-mean-it'])) {
    fwrite(STDERR, "[BLOCKED] To execute database updates, pass --yes-i-really-mean-it\n");
    exit(1);
}

$conn = new mysqli('localhost', 'root', '', 'scholaraims');
if ($conn->connect_error) {
    fwrite(STDERR, "Database connection failed: " . $conn->connect_error . "\n");
    exit(1);
}

echo "=================================================================================\n";
echo "ScholarAIMS — Technology Re-Mapping Tool\n";
echo "Mode: " . ($isDryRun ? "DRY-RUN (Simulated, No Changes)" : "EXECUTE (Live Production Database)") . "\n";
echo "Institution ID: " . $institutionId . "\n";
echo "=================================================================================\n\n";

// Stage 1: Check Technologies Table Codes
echo ">>> Stage 1: Verifying Technology Definitions...\n";
$tech7 = $conn->query("SELECT id, name, code FROM technologies WHERE id = 7")->fetch_assoc();
$tech8 = $conn->query("SELECT id, name, code FROM technologies WHERE id = 8")->fetch_assoc();
$tech1000 = $conn->query("SELECT id, name, code FROM technologies WHERE id = 1000")->fetch_assoc();

echo "  Tech 7:    {$tech7['name']} | Current Code: " . ($tech7['code'] ?? 'NULL') . "\n";
echo "  Tech 8:    {$tech8['name']} | Current Code: " . ($tech8['code'] ?? 'NULL') . "\n";
echo "  Tech 1000: {$tech1000['name']} | Current Code: " . ($tech1000['code'] ?? 'NULL') . "\n";

if ($isExecute) {
    $conn->query("UPDATE technologies SET code = 'RAC' WHERE id = 7 AND (code IS NULL OR code = '')");
    $conn->query("UPDATE technologies SET code = 'CIT' WHERE id = 8 AND (code IS NULL OR code = '')");
    echo "  [UPDATED] Set code 'RAC' for Tech 7 and 'CIT' for Tech 8.\n";
}
echo "\n";

// Stage 2: Scan Target Student Records
echo ">>> Stage 2: Scanning Students Matching Discipline Criteria...\n";

// 1. Artificial Intelligence (roll_no LIKE '%-AIT-%' OR old_roll_no LIKE '%-AI-%')
$qAI = "SELECT id, roll_no, old_roll_no, name, technology_id FROM students WHERE institution_id = $institutionId AND (roll_no LIKE '%-AIT-%' OR old_roll_no LIKE '%-AI-%')";
$resAI = $conn->query($qAI);
$aiCount = $resAI->num_rows;
echo "  [AI] Matched students: $aiCount\n";

// 2. C.I.T ((roll_no LIKE '%-CIT-%' OR old_roll_no LIKE '%-CIT-%') AND technology_id = 4)
$qCIT = "SELECT id, roll_no, old_roll_no, name, technology_id FROM students WHERE institution_id = $institutionId AND (roll_no LIKE '%-CIT-%' OR old_roll_no LIKE '%-CIT-%') AND technology_id = 4";
$resCIT = $conn->query($qCIT);
$citCount = $resCIT->num_rows;
echo "  [CIT] Matched students with Tech 4 (Mechanical fallback): $citCount\n";

// 3. R.A.C.T ((roll_no LIKE '%-RAC-%' OR old_roll_no LIKE '%-RAC-%' OR roll_no LIKE '%-RCT-%') AND technology_id = 4)
$qRACT = "SELECT id, roll_no, old_roll_no, name, technology_id FROM students WHERE institution_id = $institutionId AND (roll_no LIKE '%-RAC-%' OR old_roll_no LIKE '%-RAC-%' OR roll_no LIKE '%-RCT-%') AND technology_id = 4";
$resRACT = $conn->query($qRACT);
$racCount = $resRACT->num_rows;
echo "  [RACT] Matched students with Tech 4 (Mechanical fallback): $racCount\n";
echo "\n";

// Stage 3: Scan Target Admission Records
echo ">>> Stage 3: Scanning Admissions Matching Target Students...\n";
$qAdmAI = "SELECT COUNT(*) as c FROM student_admissions sa JOIN students s ON sa.student_id = s.id WHERE s.institution_id = $institutionId AND (s.roll_no LIKE '%-AIT-%' OR s.old_roll_no LIKE '%-AI-%')";
$admAiCount = $conn->query($qAdmAI)->fetch_assoc()['c'];

$qAdmCIT = "SELECT COUNT(*) as c FROM student_admissions sa JOIN students s ON sa.student_id = s.id WHERE s.institution_id = $institutionId AND (s.roll_no LIKE '%-CIT-%' OR s.old_roll_no LIKE '%-CIT-%') AND sa.technology_id = 4";
$admCitCount = $conn->query($qAdmCIT)->fetch_assoc()['c'];

$qAdmRACT = "SELECT COUNT(*) as c FROM student_admissions sa JOIN students s ON sa.student_id = s.id WHERE s.institution_id = $institutionId AND (s.roll_no LIKE '%-RAC-%' OR s.old_roll_no LIKE '%-RAC-%' OR s.roll_no LIKE '%-RCT-%') AND sa.technology_id = 4";
$admRacCount = $conn->query($qAdmRACT)->fetch_assoc()['c'];

echo "  [AI Admissions]   Target rows: $admAiCount\n";
echo "  [CIT Admissions]  Target rows: $admCitCount\n";
echo "  [RACT Admissions] Target rows: $admRacCount\n";
echo "\n";

if ($isDryRun) {
    echo ">>> DRY-RUN COMPLETE: No changes were applied.\n";
    echo "To apply these updates, re-run with:\n";
    echo "  php tools/remap_imported_technologies.php --execute --yes-i-really-mean-it\n";
    exit(0);
}

// Stage 4: Execute Live Updates in a Transaction
echo ">>> Stage 4: Executing Live Technology Re-Mapping...\n";
$conn->begin_transaction();

try {
    // 1. Update AI Students
    $u1 = $conn->query("UPDATE students SET technology_id = 1000 WHERE institution_id = $institutionId AND (roll_no LIKE '%-AIT-%' OR old_roll_no LIKE '%-AI-%')");
    $u1Count = $conn->affected_rows;
    echo "  [OK] Updated $u1Count students to Technology 1000 (Artificial Intelligence)\n";

    // 2. Update CIT Students
    $u2 = $conn->query("UPDATE students SET technology_id = 8 WHERE institution_id = $institutionId AND (roll_no LIKE '%-CIT-%' OR old_roll_no LIKE '%-CIT-%') AND technology_id = 4");
    $u2Count = $conn->affected_rows;
    echo "  [OK] Updated $u2Count students to Technology 8 (C.I.T)\n";

    // 3. Update RACT Students
    $u3 = $conn->query("UPDATE students SET technology_id = 7 WHERE institution_id = $institutionId AND (roll_no LIKE '%-RAC-%' OR old_roll_no LIKE '%-RAC-%' OR roll_no LIKE '%-RCT-%') AND technology_id = 4");
    $u3Count = $conn->affected_rows;
    echo "  [OK] Updated $u3Count students to Technology 7 (R.A.C.T)\n";

    // 4. Synchronize student_admissions
    $uAdm = $conn->query("
        UPDATE student_admissions sa
        JOIN students s ON sa.student_id = s.id
        SET sa.technology_id = s.technology_id
        WHERE sa.institution_id = $institutionId AND sa.technology_id != s.technology_id
    ");
    $uAdmCount = $conn->affected_rows;
    echo "  [OK] Synchronized $uAdmCount student_admissions records with students.technology_id\n";

    $conn->commit();
    echo "  [COMMITTED] All technology mappings successfully updated.\n\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "[FAILED & ROLLED BACK] Error during technology re-mapping: " . $e->getMessage() . "\n");
    exit(1);
}

// Stage 5: Verification of Updated State
echo ">>> Stage 5: Final Post-Update Technology Counts in ScholarAIMS...\n";
$resFinal = $conn->query("
    SELECT t.id, t.code, t.name, COUNT(s.id) as student_count
    FROM technologies t
    LEFT JOIN students s ON s.technology_id = t.id AND s.institution_id = $institutionId
    GROUP BY t.id, t.code, t.name
    ORDER BY t.id ASC
");
while ($row = $resFinal->fetch_assoc()) {
    printf("  Tech ID %4d | Code: %-4s | %-25s | Students: %5d\n", $row['id'], $row['code'] ?? '-', $row['name'], $row['student_count']);
}

echo "\n>>> SUCCESS: Technology re-mapping completed cleanly.\n";
