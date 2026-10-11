<?php

final class InvoiceStatusPolicy {
    private const ALLOWED = [
        'collect_payment' => ['unpaid', 'partial', 'overdue'],
        'bulk_mark_paid' => ['unpaid', 'partial', 'overdue'],
        'reverse_payment' => ['unpaid', 'partial', 'paid', 'overdue'],
        'apply_discount' => ['unpaid', 'overdue'],
        'split' => ['unpaid', 'overdue'],
        'reschedule' => ['unpaid', 'overdue'],
        'delete' => ['unpaid'],
        'late_fee' => ['unpaid', 'partial', 'overdue'],
        'send_notification' => ['unpaid', 'partial', 'overdue'],
    ];

    public static function assertAllowed(string $status, string $mutation): void {
        $status = strtolower(trim($status));
        $allowed = self::ALLOWED[$mutation] ?? [];
        if (!in_array($status, $allowed, true)) {
            throw new DomainException(ucfirst(str_replace('_', ' ', $mutation)) . " is not allowed for an invoice with status '{$status}'.");
        }
    }
}
