<?php
/**
 * ScholarAIMS — Authoritative Test Residue Cleanup Executor
 * 
 * Safely removes only test/dev/demo/e2e residue from `scholaraims`
 * while strictly preserving all real FoxPro imported data and institution 1.
 */

$root = dirname(__DIR__);
require_once $root . '/connection/db_config.php';

echo "=================================================================\n";
echo " SCHOLARAIMS TEST & DEV RESIDUE CLEANUP EXECUTOR\n";
echo " Database: $dbname | Host: $servername\n";
echo "=================================================================\n\n";

if ($dbname !== 'scholaraims') {
    die("ABORT: Target database must be 'scholaraims'. Current: '$dbname'\n");
}

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("ABORT: Database connection failed: " . $conn->connect_error . "\n");
}
$conn->set_charset('utf8mb4');

$testStudentWhere = "`institution_id` != 1 OR (`institution_id` = 1 AND ("
    . "`name` LIKE 'DEV_TEST%' OR `name` LIKE 'Dev Test %' OR `name` LIKE 'E2E%' "
    . "OR `name` LIKE 'RELEASE_TEST%' OR `name` LIKE 'Admission Confirmation Candidate %' "
    . "OR `name` = 'Test Transfer Student' OR `roll_no` LIKE 'DEV_%' OR `roll_no` LIKE 'E2E%' "
    . "OR `roll_no` LIKE 'RELEASE_TEST%' OR `roll_no` LIKE 'TEST_%'))";
$testStudentIdsSql = "SELECT id FROM students WHERE {$testStudentWhere}";
$testEmailWhere = "`institution_id` != 1 OR `recipient` LIKE '%@scholaraims.test' "
    . "OR `recipient` LIKE '%DEV_TEST%' OR `recipient` LIKE '%E2E%' OR `recipient` LIKE '%RELEASE_TEST%' "
    . "OR `subject` LIKE 'DEV_TEST%' OR `subject` LIKE 'E2E_TEST%' OR `subject` LIKE 'RELEASE_TEST%'";
$testEmailQueueWhere = "({$testEmailWhere}) OR `body_html` LIKE '%DEV_TEST%' "
    . "OR `body_html` LIKE '%E2E%' OR `body_html` LIKE '%RELEASE_TEST%'";
$testEmailMessageIdsSql = "SELECT `message_id` FROM `email_queue` WHERE {$testEmailQueueWhere} "
    . "UNION SELECT `message_id` FROM `email_logs` WHERE {$testEmailWhere}";

// Pre-flight check: ensure pre-cleanup backup exists and is >10MB
$backupFiles = glob($root . '/backups/scholaraims_before_test_cleanup_*.sql');
if (empty($backupFiles)) {
    die("ABORT: Pre-cleanup backup not found in backups/!\n");
}
$latestBackup = end($backupFiles);
$backupSize = filesize($latestBackup);
if ($backupSize < 10 * 1024 * 1024) {
    die("ABORT: Pre-cleanup backup size is suspiciously small: " . number_format($backupSize) . " bytes\n");
}
echo "[PRE-FLIGHT] Verified pre-cleanup backup: " . basename($latestBackup) . " (" . number_format($backupSize / (1024 * 1024), 2) . " MB) ✅\n\n";

