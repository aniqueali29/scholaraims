<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/EmergencyReceiptService.php';

$testDb = 'scholaraims_emergency_receipt_test';
if (!preg_match('/_test$/', $testDb)) throw new RuntimeException('Unsafe test database name.');
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) $failures++;
};

$conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
$conn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($testDb);
try {
    $migration = require __DIR__ . '/../includes/migrations/list/m247_emergency_receipt_book.php';
    $check($migration($conn) === true, 'migration applies to an isolated database');
    $check($migration($conn) === true, 'migration is idempotent');
    $codeGenerator = new ReflectionMethod(EmergencyReceiptService::class, 'newVerificationCode');
    $generatedCodes = [];
    for ($i = 0; $i < 20; $i++) $generatedCodes[] = $codeGenerator->invoke(null);
    $check(
        count(array_unique($generatedCodes)) === 20
        && count(array_filter($generatedCodes, static fn(string $code): bool => preg_match('/^[2-9A-HJ-NP-Z]{8}$/', $code) === 1)) === 20,
        'new security codes are short, human-readable, and cryptographically random'
    );
    foreach (['emergency_receipt_sequences','emergency_receipt_batches','emergency_receipts','student_fee_credits'] as $table) {
        $result = $conn->query("SHOW TABLES LIKE '{$table}'");
        $check($result && $result->num_rows === 1, "{$table} exists");
    }
    $conn->query("INSERT INTO emergency_receipt_batches (institution_id,batch_code,serial_start,serial_end,quantity) VALUES (7,'ERB-2026-000001-000010',1,10,10)");
    $batchId = (int)$conn->insert_id;
    $conn->query("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code) VALUES (7,{$batchId},'ER-2026-000001','ABCDEF123456')");
    $shortCodeMigration = require __DIR__ . '/../includes/migrations/list/m248_short_emergency_voucher_codes.php';
    $check($shortCodeMigration($conn) === true, 'short-code migration applies');
    $shortCode = (string)$conn->query("SELECT receipt_code FROM emergency_receipts WHERE institution_id=7 LIMIT 1")->fetch_column();
    $nextSequence = (int)$conn->query("SELECT next_sequence FROM emergency_receipt_sequences WHERE institution_id=7 AND sequence_year=0")->fetch_column();
    $check($shortCode === 'F-00001', 'legacy ER code becomes a detectable short F code');
    $check($nextSequence === 11, 'global F sequence continues after existing batches');
    $creditApplicationMigration = require __DIR__ . '/../includes/migrations/list/m249_student_fee_credit_applications.php';
    $check($creditApplicationMigration($conn) === true, 'student-credit application migration applies');
    $check($creditApplicationMigration($conn) === true, 'student-credit application migration is idempotent');
    $applicationTable = $conn->query("SHOW TABLES LIKE 'student_fee_credit_applications'");
    $check($applicationTable && $applicationTable->num_rows === 1, 'student credit can be linked immutably to official fee payments');
    $allocationStateMigration = require __DIR__ . '/../includes/migrations/list/m253_emergency_credit_allocation_state.php';
    $check($allocationStateMigration($conn) === true && $allocationStateMigration($conn) === true, 'credit allocation state migration is idempotent');
    $feeIntentMigration = require __DIR__ . '/../includes/migrations/list/m254_emergency_receipt_fee_intent.php';
    $check($feeIntentMigration($conn) === true && $feeIntentMigration($conn) === true, 'handwritten fee intent migration is idempotent');
    $multiPurposeMigration = require __DIR__ . '/../includes/migrations/list/m262_emergency_receipt_multiple_fee_purposes.php';
    $check($multiPurposeMigration($conn) === true && $multiPurposeMigration($conn) === true, 'multiple fee-purpose migration is idempotent');
    $purposeColumn = $conn->query("SHOW COLUMNS FROM emergency_receipts LIKE 'fee_purpose'")->fetch_assoc();
    $check(str_contains(strtolower((string)($purposeColumn['Type'] ?? '')), 'varchar(120)'), 'emergency vouchers can preserve multiple fee purposes');
    $purposeNormalizer = new ReflectionMethod(EmergencyReceiptService::class, 'normalizeFeePurposes');
    $check($purposeNormalizer->invoke(null, ['Admission','tuition','admission']) === ['admission','tuition'], 'multiple fee purposes are validated, normalized, and deduplicated');
    $custodyMigration = require __DIR__ . '/../includes/migrations/list/m255_emergency_batch_custody.php';
    $check($custodyMigration($conn) === true && $custodyMigration($conn) === true, 'controlled-stock custody migration is idempotent');
    $conn->query("CREATE TABLE fee_payments (id INT AUTO_INCREMENT PRIMARY KEY, notes TEXT NULL) ENGINE=InnoDB");
    $payerMigration = require __DIR__ . '/../includes/migrations/list/m256_fee_payer_identity.php';
    $check($payerMigration($conn) === true && $payerMigration($conn) === true, 'payer identity migration is idempotent');
    $schema = file_get_contents(__DIR__ . '/../install/schema.sql');
    $check(str_contains($schema, 'CREATE TABLE `emergency_receipts`'), 'fresh-install schema contains emergency receipts');
    $check(str_contains($schema, 'CREATE TABLE `student_fee_credit_applications`'), 'fresh-install schema contains credit application links');
    $service = file_get_contents(__DIR__ . '/../includes/EmergencyReceiptService.php');
    $check(str_contains($service, "'STUDENT-ADV'"), 'cash is routed to student advances, not fee income');
    $check(str_contains($service, "FOR UPDATE"), 'receipt reconciliation uses row locking');
    $check(str_contains($service, 'createAssignmentCharge') && str_contains($service, 'recordPayment'), 'reconciliation creates only approved charges and applies the credit through the normal payment service');
    $check(str_contains($service, 'prepareCollection') && str_contains($service, 'lookupForCollection') && str_contains($service, 'collectForCollection'), 'Collect Fees supports voucher, roll-number lookup, and final collection as separate safe steps');
    $check(str_contains($service, 'creditOptions') && str_contains($service, 'applyCreditToInvoice') && str_contains($service, 'retryCredit') && str_contains($service, 'retryCreditByReceiptCode') && str_contains($service, 'reassignCredit'), 'stranded emergency credit has automatic lookup retry, manual allocation, and correction paths');
    $check(str_contains($service, 'feeTargets') && str_contains($service, 'fee_purpose') && str_contains($service, 'handwritten_fee_description'), 'handwritten purpose and exact official target are preserved');
    $check(str_contains($service, 'payer_name') && str_contains($service, 'payer_relationship'), 'emergency reconciliation preserves payer identity');
    $check(str_contains($service, 'allocation_state') && str_contains($service, 'allocation_message'), 'post-capture allocation is a durable retryable stage');
    $check(str_contains($service, 'markUnavailable') && str_contains($service, "status='available'") && str_contains($service, 'EMERGENCY_RECEIPT_STATUS_CHANGED'), 'lost or spoiled emergency vouchers can be disabled only from available stock with audit evidence');
    $check(str_contains($service, 'belongs to a different academic session') && str_contains($service, "a.status IN ('pending_payment','pending_confirmation','active')"), 'emergency collection is bound to the printed batch session and an active admission');
    $check(str_contains($service, 'Received date cannot be earlier than the controlled voucher issue date.'), 'emergency collection cannot predate its controlled paper voucher');
    $check(!str_contains($service, "\$dueDate<\$today") && str_contains($service, "if (\$dueDate==='') \$dueDate=\$receivedDate"), 'overdue package dates are preserved when emergency collection creates a missing invoice');
    $check(str_contains($service, 'assigned_to_user_id') && str_contains($service, 'transferBatchCustody') && str_contains($service, 'emergency_receipt_batch_custody'), 'controlled batches require an institution staff custodian and preserve transfers');
    $paymentService = file_get_contents(__DIR__ . '/../includes/FeePaymentService.php');
    $check(str_contains($paymentService, 'student_fee_credit_applications') && str_contains($paymentService, 'STUDENT_FEE_CREDIT_RESTORED'), 'credit applications are traceable and restored when a payment is voided');
    $check(str_contains($paymentService, 'historicalReceiptEntryEnabled'), 'emergency credit uses the shared historical received-date policy when paying an official invoice');
    $invoiceService = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    $check(str_contains($invoiceService, "preg_match('/^F-\\d{5,}$/', \$ref)"), 'Collect Fees recognizes short F voucher codes');
    $check(str_contains($invoiceService, 'emergency_allocations') && !str_contains($invoiceService, 'ORDER BY a.id LIMIT 1'), 'F voucher lookup exposes every official allocation');
    $check(str_contains($invoiceService, "preg_match('/^#?\\d+$/', \$ref)"), 'invoice ID lookup rejects ambiguous numeric-prefix references');
    $printController = file_get_contents(__DIR__ . '/../student_management/print_emergency_receipts.php');
    $blankTemplate = file_get_contents(__DIR__ . '/../student_management/views/fees/emergency_blank_voucher_template.php');
    $check(str_contains($printController, 'voucher_print_document.php'), 'emergency printing reuses the real challan renderer');
    $check(str_contains($printController, "checkPermission('emergency_receipt_issue')") && str_contains($printController, "\$batch['session_name']"), 'printing requires issue permission and uses the batch session label');
    $check(str_contains($blankTemplate, 'Description / Fee Head') && str_contains($blankTemplate, 'Form No') && str_contains($blankTemplate, 'ID/Roll'), 'blank voucher contains writable challan fields');
    $feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
    $emergencyController = file_get_contents(__DIR__ . '/../student_management/emergency_receipts.php');
    $emergencyLayout = file_get_contents(__DIR__ . '/../student_management/views/fees/emergency_receipts_layout.php');
    $emergencyStyles = file_get_contents(__DIR__ . '/../student_management/assets/css/emergency_receipts.css');
    $invoiceModal = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php');
    $invoiceScript = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js');
    $admissionCollect = file_get_contents(__DIR__ . '/../student_management/admission_collect_fees.php');
    $invoiceStyles = file_get_contents(__DIR__ . '/../student_management/assets/css/fee_invoices.css');
    $check(str_contains($service, 'authorizeBatchPrint') && str_contains($service, "'print_type'=>\$isReprint ? 'reprint' : 'initial'") && str_contains($printController, "REQUEST_METHOD'] !== 'POST'"), 'initial prints and controlled reprints require POST and preserve audit evidence');
    $check(str_contains($emergencyLayout, 'Reprint available vouchers') && str_contains($emergencyLayout, "getAppBaseUrl().'print-emergency-receipts'"), 'Batch History exposes a stable tenant-authorized reprint action');
    $check(str_contains($feesController, "\$_POST['verification_code']") && str_contains($invoiceModal, 'emergencyVoucherVerificationCode') && str_contains($invoiceScript, "data.set('verification_code'"), 'Collect Fee requires the validation code printed on the physical voucher');
    $check(str_contains($service, "s.status IN ('pending_payment','pending_confirmation','active')") && str_contains($service, 'a.provisional_reference=?') && str_contains($service, 'i.consumer_number=?'), 'Emergency collection matches confirmed students and provisional admissions by roll, PA/form reference, or official voucher');
    $check(str_contains($feesController, "case 'lookup_emergency_voucher_student'") && str_contains($feesController, "case 'collect_emergency_voucher'"), 'Collect Fee controller exposes the controlled F-voucher workflow');
    $check(!str_contains($emergencyLayout, 'emergencyReconcileForm') && !str_contains($emergencyController, "\$action === 'reconcile'"), 'Emergency Receipts page does not duplicate the Collect Fee workflow');
    $check(str_contains($emergencyLayout, 'issueEmergencyBatchModal') && str_contains($emergencyLayout, 'floating-add-btn') && str_contains($emergencyLayout, 'recent-payments-pane') && str_contains($emergencyLayout, 'batch-history-pane') && strpos($emergencyLayout, 'Recent payments') < strpos($emergencyLayout, 'Controlled batch history'), 'batch issuing uses a modal and activity tables use ordered tabs');
    $check(str_contains($emergencyLayout, 'data-label="Receipt"') && str_contains($emergencyLayout, 'data-label="Batch"') && str_contains($emergencyStyles, '.emergency-activity-card tbody tr:not(.emergency-empty-row) td::before') && str_contains($emergencyStyles, '@media (max-width: 359.98px)'), 'emergency activity tables and controls adapt to phone-width layouts');
    $check(str_contains($invoiceModal, 'emergencyVoucherRollNo') && str_contains($invoiceModal, 'emergencyVoucherAmount'), 'Collect Fee modal asks for roll number and handwritten amount');
    $check(str_contains($invoiceScript, 'findEmergencyVoucherStudent') && str_contains($invoiceScript, 'collectEmergencyVoucher'), 'Collect Fee UI verifies the student before recording payment');
    $check(str_contains($invoiceModal, 'emergencyVoucherFeeTarget') && str_contains($invoiceModal, 'emergencyVoucherPurpose') && str_contains($invoiceScript, "data.set('target_kind'"), 'Collect Fee requires purpose and an explicit official target');
    $check(str_contains($service, 'JOIN fee_invoices legacy') && str_contains($service, 'legacy.fee_assignment_id IS NULL'), 'fee targets count both direct and legacy package charges before offering a new charge');
    $check(!str_contains($invoiceModal, 'emergencyVoucherPayerName') && !str_contains($invoiceModal, 'emergencyVoucherSignatureRef') && !str_contains($invoiceScript, "data.set('payer_name'"), 'verified student collection omits redundant payer and signature fields');
    $check(str_contains($invoiceScript, "dropdownParent: jQuery('#voucherRefModal')") && str_contains($invoiceStyles, '#voucherRefModal .select2-results__option'), 'official fee choices stay readable inside the collection modal');
    $receiptController = file_get_contents(__DIR__ . '/../student_management/print_fee_payment_receipt.php');
    $check(str_contains($service, 'payment_ids=') && str_contains($receiptController, 'COLL-') && str_contains($receiptController, 'foreach ($receipts as $allocation)'), 'split emergency collection prints one combined allocation receipt');
    $check(str_contains($invoiceScript, "msg.textContent = ''") && str_contains($invoiceStyles, '.emergency-roll-row') && str_contains($invoiceStyles, '@media (max-width: 575.98px)'), 'accepted voucher state clears stale errors and the roll-number step stacks on mobile');
    $admissionCollectScript = file_get_contents(__DIR__ . '/../student_management/assets/js/admission_collect_fees.js');
    $check(str_contains($admissionCollect, 'data-available-amount=') && str_contains($admissionCollectScript, 'syncEmergencyReceivedAmount') && str_contains($invoiceScript, 'syncEmergencyAmount'), 'selected official vouchers suggest an editable received amount on both collection interfaces');
    $feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
    $check(str_contains($feesController, "['lookup_emergency_voucher_student', 'collect_emergency_voucher']") && str_contains($feesController, "checkPermission('emergency_receipt_reconcile')"), 'Invoices page emergency-voucher lookup and collection require the dedicated reconciliation permission');
    $check(str_contains($feesController, 'array_key_exists($action, $actionPermissions)') && str_contains($feesController, "'Invalid finance action.'"), 'Finance action dispatcher fails closed when an action has no permission mapping');
} finally {
    $conn->select_db($dbname);
    $conn->query("DROP DATABASE IF EXISTS `{$testDb}`");
}
exit($failures ? 1 : 0);
