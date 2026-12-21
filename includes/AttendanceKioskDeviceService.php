<?php

require_once __DIR__ . '/AuditEventService.php';

final class AttendanceKioskDeviceService {
    public function __construct(private mysqli $conn) {}

    public function institutionSettings(int $institutionId): array {
        if ($institutionId <= 0) return [];
        // Older installations may not have the optional timezone column yet.
        $column = $this->conn->prepare("SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'institutions' AND column_name = 'timezone'");
        $hasTimezone = $column && $column->execute() && $column->get_result()->num_rows > 0;
        if ($column) $column->close();
        $fields = $hasTimezone ? ', timezone' : '';
        $stmt = $this->conn->prepare("SELECT institution_name, logo_small_path, logo_path, favicon_path{$fields}
            FROM institutions WHERE id = ? LIMIT 1");
        if (!$stmt) return [];
        $stmt->bind_param('i', $institutionId);
        $settings = $stmt->execute() ? $stmt->get_result()->fetch_assoc() : null;
        $stmt->close();
        if (!$settings) return [];
        $zone = trim((string)($settings['timezone'] ?? ''));
        $settings['timezone'] = in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $zone : 'Asia/Karachi';
        return $settings;
    }

    public function register(int $institutionId, int $sessionId, int $userId, string $deviceName): array {
        $deviceName = trim($deviceName);
        if ($institutionId <= 0 || $sessionId <= 0 || $userId <= 0) {
            return ['success' => false, 'message' => 'An institution, active session, and administrator are required.'];
        }
        if ($deviceName === '' || mb_strlen($deviceName) > 120) {
            return ['success' => false, 'message' => 'Enter a device name of 120 characters or fewer.'];
        }

        $setupKey = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $pairingHash = hash('sha256', $setupKey);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO attendance_kiosk_devices
                 (institution_id, session_id, device_name, token_hash, pairing_token_hash, pairing_expires_at, status, created_by)
                 VALUES (?, ?, ?, NULL, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), 'active', ?)"
            );
            if (!$stmt) throw new RuntimeException('The kiosk device could not be prepared.');
            $stmt->bind_param('iissi', $institutionId, $sessionId, $deviceName, $pairingHash, $userId);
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
            return ['success' => true, 'device_id' => $deviceId, 'device_name' => $deviceName, 'setup_key' => $setupKey, 'expires_in_seconds' => 900];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Attendance kiosk registration failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The offline kiosk could not be registered.'];
        }
    }

    public function exchangeSetupKey(string $setupKey): ?array {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $setupKey)) return null;
        $pairingHash = hash('sha256', $setupKey);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "SELECT id, institution_id, session_id, device_name
                 FROM attendance_kiosk_devices
                 WHERE pairing_token_hash = ? AND token_hash IS NULL AND status = 'active'
                   AND pairing_expires_at >= NOW()
                 LIMIT 1 FOR UPDATE"
            );
            if (!$stmt) throw new RuntimeException('The kiosk pairing request could not be prepared.');
            $stmt->bind_param('s', $pairingHash);
            $stmt->execute();
            $device = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
            if (!$device) {
                $this->conn->rollback();
                return null;
            }

            $deviceToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $tokenHash = hash('sha256', $deviceToken);
            $deviceId = (int)$device['id'];
            $institutionId = (int)$device['institution_id'];
            $update = $this->conn->prepare(
                'UPDATE attendance_kiosk_devices
                 SET token_hash = ?, pairing_token_hash = NULL, pairing_expires_at = NULL, paired_at = NOW(),
                     credential_expires_at = DATE_ADD(NOW(), INTERVAL 180 DAY), credential_rotated_at = NOW(), last_seen_at = NOW()
                 WHERE id = ? AND institution_id = ? AND pairing_token_hash = ? AND token_hash IS NULL'
            );
            if (!$update) throw new RuntimeException('The kiosk credential could not be prepared.');
            $update->bind_param('siis', $tokenHash, $deviceId, $institutionId, $pairingHash);
            $updated = $update->execute() && $update->affected_rows === 1;
            $update->close();
            if (!$updated) throw new RuntimeException('The kiosk setup key was already used.');

            if (!(new AuditEventService($this->conn))->record([
                'institution_id' => (int)$device['institution_id'],
                'action_code' => 'ATTENDANCE_KIOSK_DEVICE_PAIRED',
                'module' => 'attendance',
                'target_type' => 'attendance_kiosk_device',
                'target_id' => (string)$deviceId,
                'target_label' => (string)$device['device_name'],
                'summary' => 'Paired an offline attendance kiosk using a one-time setup key.',
                'idempotency_key' => 'attendance-kiosk-device-paired:' . (int)$device['institution_id'] . ':' . $deviceId,
                'system_identity' => 'attendance_kiosk_pairing',
            ])) {
                throw new RuntimeException('The kiosk pairing audit could not be recorded.');
            }
            $this->conn->commit();
            return [
                'id' => $deviceId,
                'institution_id' => (int)$device['institution_id'],
                'session_id' => (int)($device['session_id'] ?? 0),
                'device_name' => (string)$device['device_name'],
                'device_token' => $deviceToken,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Attendance kiosk pairing failed: ' . $e->getMessage());
            return null;
        }
    }

    public function authenticate(string $rawToken): ?array {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $rawToken)) return null;
        $tokenHash = hash('sha256', $rawToken);
        $stmt = $this->conn->prepare(
            "SELECT id, institution_id, session_id, device_name
             FROM attendance_kiosk_devices
             WHERE (token_hash = ? OR (previous_token_hash = ? AND previous_token_expires_at >= NOW()))
               AND status = 'active' AND (credential_expires_at IS NULL OR credential_expires_at >= NOW())
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('ss', $tokenHash, $tokenHash);
        $stmt->execute();
        $device = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if (!$device) return null;

        $deviceId = (int)$device['id'];
        $sessionId = (int)($device['session_id'] ?? 0);
        $active = $this->conn->prepare('SELECT is_active FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$active) return null;
        $institutionId = (int)$device['institution_id'];
        $active->bind_param('ii', $sessionId, $institutionId);
        $active->execute();
        $isActive = (int)($active->get_result()->fetch_assoc()['is_active'] ?? 0) === 1;
        $active->close();
        if (!$isActive) {
            $replacement = $this->conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1');
            if (!$replacement) return null;
            $replacement->bind_param('i', $institutionId);
            $replacement->execute();
            $sessionId = (int)($replacement->get_result()->fetch_assoc()['id'] ?? 0);
            $replacement->close();
            if ($sessionId <= 0) return null;
            $this->conn->begin_transaction();
            try {
                $rebind = $this->conn->prepare('UPDATE attendance_kiosk_devices SET session_id = ? WHERE id = ? AND institution_id = ?');
                if (!$rebind) throw new RuntimeException('The kiosk session update could not be prepared.');
                $rebind->bind_param('iii', $sessionId, $deviceId, $institutionId);
                $rebound = $rebind->execute() && $rebind->affected_rows === 1;
                $rebind->close();
                if (!$rebound) throw new RuntimeException('The kiosk session could not be updated.');
                if (!(new AuditEventService($this->conn))->record([
                    'institution_id' => $institutionId,
                    'action_code' => 'ATTENDANCE_KIOSK_SESSION_REBOUND',
                    'module' => 'attendance',
                    'target_type' => 'attendance_kiosk_device',
                    'target_id' => (string)$deviceId,
                    'summary' => 'Moved an offline attendance kiosk to the active academic session.',
                    'metadata' => ['previous_session_id' => (int)$device['session_id'], 'session_id' => $sessionId],
                    'idempotency_key' => 'attendance-kiosk-session-rebind:' . $institutionId . ':' . $deviceId . ':' . $sessionId,
                    'system_identity' => 'attendance_kiosk_api',
                ])) {
                    throw new RuntimeException('The kiosk session update audit could not be recorded.');
                }
                $this->conn->commit();
            } catch (Throwable $e) {
                $this->conn->rollback();
                error_log('Attendance kiosk session rollover failed: ' . $e->getMessage());
                return null;
            }
        }
        $touch = $this->conn->prepare('UPDATE attendance_kiosk_devices SET last_seen_at = NOW() WHERE id = ? AND institution_id = ?');
        if ($touch) {
            $touch->bind_param('ii', $deviceId, $institutionId);
            $touch->execute();
            $touch->close();
        }
        return [
            'id' => $deviceId,
            'institution_id' => (int)$device['institution_id'],
            'session_id' => $sessionId,
            'device_name' => (string)$device['device_name'],
        ];
    }

    public function rotateIfDue(int $institutionId, int $deviceId, string $rawToken): ?array {
        if ($institutionId <= 0 || $deviceId <= 0) return null;
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $rawToken)) return null;
        $tokenHash = hash('sha256', $rawToken);
        $newToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $newHash = hash('sha256', $newToken);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "UPDATE attendance_kiosk_devices
                 SET previous_token_hash = token_hash, previous_token_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY),
                     token_hash = ?, credential_expires_at = DATE_ADD(NOW(), INTERVAL 180 DAY), credential_rotated_at = NOW()
                 WHERE id = ? AND institution_id = ? AND token_hash = ? AND status = 'active'
                   AND (credential_expires_at IS NULL OR credential_expires_at <= DATE_ADD(NOW(), INTERVAL 30 DAY))"
            );
            if (!$stmt) throw new RuntimeException('The kiosk credential rotation could not be prepared.');
            $stmt->bind_param('siis', $newHash, $deviceId, $institutionId, $tokenHash);
            $rotated = $stmt->execute() && $stmt->affected_rows === 1;
            $stmt->close();
            if (!$rotated) {
                $this->conn->rollback();
                return null;
            }
            if (!(new AuditEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'action_code' => 'ATTENDANCE_KIOSK_CREDENTIAL_ROTATED',
                'module' => 'attendance',
                'target_type' => 'attendance_kiosk_device',
                'target_id' => (string)$deviceId,
                'summary' => 'Automatically rotated an offline attendance kiosk credential.',
                'idempotency_key' => 'attendance-kiosk-credential-rotation:' . $institutionId . ':' . $deviceId . ':' . date('Y-m-d'),
                'system_identity' => 'attendance_kiosk_api',
            ])) {
                throw new RuntimeException('The kiosk credential rotation audit could not be recorded.');
            }
            $this->conn->commit();
            return ['device_token' => $newToken, 'expires_in_seconds' => 15552000];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Attendance kiosk credential rotation failed: ' . $e->getMessage());
            return null;
        }
    }

    public function listForInstitution(int $institutionId): array {
        $stmt = $this->conn->prepare(
            "SELECT d.id, d.session_id, d.device_name, d.status, d.last_seen_at, d.last_sync_attempt_at,
                    d.last_successful_sync_at, d.last_error_code, d.consecutive_sync_failures,
                    d.last_clock_skew_seconds, d.credential_expires_at, d.credential_rotated_at,
                    d.pairing_expires_at, d.paired_at, d.revoked_at, d.created_at,
                    COALESCE(r.rejected_count, 0) AS rejected_event_count,
                    r.last_rejected_at
             FROM attendance_kiosk_devices d
             LEFT JOIN (
                 SELECT device_id, COUNT(*) AS rejected_count, MAX(processed_at) AS last_rejected_at
                 FROM attendance_kiosk_events
                 WHERE institution_id = ? AND status = 'rejected'
                   AND processed_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 GROUP BY device_id
             ) r ON r.device_id = d.id
             WHERE d.institution_id = ?
             ORDER BY d.status = 'active' DESC, d.id DESC"
        );
        if (!$stmt) return [];
        $stmt->bind_param('ii', $institutionId, $institutionId);
        $stmt->execute();
        $devices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $devices;
    }

    public function recordSyncHealth(int $institutionId, int $deviceId, array $results, ?string $deviceNow, string $timeZone): array {
        $successful = $results !== [] && count(array_filter($results, static fn(array $result): bool => !empty($result['success']))) === count($results);
        $failure = current(array_filter($results, static fn(array $result): bool => empty($result['success']))) ?: null;
        $errorCode = null;
        if ($failure) {
            $message = strtolower((string)($failure['message'] ?? ''));
            $errorCode = !empty($failure['retryable']) ? 'temporary_failure'
                : (str_contains($message, 'timestamp') || str_contains($message, '30-day') ? 'clock_rejected' : 'scan_rejected');
        }

        $clockSkew = null;
        if ($deviceNow !== null && $deviceNow !== '') {
            try {
                $zone = new DateTimeZone($timeZone);
                $deviceTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $deviceNow, $zone);
                $errors = DateTimeImmutable::getLastErrors();
                if ($deviceTime && ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0))
                    && $deviceTime->format('Y-m-d H:i:s') === $deviceNow) {
                    $clockSkew = $deviceTime->getTimestamp() - (new DateTimeImmutable('now', $zone))->getTimestamp();
                } else {
                    $errorCode = 'invalid_device_clock';
                }
            } catch (Throwable) {
                $errorCode = 'invalid_device_clock';
            }
        }

        $stmt = $this->conn->prepare(
            'UPDATE attendance_kiosk_devices
             SET last_sync_attempt_at = NOW(),
                 last_successful_sync_at = IF(? = 1, NOW(), last_successful_sync_at),
                 consecutive_sync_failures = IF(? = 1, 0, consecutive_sync_failures + 1),
                 last_error_code = ?, last_clock_skew_seconds = ?
             WHERE id = ? AND institution_id = ?'
        );
        if ($stmt) {
            $successFlag = $successful ? 1 : 0;
            $stmt->bind_param('iisiii', $successFlag, $successFlag, $errorCode, $clockSkew, $deviceId, $institutionId);
            $stmt->execute();
            $stmt->close();
        }
        return [
            'clock_skew_seconds' => $clockSkew,
            'clock_warning' => $clockSkew !== null && abs($clockSkew) > 300,
            'last_error_code' => $errorCode,
        ];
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
