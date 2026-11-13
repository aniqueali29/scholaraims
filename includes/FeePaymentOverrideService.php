<?php
declare(strict_types=1);

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/database_rate_limiter.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/PaymentMethodService.php';

final class FeePaymentOverrideService
{
    private const OTP_SESSION_KEY = 'fee_payment_amount_override_otp';

    public function __construct(private mysqli $conn, private int $institutionId)
    {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('Institution context is required.');
        }
    }

    public function availability(int $actorUserId): array
    {
        $email = $this->staffEmail($actorUserId);
        return ['available' => $email !== '', 'otp_email' => $this->maskEmail($email)];
    }

    public function requestOtp(int $invoiceId, int $actorUserId, string $actorEmail): array
    {
        if ($invoiceId <= 0 || $actorUserId <= 0) {
            return ['success' => false, 'message' => 'Invalid payment override request.'];
        }

        $invoice = $this->invoice($invoiceId);
        if (!$invoice || !in_array((string)$invoice['status'], ['unpaid', 'partial', 'overdue'], true)) {
            return ['success' => false, 'message' => 'Only an outstanding voucher can request an amount override.'];
        }

        $email = $this->staffEmail($actorUserId);
        if ($email === '') {
            return ['success' => false, 'message' => 'Your staff account email is unavailable.'];
        }

        unset($_SESSION[self::OTP_SESSION_KEY]);

        $limiter = new DatabaseRateLimiter($this->conn);
        $userLimit = $limiter->check('u_' . $actorUserId, 'fee_payment_override_otp', 3, 300);
        $institutionLimit = $limiter->check('inst_' . $this->institutionId, 'fee_payment_override_otp_global', 10, 300);
        if (empty($userLimit['allowed']) || empty($institutionLimit['allowed'])) {
            $reset = max((int)($userLimit['reset_in'] ?? 0), (int)($institutionLimit['reset_in'] ?? 0));
            return ['success' => false, 'message' => 'Too many code requests. Please wait ' . max(1, (int)ceil($reset / 60)) . ' minutes.'];
        }

        $otp = (string)random_int(100000, 999999);
        $delivery = EmailService::sendTemplateResult($this->institutionId, $email, 'fee_payment_override_otp', [
            'otp' => $otp,
            'student_name' => (string)$invoice['student_name'],
            'roll_no' => (string)($invoice['roll_no'] ?: '-'),
            'voucher_reference' => (string)($invoice['consumer_number'] ?: '#' . $invoiceId),
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high', [
            'business_type' => 'fee_payment_override_otp',
            'business_id' => $this->institutionId . ':' . $actorUserId . ':' . $invoiceId,
            'recipient_owner_type' => 'user',
            'recipient_owner_id' => $actorUserId,
        ]);

        if (empty($delivery['accepted'])) {
            logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_PAYMENT_OVERRIDE_OTP_FAILED', "OTP delivery failed for invoice #{$invoiceId}.");
            return ['success' => false, 'message' => 'Unable to deliver the verification code to your staff email.'];
        }

        $_SESSION[self::OTP_SESSION_KEY] = [
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId,
            'invoice_id' => $invoiceId,
            'hash' => password_hash($otp, PASSWORD_DEFAULT),
            'expires' => time() + 300,
            'attempts' => 0,
        ];
        logAdminAction($this->conn, $this->institutionId, $actorEmail, 'FEE_PAYMENT_OVERRIDE_OTP_SENT', "OTP sent for invoice #{$invoiceId}.");

        return [
            'success' => true,
            'message' => 'Verification code sent to ' . $this->maskEmail($email) . '.',
            'otp_email' => $this->maskEmail($email),
        ];
    }

    public function authorize(
        int $invoiceId,
        int $actorUserId,
        float $amount,
        string $otp,
        string $method = '',
        ?string $transactionReference = null,
        bool $documentedMultiInvoice = false
    ): array
    {
        $invoice = $this->invoice($invoiceId);
        if (!$invoice) {
            return ['success' => false, 'message' => 'Invoice not found or access denied.'];
        }

        $outstanding = round((float)$invoice['total_amount'] - (float)$invoice['paid_amount'], 2);
        if ($amount <= $outstanding) {
            return ['success' => true, 'authorized' => false];
        }

        require_once __DIR__ . '/FeeCarryForwardService.php';
        $carried = FeeCarryForwardService::priorOpen($this->conn, $this->institutionId, $invoice);
        $carriedBalance = round(array_sum(array_column($carried, 'balance_amount')), 2);
        if ($carriedBalance > 0 && $amount <= $outstanding + $carriedBalance + 0.009) {
            return ['success' => true, 'authorized' => true, 'authorization_source' => 'scheduled_carry_forward'];
        }

        if ($documentedMultiInvoice && PaymentMethodService::isBankMethod($method)) {
            $transactionReference = trim((string)$transactionReference);
            if ($transactionReference === '') {
                return ['success' => false, 'message' => 'Enter the paper voucher, deposit slip, or bank reference before allocating this collection across portal invoices.'];
            }

            return [
                'success' => true,
                'authorized' => true,
                'authorization_source' => 'documented_collection',
            ];
        }

        $state = $_SESSION[self::OTP_SESSION_KEY] ?? null;
        if (!$this->validState($state, $invoiceId, $actorUserId)) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['success' => false, 'message' => 'Request a fresh verification code before collecting more than this voucher balance.'];
        }
        if ((int)($state['attempts'] ?? 0) >= 3) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['success' => false, 'message' => 'Too many invalid verification attempts. Request a new code.'];
        }

        $otp = trim($otp);
        if (!preg_match('/^\d{6}$/', $otp) || !password_verify($otp, (string)$state['hash'])) {
            $_SESSION[self::OTP_SESSION_KEY]['attempts'] = (int)($state['attempts'] ?? 0) + 1;
            return ['success' => false, 'message' => 'Invalid verification code.'];
        }

        return ['success' => true, 'authorized' => true, 'authorization_source' => 'otp'];
    }

    public function consume(): void
    {
        unset($_SESSION[self::OTP_SESSION_KEY]);
    }

    private function invoice(int $invoiceId): ?array
    {
        $stmt = $this->conn->prepare('SELECT i.id, i.student_id, i.session_id, i.fee_assignment_id, i.installment_no, i.billing_period_key, i.billing_run_key, i.total_amount, i.paid_amount, i.status, i.consumer_number, s.name AS student_name, s.roll_no FROM fee_invoices i JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id WHERE i.id = ? AND i.institution_id = ? LIMIT 1');
        if (!$stmt) return null;
        $stmt->bind_param('ii', $invoiceId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function validState(mixed $state, int $invoiceId, int $actorUserId): bool
    {
        return is_array($state)
            && (int)($state['institution_id'] ?? 0) === $this->institutionId
            && (int)($state['actor_user_id'] ?? 0) === $actorUserId
            && (int)($state['invoice_id'] ?? 0) === $invoiceId
            && (int)($state['expires'] ?? 0) >= time()
            && !empty($state['hash']);
    }

    private function staffEmail(int $actorUserId): string
    {
        if ($actorUserId <= 0) return '';
        $stmt = $this->conn->prepare("SELECT email FROM users
            WHERE id = ? AND institution_id = ? AND blocked = 0
              AND COALESCE(staff_status, 'active') <> 'left'
              AND role NOT IN ('student', 'parent')
            LIMIT 1");
        if (!$stmt) return '';
        $stmt->bind_param('ii', $actorUserId, $this->institutionId);
        $stmt->execute();
        $email = strtolower(trim((string)($stmt->get_result()->fetch_assoc()['email'] ?? '')));
        $stmt->close();
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) return '';
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, min(2, strlen($local))) . str_repeat('*', max(3, strlen($local) - 2)) . '@' . $domain;
    }
}
