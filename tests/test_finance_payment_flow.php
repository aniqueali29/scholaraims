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
$studentId = 0;
$invoiceId = 0;
$exitCode = 0;

try {
    $institutionName = 'E2E_TEST Finance ' . $suffix;
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institution->bind_param('ss', $institutionName, $email);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();

    $rollNo = 'E2E-FIN-' . $suffix;
    $studentName = 'E2E_TEST Finance Student ' . $suffix;
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name) VALUES (?, ?, ?, ?, 'Other', 'E2E Test')");
    $student->bind_param('iiss', $institutionId, $sessionId, $rollNo, $studentName);
    $student->execute();
    $studentId = (int)$conn->insert_id;
    $student->close();

    $service = new FeeService($conn, $institutionId, $sessionId);
    $invoice = $service->createInvoice($studentId, 'E2E_TEST Tuition ' . $suffix, 100.00, '2026-12-31', null, 0, 'E2E_TEST_automation@example.invalid', ['institution_name' => $institutionName], null);
    finance_assert(($invoice['status'] ?? '') === 'success', 'Invoice creation failed: ' . ($invoice['message'] ?? 'Unknown error'));
    $invoiceId = (int)($invoice['invoice_id'] ?? 0);
    finance_assert($invoiceId > 0, 'Invoice creation did not return an ID.');

    $firstPayment = $service->recordPayment($invoiceId, 40.00, 'cash', 0, 'E2E_TEST_automation@example.invalid', ['institution_name' => $institutionName]);
    finance_assert(($firstPayment['status'] ?? '') === 'success', 'Partial payment failed.');
    $secondPayment = $service->recordPayment($invoiceId, 60.00, 'bank_transfer', 0, 'E2E_TEST_automation@example.invalid', ['institution_name' => $institutionName]);
    finance_assert(($secondPayment['status'] ?? '') === 'success', 'Final payment failed.');

    $state = $conn->prepare('SELECT paid_amount, status FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $state->bind_param('ii', $invoiceId, $institutionId);
    $state->execute();
    $paidState = $state->get_result()->fetch_assoc();
    $state->close();
    finance_assert((float)$paidState['paid_amount'] === 100.0 && $paidState['status'] === 'paid', 'Invoice did not become fully paid.');

    $overpayment = $service->recordPayment($invoiceId, 1.00, 'cash', 0, 'E2E_TEST_automation@example.invalid', ['institution_name' => $institutionName]);
    finance_assert(($overpayment['status'] ?? '') === 'error', 'Overpayment was accepted.');

    $payments = $conn->prepare("SELECT id FROM fee_payments WHERE invoice_id = ? AND institution_id = ? AND status = 'captured' ORDER BY id ASC");
    $payments->bind_param('ii', $invoiceId, $institutionId);
    $payments->execute();
    $paymentRows = $payments->get_result()->fetch_all(MYSQLI_ASSOC);
    $payments->close();
    finance_assert(count($paymentRows) === 2, 'Expected two captured payments.');

    $voidSecond = $service->voidPayment((int)$paymentRows[1]['id'], 'E2E_TEST_automation@example.invalid');
    finance_assert(($voidSecond['status'] ?? '') === 'success', 'Voiding the final payment failed.');
    $voidFirst = $service->voidPayment((int)$paymentRows[0]['id'], 'E2E_TEST_automation@example.invalid');
    finance_assert(($voidFirst['status'] ?? '') === 'success', 'Voiding the first payment failed.');

    $finalState = $conn->prepare('SELECT paid_amount, status FROM fee_invoices WHERE id = ? AND institution_id = ?');
    $finalState->bind_param('ii', $invoiceId, $institutionId);
    $finalState->execute();
    $unpaidState = $finalState->get_result()->fetch_assoc();
    $finalState->close();
    finance_assert((float)$unpaidState['paid_amount'] === 0.0 && $unpaidState['status'] === 'unpaid', 'Voiding payments did not restore the invoice balance.');

    echo "Finance payment flow check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $deleteAudit = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
        $deleteAudit->bind_param('i', $institutionId);
        $deleteAudit->execute();
        $deleteAudit->close();

        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
}

exit($exitCode);
