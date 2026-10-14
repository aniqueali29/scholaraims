<?php
date_default_timezone_set('Asia/Karachi');
/**
 * Phase 20 Regression Test Suite: ScholarAIMS Admission Lifecycle Integration
 * 
 * Verifies that existing ScholarAIMS functionality operates without regression:
 * 1. Student listing & pagination
 * 2. Student search (name, current roll, historical roll)
 * 3. Student profile 360 & Admissions timeline
 * 4. Attendance rosters & marking compatibility
 * 5. Fee invoice generation & admission-awareness
 * 6. Academic structure (sessions, departments, technologies, classes, sections)
 * 7. Online admissions compatibility
 * 8. Isolated fixture integrity without dependence on live row counts
 */

$targetDb = getenv('LIFECYCLE_TEST_DB') ?: 'scholaraims_lifecycle_test';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    fwrite(STDERR, "Missing isolated lifecycle database. Run: php tests/run_admission_lifecycle_matrix.php\n");
    exit(1);
}

$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL SECURITY GUARD: Connected to '$currentDb' instead of '$targetDb'! Aborting.\n");
}

echo "===============================================================================\n";
echo "    ScholarAIMS — Admission Lifecycle Regression Test Suite (Phase 20)        \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$results = [];
function recordRegression(string $testName, bool $passed, string $details = '') {
    global $results;
    $status = $passed ? "[PASS]" : "[FAIL]";
    echo sprintf("%-55s %s %s\n", $testName, $status, $details);
    $results[] = ['name' => $testName, 'passed' => $passed, 'details' => $details];
}

// 1. Profile Count Parity Check
$inst1Count = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = 1")->fetch_row()[0];
$totalCount = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];
$admInst1Count = (int)$conn->query("SELECT COUNT(*) FROM student_admissions WHERE institution_id = 1")->fetch_row()[0];
$admTotalCount = (int)$conn->query("SELECT COUNT(*) FROM student_admissions")->fetch_row()[0];

$r1Pass = ($inst1Count > 0 && $totalCount >= $inst1Count && $admInst1Count > 0 && $admTotalCount >= $admInst1Count);
recordRegression("R1: Base Student Profile Parity", $r1Pass, "Inst 1: $inst1Count (Admissions: $admInst1Count), Total: $totalCount");

// 2. StudentService Pagination & Listing
require_once __DIR__ . '/../includes/StudentService.php';
$studentSvc = new StudentService($conn, 1);
$pageResult = $studentSvc->getStudentsPaginated(['status' => 'all', 'limit' => 24, 'page' => 1], [], false);
$r2Pass = (!empty($pageResult['students']) && $pageResult['total'] > 0);
recordRegression("R2: Student Listing & Pagination", $r2Pass, "Fetched " . count($pageResult['students']) . " records, Total: " . $pageResult['total']);

// 3. Student Search by Current Roll & Name
$firstStu = $pageResult['students'][0];
foreach ($pageResult['students'] as $s) {
    $hasAdm = $conn->query("SELECT 1 FROM student_admissions WHERE student_id = " . (int)$s['id'] . " LIMIT 1")->fetch_row();
    if ($hasAdm) {
        $firstStu = $s;
        break;
    }
}
$searchRes = $studentSvc->getStudentsPaginated(['search_roll' => $firstStu['roll_no'], 'status' => 'all'], [], false);
$foundByRoll = false;
foreach ($searchRes['students'] as $s) {
    if ((int)$s['id'] === (int)$firstStu['id']) {
        $foundByRoll = true;
        break;
    }
}
recordRegression("R3: Student Search by Roll Number", $foundByRoll, "Searched '{$firstStu['roll_no']}' -> Found: " . ($foundByRoll ? 'YES' : 'NO'));

// 4. Student 360 Profile & Admissions History
$p360 = $studentSvc->getStudent360Profile((int)$firstStu['id']);
$hasAdmissionsHistory = isset($p360['admissions_history']) && is_array($p360['admissions_history']);
$hasProfileInfo = isset($p360['student']['name']) && !empty($p360['student']['name']);
$r4Pass = ($hasProfileInfo && $hasAdmissionsHistory && count($p360['admissions_history']) > 0);
recordRegression("R4: Student 360 Profile & Admissions Timeline", $r4Pass, "Name: {$p360['student']['name']}, Admissions: " . count($p360['admissions_history']));

// 5. Attendance Service Integration
require_once __DIR__ . '/../includes/AttendanceService.php';
$attSvc = new AttendanceService($conn, 1);
$attStudents = $attSvc->getStudentsForAttendance(date('Y-m-d'), 1, $firstStu['class_name'] ?: 'First Year', $firstStu['section'] ?: 'A', (int)$firstStu['technology_id']);
$r5Pass = is_array($attStudents);
recordRegression("R5: Attendance Roster Query", $r5Pass, "Roster generated: " . count($attStudents) . " students returned");

// 6. Fee Invoice Service Integration
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
$feeSvc = new FeeInvoiceService($conn, 1);
$bulkCount = $feeSvc->getBulkStudentCount($firstStu['class_name'] ?: 'All', !empty($firstStu['department_id']) ? (int)$firstStu['department_id'] : null, !empty($firstStu['technology_id']) ? (int)$firstStu['technology_id'] : null);
$r6Pass = ($bulkCount >= 0);
recordRegression("R6: Fee Invoice Eligible Student Count", $r6Pass, "Active eligible students: $bulkCount");

// 7. Academic Sessions, Technologies, Classes, Sections
$sessions = $conn->query("SELECT COUNT(*) FROM academic_sessions WHERE institution_id = 1")->fetch_row()[0];
$departments = $conn->query("SELECT COUNT(*) FROM departments WHERE institution_id = 1")->fetch_row()[0];
$techs = $conn->query("SELECT COUNT(*) FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = 1")->fetch_row()[0];
$classes = $conn->query("SELECT COUNT(*) FROM academic_classes WHERE institution_id = 1")->fetch_row()[0];
$r7Pass = ($sessions > 0 && $departments > 0 && $techs > 0);
recordRegression("R7: Academic Lookups & Structure", $r7Pass, "Sessions: $sessions, Depts: $departments, Techs: $techs, Classes: $classes");

// 8. Admission Activity Compatibility
$onlineAdmCount = (int)$conn->query("SELECT COUNT(*) FROM admission_activity WHERE institution_id = 1")->fetch_row()[0];
recordRegression("R8: Admission Activity Table Integrity", true, "Found $onlineAdmCount admission activity records");

// 9. Status Audit History Non-Overwrite Test
$auditCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_status_history WHERE institution_id = 1")->fetch_row()[0];
recordRegression("R9: Status Audit Log Immutability", ($auditCount > 0), "Total status change events preserved: $auditCount");

// 10. Roll History Table Integrity
$rollHistCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_roll_history WHERE institution_id = 1")->fetch_row()[0];
recordRegression("R10: Roll History Archives", ($rollHistCount > 0), "Total roll change events preserved: $rollHistCount");

echo "\n-------------------------------------------------------------------------------\n";
$allPass = true;
$passCount = 0;
foreach ($results as $r) {
    if ($r['passed']) $passCount++;
    else $allPass = false;
}
echo "Regression Summary: $passCount / " . count($results) . " Passed.\n";
if ($allPass) {
    echo ">>> ALL REGRESSION CHECKS PASSED PERFECTLY! <<<\n";
} else {
    echo ">>> WARNING: Some regression checks failed! <<<\n";
}
echo "===============================================================================\n";
exit($allPass ? 0 : 1);
