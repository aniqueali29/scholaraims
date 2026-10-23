<?php

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/AuthenticationEventService.php';
require_once __DIR__ . '/AuthSessionService.php';
require_once __DIR__ . '/AuditEventService.php';

/**
 * Tenant-scoped detection, triage and notification for high-value security events.
 * Detection is deliberately fail-soft so an unavailable alert store never changes
 * an authentication or audited business outcome.
 */
final class SecurityAlertService
{
    private const FAILURE_WINDOW_MINUTES = 10;
    private const FAILURE_ACCOUNT_THRESHOLD = 5;
    private const FAILURE_IP_THRESHOLD = 10;
    private const EXPORT_WINDOW_MINUTES = 10;
    private const EXPORT_THRESHOLD = 3;

    private ?bool $deliveryStoreAvailable = null;

    public function __construct(private mysqli $conn) {}

    public function isAvailable(): bool
    {
        $res = $this->conn->query(
            "SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'security_alerts' LIMIT 1"
        );
        return $res && $res->num_rows > 0;
    }

    public function observeAuthenticationEvent(array $event, int $evidenceId = 0): void
    {
        try {
            $institutionId = (int)($event['institution_id'] ?? 0);
            if ($institutionId <= 0 || !$this->isAvailable()) return;
            $outcome = strtolower((string)($event['outcome'] ?? 'failure'));
            $eventType = strtolower((string)($event['event_type'] ?? 'login_attempt'));
            $isLoginFailure = str_contains($eventType, 'login') || str_contains($eventType, 'two_factor');
            if (!in_array($outcome, ['failure', 'blocked'], true) || !$isLoginFailure) return;

            $ip = $this->normalizeIp((string)($event['ip_address'] ?? getUserIP()));
            $identifier = trim((string)($event['identifier'] ?? ''));
            $identifierHash = AuthenticationEventService::computeIdentifierHash($identifier);
            $identifierMasked = AuthenticationEventService::maskIdentifier($identifier);
            $accountFailures = $this->countAuthenticationFailures($institutionId, $identifierHash, null);
            $ipFailures = $this->countAuthenticationFailures($institutionId, null, $ip);
            if ($accountFailures < self::FAILURE_ACCOUNT_THRESHOLD && $ipFailures < self::FAILURE_IP_THRESHOLD) return;

            $bucket = gmdate('YmdHi', (int)(floor(time() / 600) * 600));
            $this->createOrIncrement([
                'institution_id' => $institutionId,
                'alert_type' => 'repeated_login_failure',
                'severity' => $ipFailures >= 20 ? 'critical' : 'warning',
                'subject_user_id' => (int)($event['user_id'] ?? 0) ?: null,
                'subject_student_id' => (int)($event['student_id'] ?? 0) ?: null,
                'identifier_masked' => $identifierMasked,
                'ip_address' => $ip,
                'device_label' => AuthSessionService::describeDevice((string)($event['user_agent'] ?? 'Unknown')),
                'location' => GeoIpService::lookup($ip) ?? [],
                'dedupe_material' => "login-failure|{$identifierHash}|{$ip}|{$bucket}",
                'occurrence_count' => max($accountFailures, $ipFailures),
                'evidence_type' => 'authentication_event',
                'evidence_id' => $evidenceId,
                'metadata' => [
                    'account_failures_10m' => $accountFailures,
                    'ip_failures_10m' => $ipFailures,
                    'reason_code' => (string)($event['reason_code'] ?? 'unspecified'),
                ],
            ]);
        } catch (Throwable $e) {
            error_log('[SECURITY_ALERT_AUTH_OBSERVER_FAILED] ' . $e->getMessage());
        }
    }

