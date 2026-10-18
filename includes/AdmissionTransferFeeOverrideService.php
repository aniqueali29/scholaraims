<?php
declare(strict_types=1);

require_once __DIR__ . '/license_helper.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/database_rate_limiter.php';
require_once __DIR__ . '/audit_helpers.php';

final class AdmissionTransferFeeOverrideService
{
    private const OTP_SESSION_KEY = 'admission_transfer_fee_override_otp';

    public function __construct(private mysqli $conn, private int $institutionId)
    {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException('Institution context is required.');
        }
    }

    public function availability(): array
    {
        $email = $this->licenseEmail();
        return [
            'available' => $email !== '',
            'otp_email' => $this->maskEmail($email),
        ];
    }

    public function requestOtp(int $admissionId, string $transferType, int $actorUserId, string $actorEmail): array
    {
        $transferType = $this->normalizeType($transferType);
        if ($admissionId <= 0 || $actorUserId <= 0 || $transferType === '') {
            return ['success' => false, 'message' => 'Invalid fee-edit request.'];
        }

        $admission = $this->admission($admissionId);
        if (!$admission || ($admission['status'] ?? '') !== 'active') {
            return ['success' => false, 'message' => 'Only an active admission can request a fee override.'];
        }

        $email = $this->licenseEmail();
        if ($email === '') {
            return ['success' => false, 'message' => 'The registered license email is unavailable.'];
        }

        // A new request always invalidates an earlier challenge, including when
        // the replacement message cannot be delivered.
        unset($_SESSION[self::OTP_SESSION_KEY]);

        $limiter = new DatabaseRateLimiter($this->conn);
        $userLimit = $limiter->check('u_' . $actorUserId, 'transfer_fee_override_otp', 3, 300);
        $institutionLimit = $limiter->check('inst_' . $this->institutionId, 'transfer_fee_override_otp_global', 10, 300);
        if (empty($userLimit['allowed']) || empty($institutionLimit['allowed'])) {
            $reset = max((int)($userLimit['reset_in'] ?? 0), (int)($institutionLimit['reset_in'] ?? 0));
            return ['success' => false, 'message' => 'Too many code requests. Please wait ' . max(1, (int)ceil($reset / 60)) . ' minutes.'];
        }

        $otp = (string)random_int(100000, 999999);
        $label = $transferType === 'technology' ? 'Technology Transfer' : 'Shift Transfer';
        $delivery = EmailService::sendTemplateResult($this->institutionId, $email, 'lifecycle_transfer_fee_override_otp', [
            'otp' => $otp,
            'transfer_type' => $label,
            'student_name' => (string)($admission['student_name'] ?? 'Student'),
            'roll_no' => (string)($admission['roll_number'] ?? '-'),
            'expires_in' => '5 minutes',
        ], 'AUTH_SEC', 'high');

        if (empty($delivery['accepted'])) {
            logAdminAction($this->conn, $this->institutionId, $actorEmail, 'ADMISSION_TRANSFER_FEE_OVERRIDE_OTP_FAILED', "OTP delivery failed for {$transferType} transfer on admission {$admissionId}.");
            return ['success' => false, 'message' => 'Unable to deliver the verification code to the registered license email.'];
        }

        $_SESSION[self::OTP_SESSION_KEY] = [
            'institution_id' => $this->institutionId,
            'actor_user_id' => $actorUserId,
            'admission_id' => $admissionId,
            'transfer_type' => $transferType,
            'hash' => password_hash($otp, PASSWORD_DEFAULT),
            'expires' => time() + 300,
            'attempts' => 0,
        ];
        logAdminAction($this->conn, $this->institutionId, $actorEmail, 'ADMISSION_TRANSFER_FEE_OVERRIDE_OTP_SENT', "OTP sent for {$transferType} transfer on admission {$admissionId}.");

        return [
            'success' => true,
            'message' => 'Verification code sent to ' . $this->maskEmail($email) . '.',
            'otp_email' => $this->maskEmail($email),
        ];
    }

    public function resolveFee(int $admissionId, string $transferType, int $actorUserId, array $data, float $configuredFee): array
    {
        if (!array_key_exists('transfer_fee', $data) || trim((string)$data['transfer_fee']) === '') {
            return ['success' => true, 'fee' => $configuredFee, 'overridden' => false];
        }

        $rawFee = trim((string)$data['transfer_fee']);
        if (!is_numeric($rawFee)) {
            return ['success' => false, 'error' => 'INVALID_TRANSFER_FEE', 'message' => 'Enter a valid transfer fee.'];
        }
        $fee = round((float)$rawFee, 2);
        if ($fee < 0 || $fee > 99999999.99) {
            return ['success' => false, 'error' => 'INVALID_TRANSFER_FEE', 'message' => 'Transfer fee must be between Rs. 0.00 and Rs. 99,999,999.99.'];
        }
        if (abs($fee - $configuredFee) < 0.005) {
            return ['success' => true, 'fee' => $configuredFee, 'overridden' => false];
        }

        $transferType = $this->normalizeType($transferType);
        $state = $_SESSION[self::OTP_SESSION_KEY] ?? null;
        if (!$this->validState($state, $admissionId, $transferType, $actorUserId)) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['success' => false, 'error' => 'FEE_OVERRIDE_OTP_REQUIRED', 'message' => 'Request a fresh verification code before changing the transfer fee.'];
        }
        if ((int)($state['attempts'] ?? 0) >= 3) {
            unset($_SESSION[self::OTP_SESSION_KEY]);
            return ['success' => false, 'error' => 'FEE_OVERRIDE_OTP_LOCKED', 'message' => 'Too many invalid verification attempts. Request a new code.'];
        }

        $otp = trim((string)($data['fee_override_otp'] ?? ''));
        if (!preg_match('/^\d{6}$/', $otp) || !password_verify($otp, (string)$state['hash'])) {
            $_SESSION[self::OTP_SESSION_KEY]['attempts'] = (int)($state['attempts'] ?? 0) + 1;
            return ['success' => false, 'error' => 'INVALID_FEE_OVERRIDE_OTP', 'message' => 'Invalid verification code.'];
        }

        return ['success' => true, 'fee' => $fee, 'overridden' => true];
    }

    public function consume(): void
    {
        unset($_SESSION[self::OTP_SESSION_KEY]);
    }

    private function admission(int $admissionId): ?array
    {
        $stmt = $this->conn->prepare('SELECT a.id, a.status, a.roll_number, s.name AS student_name FROM student_admissions a JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id WHERE a.id = ? AND a.institution_id = ? LIMIT 1');
        $stmt->bind_param('ii', $admissionId, $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function validState(mixed $state, int $admissionId, string $transferType, int $actorUserId): bool
    {
        return is_array($state)
            && $transferType !== ''
            && (int)($state['institution_id'] ?? 0) === $this->institutionId
            && (int)($state['actor_user_id'] ?? 0) === $actorUserId
            && (int)($state['admission_id'] ?? 0) === $admissionId
            && hash_equals((string)($state['transfer_type'] ?? ''), $transferType)
            && (int)($state['expires'] ?? 0) >= time()
            && !empty($state['hash']);
    }

    private function normalizeType(string $transferType): string
    {
        $transferType = strtolower(trim($transferType));
        return in_array($transferType, ['shift', 'technology'], true) ? $transferType : '';
    }

    private function licenseEmail(): string
    {
        try {
            $data = LicenseHelper::getLicenseData();
            $email = strtolower(trim((string)($data['email'] ?? $data['envato_username'] ?? '')));
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        } catch (Throwable) {
            return '';
        }
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) return '';
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, min(2, strlen($local))) . str_repeat('*', max(3, strlen($local) - 2)) . '@' . $domain;
    }
}
