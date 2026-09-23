<?php
/**
 * ScholarAIMS — Canonical College Roll Number Harmonization Tool
 *
 * Resolves the FoxPro legacy column naming inversion:
 * - FoxPro stored the primary operational college roll number (e.g. 26-AI-1, 26-SWT-1) in `OLD_ROLL_N`.
 * - FoxPro stored the SBTE/Board registration code (e.g. 26-DAE-AIT-M-R-1) in `ROLL_NO`.
 *
 * This tool:
 * 1. Sets students.roll_no to the operational college roll number (e.g. 26-AI-1).
 * 2. Safely preserves the SBTE board registration code in students.old_roll_no.
 * 3. Synchronizes student_admissions.roll_number with students.roll_no.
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
echo "ScholarAIMS — Canonical Roll Number Harmonization Tool\n";
echo "Mode: " . ($isDryRun ? "DRY-RUN (Simulated, No Changes)" : "EXECUTE (Live Production Database)") . "\n";
echo "Institution ID: " . $institutionId . "\n";
echo "=================================================================================\n\n";

// Stage 1: Scan Target Students
echo ">>> Stage 1: Scanning Eligible Students for Roll Number Harmonization...\n";
$qEligible = "
    SELECT id, session_id, roll_no, old_roll_no, name
    FROM students
    WHERE institution_id = $institutionId
      AND roll_no LIKE '%-DAE-%'
      AND old_roll_no IS NOT NULL
      AND old_roll_no != ''
";
$resEligible = $conn->query($qEligible);
$eligibleCount = $resEligible->num_rows;
echo "  [FOUND] $eligibleCount students with DAE registration in roll_no and college roll in old_roll_no.\n\n";

// Sample AI students preview
echo ">>> Previewing Sample AI Students Before Harmonization:\n";
$resAI = $conn->query("
    SELECT id, roll_no, old_roll_no, name
    FROM students
    WHERE institution_id = $institutionId AND technology_id = 1000
    ORDER BY id ASC
    LIMIT 5
");
while ($r = $resAI->fetch_assoc()) {
    echo "  Current roll_no: '{$r['roll_no']}' | old_roll_no: '{$r['old_roll_no']}' | {$r['name']}\n";
    echo "  --> After update: roll_no: '{$r['old_roll_no']}' | old_roll_no: '{$r['roll_no']}'\n";
}
echo "\n";

if ($isDryRun) {
    echo ">>> DRY-RUN COMPLETE: No changes applied.\n";
    echo "To execute harmonization on live database, run:\n";
    echo "  php tools/swap_canonical_roll_numbers.php --execute --yes-i-really-mean-it\n";
    exit(0);
}

// Stage 2: Execute in a Safe Transaction
echo ">>> Stage 2: Executing Live Roll Number Harmonization...\n";
$conn->begin_transaction();

try {
    // 1. Swap students roll_no and old_roll_no simultaneously using a subquery join
    $conn->query("
        UPDATE students s
        JOIN (
            SELECT id, roll_no, old_roll_no 
            FROM students 
            WHERE institution_id = $institutionId
              AND roll_no LIKE '%-DAE-%' 
              AND old_roll_no IS NOT NULL 
              AND old_roll_no != ''
        ) tmp ON s.id = tmp.id
        SET s.roll_no = tmp.old_roll_no, s.old_roll_no = tmp.roll_no
    ");
    $swappedStudents = $conn->affected_rows;
    echo "  [OK] Successfully swapped roll numbers for $swappedStudents students.\n";

    // 2. Identify any legacy duplicate student_ids in admissions to prevent constraint violations on historical archives
    $conflicts = [];
    $resC = $conn->query("
        SELECT student_id, academic_session_id 
        FROM student_admissions 
        WHERE status = 'active' AND institution_id = $institutionId
        GROUP BY student_id, academic_session_id 
        HAVING COUNT(*) > 1
    ");
    while ($r = $resC->fetch_assoc()) {
        $conflicts[] = (int)$r['student_id'];
    }
    $conflictClause = !empty($conflicts) ? "AND sa.student_id NOT IN (" . implode(',', $conflicts) . ")" : "";

    // 3. Synchronize student_admissions.roll_number
    $conn->query("
        UPDATE student_admissions sa
        JOIN students s ON sa.student_id = s.id
        SET sa.roll_number = s.roll_no
        WHERE sa.institution_id = $institutionId AND sa.roll_number != s.roll_no $conflictClause
    ");
    $syncedAdmissions = $conn->affected_rows;
    echo "  [OK] Successfully synchronized $syncedAdmissions student_admissions records.\n";

    $conn->commit();
    echo "  [COMMITTED] All roll numbers harmonized and safely committed.\n\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "[FAILED & ROLLED BACK] Harmonization failed: " . $e->getMessage() . "\n");
    exit(1);
}

// Stage 3: Verify Updated State
echo ">>> Stage 3: Verification of Harmonized AI Students:\n";
$resAIFinal = $conn->query("
    SELECT s.id, s.roll_no, s.old_roll_no, sa.roll_number as adm_roll, s.name
    FROM students s
    LEFT JOIN student_admissions sa ON sa.student_id = s.id
    WHERE s.institution_id = $institutionId AND s.technology_id = 1000
    ORDER BY s.id ASC
");
while ($r = $resAIFinal->fetch_assoc()) {
    printf("  ID %5d | Roll No: %-12s | Board/SBTE: %-22s | AdmRoll: %-12s | %s\n",
        $r['id'], $r['roll_no'], $r['old_roll_no'], $r['adm_roll'], $r['name']);
}

echo "\n>>> SUCCESS: Roll number harmonization completed cleanly.\n";