    public function observeNewSession(array $data): void
    {
        try {
            $institutionId = (int)($data['institution_id'] ?? 0);
            $userId = (int)($data['user_id'] ?? 0);
            if ($institutionId <= 0 || $userId <= 0 || !$this->isAvailable()) return;
            $ip = $this->normalizeIp((string)($data['ip_address'] ?? getUserIP()));
            $identifier = (string)($data['identifier'] ?? '');
            $deviceLabel = (string)($data['device_label'] ?? 'Unknown device');
            $nowBucket = gmdate('Ym');

            if (!empty($data['is_new_device'])) {
                $this->createOrIncrement([
                    'institution_id' => $institutionId,
                    'alert_type' => 'new_device',
                    'severity' => 'notice',
                    'subject_user_id' => $userId,
                    'subject_student_id' => (int)($data['student_id'] ?? 0) ?: null,
                    'identifier_masked' => AuthenticationEventService::maskIdentifier($identifier),
                    'ip_address' => $ip,
                    'device_label' => $deviceLabel,
                    'dedupe_material' => 'new-device|' . $userId . '|' . (string)($data['device_hash'] ?? $deviceLabel) . '|' . $nowBucket,
                    'evidence_type' => 'active_login_session',
                    'evidence_id' => (int)($data['session_id'] ?? 0),
                    'location' => is_array($data['location'] ?? null) ? $data['location'] : [],
                    'metadata' => ['message' => 'A successful login used a device not previously seen for this account.'],
                ]);
            }

            if (!empty($data['is_new_network'])) {
                $this->createOrIncrement([
                    'institution_id' => $institutionId,
                    'alert_type' => 'new_network',
                    'severity' => 'warning',
                    'subject_user_id' => $userId,
                    'subject_student_id' => (int)($data['student_id'] ?? 0) ?: null,
                    'identifier_masked' => AuthenticationEventService::maskIdentifier($identifier),
                    'ip_address' => $ip,
                    'device_label' => $deviceLabel,
                    'dedupe_material' => 'new-network|' . $userId . '|' . $ip . '|' . $nowBucket,
                    'evidence_type' => 'active_login_session',
                    'evidence_id' => (int)($data['session_id'] ?? 0),
                    'location' => is_array($data['location'] ?? null) ? $data['location'] : [],
                    'metadata' => ['location_note' => 'Location is approximate and is shown only when a trusted GeoIP source is configured.'],
                ]);
            }
        } catch (Throwable $e) {
            error_log('[SECURITY_ALERT_SESSION_OBSERVER_FAILED] ' . $e->getMessage());
        }
    }

    public function observeAuditEvent(array $event, int $evidenceId = 0): void
    {
        try {
            $institutionId = (int)($event['institution_id'] ?? 0);
            if ($institutionId <= 0 || !$this->isAvailable()) return;
            $action = strtoupper(trim((string)($event['action_code'] ?? '')));
            $alertType = null;
            $severity = 'warning';
            $metadata = is_array($event['metadata'] ?? null) ? $event['metadata'] : [];

            if (str_contains($action, 'EXPORT')) {
                $count = $this->countRecentExports($institutionId, (int)($event['actor_user_id'] ?? 0));
                $rowCount = (int)($metadata['row_count'] ?? $metadata['record_count'] ?? 0);
                if ($count >= self::EXPORT_THRESHOLD || $rowCount >= 1000) {
                    $alertType = 'mass_export';
                    $severity = $rowCount >= 5000 ? 'critical' : 'warning';
                    $metadata['exports_10m'] = $count;
                    $metadata['row_count'] = $rowCount;
                }
            } elseif (str_contains($action, 'PERM') || str_contains($action, 'ROLE')) {
                $alertType = 'permission_change';
                $severity = 'warning';
            }
            if ($alertType === null) return;

            $actorId = (int)($event['actor_user_id'] ?? 0);
            $ip = $this->normalizeIp((string)($event['ip_address'] ?? getUserIP()));
            $bucket = gmdate('YmdHi', (int)(floor(time() / 600) * 600));
            $this->createOrIncrement([
                'institution_id' => $institutionId,
                'alert_type' => $alertType,
                'severity' => $severity,
                'subject_user_id' => $actorId ?: null,
                'identifier_masked' => (string)($event['actor_email'] ?? 'authenticated user'),
                'ip_address' => $ip,
                'device_label' => AuthSessionService::describeDevice((string)($event['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'))),
                'location' => GeoIpService::lookup($ip) ?? [],
                'dedupe_material' => "{$alertType}|{$actorId}|{$action}|{$bucket}",
                'evidence_type' => 'audit_event',
                'evidence_id' => $evidenceId,
                'metadata' => array_merge($metadata, ['action_code' => $action]),
            ]);
        } catch (Throwable $e) {
            error_log('[SECURITY_ALERT_AUDIT_OBSERVER_FAILED] ' . $e->getMessage());
        }
    }

