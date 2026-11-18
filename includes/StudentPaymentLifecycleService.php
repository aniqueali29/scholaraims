<?php

require_once __DIR__ . '/StudentFeePlanService.php';

final class StudentPaymentLifecycleService {
    public function __construct(
        private mysqli $conn,
        private int $institutionId,
        private DateTimeZone $timezone = new DateTimeZone('Asia/Karachi')
    ) {}

    public static function invoiceState(string $status, string $dueDate, float $total, float $paid, ?string $lastPaidDate, string $today): string {
        if ($status === 'cancelled') return 'cancelled';
        if ($status === 'exempted') return 'waived';
        if ($total - $paid <= 0.009) return $lastPaidDate !== null && $lastPaidDate > $dueDate ? 'paid_late' : 'paid';
        if ($dueDate < $today) return $paid > 0.009 ? 'partial_overdue' : 'overdue';
        return $paid > 0.009 ? 'partial' : ($dueDate === $today ? 'due_today' : 'unpaid');
    }

    public function get(int $studentId): array {
        if ($studentId <= 0) return ['status' => 'error', 'message' => 'Student not found.'];
        $studentStmt = $this->conn->prepare('SELECT name, roll_no FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
        $studentStmt->bind_param('ii', $studentId, $this->institutionId);
        $studentStmt->execute();
        $student = $studentStmt->get_result()->fetch_assoc();
        $studentStmt->close();
        if (!$student) return ['status' => 'error', 'message' => 'Student not found.'];

        $today = (new DateTimeImmutable('today', $this->timezone))->format('Y-m-d');
        $pendingTuition = [];
        $pendingStmt = $this->conn->prepare("SELECT session_id FROM fee_exemptions WHERE institution_id = ? AND student_id = ? AND status = 'pending' AND requested_concession_type <> 'Exempted'");
        $pendingStmt->bind_param('ii', $this->institutionId, $studentId);
        $pendingStmt->execute();
        foreach ($pendingStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $request) $pendingTuition[(int)$request['session_id']] = true;
        $pendingStmt->close();
        $rows = [];
        $billedByAssignment = [];
        $paymentMap = [];
        $paymentsStmt = $this->conn->prepare("SELECT p.invoice_id, p.amount, p.payment_date
            FROM fee_payments p
            JOIN fee_invoices i ON i.id = p.invoice_id AND i.institution_id = p.institution_id
            WHERE p.institution_id = ? AND i.student_id = ? AND p.status = 'captured'
            ORDER BY p.payment_date, p.id");
        $paymentsStmt->bind_param('ii', $this->institutionId, $studentId);
        $paymentsStmt->execute();
        foreach ($paymentsStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $payment) {
            $paymentMap[(int)$payment['invoice_id']][] = [
                'date' => substr((string)$payment['payment_date'], 0, 10),
                'amount' => round((float)$payment['amount'], 2),
            ];
        }
        $paymentsStmt->close();

        $invoiceStmt = $this->conn->prepare("SELECT i.id, i.title, i.due_date, i.total_amount, i.paid_amount, i.status, i.session_id,
                i.fee_assignment_id, i.billing_period_key, i.installment_no,
                COALESCE(a.financial_purpose, fp.plan_type, 'other') AS purpose,
                COALESCE(sess.name, '') AS session_name
            FROM fee_invoices i
            LEFT JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
            LEFT JOIN fee_plans fp ON fp.id = i.fee_plan_id AND fp.institution_id = i.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = i.session_id AND sess.institution_id = i.institution_id
            WHERE i.institution_id = ? AND i.student_id = ?
            ORDER BY i.due_date, i.id");
        $invoiceStmt->bind_param('ii', $this->institutionId, $studentId);
        $invoiceStmt->execute();
        foreach ($invoiceStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $invoice) {
            $invoiceId = (int)$invoice['id'];
            $payments = $paymentMap[$invoiceId] ?? [];
            $lastPaidDate = $payments ? $payments[count($payments) - 1]['date'] : null;
            $amount = round((float)$invoice['total_amount'], 2);
            $paid = round((float)$invoice['paid_amount'], 2);
            $state = self::invoiceState((string)$invoice['status'], (string)$invoice['due_date'], $amount, $paid, $lastPaidDate, $today);
            $assignmentId = (int)($invoice['fee_assignment_id'] ?? 0);
            if ($assignmentId > 0 && !in_array($state, ['cancelled', 'waived'], true)) {
                $billedByAssignment[$assignmentId] = ($billedByAssignment[$assignmentId] ?? 0) + $amount;
            }
            $rows[] = [
                'kind' => 'invoice', 'id' => $invoiceId, 'title' => (string)$invoice['title'],
                'purpose' => (string)$invoice['purpose'], 'session' => (string)$invoice['session_name'],
                'due_date' => (string)$invoice['due_date'], 'amount' => $amount, 'paid' => $paid,
                'balance' => in_array($state, ['cancelled', 'waived'], true) ? 0 : round(max(0, $amount - $paid), 2),
                'state' => $state, 'payments' => $payments,
                'concession_pending' => $paid + 0.009 < $amount && (string)$invoice['purpose'] === 'tuition' && !empty($pendingTuition[(int)$invoice['session_id']]),
                'reference' => (string)($invoice['billing_period_key'] ?: ($invoice['installment_no'] ? 'Installment ' . $invoice['installment_no'] : '')),
            ];
        }
        $invoiceStmt->close();

        $legacyStmt = $this->conn->prepare("SELECT item.fee_assignment_id, SUM(item.amount - item.discount_amount) AS billed_amount
            FROM fee_invoice_items item
            JOIN fee_invoices i ON i.id = item.invoice_id AND i.institution_id = item.institution_id
            WHERE item.institution_id = ? AND i.student_id = ? AND item.fee_assignment_id IS NOT NULL
              AND i.fee_assignment_id IS NULL AND i.status NOT IN ('cancelled', 'exempted')
            GROUP BY item.fee_assignment_id");
        $legacyStmt->bind_param('ii', $this->institutionId, $studentId);
        $legacyStmt->execute();
        foreach ($legacyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $legacy) {
            $assignmentId = (int)$legacy['fee_assignment_id'];
            $billedByAssignment[$assignmentId] = ($billedByAssignment[$assignmentId] ?? 0) + (float)$legacy['billed_amount'];
        }
        $legacyStmt->close();

        $formStmt = $this->conn->prepare("SELECT v.voucher_no, v.due_date, v.amount, v.paid_amount, v.status, v.paid_at, sess.name AS session_name
            FROM admission_form_vouchers v
            LEFT JOIN academic_sessions sess ON sess.id = v.session_id AND sess.institution_id = v.institution_id
            WHERE v.institution_id = ? AND v.student_id = ? AND v.superseded_fee_invoice_id IS NULL
            ORDER BY v.due_date, v.id");
        $formStmt->bind_param('ii', $this->institutionId, $studentId);
        $formStmt->execute();
        foreach ($formStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $form) {
            $amount = round((float)$form['amount'], 2);
            $paid = round((float)$form['paid_amount'], 2);
            $paidDate = $form['paid_at'] ? substr((string)$form['paid_at'], 0, 10) : null;
            $state = self::invoiceState((string)$form['status'], (string)$form['due_date'], $amount, $paid, $paidDate, $today);
            $rows[] = [
                'kind' => 'form', 'id' => 0, 'title' => 'Admission form voucher ' . (string)$form['voucher_no'],
                'purpose' => 'admission form', 'session' => (string)($form['session_name'] ?? ''),
                'due_date' => (string)$form['due_date'], 'amount' => $amount, 'paid' => $paid,
                'balance' => $state === 'cancelled' ? 0 : round(max(0, $amount - $paid), 2),
                'state' => $state,
                'payments' => $paidDate ? [['date' => $paidDate, 'amount' => $paid]] : [],
                'reference' => (string)$form['voucher_no'],
            ];
        }
        $formStmt->close();

        $assignmentStmt = $this->conn->prepare("SELECT a.id, a.session_id, a.financial_purpose, a.billing_mode, a.installment_count,
                a.first_installment_amount, a.second_installment_amount, a.recurring_amount, a.interval_months, a.contract_net_amount,
                a.next_installment_no, a.next_due_date, a.first_due_date, a.promise_due_date, a.defer_tuition_until_admission_paid,
                fp.name AS plan_name, COALESCE(sess.name, '') AS session_name
            FROM student_fee_plan_assignments a
            JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = a.session_id AND sess.institution_id = a.institution_id
            WHERE a.institution_id = ? AND a.student_id = ? AND a.status = 'active'
            ORDER BY a.id");
        $assignmentStmt->bind_param('ii', $this->institutionId, $studentId);
        $assignmentStmt->execute();
        $assignments = $assignmentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $assignmentStmt->close();
        $dateGenerator = new StudentFeePlanService($this->conn, $this->institutionId, null, $this->timezone);
        $estimatedTuitionStart = [];
        foreach ($assignments as $admission) {
            if ($admission['financial_purpose'] !== 'admission' || !$admission['next_due_date']) continue;
            $remainingSlots = (int)$admission['installment_count'] - (int)$admission['next_installment_no'] + 1;
            if ($remainingSlots < 1) continue;
            $admissionDates = $dateGenerator->generateInstallmentDueDates(
                (string)$admission['next_due_date'], $remainingSlots, max(1, (int)$admission['interval_months'])
            );
            $lastAdmissionDate = end($admissionDates);
            if ($lastAdmissionDate >= $today) {
                $estimatedTuitionStart[(int)$admission['session_id']] = (new DateTimeImmutable($lastAdmissionDate, $this->timezone))
                    ->modify('first day of next month')->format('Y-m-d');
            }
        }
        foreach ($assignments as $assignment) {
            $nextNo = (int)($assignment['next_installment_no'] ?? 0);
            $count = (int)($assignment['installment_count'] ?? 1);
            if ($nextNo < 1 || $nextNo > max(1, $count)) continue;
            $assignmentId = (int)$assignment['id'];
            $remaining = round(max(0, (float)$assignment['contract_net_amount'] - ($billedByAssignment[$assignmentId] ?? 0)), 2);
            if ($remaining <= 0.009) continue;
            $slots = max(1, $count - $nextNo + 1);
            $due = (string)($assignment['next_due_date'] ?? '');
            $estimated = false;
            if ($due === '' && $assignment['financial_purpose'] === 'tuition'
                && isset($estimatedTuitionStart[(int)$assignment['session_id']])) {
                $due = max($estimatedTuitionStart[(int)$assignment['session_id']], (string)($assignment['first_due_date'] ?? ''));
                $estimated = true;
            } elseif ($due === '' && $assignment['financial_purpose'] === 'tuition'
                && !empty($assignment['defer_tuition_until_admission_paid'])) {
                $due = max((new DateTimeImmutable('first day of next month', $this->timezone))->format('Y-m-d'),
                    (string)($assignment['first_due_date'] ?? ''));
                $estimated = true;
            }
            $dates = $due !== '' ? $dateGenerator->generateInstallmentDueDates($due, $slots, max(1, (int)$assignment['interval_months'])) : [];
            for ($offset = 0; $offset < $slots; $offset++) {
                $installmentNo = $nextNo + $offset;
                $configuredAmount = (float)($installmentNo === 1
                    ? $assignment['first_installment_amount']
                    : ($installmentNo === 2 && $assignment['second_installment_amount'] !== null
                        ? $assignment['second_installment_amount'] : $assignment['recurring_amount']));
                $amount = $offset === $slots - 1
                    ? $remaining
                    : min($remaining, round($configuredAmount > 0 ? $configuredAmount : $remaining / ($slots - $offset), 2));
                if ($amount <= 0.009) break;
                $remaining = round(max(0, $remaining - $amount), 2);
                $rows[] = [
                    'kind' => 'planned', 'id' => 0,
                    'title' => (string)$assignment['plan_name'] . ($count > 1 ? ' · Installment ' . ($nextNo + $offset) . '/' . $count : ''),
                    'purpose' => (string)$assignment['financial_purpose'], 'session' => (string)$assignment['session_name'],
                    'due_date' => $dates[$offset] ?? null, 'estimated' => $estimated, 'amount' => $amount, 'paid' => 0.0,
                    'balance' => $amount, 'state' => empty($assignment['next_due_date']) ? 'held' : (($dates[$offset] ?? '') < $today ? 'billing_pending' : 'upcoming'),
                    'payments' => [], 'reference' => 'Projected, not yet invoiced',
                    'concession_pending' => $assignment['financial_purpose'] === 'tuition' && !empty($pendingTuition[(int)$assignment['session_id']]),
                ];
            }
        }

        usort($rows, static fn(array $a, array $b): int => [($a['due_date'] ?? '9999-12-31'), $a['kind'] === 'planned' ? 1 : 0, $a['id']]
            <=> [($b['due_date'] ?? '9999-12-31'), $b['kind'] === 'planned' ? 1 : 0, $b['id']]);
        return ['status' => 'success', 'student' => $student, 'as_of' => $today, 'rows' => $rows];
    }
}
