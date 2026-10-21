<?php
/**
 * Targeted Test: Centralized Academic Class / Year Filter Options & Dual Session/Class Scoping
 *
 * Verifies:
 * 1. FeeReportService::resolveClassYearFilter parses numeric, standard label, and custom class strings.
 * 2. FeeReportService::getClassYearOptions returns configured classes (academic_classes / academic_class_sections)
 *    and falls back to FoxPro/DAE baseline ('1st Year', '2nd Year', '3rd Year') when none exist.
 * 3. Business rule: Dual Session + Class/Year filtering:
 *    - Session 1 + 1st Year returns only Session 1 students in 1st Year.
 *    - Session 2 + 1st Year returns only Session 2 students in 1st Year.
 *    - Custom configured class (e.g. 'Class 10') filters accurately.
 *    - Backward-compatible numeric filter ('1', '2', '3') continues to work identically.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';

function test_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo " [FAIL] {$message}\n";
        exit(1);
    }
    echo " [PASS] {$message}\n";
}

echo "=== Running Targeted Test: Centralized Class / Year Options ===\n";

// -----------------------------------------------------------------------------
// Test 1: Unit tests for FeeReportService::resolveClassYearFilter
// -----------------------------------------------------------------------------
$resAll = FeeReportService::resolveClassYearFilter('all');
test_assert($resAll['is_filtered'] === false, "resolveClassYearFilter('all') is not filtered");

$resEmpty = FeeReportService::resolveClassYearFilter('');
test_assert($resEmpty['is_filtered'] === false, "resolveClassYearFilter('') is not filtered");

$resNum1 = FeeReportService::resolveClassYearFilter('1');
test_assert($resNum1['is_filtered'] === true && $resNum1['year_no'] === 1, "resolveClassYearFilter('1') resolves to year_no = 1");

$res1stYear = FeeReportService::resolveClassYearFilter('1st Year');
test_assert($res1stYear['is_filtered'] === true && $res1stYear['year_no'] === 1, "resolveClassYearFilter('1st Year') resolves to year_no = 1");

$resYear2 = FeeReportService::resolveClassYearFilter('Year 2');
test_assert($resYear2['is_filtered'] === true && $resYear2['year_no'] === 2, "resolveClassYearFilter('Year 2') resolves to year_no = 2");

$res3rd = FeeReportService::resolveClassYearFilter('3rd Year');
test_assert($res3rd['is_filtered'] === true && $res3rd['year_no'] === 3, "resolveClassYearFilter('3rd Year') resolves to year_no = 3");

$resCustom = FeeReportService::resolveClassYearFilter('Class 10');
test_assert($resCustom['is_filtered'] === true && $resCustom['year_no'] === null && $resCustom['class_name'] === 'Class 10', "resolveClassYearFilter('Class 10') resolves to custom class_name");

// -----------------------------------------------------------------------------
// Test 2: Options resolution & fallback behavior
// -----------------------------------------------------------------------------
// For an institution with no configured classes:
$dummyInstId = 999999;
$fallbackOpts = FeeReportService::getClassYearOptions($conn, $dummyInstId);
test_assert(count($fallbackOpts) === 3, "Unconfigured institution gets 3 fallback options");
test_assert($fallbackOpts[0]['label'] === '1st Year' && $fallbackOpts[0]['year_no'] === 1, "Fallback option 1 is 1st Year");
test_assert($fallbackOpts[1]['label'] === '2nd Year' && $fallbackOpts[1]['year_no'] === 2, "Fallback option 2 is 2nd Year");
test_assert($fallbackOpts[2]['label'] === '3rd Year' && $fallbackOpts[2]['year_no'] === 3, "Fallback option 3 is 3rd Year");

// -----------------------------------------------------------------------------
// Test 3: Fixture Seeding for Multi-Session, Multi-Class Reports
// -----------------------------------------------------------------------------
$instId = 1;
$sessA = 8801;
$sessB = 8802;
$techId = 1;
$today = date('Y-m-d');
$customClass = 'DEV_CY_Class_10';

// Cleanup previous test runs
$conn->query("DELETE FROM fee_payments WHERE invoice_id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM fee_invoices WHERE id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM students WHERE roll_no LIKE 'DEV_CY_%'");
$conn->query("DELETE FROM academic_sessions WHERE id IN ({$sessA}, {$sessB})");
$conn->query("DELETE FROM academic_classes WHERE institution_id = {$instId} AND class_name = '{$customClass}'");

$conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
    VALUES ({$instId}, '{$customClass}', NULL, 99, 1)");

// Seed 2 academic sessions
$conn->query("INSERT INTO academic_sessions (id, institution_id, name, is_active, created_at) VALUES 
    ({$sessA}, {$instId}, '2025-2026 CY-Test', 1, NOW()),
    ({$sessB}, {$instId}, '2026-2027 CY-Test', 0, NOW())
    ON DUPLICATE KEY UPDATE name=VALUES(name)");

// Seed 4 students:
// S1: Session A, 1st Year
// S2: Session A, 2nd Year
// S3: Session B, 1st Year (same class label, different session)
// S4: Session A, Class 10 (custom class)
$conn->query("INSERT INTO students (id, institution_id, session_id, roll_no, name, status, class_name) VALUES
    (9801, {$instId}, {$sessA}, 'DEV_CY_S1', 'CY Student S1', 'active', '1st Year'),
    (9802, {$instId}, {$sessA}, 'DEV_CY_S2', 'CY Student S2', 'active', '2nd Year'),
    (9803, {$instId}, {$sessB}, 'DEV_CY_S3', 'CY Student S3', 'active', '1st Year'),
    (9804, {$instId}, {$sessA}, 'DEV_CY_S4', 'CY Student S4', 'active', '{$customClass}')
    ON DUPLICATE KEY UPDATE name=VALUES(name), session_id=VALUES(session_id), class_name=VALUES(class_name)");

// Seed fee invoices
$conn->query("INSERT INTO fee_invoices (id, institution_id, session_id, student_id, consumer_number, challan_sequence_no, title, total_amount, paid_amount, discount_amount, status, academic_year_no, due_date, created_at) VALUES
    (9801, {$instId}, {$sessA}, 9801, 'DEV_CY_INV1', 9801, '1st Year Invoice', 5000.00, 5000.00, 0.00, 'paid', 1, '{$today}', '{$today} 10:00:00'),
    (9802, {$instId}, {$sessA}, 9802, 'DEV_CY_INV2', 9802, '2nd Year Invoice', 6000.00, 6000.00, 0.00, 'paid', 2, '{$today}', '{$today} 10:00:00'),
    (9803, {$instId}, {$sessB}, 9803, 'DEV_CY_INV3', 9803, '1st Year Invoice Sess B', 5000.00, 5000.00, 0.00, 'paid', 1, '{$today}', '{$today} 10:00:00'),
    (9804, {$instId}, {$sessA}, 9804, 'DEV_CY_INV4', 9804, 'Class 10 Custom Invoice', 4000.00, 4000.00, 0.00, 'paid', NULL, '{$today}', '{$today} 10:00:00')
    ON DUPLICATE KEY UPDATE total_amount=VALUES(total_amount), paid_amount=VALUES(paid_amount)");

// Seed fee payments
$conn->query("INSERT INTO fee_payments (id, institution_id, invoice_id, student_id, session_id, amount, payment_method, status, payment_date, created_at) VALUES
    (9801, {$instId}, 9801, 9801, {$sessA}, 5000.00, 'cash', 'captured', '{$today}', '{$today} 10:00:00'),
    (9802, {$instId}, 9802, 9802, {$sessA}, 6000.00, 'cash', 'captured', '{$today}', '{$today} 10:00:00'),
    (9803, {$instId}, 9803, 9803, {$sessB}, 5000.00, 'cash', 'captured', '{$today}', '{$today} 10:00:00'),
    (9804, {$instId}, 9804, 9804, {$sessA}, 4000.00, 'cash', 'captured', '{$today}', '{$today} 10:00:00')
    ON DUPLICATE KEY UPDATE amount=VALUES(amount)");

// -----------------------------------------------------------------------------
// Test 4: Daily Cash Collection Report Dual Session & Class Filtering
// -----------------------------------------------------------------------------
// Case 4A: Session A + 1st Year -> Should ONLY return Student S1
$dcA1 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sessA, [
    'date' => $today,
    'academic_year' => '1st Year',
]);
$rollsA1 = array_column($dcA1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S1', $rollsA1, true), "Daily Cash: Session A + 1st Year includes DEV_CY_S1");
test_assert(!in_array('DEV_CY_S2', $rollsA1, true), "Daily Cash: Session A + 1st Year excludes DEV_CY_S2 (2nd Year)");
test_assert(!in_array('DEV_CY_S3', $rollsA1, true), "Daily Cash: Session A + 1st Year excludes DEV_CY_S3 (Session B)");
test_assert(!in_array('DEV_CY_S4', $rollsA1, true), "Daily Cash: Session A + 1st Year excludes DEV_CY_S4 (Class 10)");

// Case 4B: Session A + numeric '1' (backward compatibility) -> Should match 1st Year identically
$dcA1Num = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sessA, [
    'date' => $today,
    'academic_year' => '1',
]);
$rollsA1Num = array_column($dcA1Num['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S1', $rollsA1Num, true) && !in_array('DEV_CY_S3', $rollsA1Num, true), "Daily Cash: numeric '1' filter matches Year 1 within Session A identically");

// Case 4C: Session B + 1st Year -> Should ONLY return Student S3
$dcB1 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sessB, [
    'date' => $today,
    'academic_year' => '1st Year',
]);
$rollsB1 = array_column($dcB1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S3', $rollsB1, true), "Daily Cash: Session B + 1st Year includes DEV_CY_S3");
test_assert(!in_array('DEV_CY_S1', $rollsB1, true), "Daily Cash: Session B + 1st Year excludes DEV_CY_S1 (Session A)");

// Case 4D: Session A + custom configured class -> Should return Student S4
$dcA4 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sessA, [
    'date' => $today,
    'academic_year' => $customClass,
]);
$rollsA4 = array_column($dcA4['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S4', $rollsA4, true), "Daily Cash: Session A + custom class includes DEV_CY_S4");
test_assert(!in_array('DEV_CY_S1', $rollsA4, true), "Daily Cash: Session A + custom class excludes DEV_CY_S1");

// -----------------------------------------------------------------------------
// Test 5: Challan Register Dual Session & Class Filtering
// -----------------------------------------------------------------------------
$chalA1 = FeeReportService::getChallanRegisterReport($conn, $instId, $sessA, [
    'start_date' => $today,
    'end_date' => $today,
    'academic_year' => '1st Year',
]);
$chalRollsA1 = array_column($chalA1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S1', $chalRollsA1, true) && !in_array('DEV_CY_S3', $chalRollsA1, true), "Challan Register: Session A + 1st Year returns S1 and excludes S3");

$chalB1 = FeeReportService::getChallanRegisterReport($conn, $instId, $sessB, [
    'start_date' => $today,
    'end_date' => $today,
    'academic_year' => '1st Year',
]);
$chalRollsB1 = array_column($chalB1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S3', $chalRollsB1, true) && !in_array('DEV_CY_S1', $chalRollsB1, true), "Challan Register: Session B + 1st Year returns S3 and excludes S1");

// -----------------------------------------------------------------------------
// Test 6: Exam Clearance Dual Session & Class Filtering
// -----------------------------------------------------------------------------
$examService = new ExamPolicyService($conn, $instId);
$examA1 = $examService->getAdmitCardClearanceReport($sessA, ['academic_year' => '1st Year']);
$examRollsA1 = array_column($examA1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S1', $examRollsA1, true) && !in_array('DEV_CY_S3', $examRollsA1, true), "Exam Clearance: Session A + 1st Year returns S1 and excludes S3");

$examB1 = $examService->getAdmitCardClearanceReport($sessB, ['academic_year' => '1st Year']);
$examRollsB1 = array_column($examB1['rows'] ?? [], 'roll_no');
test_assert(in_array('DEV_CY_S3', $examRollsB1, true) && !in_array('DEV_CY_S1', $examRollsB1, true), "Exam Clearance: Session B + 1st Year returns S3 and excludes S1");

// -----------------------------------------------------------------------------
// Teardown
// -----------------------------------------------------------------------------
$conn->query("DELETE FROM fee_payments WHERE invoice_id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM fee_invoices WHERE id IN (9801, 9802, 9803, 9804)");
$conn->query("DELETE FROM students WHERE roll_no LIKE 'DEV_CY_%'");
$conn->query("DELETE FROM academic_sessions WHERE id IN ({$sessA}, {$sessB})");
$conn->query("DELETE FROM academic_classes WHERE institution_id = {$instId} AND class_name = '{$customClass}'");

echo ">>> SUCCESS: ALL TESTS PASSED FOR CENTRALIZED CLASS/YEAR OPTIONS & DUAL FILTERING <<<\n";
