<?php
define('SUPPRESS_ERROR_HANDLER', true);
$_SERVER['PHP_SELF'] = '/install/test_finance_due_date_defaults.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

$failures = 0;
function dueDateAssert(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;
try {
    $name = "DEV_TEST_DueDates_{$suffix}";
    $email = strtolower($name) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    $stmt->execute();
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $conn->query("INSERT INTO global_attendance_settings (institution_id) VALUES ({$institutionId})");
    $service = new FeeService($conn, $institutionId, null, new DateTimeZone('Asia/Karachi'));
    $timezone = new DateTimeZone('Asia/Karachi');
    $base = new DateTimeImmutable('today', $timezone);
    $values = [
        'small_payment_due_days' => 4,
        'lifecycle_transfer_auto_cancel_days' => 7,
        'invoice_due_days' => 9,
        'scheduled_installment_due_days' => 17,
        'allow_historical_fee_receipts' => 1,
    ];

    $saved = $service->saveDueDateDefaults($values);
    dueDateAssert(($saved['status'] ?? '') === 'success', 'due-date defaults save through the service layer: ' . json_encode($saved));
    $actualPeriods = $service->getDuePeriodDefaults();
    foreach ($values as $key => $value) {
        dueDateAssert(($actualPeriods[$key] ?? null) === $value, "{$key} is tenant-scoped and persisted");
    }

    $actual = $service->getDueDateDefaults($timezone);
    $smallDate = $base->modify('+4 days')->format('Y-m-d');
    $invoiceDate = $base->modify('+9 days')->format('Y-m-d');
    foreach (['admission_form_voucher_due_date', 'shift_transfer_due_date', 'technology_transfer_due_date'] as $key) {
        dueDateAssert(($actual[$key] ?? null) === $smallDate, "{$key} uses the small-payment period");
    }
    foreach (['admission_package_due_date', 'tuition_first_due_date', 'one_off_invoice_due_date', 'bulk_invoice_due_date'] as $key) {
        dueDateAssert(($actual[$key] ?? null) === $invoiceDate, "{$key} uses the invoice-payment period");
    }

    $nextWeekday = $base->modify('+1 day');
    while ((int)$nextWeekday->format('N') > 5) $nextWeekday = $nextWeekday->modify('+1 day');
    $workingValues = $values;
    $workingValues['small_payment_due_days'] = 1;
    $workingValues['small_payment_counted_weekdays'] = '1111100';
    $workingValues['small_payment_closure_dates'] = $nextWeekday->format('Y-m-d');
    dueDateAssert(($service->saveDueDateDefaults($workingValues)['status'] ?? '') === 'success', 'working-day calendar can be saved per institution');
    $expectedWorkingDue = $nextWeekday->modify('+1 day');
    while ((int)$expectedWorkingDue->format('N') > 5) $expectedWorkingDue = $expectedWorkingDue->modify('+1 day');
    dueDateAssert($service->getDueDateDefaults($timezone)['admission_form_voucher_due_date'] === $expectedWorkingDue->format('Y-m-d'),
        'small-payment due date skips weekends and institute closures');
    $invalidCalendar = $workingValues;
    $invalidCalendar['small_payment_counted_weekdays'] = '0000000';
    dueDateAssert(($service->saveDueDateDefaults($invalidCalendar)['status'] ?? '') === 'error', 'at least one counted weekday is required');
    $invalidCalendar = $workingValues;
    $invalidCalendar['small_payment_closure_dates'] = '2026-02-30';
    dueDateAssert(($service->saveDueDateDefaults($invalidCalendar)['status'] ?? '') === 'error', 'invalid closure dates are rejected');

    $invalid = $values;
    $invalid['invoice_due_days'] = 366;
    dueDateAssert(($service->saveDueDateDefaults($invalid)['status'] ?? '') === 'error', 'due periods longer than 365 days are rejected');
    $invalid = $values;
    $invalid['lifecycle_transfer_auto_cancel_days'] = 366;
    dueDateAssert(($service->saveDueDateDefaults($invalid)['status'] ?? '') === 'error', 'transfer auto-cancellation periods longer than 365 days are rejected');
    $invalid = $values;
    $invalid['scheduled_installment_due_days'] = 61;
    dueDateAssert(($service->saveDueDateDefaults($invalid)['status'] ?? '') === 'error', 'scheduled installment due periods longer than 60 days are rejected');

    $challanView = file_get_contents(__DIR__ . '/../student_management/views/finance_settings/partials/tab_challan_print.php');
    $dueDateView = file_get_contents(__DIR__ . '/../student_management/views/finance_settings/partials/tab_due_date_defaults.php');
    dueDateAssert(!str_contains($challanView, 'name="billing_default_due_days"'), 'Challan & Print no longer duplicates the installment due-period control');
    dueDateAssert(str_contains($dueDateView, 'name="scheduled_installment_due_days"'), 'Due Dates owns the scheduled installment due-period control');
    dueDateAssert(str_contains($dueDateView, 'name="lifecycle_transfer_auto_cancel_days"'), 'Due Dates exposes transfer reservation auto-cancellation');
    dueDateAssert(str_contains($dueDateView, 'name="allow_historical_fee_receipts"'), 'Due Dates exposes the historical received-date policy');

    $paymentService = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
    dueDateAssert(str_contains($paymentService, "modify('-7 days')") && str_contains($paymentService, 'FEE_INVOICE_ISSUE_DATE_CORRECTED'), 'historical payments backdate invoice issue dates by seven days with audit evidence');

    $financeJs = file_get_contents(__DIR__ . '/../student_management/assets/js/finance_settings.js');
    dueDateAssert(str_contains($financeJs, "bindAjaxForm('dueDateDefaultsForm'"), 'Finance Settings binds the due-date form to its AJAX save endpoint');

    $worker = file_get_contents(__DIR__ . '/../tools/run_provisional_expiry_worker.php');
    dueDateAssert(str_contains($worker, 'expireOverdueTransferRequests()'), 'Admission maintenance worker processes expired transfer reservations');
    $emailWorker = file_get_contents(__DIR__ . '/../tools/run_email_queue_worker.php');
    dueDateAssert(str_contains($emailWorker, 'runAdmissionMaintenance($conn)'), 'Existing scheduled email worker also runs admission maintenance on hosts without crontab');
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}

exit($failures === 0 ? 0 : 1);
