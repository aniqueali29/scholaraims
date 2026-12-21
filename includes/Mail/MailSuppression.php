<?php

class MailSuppression
{
    public static function record(
        mysqli $conn,
        int $institutionId,
        string $recipient,
        string $reason,
        string $source,
        bool $allowEssential = false,
        ?string $details = null
    ): bool {
        $recipient = strtolower(trim($recipient));
        if ($institutionId <= 0 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) return false;

        $stmt = $conn->prepare(
            "INSERT INTO email_suppressions
                (institution_id, recipient, reason, source, allow_essential, details)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                reason = VALUES(reason), source = VALUES(source),
                allow_essential = LEAST(allow_essential, VALUES(allow_essential)),
                details = VALUES(details), updated_at = CURRENT_TIMESTAMP"
        );
        if (!$stmt) return false;
        $allow = $allowEssential ? 1 : 0;
        $details = $details !== null ? substr($details, 0, 500) : null;
        $stmt->bind_param('isssis', $institutionId, $recipient, $reason, $source, $allow, $details);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            require_once __DIR__ . '/../AuditEventService.php';
            (new AuditEventService($conn))->record([
                'institution_id' => $institutionId,
                'action_code' => 'EMAIL_SUPPRESSION_RECORDED',
                'actor_category' => $source === 'brevo_webhook' ? 'system' : null,
                'module' => 'communication',
                'target_type' => 'email_suppression',
                'target_id' => $recipient,
                'target_label' => $recipient,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Recorded email suppression for recipient ({$reason})",
                'details' => "Email suppression recorded. Reason: {$reason}, Source: {$source}, Allow essential: " . ($allowEssential ? 'yes' : 'no') . ($details ? ", Details: {$details}" : ''),
                'metadata' => [
                    'reason' => $reason,
                    'source' => $source,
                    'allow_essential' => $allowEssential,
                ],
            ]);
        }
        return $ok;
    }

    public static function check(?mysqli $conn, int $institutionId, string $recipient, bool $essential): array
    {
        if (!$conn || $conn->connect_error) {
            return ['available' => false, 'suppressed' => true, 'reason' => 'suppression_check_unavailable'];
        }
        $recipient = strtolower(trim($recipient));
        if ($institutionId <= 0 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return ['available' => true, 'suppressed' => true, 'reason' => 'invalid_recipient'];
        }

        $stmt = $conn->prepare(
            'SELECT reason, source, allow_essential
             FROM email_suppressions
             WHERE institution_id = ? AND recipient = ? LIMIT 1'
        );
        if (!$stmt) return ['available' => false, 'suppressed' => true, 'reason' => 'suppression_check_unavailable'];
        $stmt->bind_param('is', $institutionId, $recipient);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['available' => false, 'suppressed' => true, 'reason' => 'suppression_check_unavailable'];
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || ($essential && (int)$row['allow_essential'] === 1)) {
            return ['available' => true, 'suppressed' => false];
        }
        return [
            'available' => true,
            'suppressed' => true,
            'reason' => (string)$row['reason'],
            'source' => (string)$row['source'],
        ];
    }
}
