<?php
/**
 * AdmissionPaymentGateService
 *
 * Keeps provisional admissions blocked until required initial charges are paid.
 * An explicit admission installment arrangement can defer later admission and tuition charges.
 */

require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/RollNumberService.php';
require_once __DIR__ . '/FeePrintService.php';

class AdmissionPaymentGateService {
    private mysqli $conn;
    private int $institutionId;
    private DateTimeZone $instTz;

    public function __construct(mysqli $conn, int $institutionId, ?DateTimeZone $instTz = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->instTz = $instTz ?? new DateTimeZone('Asia/Karachi');
    }

    public function getEligibility(int $studentId): array {
        if ($studentId <= 0) {
            return $this->emptyResult('Invalid student.');
        }

        return $this->getEligibilityForStudents([$studentId])[$studentId]
            ?? $this->emptyResult('Required admission fee packages are not configured.');
    }

    public function getEligibilityForStudents(array $studentIds): array {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0)));
        if (!$studentIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $stmt = $this->conn->prepare("
            SELECT
                a.student_id,
                a.id AS assignment_id,
                a.fee_plan_id,
                a.financial_purpose,
                a.billing_mode,
                a.next_due_date,
                a.defer_tuition_until_admission_paid,
                a.contract_gross_amount,
                a.contract_discount_amount,
                a.contract_net_amount,
                fp.name AS plan_name,
                fp.plan_type,
                allocated.id AS invoice_id,
                allocated.assignment_id AS fee_assignment_id,
                allocated.installment_no,
                allocated.installment_count,
                allocated.invoice_status,
                allocated.total_amount,
                allocated.paid_amount,
                allocated.due_date,
                allocated.token,
                allocated.consumer_number
            FROM student_fee_plan_assignments a
            JOIN students current_student
              ON current_student.id = a.student_id
             AND current_student.institution_id = a.institution_id
             AND current_student.session_id = a.session_id
            JOIN student_admissions current_admission
              ON current_admission.id = a.admission_id
             AND current_admission.institution_id = a.institution_id
             AND current_admission.student_id = a.student_id
             AND current_admission.academic_session_id = a.session_id
             AND current_admission.status NOT IN ('cancelled','rejected')
            JOIN fee_plans fp
              ON fp.id = a.fee_plan_id
             AND fp.institution_id = a.institution_id
            LEFT JOIN (
                SELECT fi.id, fi.institution_id, fi.student_id,
                       fi.fee_assignment_id AS assignment_id,
                       fi.installment_no, fi.installment_count,
                       fi.status AS invoice_status, fi.total_amount, fi.paid_amount,
                       fi.due_date, fi.token, fi.consumer_number
                FROM fee_invoices fi
                WHERE fi.fee_assignment_id IS NOT NULL

                UNION ALL

                SELECT legacy.id, legacy.institution_id, legacy.student_id,
                       fii.fee_assignment_id AS assignment_id,
                       1 AS installment_no, NULL AS installment_count,
                       CASE
                           WHEN legacy.status = 'exempted' THEN 'exempted'
                           WHEN SUM(fii.paid_amount) + 0.009 >= SUM(fii.amount - fii.discount_amount) THEN 'paid'
                           WHEN SUM(fii.paid_amount) > 0 THEN 'partial'
                           ELSE legacy.status
                       END AS invoice_status,
                       SUM(fii.amount - fii.discount_amount) AS total_amount,
                       SUM(fii.paid_amount) AS paid_amount,
                       legacy.due_date, legacy.token, legacy.consumer_number
                FROM fee_invoice_items fii
                JOIN fee_invoices legacy
                  ON legacy.id = fii.invoice_id AND legacy.institution_id = fii.institution_id
                WHERE legacy.fee_assignment_id IS NULL
                  AND fii.fee_assignment_id IS NOT NULL
                GROUP BY legacy.id, legacy.institution_id, legacy.student_id,
                         fii.fee_assignment_id, legacy.status, legacy.due_date,
                         legacy.token, legacy.consumer_number
            ) allocated
              ON allocated.institution_id = a.institution_id
             AND allocated.student_id = a.student_id
             AND allocated.assignment_id = a.id
            WHERE a.institution_id = ?
              AND a.student_id IN ({$placeholders})
              AND a.status = 'active'
            ORDER BY a.student_id ASC, a.id ASC, allocated.installment_no ASC, allocated.id ASC
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to verify required admission payments: ' . $this->conn->error);
        }
        $params = array_merge([$this->institutionId], $studentIds);
        $stmt->bind_param('i' . str_repeat('i', count($studentIds)), ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $rowsByStudent = [];
        foreach ($rows as $row) {
            $rowsByStudent[(int)$row['student_id']][] = $row;
        }

        $results = [];
        foreach ($studentIds as $studentId) {
            $results[$studentId] = $this->buildEligibility($rowsByStudent[$studentId] ?? []);
        }
        return $results;
    }

    private function buildEligibility(array $rows): array {
        $admissionPlans = [];
        $tuitionPlans = [];
        foreach ($rows as $row) {
            $assignmentId = (int)$row['assignment_id'];
            $financialPurpose = strtolower(trim((string)$row['financial_purpose']));

            if ($financialPurpose === 'admission') {
                $admissionPlans[$assignmentId][] = $row;
            }
            if ($financialPurpose === 'tuition') {
                $tuitionPlans[$assignmentId][] = $row;
            }
        }

        $admissionPaid = !empty($admissionPlans);
        $admissionInstallments = false;
        $admissionRequiredInvoices = [];
        foreach ($admissionPlans as $planRows) {
            $invoices = array_values(array_filter($planRows, static fn(array $row): bool => !empty($row['invoice_id'])));
            if (($planRows[0]['billing_mode'] ?? '') === 'installments') {
                $admissionInstallments = true;
                $invoices = array_values(array_filter($invoices, static fn(array $row): bool => (int)$row['installment_no'] === 1));
            }
            if (empty($invoices)) {
                $admissionPaid = false;
                break;
            }
            array_push($admissionRequiredInvoices, ...$invoices);
            foreach ($invoices as $invoice) {
                if (!in_array(strtolower((string)$invoice['invoice_status']), ['paid', 'exempted'], true)) {
                    $admissionPaid = false;
                    break 2;
                }
            }
        }

        $tuitionFirstPaid = !empty($tuitionPlans);
        $tuitionRequiredInvoices = [];
        $tuitionHeld = false;
        $tuitionDeferredAtAdmission = false;
        foreach ($tuitionPlans as $planRows) {
            $tuitionDeferredAtAdmission = $tuitionDeferredAtAdmission
                || (int)($planRows[0]['defer_tuition_until_admission_paid'] ?? 0) === 1;
            $billingMode = strtolower((string)($planRows[0]['billing_mode'] ?? 'installments'));
            $requiredInvoices = array_values(array_filter(
                $planRows,
                static fn(array $row): bool => !empty($row['invoice_id'])
            ));
            if (in_array($billingMode, ['installments', 'deferred'], true)) {
                $requiredInvoices = array_values(array_filter(
                    $requiredInvoices,
                    static fn(array $row): bool => (int)$row['installment_no'] === 1
                ));
            } elseif ($requiredInvoices) {
                usort($requiredInvoices, static function (array $left, array $right): int {
                    return [(string)($left['due_date'] ?? ''), (int)$left['invoice_id']]
                        <=> [(string)($right['due_date'] ?? ''), (int)$right['invoice_id']];
                });
                $requiredInvoices = [reset($requiredInvoices)];
            }
            if (empty($requiredInvoices)) {
                $tuitionFirstPaid = false;
                if ((int)($planRows[0]['defer_tuition_until_admission_paid'] ?? 0) === 1) $tuitionHeld = true;
                break;
            }
            array_push($tuitionRequiredInvoices, ...$requiredInvoices);
            foreach ($requiredInvoices as $invoice) {
                if (!in_array(strtolower((string)$invoice['invoice_status']), ['paid', 'exempted'], true)) {
                    $tuitionFirstPaid = false;
                    break 2;
                }
            }
        }
        $tuitionUnpriced = false;
        foreach ($tuitionPlans as $planRows) {
            $first = $planRows[0] ?? [];
            $hasInvoice = count(array_filter($planRows, static fn(array $row): bool => !empty($row['invoice_id']))) > 0;
            $gross = (float)($first['contract_gross_amount'] ?? 0);
            $net = (float)($first['contract_net_amount'] ?? 0);
            $discount = (float)($first['contract_discount_amount'] ?? 0);
            if (!$hasInvoice && $net <= 0.009
                && ($gross <= 0.009 || $discount + 0.009 < $gross)) {
                $tuitionUnpriced = true;
                break;
            }
        }
        $requirementsConfigured = !empty($admissionPlans) && !empty($tuitionPlans) && !$tuitionUnpriced;
        $eligible = $requirementsConfigured && $admissionPaid && ($admissionInstallments || $tuitionDeferredAtAdmission || $tuitionFirstPaid);
        $missing = [];
        if (empty($admissionPlans)) {
            $missing[] = 'admission fee package';
        } elseif (!$admissionPaid) {
            $missing[] = $admissionInstallments ? 'paid first admission installment' : 'paid admission fee invoice';
        }
        if (empty($tuitionPlans)) {
            $missing[] = 'tuition fee package';
        } elseif ($tuitionUnpriced) {
            $missing[] = 'priced tuition fee package';
        } elseif (!$tuitionFirstPaid && !$admissionInstallments && !$tuitionDeferredAtAdmission) {
            $missing[] = 'required paid tuition invoice';
        }

        $admissionInvoices = array_values(array_filter(
            array_merge(...array_values($admissionPlans ?: [[]])),
            static fn(array $row): bool => !empty($row['invoice_id'])
        ));
        $tuitionFirstInvoices = $tuitionRequiredInvoices;
        $tuitionInvoices = [];
        foreach ($tuitionPlans as $planRows) {
            foreach ($planRows as $row) {
                if (!empty($row['invoice_id'])) $tuitionInvoices[(int)$row['invoice_id']] = $row;
            }
        }
        $requiredNow = [];
        foreach (array_merge($admissionRequiredInvoices, ($admissionInstallments || $tuitionDeferredAtAdmission) ? [] : $tuitionFirstInvoices) as $row) {
            $requiredNow[(int)$row['assignment_id'] . ':' . (int)$row['invoice_id']] = $row;
        }
        $sum = static function(array $invoices, string $field): float {
            return round(array_sum(array_map(static fn(array $invoice): float => (float)($invoice[$field] ?? 0), $invoices)), 2);
        };
        $outstanding = static function(array $invoices): float {
            return round(array_sum(array_map(static fn(array $invoice): float => max(0, (float)($invoice['total_amount'] ?? 0) - (float)($invoice['paid_amount'] ?? 0)), $invoices)), 2);
        };
        $allInvoiceMap = [];
        foreach (array_merge($admissionInvoices, array_values($tuitionInvoices)) as $invoice) {
            $allInvoiceMap[(int)$invoice['assignment_id'] . ':' . (int)$invoice['invoice_id']] = $invoice;
        }
        $allInvoices = array_values($allInvoiceMap);

        $contractSummary = static function(array $assignments, array $fallbackInvoices) use ($sum): array {
            $total = 0.0;
            $grossTotal = 0.0;
            $discount = 0.0;
            foreach ($assignments as $assignmentRows) {
                $first = $assignmentRows[0] ?? [];
                $net = (float)($first['contract_net_amount'] ?? 0);
                $gross = (float)($first['contract_gross_amount'] ?? 0);
                if ($net > 0 || $gross > 0) {
                    $total += $net;
                    $grossTotal += $gross > 0 ? $gross : $net;
                    $discount += (float)($first['contract_discount_amount'] ?? 0);
                    continue;
                }

                $assignmentInvoices = [];
                foreach ($assignmentRows as $row) {
                    if (!empty($row['invoice_id'])) {
                        $assignmentInvoices[(int)$row['invoice_id']] = $row;
                    }
                }
                $invoiceTotal = $sum(array_values($assignmentInvoices), 'total_amount');
                $total += $invoiceTotal;
                $grossTotal += $invoiceTotal;
            }

            if (!$assignments) {
                $total = $sum($fallbackInvoices, 'total_amount');
                $grossTotal = $total;
            }
            return ['total' => round($total, 2), 'gross' => round($grossTotal, 2), 'discount' => round($discount, 2)];
        };
        $admissionContract = $contractSummary($admissionPlans, $admissionInvoices);
        $tuitionContract = $contractSummary($tuitionPlans, array_values($tuitionInvoices));
        $admissionFullyPaid = $admissionContract['total'] <= 0.009
            ? $admissionPaid
            : $sum($admissionInvoices, 'paid_amount') + 0.009 >= $admissionContract['total'];
        $contractTotal = round($admissionContract['total'] + $tuitionContract['total'], 2);
        $contractPaid = $sum($allInvoices, 'paid_amount');
        $nextInvoice = null;
        foreach (array_merge($admissionRequiredInvoices, $admissionInstallments ? [] : $tuitionFirstInvoices) as $invoice) {
            if (!in_array(strtolower((string)$invoice['invoice_status']), ['paid', 'exempted'], true)) {
                $nextInvoice = $invoice;
                break;
            }
        }
        $challanTokens = [];
        $concessionPending = false;
        foreach (array_merge($admissionRequiredInvoices, $admissionInstallments ? [] : $tuitionFirstInvoices) as $row) {
            if (in_array(strtolower((string)($row['invoice_status'] ?? '')), ['cancelled', 'exempted'], true)) {
                continue;
            }
            $token = trim((string)($row['token'] ?? ''));
            if ($token !== '') {
                if (FeePrintService::hasPendingConcession($this->conn, $this->institutionId, (int)$row['invoice_id'])) {
                    $concessionPending = true;
                    continue;
                }
                $challanTokens[$token] = true;
            }
        }

        return [
            'eligible' => $eligible,
            'requirements_configured' => $requirementsConfigured,
            'admission_paid' => $admissionPaid,
            'admission_installments' => $admissionInstallments,
            'tuition_held' => $tuitionHeld,
            'admission_fully_paid' => $admissionFullyPaid,
            'tuition_first_paid' => $tuitionFirstPaid,
            'admission_invoices' => $admissionInvoices,
            'tuition_first_invoices' => $tuitionFirstInvoices,
            'fee_summary' => [
                'admission_total' => $admissionContract['total'],
                'tuition_total' => $tuitionContract['total'],
                'tuition_gross' => $tuitionContract['gross'],
                'tuition_discount' => $tuitionContract['discount'],
                'total_payable' => $contractTotal,
                'total_paid' => $contractPaid,
                'total_outstanding' => round(max(0, $contractTotal - $contractPaid), 2),
                'due_now' => $outstanding(array_values($requiredNow)),
            ],
            'next_invoice' => $nextInvoice,
            'challan_tokens' => array_keys($challanTokens),
            'concession_pending' => $concessionPending,
            'missing' => $missing,
            'message' => $eligible
                ? (($admissionInstallments || $tuitionDeferredAtAdmission) ? 'Admission payment received; tuition follows its separate billing schedule.' : 'Required admission fees are paid or authority-exempted.')
                : 'Admission requires ' . implode(' and ', $missing) . '.',
        ];
    }

    public function reconcile(int $studentId, int $userId, string $userEmail): array {
        $eligibility = $this->getEligibility($studentId);

        $stmt = $this->conn->prepare("SELECT name, username, status, roll_no, old_roll_no, technology_id, class_name, section, session_id, shift, admission_type FROM students WHERE id = ? AND institution_id = ? LIMIT 1 FOR UPDATE");
        if (!$stmt) {
            throw new RuntimeException('Unable to lock provisional admission: ' . $this->conn->error);
        }
        $stmt->bind_param('ii', $studentId, $this->institutionId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) {
            return ['status' => 'noop'] + $eligibility;
        }

        if (!empty($eligibility['admission_fully_paid'])) {
            $nextMonth = (new DateTimeImmutable('first day of next month', $this->instTz))->format('Y-m-d');
            $startTuition = $this->conn->prepare("UPDATE student_fee_plan_assignments a
                SET a.next_due_date = CASE WHEN a.first_due_date > ? THEN a.first_due_date ELSE ? END
                WHERE a.institution_id = ? AND a.student_id = ? AND a.session_id = ? AND a.status = 'active'
                  AND a.financial_purpose = 'tuition' AND a.billing_mode = 'installments'
                  AND a.next_installment_no = 1 AND a.next_due_date IS NULL
                  AND a.contract_net_amount > 0.009
                  AND NOT EXISTS (SELECT 1 FROM fee_invoices i
                      WHERE i.institution_id = a.institution_id AND i.fee_assignment_id = a.id)");
            if (!$startTuition) throw new RuntimeException('Unable to prepare tuition billing activation.');
            $studentSessionId = (int)$student['session_id'];
            $startTuition->bind_param('ssiii', $nextMonth, $nextMonth, $this->institutionId, $studentId, $studentSessionId);
            if (!$startTuition->execute()) {
                $error = $startTuition->error;
                $startTuition->close();
                throw new RuntimeException('Unable to activate tuition billing. ' . $error);
            }
            $startTuition->close();
        }

        $currentStatus = strtolower((string)$student['status']);
        if ($eligibility['eligible'] && $currentStatus === 'pending_payment') {
            $this->transition($studentId, $student, 'pending_payment', 'pending_confirmation', $userId, $userEmail);
            return ['status' => 'advanced'] + $eligibility;
        }

        if ($eligibility['eligible'] && $currentStatus === 'pending_confirmation' && str_starts_with((string)($student['roll_no'] ?? ''), 'PA-')) {
            $this->transition($studentId, $student, 'pending_confirmation', 'pending_confirmation', $userId, $userEmail);
            return ['status' => 'roll_repaired'] + $eligibility;
        }

        if (!$eligibility['eligible'] && $currentStatus === 'pending_confirmation') {
            $this->transition($studentId, $student, 'pending_confirmation', 'pending_payment', $userId, $userEmail);
            return ['status' => 'reverted'] + $eligibility;
        }

        if (!$eligibility['eligible'] && $eligibility['requirements_configured'] && $currentStatus === 'active') {
            return ['status' => 'active_ineligible'] + $eligibility;
        }

        return ['status' => 'noop'] + $eligibility;
    }

    private function transition(int $studentId, array $student, string $from, string $to, int $userId, string $userEmail): void {
        $reason = $to === 'pending_confirmation'
            ? 'Required initial admission payment received. Awaiting final admission confirmation.'
            : 'Required admission payment was reversed or is incomplete.';

        $studentSessionId = (int)($student['session_id'] ?? 0);
        $admLookup = $this->conn->prepare("SELECT id FROM student_admissions WHERE student_id = ? AND institution_id = ? AND academic_session_id = ? AND status = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        if (!$admLookup) {
            throw new RuntimeException('Unable to lock the admission lifecycle record: ' . $this->conn->error);
        }
        $admLookup->bind_param('iiis', $studentId, $this->institutionId, $studentSessionId, $from);
        $admLookup->execute();
        $admissionId = (int)($admLookup->get_result()->fetch_assoc()['id'] ?? 0);
        $admLookup->close();
        if ($admissionId <= 0) {
            throw new DomainException('The matching admission lifecycle record was not found; no status was changed.');
        }

        $officialRoll = (string)($student['roll_no'] ?? '');
        $officialOldRoll = (string)($student['old_roll_no'] ?? '');
        $assignedOfficialRoll = false;
        if ($to === 'pending_confirmation' && ($officialRoll === '' || str_starts_with($officialRoll, 'PA-'))) {
            $rollResult = (new RollNumberService($this->conn, $this->institutionId))->generateRollNumber([
                'technology_id' => (int)($student['technology_id'] ?? 0),
                'class_name' => (string)($student['class_name'] ?? ''),
                'section' => (string)($student['section'] ?? ''),
                'session_id' => (int)($student['session_id'] ?? 0),
                'shift' => (string)($student['shift'] ?? ''),
                'admission_type' => (string)($student['admission_type'] ?? ''),
            ], null, true);
            if (empty($rollResult['success'])) {
                throw new DomainException($rollResult['message'] ?? 'Unable to generate the official roll number.');
            }
            $officialRoll = (string)$rollResult['roll_no'];
            $officialOldRoll = (string)($rollResult['old_roll_no'] ?? '');
            $assignedOfficialRoll = true;
        }

        $upd = $this->conn->prepare("UPDATE students SET status = ?, roll_no = ?, old_roll_no = ? WHERE id = ? AND institution_id = ? AND status = ?");
        if (!$upd) {
            throw new RuntimeException('Unable to update provisional admission status: ' . $this->conn->error);
        }
        $upd->bind_param('sssiis', $to, $officialRoll, $officialOldRoll, $studentId, $this->institutionId, $from);
        $upd->execute();
        $changed = $upd->affected_rows === 1;
        $upd->close();
        if (!$changed) {
            throw new RuntimeException('The student admission status changed concurrently; no lifecycle transition was completed.');
        }

        if (!empty($student['username'])) {
            $blocked = 1;
            $userStmt = $this->conn->prepare("UPDATE users SET blocked = ?, suspension_reason = ? WHERE username = ? AND institution_id = ?");
            if ($userStmt) {
                $userStmt->bind_param('issi', $blocked, $reason, $student['username'], $this->institutionId);
                $userStmt->execute();
                $userStmt->close();
            }
        }

        if ($admissionId > 0) {
            $reservationUpdate = $to === 'pending_confirmation' ? ', seat_reserved_until = NULL' : '';
            $adm = $this->conn->prepare("UPDATE student_admissions SET status = ?, roll_number = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP{$reservationUpdate} WHERE id = ? AND institution_id = ? AND status = ?");
            if (!$adm) {
                throw new RuntimeException('Unable to update admission lifecycle status: ' . $this->conn->error);
            }
            $adm->bind_param('ssiiis', $to, $officialRoll, $userId, $admissionId, $this->institutionId, $from);
            if (!$adm->execute() || $adm->affected_rows !== 1) {
                $error = $adm->error;
                $adm->close();
                throw new RuntimeException('The admission lifecycle status could not be updated. ' . $error);
            }
            $adm->close();

            if ($assignedOfficialRoll) {
                $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
                $rollHistory = $this->conn->prepare("
                    INSERT INTO student_admission_roll_history (
                        institution_id, student_id, admission_id, old_roll_number,
                        new_roll_number, change_type, effective_date, reason, remarks,
                        changed_by_user_id
                    ) VALUES (?, ?, ?, ?, ?, 'initial_assignment', ?,
                        'Official roll assigned after required payment confirmation',
                        'Replaced provisional admission reference', ?)
                ");
                if (!$rollHistory) {
                    throw new RuntimeException('Unable to prepare official roll history.');
                }
                $provisionalReference = (string)($student['roll_no'] ?? '');
                $rollHistory->bind_param('iiisssi', $this->institutionId, $studentId, $admissionId, $provisionalReference, $officialRoll, $today, $userId);
                if (!$rollHistory->execute()) {
                    throw new RuntimeException('Unable to record official roll assignment.');
                }
                $rollHistory->close();
            }

            $isRollRepair = $from === $to;
            $actionType = $isRollRepair
                ? 'official_roll_repaired'
                : ($to === 'pending_confirmation' ? 'payment_confirmed' : 'payment_reverted');
            $historyReason = $isRollRepair
                ? 'Official roll assigned to an already-paid provisional admission'
                : ($to === 'pending_confirmation' ? 'Required admission payments received' : 'Required admission payment reversed');
            $today = (new DateTimeImmutable('now', $this->instTz))->format('Y-m-d');
            $hist = $this->conn->prepare("
                INSERT INTO student_admission_status_history (
                    institution_id, student_id, admission_id, action_type,
                    status_before, status_after, effective_date, reason, remarks,
                    changed_by_user_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($hist) {
                $hist->bind_param(
                    'iiissssssi',
                    $this->institutionId,
                    $studentId,
                    $admissionId,
                    $actionType,
                    $from,
                    $to,
                    $today,
                    $historyReason,
                    $reason,
                    $userId
                );
                $hist->execute();
                $hist->close();
            }
        }

        $auditAction = $from === $to
            ? 'STUDENT_ADMISSION_ROLL_REPAIRED'
            : ($to === 'pending_confirmation' ? 'STUDENT_ADMISSION_PAYMENT_CONFIRMED' : 'STUDENT_ADMISSION_PAYMENT_REVERTED');
        logAdminAction(
            $this->conn,
            $this->institutionId,
            $userEmail,
            $auditAction,
            $reason . ' Student: ' . ($student['name'] ?? $studentId)
        );
    }

    private function emptyResult(string $message): array {
        return [
            'eligible' => false,
            'requirements_configured' => false,
            'admission_paid' => false,
            'admission_installments' => false,
            'tuition_held' => false,
            'admission_fully_paid' => false,
            'tuition_first_paid' => false,
            'admission_invoices' => [],
            'tuition_first_invoices' => [],
            'fee_summary' => [
                'admission_total' => 0.0,
                'tuition_total' => 0.0,
                'total_payable' => 0.0,
                'total_paid' => 0.0,
                'total_outstanding' => 0.0,
                'due_now' => 0.0,
            ],
            'next_invoice' => null,
            'challan_tokens' => [],
            'missing' => ['valid student'],
            'message' => $message,
        ];
    }
}
