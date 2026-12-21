<?php
/**
 * AdmissionRefundService - Domain Service for Managing Student Admission Refunds
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/PaymentMethodService.php';
require_once __DIR__ . '/DaybookService.php';
require_once __DIR__ . '/FinancePeriodService.php';

class AdmissionRefundService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    /**
     * Issue a formal admission refund
     * Preserves original payment transactions in fee_payments (never deletes/voids legacy revenue)
     */
    public function issueRefund(int $admissionId, array $data, int $userId, bool $hasActiveTransaction = false): array {
        $amount = (float)($data['amount'] ?? 0);
        if ($amount <= 0) {
            return ['success' => false, 'error' => 'INVALID_AMOUNT', 'message' => 'Refund amount must be greater than zero.'];
        }

        $refundDate = !empty($data['refund_date']) ? trim($data['refund_date']) : date('Y-m-d');
        $refundMethod = PaymentMethodService::normalize(!empty($data['refund_method']) ? (string)$data['refund_method'] : 'cash');
        $referenceNo = !empty($data['reference_no']) ? trim($data['reference_no']) : null;
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Admission Refund';
        $paymentId = !empty($data['payment_id']) ? (int)$data['payment_id'] : null;
        $invoiceId = !empty($data['invoice_id']) ? (int)$data['invoice_id'] : null;
        $studentCreditId = !empty($data['student_credit_id']) ? (int)$data['student_credit_id'] : null;
        if ($studentCreditId !== null && ($paymentId !== null || $invoiceId !== null)) {
            return ['success'=>false,'error'=>'AMBIGUOUS_REFUND_SOURCE','message'=>'Select either an unapplied student credit or an invoice/payment source, not both.'];
        }

        $legacySource = !empty($data['legacy_source']) ? trim($data['legacy_source']) : null;
        $legacyRecordNo = !empty($data['legacy_record_no']) ? (int)$data['legacy_record_no'] : null;
        $legacyField = !empty($data['legacy_field']) ? trim($data['legacy_field']) : null;
        $legacyOrigAmount = isset($data['legacy_original_amount']) ? (float)$data['legacy_original_amount'] : null;
        $requestKey = trim((string)($data['request_key'] ?? ''));
        if ($requestKey !== '' && !preg_match('/^[A-Za-z0-9._-]{16,96}$/', $requestKey)) {
            return ['success' => false, 'error' => 'INVALID_REQUEST_KEY', 'message' => 'The refund request key is invalid. Refresh the page and try again.'];
        }
        $legacyImportKey = $requestKey !== ''
            ? 'refund-request:' . $requestKey
            : trim((string)($data['legacy_import_key'] ?? ''));

        $timezone = $this->institutionTimezone();
        $parsedRefundDate = DateTimeImmutable::createFromFormat('!Y-m-d', $refundDate, $timezone);
        $today = new DateTimeImmutable('today', $timezone);
        if (!$parsedRefundDate || $parsedRefundDate->format('Y-m-d') !== $refundDate || $parsedRefundDate > $today) {
            return ['success' => false, 'error' => 'INVALID_REFUND_DATE', 'message' => 'Refund date must be a valid non-future calendar date.'];
        }
        try { (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen($refundDate); }
        catch (Throwable $e) { return ['success'=>false,'error'=>'CLOSED_ACCOUNTING_PERIOD','message'=>$e->getMessage()]; }
        if (!PaymentMethodService::isAllowed($refundMethod)) {
            return ['success' => false, 'error' => 'INVALID_REFUND_METHOD', 'message' => 'Select a valid refund method.'];
        }
        if (PaymentMethodService::isBankMethod($refundMethod) && $referenceNo === null) {
            return ['success' => false, 'error' => 'REFUND_REFERENCE_REQUIRED', 'message' => 'A bank, cheque, or voucher refund requires a transaction reference.'];
        }
        if ($referenceNo !== null && mb_strlen($referenceNo) > 100) {
            return ['success' => false, 'error' => 'INVALID_REFERENCE', 'message' => 'Refund reference cannot exceed 100 characters.'];
        }
        if (mb_strlen($reason) > 500) {
            return ['success' => false, 'error' => 'INVALID_REASON', 'message' => 'Refund reason cannot exceed 500 characters.'];
        }

        $daybook = new DaybookService($this->conn, $this->institutionId, $userId);
        if (!$hasActiveTransaction) $daybook->ensureDefaultVoucherTypes();

        if (!$hasActiveTransaction) {
            $this->conn->begin_transaction();
        }
        $fail = function (array $result) use ($hasActiveTransaction): array {
            if (!$hasActiveTransaction) $this->conn->rollback();
            return $result;
        };

        // Verify admission exists
        $admStmt = $this->conn->prepare("SELECT id, student_id, roll_number, status, academic_session_id FROM student_admissions WHERE id = ? AND institution_id = ? FOR UPDATE");
        if (!$admStmt) {
            return $fail(['success' => false, 'error' => 'DB_ERROR', 'message' => 'Database error: ' . $this->conn->error]);
        }
        $admStmt->bind_param("ii", $admissionId, $this->institutionId);
        $admStmt->execute();
        $adm = $admStmt->get_result()->fetch_assoc();
        $admStmt->close();

        if (!$adm) {
            return $fail(['success' => false, 'error' => 'ADMISSION_NOT_FOUND', 'message' => 'Admission record not found.']);
        }

        $studentId = (int)$adm['student_id'];
        $admissionSessionId = (int)$adm['academic_session_id'];
        if ($requestKey !== '') {
            $replayStmt = $this->conn->prepare("SELECT id, admission_id, payment_id, invoice_id, student_credit_id, amount, refund_date, refund_method, reference_no, reason, created_by_user_id FROM student_admission_refunds WHERE institution_id = ? AND legacy_import_key = ? LIMIT 1");
            if (!$replayStmt) return $fail(['success' => false, 'error' => 'DB_ERROR', 'message' => 'Unable to verify the refund request.']);
            $replayStmt->bind_param('is', $this->institutionId, $legacyImportKey);
            $replayStmt->execute();
            $existingRefund = $replayStmt->get_result()->fetch_assoc();
            $replayStmt->close();
            if ($existingRefund) {
                $sameRequest = (int)$existingRefund['admission_id'] === $admissionId
                    && abs((float)$existingRefund['amount'] - $amount) < 0.001
                    && (string)$existingRefund['refund_date'] === $refundDate
                    && (string)$existingRefund['refund_method'] === $refundMethod
                    && (string)($existingRefund['reference_no'] ?? '') === (string)($referenceNo ?? '')
                    && (string)$existingRefund['reason'] === $reason
                    && (int)($existingRefund['payment_id'] ?? 0) === (int)($paymentId ?? 0)
                    && (int)($existingRefund['invoice_id'] ?? 0) === (int)($invoiceId ?? 0)
                    && (int)($existingRefund['student_credit_id'] ?? 0) === (int)($studentCreditId ?? 0)
                    && (int)$existingRefund['created_by_user_id'] === $userId;
                if (!$sameRequest) {
                    return $fail(['success' => false, 'error' => 'REQUEST_KEY_REUSED', 'message' => 'This refund request was already used for different details. Refresh the page and try again.']);
                }
                return $fail([
                    'success' => true,
                    'replayed' => true,
                    'refund_id' => (int)$existingRefund['id'],
                    'admission_id' => $admissionId,
                    'amount' => (float)$existingRefund['amount'],
                    'message' => 'Refund was already recorded successfully.'
                ]);
            }
        }
        $studentCredit = null;
        if ($studentCreditId !== null) {
            $creditStmt = $this->conn->prepare("SELECT c.*,COALESCE(r.receipt_code,sp.external_reference,c.source_reference) receipt_code
                FROM student_fee_credits c
                LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
                LEFT JOIN fee_payment_suspense sp ON c.source_type='bank_suspense' AND sp.id=c.source_id AND sp.institution_id=c.institution_id
                WHERE c.id=? AND c.institution_id=? FOR UPDATE");
            if (!$creditStmt) return $fail(['success'=>false,'error'=>'DB_ERROR','message'=>'Unable to verify the student credit.']);
            $creditStmt->bind_param('ii', $studentCreditId, $this->institutionId);
            $creditStmt->execute();
            $studentCredit = $creditStmt->get_result()->fetch_assoc();
            $creditStmt->close();
            if (!$studentCredit) return $fail(['success'=>false,'error'=>'CREDIT_NOT_FOUND','message'=>'Unapplied student credit was not found.']);
            if ((int)$studentCredit['student_id'] !== $studentId || (int)$studentCredit['session_id'] !== $admissionSessionId) {
                return $fail(['success'=>false,'error'=>'CREDIT_OWNERSHIP_MISMATCH','message'=>'The student credit does not belong to this admission.']);
            }
            if (!in_array((string)$studentCredit['status'], ['open','partial'], true) || $amount > (float)$studentCredit['available_amount'] + 0.009) {
                return $fail(['success'=>false,'error'=>'EXCEEDS_CREDIT_BALANCE','message'=>'Refund amount exceeds the available unapplied student credit.']);
            }
        }

        // Strict multi-tenancy and ownership verification on linked payment and invoice
        if ($paymentId !== null) {
            $pCheck = $this->conn->prepare("SELECT id, student_id, invoice_id, session_id, amount, status FROM fee_payments WHERE id = ? AND institution_id = ? FOR UPDATE");
            $pCheck->bind_param("ii", $paymentId, $this->institutionId);
            $pCheck->execute();
            $pRes = $pCheck->get_result();
            if ($pRes->num_rows === 0) {
                $pCheck->close();
                return $fail(['success' => false, 'error' => 'PAYMENT_NOT_FOUND', 'message' => 'Linked captured payment record not found for this institution.']);
            }
            $pRow = $pRes->fetch_assoc();
            $pCheck->close();

            if ((int)$pRow['student_id'] !== $studentId) {
                return $fail(['success' => false, 'error' => 'PAYMENT_OWNERSHIP_MISMATCH', 'message' => 'Linked payment record belongs to a different student.']);
            }
            if ((string)$pRow['status'] !== 'captured' || (int)$pRow['session_id'] !== $admissionSessionId) {
                return $fail(['success' => false, 'error' => 'PAYMENT_CONTEXT_MISMATCH', 'message' => 'Linked payment is not a captured payment for this admission session.']);
            }
            if ($invoiceId !== null && (int)$pRow['invoice_id'] !== $invoiceId) {
                return $fail(['success' => false, 'error' => 'PAYMENT_INVOICE_MISMATCH', 'message' => 'Linked payment does not belong to the selected invoice.']);
            }

            // Calculate already refunded sum on this payment
            $pRefCheck = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_refunded FROM student_admission_refunds WHERE payment_id = ? AND institution_id = ?");
            $pRefCheck->bind_param("ii", $paymentId, $this->institutionId);
            $pRefCheck->execute();
            $priorPaymentRefunded = (float)$pRefCheck->get_result()->fetch_assoc()['total_refunded'];
            $pRefCheck->close();

            $paymentPaidAmt = (float)$pRow['amount'];
            if (($amount + $priorPaymentRefunded) > ($paymentPaidAmt + 0.0001)) {
                return $fail([
                    'success' => false,
                    'error' => 'EXCEEDS_PAYMENT_BALANCE',
                    'message' => "Refund amount exceeds available payment balance. (Paid: Rs. " . number_format($paymentPaidAmt, 2) . ", Prior Refunds: Rs. " . number_format($priorPaymentRefunded, 2) . ", Requested: Rs. " . number_format($amount, 2) . ")"
                ]);
            }
        }

        if ($invoiceId !== null) {
            $iCheck = $this->conn->prepare("SELECT id, student_id, session_id, total_amount, paid_amount FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $iCheck->bind_param("ii", $invoiceId, $this->institutionId);
            $iCheck->execute();
            $iRes = $iCheck->get_result();
            if ($iRes->num_rows === 0) {
                $iCheck->close();
                return $fail(['success' => false, 'error' => 'INVOICE_NOT_FOUND', 'message' => 'Linked invoice record not found for this institution.']);
            }
            $iRow = $iRes->fetch_assoc();
            $iCheck->close();

            if ((int)$iRow['student_id'] !== $studentId) {
                return $fail(['success' => false, 'error' => 'INVOICE_OWNERSHIP_MISMATCH', 'message' => 'Linked invoice record belongs to a different student.']);
            }
            if ((int)$iRow['session_id'] !== $admissionSessionId) {
                return $fail(['success' => false, 'error' => 'INVOICE_CONTEXT_MISMATCH', 'message' => 'Linked invoice does not belong to this admission session.']);
            }

            // paid_amount is the canonical net balance and is reduced atomically by each refund.
            // Adding historical refunds here would subtract them twice and block valid remainders.
            $invoicePaidAmt = (float)$iRow['paid_amount'];
            if ($amount > ($invoicePaidAmt + 0.0001)) {
                return $fail([
                    'success' => false,
                    'error' => 'EXCEEDS_INVOICE_BALANCE',
                    'message' => "Refund amount exceeds the remaining paid invoice balance. (Available: Rs. " . number_format($invoicePaidAmt, 2) . ", Requested: Rs. " . number_format($amount, 2) . ")"
                ]);
            }
        }

        if ($paymentId === null && $invoiceId === null && $studentCreditId === null) {
            // General student refund cap: check total payments made by student
            $totPaidStmt = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_paid FROM fee_payments WHERE student_id = ? AND institution_id = ? AND session_id = ? AND status = 'captured'");
            $totPaidStmt->bind_param("iii", $studentId, $this->institutionId, $admissionSessionId);
            $totPaidStmt->execute();
            $totPaid = (float)$totPaidStmt->get_result()->fetch_assoc()['total_paid'];
            $totPaidStmt->close();

            $totRefStmt = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_refunded FROM student_admission_refunds WHERE admission_id = ? AND institution_id = ?");
            $totRefStmt->bind_param("ii", $admissionId, $this->institutionId);
            $totRefStmt->execute();
            $totRef = (float)$totRefStmt->get_result()->fetch_assoc()['total_refunded'];
            $totRefStmt->close();

            if (($amount + $totRef) > ($totPaid + 0.0001)) {
                return $fail([
                    'success' => false,
                    'error' => 'EXCEEDS_STUDENT_PAID_BALANCE',
                    'message' => "Refund amount exceeds total captured fees for this student. (Total Paid: Rs. " . number_format($totPaid, 2) . ", Total Refunded: Rs. " . number_format($totRef, 2) . ")"
                ]);
            }
        }

        try {
            $allocations = $studentCreditId !== null ? [] : $this->buildPaymentAllocations($studentId, $admissionSessionId, $amount, $paymentId, $invoiceId);
        } catch (DomainException $e) {
            return $fail(['success' => false, 'error' => 'INSUFFICIENT_REFUNDABLE_BALANCE', 'message' => $e->getMessage()]);
        }

        try {
            if ($legacyImportKey === '') {
                $legacyImportKey = "sar_inst_{$this->institutionId}_adm_{$admissionId}_" . time() . '_' . bin2hex(random_bytes(4));
            }

            $stmt = $this->conn->prepare("
                INSERT INTO `student_admission_refunds` (
                    `institution_id`, `student_id`, `admission_id`,
                    `payment_id`, `invoice_id`, `student_credit_id`, `amount`,
                    `refund_date`, `refund_method`, `reference_no`, `reason`,
                    `legacy_source`, `legacy_record_no`, `legacy_field`, `legacy_original_amount`,
                    `legacy_import_key`, `approved_by_user_id`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception("Prepare failed for refund: " . $this->conn->error);
            }

            $approvedBy = $userId;
            $createdBy = $userId;

            $stmt->bind_param(
                "iiiiiidsssssisdsii",
                $this->institutionId, $studentId, $admissionId,
                $paymentId, $invoiceId, $studentCreditId, $amount,
                $refundDate, $refundMethod, $referenceNo, $reason,
                $legacySource, $legacyRecordNo, $legacyField, $legacyOrigAmount,
                $legacyImportKey, $approvedBy, $createdBy
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to execute refund insert: " . $stmt->error);
            }

            $refundId = $stmt->insert_id;
            $stmt->close();

            if ($studentCredit !== null) {
                $remainingCredit = round((float)$studentCredit['available_amount'] - $amount, 2);
                $creditStatus = $remainingCredit <= 0.009 ? 'refunded' : 'partial';
                $creditUpdate = $this->conn->prepare("UPDATE student_fee_credits SET available_amount=?,status=? WHERE id=? AND institution_id=?");
                if (!$creditUpdate) throw new RuntimeException('Unable to prepare the student-credit refund.');
                $creditUpdate->bind_param('dsii', $remainingCredit, $creditStatus, $studentCreditId, $this->institutionId);
                if (!$creditUpdate->execute() || $creditUpdate->affected_rows !== 1) throw new RuntimeException('Unable to update the refunded student credit.');
                $creditUpdate->close();
            }

            $allocationInsert = $this->conn->prepare("INSERT INTO student_admission_refund_allocations (institution_id,refund_id,payment_id,invoice_id,amount) VALUES (?,?,?,?,?)");
            if (!$allocationInsert) throw new RuntimeException('Unable to prepare refund allocation evidence.');
            $invoiceRefunds = [];
            foreach ($allocations as $allocation) {
                $allocatedPaymentId = (int)$allocation['payment_id'];
                $allocatedInvoiceId = (int)$allocation['invoice_id'];
                $allocatedAmount = (float)$allocation['amount'];
                $allocationInsert->bind_param('iiiid', $this->institutionId, $refundId, $allocatedPaymentId, $allocatedInvoiceId, $allocatedAmount);
                if (!$allocationInsert->execute()) throw new RuntimeException('Unable to preserve refund allocation evidence. ' . $allocationInsert->error);
                $invoiceRefunds[$allocatedInvoiceId] = round(($invoiceRefunds[$allocatedInvoiceId] ?? 0) + $allocatedAmount, 2);
            }
            $allocationInsert->close();
            foreach ($invoiceRefunds as $allocatedInvoiceId => $invoiceRefundAmount) {
                $this->reverseInvoicePaidAmount((int)$allocatedInvoiceId, (float)$invoiceRefundAmount, $today->format('Y-m-d'));
            }

            $isBankRefund = PaymentMethodService::isBankMethod($refundMethod);
            $assetAccount = $isBankRefund
                ? ($daybook->resolveSystemAccount('fee_bank') ?: $daybook->resolveSystemAccount('bank'))
                : ($daybook->resolveSystemAccount('fee_cash') ?: $daybook->resolveSystemAccount('cash'));
            $sourceAccount = $studentCredit !== null ? $daybook->resolveSystemAccount('student_advance') : $daybook->resolveSystemAccount('fee_income');
            if ($studentCredit !== null && !$sourceAccount) $sourceAccount = $this->findAccountByCode('STUDENT-ADV');
            if (!$assetAccount || !$sourceAccount) throw new RuntimeException('Refund accounting accounts are not configured. Configure the source and selected cash/bank account first.');
            $accounting = $daybook->postVoucher(
                $isBankRefund ? 'BPV' : 'CPV',
                $refundDate,
                [
                    ['account_id'=>(int)$sourceAccount['id'],'debit'=>$amount,'credit'=>0.0,'description'=>$studentCredit !== null ? "Student advance refund #{$refundId}" : "Fee refund #{$refundId}"],
                    ['account_id'=>(int)$assetAccount['id'],'debit'=>0.0,'credit'=>$amount,'description'=>"Refund paid to student #{$studentId}"],
                ],
                "Admission fee refund #{$refundId} for {$adm['roll_number']}",
                $userId,
                'admission_refund',
                (int)$refundId,
                false
            );
            if (empty($accounting['success'])) throw new RuntimeException($accounting['message'] ?? 'Unable to post the refund accounting voucher.');

            // Record status history event to document financial lifecycle refund
            $histStmt = $this->conn->prepare("
                INSERT INTO `student_admission_status_history` (
                    `institution_id`, `student_id`, `admission_id`,
                    `action_type`, `status_before`, `status_after`,
                    `effective_date`, `reason`, `remarks`,
                    `changed_by_user_id`
                ) VALUES (?, ?, ?, 'refund_issued', ?, ?, ?, ?, ?, ?)
            ");
            if ($histStmt) {
                $statusCurrent = $adm['status'];
                $refundRemarks = "Refund of Rs. " . number_format($amount, 2) . " via " . $refundMethod . ($referenceNo ? " (Ref: $referenceNo)" : "");
                $histStmt->bind_param(
                    "iiisssssi",
                    $this->institutionId, $studentId, $admissionId,
                    $statusCurrent, $statusCurrent,
                    $refundDate, $reason, $refundRemarks,
                    $userId
                );
                if (!$histStmt->execute()) {
                    throw new Exception("Failed to record refund history: " . $histStmt->error);
                }
                $histStmt->close();
            } else {
                throw new Exception("Failed to prepare refund history: " . $this->conn->error);
            }

            $audit = new AuditEventService($this->conn);
            if (!$audit->record([
                'institution_id' => $this->institutionId,
                'actor_user_id' => $userId,
                'action_code' => 'ADMISSION_REFUND_ISSUED',
                'module' => 'admissions',
                'target_type' => 'admission_refund',
                'target_id' => (string)$refundId,
                'target_label' => (string)$adm['roll_number'],
                'severity' => 'notice',
                'summary' => 'Admission refund issued.',
                'details' => "Refund {$refundId} issued for admission {$admissionId}.",
                'changes' => [
                    'amount' => ['before' => null, 'after' => $amount],
                    'refund_method' => ['before' => null, 'after' => $refundMethod],
                    'refund_date' => ['before' => null, 'after' => $refundDate],
                ],
                'metadata' => [
                    'admission_id' => $admissionId,
                    'student_id' => $studentId,
                    'payment_id' => $paymentId,
                    'invoice_id' => $invoiceId,
                    'student_credit_id' => $studentCreditId,
                    'reference_no' => $referenceNo,
                    'reason' => $reason,
                ],
                'idempotency_key' => "admission-refund:{$refundId}",
            ])) {
                throw new Exception('Failed to record the required refund audit event.');
            }

            if (!$hasActiveTransaction) {
                $this->conn->commit();
            }

            return [
                'success' => true,
                'refund_id' => $refundId,
                'admission_id' => $admissionId,
                'amount' => $amount,
                'accounting_voucher_no' => $accounting['voucher_no'] ?? null,
                'message' => 'Refund recorded and financial balances reversed successfully.'
            ];
        } catch (Throwable $e) {
            if (!$hasActiveTransaction) {
                $this->conn->rollback();
            }
            return ['success' => false, 'error' => 'EXECUTION_FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Get all refunds issued for an admission
     */
    public function getAdmissionRefunds(int $admissionId): array {
        $stmt = $this->conn->prepare("
            SELECT r.*, u_app.name AS approved_by_name, u_cre.name AS created_by_name
            FROM student_admission_refunds r
            LEFT JOIN users u_app ON r.approved_by_user_id = u_app.id
            LEFT JOIN users u_cre ON r.created_by_user_id = u_cre.id
            WHERE r.admission_id = ? AND r.institution_id = ?
            ORDER BY r.id ASC
        ");
        if (!$stmt) return [];

        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    /**
     * Get total refunded amount for an admission
     */
    public function getTotalRefundedForAdmission(int $admissionId): float {
        $stmt = $this->conn->prepare("
            SELECT COALESCE(SUM(amount), 0) AS total_refunded
            FROM student_admission_refunds
            WHERE admission_id = ? AND institution_id = ?
        ");
        if (!$stmt) return 0.0;

        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $total = (float)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $total;
    }

    private function buildPaymentAllocations(int $studentId, int $sessionId, float $amount, ?int $paymentId, ?int $invoiceId): array {
        $where = ["p.institution_id = ?", "p.student_id = ?", "p.session_id = ?", "p.status = 'captured'"];
        $types = 'iii';
        $params = [$this->institutionId, $studentId, $sessionId];
        if ($paymentId !== null) { $where[] = 'p.id = ?'; $types .= 'i'; $params[] = $paymentId; }
        if ($invoiceId !== null) { $where[] = 'p.invoice_id = ?'; $types .= 'i'; $params[] = $invoiceId; }
        $stmt = $this->conn->prepare("SELECT p.id payment_id,p.invoice_id,p.amount,
                COALESCE((SELECT SUM(a.amount) FROM student_admission_refund_allocations a WHERE a.institution_id=p.institution_id AND a.payment_id=p.id),0)
                + COALESCE((SELECT SUM(r.amount) FROM student_admission_refunds r WHERE r.institution_id=p.institution_id AND r.payment_id=p.id AND NOT EXISTS (SELECT 1 FROM student_admission_refund_allocations a2 WHERE a2.institution_id=r.institution_id AND a2.refund_id=r.id)),0) refunded_amount
            FROM fee_payments p
            WHERE " . implode(' AND ', $where) . "
            ORDER BY p.payment_date,p.id FOR UPDATE");
        if (!$stmt) throw new RuntimeException('Unable to prepare refundable payment allocation.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute(); $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        $remaining = round($amount, 2);
        $allocations = [];
        foreach ($payments as $payment) {
            $available = round(max(0, (float)$payment['amount'] - (float)$payment['refunded_amount']), 2);
            if ($available <= 0) continue;
            $allocated = min($remaining, $available);
            $allocations[] = ['payment_id'=>(int)$payment['payment_id'],'invoice_id'=>(int)$payment['invoice_id'],'amount'=>$allocated];
            $remaining = round($remaining - $allocated, 2);
            if ($remaining <= 0.009) break;
        }
        if ($remaining > 0.009) throw new DomainException('Refund amount exceeds the remaining captured payment balance in this admission session.');
        return $allocations;
    }

    private function reverseInvoicePaidAmount(int $invoiceId, float $amount, string $businessDate): void {
        $stmt = $this->conn->prepare("SELECT total_amount,paid_amount,due_date FROM fee_invoices WHERE id=? AND institution_id=? FOR UPDATE");
        $stmt->bind_param('ii', $invoiceId, $this->institutionId);
        $stmt->execute(); $invoice = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$invoice || $amount > (float)$invoice['paid_amount'] + 0.009) throw new RuntimeException('Refund allocation exceeds the invoice paid balance.');
        $newPaid = round(max(0, (float)$invoice['paid_amount'] - $amount), 2);
        $newStatus = $newPaid >= (float)$invoice['total_amount'] - 0.009 ? 'paid' : ($newPaid > 0 ? 'partial' : ((string)$invoice['due_date'] < $businessDate ? 'overdue' : 'unpaid'));
        $update = $this->conn->prepare("UPDATE fee_invoices SET paid_amount=?,status=? WHERE id=? AND institution_id=?");
        $update->bind_param('dsii', $newPaid, $newStatus, $invoiceId, $this->institutionId);
        if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to reverse the invoice refund balance.');
        $update->close();

        $items = $this->conn->prepare("SELECT id,paid_amount FROM fee_invoice_items WHERE invoice_id=? AND institution_id=? ORDER BY sort_order DESC,id DESC FOR UPDATE");
        $items->bind_param('ii', $invoiceId, $this->institutionId);
        $items->execute(); $rows = $items->get_result()->fetch_all(MYSQLI_ASSOC); $items->close();
        $remaining = $amount;
        $itemUpdate = $this->conn->prepare("UPDATE fee_invoice_items SET paid_amount=? WHERE id=? AND institution_id=?");
        foreach ($rows as $row) {
            if ($remaining <= 0.009) break;
            $reduce = min($remaining, (float)$row['paid_amount']);
            if ($reduce <= 0) continue;
            $newItemPaid = round((float)$row['paid_amount'] - $reduce, 2);
            $itemId = (int)$row['id'];
            $itemUpdate->bind_param('dii', $newItemPaid, $itemId, $this->institutionId);
            if (!$itemUpdate->execute()) throw new RuntimeException('Unable to reverse invoice-item refund allocation.');
            $remaining = round($remaining - $reduce, 2);
        }
        $itemUpdate->close();
    }

    private function institutionTimezone(): DateTimeZone {
        $timezone = date_default_timezone_get() ?: 'Asia/Karachi';
        try { return new DateTimeZone($timezone); } catch (Throwable) { return new DateTimeZone('Asia/Karachi'); }
    }

    private function findAccountByCode(string $code): ?array {
        $stmt = $this->conn->prepare('SELECT id FROM accounting_accounts WHERE institution_id=? AND account_code=? AND is_active=1 LIMIT 1');
        if (!$stmt) return null;
        $stmt->bind_param('is', $this->institutionId, $code);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
