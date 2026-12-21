<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
require_once __DIR__ . '/../includes/BankDepositClaimService.php';
require_once __DIR__ . '/../includes/PaymentChannelPolicyService.php';

$migration = require __DIR__ . '/../includes/migrations/list/m305_manual_bank_verification_mode.php';
$migration($conn);
$referenceMigration = require __DIR__ . '/../includes/migrations/list/m306_admission_form_payment_reference.php';
$referenceMigration($conn);
$verificationSourceMigration = require __DIR__ . '/../includes/migrations/list/m307_fee_payment_verification_source.php';
$verificationSourceMigration($conn);
$referenceRegistryMigration = require __DIR__ . '/../includes/migrations/list/m308_payment_reference_registry.php';
$referenceRegistryMigration($conn);

$prefix = 'DEV_TEST_DIRECT_BANK_' . strtoupper(bin2hex(random_bytes(4)));
$institutionId = $sessionId = $studentId = $userId = 0;
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
$failures = [];
$expect = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$ok) $failures[] = $message;
};

try {
    $email = strtolower($prefix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name,email,approval_status) VALUES (?,?,'approved')");
    $stmt->bind_param('ss', $prefix, $email); $stmt->execute(); $institutionId = (int)$conn->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id,name,session_name,is_active) VALUES (?,?,?,1)");
    $stmt->bind_param('iss', $institutionId, $prefix, $prefix); $stmt->execute(); $sessionId = (int)$conn->insert_id; $stmt->close();
    $conn->query("UPDATE institutions SET active_session_id={$sessionId} WHERE id={$institutionId}");
    $password = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name,email,institution_id,password,username,role,permissions,is_verified) VALUES (?,?,?,?,?,'admin','all',1)");
    $stmt->bind_param('ssiss', $prefix, $email, $institutionId, $password, $prefix); $stmt->execute(); $userId = (int)$conn->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (?,'1st Year',1,1,1)");
    $stmt->bind_param('i', $institutionId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("INSERT INTO students (institution_id,session_id,roll_no,name,class_name,section,status) VALUES (?,?,?,?,'1st Year','A','active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $prefix, $prefix); $stmt->execute(); $studentId = (int)$conn->insert_id; $stmt->close();

    $policyService = new PaymentChannelPolicyService($conn, $institutionId);
    $policy = $policyService->current();
    $expect(($policy['manual_bank_verification_mode'] ?? '') === 'direct' && empty($policy['bank_reconciliation_required']),
        'A new institution defaults to Direct Staff Confirmation without requiring a gateway configuration.');
    $invalidMode = $policyService->saveManualBankVerificationMode('unsafe_mode', $email);
    $expect(($invalidMode['status'] ?? '') === 'error' && !$policyService->requiresManualBankReconciliation(),
        'An invalid manual verification mode is rejected without changing the tenant policy.');

    $consumer = $prefix . '_INV';
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,issued_at,total_amount,paid_amount,status,consumer_number) VALUES (?,?,?,'Direct Bank Test',DATE_ADD(CURDATE(),INTERVAL 7 DAY),NOW(),1000,0,'unpaid',?)");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentId, $consumer); $stmt->execute(); $invoiceId = (int)$conn->insert_id; $stmt->close();
    $payment = (new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi')))->recordPayment(
        $invoiceId, 1000.0, 'voucher', $userId, $email, ['id'=>$institutionId,'institution_name'=>$prefix], $today,
        'Staff checked stamped voucher', false, $prefix . '_BANK_REF', null, [], ['idempotency_key' => bin2hex(random_bytes(16))]
    );
    $invoice = $conn->query("SELECT paid_amount,status FROM fee_invoices WHERE id={$invoiceId} AND institution_id={$institutionId}")->fetch_assoc() ?: [];
    $expect(($payment['status'] ?? '') === 'success' && (float)($invoice['paid_amount'] ?? 0) === 1000.0 && ($invoice['status'] ?? '') === 'paid',
        'Direct mode posts a referenced manual bank payment immediately through the authoritative fee service.');
    $claimCount = (int)$conn->query("SELECT COUNT(*) FROM fee_bank_deposit_claims WHERE institution_id={$institutionId}")->fetch_column();
    $expect($claimCount === 0, 'Direct invoice payment creates no reconciliation claim.');
    $directPaymentId = (int)($payment['payment_id'] ?? 0);
    $directPaymentSource = (string)$conn->query("SELECT verification_source FROM fee_payments WHERE id={$directPaymentId} AND institution_id={$institutionId}")->fetch_column();
    $legacyRegister = (new BankDepositClaimService($conn, $institutionId, $sessionId))->listUnverifiedCapturedPayments();
    $expect($directPaymentSource === 'direct_staff_confirmation' && (int)($legacyRegister['total'] ?? -1) === 0,
        'Intentional Direct Staff Confirmation is classified explicitly and stays out of legacy unverified deposit claims.');
    $forgedOnline = (new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi')))->recordPayment(
        $invoiceId, 1.0, 'online_gateway', $userId, $email, ['id'=>$institutionId,'institution_name'=>$prefix], $today
    );
    $expect(($forgedOnline['status'] ?? '') === 'error',
        'Staff cannot forge the internal verified-online method while Direct Staff Confirmation is active.');

    $makeForm = static function (mysqli $conn, int $institutionId, int $sessionId, string $prefix, string $suffix): array {
        $voucher = 'V-' . $prefix . '-' . $suffix;
        $token = hash('sha256', $voucher);
        $candidate = $prefix . '_' . $suffix;
        $stmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id,session_id,voucher_no,token,candidate_name,email,amount,paid_amount,status,workflow_status,issue_date,due_date,created_by) VALUES (?,?,?,?,?,'',500,0,'unpaid','form_issued',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 7 DAY),?)");
        $stmt->bind_param('iissss', $institutionId, $sessionId, $voucher, $token, $candidate, $prefix); $stmt->execute(); $id = (int)$conn->insert_id; $stmt->close();
        return ['id'=>$id,'voucher_no'=>$voucher];
    };
    $formService = new AdmissionFormVoucherService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
    $directForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'DIRECT');
    $directFormResult = $formService->collectByRef($directForm['voucher_no'], $email, 'bank_transfer', 'Stamped voucher accepted', $today, $userId, $prefix . '_FORM_DIRECT');
    $directFormState = $conn->query('SELECT status,workflow_status,payment_reference,payment_notes FROM admission_form_vouchers WHERE id=' . (int)$directForm['id'])->fetch_assoc() ?: [];
    $directFormClaims = (int)$conn->query('SELECT COUNT(*) FROM admission_form_bank_claims WHERE institution_id=' . $institutionId . ' AND voucher_id=' . (int)$directForm['id'])->fetch_column();
    $expect(($directFormResult['status'] ?? '') === 'success' && ($directFormState['status'] ?? '') === 'paid'
        && ($directFormState['workflow_status'] ?? '') === 'form_paid' && str_contains((string)($directFormState['payment_notes'] ?? ''), $prefix . '_FORM_DIRECT')
        && ($directFormState['payment_reference'] ?? '') === $prefix . '_FORM_DIRECT'
        && $directFormClaims === 0,
        'Direct mode pays an admission-form bank voucher immediately and preserves its bank reference without creating a claim.');
    $duplicateReferenceForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'DUPLICATE_REF');
    $duplicateReferenceResult = $formService->collectByRef($duplicateReferenceForm['voucher_no'], $email, 'voucher', null, $today, $userId, $prefix . '_FORM_DIRECT');
    $duplicateReferenceState = $conn->query('SELECT status FROM admission_form_vouchers WHERE id=' . (int)$duplicateReferenceForm['id'])->fetch_column();
    $expect(($duplicateReferenceResult['status'] ?? '') === 'error' && $duplicateReferenceState === 'unpaid',
        'One direct bank reference cannot pay two admission forms.');
    $invoiceReferenceForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'INVOICE_REF');
    $invoiceReferenceResult = $formService->collectByRef($invoiceReferenceForm['voucher_no'], $email, 'bank_transfer', null, $today, $userId, $prefix . '_BANK_REF');
    $invoiceReferenceState = $conn->query('SELECT status FROM admission_form_vouchers WHERE id=' . (int)$invoiceReferenceForm['id'])->fetch_column();
    $expect(($invoiceReferenceResult['status'] ?? '') === 'error' && $invoiceReferenceState === 'unpaid',
        'A student-invoice bank reference cannot be reused on an admission form.');
    $normalizedReferenceForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'NORMALIZED_REF');
    $normalizedReferenceResult = $formService->collectByRef(
        $normalizedReferenceForm['voucher_no'], $email, 'bank_transfer', null, $today, $userId,
        str_replace('_', '-', $prefix . '_BANK_REF')
    );
    $normalizedReferenceState = $conn->query('SELECT status FROM admission_form_vouchers WHERE id=' . (int)$normalizedReferenceForm['id'])->fetch_column();
    $expect(($normalizedReferenceResult['status'] ?? '') === 'error' && $normalizedReferenceState === 'unpaid',
        'Formatting differences cannot reuse one normalized bank reference across invoice and admission-form payments.');
    $crossConsumer = $prefix . '_CROSS_REF';
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,issued_at,total_amount,paid_amount,status,consumer_number) VALUES (?,?,?,'Cross Reference Test',DATE_ADD(CURDATE(),INTERVAL 7 DAY),NOW(),500,0,'unpaid',?)");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentId, $crossConsumer); $stmt->execute(); $crossInvoiceId = (int)$conn->insert_id; $stmt->close();
    $crossReferenceResult = (new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi')))->recordPayment(
        $crossInvoiceId, 500.0, 'bank_transfer', $userId, $email, ['id'=>$institutionId,'institution_name'=>$prefix], $today, null, false, $prefix . '_FORM_DIRECT'
    );
    $expect(($crossReferenceResult['status'] ?? '') === 'error',
        'An admission-form bank reference cannot be reused on a student invoice.');
    $forgedOnlineForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'FORGED_ONLINE');
    $forgedOnlineFormResult = $formService->collectByRef($forgedOnlineForm['voucher_no'], $email, 'online_gateway', null, $today, $userId, $prefix . '_FORGED');
    $forgedOnlineFormState = $conn->query('SELECT status FROM admission_form_vouchers WHERE id=' . (int)$forgedOnlineForm['id'])->fetch_column();
    $expect(($forgedOnlineFormResult['status'] ?? '') === 'error' && $forgedOnlineFormState === 'unpaid',
        'Staff cannot forge a provider-confirmed admission-form payment.');

    $strict = $policyService->saveManualBankVerificationMode('reconciliation', $email);
    $strictConsumer = $prefix . '_STRICT_INV';
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,issued_at,total_amount,paid_amount,status,consumer_number) VALUES (?,?,?,'Strict Service Guard',DATE_ADD(CURDATE(),INTERVAL 7 DAY),NOW(),750,0,'unpaid',?)");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentId, $strictConsumer); $stmt->execute(); $strictInvoiceId = (int)$conn->insert_id; $stmt->close();
    $strictDirectAttempt = (new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi')))->recordPayment(
        $strictInvoiceId, 750.0, 'bank_transfer', $userId, $email, ['id'=>$institutionId,'institution_name'=>$prefix], $today, null, false, $prefix . '_STRICT_SERVICE_REF'
    );
    $strictPaymentCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$institutionId} AND invoice_id={$strictInvoiceId}")->fetch_column();
    $expect(($strictDirectAttempt['status'] ?? '') === 'error' && $strictPaymentCount === 0,
        'The authoritative payment service itself blocks direct bank posting while reconciliation is required.');
    $strictForm = $makeForm($conn, $institutionId, $sessionId, $prefix, 'STRICT');
    $strictResult = $formService->collectByRef($strictForm['voucher_no'], $email, 'bank_transfer', 'Must await bank', $today, $userId, $prefix . '_FORM_STRICT');
    $strictState = $conn->query('SELECT status FROM admission_form_vouchers WHERE id=' . (int)$strictForm['id'])->fetch_column();
    $claim = $conn->query('SELECT id,status FROM admission_form_bank_claims WHERE institution_id=' . $institutionId . ' AND voucher_id=' . (int)$strictForm['id'])->fetch_assoc() ?: [];
    $expect(($strict['status'] ?? '') === 'success' && ($strictResult['claim_status'] ?? '') === 'pending' && $strictState === 'unpaid' && ($claim['status'] ?? '') === 'pending',
        'Reconciliation Required still keeps an admission bank voucher unpaid and creates a pending claim.');

    $policyService->saveManualBankVerificationMode('direct', $email);
    $converted = $formService->confirmPendingBankClaimDirectly((int)($claim['id'] ?? 0), $userId, $email);
    $convertedState = $conn->query('SELECT status,workflow_status FROM admission_form_vouchers WHERE id=' . (int)$strictForm['id'])->fetch_assoc() ?: [];
    $convertedClaim = $conn->query('SELECT status,resolution_reason FROM admission_form_bank_claims WHERE id=' . (int)($claim['id'] ?? 0))->fetch_assoc() ?: [];
    $expect(($converted['status'] ?? '') === 'success' && ($convertedState['status'] ?? '') === 'paid'
        && ($convertedState['workflow_status'] ?? '') === 'form_paid' && ($convertedClaim['status'] ?? '') === 'verified'
        && str_contains((string)($convertedClaim['resolution_reason'] ?? ''), 'Direct staff confirmation'),
        'After switching to direct mode, authorized staff can safely close an existing pending admission claim and pay its voucher atomically.');

    $controller = file_get_contents(__DIR__ . '/../student_management/fees.php') ?: '';
    $admission = file_get_contents(__DIR__ . '/../student_management/admission_collect_fees.php') ?: '';
    $settings = file_get_contents(__DIR__ . '/../student_management/views/finance_settings/partials/tab_voucher_bank.php') ?: '';
    $invoicePage = file_get_contents(__DIR__ . '/../student_management/fee_invoices.php') ?: '';
    $invoiceModal = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_modals.php') ?: '';
    $invoiceJs = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_invoices.js') ?: '';
    $expect(str_contains($controller, 'requiresManualBankReconciliation()')
        && str_contains($admission, '$bankReconciliationRequired')
        && str_contains($settings, 'manual_bank_verification_mode')
        && str_contains($invoicePage, 'BANK_RECONCILIATION_REQUIRED')
        && str_contains($invoiceModal, 'Direct Staff Confirmation is active')
        && str_contains($invoiceJs, 'window.BANK_RECONCILIATION_REQUIRED'),
        'Invoice, admission, and Finance Settings surfaces are wired to the same tenant policy.');
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM admission_form_bank_claims WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM audit_events WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id={$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id={$institutionId}");
    }
}

if ($failures) exit(1);
echo 'Manual bank verification mode checks passed.' . PHP_EOL;
