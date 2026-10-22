<?php
/**
 * Materializes future installments when an authorized advance payment needs
 * more payable vouchers from the selected fee arrangement.
 */

require_once __DIR__ . '/FeeInvoiceService.php';

final class FeeInstallmentAdvanceService {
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

    /**
     * @return array{invoice_ids:int[],issued_amount:float}
     */
    public function issueToCover(
        int $studentId,
        int $sessionId,
        int $assignmentId,
        float $amountNeeded,
        int $userId,
        string $userEmail,
        array $institution
    ): array {
        $remaining = round(max(0, $amountNeeded), 2);
        if ($remaining <= 0) return ['invoice_ids' => [], 'issued_amount' => 0.0];

        $invoiceService = new FeeInvoiceService(
            $this->conn,
            $this->institutionId,
            $this->activeSessionId,
            $this->instTz
        );
        $invoiceIds = [];
        $issuedAmount = 0.0;

        while ($remaining > 0.004) {
            $stmt = $this->conn->prepare("SELECT billing_mode, next_installment_no, installment_count, next_due_date
                FROM student_fee_plan_assignments
                WHERE id = ? AND institution_id = ? AND student_id = ? AND session_id = ? AND status = 'active'
                FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Unable to load the next scheduled installment.');
            $stmt->bind_param('iiii', $assignmentId, $this->institutionId, $studentId, $sessionId);
            $stmt->execute();
            $assignment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$assignment) throw new DomainException('The selected fee arrangement is unavailable.');
            if ((string)($assignment['billing_mode'] ?? '') !== 'installments'
                || empty($assignment['next_installment_no'])
                || empty($assignment['next_due_date'])) break;

            $created = $invoiceService->createAssignmentCharge(
                $studentId,
                $assignmentId,
                'scheduled',
                0.0,
                (string)$assignment['next_due_date'],
                $userId,
                $userEmail,
                $institution,
                null,
                true
            );
            if (($created['status'] ?? '') !== 'success') {
                throw new DomainException((string)($created['message'] ?? 'Unable to issue the next scheduled installment.'));
            }

            $chargeAmount = round((float)($created['charge_amount'] ?? 0), 2);
            $invoiceId = (int)($created['invoice_id'] ?? 0);
            if ($chargeAmount <= 0 || $invoiceId <= 0) {
                throw new RuntimeException('The next installment was not created correctly.');
            }
            $invoiceIds[] = $invoiceId;
            $issuedAmount = round($issuedAmount + $chargeAmount, 2);
            $remaining = round($remaining - $chargeAmount, 2);
        }

        return ['invoice_ids' => $invoiceIds, 'issued_amount' => $issuedAmount];
    }
}
