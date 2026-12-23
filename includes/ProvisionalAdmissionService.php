<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * Creates the paid-form, seat-reserved admission record before final enrollment.
 */

require_once __DIR__ . '/ProgramCapacityService.php';
require_once __DIR__ . '/StudentFeePlanService.php';
require_once __DIR__ . '/AdmissionPaymentGateService.php';
require_once __DIR__ . '/FeeExemptionService.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AdmissionPlacementValidationService.php';

class ProvisionalAdmissionService {
    public const INSTALLMENT_DISCOUNTS = [5, 10, 15, 20];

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

    public function createFromPaidVoucher(array $data, string $userEmail, int $userId = 0, bool $canApprovePaymentTerms = false): array {
        $this->expireStaleReservations($userEmail, $userId);
        $voucherRef = substr(trim((string)($data['voucher_ref'] ?? $data['admission_form_no'] ?? '')), 0, 50);
        $className = substr(trim((string)($data['class_name'] ?? '')), 0, 50);
        $section = substr(trim((string)($data['section'] ?? '')), 0, 10);
        $shift = trim((string)($data['shift'] ?? ''));
        $admissionType = trim((string)($data['admission_type'] ?? 'regular'));
        $concessionType = trim((string)($data['concession_type'] ?? 'None'));
        $exemptionScope = trim((string)($data['exemption_scope'] ?? ''));
        $exemptionReason = trim((string)($data['exemption_reason'] ?? ''));
        $exemptionExternalReference = trim((string)($data['exemption_external_reference'] ?? ''));
        $enrollmentDate = trim((string)($data['enrollment_date'] ?? ''));

        if ($voucherRef === '' || $className === '' || $section === '') {
            return ['status' => 'error', 'message' => 'Paid form voucher, class, and section are required.'];
        }
        if (!in_array($shift, AcademicShiftService::names($this->conn, $this->institutionId), true)) {
            return ['status' => 'error', 'message' => 'Select a valid shift.'];
        }
        if (!in_array($admissionType, ['regular', 'direct_2nd_year'], true)) {
            return ['status' => 'error', 'message' => 'New admissions support only Regular or Direct 2nd Year. Use the student lifecycle workflow for transfers and readmissions.'];
        }
        if (!in_array($concessionType, ['None', 'Half', 'Quarter', 'Full', 'Exempted'], true)) {
            return ['status' => 'error', 'message' => 'Select a valid concession policy.'];
        }
        if ($concessionType === 'Exempted' && !in_array($exemptionScope, ['admission', 'tuition', 'both'], true)) {
            return ['status' => 'error', 'message' => 'Select whether the admission fee, tuition fee, or both fee packages are being exempted.'];
        }
        if ($concessionType !== 'Exempted') $exemptionScope = 'tuition';
        if ($concessionType !== 'None' && mb_strlen($exemptionReason) < 5) {
            return ['status' => 'error', 'message' => 'Concession requests require a reason of at least 5 characters.'];
        }
        if (mb_strlen($exemptionExternalReference) > 150) {
            return ['status' => 'error', 'message' => 'External office-order reference cannot exceed 150 characters.'];
        }

        $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
        if ($enrollmentDate === '') {
            $enrollmentDate = $today;
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $enrollmentDate, $this->instTz);
        if (!$date || $date->format('Y-m-d') !== $enrollmentDate) {
            return ['status' => 'error', 'message' => 'Invalid enrollment date.'];
        }

        $feePlanService = new StudentFeePlanService($this->conn, $this->institutionId, $this->activeSessionId, $this->instTz);
        $assignments = $feePlanService->normalizeAssignments($data['fee_plan_assignments'] ?? null, null);
        $rate = (string)($data['installment_discount_percent'] ?? '');
        if ($rate !== '') {
            if (!$canApprovePaymentTerms || !in_array($rate, array_map('strval', self::INSTALLMENT_DISCOUNTS), true)) {
                return ['status' => 'error', 'message' => 'This installment discount is unavailable or requires payment terms permission.'];
            }
            if ($concessionType !== 'None' || array_filter(array_column($assignments, 'discount_policy_id'))) {
                return ['status' => 'error', 'message' => 'Choose only one discount or concession.'];
            }
        }
        if ($concessionType !== 'None') {
            foreach ($assignments as $assignment) {
                if ((int)($assignment['discount_policy_id'] ?? 0) > 0) {
                    return [
                        'status' => 'error',
                        'message' => 'Choose either an approval-based concession or a payment discount, not both.',
                    ];
                }
            }
        }
        $this->conn->begin_transaction();
        try {
            $voucher = $this->lockPaidVoucher($voucherRef);
            $sessionId = (int)($voucher['session_id'] ?? 0);
            $technologyId = (int)($data['technology_id'] ?? $voucher['technology_id'] ?? 0);
            $originalTechnologyId = (int)($voucher['technology_id'] ?? 0);
            if ($sessionId <= 0 || $technologyId <= 0) {
                throw new DomainException('The paid form voucher must have a valid session and technology.');
            }

            $holdHours = $this->getSeatHoldHours();
            $reservedAt = new DateTimeImmutable('now', $this->instTz);
            $reservedUntil = $reservedAt->modify("+{$holdHours} hours");
            $provisionalDueDate = $reservedUntil->format('Y-m-d');
            foreach ($assignments as &$assignment) {
                if (empty($assignment['first_due_date'])) {
                    $assignment['first_due_date'] = $provisionalDueDate;
                }
                if (empty($assignment['start_date'])) {
                    $assignment['start_date'] = $assignment['first_due_date'];
                }
            }
            unset($assignment);

            $placementResult = (new AdmissionPlacementValidationService($this->conn, $this->institutionId))->validate([
                'session_id' => $sessionId,
                'technology_id' => $technologyId,
                'class_name' => $className,
                'section' => $section,
                'shift' => $shift,
                'admission_type' => $admissionType,
            ]);
            if (empty($placementResult['valid'])) {
                throw new DomainException((string)$placementResult['message']);
            }
            $placement = $placementResult['placement'];
            $departmentId = (int)$placement['department_id'];
            $technologyName = (string)$placement['technology_name'];
            $className = (string)$placement['class_name'];
            $section = (string)$placement['section'];
            $shift = (string)$placement['shift'];
            $academicClassId = (int)$placement['academic_class_id'];

            $validated = $feePlanService->validateAssignments(
                $assignments,
                $sessionId,
                $departmentId,
                $technologyId,
                $className,
                allowCustomTuitionSchedule: true
            );
            if (empty($validated['valid'])) {
                throw new DomainException($validated['message'] ?? 'Invalid fee package selection.');
            }
            $assignments = $validated['assignments'];
            $packageError = $this->validateRequiredPackages($assignments);
            if ($packageError !== null) {
                throw new DomainException($packageError);
            }
            if ($rate !== '') {
                // Snapshot a contract-specific rate without changing reusable advance-only policies.
                $tuitionKeys = array_keys(array_filter($assignments, static fn(array $a): bool =>
                    ($a['financial_purpose'] ?? '') === 'tuition' && $a['billing_mode'] === 'installments'
                ));
                if (count($tuitionKeys) !== 1) {
                    throw new DomainException('Select installment billing for the tuition package to use this discount.');
                }
                $assignments[$tuitionKeys[0]]['discount_policy'] = [
                    'id' => 0, 'name' => 'Tuition installment discount', 'discount_type' => 'percent',
                    'discount_value' => (int)$rate, 'discount_scope' => 'tuition',
                    'payment_condition' => 'installments', 'session_id' => $sessionId,
                    'reason' => $rate . '% tuition installment discount',
                ];
            }
            foreach ($assignments as $assignment) {
                if (($assignment['financial_purpose'] ?? '') === 'admission'
                    && ($assignment['billing_mode'] ?? '') === 'installments' && !$canApprovePaymentTerms) {
                    throw new DomainException('Admission installment terms require Admission Fees - Set Installment Terms or Fee Invoices - Adjust Schedules permission.');
                }
            }

            $waitlist = $this->conn->prepare("
                SELECT id, voucher_no
                FROM admission_form_vouchers
                WHERE institution_id = ? AND session_id = ? AND technology_id = ?
                  AND status = 'paid' AND workflow_status = 'waitlisted'
                  AND waitlisted_at IS NOT NULL AND (student_id IS NULL OR student_id = 0)
                ORDER BY waitlisted_at, id
                LIMIT 1 FOR UPDATE
            ");
            if (!$waitlist) {
                throw new RuntimeException('Unable to verify waitlist priority.');
            }
            $waitlist->bind_param('iii', $this->institutionId, $sessionId, $technologyId);
            $waitlist->execute();
            $nextWaitlisted = $waitlist->get_result()->fetch_assoc();
            $waitlist->close();
            if ($nextWaitlisted && (int)$nextWaitlisted['id'] !== (int)$voucher['id']) {
                throw new DomainException('This seat must first be offered to waitlisted candidate ' . (string)$nextWaitlisted['voucher_no'] . '.');
            }

            (new AdmissionPlacementValidationService($this->conn, $this->institutionId))->assertCapacity(
                $placement,
                !empty($data['override_quota']),
                (string)($data['override_quota_reason'] ?? ''),
                $userEmail
            );

            $primaryPlanId = $feePlanService->pickPrimaryPlanId($assignments);
            $temporaryReference = 'PA-TMP-' . strtoupper(bin2hex(random_bytes(8)));
            $student = $this->insertProvisionalStudent(
                $voucher,
                $sessionId,
                $technologyId,
                $departmentId,
                $className,
                $section,
                $shift,
                $admissionType,
                $enrollmentDate,
                $primaryPlanId,
                $temporaryReference
            );

            $studentId = (int)$student['id'];
            $provisionalReference = 'PA-' . (new DateTimeImmutable($enrollmentDate, $this->instTz))->format('y') . '-' . str_pad((string)$studentId, 6, '0', STR_PAD_LEFT);
            $this->replaceTemporaryReference($studentId, $sessionId, $temporaryReference, $provisionalReference);

            $admissionId = $this->insertProvisionalAdmission(
                $studentId,
                $sessionId,
                $departmentId,
                $technologyId,
                $academicClassId,
                $className,
                $section,
                $shift,
                $admissionType,
                'None',
                $enrollmentDate,
                (string)$voucher['voucher_no'],
                $provisionalReference,
                $reservedAt->format('Y-m-d H:i:s'),
                $reservedUntil->format('Y-m-d H:i:s'),
                $userId,
                (int)$voucher['id']
            );

            $institution = $this->getInstitutionData();
            $feeResult = $feePlanService->saveAssignmentsAndGenerateInvoices(
                $studentId,
                $assignments,
                $userEmail,
                $institution,
                $sessionId,
                $enrollmentDate,
                true
            );
            if (($feeResult['status'] ?? '') !== 'success' || empty($feeResult['invoice_ids'])) {
                throw new RuntimeException($feeResult['message'] ?? 'Unable to generate provisional admission challans.');
            }

            $concessionRequest = null;
            if ($concessionType !== 'None') {
                $approverUserIds = (array)($data['approver_user_ids'] ?? []);
                $concessionRequest = (new FeeExemptionService($this->conn, $this->institutionId, $sessionId))->request(
                    $studentId, $admissionId, $sessionId, $concessionType, $exemptionReason, $exemptionExternalReference,
                    $userId, $userEmail, false, $approverUserIds, $exemptionScope
                );
                if (($concessionRequest['status'] ?? '') !== 'success') {
                    throw new DomainException($concessionRequest['message'] ?? 'Unable to submit fee concession request.');
                }
            }

            $link = $this->conn->prepare("
                UPDATE admission_form_vouchers
                SET student_id = ?, technology_id = ?, workflow_status = 'provisional', waitlisted_at = NULL
                WHERE id = ? AND institution_id = ? AND status = 'paid'
                  AND workflow_status IN ('form_paid','waitlisted')
                  AND (student_id IS NULL OR student_id = 0)
            ");
            if (!$link) {
                throw new RuntimeException('Unable to prepare form voucher conversion: ' . $this->conn->error);
            }
            $voucherId = (int)$voucher['id'];
            $link->bind_param('iiii', $studentId, $technologyId, $voucherId, $this->institutionId);
            if (!$link->execute() || $link->affected_rows !== 1) {
                $link->close();
                throw new DomainException('This form voucher was already converted by another request.');
            }
            $link->close();

            $history = $this->conn->prepare("
                INSERT INTO student_admission_status_history (
                    institution_id, student_id, admission_id, action_type,
                    status_before, status_after, effective_date, reason, remarks,
                    new_roll_number, new_session_id, new_department_id, new_technology_id,
                    new_shift, new_admission_type, changed_by_user_id
                ) VALUES (?, ?, ?, 'provisional_admission', 'form_paid', 'pending_payment', ?,
                    'Seat reserved and admission challans generated', ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$history) {
                throw new RuntimeException('Unable to prepare provisional admission history: ' . $this->conn->error);
            }
            $remarks = "Seat reserved until {$reservedUntil->format('Y-m-d H:i:s')}; Technology: {$technologyName}";
            $history->bind_param(
                'iiisssiiissi',
                $this->institutionId,
                $studentId,
                $admissionId,
                $enrollmentDate,
                $remarks,
                $provisionalReference,
                $sessionId,
                $departmentId,
                $technologyId,
                $shift,
                $admissionType,
                $userId
            );
            if (!$history->execute()) {
                throw new RuntimeException('Unable to record provisional admission history: ' . $history->error);
            }
            $history->close();

            if (!logAdminAction(
                $this->conn,
                $this->institutionId,
                $userEmail,
                'PROVISIONAL_ADMISSION_CREATE',
                "Created {$provisionalReference} from {$voucher['voucher_no']}; technology {$originalTechnologyId} -> {$technologyId}; seat reserved until {$reservedUntil->format('Y-m-d H:i:s')}"
            )) {
                throw new RuntimeException('Unable to record the provisional admission audit event.');
            }
            foreach ($assignments as $assignment) {
                if (($assignment['financial_purpose'] ?? '') !== 'admission' || ($assignment['billing_mode'] ?? '') !== 'installments') continue;
                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'ADMISSION_PAYMENT_TERMS_APPROVED',
                    "Approved admission installment terms for {$provisionalReference}: first payment "
                    . (string)($assignment['first_installment_amount'] ?? '') . ', count '
                    . (string)($assignment['installment_count'] ?? '') . ', terms: '
                    . (trim((string)($assignment['arrangement_notes'] ?? '')) ?: 'none provided'))) {
                    throw new RuntimeException('Unable to record the admission payment terms approval.');
                }
            }

            $requiredPayment = (new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz))->getEligibility($studentId);
            $requiredChallanTokens = $requiredPayment['challan_tokens'] ?? [];
            $invoiceIds = array_values(array_map('intval', $feeResult['invoice_ids']));
            $delivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'No candidate email address.'];
            if ($concessionRequest) {
                $delivery = ['status' => 'skipped', 'accepted' => false, 'message' => 'Payment email held until fee concession approval.'];
            } elseif (!empty($voucher['email']) && !$requiredChallanTokens) {
                throw new RuntimeException('No required challan links were generated.');
            } elseif (!empty($voucher['email'])) {
                $challanUrl = count($requiredChallanTokens) > 1
                    ? EmailService::getAppBaseUrl('print-bulk-challans?tokens=' . rawurlencode(implode(',', $requiredChallanTokens)))
                    : EmailService::getAppBaseUrl('print-challan?token=' . rawurlencode((string)$requiredChallanTokens[0]));
                $delivery = EmailService::sendProvisionalReserved($this->institutionId, (string)$voucher['email'], [
                    'institution_name' => $institution['institution_name'] ?? 'Your Institution',
                    'name' => (string)$voucher['candidate_name'],
                    'provisional_reference' => $provisionalReference,
                    'program_title' => $technologyName,
                    'reservation_expires' => $reservedUntil->format('F j, Y g:i A T'),
                    'challan_url' => $challanUrl,
                ], [
                    'business_type' => 'provisional_admission',
                    'business_id' => (string)$admissionId,
                    'expires_at' => $reservedUntil->format('Y-m-d H:i:s'),
                    'transactional_outbox' => true,
                ]);
                if (($delivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Reservation email could not be staged for delivery.');
                }
            }
            if (!$this->conn->commit()) {
                throw new RuntimeException('Unable to commit the provisional admission.');
            }
            try {
                $delivery = EmailService::dispatchStagedResult($this->institutionId, $delivery);
                if ($concessionRequest) {
                    foreach (($concessionRequest['approval_email_deliveries'] ?? []) as $index => $approvalDelivery) {
                        $concessionRequest['approval_email_deliveries'][$index] = EmailService::dispatchStagedResult($this->institutionId, $approvalDelivery);
                    }
                }
            } catch (Throwable $dispatchError) {
                error_log('Post-commit provisional admission dispatch failed; committed admission and durable outbox state retained.');
            }

            $deliveryLabels = [
                'provider_accepted' => ' Reservation email accepted by the email provider.',
                'delivered' => ' Reservation email delivered.',
                'queued' => ' Reservation email queued.',
                'simulated' => ' Reservation email simulated; no message was delivered.',
                'failed' => ' Reservation email could not be delivered.',
            ];
            $deliveryStatus = (string)($delivery['status'] ?? 'failed');
            if ($deliveryStatus === 'skipped') {
                $deliveryReason = strtolower((string)($delivery['message'] ?? ''));
                $deliveryNotice = str_contains($deliveryReason, 'no candidate email')
                    ? ' Reservation email skipped because no valid candidate email is recorded.'
                    : ' Reservation email skipped because Admissions email delivery is disabled.';
            } else {
                $deliveryNotice = $deliveryLabels[$deliveryStatus] ?? $deliveryLabels['failed'];
            }
            if ($concessionRequest) {
                $deliveryNotice = ' Payment email held until the concession is decided.';
            }

            $approverNames = $concessionRequest['approver_names'] ?? [];
            $approverMsg = !empty($approverNames) ? ' Pending approval from: ' . implode(', ', $approverNames) . '.' : '';

            return [
                'status' => 'success',
                'message' => ($concessionRequest
                    ? ('Seat reserved.' . $approverMsg)
                    : 'Seat reserved and admission fee challans generated.') . $deliveryNotice,
                'student_id' => $studentId,
                'admission_id' => $admissionId,
                'provisional_reference' => $provisionalReference,
                'seat_reserved_until' => $reservedUntil->format('Y-m-d H:i:s'),
                'seat_reserved_until_display' => $reservedUntil->format('F j, Y g:i A T'),
                'invoice_ids' => $invoiceIds,
                'challan_tokens' => $requiredChallanTokens,
                'email_delivery' => $delivery,
                'fee_exemption' => $concessionRequest,
                'fee_exemption_pending' => $concessionRequest !== null,
                'approver_names' => $approverNames,
            ];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Provisional admission creation failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to create the provisional admission. Please try again or contact an administrator.'];
        }
    }

