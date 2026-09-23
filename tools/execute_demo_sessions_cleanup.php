<?php
/**
 * ScholarAIMS — Purge Remaining Demo Sessions & Test Fixtures
 */

$root = dirname(__DIR__);
require_once $root . '/connection/db_config.php';

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("ABORT: " . $conn->connect_error . "\n");
}
$conn->set_charset('utf8mb4');

echo "=================================================================\n";
echo " PURGING REMAINING DEMO SESSIONS & TEST FIXTURES\n";
echo " Database: $dbname\n";
echo "=================================================================\n\n";

$conn->begin_transaction();
$conn->query("SET FOREIGN_KEY_CHECKS=0");

$cleanupQueries = [
    // Invoices for demo sessions / test admissions
    "DELETE FROM fee_invoices WHERE session_id IN (5, 512) OR consumer_number LIKE 'E2E%' OR consumer_number LIKE 'DEV_%'",
    
    // Test admissions
    "DELETE FROM student_admissions WHERE (roll_number LIKE 'E2E%' OR roll_number LIKE 'DEV_%' OR roll_number LIKE 'TEST%' OR class_name LIKE 'E2E%') AND legacy_import_key NOT LIKE 'ADM_%'",
    
    // Admission histories
    "DELETE FROM student_admission_roll_history WHERE old_roll_number LIKE 'E2E%' OR new_roll_number LIKE 'E2E%'",
    "DELETE FROM student_admission_status_history WHERE old_roll_number LIKE 'E2E%' OR new_roll_number LIKE 'E2E%'",

    // Academic sessions
    "DELETE FROM academic_sessions WHERE id IN (5, 512) OR name LIKE '%E2E%' OR session_name LIKE '%E2E%'",

    // Academic classes
    "DELETE FROM academic_classes WHERE id = 4 OR class_name LIKE '%E2E%'",

    // Accounting accounts & voucher types
    "DELETE FROM accounting_accounts WHERE account_code LIKE 'TEST_ACC_%' OR account_name LIKE 'E2E Operational Test Account%'",
    "DELETE FROM accounting_voucher_types WHERE label LIKE 'E2E Custom Voucher Type%'",

    // Bank scrolls
    "DELETE FROM fee_bank_scroll_batches WHERE bank_name LIKE 'E2E%' OR original_filename LIKE '%e2e%'",

    // Library audit & books
    "DELETE FROM library_audit_session_items WHERE session_id IN (SELECT id FROM library_audit_sessions WHERE created_by = 'e2e_admin@scholaraims.test')",
    "DELETE FROM library_audit_sessions WHERE created_by = 'e2e_admin@scholaraims.test'",
    "DELETE FROM library_books WHERE title = 'E2E_RESERVE_TEST_BOOK'",

    // Academic extras
    "DELETE FROM announcements WHERE title LIKE 'E2E%'",
    "DELETE FROM homework WHERE title LIKE 'E2E%'",
    "DELETE FROM quizzes WHERE title LIKE 'E2E%'",
    "DELETE FROM assessment_events WHERE title LIKE 'TEST_DBG%'",
    "DELETE FROM grading_schemes WHERE name LIKE 'TEST_DBG%'",
    "DELETE FROM subjects WHERE subject_name LIKE 'TEST_DBG%'",

    // Admin logs
    "DELETE FROM admin_logs WHERE admin_email = 'e2e_admin@scholaraims.test'"
];

$totalAffected = 0;
try {
    foreach ($cleanupQueries as $sql) {
        $r = $conn->query($sql);
        if (!$r) {
            throw new Exception("Error executing: $sql\n" . $conn->error);
        }
        $aff = $conn->affected_rows;
        if ($aff > 0) {
            echo "  [PURGED] " . substr($sql, 12, 35) . " -> $aff rows\n";
            $totalAffected += $aff;
        }
    }
    $conn->commit();
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
    echo "\n>>> SUCCESS: $totalAffected remaining demo records committed and permanently deleted. <<<\n\n";
} catch (Exception $e) {
    $conn->rollback();
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
    die("FATAL: " . $e->getMessage() . "\n");
}
