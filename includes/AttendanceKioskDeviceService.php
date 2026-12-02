<?php

require_once __DIR__ . '/AuditEventService.php';

final class AttendanceKioskDeviceService {
    public function __construct(private mysqli $conn) {}

    public function register(int $institutionId, int $sessionId, int $userId, string $deviceName): array {
        $deviceName = trim($deviceName);
        if ($institutionId <= 0 || $sessionId <= 0 || $userId <= 0) {
            return ['success' => false, 'message' => 'An institution, active session, and administrator are required.'];
        }
        if ($deviceName === '' || mb_strlen($deviceName) > 120) {
            return ['success' => false, 'message' => 'Enter a device name of 120 characters or fewer.'];
        }

        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $tokenHash = hash('sha256', $rawToken);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO attendance_kiosk_devices
                 (institution_id, session_id, device_name, token_hash, status, created_by)
                 VALUES (?, ?, ?, ?, 'active', ?)"
            );
            if (!$stmt) throw new RuntimeException('The kiosk device could not be prepared.');
            $stmt->bind_param('iissi', $institutionId, $sessionId, $deviceName, $tokenHash, $userId);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('The kiosk device could not be registered.');
            }
            $deviceId = (int)$stmt->insert_id;
            $stmt->close();

            $audited = (new AuditEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $userId,
                'action_code' => 'ATTENDANCE_KIOSK_DEVICE_REGISTERED',
                'module' => 'attendance',
                'target_type' => 'attendance_kiosk_device',
                'target_id' => (string)$deviceId,
                'target_label' => $deviceName,
                'summary' => 'Registered an offline attendance kiosk device.',
                'metadata' => ['session_id' => $sessionId],
                'idempotency_key' => 'attendance-kiosk-device-register:' . $institutionId . ':' . $deviceId,
            ]);
            if (!$audited) throw new RuntimeException('The kiosk registration audit could not be recorded.');
            $this->conn->commit();
            return ['success' => true, 'device_id' => $deviceId, 'device_name' => $deviceName, 'device_token' => $rawToken];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Attendance kiosk registration failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The offline kiosk could not be registered.'];
        }
    }

    public function authenticate(string $rawToken): ?array {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $rawToken)) return null;
        $tokenHash = hash('sha256', $rawToken);
        $stmt = $this->conn->prepare(
            "SELECT id, institution_id, session_id, device_name
             FROM attendance_kiosk_devices
             WHERE token_hash = ? AND status = 'active'
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('s', $tokenHash);
        $stmt->execute();
        $device = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if (!$device) return null;

        $deviceId = (int)$device['id'];
        $touch = $this->conn->prepare('UPDATE attendance_kiosk_devices SET last_seen_at = NOW() WHERE id = ? AND token_hash = ?');
        if ($touch) {
            $touch->bind_param('is', $deviceId, $tokenHash);
            $touch->execute();
            $touch->close();
        }
        return [
            'id' => $deviceId,
            'institution_id' => (int)$device['institution_id'],
            'session_id' => (int)($device['session_id'] ?? 0),
            'device_name' => (string)$device['device_name'],
        ];
    }

    public function listForInstitution(int $institutionId): array {
        $stmt = $this->conn->prepare(
            'SELECT id, session_id, device_name, status, last_seen_at, revoked_at, created_at
             FROM attendance_kiosk_devices
             WHERE institution_id = ?
             ORDER BY status = \'active\' DESC, id DESC'
        );
        if (!$stmt) return [];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $devices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $devices;
    }

    public function revoke(int $institutionId, int $deviceId, int $userId): array {
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "UPDATE attendance_kiosk_devices
                 SET status = 'revoked', revoked_at = NOW()
                 WHERE id = ? AND institution_id = ? AND status = 'active'"
            );
            if (!$stmt) throw new RuntimeException('The kiosk device could not be prepared for revocation.');
            $stmt->bind_param('ii', $deviceId, $institutionId);
            $stmt->execute();
            $changed = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$changed) throw new RuntimeException('The kiosk device was not found or was already revoked.');
            if (!(new AuditEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $userId,
                'action_code' => 'ATTENDANCE_KIOSK_DEVICE_REVOKED',
                'module' => 'attendance',
                'target_type' => 'attendance_kiosk_device',
                'target_id' => (string)$deviceId,
                'summary' => 'Revoked an offline attendance kiosk device.',
                'idempotency_key' => 'attendance-kiosk-device-revoke:' . $institutionId . ':' . $deviceId,
            ])) {
                throw new RuntimeException('The kiosk revocation audit could not be recorded.');
            }
            $this->conn->commit();
            return ['success' => true, 'message' => 'Offline kiosk access revoked.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
