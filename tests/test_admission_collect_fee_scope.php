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
foreach (['admission_collect_form_vouchers_enabled', 'admission_collect_shift_transfer_enabled', 'admission_collect_student_invoices_enabled'] as $column) {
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
$defaultResult = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'admission_collect_student_invoices_enabled'");
$defaultRow = $defaultResult ? $defaultResult->fetch_assoc() : [];
admission_collect_scope_assert((string)($defaultRow['Default'] ?? '') === '0', 'Student invoice collection defaults to disabled');

$page = file_get_contents(__DIR__ . '/../student_management/admission_collect_fees.php') ?: '';
$pageJs = file_get_contents(__DIR__ . '/../student_management/assets/js/admission_collect_fees.js') ?: '';
admission_collect_scope_assert(str_contains($page, 'Application form fee paid.') && str_contains($page, 'Academic fees paid:') && !str_contains($page, 'This voucher is fully paid.'), 'Form fee and academic fees are identified separately');
admission_collect_scope_assert(str_contains($page, 'if ($canCollectStudentInvoices && ($form[') && str_contains($page, '->getEligibility((int)$form['), 'Academic details use the admission gate only for authorized collectors');
admission_collect_scope_assert(str_contains($page, 'Payment recorded. Receipt #') && str_contains($page, 'Check bank reconciliation before collecting again.'), 'Bank claims and captured payment receipts have distinct notices');
$transferService = file_get_contents(__DIR__ . '/../includes/AdmissionTransferService.php') ?: '';
admission_collect_scope_assert(strpos($page, 'getTransferTypeForInvoice') !== false, 'Admission collect invoice guard delegates transfer lookup to its service');
admission_collect_scope_assert(strpos($transferService, "transfer_type IN ('shift', 'technology')") !== false, 'Admission collect service recognizes lifecycle transfer invoices');
admission_collect_scope_assert(strpos($page, 'admission_collect_form_vouchers_enabled') !== false, 'Admission collect page reads form voucher permission');
admission_collect_scope_assert(strpos($page, 'admission_collect_shift_transfer_enabled') !== false, 'Admission collect page reads shift transfer permission');
admission_collect_scope_assert(strpos($page, 'admission_collect_student_invoices_enabled') !== false, 'Admission collect page reads student invoice setting');
admission_collect_scope_assert(str_contains($page, '$canCollectStudentInvoices = $manualCollectionAvailable && $allowStudentInvoiceCollection && checkPermission(\'fee_payment_collect\')'), 'Student invoice collection requires manual collection, desk settings and payment RBAC permission');
admission_collect_scope_assert(strpos($page, '$invoiceCollectionAllowed') !== false, 'Configured standard invoices can pass the Admission desk scope guard');
admission_collect_scope_assert(strpos($page, '$feeService->recordPayment(') !== false, 'Admission collect page uses centralized invoice payment recording');
admission_collect_scope_assert(strpos($page, 'name="action" value="find_fee"') !== false && strpos($page, 'retryCreditByReceiptCode') !== false, 'Emergency voucher search uses a CSRF-protected automatic credit-link action');
admission_collect_scope_assert(strpos($page, "json_encode(['status' => 'redirect', 'redirect' => \$redirect])") !== false && strpos($page, 'data-native-submit') === false, 'Voucher searches and collections use the SPA AJAX redirect contract without full page submissions');
preg_match_all('/<form\b[^>]*>/i', $page, $deskForms);
admission_collect_scope_assert(count($deskForms[0]) >= 7 && !array_filter($deskForms[0], static fn(string $tag): bool => !str_contains($tag, 'data-ajax-self')) && str_contains($page, 'assets/js/admission_collect_fees.js'), 'Every Collect Fees form is owned by the module AJAX controller');
admission_collect_scope_assert(strpos($pageJs, "document.addEventListener('submit'") !== false && strpos($pageJs, 'event.preventDefault()') !== false && strpos($pageJs, "window.loadModule(redirect") !== false, 'Collect Fees submits through AJAX and refreshes through SPA navigation');
admission_collect_scope_assert(strpos($page, "student_management/admission_collect_fees.php") !== false && strpos($pageJs, 'withAjax(controllerEndpoint())') !== false, 'Collect Fees AJAX posts to the physical controller instead of the pretty shell route');
admission_collect_scope_assert(strpos($page, "checkPermission('emergency_receipt_reconcile')") !== false, 'Automatic emergency credit linking requires reconciliation permission');
admission_collect_scope_assert(strpos($page, "'lookup_emergency_voucher_student'") !== false && strpos($page, "'collect_emergency_voucher'") !== false, 'Admission Collect Fees owns the complete emergency voucher workflow');
admission_collect_scope_assert(strpos($page, 'name="student_reference"') !== false && strpos($page, 'roll, PA, or official invoice number') !== false && strpos($page, 'enter its V-number') !== false, 'Emergency collection supports form vouchers and provisional admissions without an official roll number');
admission_collect_scope_assert(strpos($page, 'name="transaction_ref"') !== false, 'Student invoice collection captures the required transaction reference');
admission_collect_scope_assert(strpos($page, '$_POST[\'transaction_ref\'] ?? null') !== false, 'Student invoice collection submits the transaction reference to the payment service');
admission_collect_scope_assert(strpos($page, "'allow_payment_before_issue_date' => checkPermission('fee_payment_date_adjust')") !== false, 'Admission invoice collection permits pre-issue received dates only for date-adjustment users');
admission_collect_scope_assert(strpos($page, "'idempotency_key' => \$_POST['payment_request_key'] ?? ''") !== false && strpos($page, 'name="payment_request_key"') !== false, 'Admission invoice collection rejects replayed browser payment submissions');
admission_collect_scope_assert(substr_count($page, 'name="payment_date"') === 2, 'Both Admission desk collection forms require a received date');
admission_collect_scope_assert(substr_count($page, '$_POST[\'payment_date\'] ?? null') === 2, 'Both Admission desk payment paths submit the received date to their services');
admission_collect_scope_assert(strpos($page, "checkPermission('admission_lifecycle')") !== false, 'Admission lifecycle permission can access configured admission-desk collection');
admission_collect_scope_assert(strpos($page, "checkPermission('students')") === false, 'Broad academic students permission cannot access admission fee collection');

echo "\nAdmission collect scope checks: {$pass} passed, {$fail} failed.\n";
if ($fail > 0) {
    exit(1);
}