$cleanupPlan = [
    // 1. Logs & Notifications
    [
        'table' => 'admin_logs',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`action` LIKE 'DEV_TEST%' OR `action` LIKE 'E2E_TEST%' OR `action` LIKE 'RELEASE_TEST%' OR `admin_email` LIKE '%DEV_TEST%' OR `admin_email` LIKE '%E2E_TEST%' OR `admin_email` LIKE '%RELEASE_TEST%' OR `admin_email` LIKE '%@scholaraims.test' OR `details` LIKE '%DEV_TEST%' OR `details` LIKE '%E2E%' OR `details` LIKE '%RELEASE_TEST%' OR `details` LIKE '%@scholaraims.test'))",
        'description' => 'Test audit logs generated during automated test runs'
    ],
    [
        'table' => 'activity_logs',
        'where' => "`action` LIKE 'DEV_TEST%' OR `action` LIKE 'E2E_TEST%' OR `action` LIKE 'RELEASE_TEST%' OR `description` LIKE '%DEV_TEST%' OR `description` LIKE '%E2E_TEST%' OR `description` LIKE '%RELEASE_TEST%' OR `user_email` LIKE '%DEV_TEST%' OR `user_email` LIKE '%E2E_TEST%' OR `user_email` LIKE '%RELEASE_TEST%' OR `user_email` LIKE '%@scholaraims.test' OR `user_email` LIKE 'e2e_%'",
        'description' => 'Test activity logs from dev/e2e runs'
    ],
    [
        'table' => 'email_delivery_attempts',
        'where' => "`message_id` IN ({$testEmailMessageIdsSql})",
        'description' => 'Delivery attempts belonging to test email messages'
    ],
    [
        'table' => 'email_provider_events',
        'where' => "`message_id` IN ({$testEmailMessageIdsSql})",
        'description' => 'Provider events belonging to test email messages'
    ],
    [
        'table' => 'email_queue',
        'where' => $testEmailQueueWhere,
        'description' => 'Queued emails for test institutions and test users'
    ],
    [
        'table' => 'email_logs',
        'where' => $testEmailWhere,
        'description' => 'Email logs for test institutions and test users'
    ],
    [
        'table' => 'student_notifications',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`title` LIKE 'DEV_TEST%' OR `title` LIKE 'E2E_TEST%' OR `message` LIKE '%DEV_TEST%' OR `message` LIKE '%E2E_TEST%'))",
        'description' => 'Notifications created for test students'
    ],

    // 2. Registration Portal Test Submissions
    [
        'table' => 'reg_submission_data',
        'where' => "`submission_id` IN (SELECT id FROM `reg_submissions` WHERE `reference_id` LIKE 'DEV_TEST%' OR `reference_id` LIKE 'E2E%' OR `reference_id` LIKE 'TEST%')",
        'description' => 'Submission field data for test applications'
    ],
    [
        'table' => 'reg_submissions',
        'where' => "`reference_id` LIKE 'DEV_TEST%' OR `reference_id` LIKE 'E2E%' OR `reference_id` LIKE 'TEST%'",
        'description' => 'Public registration applications created during test runs'
    ],

    // 3. Student Lifecycle History for Test Students
    [
        'table' => 'student_fee_plan_assignments',
        'where' => "`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql})",
        'description' => 'Fee-plan assignments belonging to test students'
    ],
    [
        'table' => 'student_admission_roll_history',
        'where' => "(`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR (`institution_id` = 1 AND (`old_roll_number` LIKE 'DEV_%' OR `new_roll_number` LIKE 'DEV_%' OR `old_roll_number` LIKE 'E2E%' OR `new_roll_number` LIKE 'E2E%'))) AND (`legacy_source` IS NULL OR `legacy_source` = '')",
        'description' => 'Roll change history for test students'
    ],
    [
        'table' => 'student_admission_status_history',
        'where' => "(`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR (`institution_id` = 1 AND (`reason` LIKE '%DEV_TEST%' OR `reason` LIKE '%E2E%' OR `reason` LIKE '%RELEASE_TEST%' OR `old_roll_number` LIKE 'DEV_%' OR `new_roll_number` LIKE 'DEV_%' OR `old_roll_number` LIKE 'E2E%' OR `new_roll_number` LIKE 'E2E%' OR `old_roll_number` LIKE 'RELEASE_TEST%' OR `new_roll_number` LIKE 'RELEASE_TEST%'))) AND (`legacy_source` IS NULL OR `legacy_source` = '')",
        'description' => 'Status change history for test students'
    ],
    [
        'table' => 'student_admissions',
        'where' => "`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR `class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'Dev Test %' OR `class_name` LIKE 'E2E%' OR `class_name` LIKE 'RELEASE_TEST%'",
        'description' => 'Admission records belonging to test students'
    ],
    [
        'table' => 'admission_form_vouchers',
        'where' => "`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR `candidate_name` LIKE 'DEV_TEST%' OR `candidate_name` LIKE 'Dev Test %' OR `candidate_name` LIKE 'E2E%' OR `candidate_name` LIKE 'RELEASE_TEST%' OR `notes` LIKE '%DEV_TEST%' OR `notes` LIKE '%E2E%' OR `notes` LIKE '%RELEASE_TEST%'",
        'description' => 'Admission form vouchers created by test workflows'
    ],
    [
        'table' => 'student_admission_status_history',
        'where' => "`institution_id` NOT IN (SELECT id FROM institutions) AND `legacy_source` IN ('direct_registration', 'csv_import')",
        'description' => 'Orphaned lifecycle history from deleted test institutions'
    ],
    [
        'table' => 'student_admission_status_history',
        'where' => "`old_roll_number` LIKE 'DEV_TEST%' OR `new_roll_number` LIKE 'DEV_TEST%' OR `old_roll_number` LIKE 'E2E%' OR `new_roll_number` LIKE 'E2E%' OR `old_roll_number` LIKE 'RELEASE_TEST%' OR `new_roll_number` LIKE 'RELEASE_TEST%'",
        'description' => 'Legacy-sourced status history carrying explicit test roll numbers'
    ],
    [
        'table' => 'student_admissions',
        'where' => "`institution_id` NOT IN (SELECT id FROM institutions) AND `legacy_source` IN ('direct_registration', 'csv_import')",
        'description' => 'Orphaned admissions from deleted test institutions'
    ],

    // 4. Test Finance & Accounting
    [
        'table' => 'fee_payments',
        'where' => "`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR (`institution_id` = 1 AND (`transaction_ref` LIKE 'E2E_TEST%' OR `transaction_ref` LIKE 'DEV_TEST%' OR `transaction_ref` LIKE 'RELEASE_TEST%') AND `transaction_ref` NOT LIKE 'ADM-P-%' AND `transaction_ref` NOT LIKE 'OF1-P-%' AND `transaction_ref` NOT LIKE 'OF2-P-%')",
        'description' => 'Temporary test payments created by E2E test scripts'
    ],
    [
        'table' => 'fee_invoice_items',
        'where' => "`invoice_id` IN (SELECT id FROM `fee_invoices` WHERE `institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR (`institution_id` = 1 AND (`title` LIKE 'E2E_TEST%' OR `title` LIKE 'DEV_TEST%' OR `title` LIKE 'RELEASE_TEST%')))",
        'description' => 'Invoice line items for test invoices'
    ],
    [
        'table' => 'fee_invoices',
        'where' => "`institution_id` != 1 OR `student_id` IN ({$testStudentIdsSql}) OR (`institution_id` = 1 AND (`title` LIKE 'E2E_TEST%' OR `title` LIKE 'DEV_TEST%' OR `title` LIKE 'RELEASE_TEST%'))",
        'description' => 'Test invoices created during finance tests'
    ],
    [
        'table' => 'fee_plan_items',
        'where' => "`plan_id` IN (SELECT id FROM fee_plans WHERE `institution_id` != 1 OR `name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E%' OR `name` LIKE 'RELEASE_TEST%')",
        'description' => 'Line items belonging to test fee plans'
    ],
    [
        'table' => 'fee_plans',
        'where' => "`institution_id` != 1 OR `name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E%' OR `name` LIKE 'RELEASE_TEST%'",
        'description' => 'Fee plans created by test workflows'
    ],
    [
        'table' => 'accounting_ledger_entries',
        'where' => "`institution_id` != 1 OR `description` LIKE '%DEV_TEST%' OR `description` LIKE '%E2E%' OR `description` LIKE '%RELEASE_TEST%' OR `voucher_id` IN (SELECT id FROM `accounting_vouchers` WHERE `institution_id` != 1 OR `voucher_no` LIKE 'DEV_TEST%' OR `voucher_no` LIKE 'E2E%' OR `voucher_no` LIKE 'RELEASE_TEST%' OR `description` LIKE '%DEV_TEST%' OR `description` LIKE '%E2E%' OR `description` LIKE '%RELEASE_TEST%')",
        'description' => 'Ledger entries for test vouchers'
    ],
    [
        'table' => 'accounting_vouchers',
        'where' => "(`institution_id` != 1 OR `voucher_no` LIKE 'DEV_TEST%' OR `voucher_no` LIKE 'E2E%' OR `voucher_no` LIKE 'RELEASE_TEST%' OR `description` LIKE '%DEV_TEST%' OR `description` LIKE '%E2E%' OR `description` LIKE '%RELEASE_TEST%') AND `voucher_no` NOT LIKE 'CRV-FP-%' AND `voucher_no` NOT LIKE 'CRV-CF-%'",
        'description' => 'Test accounting vouchers'
    ],
    [
        'table' => 'accounting_voucher_sequences',
        'where' => "`institution_id` != 1",
        'description' => 'Voucher sequences for test institutions'
    ],
    [
        'table' => 'accounting_voucher_types',
        'where' => "`institution_id` != 1 OR `label` LIKE 'DEV_TEST%' OR `label` LIKE 'E2E%' OR `label` LIKE 'RELEASE_TEST%'",
        'description' => 'Voucher types registered for test institutions'
    ],
    [
        'table' => 'accounting_account_mappings',
        'where' => "`institution_id` != 1",
        'description' => 'Account mappings for test institutions'
    ],
    [
        'table' => 'accounting_accounts',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`account_code` LIKE 'TEST_%' OR `account_name` LIKE 'DEV_TEST%' OR `account_name` LIKE 'E2E%' OR `account_name` LIKE 'RELEASE_TEST%'))",
        'description' => 'Accounts created for test institutions / dev runs'
    ],

    // 5. Test Expenses & Vendors
    [
        'table' => 'expenses',
        'where' => "`institution_id` = 1 AND (`title` LIKE 'DEV_TEST%' OR `title` LIKE 'E2E_TEST%')",
        'description' => 'Test expenses created during expense module tests'
    ],
    [
        'table' => 'expense_vendors',
        'where' => "`institution_id` = 1 AND (`vendor_name` LIKE 'DEV_TEST%' OR `vendor_name` LIKE 'E2E_TEST%')",
        'description' => 'Test vendor entries created during expense tests'
    ],

    // 6. Test Academics, Timetables, Subjects
    [
        'table' => 'timetables',
        'where' => "`institution_id` = 1 AND (`class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'E2E_TEST%')",
        'description' => 'Timetable slots created during timetable tests'
    ],
    [
        'table' => 'subjects',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`subject_name` LIKE 'DEV_TEST%' OR `subject_name` LIKE 'E2E_TEST%' OR `subject_name` LIKE 'RELEASE_TEST%' OR `class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'E2E_TEST%' OR `class_name` LIKE 'RELEASE_TEST%'))",
        'description' => 'Test subjects created during subject tests'
    ],
    [
        'table' => 'library_audit_session_items',
        'where' => "`session_id` IN (SELECT id FROM library_audit_sessions WHERE `institution_id` != 1 OR `created_by` LIKE '%DEV_TEST%' OR `created_by` LIKE '%E2E_TEST%' OR `created_by` LIKE '%RELEASE_TEST%' OR `created_by` LIKE '%@scholaraims.test')",
        'description' => 'Library audit items created during test runs'
    ],
    [
        'table' => 'library_audit_sessions',
        'where' => "`institution_id` != 1 OR `created_by` LIKE '%DEV_TEST%' OR `created_by` LIKE '%E2E_TEST%' OR `created_by` LIKE '%RELEASE_TEST%' OR `created_by` LIKE '%@scholaraims.test'",
        'description' => 'Library audit sessions created during test runs'
    ],
    [
        'table' => 'students',
        'where' => $testStudentWhere,
        'description' => 'Test students created during automated test runs'
    ],

    // 7. Test Staff & Payroll Settings for Non-Inst 1
    [
        'table' => 'staff_password_tokens',
        'where' => "`institution_id` != 1",
        'description' => 'Staff password tokens for test institutions'
    ],
    [
        'table' => 'staff_designation_aliases',
        'where' => "`institution_id` != 1",
        'description' => 'Designation aliases for test institutions'
    ],
    [
        'table' => 'staff_designations',
        'where' => "`institution_id` != 1",
        'description' => 'Designations for test institutions'
    ],
    [
        'table' => 'staff_expense_advances',
        'where' => "`institution_id` != 1",
        'description' => 'Staff advances for test institutions'
    ],
    [
        'table' => 'staff_salary_structures',
        'where' => "`institution_id` != 1",
        'description' => 'Salary structures for test institutions'
    ],
    [
        'table' => 'payroll_staff_legacy_aliases',
        'where' => "`institution_id` != 1",
        'description' => 'Payroll aliases for test institutions'
    ],
    [
        'table' => 'payroll_settings',
        'where' => "`institution_id` != 1",
        'description' => 'Payroll settings for test institutions'
    ],
    [
        'table' => 'payroll_eobi_slabs',
        'where' => "`institution_id` != 1",
        'description' => 'EOBI slabs for test institutions'
    ],
    [
        'table' => 'global_attendance',
        'where' => "`institution_id` != 1",
        'description' => 'Attendance for test institutions'
    ],
    [
        'table' => 'global_attendance_settings',
        'where' => "`institution_id` != 1",
        'description' => 'Attendance settings for test institutions'
    ],
    [
        'table' => 'attendance_sessions',
        'where' => "`institution_id` != 1",
        'description' => 'Attendance sessions for test institutions'
    ],
    [
        'table' => 'library_reservations',
        'where' => "`institution_id` != 1",
        'description' => 'Library reservations for test institutions'
    ],
    [
        'table' => 'library_stock_adjustments',
        'where' => "`institution_id` != 1",
        'description' => 'Library stock adjustments for test institutions'
    ],
    [
        'table' => 'library_books',
        'where' => "`institution_id` != 1 OR `title` LIKE 'DEV_TEST%' OR `title` LIKE 'E2E%' OR `title` LIKE 'RELEASE_TEST%' OR `author` LIKE 'DEV_TEST%' OR `author` LIKE 'E2E%' OR `author` LIKE 'RELEASE_TEST%'",
        'description' => 'Test library book created in E2E spec'
    ],
    [
        'table' => 'exam_policies',
        'where' => "`institution_id` != 1",
        'description' => 'Exam policies for test institutions'
    ],
    [
        'table' => 'exam_policy_components',
        'where' => "`institution_id` != 1",
        'description' => 'Exam policy components for test institutions'
    ],
    [
        'table' => 'admit_card_clearance_rules',
        'where' => "`institution_id` != 1",
        'description' => 'Clearance rules for test institutions'
    ],
    [
        'table' => 'assessment_events',
        'where' => "`institution_id` = 1 AND `title` LIKE 'DEV_TEST%'",
        'description' => 'Assessment event for test run'
    ],
    [
        'table' => 'grading_schemes',
        'where' => "`institution_id` = 1 AND `name` LIKE 'DEV_TEST%'",
        'description' => 'Grading scheme for test run'
    ],
    [
        'table' => 'roll_number_configurations',
        'where' => "`institution_id` != 1",
        'description' => 'Roll number configs for test institutions'
    ],
    [
        'table' => 'roll_number_sequences',
        'where' => "`institution_id` != 1",
        'description' => 'Roll number sequences for test institutions'
    ],
    [
        'table' => 'roles',
        'where' => "`institution_id` != 1",
        'description' => 'Custom roles created for test institutions'
    ],
    [
        'table' => 'technologies',
        'where' => "`name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E_TEST%' OR `code` LIKE 'DEV_TEST%'",
        'description' => 'Technologies created during test runs'
    ],
    [
        'table' => 'departments',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E_TEST%'))",
        'description' => 'Departments created during test runs'
    ],
    [
        'table' => 'academic_class_aliases',
        'where' => "`institution_id` != 1 OR `academic_class_id` IN (SELECT id FROM academic_classes WHERE `institution_id` = 1 AND (`class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'E2E%' OR `class_name` LIKE 'RELEASE_TEST%'))",
        'description' => 'Aliases belonging to test academic classes'
    ],
    [
        'table' => 'academic_class_sections',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'E2E%' OR `class_name` LIKE 'RELEASE_TEST%'))",
        'description' => 'Sections belonging to test academic classes'
    ],
    [
        'table' => 'academic_classes',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`class_name` LIKE 'DEV_TEST%' OR `class_name` LIKE 'E2E%' OR `class_name` LIKE 'RELEASE_TEST%'))",
        'description' => 'Classes created during test runs'
    ],
    [
        'table' => 'academic_sessions',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`name` LIKE 'DEV_TEST%' OR `session_name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E%' OR `session_name` LIKE 'E2E%'))",
        'description' => 'Academic sessions created for test institutions'
    ],
    [
        'table' => 'users',
        'where' => "`institution_id` != 1 OR (`institution_id` = 1 AND (`username` LIKE 'e2e_%' OR `username` LIKE 'test_%' OR `username` LIKE 'DEV_TEST%' OR `username` LIKE 'RELEASE_TEST%' OR `email` LIKE '%@scholaraims.test' OR `name` LIKE 'DEV_TEST%' OR `name` LIKE 'E2E%'))",
        'description' => 'Test users created during E2E/dev runs'
    ],
    [
        'table' => 'institutions',
        'where' => "`id` != 1 AND (`institution_name` LIKE 'DEV_TEST%' OR `institution_name` LIKE 'E2E_TEST%' OR `institution_name` LIKE 'PERM_TEST%' OR `institution_code` LIKE 'E2E%' OR `is_demo` = 1)",
        'description' => 'Test institutions created by automated test fixtures'
    ],
    [
        'table' => 'fee_challan_sequences',
        'where' => "`institution_id` NOT IN (SELECT id FROM institutions)",
        'description' => 'Orphaned challan sequences from removed test institutions'
    ],
    [
        'table' => 'fee_structures',
        'where' => "`institution_id` NOT IN (SELECT id FROM institutions)",
        'description' => 'Orphaned fee structures from removed test institutions'
    ],
    [
        'table' => 'student_promotion_history',
        'where' => "`institution_id` NOT IN (SELECT id FROM institutions)",
        'description' => 'Orphaned promotion history from removed test institutions'
    ]
];

echo "Beginning database cleanup transaction...\n";
$conn->begin_transaction();
$conn->query("SET FOREIGN_KEY_CHECKS=0");

$totalDeleted = 0;
$executedTables = 0;

try {
    foreach ($cleanupPlan as $item) {
        $table = $item['table'];
        $where = $item['where'];

        $del = $conn->query("DELETE FROM `$table` WHERE $where");
        if (!$del) {
            throw new Exception("Failed deleting from `$table`: " . $conn->error);
        }
        $affected = $conn->affected_rows;
        if ($affected > 0) {
            printf("  [DELETED] %-32s : %6d rows (%s)\n", $table, $affected, $item['description']);
            $totalDeleted += $affected;
            $executedTables++;
        }
    }

    $conn->commit();
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
    echo "\n>>> TRANSACTION COMMITTED SUCCESSFULLY: $totalDeleted test residue rows removed across $executedTables tables. <<<\n\n";
} catch (Exception $e) {
    $conn->rollback();
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
    die("FATAL ERROR: Transaction rolled back. " . $e->getMessage() . "\n");
}