    public function listAlerts(int $institutionId, array $filters = [], int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $status = in_array(($filters['status'] ?? ''), ['open', 'acknowledged', 'resolved'], true) ? (string)$filters['status'] : '';
        $type = preg_match('/^[a-z_]{1,50}$/', (string)($filters['type'] ?? '')) ? (string)$filters['type'] : '';
        $sql = "SELECT sa.*, u.name AS subject_name, u.email AS subject_email
                FROM security_alerts sa
                LEFT JOIN users u ON u.id = sa.subject_user_id AND u.institution_id = sa.institution_id
                WHERE sa.institution_id = ?";
        $types = 'i';
        $params = [$institutionId];
        if ($status !== '') { $sql .= ' AND sa.status = ?'; $types .= 's'; $params[] = $status; }
        if ($type !== '') { $sql .= ' AND sa.alert_type = ?'; $types .= 's'; $params[] = $type; }
        $sql .= " ORDER BY FIELD(sa.severity,'critical','warning','notice'), sa.last_detected_at DESC, sa.id DESC LIMIT {$limit}";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            $row = GeoIpService::withDisplayLocation($row);
            $row['metadata'] = json_decode((string)($row['metadata_json'] ?? ''), true) ?: [];
            unset($row['metadata_json']);
        }
        return $rows;
    }

    public function countOpenAlerts(int $institutionId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) AS open_total,
                    COALESCE(SUM(severity = 'critical'), 0) AS critical_total
             FROM security_alerts WHERE institution_id = ? AND status <> 'resolved'"
        );
        if (!$stmt) return ['open' => 0, 'critical' => 0];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return ['open' => (int)($row['open_total'] ?? 0), 'critical' => (int)($row['critical_total'] ?? 0)];
    }

    public function transition(int $institutionId, int $alertId, int $actorUserId, string $status): bool
    {
        if (!in_array($status, ['acknowledged', 'resolved'], true)) return false;
        $fieldAt = $status === 'acknowledged' ? 'acknowledged_at' : 'resolved_at';
        $fieldBy = $status === 'acknowledged' ? 'acknowledged_by_user_id' : 'resolved_by_user_id';
        $sql = "UPDATE security_alerts SET status = ?, {$fieldAt} = UTC_TIMESTAMP(), {$fieldBy} = ?
                WHERE id = ? AND institution_id = ? AND status <> 'resolved'";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param('siii', $status, $actorUserId, $alertId, $institutionId);
        $ok = $stmt->execute() && $stmt->affected_rows > 0;
        $stmt->close();
        return $ok;
    }

    public function dispatchPending(int $limit = 20, ?int $institutionId = null): array
    {
        $limit = max(1, min(100, $limit));
        $result = ['processed' => 0, 'accepted' => 0, 'failed' => 0, 'skipped' => 0];
        if (!$this->isAvailable()) return $result;
        if ($institutionId !== null && $institutionId > 0) {
            $stmt = $this->conn->prepare(
                "SELECT * FROM security_alerts WHERE institution_id = ? AND email_state = 'pending'
                 ORDER BY FIELD(severity,'critical','warning','notice'), id ASC LIMIT {$limit}"
            );
            if (!$stmt) return $result;
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $query = $stmt->get_result();
        } else {
            $stmt = null;
            $query = $this->conn->query(
                "SELECT * FROM security_alerts WHERE email_state = 'pending'
                 ORDER BY FIELD(severity,'critical','warning','notice'), id ASC LIMIT {$limit}"
            );
        }
        if (!$query) {
            if ($stmt) $stmt->close();
            return $result;
        }
        while ($alert = $query->fetch_assoc()) {
            $result['processed']++;
            if (!MailConfig::isSecurityAlertEmailEnabled((string)$alert['alert_type'])) {
                $this->setEmailState((int)$alert['id'], 'disabled', null);
                $result['skipped']++;
                continue;
            }
            $locationParts = array_values(array_filter([
                trim((string)($alert['location_city'] ?? '')),
                trim((string)($alert['location_region'] ?? '')),
                trim((string)($alert['location_country'] ?? '')),
            ]));
            $locationLabel = $locationParts
                ? implode(', ', $locationParts) . ' (approximate)'
                : 'Location unavailable';
            $recipients = $this->recipientsForAlert($alert);
            if (!$recipients) {
                $this->setEmailState((int)$alert['id'], 'no_recipient', null);
                $result['failed']++;
                continue;
            }
            $accepted = true;
            $messageId = null;
            $states = [];
            $isAccountAlert = in_array((string)$alert['alert_type'], ['new_device', 'new_network'], true);
            foreach ($recipients as $recipient) {
                $email = (string)$recipient['email'];
                $delivery = EmailService::sendTemplateResult((int)$alert['institution_id'], $email, 'security_alert', [
                    'alert_type' => self::label((string)$alert['alert_type']),
                    'severity' => ucfirst((string)$alert['severity']),
                    'account' => (string)$alert['identifier_masked'],
                    'ip_address' => (string)$alert['ip_address'],
                    'device' => (string)($alert['device_label'] ?: 'Unknown device'),
                    'location' => $locationLabel,
                    'detected_at' => (string)$alert['last_detected_at'] . ' UTC',
                    'occurrences' => (string)$alert['occurrence_count'],
                    'button_url' => EmailService::getAppBaseUrl($isAccountAlert ? 'dashboard' : 'student_management/security_center.php'),
                ], 'AUTH_SEC', 'high', [
                    'idempotency_key' => 'security-alert:' . (int)$alert['id'] . ':' . hash('sha256', strtolower($email)),
                    'recipient_owner_type' => 'user',
                    'recipient_owner_id' => (int)$recipient['user_id'],
                ]);
                $deliveryMessageId = (string)($delivery['message_id'] ?? '');
                if ($messageId === null && $deliveryMessageId !== '') $messageId = $deliveryMessageId;
                $deliveryState = (string)($delivery['status'] ?? 'failed');
                $states[] = $deliveryState;
                $this->recordDelivery(
                    (int)$alert['institution_id'],
                    (int)$alert['id'],
                    $email,
                    $deliveryState,
                    $deliveryMessageId !== '' ? $deliveryMessageId : null
                );
                if (empty($delivery['accepted'])) $accepted = false;
            }
            $uniqueStates = array_values(array_unique($states));
            $emailState = count($uniqueStates) === 1 ? $uniqueStates[0] : 'partial';
            $this->setEmailState((int)$alert['id'], $emailState ?: 'failed', $messageId ?: null);
            $result[$accepted ? 'accepted' : 'failed']++;
        }
        if ($stmt) $stmt->close();
        return $result;
    }

    public function reconcileEmailStates(int $limit = 200): int
    {
        $limit = max(1, min(500, $limit));
        if (!$this->isAvailable()) return 0;
        if ($this->deliveryStoreAvailable()) {
            return $this->reconcileRecipientDeliveries($limit);
        }
        $stmt = $this->conn->prepare(
            "SELECT sa.id, COALESCE(q.status, l.status) AS delivery_status
             FROM security_alerts sa
             LEFT JOIN email_queue q ON q.institution_id = sa.institution_id AND q.message_id = sa.email_message_id
             LEFT JOIN email_logs l ON l.institution_id = sa.institution_id AND l.message_id = sa.email_message_id
             WHERE sa.email_message_id IS NOT NULL
               AND sa.email_state IN ('pending','queued','processing','provider_accepted','sent','uncertain')
               AND COALESCE(q.status, l.status) IS NOT NULL
             ORDER BY sa.id ASC LIMIT ?"
        );
        if (!$stmt) return 0;
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $updated = 0;
        $update = $this->conn->prepare('UPDATE security_alerts SET email_state = ? WHERE id = ? AND email_state <> ?');
        if (!$update) return 0;
        foreach ($rows as $row) {
            $state = (string)$row['delivery_status'];
            $id = (int)$row['id'];
            $update->bind_param('sis', $state, $id, $state);
            $update->execute();
            $updated += max(0, $update->affected_rows);
        }
        $update->close();
        return $updated;
    }

    public static function label(string $type): string
    {
        return ucwords(str_replace('_', ' ', $type));
    }

    private function createOrIncrement(array $data): void
    {
        $institutionId = (int)$data['institution_id'];
        $dedupe = hash_hmac('sha256', (string)$data['dedupe_material'], AuditEventService::getIntegrityKey());
        $metadata = json_encode($data['metadata'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $occurrences = max(1, (int)($data['occurrence_count'] ?? 1));
        $subjectUserId = $data['subject_user_id'] ?? null;
        $subjectStudentId = $data['subject_student_id'] ?? null;
        $evidenceId = (int)($data['evidence_id'] ?? 0) ?: null;
        $location = is_array($data['location'] ?? null) ? $data['location'] : [];
        $countryCode = $location['country_code'] ?? null;
        $country = $location['country'] ?? null;
        $region = $location['region'] ?? null;
        $city = $location['city'] ?? null;
        $latitude = $location['latitude'] ?? null;
        $longitude = $location['longitude'] ?? null;
        $stmt = $this->conn->prepare(
            "INSERT INTO security_alerts
             (institution_id, alert_type, severity, subject_user_id, subject_student_id, identifier_masked,
              ip_address, device_label, location_country_code, location_country, location_region, location_city,
              location_latitude, location_longitude, occurrence_count, first_detected_at, last_detected_at, dedupe_key,
              evidence_type, evidence_id, metadata_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE occurrence_count = GREATEST(occurrence_count + 1, VALUES(occurrence_count)),
              last_detected_at = UTC_TIMESTAMP(), severity = VALUES(severity), metadata_json = VALUES(metadata_json)"
        );
        if (!$stmt) return;
        $stmt->bind_param(
            'issiisssssssddissis',
            $institutionId,
            $data['alert_type'],
            $data['severity'],
            $subjectUserId,
            $subjectStudentId,
            $data['identifier_masked'],
            $data['ip_address'],
            $data['device_label'],
            $countryCode,
            $country,
            $region,
            $city,
            $latitude,
            $longitude,
            $occurrences,
            $dedupe,
            $data['evidence_type'],
            $evidenceId,
            $metadata
        );
        $stmt->execute();
        $stmt->close();
    }

    private function countAuthenticationFailures(int $institutionId, ?string $identifierHash, ?string $ip): int
    {
        $sql = "SELECT COUNT(*) AS total FROM authentication_events
                WHERE institution_id = ? AND outcome IN ('failure','blocked')
                  AND (event_type LIKE 'login%' OR event_type LIKE 'two_factor%')
                  AND created_at >= UTC_TIMESTAMP() - INTERVAL " . self::FAILURE_WINDOW_MINUTES . ' MINUTE';
        $types = 'i';
        $params = [$institutionId];
        if ($identifierHash !== null) { $sql .= ' AND identifier_hash = ?'; $types .= 's'; $params[] = $identifierHash; }
        if ($ip !== null) { $sql .= ' AND ip_address = ?'; $types .= 's'; $params[] = $ip; }
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return 0;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function countRecentExports(int $institutionId, int $actorId): int
    {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) AS total FROM audit_events
             WHERE institution_id = ? AND actor_user_id <=> NULLIF(?, 0)
               AND action_code LIKE '%EXPORT%' AND created_at >= UTC_TIMESTAMP() - INTERVAL " . self::EXPORT_WINDOW_MINUTES . ' MINUTE'
        );
        if (!$stmt) return 0;
        $stmt->bind_param('ii', $institutionId, $actorId);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function recipientsForAlert(array $alert): array
    {
        $institutionId = (int)($alert['institution_id'] ?? 0);
        $subjectUserId = (int)($alert['subject_user_id'] ?? 0);
        if (in_array((string)($alert['alert_type'] ?? ''), ['new_device', 'new_network'], true) && $subjectUserId > 0) {
            $stmt = $this->conn->prepare(
                "SELECT id, email FROM users
                 WHERE id = ? AND institution_id = ? AND blocked = 0 AND is_verified = 1
                   AND email IS NOT NULL AND email <> '' LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param('ii', $subjectUserId, $institutionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row && filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                    return [['user_id' => (int)$row['id'], 'email' => strtolower((string)$row['email'])]];
                }
            }
        }
        return $this->superAdminRecipients($institutionId);
    }

    private function superAdminRecipients(int $institutionId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT MIN(id) AS user_id, email FROM users
             WHERE institution_id = ? AND role = 'super_admin' AND blocked = 0 AND is_verified = 1
               AND email IS NOT NULL AND email <> ''
             GROUP BY email ORDER BY MIN(id) ASC"
        );
        if (!$stmt) return [];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $recipients = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            if (filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $recipients[] = ['user_id' => (int)$row['user_id'], 'email' => strtolower((string)$row['email'])];
            }
        }
        $stmt->close();
        return $recipients;
    }

    private function recordDelivery(
        int $institutionId,
        int $alertId,
        string $recipient,
        string $state,
        ?string $messageId
    ): void {
        if (!$this->deliveryStoreAvailable()) return;
        $recipientHash = hash_hmac('sha256', strtolower(trim($recipient)), AuditEventService::getIntegrityKey());
        $stmt = $this->conn->prepare(
            'INSERT INTO security_alert_deliveries
             (institution_id, security_alert_id, recipient_hash, email_message_id, delivery_state, queued_at)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE email_message_id = VALUES(email_message_id),
               delivery_state = VALUES(delivery_state), queued_at = VALUES(queued_at)'
        );
        if (!$stmt) return;
        $stmt->bind_param('iisss', $institutionId, $alertId, $recipientHash, $messageId, $state);
        $stmt->execute();
        $stmt->close();
    }

    private function reconcileRecipientDeliveries(int $limit): int
    {
        $stmt = $this->conn->prepare(
            "SELECT sad.id, sad.security_alert_id, COALESCE(q.status, l.status) AS delivery_status
             FROM security_alert_deliveries sad
             LEFT JOIN email_queue q ON q.institution_id = sad.institution_id AND q.message_id = sad.email_message_id
             LEFT JOIN email_logs l ON l.institution_id = sad.institution_id AND l.message_id = sad.email_message_id
             WHERE sad.email_message_id IS NOT NULL
               AND sad.delivery_state IN ('pending','queued','processing','provider_accepted','sent','uncertain')
               AND COALESCE(q.status, l.status) IS NOT NULL
             ORDER BY sad.id ASC LIMIT ?"
        );
        if (!$stmt) return 0;
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $updated = 0;
        $alertIds = [];
        $update = $this->conn->prepare(
            'UPDATE security_alert_deliveries SET delivery_state = ? WHERE id = ? AND delivery_state <> ?'
        );
        if (!$update) return 0;
        foreach ($rows as $row) {
            $state = (string)$row['delivery_status'];
            $deliveryId = (int)$row['id'];
            $update->bind_param('sis', $state, $deliveryId, $state);
            $update->execute();
            $updated += max(0, $update->affected_rows);
            $alertIds[(int)$row['security_alert_id']] = true;
        }
        $update->close();
        foreach (array_keys($alertIds) as $alertId) $this->refreshParentEmailState((int)$alertId);
        return $updated;
    }

    private function refreshParentEmailState(int $alertId): void
    {
        $stmt = $this->conn->prepare(
            'SELECT delivery_state, email_message_id FROM security_alert_deliveries
             WHERE security_alert_id = ? ORDER BY id ASC'
        );
        if (!$stmt) return;
        $stmt->bind_param('i', $alertId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$rows) return;

        $states = [];
        $messageId = null;
        foreach ($rows as $row) {
            $states[(string)$row['delivery_state']] = true;
            if ($messageId === null && !empty($row['email_message_id'])) $messageId = (string)$row['email_message_id'];
        }
        $state = count($states) === 1 ? (string)array_key_first($states) : 'partial';
        $this->setEmailState($alertId, $state, $messageId);
    }

    private function deliveryStoreAvailable(): bool
    {
        if ($this->deliveryStoreAvailable !== null) return $this->deliveryStoreAvailable;
        $result = $this->conn->query(
            "SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'security_alert_deliveries' LIMIT 1"
        );
        $this->deliveryStoreAvailable = $result && $result->num_rows > 0;
        return $this->deliveryStoreAvailable;
    }

    private function setEmailState(int $alertId, string $state, ?string $messageId): void
    {
        $stmt = $this->conn->prepare(
            'UPDATE security_alerts SET email_state = ?, email_message_id = ?, email_queued_at = UTC_TIMESTAMP() WHERE id = ?'
        );
        if (!$stmt) return;
        $stmt->bind_param('ssi', $state, $messageId, $alertId);
        $stmt->execute();
        $stmt->close();
    }

    private function normalizeIp(string $ip): string
    {
        $ip = trim($ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
