<?php
/**
 * Deterministic base fixture for the isolated admission lifecycle matrix.
 */

$targetDb = getenv('LIFECYCLE_TEST_DB') ?: '';
if (!preg_match('/^scholaraims_lifecycle_test_[a-zA-Z0-9_]+$/', $targetDb)) {
    fwrite(STDERR, "Refusing to seed an unguarded lifecycle database.\n");
    exit(1);
}

$conn = @new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    fwrite(STDERR, "Lifecycle fixture database unavailable: {$conn->connect_error}\n");
    exit(1);
}

$queries = [
    "INSERT INTO institutions (
        id, institution_name, institution_code, email, approval_status, active_session_id,
        lifecycle_shift_transfer_fee, lifecycle_technology_transfer_fee
    ) VALUES
        (1, 'DEV_TEST Lifecycle Institute', 'DEVLC1', 'lifecycle1@example.test', 'approved', 1, 0, 0),
        (2, 'DEV_TEST Lifecycle Tenant Two', 'DEVLC2', 'lifecycle2@example.test', 'approved', 4, 0, 0)",
    "INSERT INTO users (id, name, email, institution_id, password, role, permissions, is_verified, staff_status, two_factor_enabled) VALUES
        (1, 'DEV_TEST Super Admin', 'lifecycle-admin@example.test', 1, 'not-used', 'super_admin', 'all', 1, 'active', 1),
        (2, 'DEV_TEST Teacher', 'lifecycle-teacher@example.test', 1, 'not-used', 'teacher', 'attendance', 1, 'active', 1),
        (3, 'DEV_TEST Accountant', 'lifecycle-accountant@example.test', 1, 'not-used', 'accountant', 'students,issue_refund', 1, 'active', 1),
        (4, 'DEV_TEST Refund Staff', 'lifecycle-refund@example.test', 1, 'not-used', 'staff', 'issue_refund', 1, 'active', 1),
        (5, 'DEV_TEST Student User', 'lifecycle-student@example.test', 1, 'not-used', 'student', '', 1, 'active', 1)",
    "INSERT INTO academic_sessions (id, institution_id, name, session_name, start_date, end_date, is_active) VALUES
        (1, 1, '2026-2027', '2026-2027', '2026-01-01', '2026-12-31', 1),
        (3, 1, '2027-2028', '2027-2028', '2027-01-01', '2027-12-31', 1),
        (4, 2, '2026-2027', '2026-2027', '2026-01-01', '2026-12-31', 1)",
    "INSERT INTO departments (id, institution_id, name) VALUES
        (1, 1, 'DEV_TEST Engineering'),
        (2, 2, 'DEV_TEST Engineering Two')",
    "INSERT INTO technologies (id, dept_id, name, code, seat_capacity) VALUES
        (1, 1, 'DEV_TEST Technology', 'DLT1', 1000),
        (2, 2, 'DEV_TEST Technology Two', 'DLT2', 1000),
        (3, 1, 'DEV_TEST Alternate Technology', 'DLT3', 1000)",
    "INSERT INTO academic_classes (id, institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES
        (1, 1, 'First Year', 1, 1, 1),
        (2, 2, 'First Year', 1, 1, 1)",
    "INSERT INTO academic_class_aliases (institution_id, academic_class_id, alias_name, alias_key) VALUES
        (1, 1, 'First Year', 'year-1'),
        (2, 2, 'First Year', 'year-1')",
    "INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES
        (1, 'First Year', 'A', 1),
        (2, 'First Year', 'A', 1)",
    "INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, normal_balance, is_cash_account, is_bank_account, is_active) VALUES
        (1, 'DEV-CASH', 'DEV_TEST Cash', 'asset', 'debit', 1, 0, 1),
        (1, 'DEV-BANK', 'DEV_TEST Bank', 'asset', 'debit', 0, 1, 1),
        (1, 'DEV-FEE-INCOME', 'DEV_TEST Fee Income', 'income', 'credit', 0, 0, 1),
        (1, 'STUDENT-ADV', 'DEV_TEST Student Advances', 'liability', 'credit', 0, 0, 1)",
    "INSERT INTO accounting_voucher_types (institution_id, type_code, label, prefix, affects_cashbook, affects_bankbook, is_active) VALUES
        (1, 'CPV', 'Cash Payment Voucher', 'CPV', 1, 0, 1),
        (1, 'BPV', 'Bank Payment Voucher', 'BPV', 0, 1, 1)",
];

foreach ($queries as $sql) {
    if (!$conn->query($sql)) {
        fwrite(STDERR, "Fixture seed failed: {$conn->error}\nSQL: {$sql}\n");
        exit(1);
    }
}

echo "Seeded deterministic lifecycle fixtures.\n";
$conn->close();
