<?php
/**
 * ScholarAIMS - Normalize Concession Types in Database
 * 
 * Normalizes FoxPro non-standard concession labels in student_admissions:
 * - 'Re - Adm' -> 'Re-Adm' (preserving original in remarks if needed)
 * - Empty / null / blank -> 'None'
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

echo "=== Normalizing student_admissions.concession_type ===\n";

// 1. Normalize 'Re - Adm' to 'Re-Adm'
$stmt1 = $conn->prepare("
    UPDATE student_admissions 
    SET concession_type = 'Re-Adm',
        remarks = CONCAT(IFNULL(remarks, ''), ' [Normalized Concession: Re - Adm -> Re-Adm]')
    WHERE concession_type = 'Re - Adm'
");
$stmt1->execute();
$reAdmUpdated = $stmt1->affected_rows;
$stmt1->close();
echo "  - Re - Adm -> Re-Adm updated: {$reAdmUpdated} rows\n";

// 2. Normalize empty/null/blank to 'None'
$stmt2 = $conn->prepare("
    UPDATE student_admissions 
    SET concession_type = 'None'
    WHERE concession_type IS NULL OR TRIM(concession_type) = '' OR concession_type = 'blank'
");
$stmt2->execute();
$emptyUpdated = $stmt2->affected_rows;
$stmt2->close();
echo "  - Empty/blank -> None updated: {$emptyUpdated} rows\n";

// 3. Print breakdown
$res = $conn->query("
    SELECT concession_type, COUNT(*) as c 
    FROM student_admissions 
    GROUP BY concession_type 
    ORDER BY c DESC
");
echo "\nCurrent concession_type distribution:\n";
while ($row = $res->fetch_assoc()) {
    echo "  {$row['concession_type']}: {$row['c']}\n";
}
echo "\nNormalization complete.\n";
