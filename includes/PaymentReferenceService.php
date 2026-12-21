<?php

/** Atomically reserves one canonical bank/provider reference across every payable type. */
final class PaymentReferenceService
{
    public function __construct(private mysqli $conn, private int $institutionId)
    {
    }

    public static function normalize(string $reference): string
    {
        return mb_substr(mb_strtolower((string)preg_replace('/[^A-Za-z0-9]/u', '', trim($reference))), 0, 150);
    }

    public function reserve(string $reference, string $sourceType, ?int $sourceId = null): string
    {
        $reference = mb_substr(trim($reference), 0, 150);
        $referenceKey = self::normalize($reference);
        if ($referenceKey === '') {
            throw new DomainException('The bank or provider payment reference must contain letters or numbers.');
        }
        if (!in_array($sourceType, ['fee_payment', 'admission_form_voucher'], true)) {
            throw new InvalidArgumentException('Unsupported payment-reference source.');
        }

        $stmt = $this->conn->prepare('INSERT INTO payment_reference_registry
            (institution_id,reference_key,reference_display,source_type,source_id)
            VALUES (?,?,?,?,?)');
        if (!$stmt) throw new RuntimeException('Unable to prepare the payment-reference reservation.');
        $stmt->bind_param('isssi', $this->institutionId, $referenceKey, $reference, $sourceType, $sourceId);
        try {
            $ok = $stmt->execute();
            $errorNo = $stmt->errno;
            $error = $stmt->error;
        } catch (mysqli_sql_exception $e) {
            $stmt->close();
            if ((int)$e->getCode() === 1062) {
                throw new DomainException('This bank or provider payment reference has already been used.');
            }
            throw $e;
        }
        $stmt->close();
        if (!$ok) {
            if ($errorNo === 1062) throw new DomainException('This bank or provider payment reference has already been used.');
            throw new RuntimeException('Unable to reserve the payment reference. ' . $error);
        }
        return $referenceKey;
    }

    public function attachSource(string $referenceKey, string $sourceType, int $sourceId): void
    {
        if ($sourceId <= 0) throw new InvalidArgumentException('A valid payment-reference source ID is required.');
        $stmt = $this->conn->prepare('UPDATE payment_reference_registry SET source_id=?
            WHERE institution_id=? AND reference_key=? AND source_type=? AND source_id IS NULL');
        if (!$stmt) throw new RuntimeException('Unable to prepare the payment-reference source update.');
        $stmt->bind_param('iiss', $sourceId, $this->institutionId, $referenceKey, $sourceType);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to finalize the payment-reference reservation. ' . $error);
        }
        $stmt->close();
    }
}