    public function joinWaitlist(string $voucherRef, string $userEmail): array {
        $voucherRef = substr(trim($voucherRef), 0, 50);
        if ($voucherRef === '') {
            return ['status' => 'error', 'message' => 'Paid form voucher is required.'];
        }

        $this->conn->begin_transaction();
        try {
            $voucher = $this->lockPaidVoucher($voucherRef);
            $capacity = new ProgramCapacityService($this->conn, $this->institutionId, (int)$voucher['session_id']);
            $info = $capacity->getProgramCapacity((int)$voucher['technology_id'], (int)$voucher['session_id'], null, true);
            if (empty($info['is_full'])) {
                throw new DomainException('A seat is available. Start provisional admission instead of waitlisting this candidate.');
            }

            $stmt = $this->conn->prepare("
                UPDATE admission_form_vouchers
                SET workflow_status = 'waitlisted', waitlisted_at = COALESCE(waitlisted_at, CURRENT_TIMESTAMP), updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'paid'
                  AND workflow_status IN ('form_paid', 'waitlisted')
                  AND (student_id IS NULL OR student_id = 0)
            ");
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare waitlist update.');
            }
            $voucherId = (int)$voucher['id'];
            $stmt->bind_param('ii', $voucherId, $this->institutionId);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('Unable to add this candidate to the waitlist.');
            }
            $stmt->close();

            if (!logAdminAction(
                $this->conn,
                $this->institutionId,
                $userEmail,
                'PROVISIONAL_ADMISSION_WAITLIST',
                "Waitlisted paid form {$voucher['voucher_no']} for technology {$voucher['technology_id']} and session {$voucher['session_id']}"
            )) {
                throw new RuntimeException('Unable to record the admission waitlist audit event.');
            }
            if (!$this->conn->commit()) {
                throw new RuntimeException('Unable to commit the admission waitlist update.');
            }
            return ['status' => 'success', 'message' => 'Candidate added to the waitlist. No seat has been reserved.'];
        } catch (DomainException $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Admission waitlist update failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to update the admission waitlist. Please try again or contact an administrator.'];
        }
    }

    public function expireStaleReservations(string $userEmail = 'system', int $userId = 0): array {
        $stmt = $this->conn->prepare("
            SELECT id, student_id
            FROM student_admissions
            WHERE institution_id = ?
              AND status = 'pending_payment'
              AND seat_reserved_until IS NOT NULL
              AND seat_reserved_until <= CURRENT_TIMESTAMP
            ORDER BY seat_reserved_until, id
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Unable to scan expired provisional reservations.'];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $expired = [];
        $manualReview = [];
        $paymentGate = new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz);
        foreach ($rows as $row) {
            $studentId = (int)$row['student_id'];
            $eligibility = $paymentGate->getEligibility($studentId);
            if (!empty($eligibility['admission_paid']) || !empty($eligibility['tuition_first_paid'])) {
                $manualReview[] = $studentId;
                continue;
            }

            $this->conn->begin_transaction();
            try {
                $admissionId = (int)$row['id'];
                $lock = $this->conn->prepare("
                    SELECT id FROM student_admissions
                    WHERE id = ? AND institution_id = ? AND student_id = ?
                      AND status = 'pending_payment'
                      AND seat_reserved_until IS NOT NULL
                      AND seat_reserved_until <= CURRENT_TIMESTAMP
                    FOR UPDATE
                ");
                $lock->bind_param('iii', $admissionId, $this->institutionId, $studentId);
                $lock->execute();
                $stillExpired = (bool)$lock->get_result()->fetch_assoc();
                $lock->close();
                if (!$stillExpired) {
                    $this->conn->rollback();
                    continue;
                }

                $invoiceLock = $this->conn->prepare("SELECT id, paid_amount FROM fee_invoices WHERE institution_id = ? AND student_id = ? FOR UPDATE");
                $invoiceLock->bind_param('ii', $this->institutionId, $studentId);
                $invoiceLock->execute();
                $lockedInvoices = $invoiceLock->get_result()->fetch_all(MYSQLI_ASSOC);
                $invoiceLock->close();
                $eligibility = $paymentGate->getEligibility($studentId);
                if (!empty($eligibility['admission_paid']) || !empty($eligibility['tuition_first_paid'])
                    || array_filter($lockedInvoices, static fn(array $invoice): bool => (float)$invoice['paid_amount'] > 0.009)) {
                    $manualReview[] = $studentId;
                    $this->conn->rollback();
                    continue;
                }

                $cancelInvoices = $this->conn->prepare("
                    UPDATE fee_invoices
                    SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP
                    WHERE institution_id = ? AND student_id = ?
                      AND status IN ('unpaid', 'overdue') AND paid_amount = 0
                ");
                $cancelInvoices->bind_param('ii', $this->institutionId, $studentId);
                if (!$cancelInvoices->execute()) {
                    $error = $cancelInvoices->error;
                    $cancelInvoices->close();
                    throw new RuntimeException('Unable to cancel expired provisional invoices. ' . $error);
                }
                $cancelInvoices->close();

                $expireAssignments = $this->conn->prepare("
                    UPDATE student_fee_plan_assignments
                    SET status = 'expired', updated_at = CURRENT_TIMESTAMP
                    WHERE institution_id = ? AND student_id = ? AND status = 'active'
                ");
                $expireAssignments->bind_param('ii', $this->institutionId, $studentId);
                if (!$expireAssignments->execute()) {
                    $error = $expireAssignments->error;
                    $expireAssignments->close();
                    throw new RuntimeException('Unable to expire provisional fee assignments. ' . $error);
                }
                $expireAssignments->close();

                $admission = $this->conn->prepare("UPDATE student_admissions SET status = 'expired', updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = 'pending_payment'");
                $admission->bind_param('iii', $userId, $admissionId, $this->institutionId);
                if (!$admission->execute() || $admission->affected_rows !== 1) {
                    throw new RuntimeException('Expired reservation changed during processing.');
                }
                $admission->close();

                $student = $this->conn->prepare("UPDATE students SET status = 'inactive' WHERE id = ? AND institution_id = ? AND status = 'pending_payment'");
                $student->bind_param('ii', $studentId, $this->institutionId);
                if (!$student->execute() || $student->affected_rows !== 1) {
                    $student->close();
                    throw new RuntimeException('Unable to expire the provisional student record.');
                }
                $student->close();

                $voucher = $this->conn->prepare("UPDATE admission_form_vouchers SET workflow_status = 'expired', updated_at = CURRENT_TIMESTAMP WHERE institution_id = ? AND student_id = ? AND workflow_status = 'provisional'");
                $voucher->bind_param('ii', $this->institutionId, $studentId);
                if (!$voucher->execute() || $voucher->affected_rows !== 1) {
                    $voucher->close();
                    throw new RuntimeException('Unable to expire the provisional form voucher.');
                }
                $voucher->close();

                $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
                $history = $this->conn->prepare("
                    INSERT INTO student_admission_status_history (
                        institution_id, student_id, admission_id, action_type,
                        status_before, status_after, effective_date, reason, remarks,
                        changed_by_user_id
                    ) VALUES (?, ?, ?, 'reservation_expired', 'pending_payment', 'expired', ?,
                        'Provisional seat hold expired without required payment',
                        'Seat released after the provisional hold deadline', ?)
                ");
                $history->bind_param('iiisi', $this->institutionId, $studentId, $admissionId, $today, $userId);
                if (!$history->execute() || $history->affected_rows !== 1) {
                    $error = $history->error;
                    $history->close();
                    throw new RuntimeException('Unable to record provisional reservation expiry. ' . $error);
                }
                $history->close();

                if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROVISIONAL_ADMISSION_EXPIRED', "Expired unpaid provisional admission for student ID {$studentId}")) {
                    throw new RuntimeException('Unable to record the provisional expiry audit event.');
                }
                if (!$this->conn->commit()) {
                    throw new RuntimeException('Unable to commit provisional reservation expiry.');
                }
                $expired[] = $studentId;
            } catch (Throwable $e) {
                $this->conn->rollback();
                error_log('Provisional reservation expiry failed: ' . $e->getMessage());
                return ['status' => 'error', 'message' => 'Unable to finish expiring provisional reservations.', 'expired_student_ids' => $expired, 'manual_review_student_ids' => $manualReview];
            }
        }

        return [
            'status' => 'success',
            'expired_student_ids' => array_values(array_unique($expired)),
            'manual_review_student_ids' => array_values(array_unique($manualReview)),
        ];
    }

    public function restoreExpiredReservation(int $voucherId, string $reason, string $userEmail, int $userId): array {
        $reason = trim($reason);
        if ($voucherId <= 0 || $userId <= 0 || mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            return ['status' => 'error', 'message' => 'A valid voucher and a reason of 10–255 characters are required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT v.id, v.voucher_no, v.student_id, v.session_id, v.status, v.workflow_status,
                    v.amount, v.paid_amount,
                    sa.id AS admission_id, sa.status AS admission_status, sa.technology_id, sa.academic_session_id,
                    s.status AS student_status
                FROM admission_form_vouchers v
                JOIN student_admissions sa ON sa.student_id = v.student_id AND sa.institution_id = v.institution_id
                    AND sa.academic_session_id = v.session_id AND sa.admission_form_no = v.voucher_no
                JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
                WHERE v.id = ? AND v.institution_id = ? AND sa.status = 'expired'
                ORDER BY sa.id DESC LIMIT 1 FOR UPDATE");
            $stmt->bind_param('ii', $voucherId, $this->institutionId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row || $row['status'] !== 'paid' || (float)$row['paid_amount'] + 0.009 < (float)$row['amount']
                || $row['workflow_status'] !== 'expired'
                || $row['student_status'] !== 'inactive') {
                throw new DomainException('Only an expired admission with its paid form voucher can be restored.');
            }
            $studentId = (int)$row['student_id'];
            $admissionId = (int)$row['admission_id'];
            $sessionId = (int)$row['academic_session_id'];

            $other = $this->conn->prepare("SELECT id FROM student_admissions WHERE institution_id = ? AND student_id = ?
                AND id <> ? AND status IN ('active','pending_payment','pending_confirmation','frozen') LIMIT 1 FOR UPDATE");
            $other->bind_param('iii', $this->institutionId, $studentId, $admissionId);
            $other->execute();
            $hasOtherAdmission = (bool)$other->get_result()->fetch_assoc();
            $other->close();
            if ($hasOtherAdmission) {
                throw new DomainException('This student already has another active admission.');
            }

            (new ProgramCapacityService($this->conn, $this->institutionId, $sessionId))->assertAndLockSeat(
                (int)$row['technology_id'], $sessionId, null, false, null, $userEmail, $studentId
            );

            $assignments = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
                WHERE institution_id = ? AND student_id = ? AND admission_id = ? AND status = 'expired' FOR UPDATE");
            $assignments->bind_param('iii', $this->institutionId, $studentId, $admissionId);
            $assignments->execute();
            $assignmentIds = array_map('intval', array_column($assignments->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
            $assignments->close();
            if (!$assignmentIds) {
                throw new DomainException('Expired fee assignments were not found; review this admission manually.');
            }

            $placeholders = implode(',', array_fill(0, count($assignmentIds), '?'));
            $params = array_merge([$this->institutionId, $studentId], $assignmentIds);
            $invoices = $this->conn->prepare("SELECT fi.id, fi.paid_amount FROM fee_invoices fi
                WHERE fi.institution_id = ? AND fi.student_id = ? AND fi.status = 'cancelled'
                  AND (fi.fee_assignment_id IN ({$placeholders}) OR EXISTS (
                    SELECT 1 FROM fee_invoice_items fii WHERE fii.invoice_id = fi.id
                      AND fii.institution_id = fi.institution_id AND fii.fee_assignment_id IN ({$placeholders})
                  )) FOR UPDATE");
            $invoices->bind_param('ii' . str_repeat('i', count($assignmentIds) * 2), ...array_merge($params, $assignmentIds));
            $invoices->execute();
            $invoiceRows = $invoices->get_result()->fetch_all(MYSQLI_ASSOC);
            $invoices->close();
            if (!$invoiceRows || array_filter($invoiceRows, static fn(array $invoice): bool => (float)$invoice['paid_amount'] > 0.009)) {
                throw new DomainException('Cancelled fee invoices need manual payment review before restoration.');
            }

            $holdUntil = (new DateTimeImmutable('now', $this->instTz))->modify('+' . $this->getSeatHoldHours() . ' hours');
            $dueDate = $holdUntil->format('Y-m-d');
            $invoiceIds = array_map('intval', array_column($invoiceRows, 'id'));
            $invoicePlaceholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $restoreInvoices = $this->conn->prepare("UPDATE fee_invoices SET status = 'unpaid', due_date = ?, updated_at = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND student_id = ? AND status = 'cancelled' AND paid_amount = 0
                  AND id IN ({$invoicePlaceholders})");
            $restoreInvoices->bind_param('sii' . str_repeat('i', count($invoiceIds)), $dueDate, $this->institutionId, $studentId, ...$invoiceIds);
            $restoreInvoices->execute();
            if ($restoreInvoices->affected_rows !== count($invoiceIds)) throw new RuntimeException('Fee invoices changed during restoration.');
            $restoreInvoices->close();

            $restoreAssignments = $this->conn->prepare("UPDATE student_fee_plan_assignments SET status = 'active', updated_at = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND student_id = ? AND admission_id = ? AND status = 'expired'");
            $restoreAssignments->bind_param('iii', $this->institutionId, $studentId, $admissionId);
            $restoreAssignments->execute();
            if ($restoreAssignments->affected_rows !== count($assignmentIds)) throw new RuntimeException('Fee assignments changed during restoration.');
            $restoreAssignments->close();

            $admission = $this->conn->prepare("UPDATE student_admissions SET status = 'pending_payment',
                seat_reserved_at = CURRENT_TIMESTAMP, seat_reserved_until = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'expired'");
            $until = $holdUntil->format('Y-m-d H:i:s');
            $admission->bind_param('siii', $until, $userId, $admissionId, $this->institutionId);
            $admission->execute();
            if ($admission->affected_rows !== 1) throw new RuntimeException('Admission changed during restoration.');
            $admission->close();

            $student = $this->conn->prepare("UPDATE students SET status = 'pending_payment' WHERE id = ? AND institution_id = ? AND status = 'inactive'");
            $student->bind_param('ii', $studentId, $this->institutionId);
            $student->execute();
            if ($student->affected_rows !== 1) throw new RuntimeException('Student changed during restoration.');
            $student->close();

            $voucher = $this->conn->prepare("UPDATE admission_form_vouchers SET workflow_status = 'provisional', updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'paid' AND workflow_status = 'expired'");
            $voucher->bind_param('iii', $voucherId, $this->institutionId, $studentId);
            $voucher->execute();
            if ($voucher->affected_rows !== 1) throw new RuntimeException('Voucher changed during restoration.');
            $voucher->close();

            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $history = $this->conn->prepare("INSERT INTO student_admission_status_history
                (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, reason, remarks, changed_by_user_id)
                VALUES (?, ?, ?, 'reservation_restored', 'expired', 'pending_payment', ?, ?, ?, ?)");
            $remarks = 'Restored paid form voucher ' . $row['voucher_no'] . '; seat hold until ' . $until . '; restored invoice IDs: ' . implode(',', $invoiceIds);
            $history->bind_param('iiisssi', $this->institutionId, $studentId, $admissionId, $today, $reason, $remarks, $userId);
            if (!$history->execute()) throw new RuntimeException('Unable to record admission restoration history.');
            $history->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROVISIONAL_ADMISSION_RESTORED',
                "Restored expired admission {$admissionId} for student {$studentId}; reason: {$reason}")) {
                throw new RuntimeException('Unable to audit admission restoration.');
            }

            $eligibility = (new AdmissionPaymentGateService($this->conn, $this->institutionId, $this->instTz))
                ->reconcile($studentId, $userId, $userEmail);
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit admission restoration.');
            return ['status' => 'success', 'message' => ($eligibility['eligible'] ?? false)
                ? 'Admission restored and payments verified. Continue to final admission confirmation.'
                : 'Admission restored. Review and collect the remaining required admission fees before confirmation.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) return ['status' => 'error', 'message' => $e->getMessage()];
            error_log('Expired provisional admission restoration failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to restore this admission. No records were changed.'];
        }
    }

    public function resetUnpaidReservation(int $voucherId, string $reason, string $userEmail, int $userId): array {
        $reason = trim($reason);
        if ($voucherId <= 0 || $userId <= 0 || mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            return ['status' => 'error', 'message' => 'A valid voucher and a reason of 10–255 characters are required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("SELECT v.voucher_no, v.student_id, sa.id AS admission_id,
                    sa.status AS admission_status, s.status AS student_status
                FROM admission_form_vouchers v
                JOIN student_admissions sa ON sa.institution_id = v.institution_id
                    AND sa.student_id = v.student_id AND sa.admission_form_no = v.voucher_no
                    AND sa.academic_session_id = v.session_id
                JOIN students s ON s.id = v.student_id AND s.institution_id = v.institution_id
                WHERE v.id = ? AND v.institution_id = ? AND v.status = 'paid'
                    AND v.workflow_status = 'provisional'
                ORDER BY sa.id DESC LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to lock provisional admission.');
            $stmt->bind_param('ii', $voucherId, $this->institutionId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row || $row['admission_status'] !== 'pending_payment' || $row['student_status'] !== 'pending_payment') {
                throw new DomainException('Only an unpaid provisional admission can be reset.');
            }
            $studentId = (int)$row['student_id'];
            $admissionId = (int)$row['admission_id'];

            $check = $this->conn->prepare("SELECT
                (SELECT COUNT(*) FROM student_admissions sa WHERE sa.institution_id = ? AND sa.student_id = ? AND sa.id <> ?
                    AND sa.status IN ('active','pending_payment','pending_confirmation','frozen')) AS other_admissions,
                (SELECT COUNT(*) FROM fee_payments p WHERE p.institution_id = ? AND p.student_id = ?) AS payments,
                (SELECT COUNT(*) FROM fee_exemptions e WHERE e.institution_id = ? AND e.student_id = ? AND e.admission_id = ?
                    AND e.status = 'pending') AS pending_concessions,
                (SELECT COUNT(*) FROM student_admission_refunds r WHERE r.institution_id = ? AND r.admission_id = ?) AS refunds");
            if (!$check) throw new RuntimeException('Unable to inspect admission dependencies.');
            $check->bind_param('iiiiiiiiii', $this->institutionId, $studentId, $admissionId,
                $this->institutionId, $studentId, $this->institutionId, $studentId, $admissionId,
                $this->institutionId, $admissionId);
            $check->execute();
            $dependencies = $check->get_result()->fetch_assoc();
            $check->close();
            if ((int)$dependencies['payments'] > 0) throw new DomainException('An academic payment is recorded. Review or reverse it before resetting this admission.');
            if ((int)$dependencies['pending_concessions'] > 0) throw new DomainException('A concession request is awaiting approval. Resolve it before resetting this admission.');
            if ((int)$dependencies['refunds'] > 0) throw new DomainException('A refund is linked to this admission. Finance review is required before reset.');
            if ((int)$dependencies['other_admissions'] > 0) throw new DomainException('Another active admission is linked to this student. Review it before reset.');

            $assignments = $this->conn->prepare("SELECT id FROM student_fee_plan_assignments
                WHERE institution_id = ? AND student_id = ? AND admission_id = ? AND status = 'active' FOR UPDATE");
            $assignments->bind_param('iii', $this->institutionId, $studentId, $admissionId);
            $assignments->execute();
            $assignmentRows = $assignments->get_result()->fetch_all(MYSQLI_ASSOC);
            $assignments->close();
            if (!$assignmentRows) throw new DomainException('Fee assignments need manual review before reset.');
            $assignmentIds = array_map('intval', array_column($assignmentRows, 'id'));
            $invoices = $this->conn->prepare("SELECT id, fee_assignment_id, status, paid_amount FROM fee_invoices
                WHERE institution_id = ? AND student_id = ? FOR UPDATE");
            $invoices->bind_param('ii', $this->institutionId, $studentId);
            $invoices->execute();
            $invoiceRows = $invoices->get_result()->fetch_all(MYSQLI_ASSOC);
            $invoices->close();
            if (!$invoiceRows) throw new DomainException('Admission challans need manual review before reset.');
            foreach ($invoiceRows as $invoice) {
                if (!in_array((int)$invoice['fee_assignment_id'], $assignmentIds, true)
                    || !in_array($invoice['status'], ['unpaid', 'overdue', 'exempted'], true)
                    || (float)$invoice['paid_amount'] > 0.009) {
                    throw new DomainException('A challan has a payment or other billing activity. Review it before reset.');
                }
            }

            $cancelInvoices = $this->conn->prepare("UPDATE fee_invoices SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND student_id = ? AND status IN ('unpaid','overdue','exempted') AND paid_amount = 0");
            $cancelInvoices->bind_param('ii', $this->institutionId, $studentId);
            $cancelInvoices->execute();
            if ($cancelInvoices->affected_rows !== count($invoiceRows)) throw new RuntimeException('Admission challans changed during reset.');
            $cancelInvoices->close();

            $endAssignments = $this->conn->prepare("UPDATE student_fee_plan_assignments SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND student_id = ? AND admission_id = ? AND status = 'active'");
            $endAssignments->bind_param('iii', $this->institutionId, $studentId, $admissionId);
            $endAssignments->execute();
            if ($endAssignments->affected_rows !== count($assignmentIds)) throw new RuntimeException('Fee assignments changed during reset.');
            $endAssignments->close();

            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $cancelAdmission = $this->conn->prepare("UPDATE student_admissions SET status = 'cancelled', cancellation_date = ?,
                cancellation_reason = ?, seat_reserved_until = NULL, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND status = 'pending_payment'");
            $cancelAdmission->bind_param('ssiii', $today, $reason, $userId, $admissionId, $this->institutionId);
            $cancelAdmission->execute();
            if ($cancelAdmission->affected_rows !== 1) throw new RuntimeException('Admission changed during reset.');
            $cancelAdmission->close();

            $deactivateStudent = $this->conn->prepare("UPDATE students SET status = 'inactive' WHERE id = ? AND institution_id = ? AND status = 'pending_payment'");
            $deactivateStudent->bind_param('ii', $studentId, $this->institutionId);
            $deactivateStudent->execute();
            if ($deactivateStudent->affected_rows !== 1) throw new RuntimeException('Student changed during reset.');
            $deactivateStudent->close();

            $resetVoucher = $this->conn->prepare("UPDATE admission_form_vouchers SET student_id = NULL,
                workflow_status = 'form_paid', updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND student_id = ? AND status = 'paid' AND workflow_status = 'provisional'");
            $resetVoucher->bind_param('iii', $voucherId, $this->institutionId, $studentId);
            $resetVoucher->execute();
            if ($resetVoucher->affected_rows !== 1) throw new RuntimeException('Form voucher changed during reset.');
            $resetVoucher->close();

            $history = $this->conn->prepare("INSERT INTO student_admission_status_history
                (institution_id, student_id, admission_id, action_type, status_before, status_after,
                 effective_date, reason, remarks, changed_by_user_id)
                VALUES (?, ?, ?, 'provisional_reset', 'pending_payment', 'cancelled', ?, ?, ?, ?)");
            $remarks = 'Unpaid challans cancelled; paid form voucher ' . $row['voucher_no'] . ' returned to fee setup.';
            $history->bind_param('iiisssi', $this->institutionId, $studentId, $admissionId, $today, $reason, $remarks, $userId);
            if (!$history->execute()) throw new RuntimeException('Unable to record admission reset history.');
            $history->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'PROVISIONAL_ADMISSION_RESET',
                "Reset provisional admission {$admissionId} for student {$studentId} from paid form voucher {$row['voucher_no']}; reason: {$reason}")) {
                throw new RuntimeException('Unable to audit admission reset.');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Unable to commit admission reset.');
            return ['status' => 'success', 'message' => 'Provisional admission removed. The paid form voucher is ready to create a new admission.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) return ['status' => 'error', 'message' => $e->getMessage()];
            error_log('Provisional admission reset failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to reset this admission. No records were changed.'];
        }
    }

    private function lockPaidVoucher(string $voucherRef): array {
        $voucherId = ctype_digit(ltrim($voucherRef, '#')) ? (int)ltrim($voucherRef, '#') : 0;
        $stmt = $this->conn->prepare("
            SELECT * FROM admission_form_vouchers
            WHERE institution_id = ? AND (id = ? OR voucher_no = ?)
            LIMIT 1 FOR UPDATE
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare form voucher lookup: ' . $this->conn->error);
        }
        $stmt->bind_param('iis', $this->institutionId, $voucherId, $voucherRef);
        $stmt->execute();
        $voucher = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$voucher) {
            throw new DomainException('Admission form voucher not found.');
        }
        if (($voucher['status'] ?? '') !== 'paid' || (float)($voucher['paid_amount'] ?? 0) < (float)($voucher['amount'] ?? 0)) {
            throw new DomainException('The admission form voucher must be fully paid first.');
        }
        if (!empty($voucher['student_id']) || !in_array(($voucher['workflow_status'] ?? ''), ['form_paid', 'waitlisted'], true)) {
            throw new DomainException('This admission form voucher has already entered the admission workflow.');
        }
        return $voucher;
    }

    private function resolveTechnology(int $technologyId): array {
        $stmt = $this->conn->prepare("
            SELECT t.id, t.name, t.dept_id
            FROM technologies t
            JOIN departments d ON d.id = t.dept_id
            WHERE t.id = ? AND d.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare technology validation: ' . $this->conn->error);
        }
        $stmt->bind_param('ii', $technologyId, $this->institutionId);
        $stmt->execute();
        $technology = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$technology) {
            throw new DomainException('Selected technology does not belong to this institution.');
        }
        return [(int)$technology['dept_id'], (string)$technology['name']];
    }

    private function validatePlacement(string $className, string &$section, string $admissionType): int {
        $stmt = $this->conn->prepare("SELECT id, academic_year_no FROM academic_classes WHERE institution_id = ? AND class_name = ? AND is_active = 1 LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare class validation: ' . $this->conn->error);
        }
        $stmt->bind_param('is', $this->institutionId, $className);
        $stmt->execute();
        $class = $stmt->get_result()->fetch_assoc() ?: [];
        $classId = (int)($class['id'] ?? 0);
        $stmt->close();
        if ($classId <= 0) {
            throw new DomainException('Selected class is not active for this institution.');
        }
        if ($admissionType === 'direct_2nd_year' && (int)($class['academic_year_no'] ?? 0) !== 2) {
            throw new DomainException('Direct 2nd Year admission must be placed in a class configured as academic year 2.');
        }

        $sections = [];
        $sectionStmt = $this->conn->prepare("SELECT section FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND is_active = 1 ORDER BY section");
        if (!$sectionStmt) {
            throw new RuntimeException('Unable to prepare section validation: ' . $this->conn->error);
        }
        $sectionStmt->bind_param('is', $this->institutionId, $className);
        $sectionStmt->execute();
        $result = $sectionStmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $sections[] = trim((string)$row['section']);
        }
        $sectionStmt->close();

        if ($sections) {
            $matched = null;
            foreach ($sections as $configured) {
                if (strcasecmp($configured, $section) === 0) {
                    $matched = $configured;
                    break;
                }
            }
            if ($matched === null) {
                throw new DomainException('Selected section is not configured for this class.');
            }
            $section = $matched;
        }

        return $classId;
    }

    private function validateRequiredPackages(array $assignments): ?string {
        $admissionCount = 0;
        $tuitionCount = 0;
        $admissionInstallments = false;
        $tuitionMode = '';
        foreach ($assignments as $assignment) {
            $type = strtolower((string)($assignment['plan_type'] ?? ''));
            $name = strtolower((string)($assignment['plan_name'] ?? ''));
            if ($type === 'scholarship') {
                return 'Select a tuition fee package. Scholarships and freeships must use the Concession field.';
            }
            if ($type === 'admission' || str_contains($name, 'admission')) {
                $admissionCount++;
                $admissionInstallments = ($assignment['billing_mode'] ?? '') === 'installments';
                if (!in_array(($assignment['billing_mode'] ?? ''), ['one_time', 'installments'], true)) {
                    return 'Admission fee package must use one-time or installment billing.';
                }
            }
            if (in_array($type, ['tuition', 'monthly', 'regular'], true) || str_contains($name, 'tuition')) {
                $tuitionCount++;
                $tuitionMode = (string)($assignment['billing_mode'] ?? '');
                if (!in_array(($assignment['billing_mode'] ?? ''), ['one_time', 'installments', 'deferred'], true)) {
                    return 'Tuition fee package must use one-time, installment, or deferred billing.';
                }
            }
        }
        if ($admissionCount !== 1 || $tuitionCount !== 1 || count($assignments) !== 2) {
            return 'Select one admission fee package and one tuition package.';
        }
        if ($admissionInstallments && $tuitionMode !== 'installments') {
            return 'Tuition must use installments when it starts after the admission balance is paid.';
        }
        return null;
    }

    private function insertProvisionalStudent(
        array $voucher,
        int $sessionId,
        int $technologyId,
        int $departmentId,
        string $className,
        string $section,
        string $shift,
        string $admissionType,
        string $enrollmentDate,
        ?int $primaryPlanId,
        string $temporaryReference
    ): array {
        $stmt = $this->conn->prepare("
            INSERT INTO students (
                institution_id, session_id, technology_id, department_id, roll_no,
                admission_form_no, name, father_name, phone, email, class_name, section,
                enrollment_date, admission_type, shift, status, fee_plan_id, username
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?, NULL)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare provisional student: ' . $this->conn->error);
        }
        $stmt->bind_param(
            'iiiisssssssssssi',
            $this->institutionId,
            $sessionId,
            $technologyId,
            $departmentId,
            $temporaryReference,
            $voucher['voucher_no'],
            $voucher['candidate_name'],
            $voucher['father_name'],
            $voucher['phone'],
            $voucher['email'],
            $className,
            $section,
            $enrollmentDate,
            $admissionType,
            $shift,
            $primaryPlanId
        );
        if (!$stmt->execute()) {
            throw new RuntimeException('Unable to create provisional student: ' . $stmt->error);
        }
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return ['id' => $id];
    }

    private function replaceTemporaryReference(int $studentId, int $sessionId, string $temporaryReference, string $provisionalReference): void {
        $stmt = $this->conn->prepare("UPDATE students SET roll_no = ? WHERE id = ? AND institution_id = ? AND session_id = ? AND roll_no = ?");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare provisional reference: ' . $this->conn->error);
        }
        $stmt->bind_param('siiis', $provisionalReference, $studentId, $this->institutionId, $sessionId, $temporaryReference);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('Unable to assign provisional admission reference.');
        }
        $stmt->close();
    }

    private function insertProvisionalAdmission(
        int $studentId,
        int $sessionId,
        int $departmentId,
        int $technologyId,
        int $academicClassId,
        string $className,
        string $section,
        string $shift,
        string $admissionType,
        string $concessionType,
        string $enrollmentDate,
        string $voucherNo,
        string $provisionalReference,
        string $reservedAt,
        string $reservedUntil,
        int $userId,
        int $voucherId
    ): int {
        $legacyKey = 'provisional:voucher:' . $voucherId . ':student:' . $studentId;
        $remarks = 'Provisional admission pending required payments and profile completion.';
        $stmt = $this->conn->prepare("
            INSERT INTO student_admissions (
                institution_id, student_id, roll_number, admission_form_no, provisional_reference,
                academic_session_id, department_id, technology_id, academic_class_id,
                class_name, section, admission_type, shift, status, admission_date,
                seat_reserved_at, seat_reserved_until, concession_type, legacy_source,
                legacy_import_key, remarks, created_by_user_id, updated_by_user_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?, ?, ?, ?,
                'provisional_admission', ?, ?, ?, ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare provisional admission: ' . $this->conn->error);
        }
        $stmt->bind_param(
            'iisssiiiissssssssssii',
            $this->institutionId,
            $studentId,
            $provisionalReference,
            $voucherNo,
            $provisionalReference,
            $sessionId,
            $departmentId,
            $technologyId,
            $academicClassId,
            $className,
            $section,
            $admissionType,
            $shift,
            $enrollmentDate,
            $reservedAt,
            $reservedUntil,
            $concessionType,
            $legacyKey,
            $remarks,
            $userId,
            $userId
        );
        if (!$stmt->execute()) {
            throw new RuntimeException('Unable to create provisional admission: ' . $stmt->error);
        }
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function getSeatHoldHours(): int {
        $stmt = $this->conn->prepare("SELECT provisional_seat_hold_hours FROM global_attendance_settings WHERE institution_id = ? LIMIT 1");
        if (!$stmt) {
            return 72;
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $hours = (int)($stmt->get_result()->fetch_assoc()['provisional_seat_hold_hours'] ?? 72);
        $stmt->close();
        return max(1, min(720, $hours));
    }

    private function getInstitutionData(): array {
        $stmt = $this->conn->prepare("SELECT id, institution_name, email, phone, currency_symbol FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return ['institution_name' => 'ScholarAIMS'];
        }
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: ['institution_name' => 'ScholarAIMS'];
        $stmt->close();
        return $row;
    }

}
