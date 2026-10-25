<?php
/**
 * AdmissionRefundService - Domain Service for Managing Student Admission Refunds
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';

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
        $refundMethod = !empty($data['refund_method']) ? trim($data['refund_method']) : 'cheque';
        $referenceNo = !empty($data['reference_no']) ? trim($data['reference_no']) : null;
        $reason = !empty($data['reason']) ? trim($data['reason']) : 'Admission Refund';
        $paymentId = !empty($data['payment_id']) ? (int)$data['payment_id'] : null;
        $invoiceId = !empty($data['invoice_id']) ? (int)$data['invoice_id'] : null;

        $legacySource = !empty($data['legacy_source']) ? trim($data['legacy_source']) : null;
        $legacyRecordNo = !empty($data['legacy_record_no']) ? (int)$data['legacy_record_no'] : null;
        $legacyField = !empty($data['legacy_field']) ? trim($data['legacy_field']) : null;
        $legacyOrigAmount = isset($data['legacy_original_amount']) ? (float)$data['legacy_original_amount'] : null;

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

            // Calculate already refunded sum on this invoice
            $iRefCheck = $this->conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_refunded FROM student_admission_refunds WHERE invoice_id = ? AND institution_id = ?");
            $iRefCheck->bind_param("ii", $invoiceId, $this->institutionId);
            $iRefCheck->execute();
            $priorInvoiceRefunded = (float)$iRefCheck->get_result()->fetch_assoc()['total_refunded'];
            $iRefCheck->close();

            $invoicePaidAmt = (float)$iRow['paid_amount'];
            if (($amount + $priorInvoiceRefunded) > ($invoicePaidAmt + 0.0001)) {
                return $fail([
                    'success' => false,
                    'error' => 'EXCEEDS_INVOICE_BALANCE',
                    'message' => "Refund amount exceeds paid invoice amount. (Paid: Rs. " . number_format($invoicePaidAmt, 2) . ", Prior Refunds: Rs. " . number_format($priorInvoiceRefunded, 2) . ", Requested: Rs. " . number_format($amount, 2) . ")"
                ]);
            }
        }

        if ($paymentId === null && $invoiceId === null) {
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
            $legacyImportKey = trim($data['legacy_import_key'] ?? '');
            if ($legacyImportKey === '') {
                $legacyImportKey = "sar_inst_{$this->institutionId}_adm_{$admissionId}_" . time() . '_' . bin2hex(random_bytes(4));
            }

            $stmt = $this->conn->prepare("
                INSERT INTO `student_admission_refunds` (
                    `institution_id`, `student_id`, `admission_id`,
                    `payment_id`, `invoice_id`, `amount`,
                    `refund_date`, `refund_method`, `reference_no`, `reason`,
                    `legacy_source`, `legacy_record_no`, `legacy_field`, `legacy_original_amount`,
                    `legacy_import_key`, `approved_by_user_id`, `created_by_user_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception("Prepare failed for refund: " . $this->conn->error);
            }

            $approvedBy = $userId;
            $createdBy = $userId;

            $stmt->bind_param(
                "iiiiidsssssisdsii",
                $this->institutionId, $studentId, $admissionId,
                $paymentId, $invoiceId, $amount,
                $refundDate, $refundMethod, $referenceNo, $reason,
                $legacySource, $legacyRecordNo, $legacyField, $legacyOrigAmount,
                $legacyImportKey, $approvedBy, $createdBy
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to execute refund insert: " . $stmt->error);
            }

            $refundId = $stmt->insert_id;
            $stmt->close();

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
                'message' => 'Refund recorded successfully.'
            ];
        } catch (Exception $e) {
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
}
