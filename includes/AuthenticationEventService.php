<?php

require_once __DIR__ . '/security.php';

/**
 * Canonical append-only authentication and session security event writer.
 */
class AuthenticationEventService {
    private const OUTCOMES = ['success', 'failure', 'blocked', 'expired', 'revoked'];
    private const CATEGORIES = ['user_admin', 'student', 'unknown'];
    private const SCOPES = ['tenant', 'platform_unresolved'];

    public function __construct(private mysqli $conn) {}

    public function isAvailable(): bool {
        $result = $this->conn->query(
            "SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'authentication_events' LIMIT 1"
        );
        return $result && $result->num_rows > 0;
    }

    public function record(array $event): bool {
        if (!$this->isAvailable()) {
            error_log('[AUTH_EVENT_SCHEMA_MISSING] authentication_events table missing. Run migrations.');
            return false;
        }

        $institutionId = isset($event['institution_id']) && (int)$event['institution_id'] > 0
            ? (int)$event['institution_id']
            : null;
        $scope = $institutionId ? 'tenant' : (string)($event['scope'] ?? 'platform_unresolved');
        if (!in_array($scope, self::SCOPES, true)) $scope = 'platform_unresolved';

        $category = (string)($event['actor_category'] ?? 'unknown');
        if (!in_array($category, self::CATEGORIES, true)) $category = 'unknown';

        $outcome = (string)($event['outcome'] ?? 'failure');
        if (!in_array($outcome, self::OUTCOMES, true)) $outcome = 'failure';

        $identifier = trim((string)($event['identifier'] ?? ''));
        $identifierNormalized = self::normalizeIdentifier($identifier);
        $identifierMasked = self::maskIdentifier($identifierNormalized);
        $identifierHash = self::hashValue('identifier', $identifierNormalized);
        $sessionHash = null;
        if (!empty($event['session_id'])) {
            $sessionHash = self::hashValue('session', (string)$event['session_id']);
        }

        $userId = isset($event['user_id']) && (int)$event['user_id'] > 0 ? (int)$event['user_id'] : null;
        $studentId = isset($event['student_id']) && (int)$event['student_id'] > 0 ? (int)$event['student_id'] : null;
        $identifierSnapshot = ($userId || $studentId) ? self::bounded($identifierNormalized, 255) : null;
        $role = self::bounded($event['role_snapshot'] ?? null, 50);
        $eventType = self::bounded($event['event_type'] ?? 'login_attempt', 50) ?? 'login_attempt';
        $stage = self::bounded($event['authentication_stage'] ?? 'password', 30) ?? 'password';
        $reason = self::bounded($event['reason_code'] ?? 'unspecified', 64) ?? 'unspecified';
        $ip = self::normalizeIp((string)($event['ip_address'] ?? getUserIP()));
        $userAgent = self::bounded($event['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 512) ?? 'Unknown';
        $requestId = self::bounded($event['request_id'] ?? self::requestId(), 64) ?? self::requestId();
        $expiresAt = self::bounded($event['expires_at'] ?? null, 19);
        $sourceTable = self::bounded($event['source_table'] ?? null, 40);
        $sourceId = isset($event['source_id']) && (int)$event['source_id'] > 0 ? (int)$event['source_id'] : null;

        $hasIntegrity = $this->hasIntegrityColumn();
        $hasSubjectRef = $this->hasSubjectRefColumn();
        if (!$hasIntegrity || !$hasSubjectRef || !$this->hasColumn('integrity_version') || !$this->hasColumn('provenance_status')) {
            error_log('[AUTH_EVENT_SCHEMA_INCOMPLETE] Required integrity columns are missing. Run migrations.');
            return false;
        }

        $subjectRef = null;
        if ($institutionId) {
            require_once __DIR__ . '/AuditEventService.php';
            if ($studentId) {
                $subjectRef = AuditEventService::computeSubjectRef($institutionId, 'student', $studentId);
            } elseif ($userId) {
                $subjectRef = AuditEventService::computeSubjectRef($institutionId, 'user', $userId);
            }
        }

        $createdAt = gmdate('Y-m-d H:i:s');
        $hashFields = [
            'institution_id' => $institutionId,
            'scope' => $scope,
            'actor_category' => $category,
            'user_id' => $userId,
            'student_id' => $studentId,
            'subject_ref' => $subjectRef,
            'role_snapshot' => $role,
            'identifier_masked' => $identifierMasked,
            'identifier_snapshot' => $identifierSnapshot,
            'identifier_hash' => $identifierHash,
            'event_type' => $eventType,
            'authentication_stage' => $stage,
            'outcome' => $outcome,
            'reason_code' => $reason,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'session_hash' => $sessionHash,
            'request_id' => $requestId,
            'expires_at' => $expiresAt,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'created_at' => $createdAt,
        ];
        $integrityHash = self::computeIntegrityHash($hashFields, null, 'v4');
        $integrityVersion = 'v4';
        $provenanceStatus = 'live_canonical';

        $cols = [
            'institution_id', 'scope', 'actor_category', 'user_id', 'student_id',
            'role_snapshot', 'identifier_masked', 'identifier_snapshot', 'identifier_hash',
            'event_type', 'authentication_stage', 'outcome', 'reason_code', 'ip_address',
            'user_agent', 'session_hash', 'request_id', 'expires_at', 'source_table', 'source_id',
            'created_at'
        ];
        $types = 'issiissssssssssssssis';
        $params = [
            $institutionId, $scope, $category, $userId, $studentId,
            $role, $identifierMasked, $identifierSnapshot, $identifierHash,
            $eventType, $stage, $outcome, $reason, $ip,
            $userAgent, $sessionHash, $requestId, $expiresAt, $sourceTable, $sourceId,
            $createdAt
        ];

        $cols[] = 'subject_ref';
        $types .= 's';
        $params[] = $subjectRef;

        $cols[] = 'integrity_hash';
        $cols[] = 'integrity_version';
        $cols[] = 'provenance_status';
        $types .= 'sss';
        $params[] = $integrityHash;
        $params[] = $integrityVersion;
        $params[] = $provenanceStatus;

        $colList = implode(', ', $cols);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $stmt = $this->conn->prepare("INSERT INTO authentication_events ({$colList}) VALUES ({$placeholders})");
        if (!$stmt) {
            error_log('[AUTH_EVENT_PREPARE_FAILED] ' . $this->conn->error);
            return false;
        }

        $stmt->bind_param($types, ...$params);
        $ok = $stmt->execute();
        $insertedId = $ok ? (int)$stmt->insert_id : 0;
        $errorCode = $stmt->errno;
        $errorMsg = $stmt->error;
        if (!$ok && $sourceTable !== null && $sourceId !== null && $errorCode === 1062) {
            $cStmt = $this->conn->prepare("SELECT institution_id, event_type, outcome, reason_code, identifier_hash FROM authentication_events WHERE institution_id <=> ? AND source_table = ? AND source_id = ? LIMIT 1");
            if ($cStmt) {
                $cStmt->bind_param('isi', $institutionId, $sourceTable, $sourceId);
                $cStmt->execute();
                $existing = $cStmt->get_result()->fetch_assoc();
                $cStmt->close();
                if ($existing &&
                    (int)($existing['institution_id'] ?? 0) === (int)($institutionId ?? 0) &&
                    (string)$existing['event_type'] === $eventType &&
                    (string)$existing['outcome'] === $outcome &&
                    (string)$existing['reason_code'] === $reason &&
                    (string)$existing['identifier_hash'] === $identifierHash
                ) {
                    $ok = true;
                }
            }
        }
        $stmt->close();
        if (!$ok) {
            error_log('[AUTH_EVENT_WRITE_FAILED] ' . $errorMsg);
        } elseif ($insertedId > 0) {
            try {
                require_once __DIR__ . '/SecurityAlertService.php';
                (new SecurityAlertService($this->conn))->observeAuthenticationEvent([
                    'institution_id' => $institutionId,
                    'user_id' => $userId,
                    'student_id' => $studentId,
                    'identifier' => $identifierNormalized,
                    'event_type' => $eventType,
                    'outcome' => $outcome,
                    'reason_code' => $reason,
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                ], $insertedId);
            } catch (Throwable $e) {
                error_log('[AUTH_EVENT_ALERT_HOOK_FAILED] ' . $e->getMessage());
            }
        }
        return $ok;
    }

    public function hasIntegrityColumn(): bool {
        static $hasCol = null;
        if ($hasCol !== null) return $hasCol;
        $res = $this->conn->query("SHOW COLUMNS FROM authentication_events LIKE 'integrity_hash'");
        $hasCol = $res && $res->num_rows > 0;
        return $hasCol;
    }

    public function hasSubjectRefColumn(): bool {
        static $hasCol = null;
        if ($hasCol !== null) return $hasCol;
        $res = $this->conn->query("SHOW COLUMNS FROM authentication_events LIKE 'subject_ref'");
        $hasCol = $res && $res->num_rows > 0;
        return $hasCol;
    }

    private function hasColumn(string $column): bool {
        if (!preg_match('/^[a-z_]+$/', $column)) return false;
        $res = $this->conn->query("SHOW COLUMNS FROM authentication_events LIKE '{$column}'");
        return $res && $res->num_rows > 0;
    }

    public static function buildIntegrityPayloadV2(array $fields): string {
        $canonical = [
            'algo' => 'sha256',
            'version' => 'v2',
            'institution_id' => isset($fields['institution_id']) && $fields['institution_id'] !== null ? (int)$fields['institution_id'] : null,
            'scope' => (string)($fields['scope'] ?? 'platform_unresolved'),
            'actor_category' => (string)($fields['actor_category'] ?? 'unknown'),
            'user_id' => isset($fields['user_id']) && $fields['user_id'] !== null ? (int)$fields['user_id'] : null,
            'student_id' => isset($fields['student_id']) && $fields['student_id'] !== null ? (int)$fields['student_id'] : null,
            'role_snapshot' => isset($fields['role_snapshot']) && $fields['role_snapshot'] !== null ? (string)$fields['role_snapshot'] : null,
            'identifier_masked' => (string)($fields['identifier_masked'] ?? ''),
            'identifier_snapshot' => isset($fields['identifier_snapshot']) && $fields['identifier_snapshot'] !== null ? (string)$fields['identifier_snapshot'] : null,
            'identifier_hash' => (string)($fields['identifier_hash'] ?? ''),
            'event_type' => (string)($fields['event_type'] ?? ''),
            'authentication_stage' => (string)($fields['authentication_stage'] ?? ''),
            'outcome' => (string)($fields['outcome'] ?? ''),
            'reason_code' => (string)($fields['reason_code'] ?? ''),
            'ip_address' => (string)($fields['ip_address'] ?? ''),
            'user_agent' => (string)($fields['user_agent'] ?? ''),
            'session_hash' => isset($fields['session_hash']) && $fields['session_hash'] !== null ? (string)$fields['session_hash'] : null,
            'request_id' => (string)($fields['request_id'] ?? ''),
            'expires_at' => isset($fields['expires_at']) && $fields['expires_at'] !== null ? (string)$fields['expires_at'] : null,
            'source_table' => isset($fields['source_table']) && $fields['source_table'] !== null ? (string)$fields['source_table'] : null,
            'source_id' => isset($fields['source_id']) && $fields['source_id'] !== null ? (int)$fields['source_id'] : null,
            'created_at' => (string)($fields['created_at'] ?? ''),
        ];
        return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function buildIntegrityPayloadV3(array $fields): string {
        $canonical = json_decode(self::buildIntegrityPayloadV2($fields), true, 512, JSON_THROW_ON_ERROR);
        $canonical['version'] = 'v3';
        $canonical['subject_ref'] = isset($fields['subject_ref']) && $fields['subject_ref'] !== ''
            ? (string)$fields['subject_ref']
            : null;
        ksort($canonical);
        return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function buildIntegrityPayloadV4(array $fields): string {
        $canonical = json_decode(self::buildIntegrityPayloadV3($fields), true, 512, JSON_THROW_ON_ERROR);
        $canonical['version'] = 'v4';
        unset($canonical['user_id'], $canonical['student_id']);
        ksort($canonical);
        return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function buildTransitionalV2Payload(array $fields): string {
        $base = json_decode(self::buildIntegrityPayloadV2($fields), true, 512, JSON_THROW_ON_ERROR);
        $canonical = [];
        foreach ($base as $key => $value) {
            $canonical[$key] = $value;
            if ($key === 'student_id') {
                $canonical['subject_ref'] = isset($fields['subject_ref']) && $fields['subject_ref'] !== ''
                    ? (string)$fields['subject_ref']
                    : null;
            }
        }
        return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function computeIntegrityHash(array $fields, ?string $key = null, string $version = 'v2'): string {
        if (!in_array($version, ['v2', 'v3', 'v4'], true)) {
            throw new InvalidArgumentException("Unsupported authentication integrity payload version: {$version}");
        }
        $payload = $version === 'v4'
            ? self::buildIntegrityPayloadV4($fields)
            : ($version === 'v3' ? self::buildIntegrityPayloadV3($fields) : self::buildIntegrityPayloadV2($fields));
        if ($key === null) {
            require_once __DIR__ . '/AuditEventService.php';
            $key = AuditEventService::getIntegrityKey();
        }
        return hash_hmac('sha256', $payload, $key);
    }

    public static function verifyRowIntegrity(array $row, ?string $key = null): string {
        $hash = isset($row['integrity_hash']) ? trim((string)$row['integrity_hash']) : '';
        if ($hash === '') return 'missing_hash';
        if (!preg_match('/^[0-9a-fA-F]{64}$/', $hash)) return 'malformed_hash';
        $version = strtolower(trim((string)($row['integrity_version'] ?? 'v2')));
        if (!in_array($version, ['v2', 'v3', 'v4'], true)) return 'unsupported_version';

        require_once __DIR__ . '/AuditEventService.php';
        $activeKey = $key ?? AuditEventService::getIntegrityKey();
        $expected = self::computeIntegrityHash($row, $activeKey, $version);
        if (hash_equals($expected, $hash) && ($version !== 'v4' || self::hasValidV4SubjectBinding($row, $activeKey))) return 'verified';

        if ($version === 'v2') {
            $transitional = hash_hmac('sha256', self::buildTransitionalV2Payload($row), $activeKey);
            if (hash_equals($transitional, $hash)) return 'verified';
        }

        $prevKey = AuditEventService::getPreviousIntegrityKey();
        if ($prevKey !== null) {
            $expectedPrev = self::computeIntegrityHash($row, $prevKey, $version);
            if (hash_equals($expectedPrev, $hash) && ($version !== 'v4' || self::hasValidV4SubjectBinding($row, $prevKey))) return 'verified';
            if ($version === 'v2') {
                $transitionalPrev = hash_hmac('sha256', self::buildTransitionalV2Payload($row), $prevKey);
                if (hash_equals($transitionalPrev, $hash)) return 'verified';
            }
        }
        return 'mismatched';
    }

    private static function hasValidV4SubjectBinding(array $row, string $key): bool {
        $userId = (int)($row['user_id'] ?? 0);
        $studentId = (int)($row['student_id'] ?? 0);
        if ($userId > 0 && $studentId > 0) return false;
        if ($userId <= 0 && $studentId <= 0) return true;

        $institutionId = (int)($row['institution_id'] ?? 0);
        $subjectRef = trim((string)($row['subject_ref'] ?? ''));
        if ($institutionId <= 0 || $subjectRef === '') return false;
        $type = $studentId > 0 ? 'student' : 'user';
        $id = $studentId > 0 ? $studentId : $userId;
        $expected = hash_hmac('sha256', "{$type}:{$id}", $key . ":{$institutionId}");
        return hash_equals($expected, $subjectRef);
    }

    public function verifyIntegrity(int $institutionId, int $limit = 500, int $offset = 0): array {
        $hasSubjectRef = $this->hasSubjectRefColumn();
        $subjectRefField = $hasSubjectRef ? 'subject_ref' : 'NULL AS subject_ref';

        $stmt = $this->conn->prepare("SELECT id, institution_id, scope, actor_category, user_id, student_id,
            {$subjectRefField},
            role_snapshot, identifier_masked, identifier_snapshot, identifier_hash, event_type, authentication_stage,
            outcome, reason_code, ip_address, user_agent, session_hash, request_id, expires_at, source_table, source_id,
            created_at, integrity_hash, integrity_version
            FROM authentication_events WHERE institution_id = ? ORDER BY id DESC LIMIT ? OFFSET ?");
        if (!$stmt) return ['verified' => false, 'error' => 'Unable to query authentication events: ' . $this->conn->error];
        $stmt->bind_param('iii', $institutionId, $limit, $offset);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $totalRows = count($rows);
        $verifiedCount = 0;
        $missingHashCount = 0;
        $malformedCount = 0;
        $mismatchedCount = 0;
        $unsupportedVersionCount = 0;
        $tamperedIds = [];
        $failures = [];

        foreach ($rows as $row) {
            $rowId = (int)$row['id'];
            $status = self::verifyRowIntegrity($row);
            if ($status === 'verified') {
                $verifiedCount++;
            } else {
                $tamperedIds[] = $rowId;
                if ($status === 'missing_hash') $missingHashCount++;
                elseif ($status === 'malformed_hash') $malformedCount++;
                elseif ($status === 'unsupported_version') $unsupportedVersionCount++;
                elseif ($status === 'mismatched') $mismatchedCount++;

                $failures[] = [
                    'id' => $rowId,
                    'reason' => $status,
                    'message' => "Authentication integrity check failed: {$status}",
                ];
            }
        }

        $totalStmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM authentication_events WHERE institution_id = ?");
        $totalTenant = 0;
        if ($totalStmt) {
            $totalStmt->bind_param('i', $institutionId);
            if ($totalStmt->execute()) {
                $totalTenant = (int)($totalStmt->get_result()->fetch_assoc()['c'] ?? 0);
            }
            $totalStmt->close();
        }
        $isVerified = ($totalRows === 0) || ($verifiedCount === $totalRows && empty($tamperedIds));

        return [
            'verified' => $isVerified,
            'total_rows' => $totalRows,
            'total_tenant_rows' => $totalTenant,
            'scope_complete' => ($offset + $totalRows >= $totalTenant),
            'verified_rows' => $verifiedCount,
            'missing_hash_rows' => $missingHashCount,
            'malformed_rows' => $malformedCount,
            'mismatched_rows' => $mismatchedCount,
            'unsupported_version_rows' => $unsupportedVersionCount,
            'tampered_ids' => $tamperedIds,
            'failures' => $failures,
        ];
    }

    public function isAllowed(string $ipAddress, string $identifier, int $limit = 5, int $windowSeconds = 60): bool {
        if (!$this->isAvailable()) return false;

        $ip = self::normalizeIp($ipAddress);
        $identifierHash = self::hashValue('identifier', self::normalizeIdentifier($identifier));
        $limit = max(1, $limit);
        $ipLimit = max(30, $limit);
        $windowSeconds = max(1, $windowSeconds);
        $sinceUtc = gmdate('Y-m-d H:i:s', time() - $windowSeconds);

        $stmt = $this->conn->prepare(
            "SELECT
                (SELECT COUNT(*) FROM authentication_events
                 WHERE ip_address = ? AND outcome = 'failure'
                   AND reason_code IN ('invalid_credentials', 'invalid_code')
                   AND created_at > ?) AS ip_failures,
                (SELECT COUNT(*) FROM authentication_events
                 WHERE identifier_hash = ? AND outcome = 'failure'
                   AND reason_code IN ('invalid_credentials', 'invalid_code')
                   AND created_at > ?) AS identifier_failures"
        );
        if (!$stmt) return false;
        $stmt->bind_param('ssss', $ip, $sinceUtc, $identifierHash, $sinceUtc);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        return (int)($row['ip_failures'] ?? 0) < $ipLimit
            && (int)($row['identifier_failures'] ?? 0) < $limit;
    }

    public static function requestId(): string {
        static $requestId;
        if (!$requestId) $requestId = bin2hex(random_bytes(16));
        return $requestId;
    }

    public static function computeIdentifierHash(string $identifier): string {
        return self::hashValue('identifier', self::normalizeIdentifier($identifier));
    }

    public static function computeSessionHash(string $sessionKey): string {
        if ($sessionKey === '') {
            throw new InvalidArgumentException('Session key cannot be empty.');
        }
        return self::hashValue('session', $sessionKey);
    }

    private static function normalizeIdentifier(string $identifier): string {
        $identifier = trim($identifier);
        if ($identifier === '') return 'unknown';
        return function_exists('mb_strtolower') ? mb_strtolower($identifier, 'UTF-8') : strtolower($identifier);
    }

    public static function maskIdentifier(string $identifier): string {
        if ($identifier === 'unknown') return 'unknown';
        if (str_contains($identifier, '@')) {
            [$local, $domain] = array_pad(explode('@', $identifier, 2), 2, '');
            $visible = substr($local, 0, min(2, strlen($local)));
            return $visible . '***@' . $domain;
        }
        if (strlen($identifier) <= 4) return substr($identifier, 0, 1) . '***';
        return substr($identifier, 0, 2) . '***' . substr($identifier, -2);
    }

    private static function hashValue(string $purpose, string $value): string {
        $key = defined('APP_ENCRYPTION_KEY') ? (string)APP_ENCRYPTION_KEY : '';
        if ($key === '') {
            $key = (string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
        }
        if ($key === '') throw new RuntimeException('APP_KEY is required for authentication event hashing.');
        return hash_hmac('sha256', $purpose . ':' . $value, $key);
    }

    private static function normalizeIp(string $ip): string {
        $ip = trim($ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    private static function bounded(mixed $value, int $length): ?string {
        if ($value === null) return null;
        $value = trim((string)$value);
        if ($value === '') return null;
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }
}
