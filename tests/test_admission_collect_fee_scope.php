<?php
/**
 * Admission Collect Fees scope guard regression checks.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

global $conn;
$pass = 0;
$fail = 0;

function admission_collect_scope_assert(bool $condition, string $label): void {
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}\n";
    }
}

$dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';
foreach (['admission_collect_form_vouchers_enabled', 'admission_collect_shift_transfer_enabled'] as $column) {
    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'global_attendance_settings' AND COLUMN_NAME = ?
        LIMIT 1
    ");
    $stmt->bind_param('ss', $dbName, $column);
    $stmt->execute();
    admission_collect_scope_assert((bool)$stmt->get_result()->fetch_row(), "global_attendance_settings has {$column}");
    $stmt->close();
}

$page = file_get_contents(__DIR__ . '/../student_management/admission_collect_fees.php') ?: '';
admission_collect_scope_assert(strpos($page, 'student_transfer_requests') !== false, 'Admission collect invoice guard checks transfer requests');
admission_collect_scope_assert(strpos($page, "'shift_transfer'") !== false, 'Admission collect page recognizes shift transfer invoices');
admission_collect_scope_assert(strpos($page, 'Standard student fee challans are restricted to Finance > Invoices') !== false, 'Admission collect page blocks standard fee challans');
admission_collect_scope_assert(strpos($page, 'admission_collect_form_vouchers_enabled') !== false, 'Admission collect page reads form voucher permission');
admission_collect_scope_assert(strpos($page, 'admission_collect_shift_transfer_enabled') !== false, 'Admission collect page reads shift transfer permission');

echo "\nAdmission collect scope checks: {$pass} passed, {$fail} failed.\n";
if ($fail > 0) {
    exit(1);
}
