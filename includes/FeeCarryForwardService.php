<?php
declare(strict_types=1);

/** Existing installment balances shown on a later monthly voucher; never creates another charge. */
final class FeeCarryForwardService
{
    private const LEGACY_PACKAGE_TITLE_PATTERN = '^[0-9]+(st|nd|rd|th)[[:space:]]+Year[[:space:]]*-[[:space:]]*(Admission[[:space:]]*&[[:space:]]*Tuition([[:space:]]+Fee)?|Fee[[:space:]]+Package|([0-9]+(st|nd|rd|th)[[:space:]]+)?Installment|Outstanding[[:space:]]+Package[[:space:]]+Balance)$';

    public static function payableAmount(array $invoice, array $priorOpen = []): float
    {
        $current = max(0, (float)($invoice['total_amount'] ?? 0) - (float)($invoice['paid_amount'] ?? 0));
        $carried = array_sum(array_map(static fn(array $row): float => max(0, (float)($row['balance_amount'] ?? 0)), $priorOpen));
        return round($current + $carried, 2);
    }

    public static function priorOpenMany(mysqli $conn, int $institutionId, array $invoiceIds): array
    {
        $invoiceIds = array_values(array_unique(array_filter(array_map('intval', $invoiceIds), static fn(int $id): bool => $id > 0)));
        if ($institutionId <= 0 || !$invoiceIds) return [];
        $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
        $packageTitlePattern = self::LEGACY_PACKAGE_TITLE_PATTERN;
        $stmt = $conn->prepare("SELECT current.id AS current_id, older.id, older.title, older.due_date,
                       older.total_amount - older.paid_amount AS balance_amount,
                       DATE(COALESCE(older.issued_at, older.created_at)) AS invoice_issue_date
            FROM fee_invoices current
            JOIN fee_invoices older ON older.institution_id = current.institution_id
              AND older.student_id = current.student_id AND older.session_id = current.session_id
              AND older.id < current.id
              AND older.status IN ('unpaid','partial','overdue') AND older.total_amount > older.paid_amount
              AND (
                  older.fee_assignment_id IS NOT NULL
                  OR COALESCE(older.installment_group_id, 0) > 0
                  OR TRIM(older.title) REGEXP '{$packageTitlePattern}'
                  OR EXISTS (
                      SELECT 1 FROM fee_invoice_items older_item
                      WHERE older_item.institution_id = older.institution_id
                        AND older_item.invoice_id = older.id
                        AND older_item.fee_assignment_id IS NOT NULL
                  )
              )
            WHERE current.institution_id = ? AND current.id IN ({$placeholders})
              AND current.billing_run_key IS NOT NULL AND current.billing_period_key LIKE 'installment%'
              AND current.installment_no > 1 AND current.status NOT IN ('cancelled','exempted')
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
            || in_array((string)($invoice['status'] ?? ''), ['cancelled', 'exempted'], true)) {
            return [];
        }

        $packageTitlePattern = self::LEGACY_PACKAGE_TITLE_PATTERN;
        $stmt = $conn->prepare("SELECT older.id, older.title, older.due_date, older.total_amount, older.paid_amount,
                       older.student_id, older.session_id, older.status,
                       DATE(COALESCE(older.issued_at, older.created_at)) AS invoice_issue_date,
                       older.fee_assignment_id, older.installment_group_id
            FROM fee_invoices older
            WHERE older.institution_id = ? AND older.student_id = ? AND older.session_id = ?
              AND older.id < ?
              AND older.status IN ('unpaid', 'partial', 'overdue')
              AND older.total_amount > older.paid_amount
              AND (
                  older.fee_assignment_id IS NOT NULL
                  OR COALESCE(older.installment_group_id, 0) > 0
                  OR TRIM(older.title) REGEXP '{$packageTitlePattern}'
                  OR EXISTS (
                      SELECT 1 FROM fee_invoice_items older_item
                      WHERE older_item.institution_id = older.institution_id
                        AND older_item.invoice_id = older.id
                        AND older_item.fee_assignment_id IS NOT NULL
                  )
              )
            ORDER BY older.due_date, older.id" . ($lock ? ' FOR UPDATE' : ''));
        if (!$stmt) throw new RuntimeException('Unable to load prior installment balances.');
        $studentId = (int)($invoice['student_id'] ?? 0);
        $sessionId = (int)($invoice['session_id'] ?? 0);
        $invoiceId = (int)($invoice['id'] ?? $invoice['invoice_id'] ?? 0);
        $stmt->bind_param('iiii', $institutionId, $studentId, $sessionId, $invoiceId);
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
