<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/Mail/MailTemplate.php';

function resendAmountAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$service = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
resendAmountAssert($service !== false, 'Unable to read FeeInvoiceService.');
resendAmountAssert(str_contains($service, '$balanceAmount = round(max(0, (float)$inv[\'total_amount\'] - (float)$inv[\'paid_amount\']), 2);'), 'Resend does not calculate the authoritative invoice balance.');
resendAmountAssert((bool)preg_match('/sendFeeInvoice\([\s\S]*?\$balanceAmount,\s*\$inv\[\'due_date\'\]/', $service), 'Resend does not use the balance as the payment demand.');
resendAmountAssert(str_contains($service, "'idempotency_key' => \$windowKey")
    && str_contains($service, "'transactional_outbox' => true"),
    'Email resend does not stage through the idempotent transactional outbox.');
resendAmountAssert(str_contains($service, "'action_code' => 'FEE_INVOICE_NOTIFICATION_REQUESTED'")
    && str_contains($service, "'actor_user_id' => \$actorUserId"),
    'Invoice resend does not record the real notification actor.');

$rendered = MailTemplate::render('fee_invoice', [
    'institution_name' => 'DEV_TEST Institute',
    'student_name' => 'DEV_TEST Student',
    'roll_no' => 'DEV-1',
    'invoice_id' => 'DEV-INV-1',
    'invoice_title' => 'Tuition',
    'original_amount' => 'PKR 60,000.00',
    'paid_amount' => 'PKR 56,000.00',
    'balance_amount' => 'PKR 4,000.00',
    'due_date' => 'October 31, 2026',
    'login_url' => 'https://example.invalid/invoice',
]);
$html = (string)($rendered['html'] ?? '');
resendAmountAssert(str_contains($html, 'Original invoice') && str_contains($html, 'PKR 60,000.00'), 'Email omits the original invoice amount.');
resendAmountAssert(str_contains($html, 'Paid to date') && str_contains($html, 'PKR 56,000.00'), 'Email omits the paid amount.');
resendAmountAssert(str_contains($html, 'Balance due now') && str_contains($html, 'PKR 4,000.00'), 'Email omits the remaining balance.');

echo "Fee invoice resend amount checks passed.\n";
