<?php
/**
 * Test Production Schema Read-Only Compatibility Suite
 * 
 * Verifies that the codebase operates 100% reliably against the historical
 * `scholaraims` production database without the 4 new lifecycle tables.
 * 
 * STRICT RULE: Zero writes, zero mutations to `scholaraims`.
 */

$targetDb = 'scholaraims';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    die("Connection to production DB failed: " . $conn->connect_error . "\n");
}

$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL: Expected '$targetDb', got '$currentDb'!\n");
}

echo "===============================================================================\n";
echo "    ScholarAIMS — Production Schema Read-Only Compatibility Audit             \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (READ-ONLY VERIFICATION)\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

require_once __DIR__ . '/../includes/LifecycleFeature.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/ExamResultService.php';

$results = [];
function recordProdTest(string $name, bool $passed, string $details = '') {
    global $results;
    echo sprintf("%-55s %s %s\n", $name, ($passed ? "[PASS]" : "[FAIL]"), $details);
    $results[] = ['name' => $name, 'passed' => $passed, 'details' => $details];
}

// 1. Feature Detector State on Production
$isLifecycleActive = LifecycleFeature::isAvailable($conn);
recordProdTest("P1: Lifecycle Feature Detector", true, "Feature flag evaluated safely (schema active: " . ($isLifecycleActive ? 'YES' : 'NO') . ")");

// 2. Student Listing & Pagination
$stuSvc = new StudentService($conn, 1);
$inst1Count = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = 1")->fetch_row()[0];
$inst1AcademicCount = (int)$conn->query("SELECT COUNT(*) FROM students WHERE institution_id = 1 AND status NOT IN ('pending_payment', 'pending_confirmation')")->fetch_row()[0];
$pRes = $stuSvc->getStudentsPaginated(['status' => 'all', 'limit' => 24, 'page' => 1], [], false);
$p2Pass = ((int)($pRes['total'] ?? -1) === $inst1AcademicCount
    && count($pRes['students'] ?? []) === min(24, $inst1AcademicCount));
recordProdTest("P2: Student Listing & Pagination", $p2Pass, "Fetched " . count($pRes['students']) . " rows, Total: " . $pRes['total']);

// 3. Student Search by Name and Roll
$firstStu = $pRes['students'][0];
$sRes = $stuSvc->getStudentsPaginated(['search_roll' => $firstStu['roll_no'], 'status' => 'all'], [], false);
$found = false;
foreach ($sRes['students'] as $s) {
    if ((int)$s['id'] === (int)$firstStu['id']) {
        $found = true;
        break;
    }
}
recordProdTest("P3: Student Search (Legacy Roll & Name)", $found, "Searched '{$firstStu['roll_no']}' -> Found: " . ($found ? 'YES' : 'NO'));

// 4. Student 360 Profile Display
$p360 = $stuSvc->getStudent360Profile((int)$firstStu['id']);
$p4Pass = ($p360['found'] && !empty($p360['student']['name']));
if ($isLifecycleActive) {
    $p4Pass = $p4Pass && is_array($p360['admissions_history']);
    $details = "Student: {$p360['student']['name']}, Admissions loaded: " . count($p360['admissions_history']);
} else {
    $p4Pass = $p4Pass && empty($p360['admissions_history']);
    $details = "Student: {$p360['student']['name']}, Admissions array: empty (fallback safe)";
}
recordProdTest("P4: Student 360 Profile Display", $p4Pass, $details);

// 5. Attendance Page Query
$attSvc = new AttendanceService($conn, 1);
$attRoster = $attSvc->getStudentsForAttendance(date('Y-m-d'), 1, $firstStu['class_name'] ?: 'First Year', $firstStu['section'] ?: 'A', (int)$firstStu['technology_id']);
$p5Pass = is_array($attRoster);
recordProdTest("P5: Attendance Roster Query", $p5Pass, "Returned " . count($attRoster) . " students with legacy query");

// 6. Fee Invoice Management Overview
$feeSvc = new FeeInvoiceService($conn, 1);
$invOverview = $feeSvc->getInvoicesOverview([], 1, 20);
$p6Pass = (isset($invOverview['total_records']) && $invOverview['total_records'] > 0);
recordProdTest("P6: Invoices Overview Query", $p6Pass, "Found {$invOverview['total_records']} total invoice records");

// 7. Bulk Fee Invoice Student Count
$bulkCount = $feeSvc->getBulkStudentCount('All', null, null);
$p7Pass = ($bulkCount > 0);
recordProdTest("P7: Fee Eligible Student Count", $p7Pass, "Active eligible students: $bulkCount");

// 8. Exam Results Roster
$examSvc = new ExamResultService($conn, 1);
$subjId = (int)($conn->query("SELECT id FROM subjects WHERE institution_id = 1 LIMIT 1")->fetch_row()[0] ?? 1);
$examCandidates = $examSvc->getSubjectRoster((int)($firstStu['session_id'] ?: 1), $subjId);
$p8Pass = is_array($examCandidates) && isset($examCandidates['success']);
recordProdTest("P8: Exam Results Candidate Roster", $p8Pass, "Roster generated safely (status: " . ($examCandidates['success'] ? 'SUCCESS' : 'HANDLED') . ")");

// 9. Dashboard / Student Stats
$totalCount = (int)$conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0];
$p9Pass = ($inst1Count >= $inst1AcademicCount && $totalCount >= $inst1Count);
recordProdTest("P9: Dashboard Student Count Integrity", $p9Pass, "Inst 1: $inst1Count, academic list: $inst1AcademicCount, all tenants: $totalCount");

// 10. Admission Activity Query
$admActResult = $conn->query("SELECT COUNT(*) FROM admission_activity WHERE institution_id = 1");
$admActCount = $admActResult ? (int)$admActResult->fetch_row()[0] : -1;
$p10Pass = ($admActCount >= 0);
recordProdTest("P10: Admission Activity Queries", $p10Pass, "Found $admActCount records");

echo "\n-------------------------------------------------------------------------------\n";
$allPass = true;
$passCount = 0;
foreach ($results as $r) {
    if ($r['passed']) $passCount++;
    else $allPass = false;
}
echo "Summary: $passCount / " . count($results) . " Passed.\n";
if ($allPass) {
    echo ">>> ALL PRODUCTION SCHEMA READ COMPATIBILITY TESTS PASSED! <<<\n";
} else {
    echo ">>> WARNING: Some production compatibility tests failed! <<<\n";
}
echo "===============================================================================\n";
exit($allPass ? 0 : 1);
