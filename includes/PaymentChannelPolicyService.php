<?php

declare(strict_types=1);

require_once __DIR__ . '/audit_helpers.php';

/** Institution payment-channel policy; provider adapters remain separate. */
final class PaymentChannelPolicyService
{

    public function __construct(private mysqli $conn, private int $institutionId)
    {
        if ($institutionId <= 0) throw new InvalidArgumentException('A valid institution scope is required.');
    }

    public function current(): array
    {
        $manualBankMode = 'direct';
        $manual = $this->conn->prepare('SELECT manual_bank_verification_mode FROM global_attendance_settings WHERE institution_id=? LIMIT 1');
        $manual->bind_param('i', $this->institutionId);
        $manual->execute();
        $storedManualMode = (string)($manual->get_result()->fetch_column() ?: 'direct');
        $manual->close();
        if (in_array($storedManualMode, ['direct', 'reconciliation'], true)) $manualBankMode = $storedManualMode;

        return [
            'manual_bank_verification_mode' => $manualBankMode,
            'bank_reconciliation_required' => $manualBankMode === 'reconciliation',
        ];
    }

    public function requiresManualBankReconciliation(): bool
    {
        return (bool)$this->current()['bank_reconciliation_required'];
    }

    public function saveManualBankVerificationMode(string $mode, string $userEmail): array
    {
        $mode = trim($mode);
        if (!in_array($mode, ['direct', 'reconciliation'], true)) {
            return ['status' => 'error', 'message' => 'Select Direct Staff Confirmation or Reconciliation Required.'];
        }
        $this->conn->begin_transaction();
        try {
            $before = (string)$this->current()['manual_bank_verification_mode'];
            $stmt = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id,scanner_class_name,manual_bank_verification_mode)
                VALUES (?,'',?) ON DUPLICATE KEY UPDATE manual_bank_verification_mode=VALUES(manual_bank_verification_mode)");
            $stmt->bind_param('is', $this->institutionId, $mode);
            if (!$stmt->execute()) throw new RuntimeException('Unable to save the manual bank verification mode.');
            $stmt->close();
            if (!logAdminAction($this->conn, $this->institutionId, $userEmail, 'FINANCE_SETTINGS_UPDATED', "Changed manual bank verification mode from {$before} to {$mode}.")) {
                throw new RuntimeException('The setting could not be saved because its audit record failed.');
            }
            $this->conn->commit();
            return [
                'status' => 'success',
                'message' => $mode === 'direct'
                    ? 'Direct Staff Confirmation is active. New manual bank payments will be posted immediately.'
                    : 'Reconciliation Required is active. New manual bank payments will remain pending until matched.',
                'policy' => $this->current(),
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[PaymentChannelPolicyService::saveManualBankVerificationMode] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'The manual bank verification mode could not be saved.'];
        }
    }

}
