<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function finance_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$email = 'E2E_TEST_finance_' . strtolower($suffix) . '@example.invalid';
$institutionId = 0;
$sessionId = 0;
$operatorSessionId = 0;
$studentId = 0;
$invoiceId = 0;
$failureInvoiceId = 0;
$failureTrigger = 'e2e_fail_payment_' . strtolower($suffix);
$actorUserId = 0;
$actorEmail = 'E2E_TEST_automation@example.invalid';
$exitCode = 0;

try {
    $institutionName = 'E2E_TEST Finance ' . $suffix;
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institution->bind_param('ss', $institutionName, $email);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $actorUsername = 'e2e_finance_' . strtolower($suffix);
    $actor = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, 'E2E_TEST Finance Admin', ?, ?, 'hash', 'admin', 1, 'active')");
    $actor->bind_param('iss', $institutionId, $actorEmail, $actorUsername);
    finance_assert($actor->execute(), 'Could not create the finance audit actor.');
    $actorUserId = (int)$conn->insert_id;
    $actor->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();
    finance_assert($conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES ({$institutionId}, '1st Year', 1, 1, 1)"), 'Could not create the active academic class fixture.');

    $operatorSessionName = 'E2E-OP-' . $suffix;
    $operatorSession = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $operatorSession->bind_param('iss', $institutionId, $operatorSessionName, $operatorSessionName);
    $operatorSession->execute();
    $operatorSessionId = (int)$conn->insert_id;
    $operatorSession->close();

    $rollNo = 'E2E-FIN-' . $suffix;
    $studentName = 'E2E_TEST Finance Student ' . $suffix;
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender) VALUES (?, ?, ?, ?, 'Other')");
    $student->bind_param('iiss', $institutionId, $sessionId, $rollNo, $studentName);
    finance_assert($student->execute(), 'Could not create test student: ' . $student->error);
    $studentId = (int)$conn->insert_id;
    $student->close();
    $admission = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, class_name, status, admission_date) VALUES (?, ?, ?, ?, '1st Year', 'active', CURDATE())");
    $admission->bind_param('iiis', $institutionId, $studentId, $sessionId, $rollNo);
    finance_assert($admission->execute(), 'Could not create the student admission fixture: ' . $admission->error);
    $admission->close();

    // The operator intentionally has a different active session. Invoice and payment
    // ownership must still come from the target student's/invoice's immutable session.
    $service = new FeeService($conn, $institutionId, $operatorSessionId);
    $invoice = $service->createInvoice($studentId, 'E2E_TEST Tuition ' . $suffix, 100.00, '2026-12-31', null, $actorUserId, $actorEmail, ['institution_name' => $institutionName], null);
    finance_assert(($invoice['status'] ?? '') === 'success', 'Invoice creation failed: ' . ($invoice['message'] ?? 'Unknown error'));
    $invoiceId = (int)($invoice['invoice_id'] ?? 0);
    finance_assert($invoiceId > 0, 'Invoice creation did not return an ID.');

    $firstPayment = $service->recordPayment($invoiceId, 40.00, 'cash', $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($firstPayment['status'] ?? '') === 'success', 'Partial payment failed.');
    $secondPayment = $service->recordPayment($invoiceId, 60.00, 'bank_transfer', $actorUserId, $actorEmail, ['institution_name' => $institutionName], null, null, false, 'DEV_TEST_FLOW_' . $suffix);
    finance_assert(($secondPayment['status'] ?? '') === 'success', 'Final payment failed.');

    $state = $conn->prepare('SELECT session_id, paid_amount, status FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $state->bind_param('ii', $invoiceId, $institutionId);
    $state->execute();
    $paidState = $state->get_result()->fetch_assoc();
    $state->close();
    finance_assert((int)$paidState['session_id'] === $sessionId, 'Invoice was posted to the operator session instead of the student session.');
    finance_assert((float)$paidState['paid_amount'] === 100.0 && $paidState['status'] === 'paid', 'Invoice did not become fully paid.');

    $overpayment = $service->recordPayment($invoiceId, 1.00, 'cash', $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($overpayment['status'] ?? '') === 'error', 'Overpayment was accepted.');

    $payments = $conn->prepare("SELECT id, session_id FROM fee_payments WHERE invoice_id = ? AND institution_id = ? AND status = 'captured' ORDER BY id ASC");
    $payments->bind_param('ii', $invoiceId, $institutionId);
    $payments->execute();
    $paymentRows = $payments->get_result()->fetch_all(MYSQLI_ASSOC);
    $payments->close();
    finance_assert(count($paymentRows) === 2, 'Expected two captured payments.');
    finance_assert(
        (int)$paymentRows[0]['session_id'] === $sessionId && (int)$paymentRows[1]['session_id'] === $sessionId,
        'Payments were posted to the operator session instead of the invoice session.'
    );

    $voidSecond = $service->voidPayment((int)$paymentRows[1]['id'], $actorEmail, $actorUserId);
    finance_assert(($voidSecond['status'] ?? '') === 'success', 'Voiding the final payment failed.');
    $voidFirst = $service->voidPayment((int)$paymentRows[0]['id'], $actorEmail, $actorUserId);
    finance_assert(($voidFirst['status'] ?? '') === 'success', 'Voiding the first payment failed.');

    $finalState = $conn->prepare('SELECT paid_amount, status FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $finalState->bind_param('ii', $invoiceId, $institutionId);
    $finalState->execute();
    $unpaidState = $finalState->get_result()->fetch_assoc();
    $finalState->close();
    finance_assert((float)$unpaidState['paid_amount'] === 0.0 && $unpaidState['status'] === 'unpaid', 'Voiding payments did not restore the invoice balance.');

    // Force the required payment-row insert to fail after the invoice update. The
    // whole transaction must roll back instead of leaving a phantom paid balance.
    $failureInvoice = $service->createInvoice($studentId, 'E2E_TEST Forced Failure ' . $suffix, 75.00, '2026-12-31', null, $actorUserId, $actorEmail, ['institution_name' => $institutionName], null);
    finance_assert(($failureInvoice['status'] ?? '') === 'success', 'Could not create forced-failure invoice.');
    $failureInvoiceId = (int)$failureInvoice['invoice_id'];
    $conn->query("CREATE TRIGGER `{$failureTrigger}` BEFORE INSERT ON fee_payments FOR EACH ROW BEGIN IF NEW.invoice_id = {$failureInvoiceId} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'E2E_TEST forced payment write failure'; END IF; END");
    $forcedFailure = $service->recordPayment($failureInvoiceId, 25.00, 'cash', $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($forcedFailure['status'] ?? '') === 'error', 'A required payment-row failure was reported as success.');
    $conn->query("DROP TRIGGER IF EXISTS `{$failureTrigger}`");
    $failedState = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$failureInvoiceId} AND institution_id = {$institutionId}")->fetch_assoc();
    finance_assert((float)$failedState['paid_amount'] === 0.0 && $failedState['status'] === 'unpaid', 'Failed payment write did not roll back the invoice balance.');
    $failedPaymentCount = (int)$conn->query("SELECT COUNT(*) AS c FROM fee_payments WHERE invoice_id = {$failureInvoiceId} AND institution_id = {$institutionId}")->fetch_assoc()['c'];
    finance_assert($failedPaymentCount === 0, 'Failed payment write left a payment row behind.');

    $cancelInvoice = $conn->prepare("UPDATE fee_invoices SET status = 'cancelled' WHERE id = ? AND institution_id = ?");
    $cancelInvoice->bind_param('ii', $invoiceId, $institutionId);
    $cancelInvoice->execute();
    $cancelInvoice->close();
    $terminalPayment = $service->recordPayment($invoiceId, 1.00, 'cash', $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($terminalPayment['status'] ?? '') === 'error', 'Payment was accepted against a cancelled invoice.');
    $terminalBulkPayment = $service->bulkMarkPaid([$invoiceId], $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($terminalBulkPayment['status'] ?? '') === 'error', 'Bulk payment was accepted against a cancelled invoice.');
    $terminalDiscount = $service->applyDiscount($invoiceId, 1.00, 'E2E_TEST terminal guard', $actorEmail);
    finance_assert(($terminalDiscount['status'] ?? '') === 'error', 'Discount was accepted against a cancelled invoice.');
    $terminalSplit = $service->splitInvoice($invoiceId, 2, ['2026-12-30', '2026-12-31'], $actorEmail);
    finance_assert(($terminalSplit['status'] ?? '') === 'error', 'Split was accepted against a cancelled invoice.');
    $terminalDelete = $service->deleteInvoice($invoiceId, $actorUserId, $actorEmail);
    finance_assert(($terminalDelete['status'] ?? '') === 'error', 'Deletion was accepted against a cancelled invoice.');
    $exemptInvoice = $conn->prepare("UPDATE fee_invoices SET status = 'exempted' WHERE id = ? AND institution_id = ?");
    $exemptInvoice->bind_param('ii', $invoiceId, $institutionId);
    $exemptInvoice->execute();
    $exemptInvoice->close();
    $exemptPayment = $service->recordPayment($invoiceId, 1.00, 'cash', $actorUserId, $actorEmail, ['institution_name' => $institutionName]);
    finance_assert(($exemptPayment['status'] ?? '') === 'error', 'Payment was accepted against an exempted invoice.');
    $exemptDiscount = $service->applyDiscount($invoiceId, 1.00, 'E2E_TEST terminal guard', $actorEmail);
    finance_assert(($exemptDiscount['status'] ?? '') === 'error', 'Discount was accepted against an exempted invoice.');

    echo "Finance payment flow check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    $conn->query("DROP TRIGGER IF EXISTS `{$failureTrigger}`");
    if ($institutionId > 0) {
        $deleteAudit = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
        $deleteAudit->bind_param('i', $institutionId);
        $deleteAudit->execute();
        $deleteAudit->close();

        if ($actorUserId > 0) {
            $deleteActor = $conn->prepare('DELETE FROM users WHERE institution_id = ? AND id = ?');
            $deleteActor->bind_param('ii', $institutionId, $actorUserId);
            $deleteActor->execute();
            $deleteActor->close();
        }

        if ($studentId > 0) {
            $deleteAdmission = $conn->prepare('DELETE FROM student_admissions WHERE institution_id = ? AND student_id = ?');
            $deleteAdmission->bind_param('ii', $institutionId, $studentId);
            $deleteAdmission->execute();
            $deleteAdmission->close();

            $deleteStudent = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND id = ?');
            $deleteStudent->bind_param('ii', $institutionId, $studentId);
            $deleteStudent->execute();
            $deleteStudent->close();
        }

        if ($sessionId > 0) {
            $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
            $deleteSession = $conn->prepare('DELETE FROM academic_sessions WHERE institution_id = ? AND id = ?');
            $deleteSession->bind_param('ii', $institutionId, $sessionId);
            $deleteSession->execute();
            $deleteSession->close();
        }

        if ($operatorSessionId > 0) {
            $deleteOperatorSession = $conn->prepare('DELETE FROM academic_sessions WHERE institution_id = ? AND id = ?');
            $deleteOperatorSession->bind_param('ii', $institutionId, $operatorSessionId);
            $deleteOperatorSession->execute();
            $deleteOperatorSession->close();
        }

        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
}

exit($exitCode);
