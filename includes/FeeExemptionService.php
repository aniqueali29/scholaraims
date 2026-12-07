<?php

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/FeeConcessionService.php';
require_once __DIR__ . '/RolePermissionCatalog.php';
require_once __DIR__ . '/email_service.php';

final class FeeExemptionService {
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private ?int $activeSessionId = null
    ) {}

    public function findActiveStudentByRoll(string $rollNo, int $sessionId): ?array {
        $rollNo = mb_substr(trim($rollNo), 0, 60);
        if ($rollNo === '' || $sessionId <= 0) return null;
        $stmt = $this->conn->prepare("SELECT s.id AS student_id, s.name AS student_name,
                a.id AS admission_id, s.roll_no
            FROM students s
            JOIN student_admissions a ON a.student_id=s.id AND a.institution_id=s.institution_id
                AND a.academic_session_id=? AND a.status='active'
            WHERE s.institution_id=? AND s.session_id=? AND s.roll_no=?
            ORDER BY a.id DESC LIMIT 1");
        $stmt->bind_param('iiis', $sessionId, $this->institutionId, $sessionId, $rollNo);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $student;
    }

    /** Read-only concession state for one tenant-scoped student admission. */
    public function getStudentConcessionOverview(int $studentId, int $admissionId, int $sessionId): array {
        if ($studentId <= 0 || $admissionId <= 0 || $sessionId <= 0) return [];
        $admission = $this->conn->prepare('SELECT concession_type FROM student_admissions WHERE id = ? AND student_id = ? AND academic_session_id = ? AND institution_id = ? LIMIT 1');
        $admission->bind_param('iiii', $admissionId, $studentId, $sessionId, $this->institutionId);
        $admission->execute();
        $row = $admission->get_result()->fetch_assoc();
        $admission->close();
        if (!$row) return [];
        $stmt = $this->conn->prepare('SELECT id, status, requested_concession_type, previous_concession_type, requested_fee_scope, adjustment_mode, reason, authority_reference, external_reference, requested_by_user_id, requested_at, approved_at, rejected_at, rejection_reason, cancelled_at, cancellation_reason FROM fee_exemptions WHERE institution_id = ? AND session_id = ? AND student_id = ? AND admission_id = ? ORDER BY id DESC LIMIT 20');
        $stmt->bind_param('iiii', $this->institutionId, $sessionId, $studentId, $admissionId);
        $stmt->execute();
        $requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return ['current_type' => trim((string)($row['concession_type'] ?? 'None')) ?: 'None', 'requests' => $requests,
            'has_pending' => (bool)array_filter($requests, static fn(array $request): bool => $request['status'] === 'pending'),
            'has_approved' => (bool)array_filter($requests, static fn(array $request): bool => $request['status'] === 'approved')];
    }

    /** Estimate standard concession impact; request() and approve() remain authoritative. */
    public function previewStandardConcession(int $studentId, int $admissionId, int $sessionId, string $type, string $scope): array {
        if (!in_array($type, ['Quarter', 'Half', 'Full', 'Exempted'], true)) return ['status' => 'error', 'message' => 'Select a valid concession.'];
        if ($type === 'Exempted' && !in_array($scope, ['admission', 'tuition', 'both'], true)) return ['status' => 'error', 'message' => 'Select the exemption scope.'];
        $overview = $this->getStudentConcessionOverview($studentId, $admissionId, $sessionId);
        if (!$overview) return ['status' => 'error', 'message' => 'Student admission was not found in the active session.'];
        $scope = $this->normalizeFeeScope($type, $scope);
        $rate = match ($type) { 'Quarter' => .25, 'Half' => .5, 'Full' => .75, default => 1.0 };
        $stmt = $this->conn->prepare("SELECT i.total_amount, i.discount_amount, i.paid_amount, i.status, i.late_fee_applied, i.late_fee_amount,
                fp.plan_type, a.financial_purpose AS assignment_purpose,
                EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id=i.institution_id AND fii.invoice_id=i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id=i.institution_id AND fii.invoice_id=i.id AND fii.category_type='admission') AS has_admission_items,
                (SELECT COUNT(*) FROM fee_payments p WHERE p.invoice_id=i.id AND p.institution_id=i.institution_id) AS payment_count
            FROM fee_invoices i
            LEFT JOIN fee_plans fp ON fp.id=i.fee_plan_id AND fp.institution_id=i.institution_id
            LEFT JOIN student_fee_plan_assignments a ON a.id=i.fee_assignment_id AND a.institution_id=i.institution_id
            WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.status<>'cancelled'");
        $stmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        $stmt->execute();
        $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $count = 0; $discount = 0.0; $paid = 0; $late = 0;
        foreach ($invoices as $invoice) {
            $item = $this->concessionInvoiceEligibility($invoice, $type, $scope);
            if (!$item['targeted']) continue;
            if ($item['has_payment']) { $paid++; continue; }
            if ($item['has_late_fee']) { $late++; continue; }
            if ($item['gross'] > 0) { $count++; $discount += round($item['gross'] * $rate, 2); }
        }
        $discountCheck = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
            WHERE institution_id=? AND session_id=? AND admission_id=? AND student_id=?
              AND status='active' AND (discount_policy_id IS NOT NULL OR contract_discount_amount > 0.009)
              AND " . $this->feeScopeSql($scope) . " LIMIT 1");
        $discountCheck->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $discountCheck->execute();
        $hasContractDiscount = (bool)$discountCheck->get_result()->fetch_assoc();
        $discountCheck->close();
        return ['status' => 'success', 'type' => $type, 'scope' => $scope, 'rate' => $rate,
            'invoice_count' => $count, 'estimated_invoice_discount' => round($discount, 2),
            'paid_invoice_count' => $paid, 'late_invoice_count' => $late, 'has_contract_discount' => $hasContractDiscount,
            'can_request' => !$paid && !$late && !$hasContractDiscount && empty($overview['has_pending']) && empty($overview['has_approved'])
                && ($overview['current_type'] ?? 'None') === 'None'];
    }

    /** Preview a tuition-only amendment. Paid invoices are immutable. */
    public function previewFutureAmendment(int $studentId, int $admissionId, int $sessionId, string $targetType): array {
        try {
            return $this->futureAmendmentState($studentId, $admissionId, $sessionId, $targetType, false);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /** Preview the controlled correction for a missed 10% lump-sum tuition discount. */
    public function previewPaidLumpSum10(int $studentId, int $admissionId, int $sessionId): array {
        try {
            return $this->paidLumpSum10State($studentId, $admissionId, $sessionId, false);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function paidLumpSum10State(int $studentId, int $admissionId, int $sessionId, bool $lock, bool $ignorePending = false): array {
        $overview = $this->getStudentConcessionOverview($studentId, $admissionId, $sessionId);
        if (!$overview || ($overview['current_type'] ?? 'None') !== 'None' || !empty($overview['has_approved'])) {
            throw new DomainException('The 10% lump-sum correction is only available when no concession is already approved.');
        }
        if (!$ignorePending && !empty($overview['has_pending'])) {
            throw new DomainException('A concession request is already awaiting approval.');
        }
        $stmt = $this->conn->prepare("SELECT * FROM student_fee_plan_assignments
            WHERE institution_id=? AND session_id=? AND admission_id=? AND student_id=?
              AND financial_purpose='tuition' AND status='active'" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($assignments) !== 1 || $assignments[0]['contract_gross_amount'] === null) {
            throw new DomainException('This tuition contract needs individual finance review.');
        }
        $assignment = $assignments[0];
        if (($assignment['billing_mode'] ?? '') !== 'installments') {
            throw new DomainException('The 10% paid correction currently requires an installment tuition contract.');
        }
        if ($assignment['discount_policy_id'] !== null || (float)$assignment['contract_discount_amount'] > .009) {
            throw new DomainException('This tuition contract already has a discount.');
        }

        $assignmentId = (int)$assignment['id'];
        $invoiceStmt = $this->conn->prepare("SELECT i.id,i.fee_assignment_id,i.total_amount,i.discount_amount,i.paid_amount,i.status,
                (SELECT COUNT(*) FROM fee_payments p WHERE p.institution_id=i.institution_id AND p.invoice_id=i.id) payment_count
            FROM fee_invoices i
            WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.status<>'cancelled'" . ($lock ? ' FOR UPDATE' : ''));
        $invoiceStmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        $invoiceStmt->execute();
        $invoices = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $invoiceStmt->close();
        $paidKept = 0.0;
        $paidInvoiceIds = [];
        foreach ($invoices as $invoice) {
            if ($invoice['fee_assignment_id'] === null) {
                $items = $this->conn->prepare('SELECT 1 FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? AND fee_assignment_id=? LIMIT 1');
                $items->bind_param('iii', $this->institutionId, $invoice['id'], $assignmentId);
                $items->execute();
                $hasItems = (bool)$items->get_result()->fetch_assoc();
                $items->close();
                if ($hasItems) throw new DomainException('A mixed tuition invoice needs individual finance review.');
                continue;
            }
            if ((int)$invoice['fee_assignment_id'] !== $assignmentId) continue;
            if ((float)$invoice['discount_amount'] > .009) {
                throw new DomainException('An issued tuition invoice already has a discount.');
            }
            $hasPayment = (float)$invoice['paid_amount'] > .009 || (int)$invoice['payment_count'] > 0
                || in_array($invoice['status'], ['paid', 'partial'], true);
            if (!$hasPayment) {
                throw new DomainException('An unpaid tuition invoice is already issued and needs individual finance review.');
            }
            if (abs((float)$invoice['paid_amount'] - (float)$invoice['total_amount']) > .02 || $invoice['status'] !== 'paid') {
                throw new DomainException('A partially paid tuition invoice needs individual finance review.');
            }
            $paidKept += (float)$invoice['total_amount'];
            $paidInvoiceIds[] = (int)$invoice['id'];
        }
        if (!$paidInvoiceIds) throw new DomainException('No settled tuition payment was found for this correction.');

        $gross = round((float)$assignment['contract_gross_amount'], 2);
        $contractAfter = round($gross * .90, 2);
        if ($paidKept > $contractAfter + .009) {
            throw new DomainException('Payments exceed the corrected tuition contract; use the refund or credit workflow.');
        }
        $unissuedBefore = round((float)$assignment['contract_net_amount'] - $paidKept, 2);
        $unissuedAfter = round($contractAfter - $paidKept, 2);
        if ($unissuedBefore < -.009 || $unissuedAfter < -.009) throw new DomainException('The tuition contract does not reconcile with its payments.');
        $nextNo = (int)$assignment['next_installment_no'];
        $remainingCount = max(0, (int)$assignment['installment_count'] - $nextNo + 1);
        if ($unissuedAfter > .009 && $remainingCount === 0) throw new DomainException('The installment schedule is exhausted while tuition remains due.');
        return ['status'=>'success', 'assignment'=>$assignment, 'paid_kept'=>round($paidKept, 2),
            'paid_invoice_ids'=>$paidInvoiceIds, 'contract_before'=>(float)$assignment['contract_net_amount'],
            'contract_after'=>$contractAfter, 'discount'=>round($gross - $contractAfter, 2),
            'unissued_before'=>$unissuedBefore, 'unissued_after'=>$unissuedAfter,
            'future_count'=>$remainingCount, 'future_installment'=>$remainingCount ? round($unissuedAfter / $remainingCount, 2) : 0.0];
    }

    /** Apply the approved 10% correction without rewriting captured invoices or payments. */
    private function approvePaidLumpSum10(array $request, int $actorUserId, string $actorEmail): array {
        $studentId = (int)$request['student_id'];
        $sessionId = (int)$request['session_id'];
        $admissionId = (int)$request['admission_id'];
        $exemptionId = (int)$request['id'];
        $state = $this->paidLumpSum10State($studentId, $admissionId, $sessionId, true, true);
        $assignment = $state['assignment'];
        $snapshot = json_encode([
            'source'=>'fee_exemption', 'exemption_id'=>$exemptionId,
            'authority_reference'=>(string)$request['authority_reference'],
            'concession_type'=>'LumpSum10', 'fee_scope'=>'tuition', 'rate'=>.10,
            'adjustment_mode'=>'paid_lump_sum_10', 'paid_invoices_preserved'=>true,
            'paid_invoice_ids'=>$state['paid_invoice_ids'], 'approved_by_user_id'=>$actorUserId,
            'approved_at'=>(new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        ], JSON_UNESCAPED_SLASHES);
        if ($snapshot === false) throw new RuntimeException('Unable to save the lump-sum correction snapshot.');

        $nextNo = (int)$assignment['next_installment_no'];
        $scheduled = (float)$state['future_installment'];
        $first = $nextNo <= 1 && $state['future_count'] > 0 ? $scheduled : $assignment['first_installment_amount'];
        $second = $nextNo <= 2 && $state['future_count'] > 0 ? $scheduled : $assignment['second_installment_amount'];
        $recurring = $state['future_count'] > 0 ? $scheduled : $assignment['recurring_amount'];
        $assignmentId = (int)$assignment['id'];
        $update = $this->conn->prepare("UPDATE student_fee_plan_assignments
            SET contract_discount_amount=?,contract_net_amount=?,discount_policy_id=NULL,discount_policy_snapshot=?,
                first_installment_amount=?,second_installment_amount=?,recurring_amount=?
            WHERE id=? AND institution_id=? AND student_id=? AND session_id=? AND admission_id=?
              AND financial_purpose='tuition' AND status='active'");
        $update->bind_param('ddsdddiiiii', $state['discount'], $state['contract_after'], $snapshot,
            $first, $second, $recurring, $assignmentId, $this->institutionId, $studentId, $sessionId, $admissionId);
        if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to update the tuition contract.');
        $update->close();

        $admission = $this->conn->prepare("UPDATE student_admissions SET concession_type='LumpSum10',updated_by_user_id=?
            WHERE id=? AND institution_id=? AND student_id=? AND academic_session_id=?");
        $admission->bind_param('iiiii', $actorUserId, $admissionId, $this->institutionId, $studentId, $sessionId);
        if (!$admission->execute() || $admission->affected_rows !== 1) throw new RuntimeException('Unable to update the admission discount label.');
        $admission->close();

        $resultSnapshot = json_encode([
            'contract_gross'=>$assignment['contract_gross_amount'], 'contract_before'=>$state['contract_before'], 'contract_after'=>$state['contract_after'],
            'contract_discount'=>$state['discount'], 'paid_kept'=>$state['paid_kept'],
            'unissued_before'=>$state['unissued_before'], 'unissued_after'=>$state['unissued_after'],
            'paid_invoice_ids'=>$state['paid_invoice_ids'],
        ], JSON_UNESCAPED_SLASHES);
        if ($resultSnapshot === false) throw new RuntimeException('Unable to preserve the lump-sum correction result.');
        $done = $this->conn->prepare("UPDATE fee_exemptions SET status='approved',approved_by_user_id=?,approved_at=NOW(),amendment_snapshot=?
            WHERE id=? AND institution_id=? AND status='pending'");
        $done->bind_param('isii', $actorUserId, $resultSnapshot, $exemptionId, $this->institutionId);
        if (!$done->execute() || $done->affected_rows !== 1) throw new RuntimeException('The correction request changed during approval.');
        $done->close();
        (new AdmissionPaymentGateService($this->conn, $this->institutionId))->reconcile($studentId, $actorUserId, $actorEmail);
        $this->recordAudit('FEE_EXEMPTION_APPROVED', $exemptionId, $studentId, $actorUserId, $actorEmail,
            'Approved 10% lump-sum tuition correction; captured invoices and payments preserved.', [
                'adjustment_mode'=>'paid_lump_sum_10', 'discount_applied'=>$state['discount'],
                'contract_before'=>$state['contract_before'], 'contract_after'=>$state['contract_after'],
                'paid_invoice_ids'=>$state['paid_invoice_ids'], 'request_number'=>$request['authority_reference'],
            ]);
        $emails = $this->stageDecisionEmails($request, 'approved');
        if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the lump-sum correction.');
        foreach ($emails as $index => $delivery) $emails[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
        return ['status'=>'success', 'message'=>'10% lump-sum tuition correction approved. Paid records were preserved and the remaining tuition is Rs. ' . number_format((float)$state['unissued_after'], 2) . '.',
            'email_delivery'=>$emails[0] ?? null, 'email_deliveries'=>$emails];
    }

    /** A paid one-time tuition contract can only be reversed by a new receivable. */
    public function previewSettledRemoval(int $studentId, int $admissionId, int $sessionId): array {
        try {
            return $this->settledRemovalState($studentId, $admissionId, $sessionId, false);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function settledRemovalState(int $studentId, int $admissionId, int $sessionId, bool $lock, bool $ignorePending = false): array {
        $overview = $this->getStudentConcessionOverview($studentId, $admissionId, $sessionId);
        $type = (string)($overview['current_type'] ?? 'None');
        $rate = match ($type) { 'Quarter' => .25, 'Half' => .5, 'Full' => .75, default => 0.0 };
        if (!$overview || $rate === 0.0) throw new DomainException('No reversible tuition concession is recorded for this admission.');
        if (!$ignorePending && !empty($overview['has_pending'])) throw new DomainException('A concession request is already awaiting approval.');
        $admissionFees = $this->conn->prepare("SELECT COALESCE(SUM(contract_discount_amount),0) AS discount_amount FROM student_fee_plan_assignments WHERE institution_id=? AND session_id=? AND admission_id=? AND student_id=? AND financial_purpose='admission' AND status='active'");
        $admissionFees->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $admissionFees->execute();
        $admissionDiscount = (float)($admissionFees->get_result()->fetch_assoc()['discount_amount'] ?? 0);
        $admissionFees->close();
        if ($admissionDiscount > .009) throw new DomainException('This concession also affects admission fees and needs individual finance review.');
        $stmt = $this->conn->prepare("SELECT * FROM student_fee_plan_assignments WHERE institution_id=? AND session_id=? AND admission_id=? AND student_id=? AND financial_purpose='tuition' AND status='active'" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($assignments) !== 1) throw new DomainException('This tuition contract needs individual finance review.');
        $assignment = $assignments[0];
        $gross = round((float)$assignment['contract_gross_amount'], 2);
        $discount = round((float)$assignment['contract_discount_amount'], 2);
        $net = round((float)$assignment['contract_net_amount'], 2);
        if ($assignment['billing_mode'] !== 'one_time' || $gross <= 0 || abs($discount - round($gross * $rate, 2)) > .02
            || abs($gross - $discount - $net) > .02 || !empty($assignment['discount_policy_id'])) {
            throw new DomainException('This tuition contract needs individual finance review.');
        }
        $snapshot = json_decode((string)($assignment['discount_policy_snapshot'] ?? ''), true);
        if (is_array($snapshot) && !in_array((string)($snapshot['source'] ?? ''), ['fee_exemption', ''], true)) {
            throw new DomainException('A separate payment discount needs individual finance review.');
        }
        $assignmentId = (int)$assignment['id'];
        $stmt = $this->conn->prepare("SELECT i.id,i.status,i.total_amount,i.paid_amount,
                COALESCE(SUM(CASE WHEN fii.fee_assignment_id=? THEN fii.amount ELSE 0 END),0) item_gross,
                COALESCE(SUM(CASE WHEN fii.fee_assignment_id=? THEN fii.discount_amount ELSE 0 END),0) item_discount
            FROM fee_invoices i LEFT JOIN fee_invoice_items fii ON fii.invoice_id=i.id AND fii.institution_id=i.institution_id
            WHERE i.institution_id=? AND i.session_id=? AND i.student_id=? AND i.status<>'cancelled'
              AND (i.fee_assignment_id=? OR EXISTS (SELECT 1 FROM fee_invoice_items linked WHERE linked.institution_id=i.institution_id AND linked.invoice_id=i.id AND linked.fee_assignment_id=?))
            GROUP BY i.id" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iiiiiii', $assignmentId, $assignmentId, $this->institutionId, $sessionId, $studentId, $assignmentId, $assignmentId);
        $stmt->execute();
        $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $issuedGross = 0.0; $issuedDiscount = 0.0;
        foreach ($invoices as $invoice) {
            if ($invoice['status'] !== 'paid' || (float)$invoice['paid_amount'] + .009 < (float)$invoice['total_amount']) {
                throw new DomainException('An unpaid or partially paid tuition invoice needs individual finance review.');
            }
            $issuedGross += (float)$invoice['item_gross'];
            $issuedDiscount += (float)$invoice['item_discount'];
        }
        if (!$invoices || abs($issuedGross - $gross) > .02 || abs($issuedDiscount - $discount) > .02) {
            throw new DomainException('The paid tuition invoice items do not reconcile with the contract.');
        }
        return ['status'=>'success', 'previous_type'=>$type, 'assignment'=>$assignment,
            'paid_invoice_ids'=>array_map(static fn(array $row): int => (int)$row['id'], $invoices),
            'gross'=>$gross, 'paid_tuition'=>$net, 'additional_due'=>$discount];
    }

    private function approveSettledRemoval(array $request, int $actorUserId, string $actorEmail): array {
        $studentId = (int)$request['student_id'];
        $sessionId = (int)$request['session_id'];
        $admissionId = (int)$request['admission_id'];
        $state = $this->settledRemovalState($studentId, $admissionId, $sessionId, true, true);
        if ($state['previous_type'] !== (string)$request['previous_concession_type']) {
            throw new DomainException('The concession changed after this removal was requested.');
        }
        $assignment = $state['assignment'];
        $assignmentId = (int)$assignment['id'];
        $requestId = (int)$request['id'];
        $gross = (float)$state['gross'];
        $snapshot = json_encode(['source'=>'fee_exemption', 'adjustment_mode'=>'settled_reversal',
            'exemption_id'=>$requestId, 'previous_type'=>$state['previous_type'], 'concession_type'=>'None',
            'paid_invoice_ids'=>$state['paid_invoice_ids'], 'approved_by_user_id'=>$actorUserId], JSON_UNESCAPED_SLASHES);
        if ($snapshot === false) throw new RuntimeException('Unable to save the concession removal snapshot.');
        $update = $this->conn->prepare('UPDATE student_fee_plan_assignments SET contract_discount_amount=0,contract_net_amount=?,discount_policy_id=NULL,discount_policy_snapshot=? WHERE id=? AND institution_id=? AND student_id=? AND session_id=? AND status=\'active\'');
        $update->bind_param('dsiiii', $gross, $snapshot, $assignmentId, $this->institutionId, $studentId, $sessionId);
        if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to update the tuition contract.');
        $update->close();
        $admission = $this->conn->prepare("UPDATE student_admissions SET concession_type='None',updated_by_user_id=? WHERE id=? AND institution_id=? AND student_id=? AND academic_session_id=?");
        $admission->bind_param('iiiii', $actorUserId, $admissionId, $this->institutionId, $studentId, $sessionId);
        if (!$admission->execute() || $admission->affected_rows !== 1) throw new RuntimeException('Unable to update the admission concession.');
        $admission->close();
        require_once __DIR__ . '/FeeInvoiceService.php';
        $dueDate = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->modify('+10 days')->format('Y-m-d');
        $invoice = (new FeeInvoiceService($this->conn, $this->institutionId, $sessionId))->createInvoice(
            $studentId, 'Tuition concession reversal ' . $request['authority_reference'], 0.0, $dueDate,
            (int)$assignment['fee_plan_id'], $actorUserId, $actorEmail, [], null, true, null,
            !empty($assignment['academic_year_no']) ? (int)$assignment['academic_year_no'] : null,
            0.0, null, ['assignment_id'=>$assignmentId, 'billing_period_key'=>'concession-reversal:' . $requestId,
                'charge_amount'=>(float)$state['additional_due'], 'title'=>'Tuition concession reversal ' . $request['authority_reference']]);
        if (($invoice['status'] ?? '') !== 'success') throw new DomainException((string)($invoice['message'] ?? 'Unable to issue the additional tuition invoice.'));
        $invoiceId = (int)$invoice['invoice_id'];
        $amendmentSnapshot = json_encode(['contract_gross'=>$gross, 'contract_before'=>(float)$assignment['contract_net_amount'],
            'contract_after'=>$gross, 'contract_discount'=>0, 'paid_kept'=>(float)$state['paid_tuition'],
            'additional_due'=>(float)$state['additional_due'], 'invoice_id'=>$invoiceId,
            'paid_invoice_ids'=>$state['paid_invoice_ids']], JSON_UNESCAPED_SLASHES);
        if ($amendmentSnapshot === false) throw new RuntimeException('Unable to preserve the reversal result.');
        $done = $this->conn->prepare("UPDATE fee_exemptions SET status='approved',approved_by_user_id=?,approved_at=NOW(),amendment_snapshot=? WHERE id=? AND institution_id=? AND status='pending'");
        $done->bind_param('isii', $actorUserId, $amendmentSnapshot, $requestId, $this->institutionId);
        if (!$done->execute() || $done->affected_rows !== 1) throw new RuntimeException('The removal request changed during approval.');
        $done->close();
        (new AdmissionPaymentGateService($this->conn, $this->institutionId))->reconcile($studentId, $actorUserId, $actorEmail);
        $this->recordAudit('FEE_EXEMPTION_APPROVED', $requestId, $studentId, $actorUserId, $actorEmail,
            'Settled tuition concession removed; new receivable issued without changing paid invoices.',
            ['adjustment_mode'=>'settled_reversal', 'previous_type'=>$state['previous_type'],
                'additional_due'=>$state['additional_due'], 'invoice_id'=>$invoiceId, 'paid_invoice_ids'=>$state['paid_invoice_ids']]);
        $emails = $this->stageDecisionEmails($request, 'approved');
        if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the concession removal.');
        foreach ($emails as $index => $delivery) $emails[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
        return ['status'=>'success', 'message'=>'Concession removed. A separate tuition invoice of Rs. ' . number_format((float)$state['additional_due'], 2) . ' was issued; paid invoices were preserved.',
            'invoice_id'=>$invoiceId, 'email_delivery'=>$emails[0] ?? null, 'email_deliveries'=>$emails];
    }

    private function futureAmendmentState(int $studentId, int $admissionId, int $sessionId, string $targetType, bool $lock, bool $ignorePending = false): array {
        if (!in_array($targetType, ['None', 'Quarter', 'Half', 'Full', 'Exempted'], true)) throw new DomainException('Select a valid future concession.');
        $overview = $this->getStudentConcessionOverview($studentId, $admissionId, $sessionId);
        $currentType = (string)($overview['current_type'] ?? 'None');
        if (!in_array($currentType, ['None', 'Quarter', 'Half', 'Full', 'Exempted'], true)
            || ($currentType === 'None' && empty($overview['has_approved']))) throw new DomainException('No approved concession history is available to amend.');
        if ($currentType === $targetType) throw new DomainException('Choose a different concession.');
        if (!$ignorePending && !empty($overview['has_pending'])) throw new DomainException('A concession request is already awaiting approval.');
        $scope = $this->conn->prepare("SELECT financial_purpose, contract_discount_amount FROM student_fee_plan_assignments WHERE institution_id=? AND session_id=? AND admission_id=? AND student_id=? AND status='active' AND financial_purpose='admission'");
        $scope->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $scope->execute();
        $admissionDiscounts = $scope->get_result()->fetch_all(MYSQLI_ASSOC);
        $scope->close();
        if ($currentType === 'Exempted' && array_sum(array_column($admissionDiscounts, 'contract_discount_amount')) > .009) {
            throw new DomainException('This exemption also affects admission fees and needs a separate finance review.');
        }
        $stmt = $this->conn->prepare("SELECT a.* FROM student_fee_plan_assignments a WHERE a.institution_id=? AND a.session_id=? AND a.admission_id=? AND a.student_id=? AND a.status='active' AND a.financial_purpose='tuition'" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($assignments) !== 1 || $assignments[0]['contract_gross_amount'] === null) throw new DomainException('This tuition contract needs individual finance review.');
        $assignment = $assignments[0];
        $assignmentId = (int)$assignment['id'];
        if (($assignment['billing_mode'] ?? '') !== 'installments') {
            $settled = $this->conn->prepare("SELECT COALESCE(SUM(fii.amount),0) AS gross,COALESCE(SUM(fii.amount-fii.discount_amount),0) AS net,COALESCE(SUM(fii.paid_amount),0) AS paid
                FROM fee_invoice_items fii JOIN fee_invoices i ON i.id=fii.invoice_id AND i.institution_id=fii.institution_id
                WHERE fii.institution_id=? AND fii.fee_assignment_id=? AND i.student_id=? AND i.session_id=? AND i.status<>'cancelled'");
            $settled->bind_param('iiii', $this->institutionId, $assignmentId, $studentId, $sessionId);
            $settled->execute();
            $totals = $settled->get_result()->fetch_assoc();
            $settled->close();
            if ((float)$totals['gross'] + .009 >= (float)$assignment['contract_gross_amount']
                && (float)$totals['paid'] + .009 >= (float)$totals['net']) {
                throw new DomainException('Tuition is fully billed and paid. There are no future fees to change.');
            }
        }
        $stmt = $this->conn->prepare("SELECT i.id,i.fee_assignment_id,i.total_amount,i.discount_amount,i.paid_amount,i.status,i.due_date,i.late_fee_applied,i.late_fee_amount,
            (SELECT COUNT(*) FROM fee_payments p WHERE p.institution_id=i.institution_id AND p.invoice_id=i.id) AS payment_count
            FROM fee_invoices i WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.status<>'cancelled'" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        $stmt->execute();
        $allInvoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $lockedNet = 0.0; $issuedGross = 0.0; $changeable = []; $currentUnpaidNet = 0.0; $newUnpaidNet = 0.0;
        $newRate = match ($targetType) { 'Quarter' => .25, 'Half' => .5, 'Full' => .75, 'Exempted' => 1.0, default => 0.0 };
        foreach ($allInvoices as $invoice) {
            if ($invoice['fee_assignment_id'] !== null && (int)$invoice['fee_assignment_id'] !== $assignmentId) continue;
            if ($invoice['fee_assignment_id'] === null) {
                // Mixed legacy invoices cannot be repriced without mapping their items to this assignment.
                $items = $this->conn->prepare("SELECT 1 FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? AND fee_assignment_id=? LIMIT 1");
                $items->bind_param('iii', $this->institutionId, $invoice['id'], $assignmentId);
                $items->execute();
                $hasItems = (bool)$items->get_result()->fetch_assoc();
                $items->close();
                if ($hasItems) throw new DomainException('A mixed legacy invoice needs individual finance review.');
                continue;
            }
            $gross = round((float)$invoice['total_amount'] + (float)$invoice['discount_amount'], 2);
            $issuedGross += $gross;
            $hasPayment = (float)$invoice['paid_amount'] > .009 || (int)$invoice['payment_count'] > 0 || in_array($invoice['status'], ['paid','partial'], true);
            if ($hasPayment) { $lockedNet += (float)$invoice['total_amount']; continue; }
            if ((int)$invoice['late_fee_applied'] || (float)$invoice['late_fee_amount'] > .009) throw new DomainException('A late fee on an unpaid tuition invoice needs individual finance review.');
            $itemCheck = $this->conn->prepare('SELECT COUNT(*) AS item_count, COALESCE(SUM(amount),0) AS item_gross FROM fee_invoice_items WHERE institution_id=? AND invoice_id=?');
            $itemCheck->bind_param('ii', $this->institutionId, $invoice['id']);
            $itemCheck->execute();
            $items = $itemCheck->get_result()->fetch_assoc();
            $itemCheck->close();
            if ((int)$items['item_count'] === 0 || abs((float)$items['item_gross'] - $gross) > .02) throw new DomainException('An invoice item breakdown needs individual finance review.');
            $currentUnpaidNet += (float)$invoice['total_amount'];
            $newUnpaidNet += round($gross * (1 - $newRate), 2);
            $invoice['gross'] = $gross;
            $changeable[] = $invoice;
        }
        $futureGross = round((float)$assignment['contract_gross_amount'] - $issuedGross, 2);
        if ($futureGross < -.009) throw new DomainException('Issued tuition exceeds the contract; finance review is required.');
        $futureGross = max(0.0, $futureGross);
        $currentFutureNet = round((float)$assignment['contract_net_amount'] - $lockedNet - $currentUnpaidNet, 2);
        if ($currentFutureNet < -.009 || ($futureGross <= .009 && abs($currentFutureNet) > .02)) throw new DomainException('The tuition contract does not reconcile with issued invoices.');
        $currentRate = match ($currentType) { 'Quarter' => .25, 'Half' => .5, 'Full' => .75, 'Exempted' => 1.0, default => 0.0 };
        if (abs($currentFutureNet - round($futureGross * (1 - $currentRate), 2)) > .02) throw new DomainException('The future contract balance needs individual finance review.');
        if ($futureGross <= .009 && !$changeable) throw new DomainException('Tuition is fully billed and paid. There are no future fees to change.');
        if (($assignment['billing_mode'] ?? '') !== 'installments' && $futureGross > .009) throw new DomainException('Unissued tuition on this billing mode needs individual finance review.');
        $newFutureNet = round($futureGross * (1 - $newRate), 2);
        $newContractNet = round($lockedNet + $newUnpaidNet + $newFutureNet, 2);
        if (abs($newContractNet - (float)$assignment['contract_net_amount']) < .009) throw new DomainException('The selected change has no remaining financial effect.');
        $nextNo = (int)$assignment['next_installment_no'];
        $remainingCount = max(0, (int)$assignment['installment_count'] - $nextNo + 1);
        if ($futureGross > .009 && $remainingCount === 0) throw new DomainException('The installment schedule is exhausted while contract fees remain.');
        return ['status'=>'success', 'previous_type'=>$currentType, 'target_type'=>$targetType, 'assignment'=>$assignment,
            'invoices'=>$changeable, 'paid_kept'=>$lockedNet, 'unpaid_before'=>round($currentUnpaidNet,2),
            'unpaid_after'=>round($newUnpaidNet,2), 'unissued_before'=>$currentFutureNet,
            'unissued_after'=>$newFutureNet, 'contract_after'=>$newContractNet,
            'future_count'=>$remainingCount, 'future_installment'=>$remainingCount ? round($newFutureNet / $remainingCount, 2) : 0.0];
    }

    /** Runs inside decide()'s locked transaction after an independent approver is verified. */
    private function approveFutureAmendment(array $request, int $actorUserId, string $actorEmail): array {
        $studentId = (int)$request['student_id'];
        $sessionId = (int)$request['session_id'];
        $admissionId = (int)$request['admission_id'];
        $targetType = (string)$request['requested_concession_type'];
        $state = $this->futureAmendmentState($studentId, $admissionId, $sessionId, $targetType, true, true);
        if ($state['previous_type'] !== (string)$request['previous_concession_type']) {
            throw new DomainException('The concession changed after this amendment was requested.');
        }
        $exemptionId = (int)$request['id'];
        $invoiceIds = [];
        $itemDiscount = new FeeConcessionService($this->conn, $this->institutionId);
        $newRate = match ($targetType) { 'Quarter' => .25, 'Half' => .5, 'Full' => .75, 'Exempted' => 1.0, default => 0.0 };
        foreach ($state['invoices'] as $invoice) {
            $gross = (float)$invoice['gross'];
            $discount = round($gross * $newRate, 2);
            $net = round($gross - $discount, 2);
            $status = $net <= .009 ? 'exempted' : ((string)$invoice['due_date'] < date('Y-m-d') ? 'overdue' : 'unpaid');
            $reason = 'Future concession amendment ' . $request['authority_reference'] . ': ' . $request['reason'];
            $update = $this->conn->prepare('UPDATE fee_invoices SET total_amount=?, discount_amount=?, discount_reason=?, status=? WHERE id=? AND institution_id=? AND student_id=? AND session_id=?');
            $invoiceId = (int)$invoice['id'];
            $update->bind_param('ddssiiii', $net, $discount, $reason, $status, $invoiceId, $this->institutionId, $studentId, $sessionId);
            if (!$update->execute()) throw new RuntimeException('Unable to update an unpaid tuition invoice.');
            $update->close();
            if ($discount > .009) {
                $itemDiscount->allocateInvoiceDiscountToItems($invoiceId, $discount);
            } else {
                $clearItems = $this->conn->prepare('UPDATE fee_invoice_items SET discount_amount=0 WHERE institution_id=? AND invoice_id=?');
                $clearItems->bind_param('ii', $this->institutionId, $invoiceId);
                if (!$clearItems->execute()) throw new RuntimeException('Unable to clear the future invoice discount.');
                $clearItems->close();
            }
            $invoiceIds[] = $invoiceId;
        }
        $assignment = $state['assignment'];
        $snapshot = json_encode(['source'=>'fee_exemption', 'exemption_id'=>$exemptionId, 'authority_reference'=>$request['authority_reference'],
            'concession_type'=>$targetType, 'fee_scope'=>'tuition', 'rate'=>$newRate, 'adjustment_mode'=>'future_amendment',
            'previous_type'=>$state['previous_type'], 'paid_invoices_preserved'=>true, 'approved_by_user_id'=>$actorUserId], JSON_UNESCAPED_SLASHES);
        if ($snapshot === false) throw new RuntimeException('Unable to save the concession amendment snapshot.');
        $gross = round((float)$assignment['contract_gross_amount'], 2);
        $contractNet = (float)$state['contract_after'];
        $contractDiscount = round($gross - $contractNet, 2);
        $nextNo = (int)$assignment['next_installment_no'];
        $count = (int)$state['future_count'];
        $scheduled = (float)$state['future_installment'];
        $first = $nextNo <= 1 && $count > 0 ? $scheduled : $assignment['first_installment_amount'];
        $second = $nextNo <= 2 && $count > 0 ? $scheduled : $assignment['second_installment_amount'];
        $recurring = $count > 0 ? $scheduled : $assignment['recurring_amount'];
        $assignmentId = (int)$assignment['id'];
        $update = $this->conn->prepare('UPDATE student_fee_plan_assignments SET contract_discount_amount=?, contract_net_amount=?, discount_policy_id=NULL, discount_policy_snapshot=?, first_installment_amount=?, second_installment_amount=?, recurring_amount=? WHERE id=? AND institution_id=? AND student_id=? AND session_id=? AND status=\'active\'');
        $update->bind_param('ddsdddiiii', $contractDiscount, $contractNet, $snapshot, $first, $second, $recurring, $assignmentId, $this->institutionId, $studentId, $sessionId);
        if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to update the future tuition contract.');
        $update->close();
        $admission = $this->conn->prepare('UPDATE student_admissions SET concession_type=?, updated_by_user_id=? WHERE id=? AND institution_id=? AND student_id=? AND academic_session_id=?');
        $admission->bind_param('siiiii', $targetType, $actorUserId, $admissionId, $this->institutionId, $studentId, $sessionId);
        if (!$admission->execute()) throw new RuntimeException('Unable to update the admission concession label.');
        $admission->close();
        $amendmentSnapshot = json_encode(['contract_gross'=>$gross, 'contract_before'=>(float)$assignment['contract_net_amount'],
            'contract_after'=>$contractNet, 'contract_discount'=>$contractDiscount, 'paid_kept'=>(float)$state['paid_kept'],
            'unpaid_before'=>(float)$state['unpaid_before'], 'unpaid_after'=>(float)$state['unpaid_after'],
            'unissued_before'=>(float)$state['unissued_before'], 'unissued_after'=>(float)$state['unissued_after'],
            'invoice_ids'=>$invoiceIds], JSON_UNESCAPED_SLASHES);
        if ($amendmentSnapshot === false) throw new RuntimeException('Unable to preserve amendment results.');
        $done = $this->conn->prepare("UPDATE fee_exemptions SET status='approved',approved_by_user_id=?,approved_at=NOW(),amendment_snapshot=? WHERE id=? AND institution_id=? AND status='pending'");
        $done->bind_param('isii', $actorUserId, $amendmentSnapshot, $exemptionId, $this->institutionId);
        if (!$done->execute() || $done->affected_rows !== 1) throw new RuntimeException('The amendment request changed during approval.');
        $done->close();
        (new AdmissionPaymentGateService($this->conn, $this->institutionId))->reconcile($studentId, $actorUserId, $actorEmail);
        $this->recordAudit('FEE_EXEMPTION_APPROVED', $exemptionId, $studentId, $actorUserId, $actorEmail,
            'Future-only concession amendment approved; paid invoices preserved.', [
                'adjustment_mode'=>'future_amendment', 'previous_type'=>$state['previous_type'], 'target_type'=>$targetType,
                'invoice_ids'=>$invoiceIds, 'contract_before'=>$assignment['contract_net_amount'], 'contract_after'=>$contractNet,
                'request_number'=>$request['authority_reference']]);
        $emailDeliveries = $this->stageDecisionEmails($request, 'approved');
        if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the future concession amendment.');
        foreach ($emailDeliveries as $index => $delivery) $emailDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
        return ['status'=>'success', 'message'=>'Future tuition concession updated. Paid invoices were preserved.', 'invoice_ids'=>$invoiceIds,
            'email_delivery'=>$emailDeliveries[0] ?? null, 'email_deliveries'=>$emailDeliveries];
    }

    /**
     * Resolves active staff members in the same institution who possess approve_fee_exemption,
     * excluding the specified requesting user to enforce separation of duties.
     */
    public function getEligibleApprovers(int $excludeUserId = 0): array {
        $customRolePerms = [];
        $roleStmt = $this->conn->prepare("SELECT role_slug, permissions FROM roles WHERE institution_id = ?");
        if ($roleStmt) {
            $roleStmt->bind_param('i', $this->institutionId);
            $roleStmt->execute();
            $roleResult = $roleStmt->get_result();
            while ($role = $roleResult->fetch_assoc()) {
                $customRolePerms[strtolower(trim((string)$role['role_slug']))] = array_values(
                    array_filter(array_map('trim', explode(',', (string)$role['permissions'])))
                );
            }
            $roleStmt->close();
        }

        $eligibleRoleSlugs = [];
        foreach ($customRolePerms as $slug => $permissions) {
            if (RolePermissionCatalog::hasPermission($permissions, 'approve_fee_exemption')) {
                $eligibleRoleSlugs[] = $slug;
            }
        }
        $eligibleRoleSlugs = array_values(array_unique($eligibleRoleSlugs));

        // SQL narrows the candidate set; canonical RBAC resolution below remains authoritative.
        $sql = "SELECT u.id, u.name, u.email, u.role, u.designation, u.permissions
            FROM users u
            WHERE u.institution_id = ? AND u.staff_status = 'active' AND u.blocked = 0";
        $types = 'i';
        $params = [$this->institutionId];
        if ($excludeUserId > 0) {
            $sql .= " AND u.id <> ?";
            $types .= 'i';
            $params[] = $excludeUserId;
        }
        $permissionOverrideSql = "u.permissions IS NOT NULL
            AND u.permissions REGEXP '(^|,)[[:space:]]*(all|approve_fee_exemption)[[:space:]]*(,|$)'";
        if (!empty($eligibleRoleSlugs)) {
            $rolePlaceholders = implode(',', array_fill(0, count($eligibleRoleSlugs), '?'));
            $sql .= " AND (({$permissionOverrideSql}) OR (u.permissions IS NULL AND LOWER(TRIM(u.role)) IN ({$rolePlaceholders})))";
            $types .= str_repeat('s', count($eligibleRoleSlugs));
            array_push($params, ...$eligibleRoleSlugs);
        } else {
            $sql .= " AND ({$permissionOverrideSql})";
        }
        $sql .= " ORDER BY u.name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $eligible = [];
        foreach ($users as $user) {
            $effectivePerms = RolePermissionCatalog::resolveEffectivePermissions(
                $this->conn,
                $this->institutionId,
                (string)($user['role'] ?? ''),
                $user['permissions'] !== null ? (string)$user['permissions'] : null,
                $customRolePerms
            );

            if (RolePermissionCatalog::hasPermission($effectivePerms, 'approve_fee_exemption')) {
                $eligible[] = [
                    'id' => (int)$user['id'],
                    'name' => (string)$user['name'],
                    'email' => (string)$user['email'],
                    'role' => (string)$user['role'],
                    'designation' => (string)($user['designation'] ?? ''),
                    'display_label' => (string)$user['name'] . (!empty($user['designation']) ? ' (' . $user['designation'] . ')' : ''),
                ];
            }
        }

        return $eligible;
    }

    private ?array $cachedEligibleApproverIds = null;
    private ?array $cachedEligiblePendingAssigneeIds = null;

    private function normalizeFeeScope(string $concessionType, ?string $feeScope): string {
        if ($concessionType !== 'Exempted') return 'tuition';
        return in_array($feeScope, ['admission', 'tuition', 'both'], true) ? (string)$feeScope : 'both';
    }

    private function feeScopeSql(string $feeScope): string {
        return match ($feeScope) {
            'admission' => "financial_purpose = 'admission'",
            'tuition' => "financial_purpose = 'tuition'",
            default => "financial_purpose IN ('admission','tuition')",
        };
    }

    private function getHeldTuitionContract(int $studentId, int $admissionId, int $sessionId, bool $lock = false): ?array {
        $sql = "SELECT a.id, a.contract_gross_amount, a.contract_discount_amount
            FROM student_fee_plan_assignments a
            WHERE a.institution_id = ? AND a.student_id = ? AND a.admission_id = ? AND a.session_id = ?
              AND a.status = 'active' AND a.financial_purpose = 'tuition'
              AND a.billing_mode = 'installments' AND a.next_due_date IS NULL
              AND a.contract_gross_amount IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM fee_invoices i
                  WHERE i.institution_id = a.institution_id AND i.fee_assignment_id = a.id)
            LIMIT 1" . ($lock ? ' FOR UPDATE' : '');
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) throw new RuntimeException('Unable to inspect held tuition contract.');
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function concessionLabel(string $concessionType, ?string $feeScope): string {
        if ($concessionType === 'None') return 'Tuition concession removal';
        if ($concessionType === 'LumpSum10') return 'Lump-sum tuition discount · 10%';
        if ($concessionType !== 'Exempted') return $concessionType . ' tuition concession';
        return 'Exempted — ' . match ($this->normalizeFeeScope($concessionType, $feeScope)) {
            'admission' => 'admission fee only',
            'tuition' => 'tuition fee package only',
            default => 'admission and tuition fee packages',
        };
    }

    private function concessionInvoiceEligibility(array $invoice, string $concessionType, ?string $feeScope = null): array {
        $gross = round((float)($invoice['total_amount'] ?? 0) + (float)($invoice['discount_amount'] ?? 0), 2);
        $assignmentPurpose = strtolower(trim((string)($invoice['assignment_purpose'] ?? '')));
        $hasAuthoritativeAssignment = in_array($assignmentPurpose, ['admission', 'tuition', 'other'], true);
        $isTuition = $assignmentPurpose === 'tuition'
            || (!$hasAuthoritativeAssignment && (
                strtolower((string)($invoice['plan_type'] ?? '')) === 'tuition'
                || (int)($invoice['has_tuition_items'] ?? 0) === 1
            ));
        $isAdmission = $assignmentPurpose === 'admission'
            || (!$hasAuthoritativeAssignment && (
                strtolower((string)($invoice['plan_type'] ?? '')) === 'admission'
                || (int)($invoice['has_admission_items'] ?? 0) === 1
            ));
        $resolvedScope = $this->normalizeFeeScope($concessionType, $feeScope);
        $targeted = match ($resolvedScope) {
            'admission' => $isAdmission,
            'tuition' => $isTuition,
            default => $isAdmission || $isTuition,
        };
        $hasPayment = (float)($invoice['paid_amount'] ?? 0) > 0
            || (int)($invoice['payment_count'] ?? 0) > 0
            || in_array((string)($invoice['status'] ?? ''), ['paid', 'partial'], true);
        $hasLateFee = (int)($invoice['late_fee_applied'] ?? 0) === 1
            || (float)($invoice['late_fee_amount'] ?? 0) > 0;

        return [
            'gross' => $gross,
            'targeted' => $targeted,
            'has_payment' => $hasPayment,
            'has_late_fee' => $hasLateFee,
            'eligible' => $targeted && !$hasPayment && !$hasLateFee && $gross > 0,
        ];
    }

    /**
     * A captured first installment may represent two half-fee months only when
     * the entire original schedule and both issued invoices still match.
     * Approval repeats these checks under the same transaction locks.
     */
    private function paidMixedHalfCandidate(int $studentId, int $admissionId, int $sessionId): array {
        $stmt = $this->conn->prepare("SELECT id,installment_count,first_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,discount_policy_id FROM student_fee_plan_assignments WHERE institution_id=? AND student_id=? AND admission_id=? AND session_id=? AND financial_purpose='tuition' AND billing_mode='installments' AND status='active' FOR UPDATE");
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($assignments) !== 1) throw new DomainException('Exactly one active tuition installment contract is required.');
        $assignment = $assignments[0];
        $admissionStmt = $this->conn->prepare("SELECT id,contract_net_amount FROM student_fee_plan_assignments WHERE institution_id=? AND student_id=? AND admission_id=? AND session_id=? AND financial_purpose='admission' AND status='active' FOR UPDATE");
        $admissionStmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $admissionStmt->execute();
        $admissionAssignments = $admissionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $admissionStmt->close();
        if (count($admissionAssignments) !== 1) throw new DomainException('Exactly one active admission fee contract is required.');
        $admissionAssignment = $admissionAssignments[0];
        $monthly = round((float)$assignment['recurring_amount'], 2);
        $half = round($monthly / 2, 2);
        $count = (int)$assignment['installment_count'];
        if ($count < 4 || $monthly <= 0 || abs($half * 2 - $monthly) > .009
            || abs((float)$assignment['first_installment_amount'] - $half) > .009
            || abs((float)$assignment['contract_gross_amount'] - $count * $monthly) > .009
            || abs((float)$assignment['contract_net_amount'] - $count * $monthly) > .009
            || (float)$assignment['contract_discount_amount'] > .009 || $assignment['discount_policy_id'] !== null
            || (int)$assignment['next_installment_no'] !== 4) {
            throw new DomainException('The tuition contract does not match the paid first charge and two later installments.');
        }
        $stmt = $this->conn->prepare("SELECT id,fee_assignment_id,billing_period_key,installment_no,installment_count,title,total_amount,discount_amount,paid_amount,status,late_fee_applied,late_fee_amount FROM fee_invoices WHERE institution_id=? AND student_id=? AND session_id=? AND status<>'cancelled' ORDER BY id FOR UPDATE");
        $stmt->bind_param('iii', $this->institutionId, $studentId, $sessionId);
        $stmt->execute();
        $invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($invoices) !== 3) throw new DomainException('This correction requires exactly the three reviewed academic invoices.');
        [$mixed, $paid, $unpaid] = $invoices;
        if ($mixed['fee_assignment_id'] !== null || $mixed['status'] !== 'paid'
            || abs((float)$mixed['paid_amount'] - (float)$mixed['total_amount']) > .009
            || (int)$paid['fee_assignment_id'] !== (int)$assignment['id']
            || (int)$unpaid['fee_assignment_id'] !== (int)$assignment['id']
            || (int)$paid['installment_no'] !== 2 || (int)$unpaid['installment_no'] !== 3
            || (int)$paid['installment_count'] !== $count || (int)$unpaid['installment_count'] !== $count
            || $paid['billing_period_key'] !== 'installment:2' || $unpaid['billing_period_key'] !== 'installment:3'
            || $paid['status'] !== 'paid' || $unpaid['status'] !== 'unpaid'
            || abs((float)$paid['total_amount'] - $monthly) > .009
            || abs((float)$paid['paid_amount'] - $monthly) > .009
            || abs((float)$unpaid['total_amount'] - $monthly) > .009
            || (float)$unpaid['paid_amount'] > .009) {
            throw new DomainException('The issued invoices no longer match the reviewed paid/unpaid schedule.');
        }
        foreach ($invoices as $invoice) {
            if ((float)$invoice['discount_amount'] > .009 || (int)$invoice['late_fee_applied'] || (float)$invoice['late_fee_amount'] > .009) {
                throw new DomainException('Existing discounts or late fees require a separate finance review.');
            }
        }
        $stmt = $this->conn->prepare("SELECT id,invoice_id,fee_assignment_id,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE institution_id=? AND invoice_id IN (?,?,?) ORDER BY invoice_id,id FOR UPDATE");
        $stmt->bind_param('iiii', $this->institutionId, $mixed['id'], $paid['id'], $unpaid['id']);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($items) !== 4) throw new DomainException('The academic invoice item breakdown changed.');
        $byInvoice = [];
        foreach ($items as $item) $byInvoice[(int)$item['invoice_id']][] = $item;
        $mixedItems = $byInvoice[(int)$mixed['id']] ?? [];
        $tuitionItem = null;
        $admissionItem = null;
        foreach ($mixedItems as $item) {
            if ((int)$item['fee_assignment_id'] === (int)$assignment['id']) $tuitionItem = $item;
            else $admissionItem = $item;
        }
        $paidItem = $byInvoice[(int)$paid['id']][0] ?? null;
        $unpaidItem = $byInvoice[(int)$unpaid['id']][0] ?? null;
        if (count($mixedItems) !== 2 || count($byInvoice[(int)$paid['id']] ?? []) !== 1
            || count($byInvoice[(int)$unpaid['id']] ?? []) !== 1 || !$tuitionItem || !$admissionItem
            || (int)$admissionItem['fee_assignment_id'] !== (int)$admissionAssignment['id']
            || abs((float)$admissionItem['amount'] - (float)$admissionAssignment['contract_net_amount']) > .009
            || abs((float)$admissionItem['paid_amount'] - (float)$admissionItem['amount']) > .009
            || (int)$paidItem['fee_assignment_id'] !== (int)$assignment['id']
            || (int)$unpaidItem['fee_assignment_id'] !== (int)$assignment['id']
            || abs((float)$tuitionItem['amount'] - $half) > .009
            || abs((float)$tuitionItem['paid_amount'] - $half) > .009
            || abs((float)$paidItem['amount'] - $monthly) > .009
            || abs((float)$paidItem['paid_amount'] - $monthly) > .009
            || abs((float)$unpaidItem['amount'] - $monthly) > .009
            || (float)$unpaidItem['paid_amount'] > .009
            || abs((float)$mixed['total_amount'] - (float)$admissionItem['amount'] - $half) > .009) {
            throw new DomainException('The paid admission and tuition items no longer match the bank-backed charges.');
        }
        foreach ($items as $item) if ((float)$item['discount_amount'] > .009) throw new DomainException('An invoice item already has a discount.');
        $stmt = $this->conn->prepare("SELECT invoice_id,status,amount FROM fee_payments WHERE institution_id=? AND invoice_id IN (?,?,?) FOR UPDATE");
        $stmt->bind_param('iiii', $this->institutionId, $mixed['id'], $paid['id'], $unpaid['id']);
        $stmt->execute();
        $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $captured = [];
        foreach ($payments as $payment) {
            if ($payment['status'] !== 'captured') throw new DomainException('Reversed or pending payments require finance review.');
            $id = (int)$payment['invoice_id'];
            $captured[$id] = ($captured[$id] ?? 0) + (float)$payment['amount'];
        }
        if (abs(($captured[(int)$mixed['id']] ?? 0) - (float)$mixed['total_amount']) > .009
            || abs(($captured[(int)$paid['id']] ?? 0) - $monthly) > .009
            || ($captured[(int)$unpaid['id']] ?? 0) > .009) {
            throw new DomainException('Captured payments no longer match the invoice receipts.');
        }
        return compact('assignment', 'mixed', 'paid', 'unpaid', 'tuitionItem', 'paidItem', 'monthly', 'half', 'count');
    }

    private function applyPaidMixedHalf(array $candidate, array $request): array {
        $mixed = $candidate['mixed'];
        $paid = $candidate['paid'];
        $unpaid = $candidate['unpaid'];
        $half = (float)$candidate['half'];
        $monthly = (float)$candidate['monthly'];
        $reason = 'Approved Half tuition freeship from first tuition charge [Request: ' . $request['authority_reference'] . ']';
        if (!empty($request['external_reference'])) $reason .= ' [Order: ' . $request['external_reference'] . ']';
        $mixedUpdate = $this->conn->prepare("UPDATE fee_invoices SET discount_amount=?,discount_reason=? WHERE id=? AND institution_id=? AND status='paid' AND total_amount=? AND paid_amount=? AND discount_amount=0");
        $mixedUpdate->bind_param('dsiidd', $half, $reason, $mixed['id'], $this->institutionId, $mixed['total_amount'], $mixed['paid_amount']);
        if (!$mixedUpdate->execute() || $mixedUpdate->affected_rows !== 1) throw new RuntimeException('The paid admission receipt changed during approval.');
        $mixedUpdate->close();
        $itemUpdate = $this->conn->prepare('UPDATE fee_invoice_items SET amount=?,discount_amount=? WHERE id=? AND invoice_id=? AND institution_id=? AND amount=? AND paid_amount=? AND discount_amount=0');
        $itemUpdate->bind_param('ddiiidd', $monthly, $half, $candidate['tuitionItem']['id'], $mixed['id'], $this->institutionId, $half, $half);
        if (!$itemUpdate->execute() || $itemUpdate->affected_rows !== 1) throw new RuntimeException('The paid first tuition line changed during approval.');
        $itemUpdate->close();
        $paidTitle = preg_replace('/\s*\(Installment 2\/\d+\)$/u', '', (string)$paid['title']);
        $paidTitle = mb_substr((string)$paidTitle, 0, 180) . ' (Installments 2-3/' . $candidate['count'] . ')';
        $paidUpdate = $this->conn->prepare("UPDATE fee_invoices SET title=?,billing_period_key='installments:2-3',discount_amount=?,discount_reason=? WHERE id=? AND institution_id=? AND status='paid' AND total_amount=? AND paid_amount=? AND discount_amount=0");
        $paidUpdate->bind_param('sdsiidd', $paidTitle, $monthly, $reason, $paid['id'], $this->institutionId, $monthly, $monthly);
        if (!$paidUpdate->execute() || $paidUpdate->affected_rows !== 1) throw new RuntimeException('The second paid tuition receipt changed during approval.');
        $paidUpdate->close();
        $double = $monthly * 2;
        $itemUpdate = $this->conn->prepare('UPDATE fee_invoice_items SET amount=?,discount_amount=? WHERE id=? AND invoice_id=? AND institution_id=? AND amount=? AND paid_amount=? AND discount_amount=0');
        $itemUpdate->bind_param('ddiiidd', $double, $monthly, $candidate['paidItem']['id'], $paid['id'], $this->institutionId, $monthly, $monthly);
        if (!$itemUpdate->execute() || $itemUpdate->affected_rows !== 1) throw new RuntimeException('The paid two-month tuition line changed during approval.');
        $itemUpdate->close();
        $cancelReason = 'Covered by paid Half Freeship invoice #' . $paid['id'] . ' [Request: ' . $request['authority_reference'] . ']';
        $cancel = $this->conn->prepare("UPDATE fee_invoices SET status='cancelled',discount_reason=? WHERE id=? AND institution_id=? AND status='unpaid' AND total_amount=? AND paid_amount=0");
        $cancel->bind_param('siid', $cancelReason, $unpaid['id'], $this->institutionId, $monthly);
        if (!$cancel->execute() || $cancel->affected_rows !== 1) throw new RuntimeException('The duplicate unpaid tuition invoice changed during approval.');
        $cancel->close();
        return ['mixed_invoice_previous'=>$mixed,'paid_invoice_previous'=>$paid,'cancelled_invoice_previous'=>$unpaid,
            'first_tuition_item_previous'=>$candidate['tuitionItem'],'second_tuition_item_previous'=>$candidate['paidItem']];
    }

    public function previewPaidMixedHalf(int $studentId, int $admissionId, int $sessionId): array {
        $this->conn->begin_transaction();
        try {
            $candidate = $this->paidMixedHalfCandidate($studentId, $admissionId, $sessionId);
            $this->conn->rollback();
            return ['status'=>'success','mixed_invoice_id'=>(int)$candidate['mixed']['id'],
                'paid_invoice_id'=>(int)$candidate['paid']['id'],'unpaid_invoice_id'=>(int)$candidate['unpaid']['id'],
                'admission_paid'=>round((float)$candidate['mixed']['total_amount'] - $candidate['half'],2),
                'captured_tuition'=>round($candidate['half'] + $candidate['monthly'],2),
                'half_monthly'=>$candidate['half'],'future_months'=>$candidate['count']-3,
                'future_tuition'=>round(($candidate['count']-3)*$candidate['half'],2),
                'tuition_contract_net'=>round((float)$candidate['assignment']['contract_gross_amount']/2,2)];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status'=>'error','message'=>$e instanceof DomainException ? $e->getMessage() : 'Unable to review this fee schedule.'];
        }
    }

    /**
     * A legacy combined admission receipt may already contain the first
     * half-fee tuition month while later full-price tuition invoices remain open.
     */
    private function paidMixedFirstMonthCandidate(int $studentId, int $admissionId, int $sessionId): array {
        $stmt = $this->conn->prepare("SELECT id,installment_count,first_installment_amount,recurring_amount,contract_gross_amount,contract_discount_amount,contract_net_amount,next_installment_no,discount_policy_id
            FROM student_fee_plan_assignments
            WHERE institution_id=? AND student_id=? AND admission_id=? AND session_id=?
              AND financial_purpose='tuition' AND billing_mode='installments' AND status='active'
            ORDER BY id FOR UPDATE");
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($assignments) !== 1) throw new DomainException('Exactly one active installment tuition contract is required.');
        $assignment = $assignments[0];
        $monthly = round((float)$assignment['recurring_amount'], 2);
        $half = round($monthly / 2, 2);
        $count = (int)$assignment['installment_count'];
        if ($count < 2 || $monthly <= 0 || abs($half * 2 - $monthly) > .009
            || abs((float)$assignment['first_installment_amount'] - $half) > .009
            || abs((float)$assignment['contract_gross_amount'] - $count * $monthly) > .009
            || abs((float)$assignment['contract_net_amount'] - $count * $monthly) > .009
            || (float)$assignment['contract_discount_amount'] > .009 || $assignment['discount_policy_id'] !== null) {
            throw new DomainException('The tuition contract does not match a paid first Half-Freeship month.');
        }

        $stmt = $this->conn->prepare("SELECT id,contract_net_amount FROM student_fee_plan_assignments
            WHERE institution_id=? AND student_id=? AND admission_id=? AND session_id=?
              AND financial_purpose='admission' AND status='active' ORDER BY id FOR UPDATE");
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $stmt->execute();
        $admissionAssignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($admissionAssignments) !== 1) throw new DomainException('Exactly one active admission fee contract is required.');
        $admissionAssignment = $admissionAssignments[0];

        $stmt = $this->conn->prepare("SELECT DISTINCT i.id,i.total_amount,i.discount_amount,i.paid_amount,i.status,i.late_fee_applied,i.late_fee_amount
            FROM fee_invoices i
            JOIN fee_invoice_items tuition ON tuition.institution_id=i.institution_id AND tuition.invoice_id=i.id AND tuition.fee_assignment_id=?
            JOIN fee_invoice_items admission ON admission.institution_id=i.institution_id AND admission.invoice_id=i.id AND admission.fee_assignment_id=?
            WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.status<>'cancelled'
            ORDER BY i.id FOR UPDATE");
        $tuitionAssignmentId = (int)$assignment['id'];
        $admissionAssignmentId = (int)$admissionAssignment['id'];
        $stmt->bind_param('iiiii', $tuitionAssignmentId, $admissionAssignmentId, $this->institutionId, $studentId, $sessionId);
        $stmt->execute();
        $mixedInvoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($mixedInvoices) !== 1) throw new DomainException('Exactly one paid combined admission and tuition invoice is required.');
        $mixed = $mixedInvoices[0];
        $mixedTotal = round((float)$admissionAssignment['contract_net_amount'] + $half, 2);
        if ($mixed['status'] !== 'paid' || abs((float)$mixed['total_amount'] - $mixedTotal) > .009
            || abs((float)$mixed['paid_amount'] - $mixedTotal) > .009 || (float)$mixed['discount_amount'] > .009
            || (int)$mixed['late_fee_applied'] || (float)$mixed['late_fee_amount'] > .009) {
            throw new DomainException('The combined admission receipt does not match the captured first half-fee month.');
        }

        $stmt = $this->conn->prepare('SELECT id,fee_assignment_id,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? ORDER BY id FOR UPDATE');
        $stmt->bind_param('ii', $this->institutionId, $mixed['id']);
        $stmt->execute();
        $mixedItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $tuitionItem = null; $admissionItem = null;
        foreach ($mixedItems as $item) {
            if ((int)$item['fee_assignment_id'] === $tuitionAssignmentId) $tuitionItem = $item;
            if ((int)$item['fee_assignment_id'] === $admissionAssignmentId) $admissionItem = $item;
        }
        if (count($mixedItems) !== 2 || !$tuitionItem || !$admissionItem
            || abs((float)$tuitionItem['amount'] - $half) > .009 || abs((float)$tuitionItem['paid_amount'] - $half) > .009
            || (float)$tuitionItem['discount_amount'] > .009
            || abs((float)$admissionItem['amount'] - (float)$admissionAssignment['contract_net_amount']) > .009
            || abs((float)$admissionItem['paid_amount'] - (float)$admissionItem['amount']) > .009
            || (float)$admissionItem['discount_amount'] > .009) {
            throw new DomainException('The combined invoice items do not match the paid admission and first half-fee month.');
        }

        $stmt = $this->conn->prepare('SELECT status,amount FROM fee_payments WHERE institution_id=? AND invoice_id=? FOR UPDATE');
        $stmt->bind_param('ii', $this->institutionId, $mixed['id']);
        $stmt->execute();
        $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $captured = 0.0;
        foreach ($payments as $payment) {
            if ($payment['status'] !== 'captured') throw new DomainException('Reversed or pending payments require finance review.');
            $captured += (float)$payment['amount'];
        }
        if (!$payments || abs($captured - $mixedTotal) > .009) throw new DomainException('Captured payments do not match the combined receipt.');

        $stmt = $this->conn->prepare("SELECT DISTINCT i.id,i.installment_no,i.installment_count,i.billing_period_key,i.total_amount,i.discount_amount,i.paid_amount,i.status,i.late_fee_applied,i.late_fee_amount,
                fp.plan_type,a.financial_purpose AS assignment_purpose,
                EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id=i.institution_id AND fii.invoice_id=i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                0 AS has_admission_items,
                (SELECT COUNT(*) FROM fee_payments p WHERE p.institution_id=i.institution_id AND p.invoice_id=i.id) payment_count
            FROM fee_invoices i
            LEFT JOIN fee_plans fp ON fp.id=i.fee_plan_id AND fp.institution_id=i.institution_id
            LEFT JOIN student_fee_plan_assignments a ON a.id=i.fee_assignment_id AND a.institution_id=i.institution_id
            WHERE i.institution_id=? AND i.student_id=? AND i.session_id=? AND i.id<>? AND i.status<>'cancelled'
            ORDER BY i.installment_no,i.id FOR UPDATE");
        $mixedInvoiceId = (int)$mixed['id'];
        $stmt->bind_param('iiii', $this->institutionId, $studentId, $sessionId, $mixedInvoiceId);
        $stmt->execute();
        $issued = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $open = [];
        foreach ($issued as $invoice) {
            if ($this->concessionInvoiceEligibility($invoice, 'Half', 'tuition')['targeted']) $open[] = $invoice;
        }
        foreach ($open as $index => $invoice) {
            $number = $index + 2;
            $hasScheduleMetadata = $invoice['installment_no'] !== null || $invoice['installment_count'] !== null
                || trim((string)$invoice['billing_period_key']) !== '';
            if (($hasScheduleMetadata && ((int)$invoice['installment_no'] !== $number
                    || (int)$invoice['installment_count'] !== $count
                    || (string)$invoice['billing_period_key'] !== "installment:{$number}"))
                || $invoice['status'] !== 'unpaid'
                || abs((float)$invoice['total_amount'] - $monthly) > .009 || (float)$invoice['paid_amount'] > .009
                || (float)$invoice['discount_amount'] > .009 || (int)$invoice['payment_count'] > 0
                || (int)$invoice['late_fee_applied'] || (float)$invoice['late_fee_amount'] > .009) {
                throw new DomainException('Issued tuition invoices do not match the unpaid full-fee schedule.');
            }
            $itemStmt = $this->conn->prepare('SELECT fee_assignment_id,category_type,amount,discount_amount,paid_amount FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? ORDER BY id FOR UPDATE');
            $itemStmt->bind_param('ii', $this->institutionId, $invoice['id']);
            $itemStmt->execute();
            $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $itemStmt->close();
            if (count($items) !== 1
                || ($items[0]['fee_assignment_id'] !== null && (int)$items[0]['fee_assignment_id'] !== $tuitionAssignmentId)
                || !in_array((string)$items[0]['category_type'], ['tuition','tuition_academic'], true)
                || abs((float)$items[0]['amount'] - $monthly) > .009 || (float)$items[0]['discount_amount'] > .009
                || (float)$items[0]['paid_amount'] > .009) {
                throw new DomainException('An issued tuition invoice item does not match the contract schedule.');
            }
        }
        if ((int)$assignment['next_installment_no'] !== count($open) + 2) {
            throw new DomainException('The tuition billing position does not match the issued installments.');
        }
        return compact('assignment', 'mixed', 'tuitionItem', 'admissionItem', 'open', 'monthly', 'half', 'count');
    }

    private function applyPaidMixedFirstMonth(array $candidate, array $request): array {
        $mixed = $candidate['mixed'];
        $item = $candidate['tuitionItem'];
        $half = (float)$candidate['half'];
        $monthly = (float)$candidate['monthly'];
        $reason = 'Approved Half tuition freeship from the first tuition month [Request: ' . $request['authority_reference'] . ']';
        if (!empty($request['external_reference'])) $reason .= ' [Order: ' . $request['external_reference'] . ']';
        $update = $this->conn->prepare("UPDATE fee_invoices SET discount_amount=?,discount_reason=? WHERE id=? AND institution_id=? AND status='paid' AND total_amount=? AND paid_amount=? AND discount_amount=0");
        $update->bind_param('dsiidd', $half, $reason, $mixed['id'], $this->institutionId, $mixed['total_amount'], $mixed['paid_amount']);
        if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('The combined paid invoice changed during approval.');
        $update->close();
        $updateItem = $this->conn->prepare('UPDATE fee_invoice_items SET amount=?,discount_amount=? WHERE id=? AND invoice_id=? AND institution_id=? AND amount=? AND paid_amount=? AND discount_amount=0');
        $updateItem->bind_param('ddiiidd', $monthly, $half, $item['id'], $mixed['id'], $this->institutionId, $half, $half);
        if (!$updateItem->execute() || $updateItem->affected_rows !== 1) throw new RuntimeException('The paid first tuition item changed during approval.');
        $updateItem->close();
        return ['mixed_invoice_previous'=>$mixed,'tuition_item_previous'=>$item];
    }

    public function previewPaidMixedFirstMonth(int $studentId, int $admissionId, int $sessionId): array {
        $this->conn->begin_transaction();
        try {
            $candidate = $this->paidMixedFirstMonthCandidate($studentId, $admissionId, $sessionId);
            $this->conn->rollback();
            return ['status'=>'success','mixed_invoice_id'=>(int)$candidate['mixed']['id'],
                'paid_invoice_id'=>(int)$candidate['mixed']['id'],'captured_tuition'=>(float)$candidate['half'],
                'covered_months'=>1,'half_monthly'=>(float)$candidate['half'],
                'open_invoice_count'=>count($candidate['open']),
                'open_invoice_discount'=>round(count($candidate['open']) * (float)$candidate['half'], 2),
                'future_months'=>(int)$candidate['count']-1,
                'future_tuition'=>round(((int)$candidate['count']-1) * (float)$candidate['half'],2),
                'tuition_contract_net'=>round((int)$candidate['count'] * (float)$candidate['half'],2)];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status'=>'error','message'=>$e instanceof DomainException ? $e->getMessage() : 'Unable to review this fee schedule.'];
        }
    }

    private function paidAdvanceHalfCandidate(int $studentId, int $admissionId, int $sessionId): array {
        $assignmentStmt = $this->conn->prepare("SELECT id, installment_count, first_installment_amount,
                recurring_amount, contract_gross_amount, contract_discount_amount, contract_net_amount,
                next_installment_no, discount_policy_id
            FROM student_fee_plan_assignments
            WHERE institution_id=? AND student_id=? AND admission_id=? AND session_id=?
              AND financial_purpose='tuition' AND billing_mode='installments' AND status='active'
            ORDER BY id FOR UPDATE");
        if (!$assignmentStmt) throw new RuntimeException('Unable to lock the tuition contract.');
        $assignmentStmt->bind_param('iiii', $this->institutionId, $studentId, $admissionId, $sessionId);
        $assignmentStmt->execute();
        $assignments = $assignmentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $assignmentStmt->close();
        if (count($assignments) !== 1) throw new DomainException('Exactly one active installment tuition contract is required.');
        $assignment = $assignments[0];
        $monthly = round((float)$assignment['recurring_amount'], 2);
        $count = (int)$assignment['installment_count'];
        if ($count < 3 || $monthly <= 0 || (int)$assignment['next_installment_no'] !== 3
            || abs((float)$assignment['first_installment_amount'] - $monthly) > 0.009
            || abs((float)$assignment['contract_gross_amount'] - $count * $monthly) > 0.009
            || abs((float)$assignment['contract_net_amount'] - $count * $monthly) > 0.009
            || (float)$assignment['contract_discount_amount'] > 0.009
            || !empty($assignment['discount_policy_id'])) {
            throw new DomainException('The tuition contract is not an unchanged two-month installment schedule.');
        }

        $invoiceStmt = $this->conn->prepare("SELECT id, title, billing_period_key, installment_no,
                installment_count, total_amount, discount_amount, paid_amount, status,
                late_fee_applied, late_fee_amount
            FROM fee_invoices
            WHERE institution_id=? AND student_id=? AND session_id=? AND fee_assignment_id=?
              AND status<>'cancelled' ORDER BY installment_no, id FOR UPDATE");
        if (!$invoiceStmt) throw new RuntimeException('Unable to lock tuition invoices.');
        $assignmentId = (int)$assignment['id'];
        $invoiceStmt->bind_param('iiii', $this->institutionId, $studentId, $sessionId, $assignmentId);
        $invoiceStmt->execute();
        $invoices = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $invoiceStmt->close();
        if (count($invoices) !== 2) throw new DomainException('Exactly two tuition installments must have been issued.');
        [$paid, $unpaid] = $invoices;
        if ((int)$paid['installment_no'] !== 1 || (int)$unpaid['installment_no'] !== 2
            || (int)$paid['installment_count'] !== $count || (int)$unpaid['installment_count'] !== $count
            || (string)$paid['billing_period_key'] !== 'installment:1'
            || (string)$unpaid['billing_period_key'] !== 'installment:2'
            || (string)$paid['status'] !== 'paid' || (string)$unpaid['status'] !== 'unpaid'
            || abs((float)$paid['total_amount'] - $monthly) > 0.009
            || abs((float)$paid['paid_amount'] - $monthly) > 0.009
            || abs((float)$unpaid['total_amount'] - $monthly) > 0.009
            || (float)$unpaid['paid_amount'] > 0.009
            || (float)$paid['discount_amount'] > 0.009 || (float)$unpaid['discount_amount'] > 0.009
            || (int)$paid['late_fee_applied'] || (int)$unpaid['late_fee_applied']
            || (float)$paid['late_fee_amount'] > 0.009 || (float)$unpaid['late_fee_amount'] > 0.009) {
            throw new DomainException('The issued tuition invoices no longer match the paid-first, unpaid-second schedule.');
        }

        $itemsStmt = $this->conn->prepare("SELECT id, fee_plan_item_id, fee_assignment_id, fee_head_code,
                fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order
            FROM fee_invoice_items WHERE institution_id=? AND invoice_id=? ORDER BY id FOR UPDATE");
        if (!$itemsStmt) throw new RuntimeException('Unable to lock tuition invoice items.');
        $paidId = (int)$paid['id'];
        $itemsStmt->bind_param('ii', $this->institutionId, $paidId);
        $itemsStmt->execute();
        $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemsStmt->close();
        if (count($items) !== 1 || (int)$items[0]['fee_assignment_id'] !== $assignmentId
            || !in_array((string)$items[0]['category_type'], ['tuition', 'tuition_academic'], true)
            || abs((float)$items[0]['amount'] - $monthly) > 0.009
            || abs((float)$items[0]['paid_amount'] - $monthly) > 0.009
            || (float)$items[0]['discount_amount'] > 0.009) {
            throw new DomainException('The paid tuition invoice cannot be safely itemized into two months.');
        }

        $paymentsStmt = $this->conn->prepare("SELECT status, amount FROM fee_payments
            WHERE institution_id=? AND invoice_id IN (?, ?) FOR UPDATE");
        if (!$paymentsStmt) throw new RuntimeException('Unable to verify captured payments.');
        $unpaidId = (int)$unpaid['id'];
        $paymentsStmt->bind_param('iii', $this->institutionId, $paidId, $unpaidId);
        $paymentsStmt->execute();
        $payments = $paymentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $paymentsStmt->close();
        $captured = 0.0;
        foreach ($payments as $payment) {
            if ((string)$payment['status'] !== 'captured') {
                throw new DomainException('Reversed or pending payments require a separate finance review.');
            }
            $captured += (float)$payment['amount'];
        }
        if (!$payments || abs($captured - $monthly) > 0.009) {
            throw new DomainException('The recorded tuition payment does not match the bank-backed installment.');
        }
        return ['assignment' => $assignment, 'paid' => $paid, 'unpaid' => $unpaid,
            'item' => $items[0], 'monthly' => $monthly, 'installment_count' => $count];
    }

    private function applyPaidAdvanceHalf(array $candidate, array $request): array {
        $paid = $candidate['paid'];
        $unpaid = $candidate['unpaid'];
        $item = $candidate['item'];
        $monthly = (float)$candidate['monthly'];
        $half = round($monthly / 2, 2);
        if (abs($half * 2 - $monthly) > 0.009) {
            throw new DomainException('The monthly tuition charge cannot be divided into equal half-fee months.');
        }
        $count = (int)$candidate['installment_count'];
        $paidId = (int)$paid['id'];
        $unpaidId = (int)$unpaid['id'];
        $itemId = (int)$item['id'];
        $reason = 'Approved Half tuition freeship; paid installment covers months 1 and 2'
            . ' [Request: ' . $request['authority_reference'] . ']';
        if (!empty($request['external_reference'])) $reason .= ' [Evidence: ' . $request['external_reference'] . ']';
        $title = preg_replace('/\s*\(Installment 1\/\d+\)$/u', '', (string)$paid['title']);
        $title = mb_substr((string)$title, 0, 180) . " (Installments 1-2/{$count})";
        $updatePaid = $this->conn->prepare("UPDATE fee_invoices SET title=?, billing_period_key='installments:1-2',
            discount_amount=?, discount_reason=?
            WHERE id=? AND institution_id=? AND status='paid' AND paid_amount=? AND total_amount=?");
        if (!$updatePaid) throw new RuntimeException('Unable to prepare the paid tuition correction.');
        $updatePaid->bind_param('sdsiidd', $title, $monthly, $reason, $paidId, $this->institutionId, $monthly, $monthly);
        if (!$updatePaid->execute() || $updatePaid->affected_rows !== 1) {
            $updatePaid->close();
            throw new RuntimeException('The paid tuition invoice changed during approval.');
        }
        $updatePaid->close();

        $base = mb_substr((string)$item['fee_head_title'], 0, 190);
        $firstLabel = $base . " (Month 1/{$count}; Half Freeship)";
        $secondLabel = $base . " (Month 2/{$count}; Half Freeship)";
        $updateItem = $this->conn->prepare("UPDATE fee_invoice_items
            SET fee_head_title=?, discount_amount=?, paid_amount=?
            WHERE id=? AND institution_id=? AND invoice_id=? AND amount=? AND discount_amount=0 AND paid_amount=?");
        if (!$updateItem) throw new RuntimeException('Unable to prepare the first half-fee line.');
        $updateItem->bind_param('sddiiidd', $firstLabel, $half, $half, $itemId, $this->institutionId, $paidId, $monthly, $monthly);
        if (!$updateItem->execute() || $updateItem->affected_rows !== 1) {
            $updateItem->close();
            throw new RuntimeException('The paid tuition line changed during approval.');
        }
        $updateItem->close();

        $insertItem = $this->conn->prepare("INSERT INTO fee_invoice_items
            (institution_id, invoice_id, fee_plan_item_id, fee_assignment_id, fee_head_code,
             fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$insertItem) throw new RuntimeException('Unable to prepare the second half-fee line.');
        $planItemId = $item['fee_plan_item_id'] !== null ? (int)$item['fee_plan_item_id'] : null;
        $assignmentId = (int)$candidate['assignment']['id'];
        $headCode = $item['fee_head_code'];
        $category = (string)$item['category_type'];
        $sortOrder = (int)$item['sort_order'] + 1;
        $insertItem->bind_param('iiiisssdddi', $this->institutionId, $paidId, $planItemId,
            $assignmentId, $headCode, $secondLabel, $category, $monthly, $half, $half, $sortOrder);
        if (!$insertItem->execute()) {
            $insertItem->close();
            throw new RuntimeException('Unable to create the second half-fee line.');
        }
        $insertItem->close();

        $cancel = $this->conn->prepare("UPDATE fee_invoices SET status='cancelled', discount_reason=?
            WHERE id=? AND institution_id=? AND status='unpaid' AND paid_amount=0 AND total_amount=?");
        if (!$cancel) throw new RuntimeException('Unable to prepare the duplicate invoice cancellation.');
        $cancelReason = 'Superseded by paid two-month half-freeship invoice #' . $paidId
            . ' [Request: ' . $request['authority_reference'] . ']';
        $cancel->bind_param('siid', $cancelReason, $unpaidId, $this->institutionId, $monthly);
        if (!$cancel->execute() || $cancel->affected_rows !== 1) {
            $cancel->close();
            throw new RuntimeException('The unpaid duplicate tuition invoice changed during approval.');
        }
        $cancel->close();
        return ['paid_invoice_id' => $paidId, 'cancelled_invoice_id' => $unpaidId,
            'paid_invoice_previous' => $paid, 'paid_item_previous' => $item,
            'unpaid_invoice_previous' => $unpaid];
    }

    public function previewPaidAdvanceHalf(int $studentId, int $admissionId, int $sessionId): array {
        $this->conn->begin_transaction();
        try {
            $candidate = $this->paidAdvanceHalfCandidate($studentId, $admissionId, $sessionId);
            $this->conn->rollback();
            $monthly = (float)$candidate['monthly'];
            $count = (int)$candidate['installment_count'];
            return ['status' => 'success', 'paid_invoice_id' => (int)$candidate['paid']['id'],
                'unpaid_invoice_id' => (int)$candidate['unpaid']['id'],
                'admission_unchanged' => true, 'captured_tuition' => $monthly,
                'covered_months' => 2, 'half_monthly' => round($monthly / 2, 2),
                'future_months' => $count - 2,
                'future_tuition' => round(($count - 2) * $monthly / 2, 2),
                'tuition_contract_net' => round($count * $monthly / 2, 2)];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException
                ? $e->getMessage() : 'Unable to review this fee schedule.'];
        }
    }

    /**
     * Resolves all eligible approver user IDs for the current institution.
     */
    public function getEligibleApproverIds(bool $fresh = false): array {
        if ($fresh || $this->cachedEligibleApproverIds === null) {
            $eligible = $this->getEligibleApprovers(0);
            $this->cachedEligibleApproverIds = array_map(static fn(array $u): int => (int)$u['id'], $eligible);
        }
        return $this->cachedEligibleApproverIds;
    }

    /**
     * Resolve only users currently attached to pending requests.
     *
     * Inbox queries need to know whether existing assignments are still valid; they do
     * not need to scan every staff account in the institution. Keeping this candidate
     * set narrow avoids loading and resolving thousands of unrelated users on each page.
     */
    private function getEligiblePendingAssigneeIds(bool $fresh = false): array {
        if (!$fresh && $this->cachedEligiblePendingAssigneeIds !== null) {
            return $this->cachedEligiblePendingAssigneeIds;
        }

        $stmt = $this->conn->prepare("SELECT DISTINCT u.id, u.role, u.permissions
            FROM fee_exemption_assignees fea
            INNER JOIN fee_exemptions fe
                ON fe.id = fea.exemption_id
               AND fe.institution_id = fea.institution_id
               AND fe.status = 'pending'
            INNER JOIN users u
                ON u.id = fea.approver_user_id
               AND u.institution_id = fea.institution_id
            WHERE fea.institution_id = ?
              AND fea.assignment_status = 'pending'
              AND u.staff_status = 'active'
              AND u.blocked = 0");
        if (!$stmt) {
            return $this->cachedEligiblePendingAssigneeIds = [];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($users)) {
            return $this->cachedEligiblePendingAssigneeIds = [];
        }

        $customRolePerms = [];
        $roleStmt = $this->conn->prepare("SELECT role_slug, permissions FROM roles WHERE institution_id = ?");
        if ($roleStmt) {
            $roleStmt->bind_param('i', $this->institutionId);
            $roleStmt->execute();
            $roleResult = $roleStmt->get_result();
            while ($role = $roleResult->fetch_assoc()) {
                $customRolePerms[strtolower(trim((string)$role['role_slug']))] = array_values(
                    array_filter(array_map('trim', explode(',', (string)$role['permissions'])))
                );
            }
            $roleStmt->close();
        }

        $eligibleIds = [];
        foreach ($users as $user) {
            $effectivePermissions = RolePermissionCatalog::resolveEffectivePermissions(
                $this->conn,
                $this->institutionId,
                (string)($user['role'] ?? ''),
                $user['permissions'] !== null ? (string)$user['permissions'] : null,
                $customRolePerms
            );
            if (RolePermissionCatalog::hasPermission($effectivePermissions, 'approve_fee_exemption')) {
                $eligibleIds[] = (int)$user['id'];
            }
        }

        return $this->cachedEligiblePendingAssigneeIds = $eligibleIds;
    }

    /**
     * Shared SQL subquery for counting valid active pending approvers for a given fee_exemptions alias.
     *
     * A valid active pending approver must:
     * - have assignment_status = 'pending';
     * - belong to the same institution;
     * - reference an active, non-blocked user;
     * - still possess approve_fee_exemption through canonical RBAC resolution.
     */
    private function getValidPendingApproverCountSql(string $feAlias = 'fe'): string {
        $eligibleIds = $this->getEligiblePendingAssigneeIds();
        if (empty($eligibleIds)) {
            return "0";
        }
        $idList = implode(',', array_map('intval', $eligibleIds));
        return "(SELECT COUNT(*) FROM fee_exemption_assignees fea
                 WHERE fea.exemption_id = {$feAlias}.id
                   AND fea.institution_id = {$feAlias}.institution_id
                   AND fea.assignment_status = 'pending'
                   AND fea.approver_user_id IN ({$idList}))";
    }

    /**
     * Shared SQL condition checking if a concession request has zero valid active pending approvers.
     */
    private function getAssignmentRequiredConditionSql(string $feAlias = 'fe'): string {
        $subquery = $this->getValidPendingApproverCountSql($feAlias);
        return "{$subquery} = 0";
    }

    /**
     * Checks whether a concession request currently has zero valid active pending approvers.
     */
    public function isAssignmentRequired(int $exemptionId): bool {
        if ($exemptionId <= 0) return false;
        $arCondition = $this->getAssignmentRequiredConditionSql('fe');
        $stmt = $this->conn->prepare("SELECT 1 FROM fee_exemptions fe WHERE fe.id = ? AND fe.institution_id = ? AND fe.status = 'pending' AND {$arCondition} LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('ii', $exemptionId, $this->institutionId);
        $stmt->execute();
        $isAr = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $isAr;
    }

    /**
     * Server-side revalidation of submitted approver user IDs. Never trusts submitted values.
     */
    public function validateApprovers(array $approverUserIds, int $excludeUserId): array {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $approverUserIds), static fn(int $id): bool => $id > 0)));
        if (empty($cleanIds)) {
            throw new DomainException('At least one eligible approver must be selected.');
        }

        $eligibleMap = [];
        foreach ($this->getEligibleApprovers($excludeUserId) as $app) {
            $eligibleMap[(int)$app['id']] = $app;
        }

        $validated = [];
        foreach ($cleanIds as $id) {
            if ($id === $excludeUserId) {
                throw new DomainException('Requesters cannot assign approval to themselves.');
            }
            if (!isset($eligibleMap[$id])) {
                throw new DomainException("Selected approver #{$id} is not eligible to approve concessions in this institution.");
            }
            $validated[] = $eligibleMap[$id];
        }

        return $validated;
    }

    public function request(
        int $studentId,
        int $admissionId,
        int $sessionId,
        string $concessionType,
        string $reason,
        string $externalReference,
        int $actorUserId,
        string $actorEmail,
        bool $manageTransaction = true,
        array $approverUserIds = [],
        string $feeScope = '',
        string $adjustmentMode = 'standard'
    ): array {
        $reason = trim($reason);
        $externalReference = trim($externalReference);
        if (!in_array($concessionType, ['Quarter', 'Half', 'Full', 'Exempted'], true)
            && !(in_array($adjustmentMode, ['future_amendment', 'settled_reversal'], true) && $concessionType === 'None')
            && !($adjustmentMode === 'paid_lump_sum_10' && $concessionType === 'LumpSum10')) {
            return ['status' => 'error', 'message' => 'Select a valid concession requiring approval.'];
        }
        if ($concessionType === 'Exempted' && !in_array($feeScope, ['admission', 'tuition', 'both'], true)) {
            return ['status' => 'error', 'message' => 'Select whether the admission fee, tuition fee, or both fee packages are being exempted.'];
        }
        $feeScope = $this->normalizeFeeScope($concessionType, $feeScope);
        if (!in_array($adjustmentMode, ['standard', 'paid_advance_two_months', 'paid_mixed_three_months', 'paid_mixed_first_month', 'future_amendment', 'settled_reversal', 'paid_lump_sum_10'], true)) {
            return ['status' => 'error', 'message' => 'Invalid concession adjustment mode.'];
        }
        if ($adjustmentMode === 'paid_advance_two_months' && ($concessionType !== 'Half' || $feeScope !== 'tuition')) {
            return ['status' => 'error', 'message' => 'The paid advance correction requires Half tuition freeship.'];
        }
        if ($adjustmentMode === 'paid_mixed_three_months' && ($concessionType !== 'Half' || $feeScope !== 'tuition')) {
            return ['status' => 'error', 'message' => 'The paid mixed-invoice correction requires Half tuition freeship.'];
        }
        if ($adjustmentMode === 'paid_mixed_first_month' && ($concessionType !== 'Half' || $feeScope !== 'tuition')) {
            return ['status' => 'error', 'message' => 'The paid first-month correction requires Half tuition freeship.'];
        }
        if ($adjustmentMode === 'future_amendment' && $feeScope !== 'tuition') {
            return ['status' => 'error', 'message' => 'Future concession amendments currently apply to tuition only.'];
        }
        if ($adjustmentMode === 'paid_lump_sum_10' && ($concessionType !== 'LumpSum10' || $feeScope !== 'tuition')) {
            return ['status' => 'error', 'message' => 'The paid lump-sum correction requires the fixed 10% tuition discount.'];
        }
        if ($adjustmentMode === 'settled_reversal' && ($concessionType !== 'None' || $feeScope !== 'tuition')) {
            return ['status' => 'error', 'message' => 'Settled concession removal applies to tuition only.'];
        }
        if ($studentId <= 0 || $admissionId <= 0 || $sessionId <= 0) {
            return ['status' => 'error', 'message' => 'A valid student admission and session are required.'];
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Exemption reason must be between 5 and 500 characters.'];
        }
        if (mb_strlen($externalReference) > 150) {
            return ['status' => 'error', 'message' => 'External office-order reference cannot exceed 150 characters.'];
        }
        if ($adjustmentMode === 'paid_lump_sum_10' && $externalReference === '') {
            return ['status' => 'error', 'message' => 'An office-order or management authorization reference is required for this correction.'];
        }

        try {
            $validatedApprovers = $this->validateApprovers($approverUserIds, $actorUserId);
        } catch (DomainException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }

        if ($manageTransaction) $this->conn->begin_transaction();
        try {
            $scope = $this->conn->prepare("SELECT sa.id, s.name AS student_name, s.roll_no FROM student_admissions sa
                INNER JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
                INNER JOIN academic_sessions sess ON sess.id = sa.academic_session_id AND sess.institution_id = sa.institution_id
                WHERE sa.id = ? AND sa.student_id = ? AND sa.academic_session_id = ? AND sa.institution_id = ? FOR UPDATE");
            if (!$scope) throw new RuntimeException('Unable to validate exemption scope.');
            $scope->bind_param('iiii', $admissionId, $studentId, $sessionId, $this->institutionId);
            $scope->execute();
            $admission = $scope->get_result()->fetch_assoc();
            $scope->close();
            if (!$admission) throw new DomainException('The admission does not belong to this institution and session.');

            $previousType = null;
            if ($adjustmentMode === 'future_amendment') {
                $amendment = $this->futureAmendmentState($studentId, $admissionId, $sessionId, $concessionType, true);
                $previousType = $amendment['previous_type'];
            } elseif ($adjustmentMode === 'settled_reversal') {
                $amendment = $this->settledRemovalState($studentId, $admissionId, $sessionId, true);
                $previousType = $amendment['previous_type'];
            } elseif ($adjustmentMode === 'paid_lump_sum_10') {
                $this->paidLumpSum10State($studentId, $admissionId, $sessionId, true);
                $previousType = 'None';
            }

            if (!in_array($adjustmentMode, ['future_amendment', 'settled_reversal', 'paid_lump_sum_10'], true)) {
                $discountPolicy = $this->conn->prepare("SELECT id
                FROM student_fee_plan_assignments
                WHERE institution_id = ? AND session_id = ? AND admission_id = ? AND student_id = ?
                  AND status = 'active' AND (discount_policy_id IS NOT NULL OR contract_discount_amount > 0.009)
                  AND " . $this->feeScopeSql($feeScope) . "
                ORDER BY id
                LIMIT 1 FOR UPDATE");
            if (!$discountPolicy) throw new RuntimeException('Unable to verify payment discount eligibility.');
                $discountPolicy->bind_param('iiii', $this->institutionId, $sessionId, $admissionId, $studentId);
                $discountPolicy->execute();
                $hasPaymentDiscount = (bool)$discountPolicy->get_result()->fetch_assoc();
                $discountPolicy->close();
                if ($hasPaymentDiscount) {
                    throw new DomainException('This fee contract already has a payment discount. Remove it through the controlled finance adjustment workflow before requesting a concession.');
                }
            }

            $paymentActivity = $this->conn->prepare("SELECT i.id, i.title, i.total_amount, i.discount_amount,
                    i.paid_amount, i.status, i.late_fee_applied, i.late_fee_amount, fp.plan_type,
                    a.financial_purpose AS assignment_purpose,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type = 'admission') AS has_admission_items,
                    (SELECT COUNT(*) FROM fee_payments p
                       WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id) AS payment_count
                FROM fee_invoices i
                LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
                LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.student_id = ? AND i.session_id = ? AND i.status <> 'cancelled'
                ORDER BY i.id FOR UPDATE");
            if (!$paymentActivity) throw new RuntimeException('Unable to verify existing payment activity.');
            $paymentActivity->bind_param('iii', $this->institutionId, $studentId, $sessionId);
            $paymentActivity->execute();
            $scopeInvoices = $paymentActivity->get_result()->fetch_all(MYSQLI_ASSOC);
            $paymentActivity->close();
            if (in_array($adjustmentMode, ['paid_advance_two_months', 'paid_mixed_three_months', 'paid_mixed_first_month'], true)) {
                $candidate = match ($adjustmentMode) {
                    'paid_advance_two_months' => $this->paidAdvanceHalfCandidate($studentId, $admissionId, $sessionId),
                    'paid_mixed_three_months' => $this->paidMixedHalfCandidate($studentId, $admissionId, $sessionId),
                    default => $this->paidMixedFirstMonthCandidate($studentId, $admissionId, $sessionId),
                };
                $targetRows = match ($adjustmentMode) {
                    'paid_advance_two_months' => [$candidate['paid'], $candidate['unpaid']],
                    'paid_mixed_three_months' => [$candidate['mixed'], $candidate['paid'], $candidate['unpaid']],
                    default => array_merge([$candidate['mixed']], $candidate['open']),
                };
                $targetIds = array_map(static fn(array $row): int => (int)$row['id'], $targetRows);
                foreach ($scopeInvoices as $scopeInvoice) {
                    $eligibility = $this->concessionInvoiceEligibility($scopeInvoice, $concessionType, $feeScope);
                    if ($eligibility['targeted'] && !in_array((int)$scopeInvoice['id'], $targetIds, true)) {
                        throw new DomainException('Another tuition invoice must be reviewed before this correction.');
                    }
                }
            }
            $hasTargetPaymentActivity = false;
            foreach ($scopeInvoices as $scopeInvoice) {
                $eligibility = $this->concessionInvoiceEligibility($scopeInvoice, $concessionType, $feeScope);
                if ($eligibility['targeted'] && $eligibility['has_payment']) {
                    $hasTargetPaymentActivity = true;
                    break;
                }
            }
            if ($hasTargetPaymentActivity && $adjustmentMode === 'standard') {
                throw new DomainException('A concession request cannot be opened after payment activity. Use the refund or credit workflow.');
            }

            $insert = $this->conn->prepare("INSERT INTO fee_exemptions
                (institution_id, session_id, student_id, admission_id, requested_concession_type, previous_concession_type, requested_fee_scope, adjustment_mode, reason, authority_reference, external_reference, requested_by_user_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, ?)");
            if (!$insert) throw new RuntimeException('Unable to prepare concession request.');
            $requesterId = $actorUserId > 0 ? $actorUserId : null;
            $insert->bind_param('iiiissssssi', $this->institutionId, $sessionId, $studentId, $admissionId, $concessionType, $previousType, $feeScope, $adjustmentMode, $reason, $externalReference, $requesterId);
            if (!$insert->execute()) {
                $duplicate = $insert->errno === 1062;
                $message = $insert->error;
                $insert->close();
                if ($duplicate) throw new DomainException('A pending concession request already exists for this student and session.');
                throw new RuntimeException('Unable to save concession request: ' . $message);
            }
            $requestId = (int)$this->conn->insert_id;
            $insert->close();

            $requestNumber = 'FEX-' . date('Y') . '-' . str_pad((string)$requestId, 6, '0', STR_PAD_LEFT);
            $numberStmt = $this->conn->prepare("UPDATE fee_exemptions SET authority_reference = ? WHERE id = ? AND institution_id = ?");
            if (!$numberStmt) throw new RuntimeException('Unable to prepare exemption request number.');
            $numberStmt->bind_param('sii', $requestNumber, $requestId, $this->institutionId);
            $numberStmt->execute();
            if ($numberStmt->affected_rows !== 1) throw new RuntimeException('Unable to assign exemption request number.');
            $numberStmt->close();

            // Insert targeted assignees
            $assigneeStmt = $this->conn->prepare("INSERT INTO fee_exemption_assignees
                (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, assigned_at)
                VALUES (?, ?, ?, ?, 'pending', NOW())");
            if (!$assigneeStmt) throw new RuntimeException('Unable to prepare assignee record.');

            foreach ($validatedApprovers as $approver) {
                $appUserId = (int)$approver['id'];
                $assigneeStmt->bind_param('iiii', $this->institutionId, $requestId, $appUserId, $requesterId);
                if (!$assigneeStmt->execute()) {
                    $err = $assigneeStmt->error;
                    $assigneeStmt->close();
                    throw new RuntimeException('Unable to assign approver: ' . $err);
                }
            }
            $assigneeStmt->close();

            $approverNames = array_column($validatedApprovers, 'name');
            $approverIds = array_column($validatedApprovers, 'id');

            $this->recordAudit('FEE_EXEMPTION_REQUESTED', $requestId, $studentId, $actorUserId, $actorEmail,
                'Fee concession requested and awaiting authority approval.', [
                    'session_id' => $sessionId,
                    'admission_id' => $admissionId,
                    'requested_concession_type' => $concessionType,
                    'requested_fee_scope' => $feeScope,
                    'request_number' => $requestNumber,
                    'external_reference' => $externalReference,
                ]);

            $this->recordAudit('FEE_EXEMPTION_APPROVERS_ASSIGNED', $requestId, $studentId, $actorUserId, $actorEmail,
                'Fee concession approval assigned to: ' . implode(', ', $approverNames) . '.', [
                    'session_id' => $sessionId,
                    'admission_id' => $admissionId,
                    'request_number' => $requestNumber,
                    'requested_concession_type' => $concessionType,
                    'requested_fee_scope' => $feeScope,
                    'assigned_approver_ids' => $approverIds,
                    'assigned_approver_names' => $approverNames,
                ]);

            $requestLabel = $adjustmentMode === 'settled_reversal' ? 'Settled tuition concession removal' : $this->concessionLabel($concessionType, $feeScope);
            $emailDeliveries = $this->stageApprovalEmails($requestId, $requestNumber, $requestLabel, (string)$admission['student_name'], (string)$admission['roll_no'], $validatedApprovers);

            if ($manageTransaction) $this->conn->commit();
            if ($manageTransaction) {
                foreach ($emailDeliveries as &$emailDelivery) {
                    $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
                }
                unset($emailDelivery);
            }

            return [
                'status' => 'success',
                'message' => $requestLabel . ' request ' . $requestNumber . ' submitted. Pending approval from: ' . implode(', ', $approverNames),
                'exemption_id' => $requestId,
                'request_number' => $requestNumber,
                'assigned_approvers' => $validatedApprovers,
                'approver_names' => $approverNames,
                'approval_email_deliveries' => $emailDeliveries,
            ];
        } catch (Throwable $e) {
            if ($manageTransaction) $this->conn->rollback();
            if (!$manageTransaction) throw $e;
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to submit the fee concession request.'];
        }
    }

    private function stageApprovalEmails(int $exemptionId, string $requestNumber, string $concessionType, string $studentName, string $rollNo, array $approvers): array {
        $deliveries = [];
        $approvalUrl = EmailService::getAppBaseUrl('my-approvals?tab=pending');
        foreach ($approvers as $approver) {
            $email = strtolower(trim((string)($approver['email'] ?? '')));
            $host = strtolower((string)substr(strrchr($email, '@') ?: '', 1));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $host === ''
                || in_array($host, ['example.com', 'example.net', 'example.org'], true)
                || str_ends_with($host, '.local') || str_ends_with($host, '.invalid') || str_ends_with($host, '.test')) {
                $deliveries[] = ['status' => 'skipped', 'accepted' => false, 'recipient_user_id' => (int)$approver['id'], 'message' => 'Approver has no deliverable email address.'];
                continue;
            }
            $deliveries[] = EmailService::sendFeeExemptionApprovalRequest($this->institutionId, $email, [
                'approver_name' => (string)$approver['name'],
                'request_number' => $requestNumber,
                'concession_type' => $concessionType,
                'student_name' => $studentName,
                'roll_no' => $rollNo,
                'approval_url' => $approvalUrl,
            ], [
                'business_type' => 'fee_exemption_approval',
                'business_id' => (string)$exemptionId,
                'recipient_owner_type' => 'user',
                'recipient_owner_id' => (int)$approver['id'],
                'idempotency_key' => 'fee-exemption-approval-' . $this->institutionId . '-' . $exemptionId . '-' . (int)$approver['id'],
                'transactional_outbox' => true,
            ]);
        }
        return $deliveries;
    }

    private function stageDecisionEmails(array $request, string $decision, string $rejectionReason = ''): array {
        $recipients = [];
        $studentEmail = strtolower(trim((string)($request['student_email'] ?? '')));
        if (filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
            $recipients[] = ['email' => $studentEmail, 'owner_type' => 'student', 'role' => 'student'];
        }
        $guardianEmail = strtolower(trim((string)($request['parent_email'] ?? '')));
        if (filter_var($guardianEmail, FILTER_VALIDATE_EMAIL) && $guardianEmail !== $studentEmail) {
            $recipients[] = ['email' => $guardianEmail, 'owner_type' => 'student_guardian', 'role' => 'guardian'];
        }
        if (!$recipients) {
            return [['status' => 'skipped', 'accepted' => false, 'message' => 'Student and guardian have no valid email address.']];
        }

        $deliveries = [];
        foreach ($recipients as $recipient) {
            $delivery = EmailService::sendTemplateResult(
            $this->institutionId,
            $recipient['email'],
            $decision === 'approved' ? 'fee_exemption_approved' : 'fee_exemption_rejected',
            [
                'student_name' => (string)($request['student_name'] ?? ''),
                'student_reference' => (string)($request['student_reference'] ?? ''),
                'request_number' => (string)($request['authority_reference'] ?? ''),
                'concession_type' => $this->concessionLabel((string)($request['requested_concession_type'] ?? ''), $request['requested_fee_scope'] ?? null),
                'decision' => ucfirst($decision),
                'rejection_reason' => $rejectionReason,
            ],
            'FINANCE',
            'normal',
            [
                'business_type' => 'fee_exemption_decision',
                'business_id' => (int)$request['id'] . ':' . $decision,
                'recipient_owner_type' => $recipient['owner_type'],
                'recipient_owner_id' => (int)$request['student_id'],
                'idempotency_key' => 'fee-exemption-decision-' . $this->institutionId . '-' . (int)$request['id'] . '-' . $decision . '-' . $recipient['role'],
                'transactional_outbox' => true,
            ]
            );
            if (($delivery['status'] ?? '') === 'failed') {
                throw new RuntimeException('Concession-decision email could not be staged for delivery.');
            }
            $deliveries[] = $delivery;
        }
        return $deliveries;
    }

    public function list(array $filters = []): array {
        $status = strtolower(trim((string)($filters['status'] ?? 'all')));
        $where = ['fe.institution_id = ?'];
        $types = 'i';
        $params = [$this->institutionId];
        if ($this->activeSessionId) {
            $where[] = 'fe.session_id = ?';
            $types .= 'i';
            $params[] = $this->activeSessionId;
        }
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $where[] = 'fe.status = ?';
            $types .= 's';
            $params[] = $status;
        }
        $stmt = $this->conn->prepare("SELECT fe.*, s.name AS student_name, s.roll_no,
                sess.session_name, ru.name AS requested_by_name, au.name AS approved_by_name,
                ju.name AS rejected_by_name,
                (SELECT GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ', ')
                 FROM fee_exemption_assignees fea
                 INNER JOIN users u ON u.id = fea.approver_user_id AND u.institution_id = fea.institution_id
                 WHERE fea.exemption_id = fe.id AND fea.institution_id = fe.institution_id
                ) AS assigned_approver_names,
                {$this->getValidPendingApproverCountSql('fe')} AS assignee_count
            FROM fee_exemptions fe
            INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
            INNER JOIN academic_sessions sess ON sess.id = fe.session_id AND sess.institution_id = fe.institution_id
            LEFT JOIN users ru ON ru.id = fe.requested_by_user_id AND ru.institution_id = fe.institution_id
            LEFT JOIN users au ON au.id = fe.approved_by_user_id AND au.institution_id = fe.institution_id
            LEFT JOIN users ju ON ju.id = fe.rejected_by_user_id AND ju.institution_id = fe.institution_id
            WHERE " . implode(' AND ', $where) . " ORDER BY (fe.status = 'pending') DESC, fe.requested_at DESC LIMIT 250");
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Loads requests assigned to the logged-in user for the "My Approvals" inbox.
     * Accessible without Finance module permissions.
     */
    public function getMyApprovals(int $userId, array $filters = [], bool $canManageAssignments = false): array {
        if ($userId <= 0) return [];
        $tab = strtolower(trim((string)($filters['tab'] ?? 'pending')));
        $search = trim((string)($filters['q'] ?? ''));

        if ($tab === 'assignment_required') {
            if (!$canManageAssignments) return [];
            $where = [
                'fe.institution_id = ?',
                "fe.status = 'pending'",
                $this->getAssignmentRequiredConditionSql('fe'),
                "(fe.requested_by_user_id IS NULL OR fe.requested_by_user_id != ?)"
            ];
            $types = 'ii';
            $params = [$this->institutionId, $userId];
            if ($search !== '') {
                $where[] = "(s.name LIKE ? OR s.roll_no LIKE ? OR fe.authority_reference LIKE ? OR sa.provisional_reference LIKE ?)";
                $types .= 'ssss';
                $sWild = '%' . $search . '%';
                $params[] = $sWild;
                $params[] = $sWild;
                $params[] = $sWild;
                $params[] = $sWild;
            }
            $sql = "SELECT fe.*, 'pending' AS assignment_status, NULL AS assigned_at, NULL AS completed_at,
                           1 AS assignment_required,
                           s.name AS student_name, s.roll_no,
                           sa.class_name, sa.section, sa.shift, sa.provisional_reference,
                           sess.session_name,
                           t.name AS technology_name,
                           ru.name AS requested_by_name,
                           au.name AS approved_by_name,
                           ju.name AS rejected_by_name
                    FROM fee_exemptions fe
                    INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
                    INNER JOIN academic_sessions sess ON sess.id = fe.session_id AND sess.institution_id = fe.institution_id
                    INNER JOIN student_admissions sa ON sa.id = fe.admission_id AND sa.institution_id = fe.institution_id
                    LEFT JOIN departments d ON d.id = sa.department_id AND d.institution_id = fe.institution_id
                    LEFT JOIN technologies t ON t.id = sa.technology_id AND t.dept_id = d.id
                    LEFT JOIN users ru ON ru.id = fe.requested_by_user_id AND ru.institution_id = fe.institution_id
                    LEFT JOIN users au ON au.id = fe.approved_by_user_id AND au.institution_id = fe.institution_id
                    LEFT JOIN users ju ON ju.id = fe.rejected_by_user_id AND ju.institution_id = fe.institution_id
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY fe.requested_at DESC LIMIT 250";

            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows;
        }

        $where = [
            'fe.institution_id = ?',
            'fea.approver_user_id = ?',
            "(
                (fe.status = 'pending' AND fea.assignment_status = 'pending')
                OR
                (fe.status IN ('approved', 'rejected') AND (fea.assignment_status = 'completed' OR (fea.assignment_status = 'closed' AND fea.closure_reason = 'peer_decided')))
            )"
        ];
        $types = 'ii';
        $params = [$this->institutionId, $userId];

        if ($tab === 'pending') {
            $where[] = "fe.status = 'pending' AND fea.assignment_status = 'pending'";
        } elseif ($tab === 'approved') {
            $where[] = "fe.status = 'approved'";
        } elseif ($tab === 'rejected') {
            $where[] = "fe.status = 'rejected'";
        }

        if ($search !== '') {
            $where[] = "(s.name LIKE ? OR s.roll_no LIKE ? OR fe.authority_reference LIKE ? OR sa.provisional_reference LIKE ?)";
            $types .= 'ssss';
            $sWild = '%' . $search . '%';
            $params[] = $sWild;
            $params[] = $sWild;
            $params[] = $sWild;
            $params[] = $sWild;
        }

        $sql = "SELECT fe.*, fea.assignment_status, fea.assigned_at, fea.completed_at,
                       s.name AS student_name, s.roll_no,
                       sa.class_name, sa.section, sa.shift, sa.provisional_reference,
                       sess.session_name,
                       t.name AS technology_name,
                       ru.name AS requested_by_name,
                       au.name AS approved_by_name,
                       ju.name AS rejected_by_name
                FROM fee_exemption_assignees fea
                INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id AND fe.institution_id = fea.institution_id
                INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
                INNER JOIN academic_sessions sess ON sess.id = fe.session_id AND sess.institution_id = fe.institution_id
                INNER JOIN student_admissions sa ON sa.id = fe.admission_id AND sa.institution_id = fe.institution_id
                LEFT JOIN departments d ON d.id = sa.department_id AND d.institution_id = fe.institution_id
                LEFT JOIN technologies t ON t.id = sa.technology_id AND t.dept_id = d.id
                LEFT JOIN users ru ON ru.id = fe.requested_by_user_id AND ru.institution_id = fe.institution_id
                LEFT JOIN users au ON au.id = fe.approved_by_user_id AND au.institution_id = fe.institution_id
                LEFT JOIN users ju ON ju.id = fe.rejected_by_user_id AND ju.institution_id = fe.institution_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY (fe.status = 'pending') DESC, fea.assigned_at DESC LIMIT 250";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Status counts for the "My Approvals" inbox tabs.
     */
    public function getMyApprovalsCounts(int $userId, bool $canManageAssignments = false): array {
        if ($userId <= 0) return ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0, 'assignment_required' => 0];

        $stmt = $this->conn->prepare("SELECT
            COUNT(CASE WHEN fe.status = 'pending' AND fea.assignment_status = 'pending' THEN 1 END) AS pending_count,
            COUNT(CASE WHEN fe.status = 'approved' AND (fea.assignment_status = 'completed' OR (fea.assignment_status = 'closed' AND fea.closure_reason = 'peer_decided')) THEN 1 END) AS approved_count,
            COUNT(CASE WHEN fe.status = 'rejected' AND (fea.assignment_status = 'completed' OR (fea.assignment_status = 'closed' AND fea.closure_reason = 'peer_decided')) THEN 1 END) AS rejected_count,
            COUNT(CASE WHEN (fe.status = 'pending' AND fea.assignment_status = 'pending') OR (fe.status IN ('approved', 'rejected') AND (fea.assignment_status = 'completed' OR (fea.assignment_status = 'closed' AND fea.closure_reason = 'peer_decided'))) THEN 1 END) AS total_count
        FROM fee_exemption_assignees fea
        INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id AND fe.institution_id = fea.institution_id
        WHERE fea.institution_id = ? AND fea.approver_user_id = ?");

        if (!$stmt) return ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0, 'assignment_required' => 0];
        $stmt->bind_param('ii', $this->institutionId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $assignmentRequiredCount = 0;
        if ($canManageAssignments) {
            $arCondition = $this->getAssignmentRequiredConditionSql('fe');
            $arStmt = $this->conn->prepare("SELECT COUNT(*) AS c
                FROM fee_exemptions fe
                WHERE fe.institution_id = ?
                  AND fe.status = 'pending'
                  AND {$arCondition}
                  AND (fe.requested_by_user_id IS NULL OR fe.requested_by_user_id != ?)");
            if ($arStmt) {
                $arStmt->bind_param('ii', $this->institutionId, $userId);
                $arStmt->execute();
                $arRow = $arStmt->get_result()->fetch_assoc();
                $assignmentRequiredCount = (int)($arRow['c'] ?? 0);
                $arStmt->close();
            }
        }

        return [
            'pending' => (int)($row['pending_count'] ?? 0),
            'approved' => (int)($row['approved_count'] ?? 0),
            'rejected' => (int)($row['rejected_count'] ?? 0),
            'total' => (int)($row['total_count'] ?? 0),
            'assignment_required' => $assignmentRequiredCount,
        ];
    }

    public function getCaseFile(int $exemptionId, ?int $viewingUserId = null, bool $canManageAssignments = false): ?array {
        if ($exemptionId <= 0) return null;

        $stmt = $this->conn->prepare("SELECT fe.*, s.name AS student_name, s.roll_no, s.father_name,
                sess.session_name, sa.class_name, sa.section, sa.shift, sa.admission_type,
                sa.roll_number AS admission_roll_number, sa.provisional_reference,
                d.name AS department_name, t.name AS technology_name,
                ru.name AS requested_by_name, au.name AS approved_by_name, ju.name AS rejected_by_name
            FROM fee_exemptions fe
            INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
            INNER JOIN academic_sessions sess ON sess.id = fe.session_id AND sess.institution_id = fe.institution_id
            INNER JOIN student_admissions sa ON sa.id = fe.admission_id AND sa.institution_id = fe.institution_id
            LEFT JOIN departments d ON d.id = sa.department_id AND d.institution_id = fe.institution_id
            LEFT JOIN technologies t ON t.id = sa.technology_id AND t.dept_id = d.id
            LEFT JOIN users ru ON ru.id = fe.requested_by_user_id AND ru.institution_id = fe.institution_id
            LEFT JOIN users au ON au.id = fe.approved_by_user_id AND au.institution_id = fe.institution_id
            LEFT JOIN users ju ON ju.id = fe.rejected_by_user_id AND ju.institution_id = fe.institution_id
            WHERE fe.id = ? AND fe.institution_id = ? LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $exemptionId, $this->institutionId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$request) return null;

        // Fetch assignees
        $assigneeStmt = $this->conn->prepare("SELECT fea.*, u.name AS approver_name, u.email AS approver_email, u.role AS approver_role, u.designation AS approver_designation
            FROM fee_exemption_assignees fea
            INNER JOIN users u ON u.id = fea.approver_user_id AND u.institution_id = fea.institution_id
            WHERE fea.exemption_id = ? AND fea.institution_id = ?
            ORDER BY fea.id ASC");
        $assignees = [];
        if ($assigneeStmt) {
            $assigneeStmt->bind_param('ii', $exemptionId, $this->institutionId);
            $assigneeStmt->execute();
            $assignees = $assigneeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $assigneeStmt->close();
        }

        $assignmentRequired = false;
        $viewDeniedReason = null;
        $isPending = ($request['status'] === 'pending');

        if ($isPending) {
            $assignmentRequired = $this->isAssignmentRequired($exemptionId);
        }

        $assignedNames = [];
        $eligibleIds = $this->getEligiblePendingAssigneeIds();
        if ($isPending) {
            foreach ($assignees as $a) {
                if ($a['assignment_status'] === 'pending' && in_array((int)$a['approver_user_id'], $eligibleIds, true)) {
                    $assignedNames[] = (string)$a['approver_name'];
                }
            }
        } else {
            foreach ($assignees as $a) {
                if ($a['assignment_status'] === 'completed' || ($a['assignment_status'] === 'closed' && ($a['closure_reason'] ?? '') === 'peer_decided')) {
                    $assignedNames[] = (string)$a['approver_name'];
                }
            }
        }

        if ($viewingUserId !== null && $viewingUserId > 0) {
            if ($isPending && $viewingUserId === (int)$request['requested_by_user_id']) {
                $viewDeniedReason = 'requester_self_decision';
            } else {
                $isAuthorized = false;
                if ($isPending) {
                    foreach ($assignees as $a) {
                        if ((int)$a['approver_user_id'] === $viewingUserId && $a['assignment_status'] === 'pending') {
                            $isAuthorized = true;
                            break;
                        }
                    }
                } else {
                    foreach ($assignees as $a) {
                        if ((int)$a['approver_user_id'] === $viewingUserId) {
                            if ($a['assignment_status'] === 'completed') {
                                $isAuthorized = true;
                                break;
                            }
                            if ($a['assignment_status'] === 'closed' && ($a['closure_reason'] ?? '') === 'peer_decided') {
                                $isAuthorized = true;
                                break;
                            }
                        }
                    }
                }

                if (!$isAuthorized && $canManageAssignments) {
                    $isAuthorized = true;
                }

                if (!$isAuthorized) {
                    $viewDeniedReason = 'unassigned_approver';
                }
            }
        }

        // Avoid loading sensitive financial details before authorization
        if ($viewDeniedReason !== null) {
            return [
                'request' => $request,
                'invoices' => [],
                'summary' => [
                    'gross_amount' => 0.0,
                    'requested_discount' => 0.0,
                    'projected_payable' => 0.0,
                    'paid_amount' => 0.0,
                ],
                'assignees' => $assignees,
                'assigned_names' => $assignedNames,
                'assignment_required' => $assignmentRequired,
                'view_denied_reason' => $viewDeniedReason,
            ];
        }

        $invoiceStmt = $this->conn->prepare("SELECT i.id, i.title, i.due_date, i.total_amount, i.discount_amount,
                i.fee_assignment_id, i.installment_no, i.installment_count,
                i.paid_amount, i.status, i.late_fee_applied, i.late_fee_amount, fp.plan_type,
                a.financial_purpose AS assignment_purpose,
                EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type = 'admission') AS has_admission_items,
                (SELECT COUNT(*) FROM fee_payments p WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id) AS payment_count
            FROM fee_invoices i
            LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
            LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
            WHERE i.institution_id = ? AND i.student_id = ? AND i.session_id = ? AND i.status <> 'cancelled'
            ORDER BY i.due_date, i.id");
        if (!$invoiceStmt) return null;
        $invoiceStmt->bind_param('iii', $this->institutionId, $request['student_id'], $request['session_id']);
        $invoiceStmt->execute();
        $invoices = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $invoiceStmt->close();

        $rate = match ((string)$request['requested_concession_type']) {
            'Quarter' => 0.25,
            'Half' => 0.50,
            'Full' => 0.75,
            'Exempted' => 1.0,
            'LumpSum10' => 0.10,
            default => 0.0,
        };
        $summary = ['gross_amount' => 0.0, 'requested_discount' => 0.0, 'projected_payable' => 0.0, 'paid_amount' => 0.0];
        $approvedPaidAdvance = (string)($request['adjustment_mode'] ?? 'standard') === 'paid_advance_two_months'
            && (string)$request['status'] === 'approved';
        foreach ($invoices as &$invoice) {
            $eligibility = $this->concessionInvoiceEligibility($invoice, (string)$request['requested_concession_type'], $request['requested_fee_scope'] ?? null);
            $gross = $eligibility['gross'];
            $eligible = $eligibility['eligible'];
            $requestedDiscount = $eligible ? round($gross * $rate, 2) : 0.0;
            if ($approvedPaidAdvance && $eligibility['targeted']) {
                $requestedDiscount = min($gross, max(0.0, (float)$invoice['discount_amount']));
            }
            $invoice['gross_amount'] = $gross;
            $invoice['eligible'] = $eligible;
            $invoice['requested_discount'] = $requestedDiscount;
            $invoice['projected_payable'] = round(max(0.0, $gross - $requestedDiscount), 2);
            $summary['gross_amount'] += $gross;
            $summary['requested_discount'] += $requestedDiscount;
            $summary['projected_payable'] += $invoice['projected_payable'];
            $summary['paid_amount'] += (float)$invoice['paid_amount'];
        }
        unset($invoice);
        if ((string)($request['adjustment_mode'] ?? 'standard') === 'paid_mixed_three_months') {
            $summary = ['gross_amount' => 0.0, 'requested_discount' => 0.0, 'projected_payable' => 0.0, 'paid_amount' => 0.0];
            $approved = (string)$request['status'] === 'approved';
            $mixedCandidate = $approved ? null : $this->paidMixedHalfCandidate((int)$request['student_id'], (int)$request['admission_id'], (int)$request['session_id']);
            foreach ($invoices as &$invoice) {
                $gross = round((float)$invoice['total_amount'] + (float)$invoice['discount_amount'], 2);
                $discount = (float)$invoice['discount_amount'];
                if (!$approved) {
                    if ($invoice['fee_assignment_id'] === null) {
                        $discount = (float)$mixedCandidate['half'];
                        $gross += $discount;
                    } elseif ((int)$invoice['installment_no'] === 2) {
                        $discount = (float)$invoice['total_amount'];
                        $gross += $discount;
                    } elseif ((int)$invoice['installment_no'] === 3) {
                        $gross = 0.0;
                        $discount = 0.0;
                    }
                }
                $invoice['gross_amount'] = $gross;
                $invoice['eligible'] = $discount > 0;
                $invoice['requested_discount'] = $discount;
                $invoice['projected_payable'] = max(0.0, $gross - $discount);
                $summary['gross_amount'] += $gross;
                $summary['requested_discount'] += $discount;
                $summary['projected_payable'] += $invoice['projected_payable'];
                $summary['paid_amount'] += (float)$invoice['paid_amount'];
            }
            unset($invoice);
        }
        if ((string)($request['adjustment_mode'] ?? 'standard') === 'paid_mixed_first_month') {
            $summary = ['gross_amount' => 0.0, 'requested_discount' => 0.0, 'projected_payable' => 0.0, 'paid_amount' => 0.0];
            $approved = (string)$request['status'] === 'approved';
            $candidate = $approved ? null : $this->paidMixedFirstMonthCandidate((int)$request['student_id'], (int)$request['admission_id'], (int)$request['session_id']);
            $mixedId = $approved ? 0 : (int)$candidate['mixed']['id'];
            $openIds = $approved ? [] : array_map(static fn(array $row): int => (int)$row['id'], $candidate['open']);
            foreach ($invoices as &$invoice) {
                $gross = round((float)$invoice['total_amount'] + (float)$invoice['discount_amount'], 2);
                $discount = (float)$invoice['discount_amount'];
                if (!$approved && (int)$invoice['id'] === $mixedId) {
                    $discount = (float)$candidate['half'];
                    $gross += $discount;
                } elseif (!$approved && in_array((int)$invoice['id'], $openIds, true)) {
                    $discount = (float)$candidate['half'];
                }
                $invoice['gross_amount'] = $gross;
                $invoice['eligible'] = $discount > 0;
                $invoice['requested_discount'] = $discount;
                $invoice['projected_payable'] = max(0.0, $gross - $discount);
                $summary['gross_amount'] += $gross;
                $summary['requested_discount'] += $discount;
                $summary['projected_payable'] += $invoice['projected_payable'];
                $summary['paid_amount'] += (float)$invoice['paid_amount'];
            }
            unset($invoice);
        }
        $heldTuition = null;
        if ((string)($request['adjustment_mode'] ?? 'standard') === 'standard'
            && $this->normalizeFeeScope((string)$request['requested_concession_type'], $request['requested_fee_scope'] ?? null) !== 'admission') {
            $heldTuition = $this->getHeldTuitionContract((int)$request['student_id'], (int)$request['admission_id'], (int)$request['session_id']);
            if ($heldTuition) {
                $heldGross = round((float)$heldTuition['contract_gross_amount'], 2);
                $heldDiscount = round($heldGross * $rate, 2);
                $summary['gross_amount'] += $heldGross;
                $summary['requested_discount'] += $heldDiscount;
                $summary['projected_payable'] += $heldGross - $heldDiscount;
            }
        }
        if ((string)($request['adjustment_mode'] ?? 'standard') === 'paid_advance_two_months' && !$approvedPaidAdvance) {
            $paidIndex = null;
            $unpaidIndex = null;
            foreach ($invoices as $index => $invoice) {
                if (($invoice['assignment_purpose'] ?? '') !== 'tuition') continue;
                if ((int)$invoice['installment_no'] === 1 && $invoice['status'] === 'paid') $paidIndex = $index;
                if ((int)$invoice['installment_no'] === 2 && $invoice['status'] === 'unpaid') $unpaidIndex = $index;
            }
            if ($paidIndex !== null && $unpaidIndex !== null) {
                $monthly = (float)$invoices[$paidIndex]['total_amount'];
                if (abs((float)$invoices[$unpaidIndex]['total_amount'] - $monthly) < 0.009) {
                    $invoices[$paidIndex]['gross_amount'] = round($monthly * 2, 2);
                    $invoices[$paidIndex]['eligible'] = true;
                    $invoices[$paidIndex]['requested_discount'] = $monthly;
                    $invoices[$paidIndex]['projected_payable'] = $monthly;
                    $invoices[$unpaidIndex]['gross_amount'] = 0.0;
                    $invoices[$unpaidIndex]['eligible'] = false;
                    $invoices[$unpaidIndex]['requested_discount'] = 0.0;
                    $invoices[$unpaidIndex]['projected_payable'] = 0.0;
                    $summary['requested_discount'] += $monthly - round($monthly * $rate, 2);
                    $summary['projected_payable'] -= $monthly - round($monthly * $rate, 2);
                }
            }
        }
        foreach ($summary as &$amount) $amount = round($amount, 2);
        unset($amount);
        $futureAmendment = null;
        $futureAmendmentError = null;
        if (($request['adjustment_mode'] ?? '') === 'future_amendment' && $request['status'] === 'pending') {
            try {
                $futureAmendment = $this->futureAmendmentState((int)$request['student_id'], (int)$request['admission_id'],
                    (int)$request['session_id'], (string)$request['requested_concession_type'], false, true);
                $summary = ['gross_amount'=>(float)$futureAmendment['assignment']['contract_gross_amount'],
                    'requested_discount'=>round((float)$futureAmendment['assignment']['contract_gross_amount'] - (float)$futureAmendment['contract_after'], 2),
                    'projected_payable'=>(float)$futureAmendment['contract_after'], 'paid_amount'=>(float)$futureAmendment['paid_kept']];
                $newRate = match ((string)$request['requested_concession_type']) { 'Quarter'=>.25, 'Half'=>.5, 'Full'=>.75, 'Exempted'=>1.0, default=>0.0 };
                $changeableIds = array_column($futureAmendment['invoices'], 'gross', 'id');
                foreach ($invoices as &$invoice) {
                    if (!isset($changeableIds[$invoice['id']])) {
                        $invoice['eligible'] = false;
                        $invoice['requested_discount'] = (float)$invoice['discount_amount'];
                        $invoice['projected_payable'] = (float)$invoice['total_amount'];
                        continue;
                    }
                    $invoice['eligible'] = true;
                    $invoice['requested_discount'] = round((float)$changeableIds[$invoice['id']] * $newRate, 2);
                    $invoice['projected_payable'] = round((float)$changeableIds[$invoice['id']] - $invoice['requested_discount'], 2);
                }
                unset($invoice);
            } catch (Throwable $e) {
                $futureAmendmentError = $e->getMessage();
            }
        }
        if (($request['adjustment_mode'] ?? '') === 'future_amendment' && $request['status'] === 'approved') {
            $saved = json_decode((string)($request['amendment_snapshot'] ?? ''), true);
            if (is_array($saved)) {
                $summary = ['gross_amount'=>(float)($saved['contract_gross'] ?? 0),
                    'requested_discount'=>(float)($saved['contract_discount'] ?? 0),
                    'projected_payable'=>(float)($saved['contract_after'] ?? 0),
                    'paid_amount'=>(float)($saved['paid_kept'] ?? 0)];
                $futureAmendment = $saved;
            }
            foreach ($invoices as &$invoice) {
                $invoice['eligible'] = false;
                $invoice['requested_discount'] = (float)$invoice['discount_amount'];
                $invoice['projected_payable'] = (float)$invoice['total_amount'];
            }
            unset($invoice);
        }
        if (($request['adjustment_mode'] ?? '') === 'paid_lump_sum_10') {
            try {
                $lumpSum = $request['status'] === 'pending'
                    ? $this->paidLumpSum10State((int)$request['student_id'], (int)$request['admission_id'],
                        (int)$request['session_id'], false, true)
                    : json_decode((string)($request['amendment_snapshot'] ?? ''), true);
                if (is_array($lumpSum)) {
                    $summary = ['gross_amount'=>(float)($lumpSum['contract_gross'] ?? $lumpSum['assignment']['contract_gross_amount'] ?? 0),
                        'requested_discount'=>(float)($lumpSum['contract_discount'] ?? $lumpSum['discount'] ?? 0),
                        'projected_payable'=>(float)($lumpSum['contract_after'] ?? 0),
                        'paid_amount'=>(float)($lumpSum['paid_kept'] ?? 0)];
                    $futureAmendment = ['paid_lump_sum_10'=>true,
                        'unpaid_before'=>0.0, 'unpaid_after'=>0.0,
                        'unissued_before'=>(float)($lumpSum['unissued_before'] ?? 0),
                        'unissued_after'=>(float)($lumpSum['unissued_after'] ?? 0),
                        'paid_invoice_ids'=>$lumpSum['paid_invoice_ids'] ?? []];
                }
            } catch (Throwable $e) {
                $futureAmendmentError = $e->getMessage();
            }
            foreach ($invoices as &$invoice) {
                $invoice['eligible'] = false;
                $invoice['requested_discount'] = (float)$invoice['discount_amount'];
                $invoice['projected_payable'] = (float)$invoice['total_amount'];
            }
            unset($invoice);
        }
        if (($request['adjustment_mode'] ?? '') === 'settled_reversal') {
            try {
                $settled = $request['status'] === 'pending'
                    ? $this->settledRemovalState((int)$request['student_id'], (int)$request['admission_id'],
                        (int)$request['session_id'], false, true)
                    : json_decode((string)($request['amendment_snapshot'] ?? ''), true);
                if (is_array($settled)) {
                    $summary = ['gross_amount'=>(float)($settled['gross'] ?? $settled['contract_gross'] ?? 0),
                        'requested_discount'=>0.0,
                        'projected_payable'=>(float)($settled['gross'] ?? $settled['contract_after'] ?? 0),
                        'paid_amount'=>(float)($settled['paid_tuition'] ?? $settled['paid_kept'] ?? 0)];
                    $futureAmendment = ['settled_reversal'=>true, 'additional_due'=>(float)$settled['additional_due'],
                        'paid_invoice_ids'=>$settled['paid_invoice_ids']];
                }
            } catch (Throwable $e) {
                $futureAmendmentError = $e->getMessage();
            }
            foreach ($invoices as &$invoice) {
                $invoice['eligible'] = false;
                $invoice['requested_discount'] = (float)$invoice['discount_amount'];
                $invoice['projected_payable'] = (float)$invoice['total_amount'];
            }
            unset($invoice);
        }

        return [
            'request' => $request,
            'invoices' => $invoices,
            'held_tuition_contract' => $heldTuition,
            'summary' => $summary,
            'future_amendment' => $futureAmendment,
            'future_amendment_error' => $futureAmendmentError,
            'assignees' => $assignees,
            'assigned_names' => $assignedNames,
            'assignment_required' => $assignmentRequired,
            'view_denied_reason' => $viewDeniedReason,
        ];
    }

    public function assignApprovers(
        int $exemptionId,
        array $approverUserIds,
        int $actorUserId,
        string $actorEmail,
        bool $authorized
    ): array {
        if (!$authorized) {
            return ['status' => 'error', 'message' => 'Staff management and concession approval permissions are required.'];
        }
        if ($exemptionId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid concession request.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT fe.*, s.name AS student_name, s.roll_no FROM fee_exemptions fe
                INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
                WHERE fe.id = ? AND fe.institution_id = ? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to lock exemption request.');
            $stmt->bind_param('ii', $exemptionId, $this->institutionId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$request) throw new DomainException('Concession request not found.');
            if ($request['status'] !== 'pending') {
                throw new DomainException('Only pending concession requests can have approvers assigned or reassigned.');
            }

            $requesterId = (int)$request['requested_by_user_id'];
            if ($actorUserId > 0 && $actorUserId === $requesterId) {
                throw new DomainException('Requesters cannot assign approvers to their own concession requests.');
            }

            // Validate the submitted approver IDs server-side, excluding the requester
            $validatedApprovers = $this->validateApprovers($approverUserIds, $requesterId);
            $newApproverIds = array_column($validatedApprovers, 'id');
            $newApproverNames = array_column($validatedApprovers, 'name');

            // Lock existing assignees for this exemption
            $curStmt = $this->conn->prepare("SELECT id, approver_user_id, assignment_status FROM fee_exemption_assignees WHERE exemption_id = ? AND institution_id = ? FOR UPDATE");
            if (!$curStmt) throw new RuntimeException('Unable to lock existing assignees.');
            $curStmt->bind_param('ii', $exemptionId, $this->institutionId);
            $curStmt->execute();
            $existingAssignees = $curStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $curStmt->close();

            $existingPendingIds = [];
            foreach ($existingAssignees as $ea) {
                if ($ea['assignment_status'] === 'pending') {
                    $existingPendingIds[] = (int)$ea['approver_user_id'];
                }
            }

            $isInitialAssignment = empty($existingAssignees);
            $newlyAssignedIds = array_values(array_diff($newApproverIds, $existingPendingIds));

            // 1. Close pending assignments for users who are NOT in the new list
            $toCloseIds = array_diff($existingPendingIds, $newApproverIds);
            if (!empty($toCloseIds)) {
                $inClause = implode(',', array_map('intval', $toCloseIds));
                $closeSql = "UPDATE fee_exemption_assignees SET assignment_status = 'closed', closure_reason = 'reassigned', completed_at = NOW() WHERE exemption_id = ? AND institution_id = ? AND approver_user_id IN ({$inClause}) AND assignment_status = 'pending'";
                $closeStmt = $this->conn->prepare($closeSql);
                if (!$closeStmt) throw new RuntimeException('Unable to prepare closing removed assignees.');
                $closeStmt->bind_param('ii', $exemptionId, $this->institutionId);
                if (!$closeStmt->execute() || $closeStmt->affected_rows !== count($toCloseIds)) {
                    $closeStmt->close();
                    throw new RuntimeException('One or more removed approver assignments could not be closed.');
                }
                $closeStmt->close();
            }

            // 2. Add or reactivate new assignments
            $actorIdParam = $actorUserId > 0 ? $actorUserId : null;
            $insStmt = $this->conn->prepare("INSERT INTO fee_exemption_assignees
                (institution_id, exemption_id, approver_user_id, assigned_by_user_id, assignment_status, closure_reason, assigned_at, completed_at)
                VALUES (?, ?, ?, ?, 'pending', NULL, NOW(), NULL)
                ON DUPLICATE KEY UPDATE assignment_status = 'pending', closure_reason = NULL, assigned_by_user_id = VALUES(assigned_by_user_id), assigned_at = NOW(), completed_at = NULL");
            if (!$insStmt) throw new RuntimeException('Unable to prepare assignee insertion.');

            foreach ($newApproverIds as $newUid) {
                $insStmt->bind_param('iiii', $this->institutionId, $exemptionId, $newUid, $actorIdParam);
                if (!$insStmt->execute()) {
                    throw new RuntimeException('Unable to save assignee #' . $newUid . ': ' . $insStmt->error);
                }
            }
            $insStmt->close();

            // Record canonical audit event
            $actionCode = $isInitialAssignment ? 'FEE_EXEMPTION_APPROVERS_ASSIGNED' : 'FEE_EXEMPTION_APPROVERS_REASSIGNED';
            $summaryText = $isInitialAssignment
                ? 'Fee concession approvers assigned for pending request.'
                : 'Fee concession approvers reassigned by administrator.';

            $this->recordAudit($actionCode, $exemptionId, (int)$request['student_id'], $actorUserId, $actorEmail,
                $summaryText, [
                    'exemption_id' => $exemptionId,
                    'student_id' => (int)$request['student_id'],
                    'request_number' => (string)$request['authority_reference'],
                    'assigned_approver_ids' => $newApproverIds,
                    'assigned_approver_names' => $newApproverNames,
                    'assigned_by_user_id' => $actorUserId,
                    'previous_assignee_count' => count($existingAssignees),
                ]);

            $newlyAssignedApprovers = array_values(array_filter(
                $validatedApprovers,
                static fn(array $approver): bool => in_array((int)$approver['id'], $newlyAssignedIds, true)
            ));
            $emailDeliveries = $this->stageApprovalEmails(
                $exemptionId,
                (string)$request['authority_reference'],
                (string)$request['requested_concession_type'],
                (string)$request['student_name'],
                (string)$request['roll_no'],
                $newlyAssignedApprovers
            );

            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit concession approver assignments.');
            foreach ($emailDeliveries as &$emailDelivery) {
                $emailDelivery = EmailService::dispatchStagedResult($this->institutionId, $emailDelivery);
            }
            unset($emailDelivery);
            $this->cachedEligibleApproverIds = null;
            return [
                'status' => 'success',
                'message' => 'Approvers successfully ' . ($isInitialAssignment ? 'assigned.' : 'reassigned.'),
                'approver_names' => $newApproverNames,
                'approval_email_deliveries' => $emailDeliveries,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to update approver assignments.'];
        }
    }

    public function approve(int $exemptionId, int $actorUserId, string $actorEmail, bool $authorized): array {
        if (!$authorized) {
            $this->recordDecisionDenied($exemptionId, 0, $actorUserId, $actorEmail, 'missing_permission', 'Approve Fee Concession permission is required.');
            return ['status' => 'error', 'message' => 'Approve Fee Concession permission is required.'];
        }
        return $this->decide($exemptionId, 'approved', '', $actorUserId, $actorEmail);
    }

    public function reject(int $exemptionId, string $reason, int $actorUserId, string $actorEmail, bool $authorized): array {
        if (!$authorized) {
            $this->recordDecisionDenied($exemptionId, 0, $actorUserId, $actorEmail, 'missing_permission', 'Approve Fee Concession permission is required.');
            return ['status' => 'error', 'message' => 'Approve Fee Concession permission is required.'];
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status' => 'error', 'message' => 'Rejection reason must be between 5 and 500 characters.'];
        }
        return $this->decide($exemptionId, 'rejected', $reason, $actorUserId, $actorEmail);
    }

    public function cancelPendingRequest(int $requestId, int $studentId, int $sessionId, int $actorUserId, string $actorEmail, string $reason): array {
        $reason = trim($reason);
        if ($requestId <= 0 || $studentId <= 0 || $sessionId <= 0 || $actorUserId <= 0 || mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['status'=>'error', 'message'=>'Enter a cancellation reason of 5 to 500 characters.'];
        }
        $this->conn->begin_transaction();
        try {
            $scope = $this->conn->prepare('SELECT admission_id FROM fee_exemptions WHERE id=? AND institution_id=? AND student_id=? AND session_id=?');
            $scope->bind_param('iiii', $requestId, $this->institutionId, $studentId, $sessionId);
            $scope->execute();
            $row = $scope->get_result()->fetch_assoc();
            $scope->close();
            if (!$row) throw new DomainException('Concession request not found.');
            $admissionId = (int)$row['admission_id'];
            $lock = $this->conn->prepare('SELECT id FROM student_admissions WHERE id=? AND institution_id=? AND student_id=? AND academic_session_id=? FOR UPDATE');
            $lock->bind_param('iiii', $admissionId, $this->institutionId, $studentId, $sessionId);
            $lock->execute();
            $valid = (bool)$lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$valid) throw new DomainException('Student admission not found.');
            $request = $this->conn->prepare('SELECT status,requested_by_user_id,authority_reference FROM fee_exemptions WHERE id=? AND institution_id=? AND student_id=? AND session_id=? AND admission_id=? FOR UPDATE');
            $request->bind_param('iiiii', $requestId, $this->institutionId, $studentId, $sessionId, $admissionId);
            $request->execute();
            $record = $request->get_result()->fetch_assoc();
            $request->close();
            if (!$record || $record['status'] !== 'pending') throw new DomainException('Only a pending request can be cancelled.');
            if ((int)$record['requested_by_user_id'] !== $actorUserId) throw new DomainException('Only the requester can cancel this concession request.');
            $update = $this->conn->prepare("UPDATE fee_exemptions SET status='cancelled',cancelled_by_user_id=?,cancelled_at=NOW(),cancellation_reason=? WHERE id=? AND institution_id=? AND status='pending'");
            $update->bind_param('isii', $actorUserId, $reason, $requestId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('Unable to cancel the pending request.');
            $update->close();
            $close = $this->conn->prepare("UPDATE fee_exemption_assignees SET assignment_status='closed',closure_reason='request_cancelled',completed_at=NOW() WHERE institution_id=? AND exemption_id=? AND assignment_status='pending'");
            $close->bind_param('ii', $this->institutionId, $requestId);
            if (!$close->execute()) throw new RuntimeException('Unable to close the approval assignment.');
            $close->close();
            $this->recordAudit('FEE_EXEMPTION_CANCELLED', $requestId, $studentId, $actorUserId, $actorEmail,
                'Pending concession request cancelled by its requester.', ['request_number'=>$record['authority_reference'], 'reason'=>$reason]);
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the cancellation.');
            return ['status'=>'success', 'message'=>'Concession request ' . $record['authority_reference'] . ' cancelled. No fees were changed.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status'=>'error', 'message'=>$e instanceof DomainException ? $e->getMessage() : 'Unable to cancel the concession request.'];
        }
    }

    private function decide(int $exemptionId, string $decision, string $rejectionReason, int $actorUserId, string $actorEmail): array {
        if ($exemptionId <= 0) return ['status' => 'error', 'message' => 'Invalid concession request.'];
        $denial = null;
        $this->conn->begin_transaction();
        try {
            $scopeStmt = $this->conn->prepare('SELECT admission_id, student_id, session_id FROM fee_exemptions WHERE id = ? AND institution_id = ? LIMIT 1');
            if (!$scopeStmt) throw new RuntimeException('Unable to verify concession scope.');
            $scopeStmt->bind_param('ii', $exemptionId, $this->institutionId);
            $scopeStmt->execute();
            $decisionScope = $scopeStmt->get_result()->fetch_assoc();
            $scopeStmt->close();
            if (!$decisionScope) throw new DomainException('Concession request not found.');
            $admissionLock = $this->conn->prepare('SELECT id FROM student_admissions WHERE id = ? AND institution_id = ? AND student_id = ? AND academic_session_id = ? FOR UPDATE');
            if (!$admissionLock) throw new RuntimeException('Unable to lock the concession admission scope.');
            $admissionLock->bind_param('iiii', $decisionScope['admission_id'], $this->institutionId, $decisionScope['student_id'], $decisionScope['session_id']);
            $admissionLock->execute();
            $lockedAdmission = (bool)$admissionLock->get_result()->fetch_assoc();
            $admissionLock->close();
            if (!$lockedAdmission) throw new DomainException('The concession admission scope is no longer valid.');

            $stmt = $this->conn->prepare("SELECT fe.*, s.name AS student_name, s.email AS student_email, s.parent_email,
                    s.roll_no AS student_reference
                FROM fee_exemptions fe
                INNER JOIN students s ON s.id = fe.student_id AND s.institution_id = fe.institution_id
                WHERE fe.id = ? AND fe.institution_id = ? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to lock exemption request.');
            $stmt->bind_param('ii', $exemptionId, $this->institutionId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$request) throw new DomainException('Concession request not found.');
            if ($request['status'] !== 'pending') throw new DomainException('This concession request has already been decided.');

            $studentId = (int)$request['student_id'];

            // Separation of duties: Requester cannot decide own request
            if ($actorUserId > 0 && $actorUserId === (int)$request['requested_by_user_id']) {
                $denial = [
                    'exemption_id' => $exemptionId,
                    'student_id' => $studentId,
                    'actor_user_id' => $actorUserId,
                    'actor_email' => $actorEmail,
                    'reason' => 'requester_self_decision',
                    'summary' => 'Requester attempted to decide own concession request.',
                ];
                throw new DomainException('Requesters cannot approve or reject their own concession requests.');
            }

            // Lock assignees for this request
            $assigneesStmt = $this->conn->prepare("SELECT id, approver_user_id, assignment_status FROM fee_exemption_assignees WHERE exemption_id = ? AND institution_id = ? FOR UPDATE");
            if (!$assigneesStmt) throw new RuntimeException('Unable to lock exemption assignees.');
            $assigneesStmt->bind_param('ii', $exemptionId, $this->institutionId);
            $assigneesStmt->execute();
            $assignees = $assigneesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $assigneesStmt->close();

            // Backward-compatibility: Pending requests without assignees fail closed
            if (empty($assignees)) {
                $denial = [
                    'exemption_id' => $exemptionId,
                    'student_id' => $studentId,
                    'actor_user_id' => $actorUserId,
                    'actor_email' => $actorEmail,
                    'reason' => 'no_assignees',
                    'summary' => 'Concession request has no assigned approvers.',
                ];
                throw new DomainException('This pending concession request has no assigned approvers. Targeted staff assignment is required.');
            }

            // User must be an assigned approver with assignment_status = 'pending'
            $myAssignment = null;
            foreach ($assignees as $a) {
                if ((int)$a['approver_user_id'] === $actorUserId) {
                    $myAssignment = $a;
                    break;
                }
            }

            if (!$myAssignment || $myAssignment['assignment_status'] !== 'pending') {
                $denial = [
                    'exemption_id' => $exemptionId,
                    'student_id' => $studentId,
                    'actor_user_id' => $actorUserId,
                    'actor_email' => $actorEmail,
                    'reason' => 'unassigned_approver',
                    'summary' => 'User is not an assigned pending approver for this concession request.',
                ];
                throw new DomainException('You are not an assigned approver for this concession request.');
            }

            // "First decision wins": Decider becomes 'completed', peers become 'closed'
            $completeStmt = $this->conn->prepare("UPDATE fee_exemption_assignees SET assignment_status = 'completed', closure_reason = NULL, completed_at = NOW() WHERE id = ? AND institution_id = ?");
            if (!$completeStmt) throw new RuntimeException('Unable to prepare assignee completion.');
            $myAssignmentId = (int)$myAssignment['id'];
            $completeStmt->bind_param('ii', $myAssignmentId, $this->institutionId);
            if (!$completeStmt->execute() || $completeStmt->affected_rows !== 1) {
                $completeStmt->close();
                throw new RuntimeException('The approver assignment changed before the decision was saved.');
            }
            $completeStmt->close();

            $closeOthersStmt = $this->conn->prepare("UPDATE fee_exemption_assignees SET assignment_status = 'closed', closure_reason = 'peer_decided', completed_at = NOW() WHERE exemption_id = ? AND institution_id = ? AND id <> ? AND assignment_status = 'pending'");
            if (!$closeOthersStmt) throw new RuntimeException('Unable to prepare peer assignee closure.');
            $closeOthersStmt->bind_param('iii', $exemptionId, $this->institutionId, $myAssignmentId);
            if (!$closeOthersStmt->execute()) {
                $error = $closeOthersStmt->error;
                $closeOthersStmt->close();
                throw new RuntimeException('Unable to close peer approver assignments. ' . $error);
            }
            $closeOthersStmt->close();

            $actorId = $actorUserId > 0 ? $actorUserId : null;
            if ($decision === 'rejected') {
                $update = $this->conn->prepare("UPDATE fee_exemptions SET status = 'rejected', rejected_by_user_id = ?, rejection_reason = ?, rejected_at = NOW() WHERE id = ? AND institution_id = ? AND status = 'pending'");
                $update->bind_param('isii', $actorId, $rejectionReason, $exemptionId, $this->institutionId);
                if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('The exemption request changed while it was being rejected.');
                $update->close();
                $this->recordAudit('FEE_EXEMPTION_REJECTED', $exemptionId, $studentId, $actorUserId, $actorEmail,
                    'Fee concession request rejected by an authorized user.', [
                        'requested_concession_type' => (string)$request['requested_concession_type'],
                        'requested_fee_scope' => $this->normalizeFeeScope((string)$request['requested_concession_type'], $request['requested_fee_scope'] ?? null),
                        'rejection_reason' => $rejectionReason,
                    ]);
                $emailDeliveries = $this->stageDecisionEmails($request, 'rejected', $rejectionReason);
                if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the concession rejection.');
                foreach ($emailDeliveries as $index => $delivery) $emailDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
                return ['status' => 'success', 'message' => 'Fee concession request rejected.', 'email_delivery' => $emailDeliveries[0], 'email_deliveries' => $emailDeliveries];
            }

            $concessionType = (string)$request['requested_concession_type'];
            $feeScope = $this->normalizeFeeScope($concessionType, $request['requested_fee_scope'] ?? null);
            $adjustmentMode = (string)($request['adjustment_mode'] ?? 'standard');
            if (!in_array($adjustmentMode, ['standard', 'paid_advance_two_months', 'paid_mixed_three_months', 'paid_mixed_first_month', 'future_amendment', 'settled_reversal', 'paid_lump_sum_10'], true)
                || (in_array($adjustmentMode, ['paid_advance_two_months', 'paid_mixed_three_months', 'paid_mixed_first_month'], true) && ($concessionType !== 'Half' || $feeScope !== 'tuition'))
                || ($adjustmentMode === 'future_amendment' && $feeScope !== 'tuition')
                || ($adjustmentMode === 'paid_lump_sum_10' && ($concessionType !== 'LumpSum10' || $feeScope !== 'tuition'))
                || ($adjustmentMode === 'settled_reversal' && ($concessionType !== 'None' || $feeScope !== 'tuition'))) {
                throw new DomainException('The concession adjustment mode is invalid.');
            }
            if ($adjustmentMode === 'future_amendment') {
                return $this->approveFutureAmendment($request, $actorUserId, $actorEmail);
            }
            if ($adjustmentMode === 'settled_reversal') {
                return $this->approveSettledRemoval($request, $actorUserId, $actorEmail);
            }
            if ($adjustmentMode === 'paid_lump_sum_10') {
                return $this->approvePaidLumpSum10($request, $actorUserId, $actorEmail);
            }
            $discountPolicy = $this->conn->prepare("SELECT id
                FROM student_fee_plan_assignments
                WHERE institution_id = ? AND session_id = ? AND admission_id = ? AND student_id = ?
                  AND status = 'active' AND (discount_policy_id IS NOT NULL OR contract_discount_amount > 0.009)
                  AND " . $this->feeScopeSql($feeScope) . "
                ORDER BY id
                LIMIT 1 FOR UPDATE");
            if (!$discountPolicy) throw new RuntimeException('Unable to verify payment discount eligibility.');
            $discountPolicy->bind_param('iiii', $this->institutionId, $request['session_id'], $request['admission_id'], $studentId);
            $discountPolicy->execute();
            $hasPaymentDiscount = (bool)$discountPolicy->get_result()->fetch_assoc();
            $discountPolicy->close();
            if ($hasPaymentDiscount) {
                throw new DomainException('This concession cannot be approved because the fee contract has a payment discount. Remove it through the controlled finance adjustment workflow first.');
            }

            $invoiceStmt = $this->conn->prepare("SELECT i.id, i.title, i.total_amount, i.discount_amount, i.paid_amount, i.status,
                    i.late_fee_applied, i.late_fee_amount,
                    fp.plan_type, a.financial_purpose AS assignment_purpose,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type IN ('tuition','tuition_academic')) AS has_tuition_items,
                    EXISTS(SELECT 1 FROM fee_invoice_items fii WHERE fii.institution_id = i.institution_id AND fii.invoice_id = i.id AND fii.category_type = 'admission') AS has_admission_items,
                    (SELECT COUNT(*) FROM fee_payments p WHERE p.invoice_id = i.id AND p.institution_id = i.institution_id) AS payment_count
                FROM fee_invoices i
                LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
                LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.student_id = ? AND i.session_id = ? AND i.status <> 'cancelled'
                ORDER BY i.id FOR UPDATE");
            if (!$invoiceStmt) throw new RuntimeException('Unable to lock student invoices.');
            $invoiceStmt->bind_param('iii', $this->institutionId, $request['student_id'], $request['session_id']);
            $invoiceStmt->execute();
            $invoices = $invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $invoiceStmt->close();
            if (!$invoices && !($adjustmentMode === 'standard' && $feeScope !== 'admission'
                && $this->getHeldTuitionContract($studentId, (int)$request['admission_id'], (int)$request['session_id'], true))) {
                throw new DomainException('No eligible session invoices were found for this student.');
            }

            $invoiceIds = [];
            $discountTotal = 0.0;
            $paidAdvanceAudit = null;
            $discountRate = match ($concessionType) {
                'Quarter' => 0.25,
                'Half' => 0.50,
                'Full' => 0.75,
                'Exempted' => 1.0,
                default => throw new DomainException('The requested concession type is invalid.'),
            };
            $concessionService = new FeeConcessionService($this->conn, $this->institutionId);
            if (in_array($adjustmentMode, ['paid_advance_two_months', 'paid_mixed_three_months', 'paid_mixed_first_month'], true)) {
                $candidate = match ($adjustmentMode) {
                    'paid_advance_two_months' => $this->paidAdvanceHalfCandidate($studentId, (int)$request['admission_id'], (int)$request['session_id']),
                    'paid_mixed_three_months' => $this->paidMixedHalfCandidate($studentId, (int)$request['admission_id'], (int)$request['session_id']),
                    default => $this->paidMixedFirstMonthCandidate($studentId, (int)$request['admission_id'], (int)$request['session_id']),
                };
                $targetRows = match ($adjustmentMode) {
                    'paid_advance_two_months' => [$candidate['paid'], $candidate['unpaid']],
                    'paid_mixed_three_months' => [$candidate['mixed'], $candidate['paid'], $candidate['unpaid']],
                    default => array_merge([$candidate['mixed']], $candidate['open']),
                };
                $targetIds = array_map(static fn(array $row): int => (int)$row['id'], $targetRows);
                foreach ($invoices as $invoice) {
                    $eligibility = $this->concessionInvoiceEligibility($invoice, $concessionType, $feeScope);
                    if ($eligibility['targeted'] && !in_array((int)$invoice['id'], $targetIds, true)) {
                        throw new DomainException('Another tuition invoice was issued after the correction request.');
                    }
                }
                $paidAdvanceAudit = match ($adjustmentMode) {
                    'paid_advance_two_months' => $this->applyPaidAdvanceHalf($candidate, $request),
                    'paid_mixed_three_months' => $this->applyPaidMixedHalf($candidate, $request),
                    default => $this->applyPaidMixedFirstMonth($candidate, $request),
                };
                $invoiceIds = $targetIds;
                $discountTotal = match ($adjustmentMode) {
                    'paid_advance_two_months' => (float)$candidate['monthly'],
                    'paid_mixed_three_months' => (float)$candidate['half'] + (float)$candidate['monthly'],
                    default => (float)$candidate['half'] + count($candidate['open']) * (float)$candidate['half'],
                };
                if ($adjustmentMode === 'paid_mixed_first_month') {
                    foreach ($candidate['open'] as $invoice) {
                        $invoiceId = (int)$invoice['id'];
                        $discount = (float)$candidate['half'];
                        $net = (float)$candidate['half'];
                        $reason = 'Half: ' . $request['reason'] . ' [Request: ' . $request['authority_reference'] . ']';
                        if (!empty($request['external_reference'])) $reason .= ' [Office order: ' . $request['external_reference'] . ']';
                        $invoiceUpdate = $this->conn->prepare("UPDATE fee_invoices SET total_amount=?,discount_amount=?,discount_reason=?,status='unpaid' WHERE id=? AND institution_id=? AND status='unpaid' AND paid_amount=0 AND discount_amount=0");
                        $invoiceUpdate->bind_param('ddsii', $net, $discount, $reason, $invoiceId, $this->institutionId);
                        if (!$invoiceUpdate->execute() || $invoiceUpdate->affected_rows !== 1) throw new RuntimeException('An unpaid tuition invoice changed during approval.');
                        $invoiceUpdate->close();
                        $concessionService->allocateInvoiceDiscountToItems($invoiceId, $discount);
                    }
                }
            } else {
            foreach ($invoices as $invoice) {
                $eligibility = $this->concessionInvoiceEligibility($invoice, $concessionType, $feeScope);
                if (!$eligibility['targeted']) continue;
                if ($eligibility['has_payment']) {
                    throw new DomainException('Concession cannot be approved because at least one invoice has payment activity. Use the refund or credit workflow.');
                }
                if ($eligibility['has_late_fee']) {
                    throw new DomainException('Concession cannot be approved while a late fee is applied. Remove it through the authorized finance workflow first.');
                }
                $gross = $eligibility['gross'];
                if ($gross <= 0) continue;
                $invoiceId = (int)$invoice['id'];
                $discount = round($gross * $discountRate, 2);
                $net = round(max(0.0, $gross - $discount), 2);
                $reason = $concessionType . ': ' . $request['reason'] . ' [Request: ' . $request['authority_reference'] . ']';
                if (!empty($request['external_reference'])) $reason .= ' [Office order: ' . $request['external_reference'] . ']';
                $invoiceStatus = $net <= 0.009 ? 'exempted' : 'unpaid';
                $invoiceUpdate = $this->conn->prepare("UPDATE fee_invoices SET total_amount = ?, discount_amount = ?, discount_reason = ?, status = ? WHERE id = ? AND institution_id = ?");
                $invoiceUpdate->bind_param('ddssii', $net, $discount, $reason, $invoiceStatus, $invoiceId, $this->institutionId);
                if (!$invoiceUpdate->execute() || $invoiceUpdate->affected_rows !== 1) {
                    $error = $invoiceUpdate->error;
                    $invoiceUpdate->close();
                    throw new RuntimeException('Unable to apply the approved concession to an invoice. ' . $error);
                }
                $invoiceUpdate->close();
                $concessionService->allocateInvoiceDiscountToItems($invoiceId, $discount);
                $invoiceIds[] = $invoiceId;
                $discountTotal += $discount;
            }
            }
            $heldTuition = $adjustmentMode === 'standard' && $feeScope !== 'admission'
                ? $this->getHeldTuitionContract($studentId, (int)$request['admission_id'], (int)$request['session_id'], true)
                : null;
            if (!$invoiceIds && !$heldTuition) throw new DomainException('No eligible unpaid invoice amount remains for this concession.');
            if ($heldTuition) $discountTotal += round((float)$heldTuition['contract_gross_amount'] * $discountRate, 2);

            $assignmentPurposeSql = $this->feeScopeSql($feeScope);
            $concessionSnapshot = json_encode([
                'source' => 'fee_exemption',
                'exemption_id' => $exemptionId,
                'authority_reference' => (string)$request['authority_reference'],
                'concession_type' => $concessionType,
                'fee_scope' => $feeScope,
                'rate' => $discountRate,
                'adjustment_mode' => $adjustmentMode,
                'paid_advance_invoice_ids' => $paidAdvanceAudit === null ? null : $invoiceIds,
                'approved_by_user_id' => $actorId,
                'approved_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            ], JSON_UNESCAPED_SLASHES);
            if ($concessionSnapshot === false) throw new RuntimeException('Unable to preserve the concession approval snapshot.');
            $assignmentUpdate = $this->conn->prepare("UPDATE student_fee_plan_assignments
                SET contract_discount_amount = ROUND(contract_gross_amount * ?, 2),
                    contract_net_amount = GREATEST(0, contract_gross_amount - ROUND(contract_gross_amount * ?, 2)),
                    first_installment_amount = CASE
                        WHEN first_installment_amount IS NULL THEN NULL
                        ELSE ROUND(first_installment_amount * (1 - ?), 2)
                    END,
                    second_installment_amount = CASE
                        WHEN second_installment_amount IS NULL THEN NULL
                        ELSE ROUND(second_installment_amount * (1 - ?), 2)
                    END,
                    recurring_amount = CASE
                        WHEN recurring_amount IS NULL THEN NULL
                        ELSE ROUND(recurring_amount * (1 - ?), 2)
                    END,
                    discount_policy_id = NULL,
                    discount_policy_snapshot = ?
                WHERE institution_id = ? AND session_id = ? AND admission_id = ? AND student_id = ?
                  AND status = 'active' AND contract_gross_amount IS NOT NULL
                  AND {$assignmentPurposeSql}");
            if (!$assignmentUpdate) throw new RuntimeException('Unable to prepare the approved concession contract update.');
            $assignmentUpdate->bind_param('dddddsiiii', $discountRate, $discountRate, $discountRate, $discountRate, $discountRate, $concessionSnapshot, $this->institutionId, $request['session_id'], $request['admission_id'], $studentId);
            if (!$assignmentUpdate->execute()) {
                $error = $assignmentUpdate->error;
                $assignmentUpdate->close();
                throw new RuntimeException('Unable to apply the approved concession to the student fee contract. ' . $error);
            }
            $assignmentUpdate->close();
            if (in_array($adjustmentMode, ['paid_mixed_three_months', 'paid_mixed_first_month'], true)) {
                $firstPaid = (float)$candidate['half'];
                $firstUpdate = $this->conn->prepare('UPDATE student_fee_plan_assignments SET first_installment_amount=? WHERE id=? AND institution_id=? AND student_id=? AND session_id=?');
                $firstUpdate->bind_param('diiii', $firstPaid, $candidate['assignment']['id'], $this->institutionId, $studentId, $request['session_id']);
                if (!$firstUpdate->execute()) throw new RuntimeException('Unable to preserve the already-paid first tuition installment.');
                $firstUpdate->close();
            }

            $admission = $this->conn->prepare("UPDATE student_admissions SET concession_type = ?, updated_by_user_id = ? WHERE id = ? AND institution_id = ?");
            if (!$admission) throw new RuntimeException('Unable to update the approved admission concession.');
            $admission->bind_param('siii', $concessionType, $actorId, $request['admission_id'], $this->institutionId);
            if (!$admission->execute()) throw new RuntimeException('Unable to save the approved admission concession.');
            $admission->close();

            $update = $this->conn->prepare("UPDATE fee_exemptions SET status = 'approved', approved_by_user_id = ?, approved_at = NOW() WHERE id = ? AND institution_id = ? AND status = 'pending'");
            $update->bind_param('iii', $actorId, $exemptionId, $this->institutionId);
            if (!$update->execute() || $update->affected_rows !== 1) throw new RuntimeException('The exemption request changed while it was being approved.');
            $update->close();

            (new AdmissionPaymentGateService($this->conn, $this->institutionId))->reconcile(
                (int)$request['student_id'], $actorUserId, $actorEmail
            );

            $this->recordAudit('FEE_EXEMPTION_APPROVED', $exemptionId, $studentId, $actorUserId, $actorEmail,
                'Fee concession approved and applied to eligible session invoices.', [
                    'session_id' => (int)$request['session_id'],
                    'admission_id' => (int)$request['admission_id'],
                    'requested_concession_type' => $concessionType,
                    'requested_fee_scope' => $feeScope,
                    'invoice_ids' => $invoiceIds,
                    'discount_applied' => round($discountTotal, 2),
                    'adjustment_mode' => $adjustmentMode,
                    'paid_advance_original_records' => $paidAdvanceAudit,
                    'request_number' => (string)$request['authority_reference'],
                    'external_reference' => (string)($request['external_reference'] ?? ''),
                ]);
            $emailDeliveries = $this->stageDecisionEmails($request, 'approved');
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit the concession approval.');
            foreach ($emailDeliveries as $index => $delivery) $emailDeliveries[$index] = EmailService::dispatchStagedResult($this->institutionId, $delivery);
            return [
                'status' => 'success',
                'message' => $this->concessionLabel($concessionType, $feeScope) . ' approved and applied.',
                'invoice_ids' => $invoiceIds,
                'email_delivery' => $emailDeliveries[0],
                'email_deliveries' => $emailDeliveries,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($denial !== null) {
                $this->recordDecisionDenied(
                    (int)$denial['exemption_id'],
                    (int)$denial['student_id'],
                    (int)$denial['actor_user_id'],
                    (string)$denial['actor_email'],
                    (string)$denial['reason'],
                    (string)$denial['summary']
                );
            }
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Unable to decide the fee concession request.'];
        }
    }

    public function recordDecisionDenied(int $exemptionId, int $studentId, int $actorUserId, string $actorEmail, string $reason, string $summary): void {
        (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'actor_email' => $actorEmail,
            'action_code' => 'FEE_EXEMPTION_DECISION_DENIED',
            'outcome' => 'denied',
            'module' => 'fee',
            'target_type' => 'exemption',
            'target_id' => (string)$exemptionId,
            'target_label' => $studentId > 0 ? 'Student #' . $studentId : 'Exemption #' . $exemptionId,
            'severity' => 'warning',
            'retention_class' => 'critical',
            'summary' => 'Fee concession decision denied: ' . $summary,
            'details' => $summary,
            'metadata' => [
                'exemption_id' => $exemptionId,
                'student_id' => $studentId,
                'attempted_by_user_id' => $actorUserId,
                'denial_reason' => $reason,
            ],
            'idempotency_key' => 'fee_exemption_decision_denied-' . $this->institutionId . '-' . $exemptionId . '-' . $actorUserId . '-' . microtime(true),
        ]);
    }

    private function recordAudit(string $action, int $exemptionId, int $studentId, int $actorUserId, string $actorEmail, string $summary, array $metadata): void {
        $ok = (new AuditEventService($this->conn))->record([
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'actor_email' => $actorEmail,
            'action_code' => $action,
            'module' => 'fee',
            'target_type' => 'exemption',
            'target_id' => (string)$exemptionId,
            'target_label' => 'Student #' . $studentId,
            'severity' => $action === 'FEE_EXEMPTION_REJECTED' ? 'warning' : 'notice',
            'retention_class' => 'critical',
            'summary' => $summary,
            'details' => $summary,
            'metadata' => $metadata,
            'idempotency_key' => strtolower($action) . '-' . $this->institutionId . '-' . $exemptionId . '-' . microtime(true),
        ]);
        if (!$ok) throw new RuntimeException('The exemption action was not saved because its audit event could not be recorded.');
    }
}
