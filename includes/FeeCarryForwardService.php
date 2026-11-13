<?php
declare(strict_types=1);

/** Existing installment balances shown on a later monthly voucher; never creates another charge. */
final class FeeCarryForwardService
{
    public static function priorOpenMany(mysqli $conn, int $institutionId, array $invoiceIds): array
    {
        $invoiceIds = array_values(array_unique(array_filter(array_map('intval', $invoiceIds), static fn(int $id): bool => $id > 0)));
        if ($institutionId <= 0 || !$invoiceIds) return [];
        $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
        $stmt = $conn->prepare("SELECT current.id AS current_id, older.id, older.title, older.due_date,
                       older.total_amount - older.paid_amount AS balance_amount,
                       DATE(COALESCE(older.issued_at, older.created_at)) AS invoice_issue_date
            FROM fee_invoices current
            JOIN fee_invoices older ON older.institution_id = current.institution_id
              AND older.student_id = current.student_id AND older.session_id = current.session_id
              AND older.fee_assignment_id = current.fee_assignment_id
              AND older.id < current.id AND older.installment_no < current.installment_no
              AND older.status IN ('unpaid','partial','overdue') AND older.total_amount > older.paid_amount
            WHERE current.institution_id = ? AND current.id IN ({$placeholders})
              AND current.billing_run_key IS NOT NULL AND current.billing_period_key LIKE 'installment%'
              AND current.installment_no > 1 AND current.status IN ('unpaid','partial','overdue')
            ORDER BY current.id, older.due_date, older.id");
        if (!$stmt) throw new RuntimeException('Unable to load carried installment balances.');
        $params = array_merge([$institutionId], $invoiceIds);
        $stmt->bind_param('i' . str_repeat('i', count($invoiceIds)), ...$params);
        $stmt->execute();
        $grouped = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $currentId = (int)$row['current_id'];
            $row['balance_amount'] = round((float)$row['balance_amount'], 2);
            $grouped[$currentId][] = $row;
        }
        $stmt->close();
        return $grouped;
    }

    public static function priorOpen(mysqli $conn, int $institutionId, array $invoice, bool $lock = false): array
    {
        $assignmentId = (int)($invoice['fee_assignment_id'] ?? 0);
        $installmentNo = (int)($invoice['installment_no'] ?? 0);
        if ($institutionId <= 0 || $assignmentId <= 0 || $installmentNo <= 1
            || !str_starts_with((string)($invoice['billing_period_key'] ?? ''), 'installment')
            || empty($invoice['billing_run_key'])
            || !in_array((string)($invoice['status'] ?? ''), ['unpaid', 'partial', 'overdue'], true)) {
            return [];
        }

        $stmt = $conn->prepare("SELECT older.id, older.title, older.due_date, older.total_amount, older.paid_amount,
                       older.student_id, older.session_id, older.status,
                       DATE(COALESCE(older.issued_at, older.created_at)) AS invoice_issue_date,
                       older.fee_assignment_id, older.installment_group_id
            FROM fee_invoices older
            WHERE older.institution_id = ? AND older.student_id = ? AND older.session_id = ?
              AND older.fee_assignment_id = ? AND older.id < ? AND older.installment_no < ?
              AND older.status IN ('unpaid', 'partial', 'overdue')
              AND older.total_amount > older.paid_amount
            ORDER BY older.due_date, older.id" . ($lock ? ' FOR UPDATE' : ''));
        if (!$stmt) throw new RuntimeException('Unable to load prior installment balances.');
        $studentId = (int)($invoice['student_id'] ?? 0);
        $sessionId = (int)($invoice['session_id'] ?? 0);
        $invoiceId = (int)($invoice['id'] ?? $invoice['invoice_id'] ?? 0);
        $stmt->bind_param('iiiiii', $institutionId, $studentId, $sessionId, $assignmentId, $invoiceId, $installmentNo);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            $row['balance_amount'] = round((float)$row['total_amount'] - (float)$row['paid_amount'], 2);
        }
        unset($row);
        return $rows;
    }
}
