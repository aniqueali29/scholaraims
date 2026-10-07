<?php
/**
 * FeePaymentService - Student Fee Payment & Ledger Management Service
 * ScholarAIMS ERP Finance Module
 *
 * Handles:
 * - Payment recording, transaction management, and balance reconciliation
 * - Centralized payment method validation
 * - Row-level locking and concurrency protection (FOR UPDATE)
 * - Item-level waterfall allocation across fee_invoice_items
 * - Automated Daybook double-entry accounting hooks (CRV/BRV vouchers)
 * - Automated payment confirmation email dispatch
 * - Payment voiding with reverse waterfall restoration and voucher voiding
 * - Comprehensive student financial ledger generation
 * - Multi-tenant isolation and fail-closed security scoping
 */

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AdmissionTransferService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/ProgramCapacityService.php';
require_once __DIR__ . '/PaymentMethodService.php';

class FeePaymentService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    /**
     * Record Invoice Payment
     */
    public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null): array {
        $method = PaymentMethodService::normalize($method);
        if (!PaymentMethodService::isAllowed($method)) return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        if ($invoiceId <= 0) return ['status' => 'error', 'message' => 'Invalid invoice ID'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Payment amount must be valid (0 - 10M)'];

        $this->conn->begin_transaction();
        try {
            $inv_stmt = $this->conn->prepare("SELECT i.total_amount, i.paid_amount, i.title, i.student_id, i.token, s.name as student_name, COALESCE(u.email, s.email) as student_email
                                        FROM fee_invoices i
                                        JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id
                                        LEFT JOIN users u ON u.id = (
                                            SELECT u2.id FROM users u2
                                            WHERE u2.institution_id = i.institution_id
                                              AND u2.role = 'student'
                                              AND u2.username IN (s.username, s.roll_no)
                                            ORDER BY (u2.username = s.username) DESC, u2.id DESC
                                            LIMIT 1
                                        )
                                        WHERE i.id = ? AND i.institution_id = ? FOR UPDATE");
            $inv_stmt->bind_param("ii", $invoiceId, $this->institutionId);
            $inv_stmt->execute();
            $inv_result = $inv_stmt->get_result();

            if ($inv_result->num_rows === 0) {
                $inv_stmt->close();
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied'];
            }

            $invoice = $inv_result->fetch_assoc();
            $inv_stmt->close();

            $provisionalStmt = $this->conn->prepare("
                SELECT id, academic_session_id, technology_id, status,
                       CASE
                           WHEN seat_reserved_until IS NOT NULL
                            AND seat_reserved_until <= CURRENT_TIMESTAMP THEN 1
                           ELSE 0
                       END AS seat_is_expired
                FROM student_admissions
                WHERE institution_id = ? AND student_id = ? AND provisional_reference IS NOT NULL
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            if (!$provisionalStmt) {
                throw new RuntimeException('Unable to verify the provisional seat reservation.');
            }
            $studentId = (int)$invoice['student_id'];
            $provisionalStmt->bind_param('ii', $this->institutionId, $studentId);
            $provisionalStmt->execute();
            $provisionalAdmission = $provisionalStmt->get_result()->fetch_assoc();
            $provisionalStmt->close();

            if (($provisionalAdmission['status'] ?? '') === 'expired') {
                throw new DomainException('This provisional seat has expired. Reinstate or move the candidate before collecting payment.');
            }
            if (($provisionalAdmission['status'] ?? '') === 'pending_payment' && !empty($provisionalAdmission['seat_is_expired'])) {
                $capacity = new ProgramCapacityService($this->conn, $this->institutionId, (int)$provisionalAdmission['academic_session_id']);
                $capacity->assertAndLockSeat(
                    (int)$provisionalAdmission['technology_id'],
                    (int)$provisionalAdmission['academic_session_id'],
                    null,
                    false,
                    null,
                    $userEmail,
                    $studentId
                );

                $settings = $this->conn->prepare("SELECT provisional_seat_hold_hours FROM global_attendance_settings WHERE institution_id = ? LIMIT 1");
                $holdHours = 72;
                if ($settings) {
                    $settings->bind_param('i', $this->institutionId);
                    $settings->execute();
                    $holdHours = max(1, min(720, (int)($settings->get_result()->fetch_assoc()['provisional_seat_hold_hours'] ?? 72)));
                    $settings->close();
                }
                $renew = $this->conn->prepare("UPDATE student_admissions SET seat_reserved_at = CURRENT_TIMESTAMP, seat_reserved_until = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL {$holdHours} HOUR), updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'pending_payment'");
                $admissionId = (int)$provisionalAdmission['id'];
                $renew->bind_param('iii', $userId, $admissionId, $this->institutionId);
                $renew->execute();
                if ($renew->affected_rows !== 1) {
                    $renew->close();
                    throw new RuntimeException('Unable to renew the provisional seat before payment.');
                }
                $renew->close();
                logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROVISIONAL_SEAT_RENEWED_FOR_PAYMENT', "Renewed expired provisional reservation for student ID {$studentId} for {$holdHours} hours");
            }

            $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
            if ($amount > $outstanding) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Payment amount exceeds outstanding balance'];
            }

            $new_paid = (float)$invoice['paid_amount'] + $amount;
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');

            $upd_stmt = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_stmt->bind_param("dsii", $new_paid, $new_status, $invoiceId, $this->institutionId);
            $upd_stmt->execute();
            $upd_stmt->close();

            // Waterfall-allocate payment across fee_invoice_items (sort_order ASC, id ASC).
            // Skipped gracefully when the invoice has no item rows (manual/legacy invoices).
            $itm_sel = $this->conn->prepare(
                "SELECT id, amount, discount_amount, paid_amount
                 FROM fee_invoice_items
                 WHERE invoice_id = ? AND institution_id = ?
                 ORDER BY sort_order ASC, id ASC
                 FOR UPDATE"
            );
            $itm_sel->bind_param("ii", $invoiceId, $this->institutionId);
            $itm_sel->execute();
            $inv_items = $itm_sel->get_result()->fetch_all(MYSQLI_ASSOC);
            $itm_sel->close();
            if (!empty($inv_items)) {
                $itm_remaining = $amount;
                $itm_upd = $this->conn->prepare(
                    "UPDATE fee_invoice_items SET paid_amount = ? WHERE id = ? AND institution_id = ?"
                );
                foreach ($inv_items as $itm) {
                    if ($itm_remaining <= 0) break;
                    $item_balance = round(
                        (float)$itm['amount'] - (float)$itm['discount_amount'] - (float)$itm['paid_amount'],
                        2
                    );
                    if ($item_balance <= 0) continue;
                    $apply = min($itm_remaining, $item_balance);
                    $new_itm_paid = round((float)$itm['paid_amount'] + $apply, 2);
                    $itm_upd->bind_param("dii", $new_itm_paid, $itm['id'], $this->institutionId);
                    $itm_upd->execute();
                    $itm_remaining = round($itm_remaining - $apply, 2);
                }
                $itm_upd->close();
            }

            $actualPaymentDate = (!empty($paymentDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) ? $paymentDate : date('Y-m-d');
            $pay_stmt = $this->conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, recorded_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'captured')");
            $pay_stmt->bind_param("iiiidssi", $this->institutionId, $this->activeSessionId, $invoiceId, $invoice['student_id'], $amount, $method, $actualPaymentDate, $userId);
            $pay_stmt->execute();
            $paymentId = (int)$this->conn->insert_id;
            $pay_stmt->close();

            if ($new_status === 'paid') {
                $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId);
                $paymentGate->reconcile((int)$invoice['student_id'], $userId, $userEmail);

                $transferService = new AdmissionTransferService($this->conn, $this->institutionId, $this->activeSessionId);
                $transferResult = $transferService->completePaidTransferForInvoice($invoiceId, $userId, $userEmail);
                if (($transferResult['status'] ?? 'noop') === 'success') {
                    logAdminAction($this->conn, $this->institutionId, $userEmail, "TRANSFER_PAYMENT_COMPLETE", "Applied pending transfer after full payment of invoice #$invoiceId.");
                }
            }

            $methodLabel = PaymentMethodService::label($method);
            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PAYMENT_RECORD", "Recorded payment of $amount for invoice #$invoiceId via {$methodLabel} (Student: " . $invoice['student_name'] . ")");

            $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No student email address.'];
            if (!empty($invoice['student_email'])) {
                $invoiceUrl = !empty($invoice['token'])
                    ? EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$invoice['token']))
                    : null;
                $emailDelivery = EmailService::sendPaymentConfirmation(
                    $this->institutionId,
                    $invoice['student_email'],
                    $invoice['student_name'],
                    $invoice['title'],
                    $amount,
                    $new_status,
                    $invoiceId,
                    $institution['institution_name'] ?? 'Your Institution',
                    $invoiceUrl,
                    [
                        'business_type' => 'payment_confirmation',
                        'business_id' => (string)$invoiceId,
                        'transactional_outbox' => true,
                    ]
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Payment confirmation could not be staged for delivery.');
                }
            }
            $this->conn->commit();
            $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);

            // Automated Daybook accounting hook (fails gracefully if Chart of Accounts is not configured)
            $accountingResult = null;
            try {
                require_once __DIR__ . '/DaybookService.php';
                $daybookService = new DaybookService($this->conn, $this->institutionId);
                $accountingResult = $daybookService->postFeeCollectionVoucher($paymentId, $userId);
            } catch (Throwable $e) {
                error_log("Fee payment accounting hook exception: " . $e->getMessage());
                $accountingResult = ['success' => false, 'message' => 'Accounting voucher posting failed.'];
            }

            $voucherNotice = '';
            if (!empty($accountingResult['voucher_no'])) {
                $voucherNotice = " (Voucher: {$accountingResult['voucher_no']})";
            } elseif (!empty($accountingResult['setup_missing'])) {
                $voucherNotice = " (Note: Accounting voucher not posted - {$accountingResult['message']})";
            }

            $deliveryLabels = [
                'provider_accepted' => ' Receipt email accepted by the email provider.',
                'delivered' => ' Receipt email delivered.',
                'queued' => ' Receipt email queued.',
                'simulated' => ' Receipt email simulated; no message was delivered.',
                'skipped' => ' Receipt email skipped because email delivery is disabled.',
                'failed' => ' Receipt email could not be delivered.',
            ];
            $deliveryNotice = $deliveryLabels[$emailDelivery['status'] ?? 'failed'] ?? $deliveryLabels['failed'];

            return [
                'status'     => 'success',
                'message'    => 'Payment recorded successfully' . $voucherNotice . $deliveryNotice,
                'payment_id' => $paymentId,
                'accounting' => $accountingResult,
                'email_delivery' => $emailDelivery,
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Fee payment recording failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to record the payment. Please try again or contact an administrator.'];
        }
    }

    /**
     * Void Payment
     */
    public function voidPayment(int $paymentId, string $userEmail, int $actorUserId = 0): array {
        $this->conn->begin_transaction();
        try {
            $p_stmt = $this->conn->prepare("SELECT amount, invoice_id, institution_id, status, recorded_by FROM fee_payments WHERE id = ? AND institution_id = ? FOR UPDATE");
            $p_stmt->bind_param("ii", $paymentId, $this->institutionId);
            $p_stmt->execute();
            $payment_res = $p_stmt->get_result();
            $payment = $payment_res->fetch_assoc();
            $p_stmt->close();

            if (!$payment) throw new DomainException("Payment not found or access denied.");
            if ($payment['status'] === 'voided') throw new DomainException("This payment is already voided.");

            $amount = (float)$payment['amount'];
            $invoice_id = $payment['invoice_id'];

            $transferStmt = $this->conn->prepare("
                SELECT id
                FROM student_transfer_requests
                WHERE invoice_id = ? AND institution_id = ? AND transfer_type IN ('shift', 'technology') AND status = 'completed'
                LIMIT 1
            ");
            if ($transferStmt) {
                $transferStmt->bind_param("ii", $invoice_id, $this->institutionId);
                $transferStmt->execute();
                $completedTransfer = $transferStmt->get_result()->fetch_assoc();
                $transferStmt->close();
                if ($completedTransfer) {
                    throw new DomainException("Cannot void this payment because its transfer has already been applied. Reverse the transfer through lifecycle controls first.");
                }
            }

            $i_stmt = $this->conn->prepare("SELECT total_amount, paid_amount, student_id FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $i_stmt->bind_param("ii", $invoice_id, $this->institutionId);
            $i_stmt->execute();
            $invoice = $i_stmt->get_result()->fetch_assoc();
            $i_stmt->close();

            if (!$invoice) throw new DomainException("Associated invoice not found.");

            $new_paid = max(0, (float)$invoice['paid_amount'] - $amount);
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : 'unpaid');

            $upd_i = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_i->bind_param("dsii", $new_paid, $new_status, $invoice_id, $this->institutionId);
            $upd_i->execute();
            $upd_i->close();

            // Reverse waterfall: reduce item paid_amounts in reverse sort_order/id order.
            // Mirrors the forward allocation; skipped when invoice has no item rows.
            $r_sel = $this->conn->prepare(
                "SELECT id, paid_amount
                 FROM fee_invoice_items
                 WHERE invoice_id = ? AND institution_id = ?
                 ORDER BY sort_order DESC, id DESC
                 FOR UPDATE"
            );
            $r_sel->bind_param("ii", $invoice_id, $this->institutionId);
            $r_sel->execute();
            $r_items = $r_sel->get_result()->fetch_all(MYSQLI_ASSOC);
            $r_sel->close();
            if (!empty($r_items)) {
                $r_remaining = $amount;
                $r_upd = $this->conn->prepare(
                    "UPDATE fee_invoice_items SET paid_amount = ? WHERE id = ? AND institution_id = ?"
                );
                foreach ($r_items as $itm) {
                    if ($r_remaining <= 0) break;
                    $reduce = min($r_remaining, (float)$itm['paid_amount']);
                    if ($reduce <= 0) continue;
                    $new_itm_paid = round((float)$itm['paid_amount'] - $reduce, 2);
                    $r_upd->bind_param("dii", $new_itm_paid, $itm['id'], $this->institutionId);
                    $r_upd->execute();
                    $r_remaining = round($r_remaining - $reduce, 2);
                }
                $r_upd->close();
            }

            $upd_p = $this->conn->prepare("UPDATE fee_payments SET status = 'voided' WHERE id = ? AND institution_id = ? AND status = 'captured'");
            $upd_p->bind_param("ii", $paymentId, $this->institutionId);
            $upd_p->execute();
            $upd_p->close();

            $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId);
            $gateResult = $paymentGate->reconcile((int)$invoice['student_id'], (int)($payment['recorded_by'] ?? 0), $userEmail);
            if (($gateResult['status'] ?? '') === 'active_ineligible') {
                throw new DomainException('Cannot void this payment because it is required by an active admission. Reverse the admission first.');
            }

            $get_meta = $this->conn->prepare("SELECT s.name FROM fee_invoices i JOIN students s ON i.student_id = s.id AND s.institution_id = i.institution_id WHERE i.id = ? AND i.institution_id = ?");
            $get_meta->bind_param("ii", $invoice_id, $this->institutionId);
            $get_meta->execute();
            $inv_meta = $get_meta->get_result()->fetch_assoc();
            $get_meta->close();
            $s_name = $inv_meta['name'] ?? 'Unknown Student';

            logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PAYMENT_VOID", "Voided payment ID $paymentId of amount $amount for invoice #$invoice_id (Student: $s_name)");

            // Automated Daybook hook: reverse/void associated accounting voucher if one was posted
            $daybookNotice = '';
            require_once __DIR__ . '/DaybookService.php';
            $actorId = $actorUserId;
            if ($actorId <= 0 && $userEmail !== '') {
                $uStmt = $this->conn->prepare("SELECT id FROM users WHERE institution_id = ? AND email = ? LIMIT 1");
                if ($uStmt) {
                    $uStmt->bind_param("is", $this->institutionId, $userEmail);
                    $uStmt->execute();
                    $uRow = $uStmt->get_result()->fetch_assoc();
                    $uStmt->close();
                    if ($uRow) {
                        $actorId = (int)$uRow['id'];
                    }
                }
            }
            $daybookService = new DaybookService($this->conn, $this->institutionId, $actorId);
            $daybookRes = $daybookService->voidFeePaymentVoucher($paymentId, "Voided by {$userEmail}", false, $actorId);
            if (isset($daybookRes['success']) && !$daybookRes['success']) {
                throw new Exception($daybookRes['message'] ?? 'Failed to void accounting voucher.');
            }
            if (!empty($daybookRes['voucher_no']) && ($daybookRes['action'] ?? '') === 'voided') {
                $daybookNotice = " (Voucher {$daybookRes['voucher_no']} voided)";
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Payment voided and balance adjusted successfully.' . $daybookNotice];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Fee payment void failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to void the payment. Please try again or contact an administrator.'];
        }
    }

    /**
     * Get Student Financial Ledger
     */
    public function getStudentLedger(int $studentId): array {
        $s_stmt = $this->conn->prepare("SELECT name, class_name, roll_no, section FROM students WHERE id = ? AND institution_id = ?");
        $s_stmt->bind_param("ii", $studentId, $this->institutionId);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student not found'];

        $i_stmt = $this->conn->prepare("SELECT fi.id, fi.title, fi.total_amount, fi.paid_amount, GREATEST(COALESCE(fi.discount_amount, 0), COALESCE(it_disc.item_discount, 0)) AS discount_amount, fi.discount_reason, fi.due_date, fi.status, fi.created_at FROM fee_invoices fi LEFT JOIN (SELECT invoice_id, SUM(discount_amount) as item_discount FROM fee_invoice_items WHERE institution_id = ? GROUP BY invoice_id) it_disc ON it_disc.invoice_id = fi.id WHERE fi.student_id = ? AND fi.institution_id = ? ORDER BY fi.created_at DESC, fi.id DESC");



        $i_stmt->bind_param("iii", $this->institutionId, $studentId, $this->institutionId);
        $i_stmt->execute();
        $invoices = [];
        $total_billed = 0;
        $total_paid = 0;
        $total_discount = 0;

        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $invoices[] = $row;
            $total_billed += $row['total_amount'];
            $total_paid += $row['paid_amount'];
            $total_discount += ($row['discount_amount'] ?? 0);
        }
        $i_stmt->close();

        $p_stmt = $this->conn->prepare("SELECT p.*, i.title as invoice_title
                                  FROM fee_payments p
                                  JOIN fee_invoices i ON p.invoice_id = i.id AND i.institution_id = p.institution_id
                                  WHERE p.student_id = ? AND p.institution_id = ? AND p.status = 'captured'
                                  ORDER BY p.payment_date DESC");
        $p_stmt->bind_param("ii", $studentId, $this->institutionId);
        $p_stmt->execute();
        $payments = [];
        $res_p = $p_stmt->get_result();
        while ($p = $res_p->fetch_assoc()) $payments[] = $p;
        $p_stmt->close();

        return [
            'status' => 'success',
            'student' => $student,
            'summary' => [
                'total_billed' => $total_billed,
                'total_paid' => $total_paid,
                'total_discount' => $total_discount,
                'balance' => $total_billed - $total_paid
            ],
            'history' => $invoices,
            'payments' => $payments
        ];
    }
}
