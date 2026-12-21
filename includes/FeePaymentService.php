<?php

require_once __DIR__ . '/FeeCollectionReconciliationService.php';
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
require_once __DIR__ . '/InvoiceStatusPolicy.php';
require_once __DIR__ . '/FinancePeriodService.php';
require_once __DIR__ . '/PaymentChannelPolicyService.php';
require_once __DIR__ . '/PaymentReferenceService.php';

class FeePaymentService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $instTz;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    private function validatePaymentDate(?string $paymentDate): string {
        $today = new DateTimeImmutable('today', $this->instTz);
        $value = trim((string)$paymentDate);
        if ($value === '') return $today->format('Y-m-d');

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->instTz);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $value) {
            throw new DomainException('Received date must be a valid calendar date.');
        }
        if ($parsed > $today) {
            throw new DomainException('Received date cannot be in the future.');
        }
        return $value;
    }

    private function historicalReceiptEntryEnabled(): bool {
        $stmt = $this->conn->prepare('SELECT allow_historical_fee_receipts FROM global_attendance_settings WHERE institution_id = ? LIMIT 1');
        if (!$stmt) return false;
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $enabled = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $enabled;
    }

    private function assertPaymentSourceNotReconciled(int $paymentId): void {
        $stmt = $this->conn->prepare("SELECT 1
            FROM fee_payments p
            WHERE p.institution_id=? AND p.id=? AND p.payment_method='online_gateway'
            UNION ALL
            SELECT 1
            FROM fee_collection_reconciliation_payments rp
            WHERE rp.institution_id=? AND rp.fee_payment_id=? AND rp.released_at IS NULL
            UNION ALL
            SELECT 1
            FROM student_fee_credit_applications a
            JOIN fee_collection_reconciliations r ON r.institution_id=a.institution_id AND r.student_credit_id=a.credit_id
            WHERE a.institution_id=? AND a.fee_payment_id=? AND a.reversed_at IS NULL AND r.status='active'
            UNION ALL
            SELECT 1
            FROM fee_bank_scroll_rows br
            WHERE br.institution_id=? AND br.posted_payment_id=? AND br.match_status IN ('posted','resolved')
            LIMIT 1");
        if (!$stmt) throw new RuntimeException('Unable to verify the audited collection source.');
        $stmt->bind_param(
            'iiiiiiii',
            $this->institutionId,
            $paymentId,
            $this->institutionId,
            $paymentId,
            $this->institutionId,
            $paymentId,
            $this->institutionId,
            $paymentId
        );
        $stmt->execute();
        $reconciled = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($reconciled) {
            throw new DomainException('This payment is linked to an audited reconciliation source and cannot be changed or voided. Reverse the source transaction through its dedicated audited workflow first.');
        }
    }

    public function lockFinancialScopeAndAssertNoPendingConcession(int $studentId, int $sessionId, ?int $invoiceId = null): void {
        $admissions = $this->conn->prepare("SELECT id FROM student_admissions
            WHERE institution_id = ? AND student_id = ? AND academic_session_id = ?
            ORDER BY id FOR UPDATE");
        if (!$admissions) throw new RuntimeException('Unable to lock the admission financial scope.');
        $admissions->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        if (!$admissions->execute()) {
            $error = $admissions->error;
            $admissions->close();
            throw new RuntimeException('Unable to lock the admission financial scope. ' . $error);
        }
        $admissionResult = $admissions->get_result();
        if ($admissionResult === false) {
            $error = $admissions->error ?: $this->conn->error;
            $admissions->close();
            throw new RuntimeException('Unable to lock the admission financial scope. ' . $error);
        }
        $admissionResult->fetch_all(MYSQLI_ASSOC);
        $admissions->close();

        $pending = $this->conn->prepare("SELECT id, requested_concession_type, requested_fee_scope FROM fee_exemptions
            WHERE institution_id = ? AND student_id = ? AND session_id = ? AND status = 'pending'
            ORDER BY id FOR UPDATE");
        if (!$pending) throw new RuntimeException('Unable to verify pending concession requests.');
        $pending->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        if (!$pending->execute()) {
            $error = $pending->error;
            $pending->close();
            throw new RuntimeException('Unable to verify pending concession requests. ' . $error);
        }
        $pendingResult = $pending->get_result();
        if ($pendingResult === false) {
            $error = $pending->error ?: $this->conn->error;
            $pending->close();
            throw new RuntimeException('Unable to verify pending concession requests. ' . $error);
        }
        $pendingRequests = $pendingResult->fetch_all(MYSQLI_ASSOC);
        $pending->close();
        $hasBlockingPending = !empty($pendingRequests);
        if ($hasBlockingPending && (int)$invoiceId > 0) {
            $scope = $this->conn->prepare("SELECT fp.plan_type, a.financial_purpose AS assignment_purpose,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type = 'admission') AS has_admission_items
                FROM fee_invoices i
                LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
                LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
                WHERE i.id = ? AND i.institution_id = ? AND i.student_id = ? AND i.session_id = ? LIMIT 1 FOR UPDATE");
            if (!$scope) throw new RuntimeException('Unable to verify the invoice concession scope.');
            $scope->bind_param('iiii', $invoiceId, $this->institutionId, $studentId, $sessionId);
            $scope->execute();
            $invoiceScope = $scope->get_result()->fetch_assoc();
            $scope->close();
            if (!$invoiceScope) throw new DomainException('Invoice not found or access denied');

            $purpose = strtolower(trim((string)($invoiceScope['assignment_purpose'] ?? '')));
            $hasAssignmentPurpose = in_array($purpose, ['admission', 'tuition', 'other'], true);
            $isTuition = $purpose === 'tuition' || (!$hasAssignmentPurpose && (
                strtolower((string)($invoiceScope['plan_type'] ?? '')) === 'tuition'
                || (int)($invoiceScope['has_tuition_items'] ?? 0) === 1
            ));
            $isAdmission = $purpose === 'admission' || (!$hasAssignmentPurpose && (
                strtolower((string)($invoiceScope['plan_type'] ?? '')) === 'admission'
                || (int)($invoiceScope['has_admission_items'] ?? 0) === 1
            ));
            $hasBlockingPending = false;
            foreach ($pendingRequests as $request) {
                $requestType = (string)($request['requested_concession_type'] ?? '');
                $requestScope = (string)($request['requested_fee_scope'] ?? '');
                $scopeTargetsInvoice = $requestScope === 'admission' ? $isAdmission
                    : ($requestScope === 'tuition' ? $isTuition : ($isAdmission || $isTuition));
                if (($requestType === 'Exempted' && $scopeTargetsInvoice)
                    || ($requestType !== 'Exempted' && $isTuition)) {
                    $hasBlockingPending = true;
                    break;
                }
            }
        }
        if ($hasBlockingPending) {
            throw new DomainException('Payment is blocked while this admission has a pending concession request. Decide or withdraw the request first.');
        }
    }

    /**
     * Record Invoice Payment
     */
    public function recordPayment(int $invoiceId, float $amount, string $method, int $userId, string $userEmail, array $institution, ?string $paymentDate = null, ?string $notes = null, bool $allowCrossInvoiceAllocation = false, ?string $transactionRef = null, ?int $studentCreditId = null, array $payer = [], array $execution = []): array {
        $manageTransaction = empty($execution['outer_transaction']);
        $allowPaymentBeforeIssueDate = !empty($execution['allow_payment_before_issue_date']);
        $requestKey = trim((string)($execution['idempotency_key'] ?? ''));
        if ($requestKey !== '' && !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $requestKey)) {
            return ['status' => 'error', 'message' => 'Invalid payment request key. Refresh the page and try again.'];
        }
        $requestKey = $requestKey !== '' ? $requestKey : null;
        $externalReference = mb_substr(trim((string)($execution['external_reference'] ?? '')), 0, 150);
        $externalReference = $externalReference !== '' ? $externalReference : null;
        $verifiedExternalEvidence = !empty($execution['verified_external_evidence']);
        $studentCreditId = (int)($studentCreditId ?? 0);
        $method = $studentCreditId > 0 ? 'student_credit' : PaymentMethodService::normalize($method);
        if ($method !== 'student_credit' && !PaymentMethodService::isAllowed($method)) return ['status' => 'error', 'message' => 'Invalid payment method selected.'];
        if ($method === 'online_gateway') {
            return ['status' => 'error', 'message' => 'Verified online payments can only be posted from authenticated provider evidence.'];
        }
        if (!in_array($method, ['student_credit', 'online_gateway'], true) && !$verifiedExternalEvidence) {
            try {
                $paymentPolicy = new PaymentChannelPolicyService($this->conn, $this->institutionId);
                if (PaymentMethodService::isBankMethod($method) && $paymentPolicy->requiresManualBankReconciliation()) {
                    throw new DomainException('This institution requires bank reconciliation for voucher and bank-transfer payments. Record a verification-pending deposit claim instead.');
                }
            } catch (DomainException $e) {
                return ['status' => 'error', 'message' => $e->getMessage()];
            }
        }
        $verificationSource = $method === 'student_credit'
            ? 'student_credit'
                : ($verifiedExternalEvidence
                    ? 'bank_reconciliation'
                    : (PaymentMethodService::isBankMethod($method) ? 'direct_staff_confirmation' : 'manual_collection'));
        if ($invoiceId <= 0) return ['status' => 'error', 'message' => 'Invalid invoice ID'];
        if ($amount <= 0 || $amount > 10000000) return ['status' => 'error', 'message' => 'Payment amount must be valid (0 - 10M)'];
        $notes = trim((string)$notes);
        if (mb_strlen($notes) > 500) return ['status' => 'error', 'message' => 'Payment remarks cannot exceed 500 characters.'];
        $notes = $notes !== '' ? $notes : null;
        $transactionRef = trim((string)$transactionRef);
        if (mb_strlen($transactionRef) > 90) return ['status' => 'error', 'message' => 'Transaction reference cannot exceed 90 characters.'];
        if (PaymentMethodService::isBankMethod($method) && $transactionRef === '') {
            return ['status' => 'error', 'message' => 'Transaction reference is required for voucher, deposit slip, and bank transfer payments.'];
        }
        $transactionRef = $transactionRef !== '' ? $transactionRef : null;
        if ($transactionRef !== null) {
            $formReference = $this->conn->prepare('SELECT id FROM admission_form_vouchers WHERE institution_id=? AND payment_reference=? LIMIT 1');
            $formReference->bind_param('is', $this->institutionId, $transactionRef);
            $formReference->execute();
            $formReference->store_result();
            $referenceUsed = $formReference->num_rows > 0;
            $formReference->close();
            if ($referenceUsed) return ['status' => 'error', 'message' => 'This bank or provider payment reference has already been used.'];
        }
        $payerName=mb_substr(trim((string)($payer['name'] ?? '')),0,150);
        $payerRelationship=mb_substr(trim((string)($payer['relationship'] ?? '')),0,40);
        $payerCnic=mb_substr(trim((string)($payer['cnic'] ?? '')),0,25) ?: null;
        $payerPhone=mb_substr(trim((string)($payer['phone'] ?? '')),0,30) ?: null;
        $payerSignatureRef=mb_substr(trim((string)($payer['signature_ref'] ?? '')),0,120) ?: null;
        try {
            $actualPaymentDate = $this->validatePaymentDate($paymentDate);
            (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen($actualPaymentDate);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        // Default voucher types must exist before the payment transaction starts;
        // their setup routine owns its own transactions and cannot be nested safely.
        require_once __DIR__ . '/DaybookService.php';
        $daybookService = new DaybookService($this->conn, $this->institutionId, $userId);
        if ($manageTransaction) $daybookService->ensureDefaultVoucherTypes();

        if ($manageTransaction) $this->conn->begin_transaction();
        try {
            $scopeStmt = $this->conn->prepare('SELECT i.student_id,i.session_id,s.name student_name FROM fee_invoices i JOIN students s ON s.id=i.student_id AND s.institution_id=i.institution_id WHERE i.id = ? AND i.institution_id = ? LIMIT 1');
            if (!$scopeStmt) throw new RuntimeException('Unable to verify the invoice financial scope.');
            $scopeStmt->bind_param('ii', $invoiceId, $this->institutionId);
            $scopeStmt->execute();
            $invoiceScope = $scopeStmt->get_result()->fetch_assoc();
            $scopeStmt->close();
            if (!$invoiceScope) throw new DomainException('Invoice not found or access denied');
            $scopeStudentId = (int)($invoiceScope['student_id'] ?? 0);
            $scopeSessionId = (int)($invoiceScope['session_id'] ?? 0);
            if ($scopeStudentId <= 0 || $scopeSessionId <= 0) throw new DomainException('This invoice is not linked to a valid admission financial scope.');
            if ($requestKey !== null) {
                $requestStmt = $this->conn->prepare("SELECT id,invoice_id,amount,payment_method,payment_date,status,notes,student_id,session_id FROM fee_payments WHERE institution_id=? AND (request_key=? OR LEFT(request_key,LENGTH(?)+1)=CONCAT(?,'#')) ORDER BY id");
                if (!$requestStmt) throw new RuntimeException('Unable to verify the payment request.');
                $requestStmt->bind_param('isss', $this->institutionId, $requestKey, $requestKey, $requestKey);
                $requestStmt->execute();
                $priorRequestPayments = $requestStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $requestStmt->close();
                if ($priorRequestPayments) {
                    $priorTotal = round(array_sum(array_map(static fn(array $row): float => (float)$row['amount'], $priorRequestPayments)), 2);
                    $priorFirst = $priorRequestPayments[0];
                    $allCaptured = count(array_filter($priorRequestPayments, static fn(array $row): bool => (string)$row['status'] === 'captured')) === count($priorRequestPayments);
                    $selectedWasAllocated = in_array($invoiceId, array_map('intval', array_column($priorRequestPayments, 'invoice_id')), true);
                    $priorOnlyCarry = !$selectedWasAllocated && count(array_filter($priorRequestPayments, static fn(array $row): bool =>
                        (int)$row['student_id'] === $scopeStudentId
                        && (int)$row['session_id'] === $scopeSessionId
                        && str_contains((string)$row['notes'], "Scheduled balance carried on voucher #{$invoiceId}")
                    )) === count($priorRequestPayments);
                    if ((!$selectedWasAllocated && !$priorOnlyCarry)
                        || abs($priorTotal - round($amount, 2)) > 0.009
                        || (string)$priorFirst['payment_method'] !== $method
                        || (string)$priorFirst['payment_date'] !== $actualPaymentDate
                        || !$allCaptured) {
                        throw new DomainException('This payment request key was already used for a different or reversed payment. Refresh the page and try again.');
                    }
                    if ($manageTransaction) $this->conn->rollback();
                    $priorPaymentIds = array_map(static fn(array $row): int => (int)$row['id'], $priorRequestPayments);
                    return [
                        'status' => 'success',
                        'message' => 'This payment request was already recorded.',
                        'payment_id' => $priorPaymentIds[0],
                        'payment_ids' => $priorPaymentIds,
                        'allocations' => array_map(static fn(array $row): array => ['invoice_id'=>(int)$row['invoice_id'],'amount'=>(float)$row['amount']], $priorRequestPayments),
                        'idempotent_replay' => true,
                    ];
                }
            }
            if ($payerName==='') $payerName=(string)$invoiceScope['student_name'];
            if ($payerRelationship==='') $payerRelationship='student';
            $studentCredit = null;
            if ($studentCreditId > 0) {
                $creditStmt = $this->conn->prepare("SELECT c.*, COALESCE(r.receipt_code,c.source_reference) AS receipt_code
                    FROM student_fee_credits c
                    LEFT JOIN emergency_receipts r ON r.id=c.emergency_receipt_id AND r.institution_id=c.institution_id
                    WHERE c.id=? AND c.institution_id=? FOR UPDATE");
                if (!$creditStmt) throw new RuntimeException('Unable to lock the student credit.');
                $creditStmt->bind_param('ii', $studentCreditId, $this->institutionId);
                $creditStmt->execute();
                $studentCredit = $creditStmt->get_result()->fetch_assoc();
                $creditStmt->close();
                if (!$studentCredit || !in_array($studentCredit['status'], ['open','partial'], true)) throw new DomainException('Student credit is unavailable.');
                if ((int)$studentCredit['student_id'] !== $scopeStudentId || (int)$studentCredit['session_id'] !== $scopeSessionId) throw new DomainException('Student credit does not belong to this invoice scope.');
                if ($amount > (float)$studentCredit['available_amount'] + 0.009) throw new DomainException('Payment exceeds the available student credit.');
                $applicationCountStmt = $this->conn->prepare("SELECT COUNT(*) FROM student_fee_credit_applications WHERE institution_id=? AND credit_id=?");
                $applicationCountStmt->bind_param('ii', $this->institutionId, $studentCreditId);
                $applicationCountStmt->execute();
                $priorApplications = (int)$applicationCountStmt->get_result()->fetch_column();
                $applicationCountStmt->close();
                $transactionRef = (string)$studentCredit['receipt_code'] . ($priorApplications > 0 ? '-A' . ($priorApplications + 1) : '');
            }
            if ($transactionRef !== null) {
                $duplicateRef = $this->conn->prepare('SELECT id FROM fee_payments WHERE institution_id = ? AND transaction_ref = ? LIMIT 1 FOR UPDATE');
                if (!$duplicateRef) throw new RuntimeException('Unable to verify the transaction reference.');
                $duplicateRef->bind_param('is', $this->institutionId, $transactionRef);
                if (!$duplicateRef->execute()) throw new RuntimeException('Unable to verify the transaction reference.');
                $existingReference = $duplicateRef->get_result()->fetch_assoc();
                $duplicateRef->close();
                if ($existingReference) throw new DomainException('This transaction reference has already been recorded.');
            }
            $this->lockFinancialScopeAndAssertNoPendingConcession($scopeStudentId, $scopeSessionId, $invoiceId);

            $inv_stmt = $this->conn->prepare("SELECT i.id, i.total_amount, i.paid_amount, i.title, i.student_id, i.session_id, i.status, i.token, i.fee_assignment_id, i.installment_group_id,
                                               i.installment_no, i.billing_period_key, i.billing_run_key,
                                               DATE(COALESCE(i.issued_at, i.created_at)) AS invoice_issue_date,
                                               s.name as student_name, COALESCE(u.email, s.email) as student_email,
                                               s.parent_email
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
                if ($manageTransaction) $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Invoice not found or access denied'];
            }

            $invoice = $inv_result->fetch_assoc();
            $inv_stmt->close();
            if ((int)$invoice['student_id'] !== $scopeStudentId || (int)$invoice['session_id'] !== $scopeSessionId) {
                throw new DomainException('The invoice financial scope changed before payment could be recorded.');
            }
            $paymentPredatesIssue = $actualPaymentDate < (string)$invoice['invoice_issue_date'];
            $historicalReceiptEntryEnabled = $this->historicalReceiptEntryEnabled();
            $historicalEntryEnabled = $paymentPredatesIssue && $historicalReceiptEntryEnabled;
            if ($paymentPredatesIssue && !$allowPaymentBeforeIssueDate && !$historicalEntryEnabled) {
                throw new DomainException('Received date cannot be earlier than the invoice issue date without Correct Received Dates permission.');
            }
            if ($historicalEntryEnabled) {
                $historicalIssueDate = (new DateTimeImmutable($actualPaymentDate, $this->instTz))->modify('-7 days')->format('Y-m-d 00:00:00');
                $issueStmt = $this->conn->prepare('UPDATE fee_invoices SET issued_at = ? WHERE id = ? AND institution_id = ?');
                if (!$issueStmt) throw new RuntimeException('Unable to backdate the invoice issue date.');
                $issueStmt->bind_param('sii', $historicalIssueDate, $invoiceId, $this->institutionId);
                if (!$issueStmt->execute() || $issueStmt->affected_rows !== 1) {
                    $issueStmt->close();
                    throw new RuntimeException('Unable to backdate the invoice issue date.');
                }
                $issueStmt->close();
                $invoice['invoice_issue_date'] = substr($historicalIssueDate, 0, 10);
                $details = "Automatically set invoice #{$invoiceId} issue date to " . substr($historicalIssueDate, 0, 10) . " for historical receipt dated {$actualPaymentDate}. Actor user ID: {$userId}.";
                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'FEE_INVOICE_ISSUE_DATE_CORRECTED', $details)) {
                    throw new RuntimeException('Historical issue-date audit evidence could not be recorded.');
                }
            }

            $invoiceSessionId = (int)($invoice['session_id'] ?? 0);
            if ($invoiceSessionId <= 0) {
                throw new DomainException('This invoice is not linked to a valid academic session.');
            }
            InvoiceStatusPolicy::assertAllowed((string)($invoice['status'] ?? ''), 'collect_payment');

            $provisionalStmt = $this->conn->prepare("
                SELECT id, academic_session_id, technology_id, class_name, status,
                       CASE
                           WHEN seat_reserved_until IS NOT NULL
                            AND seat_reserved_until <= CURRENT_TIMESTAMP THEN 1
                           ELSE 0
                       END AS seat_is_expired
                FROM student_admissions
                WHERE institution_id = ? AND student_id = ? AND academic_session_id = ? AND provisional_reference IS NOT NULL
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            if (!$provisionalStmt) {
                throw new RuntimeException('Unable to verify the provisional seat reservation.');
            }
            $studentId = (int)$invoice['student_id'];
            $provisionalStmt->bind_param('iii', $this->institutionId, $studentId, $invoiceSessionId);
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
                    $studentId,
                    (string)$provisionalAdmission['class_name']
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
                if (!$renew->execute() || $renew->affected_rows !== 1) {
                    $renew->close();
                    throw new RuntimeException('Unable to renew the provisional seat before payment.');
                }
                $renew->close();
                logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROVISIONAL_SEAT_RENEWED_FOR_PAYMENT', "Renewed expired provisional reservation for student ID {$studentId} for {$holdHours} hours");
            }

            $selectedOutstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
            if ($selectedOutstanding <= 0) {
                throw new DomainException('The selected voucher has no outstanding balance.');
            }
            require_once __DIR__ . '/FeeCarryForwardService.php';
            $priorInstallments = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $invoice, true);
            $carriedTotal = round(array_sum(array_column($priorInstallments, 'balance_amount')), 2);
            $automaticCarry = $carriedTotal > 0 && $amount <= $selectedOutstanding + $carriedTotal + 0.009;
            if ($amount > $selectedOutstanding && !$allowCrossInvoiceAllocation && !$automaticCarry) {
                throw new DomainException('Payment amount exceeds outstanding balance');
            }

            $allocationRows = [$invoice + ['id' => $invoiceId]];
            if ($automaticCarry) {
                $allocationRows = array_merge($priorInstallments, $allocationRows);
            } elseif ($amount > $selectedOutstanding) {
                $otherStmt = $this->conn->prepare(
                    "SELECT id, total_amount, paid_amount, title, student_id, session_id, status, due_date, fee_assignment_id, installment_group_id,
                            DATE(COALESCE(issued_at, created_at)) AS invoice_issue_date
                     FROM fee_invoices
                     WHERE institution_id = ? AND student_id = ? AND session_id = ? AND id <> ?
                       AND status IN ('unpaid', 'partial', 'overdue') AND total_amount > paid_amount
                     ORDER BY due_date ASC, id ASC FOR UPDATE"
                );
                if (!$otherStmt) throw new RuntimeException('Unable to lock the student outstanding vouchers.');
                $otherStmt->bind_param('iiii', $this->institutionId, $scopeStudentId, $scopeSessionId, $invoiceId);
                $otherStmt->execute();
                $otherRows = $otherStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $otherStmt->close();
                $selectedAssignmentId = (int)($invoice['fee_assignment_id'] ?? 0);
                $selectedGroupId = trim((string)($invoice['installment_group_id'] ?? ''));
                usort($otherRows, static function (array $left, array $right) use ($selectedAssignmentId, $selectedGroupId): int {
                    $priority = static function (array $row) use ($selectedAssignmentId, $selectedGroupId): int {
                        if ($selectedAssignmentId > 0 && (int)($row['fee_assignment_id'] ?? 0) === $selectedAssignmentId) return 0;
                        if ($selectedGroupId !== '' && hash_equals($selectedGroupId, (string)($row['installment_group_id'] ?? ''))) return 0;
                        return 1;
                    };
                    return [$priority($left), (string)$left['due_date'], (int)$left['id']]
                        <=> [$priority($right), (string)$right['due_date'], (int)$right['id']];
                });

                $sameArrangementRows = [];
                $otherAllocationRows = [];
                foreach ($otherRows as $otherRow) {
                    $belongsToSelectedArrangement = $selectedAssignmentId > 0
                        && (int)($otherRow['fee_assignment_id'] ?? 0) === $selectedAssignmentId;
                    if ($belongsToSelectedArrangement) {
                        $sameArrangementRows[] = $otherRow;
                    } else {
                        $otherAllocationRows[] = $otherRow;
                    }
                }

                $sameArrangementOutstanding = $selectedOutstanding;
                foreach ($sameArrangementRows as $sameArrangementRow) {
                    $sameArrangementOutstanding += max(0, round((float)$sameArrangementRow['total_amount'] - (float)$sameArrangementRow['paid_amount'], 2));
                }

                $advancedRows = [];
                if ($selectedAssignmentId > 0 && $amount > round($sameArrangementOutstanding, 2)) {
                    require_once __DIR__ . '/FeeInstallmentAdvanceService.php';
                    $advance = (new FeeInstallmentAdvanceService(
                        $this->conn,
                        $this->institutionId,
                        $this->activeSessionId,
                        $this->instTz
                    ))->issueToCover(
                        $scopeStudentId,
                        $scopeSessionId,
                        $selectedAssignmentId,
                        round($amount - $sameArrangementOutstanding, 2),
                        $userId,
                        $userEmail,
                        $institution
                    );

                    $advancedInvoiceIds = array_values(array_filter(array_map('intval', $advance['invoice_ids'] ?? []), static fn(int $id): bool => $id > 0));
                    if ($advancedInvoiceIds) {
                        $idList = implode(',', $advancedInvoiceIds);
                        $advancedStmt = $this->conn->prepare("SELECT id, total_amount, paid_amount, title, student_id, session_id, status, due_date, fee_assignment_id, installment_group_id,
                                DATE(COALESCE(issued_at, created_at)) AS invoice_issue_date
                            FROM fee_invoices
                            WHERE institution_id = ? AND student_id = ? AND session_id = ?
                              AND id IN ({$idList})
                            ORDER BY due_date ASC, id ASC FOR UPDATE");
                        if (!$advancedStmt) throw new RuntimeException('Unable to lock the newly issued installments.');
                        $advancedStmt->bind_param('iii', $this->institutionId, $scopeStudentId, $scopeSessionId);
                        $advancedStmt->execute();
                        $advancedRows = $advancedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                        $advancedStmt->close();
                        if (count($advancedRows) !== count($advancedInvoiceIds)) {
                            throw new RuntimeException('One or more newly issued installments could not be loaded.');
                        }
                    }
                }

                $allocationRows = array_merge($allocationRows, $sameArrangementRows, $advancedRows, $otherAllocationRows);

                $totalOutstanding = $selectedOutstanding;
                foreach (array_merge($sameArrangementRows, $advancedRows, $otherAllocationRows) as $otherRow) {
                    $totalOutstanding += max(0, round((float)$otherRow['total_amount'] - (float)$otherRow['paid_amount'], 2));
                }
                if ($amount > round($totalOutstanding, 2)) {
                    $message = $selectedAssignmentId > 0
                        ? 'Payment amount exceeds this student’s remaining fee-plan balance for the session.'
                        : 'Payment amount exceeds this student’s total outstanding balance for the session.';
                    throw new DomainException($message);
                }
            }

            $requestedAmount = $amount;
            $remainingToAllocate = $amount;
            $paymentIds = [];
            $accountingResults = [];
            $emailDeliveries = [];
            $allocationSummary = [];
            $methodLabel = PaymentMethodService::label($method);
            $auditRemark = $notes !== null ? ' | Remarks: ' . $notes : '';
            if ($paymentPredatesIssue) {
                $auditRemark .= " | Authorized backdated collection: received {$actualPaymentDate} before issue {$invoice['invoice_issue_date']}";
            }

            foreach ($allocationRows as $allocationInvoice) {
                if ($remainingToAllocate <= 0) break;
                $allocationInvoiceId = (int)($allocationInvoice['id'] ?? 0);
                $allocationOutstanding = round((float)$allocationInvoice['total_amount'] - (float)$allocationInvoice['paid_amount'], 2);
                if ($allocationInvoiceId <= 0 || $allocationOutstanding <= 0) continue;
                InvoiceStatusPolicy::assertAllowed((string)($allocationInvoice['status'] ?? ''), 'collect_payment');
                $allocationIssueDate = (string)($allocationInvoice['invoice_issue_date'] ?? '');
                if ($allocationIssueDate !== '' && $actualPaymentDate < $allocationIssueDate) {
                    if (!$allowPaymentBeforeIssueDate && !$historicalReceiptEntryEnabled) {
                        throw new DomainException('Received date cannot be earlier than the issue date of any voucher included in this payment.');
                    }
                    if ($historicalReceiptEntryEnabled) {
                        $historicalIssueDate = (new DateTimeImmutable($actualPaymentDate, $this->instTz))->modify('-7 days')->format('Y-m-d 00:00:00');
                        $issueStmt = $this->conn->prepare('UPDATE fee_invoices SET issued_at = ? WHERE id = ? AND institution_id = ?');
                        if (!$issueStmt) throw new RuntimeException('Unable to backdate an allocated invoice issue date.');
                        $issueStmt->bind_param('sii', $historicalIssueDate, $allocationInvoiceId, $this->institutionId);
                        if (!$issueStmt->execute() || $issueStmt->affected_rows !== 1) {
                            $issueStmt->close();
                            throw new RuntimeException('Unable to backdate an allocated invoice issue date.');
                        }
                        $issueStmt->close();
                        $details = "Automatically set invoice #{$allocationInvoiceId} issue date to " . substr($historicalIssueDate, 0, 10) . " for historical receipt dated {$actualPaymentDate}. Actor user ID: {$userId}.";
                        if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'FEE_INVOICE_ISSUE_DATE_CORRECTED', $details)) {
                            throw new RuntimeException('Historical issue-date audit evidence could not be recorded.');
                        }
                    }
                }

                $allocatedAmount = min($remainingToAllocate, $allocationOutstanding);
                $newPaid = round((float)$allocationInvoice['paid_amount'] + $allocatedAmount, 2);
                $newStatus = $newPaid >= (float)$allocationInvoice['total_amount'] ? 'paid' : 'partial';

                $updateInvoice = $this->conn->prepare('UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?');
                if (!$updateInvoice) throw new RuntimeException('Unable to prepare the invoice payment update.');
                $updateInvoice->bind_param('dsii', $newPaid, $newStatus, $allocationInvoiceId, $this->institutionId);
                if (!$updateInvoice->execute() || $updateInvoice->affected_rows !== 1) {
                    $error = $updateInvoice->error;
                    $updateInvoice->close();
                    throw new RuntimeException('Unable to update the invoice payment state. ' . $error);
                }
                $updateInvoice->close();

                $itemSelect = $this->conn->prepare('SELECT id, amount, discount_amount, paid_amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ? ORDER BY sort_order ASC, id ASC FOR UPDATE');
                if (!$itemSelect) throw new RuntimeException('Unable to load invoice-item balances.');
                $itemSelect->bind_param('ii', $allocationInvoiceId, $this->institutionId);
                $itemSelect->execute();
                $invoiceItems = $itemSelect->get_result()->fetch_all(MYSQLI_ASSOC);
                $itemSelect->close();
                if ($invoiceItems) {
                    $itemRemaining = $allocatedAmount;
                    $itemUpdate = $this->conn->prepare('UPDATE fee_invoice_items SET paid_amount = ? WHERE id = ? AND institution_id = ?');
                    if (!$itemUpdate) throw new RuntimeException('Unable to prepare invoice-item payment allocation.');
                    foreach ($invoiceItems as $item) {
                        if ($itemRemaining <= 0) break;
                        $itemBalance = round((float)$item['amount'] - (float)$item['discount_amount'] - (float)$item['paid_amount'], 2);
                        if ($itemBalance <= 0) continue;
                        $itemApply = min($itemRemaining, $itemBalance);
                        $newItemPaid = round((float)$item['paid_amount'] + $itemApply, 2);
                        $itemId = (int)$item['id'];
                        $itemUpdate->bind_param('dii', $newItemPaid, $itemId, $this->institutionId);
                        if (!$itemUpdate->execute() || $itemUpdate->affected_rows !== 1) {
                            $error = $itemUpdate->error;
                            $itemUpdate->close();
                            throw new RuntimeException('Unable to allocate payment to an invoice item. ' . $error);
                        }
                        $itemRemaining = round($itemRemaining - $itemApply, 2);
                    }
                    $itemUpdate->close();
                }

                $paymentNotes = $notes;
                if ($automaticCarry && $allocationInvoiceId !== $invoiceId) {
                    $systemNote = "Scheduled balance carried on voucher #{$invoiceId}";
                    $paymentNotes = $paymentNotes ? $paymentNotes . ' | ' . $systemNote : $systemNote;
                } elseif ($requestedAmount > $selectedOutstanding && $allocationInvoiceId !== $invoiceId) {
                    $systemNote = "Exceptional payment allocation from invoice #{$invoiceId}";
                    $paymentNotes = $paymentNotes ? $paymentNotes . ' | ' . $systemNote : $systemNote;
                }
                $insertPayment = $this->conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, external_reference, verification_source, request_key, payment_date, recorded_by, status, notes,payer_name,payer_relationship,payer_cnic,payer_phone,payer_signature_ref) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'captured', ?,?,?,?,?,?)");
                if (!$insertPayment) throw new RuntimeException('Unable to prepare the payment record.');
                $allocationSessionId = (int)$allocationInvoice['session_id'];
                $allocationStudentId = (int)$allocationInvoice['student_id'];
                $allocationReference = $transactionRef === null || !$paymentIds ? $transactionRef : $transactionRef . '#' . (count($paymentIds) + 1);
                $allocationRequestKey = $requestKey === null || !$paymentIds ? $requestKey : $requestKey . '#' . (count($paymentIds) + 1);
                $referenceKey = $allocationReference !== null
                    ? (new PaymentReferenceService($this->conn, $this->institutionId))->reserve($allocationReference, 'fee_payment')
                    : null;
                $insertPayment->bind_param('iiiidssssssissssss', $this->institutionId, $allocationSessionId, $allocationInvoiceId, $allocationStudentId, $allocatedAmount, $method, $allocationReference, $externalReference, $verificationSource, $allocationRequestKey, $actualPaymentDate, $userId, $paymentNotes,$payerName,$payerRelationship,$payerCnic,$payerPhone,$payerSignatureRef);
                if (!$insertPayment->execute() || $insertPayment->affected_rows !== 1) {
                    $error = $insertPayment->error;
                    $insertPayment->close();
                    throw new RuntimeException('Unable to record the payment. ' . $error);
                }
                $allocationPaymentId = (int)$this->conn->insert_id;
                if ($referenceKey !== null) {
                    (new PaymentReferenceService($this->conn, $this->institutionId))->attachSource($referenceKey, 'fee_payment', $allocationPaymentId);
                }
                $insertPayment->close();
                $paymentIds[] = $allocationPaymentId;
                $allocationSummary[] = ['invoice_id' => $allocationInvoiceId, 'amount' => $allocatedAmount];
                if ($studentCreditId > 0) {
                    $creditApplication = $this->conn->prepare("INSERT INTO student_fee_credit_applications (institution_id,credit_id,fee_payment_id,amount,applied_by) VALUES (?,?,?,?,?)");
                    if (!$creditApplication) throw new RuntimeException('Unable to prepare the student-credit application.');
                    $creditApplication->bind_param('iiidi', $this->institutionId, $studentCreditId, $allocationPaymentId, $allocatedAmount, $userId);
                    if (!$creditApplication->execute()) {
                        $error = $creditApplication->error;
                        $creditApplication->close();
                        throw new RuntimeException('Unable to link the student credit to its fee payment. ' . $error);
                    }
                    $creditApplication->close();
                }

                if ($newStatus === 'paid') {
                    (new AdmissionPaymentGateService($this->conn, $this->institutionId))->reconcile($allocationStudentId, $userId, $userEmail);
                    $transferResult = (new AdmissionTransferService($this->conn, $this->institutionId, $allocationSessionId))->completePaidTransferForInvoice($allocationInvoiceId, $userId, $userEmail);
                    if (($transferResult['status'] ?? 'noop') === 'success') {
                        logAdminAction($this->conn, $this->institutionId, $userEmail, 'TRANSFER_PAYMENT_COMPLETE', "Applied pending transfer after full payment of invoice #{$allocationInvoiceId}.");
                    } elseif (($transferResult['status'] ?? 'noop') !== 'noop') {
                        throw new DomainException((string)($transferResult['message'] ?? 'The transfer could not be applied, so the payment was not recorded.'));
                    }
                }

                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'FEE_PAYMENT_RECORD', "Recorded payment of {$allocatedAmount} for invoice #{$allocationInvoiceId} via {$methodLabel} on {$actualPaymentDate} (Student: {$invoice['student_name']}){$auditRemark}")) {
                    throw new RuntimeException('Payment audit evidence could not be recorded.');
                }

                $allocationEmailDeliveries = [];
                $emailDelivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No student or guardian email address.'];
                // Backfilled receipts are historical records, not new collections.
                $notifyFamily = empty($execution['historical_import']);
                if ($notifyFamily && !empty($invoice['student_email'])) {
                    $receiptUrl = EmailService::getAppBaseUrl('print-fee-payment-receipt?payment_id=' . $allocationPaymentId);
                    $emailDelivery = EmailService::sendPaymentConfirmation(
                        $this->institutionId,
                        $invoice['student_email'],
                        $invoice['student_name'],
                        (string)$allocationInvoice['title'],
                        $allocatedAmount,
                        $newStatus,
                        $allocationInvoiceId,
                        $institution['institution_name'] ?? 'Your Institution',
                        $receiptUrl,
                        [
                            'business_type' => 'payment_confirmation',
                            'business_id' => (string)$allocationInvoiceId,
                            'idempotency_key' => 'payment-confirmation-' . $this->institutionId . '-' . $allocationPaymentId . '-student',
                            'transactional_outbox' => true,
                        ]
                    );
                    if (($emailDelivery['status'] ?? '') === 'failed') {
                        throw new RuntimeException('Payment confirmation could not be staged for delivery.');
                    }
                    $allocationEmailDeliveries[] = $emailDelivery;
                }
                $guardianEmail = strtolower(trim((string)($invoice['parent_email'] ?? '')));
                $studentEmail = strtolower(trim((string)($invoice['student_email'] ?? '')));
                if ($notifyFamily && filter_var($guardianEmail, FILTER_VALIDATE_EMAIL) && $guardianEmail !== $studentEmail) {
                    $receiptUrl ??= EmailService::getAppBaseUrl('print-fee-payment-receipt?payment_id=' . $allocationPaymentId);
                    $guardianDelivery = EmailService::sendPaymentConfirmation(
                        $this->institutionId,
                        $guardianEmail,
                        $invoice['student_name'],
                        (string)$allocationInvoice['title'],
                        $allocatedAmount,
                        $newStatus,
                        $allocationInvoiceId,
                        $institution['institution_name'] ?? 'Your Institution',
                        $receiptUrl,
                        [
                            'business_type' => 'payment_confirmation',
                            'business_id' => (string)$allocationInvoiceId,
                            'recipient_owner_type' => 'student_guardian',
                            'recipient_owner_id' => $allocationStudentId,
                            'idempotency_key' => 'payment-confirmation-' . $this->institutionId . '-' . $allocationPaymentId . '-guardian',
                            'transactional_outbox' => true,
                        ]
                    );
                    if (($guardianDelivery['status'] ?? '') === 'failed') {
                        throw new RuntimeException('Guardian payment confirmation could not be staged for delivery.');
                    }
                    $allocationEmailDeliveries[] = $guardianDelivery;
                    if (($emailDelivery['status'] ?? '') === 'skipped') $emailDelivery = $guardianDelivery;
                }
                if (!$allocationEmailDeliveries) $allocationEmailDeliveries[] = $emailDelivery;
                array_push($emailDeliveries, ...$allocationEmailDeliveries);

                $accountingResult = $daybookService->postFeeCollectionVoucher($allocationPaymentId, $userId, false);
                if (empty($accountingResult['success']) && empty($accountingResult['setup_missing']) && empty($accountingResult['already_posted'])) {
                    throw new RuntimeException($accountingResult['message'] ?? 'Accounting voucher posting failed.');
                }
                $accountingResults[] = $accountingResult;
                $remainingToAllocate = round($remainingToAllocate - $allocatedAmount, 2);
            }

            if ($remainingToAllocate > 0 || !$paymentIds) {
                throw new RuntimeException('The complete payment amount could not be allocated.');
            }
            if ($studentCreditId > 0) {
                $remainingCredit = round((float)$studentCredit['available_amount'] - $requestedAmount, 2);
                $creditStatus = $remainingCredit <= 0.004 ? 'allocated' : 'partial';
                $creditUpdate = $this->conn->prepare("UPDATE student_fee_credits SET available_amount=?,status=? WHERE id=? AND institution_id=?");
                $creditUpdate->bind_param('dsii', $remainingCredit, $creditStatus, $studentCreditId, $this->institutionId);
                if (!$creditUpdate->execute() || $creditUpdate->affected_rows !== 1) {
                    $creditUpdate->close();
                    throw new RuntimeException('Unable to update the student-credit balance.');
                }
                $creditUpdate->close();
                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_FEE_CREDIT_APPLIED', "Applied student credit {$studentCredit['receipt_code']} of {$requestedAmount} to official fee invoice payments " . implode(',', $paymentIds))) {
                    throw new RuntimeException('Student-credit audit evidence could not be recorded.');
                }
            }
            $paymentId = $paymentIds[0];
            $accountingResult = $accountingResults[0];
            $emailDelivery = $emailDeliveries[0];
            if (count($allocationSummary) > 1) {
                $allocationSource = $automaticCarry ? 'Scheduled installment carry-forward'
                    : (($execution['allocation_authorization_source'] ?? '') === 'documented_collection'
                        ? 'Documented local/paper voucher payment' : 'OTP-authorized payment');
                logAdminAction($this->conn, $this->institutionId, $userEmail, 'FEE_PAYMENT_OVERRIDE_ALLOCATED', $allocationSource . ' of ' . number_format($requestedAmount, 2, '.', '') . ' from invoice #' . $invoiceId . ' allocated as ' . json_encode($allocationSummary, JSON_UNESCAPED_SLASHES));
            }

            if ($manageTransaction) {
                if (!$this->conn->commit()) {
                    throw new RuntimeException('Unable to commit the fee payment.');
                }
                foreach ($emailDeliveries as $index => $stagedDelivery) {
                    $emailDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $stagedDelivery);
                }
            }
            $emailDelivery = $emailDeliveries[0];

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
                'failed' => ' Receipt email could not be delivered.',
            ];
            $deliveryStatus = (string)($emailDelivery['status'] ?? 'failed');
            if ($deliveryStatus === 'skipped') {
                $deliveryReason = strtolower((string)($emailDelivery['message'] ?? ''));
                $deliveryNotice = str_contains($deliveryReason, 'no student email')
                    ? ' Receipt email skipped because no valid student email is recorded.'
                    : ' Receipt email skipped because Finance email delivery is disabled.';
            } else {
                $deliveryNotice = $deliveryLabels[$deliveryStatus] ?? $deliveryLabels['failed'];
            }

            return [
                'status'     => 'success',
                'message'    => 'Payment recorded successfully' . (count($allocationSummary) > 1 ? ' and allocated across ' . count($allocationSummary) . ' vouchers' : '') . $voucherNotice . $deliveryNotice,
                'payment_id' => $paymentId,
                'payment_ids' => $paymentIds,
                'allocations' => $allocationSummary,
                'accounting' => $accountingResult,
                'email_delivery' => $emailDelivery,
                'email_deliveries' => $emailDeliveries,
                'staged_email_deliveries' => $manageTransaction ? [] : $emailDeliveries,
            ];
        } catch (DomainException $e) {
            if ($manageTransaction) $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($manageTransaction) $this->conn->rollback();
            error_log('Fee payment recording failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to record the payment. Please try again or contact an administrator.'];
        }
    }

    /**
     * Correct the business date of a captured payment and its posted daybook entry.
     */
    public function adjustPaymentDate(int $paymentId, string $newDate, string $reason, int $actorUserId, string $actorEmail): array {
        if ($paymentId <= 0) return ['status' => 'error', 'message' => 'Invalid payment ID.'];
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Enter a correction reason between 5 and 500 characters.'];
        }
        try {
            $newDate = $this->validatePaymentDate($newDate);
            (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen($newDate);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT p.payment_date, p.status, p.invoice_id, p.amount,
                       DATE(COALESCE(i.issued_at, i.created_at)) AS invoice_issue_date, s.name AS student_name
                FROM fee_payments p
                JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
                JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
                WHERE p.id = ? AND p.institution_id = ? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to prepare the payment-date correction.');
            $stmt->bind_param('ii', $paymentId, $this->institutionId);
            $stmt->execute();
            $payment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$payment) throw new DomainException('Payment not found or access denied.');
            if (($payment['status'] ?? '') !== 'captured') throw new DomainException('Only a captured payment date can be corrected.');
            $this->assertPaymentSourceNotReconciled($paymentId);
            $historicalIssueDate = null;
            if ($newDate < (string)$payment['invoice_issue_date']) {
                if (!$this->historicalReceiptEntryEnabled()) throw new DomainException('Received date cannot be earlier than the invoice issue date.');
                $historicalIssueDate = (new DateTimeImmutable($newDate, $this->instTz))->modify('-7 days')->format('Y-m-d 00:00:00');
                $updateIssue = $this->conn->prepare('UPDATE fee_invoices SET issued_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?');
                if (!$updateIssue) throw new RuntimeException('Unable to prepare the historical invoice issue date.');
                $invoiceId = (int)$payment['invoice_id'];
                $updateIssue->bind_param('sii', $historicalIssueDate, $invoiceId, $this->institutionId);
                if (!$updateIssue->execute() || $updateIssue->affected_rows !== 1) {
                    $updateIssue->close();
                    throw new RuntimeException('Unable to align the invoice issue date with the historical receipt.');
                }
                $updateIssue->close();
            }
            $oldDate = substr((string)$payment['payment_date'], 0, 10);
            if ($oldDate === $newDate) throw new DomainException('The selected received date is already recorded.');

            $voucherStmt = $this->conn->prepare("SELECT id, fiscal_year FROM accounting_vouchers
                WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ? AND status = 'posted'
                LIMIT 1 FOR UPDATE");
            if (!$voucherStmt) throw new RuntimeException('Unable to verify the linked accounting voucher.');
            $voucherStmt->bind_param('ii', $this->institutionId, $paymentId);
            $voucherStmt->execute();
            $voucher = $voucherStmt->get_result()->fetch_assoc();
            $voucherStmt->close();

            if ($voucher && (string)$voucher['fiscal_year'] !== substr($newDate, 0, 4)) {
                throw new DomainException('A posted payment cannot be moved to another fiscal year. Reverse and re-record it in the correct year.');
            }

            $updatePayment = $this->conn->prepare("UPDATE fee_payments SET payment_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'captured'");
            $updatePayment->bind_param('sii', $newDate, $paymentId, $this->institutionId);
            if (!$updatePayment->execute() || $updatePayment->affected_rows !== 1) {
                $updatePayment->close();
                throw new RuntimeException('Unable to update the received date.');
            }
            $updatePayment->close();

            if ($voucher) {
                $voucherId = (int)$voucher['id'];
                $updateVoucher = $this->conn->prepare("UPDATE accounting_vouchers SET voucher_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'posted'");
                $updateVoucher->bind_param('sii', $newDate, $voucherId, $this->institutionId);
                if (!$updateVoucher->execute() || $updateVoucher->affected_rows !== 1) {
                    $updateVoucher->close();
                    throw new RuntimeException('Unable to synchronize the accounting voucher date.');
                }
                $updateVoucher->close();

                $updateEntries = $this->conn->prepare("UPDATE accounting_ledger_entries SET entry_date = ? WHERE voucher_id = ? AND institution_id = ?");
                $updateEntries->bind_param('sii', $newDate, $voucherId, $this->institutionId);
                if (!$updateEntries->execute()) {
                    $updateEntries->close();
                    throw new RuntimeException('Unable to synchronize the accounting ledger date.');
                }
                $updateEntries->close();
            }

            if ($historicalIssueDate !== null) {
                $issueDetails = "Automatically set invoice #{$payment['invoice_id']} issue date to " . substr($historicalIssueDate, 0, 10) . " for corrected historical receipt dated {$newDate}. Actor user ID: {$actorUserId}.";
                if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_INVOICE_ISSUE_DATE_CORRECTED', $issueDetails)) {
                    throw new RuntimeException('Historical invoice-date audit evidence could not be recorded.');
                }
            }
            $details = "Corrected received date for payment #{$paymentId}, invoice #{$payment['invoice_id']} ({$payment['student_name']}), amount {$payment['amount']}: {$oldDate} -> {$newDate}. Actor user ID: {$actorUserId}. Reason: {$reason}";
            if (!logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_PAYMENT_DATE_CORRECTED', $details)) {
                throw new RuntimeException('Payment-date correction audit evidence could not be recorded.');
            }

            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the received-date correction.');
            return ['status' => 'success', 'message' => 'Received date corrected successfully.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Fee payment date correction failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to correct the received date. Please try again or contact an administrator.'];
        }
    }

    /**
     * Void Payment
     */
    public function voidPayment(int $paymentId, string $userEmail, int $actorUserId = 0, string $reason = '', bool $outerTransaction = false): array {
        $reason = mb_substr(trim($reason), 0, 500);
        if (!$outerTransaction) $this->conn->begin_transaction();
        try {
            $p_stmt = $this->conn->prepare("SELECT amount, invoice_id, institution_id, status, recorded_by, payment_method, payment_date FROM fee_payments WHERE id = ? AND institution_id = ? FOR UPDATE");
            $p_stmt->bind_param("ii", $paymentId, $this->institutionId);
            $p_stmt->execute();
            $payment_res = $p_stmt->get_result();
            $payment = $payment_res->fetch_assoc();
            $p_stmt->close();

            if (!$payment) throw new DomainException("Payment not found or access denied.");
            if ($payment['status'] === 'voided') throw new DomainException("This payment is already voided.");
            if ($payment['status'] !== 'captured') throw new DomainException("Only a captured payment can be voided.");
            $this->assertPaymentSourceNotReconciled($paymentId);

            $refundStmt = $this->conn->prepare("SELECT
                    COALESCE((SELECT SUM(a.amount) FROM student_admission_refund_allocations a WHERE a.institution_id = ? AND a.payment_id = ?), 0)
                    + COALESCE((SELECT SUM(r.amount) FROM student_admission_refunds r WHERE r.institution_id = ? AND r.payment_id = ? AND NOT EXISTS (SELECT 1 FROM student_admission_refund_allocations a2 WHERE a2.institution_id = r.institution_id AND a2.refund_id = r.id)), 0)");
            if (!$refundStmt) throw new RuntimeException('Unable to verify linked refunds.');
            $refundStmt->bind_param('iiii', $this->institutionId, $paymentId, $this->institutionId, $paymentId);
            $refundStmt->execute();
            $refundedAmount = (float)($refundStmt->get_result()->fetch_row()[0] ?? 0);
            $refundStmt->close();
            if ($refundedAmount > 0.009) {
                throw new DomainException('This payment has an official refund and cannot be voided. Preserve the original payment and refund records for accounting history.');
            }
            (new FinancePeriodService($this->conn, $this->institutionId))->assertDateOpen((string)$payment['payment_date']);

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

            $businessDate = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $i_stmt = $this->conn->prepare("SELECT total_amount, paid_amount, student_id, due_date, status, (due_date < ?) AS is_overdue FROM fee_invoices WHERE id = ? AND institution_id = ? FOR UPDATE");
            $i_stmt->bind_param("sii", $businessDate, $invoice_id, $this->institutionId);
            $i_stmt->execute();
            $invoice = $i_stmt->get_result()->fetch_assoc();
            $i_stmt->close();

            if (!$invoice) throw new DomainException("Associated invoice not found.");
            InvoiceStatusPolicy::assertAllowed((string)($invoice['status'] ?? ''), 'reverse_payment');

            $new_paid = max(0, (float)$invoice['paid_amount'] - $amount);
            $new_status = ($new_paid >= $invoice['total_amount']) ? 'paid' : (($new_paid > 0) ? 'partial' : (!empty($invoice['is_overdue']) ? 'overdue' : 'unpaid'));

            $upd_i = $this->conn->prepare("UPDATE fee_invoices SET paid_amount = ?, status = ? WHERE id = ? AND institution_id = ?");
            $upd_i->bind_param("dsii", $new_paid, $new_status, $invoice_id, $this->institutionId);
            if (!$upd_i->execute() || $upd_i->affected_rows !== 1) {
                $error = $upd_i->error;
                $upd_i->close();
                throw new RuntimeException('Unable to reverse the invoice payment state. ' . $error);
            }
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
                if (!$r_upd) {
                    throw new RuntimeException('Unable to prepare invoice-item payment reversal.');
                }
                foreach ($r_items as $itm) {
                    if ($r_remaining <= 0) break;
                    $reduce = min($r_remaining, (float)$itm['paid_amount']);
                    if ($reduce <= 0) continue;
                    $new_itm_paid = round((float)$itm['paid_amount'] - $reduce, 2);
                    $r_upd->bind_param("dii", $new_itm_paid, $itm['id'], $this->institutionId);
                    if (!$r_upd->execute() || $r_upd->affected_rows !== 1) {
                        $error = $r_upd->error;
                        $r_upd->close();
                        throw new RuntimeException('Unable to reverse an invoice-item payment allocation. ' . $error);
                    }
                    $r_remaining = round($r_remaining - $reduce, 2);
                }
                $r_upd->close();
            }

            $upd_p = $this->conn->prepare("UPDATE fee_payments SET status = 'voided' WHERE id = ? AND institution_id = ? AND status = 'captured'");
            $upd_p->bind_param("ii", $paymentId, $this->institutionId);
            if (!$upd_p->execute() || $upd_p->affected_rows !== 1) {
                $error = $upd_p->error;
                $upd_p->close();
                throw new RuntimeException('Unable to void the captured payment. ' . $error);
            }
            $upd_p->close();

            if (($payment['payment_method'] ?? '') === 'student_credit') {
                $applicationStmt = $this->conn->prepare("SELECT a.id,a.credit_id,a.amount,c.original_amount,c.available_amount
                    FROM student_fee_credit_applications a
                    JOIN student_fee_credits c ON c.id=a.credit_id AND c.institution_id=a.institution_id
                    WHERE a.institution_id=? AND a.fee_payment_id=? AND a.reversed_at IS NULL LIMIT 1 FOR UPDATE");
                $applicationStmt->bind_param('ii', $this->institutionId, $paymentId);
                $applicationStmt->execute();
                $application = $applicationStmt->get_result()->fetch_assoc();
                $applicationStmt->close();
                if (!$application) throw new RuntimeException('Student-credit application link is missing.');
                $restored = min((float)$application['original_amount'], (float)$application['available_amount'] + (float)$application['amount']);
                $creditStatus = $restored + 0.004 >= (float)$application['original_amount'] ? 'open' : 'partial';
                $creditId = (int)$application['credit_id'];
                $creditUpdate = $this->conn->prepare("UPDATE student_fee_credits SET available_amount=?,status=? WHERE id=? AND institution_id=?");
                $creditUpdate->bind_param('dsii', $restored, $creditStatus, $creditId, $this->institutionId);
                if (!$creditUpdate->execute() || $creditUpdate->affected_rows !== 1) throw new RuntimeException('Unable to restore the student credit.');
                $creditUpdate->close();
                $applicationId = (int)$application['id'];
                $reverseApplication = $this->conn->prepare("UPDATE student_fee_credit_applications SET reversed_at=NOW(),reversed_by=? WHERE id=? AND institution_id=? AND reversed_at IS NULL");
                $reverseApplication->bind_param('iii', $actorUserId, $applicationId, $this->institutionId);
                if (!$reverseApplication->execute() || $reverseApplication->affected_rows !== 1) throw new RuntimeException('Unable to reverse the student-credit application.');
                $reverseApplication->close();
                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_FEE_CREDIT_RESTORED', "Restored {$application['amount']} to student credit #{$creditId} after voiding payment #{$paymentId}.")) throw new RuntimeException('Credit-restoration audit evidence could not be recorded.');
            }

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

            $reasonSuffix = $reason !== '' ? ". Reason: {$reason}" : '';
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, "FEE_PAYMENT_VOID", "Voided payment ID $paymentId of amount $amount for invoice #$invoice_id (Student: $s_name){$reasonSuffix}")) {
                throw new RuntimeException('Payment reversal audit evidence could not be recorded.');
            }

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
            $daybookReason = "Voided by {$userEmail}" . ($reason !== '' ? ": {$reason}" : '');
            $daybookRes = $daybookService->voidFeePaymentVoucher($paymentId, $daybookReason, false, $actorId);
            if (isset($daybookRes['success']) && !$daybookRes['success']) {
                throw new Exception($daybookRes['message'] ?? 'Failed to void accounting voucher.');
            }
            if (!empty($daybookRes['voucher_no']) && ($daybookRes['action'] ?? '') === 'voided') {
                $daybookNotice = " (Voucher {$daybookRes['voucher_no']} voided)";
            }

            if (!$outerTransaction && !$this->conn->commit()) {
                throw new RuntimeException('Unable to commit the payment reversal.');
            }
            return ['status' => 'success', 'message' => 'Payment voided and balance adjusted successfully.' . $daybookNotice];
        } catch (DomainException $e) {
            if (!$outerTransaction) $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            if (!$outerTransaction) $this->conn->rollback();
            error_log('Fee payment void failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to void the payment. Please try again or contact an administrator.'];
        }
    }

    /** Load one immutable captured-payment receipt within the current tenant. */
    public function getPaymentReceipt(int $paymentId, ?int $studentId = null): ?array {
        if ($paymentId <= 0) return null;
        $studentScope = $studentId !== null ? ' AND p.student_id = ?' : '';
        $stmt = $this->conn->prepare("SELECT
                    p.id AS receipt_id, p.amount, p.payment_method, p.transaction_ref, p.external_reference,
                    p.payment_date, p.created_at AS recorded_at, p.notes AS payment_notes,
                    p.payer_name,p.payer_relationship,p.payer_cnic,p.payer_phone,p.payer_signature_ref,
                    i.id AS invoice_id, i.title AS invoice_title, i.consumer_number,
                    s.id AS student_id, s.name AS student_name, s.father_name, s.roll_no, s.class_name, s.shift,
                    COALESCE(t.name, d.name, 'N/A') AS program_name,
                    COALESCE(sess.name, '') AS session_name,
                    COALESCE(u.name, u.username, 'System Administrator') AS cashier_name,
                    CASE
                      WHEN a.financial_purpose = 'admission' OR fp.plan_type = 'admission' THEN 'Admission fee'
                      WHEN a.financial_purpose = 'tuition' OR fp.plan_type IN ('tuition', 'monthly', 'scholarship') THEN 'Tuition fee'
                      WHEN i.charge_scope = 'package' THEN 'Assigned package'
                      ELSE 'Other invoice'
                    END AS payment_source
                FROM fee_payments p
                JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
                JOIN students s ON s.id = p.student_id AND s.institution_id = p.institution_id
                LEFT JOIN users u ON u.id = p.recorded_by AND u.institution_id = p.institution_id
                LEFT JOIN academic_sessions sess ON sess.id = COALESCE(p.session_id, i.session_id) AND sess.institution_id = p.institution_id
                LEFT JOIN technologies t ON t.id = s.technology_id
                  AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = p.institution_id)
                LEFT JOIN departments d ON d.id = t.dept_id AND d.institution_id = p.institution_id
                LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
                LEFT JOIN fee_plans fp ON fp.id = COALESCE(a.fee_plan_id, i.fee_plan_id) AND fp.institution_id = i.institution_id
                WHERE p.id = ? AND p.institution_id = ? AND p.status = 'captured'{$studentScope}
                LIMIT 1");
        if (!$stmt) return null;
        if ($studentId !== null) {
            $stmt->bind_param('iii', $paymentId, $this->institutionId, $studentId);
        } else {
            $stmt->bind_param('ii', $paymentId, $this->institutionId);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    /**
     * Get Student Financial Ledger
     */
    public function getStudentLedger(int $studentId, ?int $sessionId = null, bool $allSessions = false): array {
        $s_stmt = $this->conn->prepare("SELECT name, class_name, roll_no, section FROM students WHERE id = ? AND institution_id = ?");
        $s_stmt->bind_param("ii", $studentId, $this->institutionId);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student not found'];

        $ledgerSessionId = $allSessions ? null : ($sessionId ?? $this->activeSessionId);
        if (!$allSessions && $ledgerSessionId === null) {
            $activeStmt = $this->conn->prepare("SELECT active_session_id FROM institutions WHERE id = ?");
            $activeStmt->bind_param('i', $this->institutionId);
            $activeStmt->execute();
            $ledgerSessionId = ($activeStmt->get_result()->fetch_assoc()['active_session_id'] ?? null);
            $activeStmt->close();
            $ledgerSessionId = $ledgerSessionId !== null ? (int)$ledgerSessionId : null;
        }

        $sessionLabel = 'All Sessions';
        if ($ledgerSessionId !== null) {
            $sessionStmt = $this->conn->prepare("SELECT name FROM academic_sessions WHERE id = ? AND institution_id = ?");
            $sessionStmt->bind_param('ii', $ledgerSessionId, $this->institutionId);
            $sessionStmt->execute();
            $sessionRow = $sessionStmt->get_result()->fetch_assoc();
            $sessionStmt->close();
            if (!$sessionRow) return ['status' => 'error', 'message' => 'Academic session not found'];
            $sessionLabel = (string)$sessionRow['name'];
        } elseif (!$allSessions) {
            return ['status' => 'error', 'message' => 'No active academic session is configured'];
        }

        $invoiceSessionSql = $ledgerSessionId !== null ? ' AND fi.session_id = ?' : '';

        $i_stmt = $this->conn->prepare("SELECT fi.id, fi.title, fi.academic_year_no, ax.name AS academic_session_name, fi.fee_plan_id, fi.fee_assignment_id, fi.installment_group_id, fi.total_amount, fi.paid_amount, GREATEST(fi.total_amount - fi.paid_amount, 0) AS balance_amount, GREATEST(COALESCE(fi.discount_amount, 0), COALESCE(it_disc.item_discount, 0)) AS discount_amount, fi.discount_reason, fi.due_date, fi.status, COALESCE(fi.issued_at, fi.created_at) AS issue_date, (SELECT MAX(COALESCE(fp_last.payment_date, DATE(fp_last.created_at))) FROM fee_payments fp_last WHERE fp_last.invoice_id = fi.id AND fp_last.institution_id = fi.institution_id AND fp_last.status = 'captured') AS received_date, fi.created_at, EXISTS (SELECT 1 FROM fee_invoice_items linked_item WHERE linked_item.institution_id = fi.institution_id AND linked_item.invoice_id = fi.id AND linked_item.fee_assignment_id IS NOT NULL) AS has_assignment_item FROM fee_invoices fi LEFT JOIN academic_sessions ax ON ax.id = fi.session_id AND ax.institution_id = fi.institution_id LEFT JOIN (SELECT invoice_id, SUM(discount_amount) as item_discount FROM fee_invoice_items WHERE institution_id = ? GROUP BY invoice_id) it_disc ON it_disc.invoice_id = fi.id WHERE fi.student_id = ? AND fi.institution_id = ?{$invoiceSessionSql} ORDER BY COALESCE(fi.academic_year_no, 99), COALESCE(fi.issued_at, fi.created_at), fi.id");

        if ($ledgerSessionId !== null) {
            $i_stmt->bind_param("iiii", $this->institutionId, $studentId, $this->institutionId, $ledgerSessionId);
        } else {
            $i_stmt->bind_param("iii", $this->institutionId, $studentId, $this->institutionId);
        }
        $i_stmt->execute();
        $invoices = [];
        $total_billed = 0;
        $total_paid = 0;
        $total_discount = 0;
        $standaloneDiscount = 0.0;
        $total_balance = 0;
        $ledger_sections = [
            'package' => ['label' => 'Fee Package', 'count' => 0, 'total_amount' => 0.0, 'paid_amount' => 0.0, 'balance' => 0.0],
            'standalone' => ['label' => 'Other Charges', 'count' => 0, 'total_amount' => 0.0, 'paid_amount' => 0.0, 'balance' => 0.0],
        ];

        $res = $i_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $isTerminal = in_array((string)($row['status'] ?? ''), ['cancelled', 'exempted'], true);
            $isLegacyPackage = (bool)preg_match(
                '/^\d+(?:st|nd|rd|th)\s+Year\s*-\s*(?:Admission\s*&\s*Tuition(?:\s+Fee)?|Fee\s+Package|(?:\d+(?:st|nd|rd|th)\s+)?Installment|Outstanding\s+Package\s+Balance)$/i',
                trim((string)($row['title'] ?? ''))
            );
            $section = (!empty($row['fee_assignment_id']) || !empty($row['installment_group_id']) || !empty($row['has_assignment_item']) || $isLegacyPackage)
                ? 'package'
                : 'standalone';
            $row['ledger_section'] = $section;
            $row['is_terminal_history'] = $isTerminal;
            $invoices[] = $row;
            $ledger_sections[$section]['count']++;
            if (!$isTerminal) {
                $total_billed += $row['total_amount'];
                $total_paid += $row['paid_amount'];
                $total_discount += ($row['discount_amount'] ?? 0);
                if ($section === 'standalone') $standaloneDiscount += (float)($row['discount_amount'] ?? 0);
                $total_balance += $row['balance_amount'];
                $ledger_sections[$section]['total_amount'] += (float)$row['total_amount'];
                $ledger_sections[$section]['paid_amount'] += (float)$row['paid_amount'];
                $ledger_sections[$section]['balance'] += (float)$row['balance_amount'];
            }
        }
        $i_stmt->close();

        $contractStmt = $this->conn->prepare("SELECT COUNT(*) AS contract_count,
                    COALESCE(SUM(a.contract_net_amount), 0) AS contract_total,
                    COALESCE(SUM(a.contract_discount_amount), 0) AS contract_discount,
                    COALESCE(SUM((SELECT COALESCE(SUM(i2.paid_amount), 0) FROM fee_invoices i2
                        WHERE i2.institution_id = a.institution_id
                          AND i2.fee_assignment_id = a.id
                          AND i2.status NOT IN ('cancelled','exempted'))
                        + (SELECT COALESCE(SUM(fii2.paid_amount), 0)
                           FROM fee_invoice_items fii2
                           JOIN fee_invoices legacy2
                             ON legacy2.id = fii2.invoice_id AND legacy2.institution_id = fii2.institution_id
                           WHERE fii2.institution_id = a.institution_id
                             AND fii2.fee_assignment_id = a.id
                             AND legacy2.fee_assignment_id IS NULL
                             AND legacy2.status NOT IN ('cancelled','exempted'))), 0) AS contract_paid
                FROM student_fee_plan_assignments a
                WHERE a.institution_id = ? AND a.student_id = ? AND a.status = 'active'
                  AND a.contract_net_amount IS NOT NULL" . ($ledgerSessionId !== null ? " AND a.session_id = ?" : ''));
        if ($ledgerSessionId !== null) {
            $contractStmt->bind_param('iii', $this->institutionId, $studentId, $ledgerSessionId);
        } else {
            $contractStmt->bind_param('ii', $this->institutionId, $studentId);
        }
        $contractStmt->execute();
        $contract = $contractStmt->get_result()->fetch_assoc() ?: [];
        $contractStmt->close();
        if ((int)($contract['contract_count'] ?? 0) > 0) {
            $ledger_sections['package']['count'] = (int)$contract['contract_count'];
            $ledger_sections['package']['total_amount'] = round((float)$contract['contract_total'], 2);
            $ledger_sections['package']['paid_amount'] = round((float)$contract['contract_paid'], 2);
            $ledger_sections['package']['balance'] = round(max(0, $ledger_sections['package']['total_amount'] - $ledger_sections['package']['paid_amount']), 2);
            $total_billed = $ledger_sections['package']['total_amount'] + $ledger_sections['standalone']['total_amount'];
            $total_paid = $ledger_sections['package']['paid_amount'] + $ledger_sections['standalone']['paid_amount'];
            $total_discount = round((float)$contract['contract_discount'] + $standaloneDiscount, 2);
            $total_balance = $ledger_sections['package']['balance'] + $ledger_sections['standalone']['balance'];
        }

        $arrangements = [];
        $arrangementStmt = $this->conn->prepare("SELECT
                    a.id AS assignment_id, a.fee_plan_id, fp.name AS plan_name, fp.plan_type,
                    a.billing_mode, a.installment_count, a.first_installment_amount,
                    a.second_installment_amount, a.recurring_amount, a.interval_months, a.promise_due_date,
                    a.arrangement_notes,
                    a.contract_gross_amount, a.contract_discount_amount, a.contract_net_amount,
                    a.next_installment_no, a.next_due_date,
                    COALESCE((SELECT SUM(fi.total_amount) FROM fee_invoices fi
                        WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                          AND fi.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.amount - fii.discount_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS issued_total,
                    COALESCE((SELECT SUM(fi.paid_amount) FROM fee_invoices fi
                        WHERE fi.institution_id = a.institution_id AND fi.fee_assignment_id = a.id
                          AND fi.status NOT IN ('cancelled','exempted')), 0)
                    + COALESCE((SELECT SUM(fii.paid_amount)
                        FROM fee_invoice_items fii
                        JOIN fee_invoices legacy ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                        WHERE fii.institution_id = a.institution_id AND fii.fee_assignment_id = a.id
                          AND legacy.fee_assignment_id IS NULL
                          AND legacy.status NOT IN ('cancelled','exempted')), 0) AS paid_total
                FROM student_fee_plan_assignments a
                JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
                WHERE a.institution_id = ? AND a.student_id = ? AND a.status = 'active'
                  AND a.contract_net_amount IS NOT NULL"
                . ($ledgerSessionId !== null ? " AND a.session_id = ?" : '')
                . " ORDER BY a.id");
        if ($arrangementStmt) {
            if ($ledgerSessionId !== null) {
                $arrangementStmt->bind_param('iii', $this->institutionId, $studentId, $ledgerSessionId);
            } else {
                $arrangementStmt->bind_param('ii', $this->institutionId, $studentId);
            }
            $arrangementStmt->execute();
            $arrangementRows = $arrangementStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $arrangementStmt->close();
            foreach ($arrangementRows as $row) {
                $contractNet = round((float)$row['contract_net_amount'], 2);
                $issuedTotal = round((float)$row['issued_total'], 2);
                $paidTotal = round((float)$row['paid_total'], 2);
                $unbilled = round(max(0, $contractNet - $issuedTotal), 2);
                $nextAmount = 0.0;
                if ($unbilled > 0 && !empty($row['next_installment_no'])) {
                    $nextAmount = (string)$row['billing_mode'] === 'deferred'
                        ? $unbilled
                        : round(min($unbilled, max(0.01, (float)(
                            ((int)$row['next_installment_no'] === 2 && $row['second_installment_amount'] !== null
                                ? $row['second_installment_amount'] : $row['recurring_amount']) ?: $unbilled))), 2);
                }
                $row['issued_total'] = $issuedTotal;
                $row['paid_total'] = $paidTotal;
                $row['contract_balance'] = round(max(0, $contractNet - $paidTotal), 2);
                $row['unbilled_balance'] = $unbilled;
                $row['next_charge_amount'] = $nextAmount;
                $arrangements[] = $row;
            }
        }

        foreach ($ledger_sections as &$sectionTotals) {
            $sectionTotals['total_amount'] = round($sectionTotals['total_amount'], 2);
            $sectionTotals['paid_amount'] = round($sectionTotals['paid_amount'], 2);
            $sectionTotals['balance'] = round($sectionTotals['balance'], 2);
        }
        unset($sectionTotals);

        $paymentSessionSql = $ledgerSessionId !== null ? ' AND i.session_id = ?' : '';
        $p_stmt = $this->conn->prepare("SELECT p.*, i.title AS invoice_title, i.academic_year_no, ax.name AS academic_session_name, COALESCE(i.issued_at, i.created_at) AS invoice_issue_date, i.due_date AS invoice_due_date,
                                         sca.credit_id AS student_credit_id,sfc.source_type AS student_credit_source_type,
                                         COALESCE(er.receipt_code,sp.external_reference,sfc.source_reference) AS emergency_receipt_code,
                                         COALESCE(er.received_date,sp.original_paid_date) AS emergency_received_date,
                                         sfc.original_amount AS emergency_original_amount,
                                         CASE
                                           WHEN a.financial_purpose = 'admission' OR fp.plan_type = 'admission' THEN 'Admission fee'
                                           WHEN a.financial_purpose = 'tuition' OR fp.plan_type IN ('tuition', 'monthly', 'scholarship') THEN 'Tuition fee'
                                           WHEN i.charge_scope = 'package' THEN 'Assigned package'
                                           ELSE 'Other invoice'
                                         END AS payment_source
                                  FROM fee_payments p
                                  JOIN fee_invoices i ON p.invoice_id = i.id AND i.institution_id = p.institution_id
                                  LEFT JOIN academic_sessions ax ON ax.id = i.session_id AND ax.institution_id = i.institution_id
                                  LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
                                  LEFT JOIN fee_plans fp ON fp.id = COALESCE(a.fee_plan_id, i.fee_plan_id) AND fp.institution_id = i.institution_id
                                  LEFT JOIN student_fee_credit_applications sca ON sca.fee_payment_id = p.id AND sca.institution_id = p.institution_id AND sca.reversed_at IS NULL
                                  LEFT JOIN student_fee_credits sfc ON sfc.id = sca.credit_id AND sfc.institution_id = p.institution_id
                                  LEFT JOIN emergency_receipts er ON er.id = sfc.emergency_receipt_id AND er.institution_id = p.institution_id
                                  LEFT JOIN fee_payment_suspense sp ON sfc.source_type='bank_suspense' AND sp.id=sfc.source_id AND sp.institution_id=p.institution_id
                                  WHERE i.student_id = ? AND p.institution_id = ? AND p.status = 'captured'{$paymentSessionSql}
                                  ORDER BY p.payment_date DESC");
        if ($ledgerSessionId !== null) {
            $p_stmt->bind_param("iii", $studentId, $this->institutionId, $ledgerSessionId);
        } else {
            $p_stmt->bind_param("ii", $studentId, $this->institutionId);
        }
        $p_stmt->execute();
        $payments = [];
        $capturedByInvoice = [];
        $res_p = $p_stmt->get_result();
        while ($p = $res_p->fetch_assoc()) {
            $p['is_snapshot'] = false;
            $payments[] = $p;
            $invoiceId = (int)$p['invoice_id'];
            $capturedByInvoice[$invoiceId] = ($capturedByInvoice[$invoiceId] ?? 0.0) + (float)$p['amount'];
        }
        $p_stmt->close();

        foreach ($invoices as $invoice) {
            if (!empty($invoice['is_terminal_history'])) continue;
            $invoiceId = (int)$invoice['id'];
            $unrecordedPaid = round((float)$invoice['paid_amount'] - ($capturedByInvoice[$invoiceId] ?? 0.0), 2);
            if ($unrecordedPaid <= 0.009) continue;
            $payments[] = [
                'id' => null,
                'invoice_id' => $invoiceId,
                'amount' => $unrecordedPaid,
                'payment_method' => 'legacy',
                'payment_date' => (string)$invoice['created_at'],
                'invoice_issue_date' => (string)$invoice['issue_date'],
                'invoice_due_date' => (string)$invoice['due_date'],
                'status' => 'captured',
                'notes' => 'Historical paid balance; original transaction details are unavailable.',
                'invoice_title' => (string)$invoice['title'],
                'payment_source' => 'Imported / legacy payment snapshot',
                'is_snapshot' => true,
            ];
        }
        usort($payments, static fn(array $a, array $b): int =>
            strcmp((string)($b['payment_date'] ?? ''), (string)($a['payment_date'] ?? ''))
        );
        $payments = (new FeeCollectionReconciliationService($this->conn, $this->institutionId))
            ->applyToLedgerPayments($studentId, $ledgerSessionId, $payments);

        return [
            'status' => 'success',
            'student' => $student,
            'session_scope' => [
                'id' => $ledgerSessionId,
                'label' => $sessionLabel,
                'all_sessions' => $allSessions,
            ],
            'summary' => [
                'total_billed' => $total_billed,
                'total_paid' => $total_paid,
                'total_discount' => $total_discount,
                'balance' => $total_balance,
                'ledger_sections' => $ledger_sections
            ],
            'history' => $invoices,
            'payments' => $payments,
            'package_arrangements' => $arrangements,
        ];
    }
}
