<?php

require_once __DIR__ . '/AuthenticationEventService.php';
require_once __DIR__ . '/AuditActionRegistry.php';

interface AuditEventWriterInterface {
    public function record(array $event): bool;
}

final class AuditEventService implements AuditEventWriterInterface {
    public function __construct(private mysqli $conn) {}

    public function record(array $event): bool {
        $institutionId = (int)($event['institution_id'] ?? 0);
        $rawAction = (string)($event['action_code'] ?? '');
        $actionCode = AuditActionRegistry::normalize($rawAction);
        if ($institutionId <= 0 || !AuditActionRegistry::has($actionCode)) return false;

        $impersonation = session_status() === PHP_SESSION_ACTIVE && is_array($_SESSION['impersonation'] ?? null)
            ? $_SESSION['impersonation']
            : null;
        if ($impersonation && (int)($impersonation['institution_id'] ?? 0) === $institutionId) {
            $event['actor_user_id'] = (int)($impersonation['actor_user_id'] ?? 0);
            $event['actor_student_id'] = null;
            $event['actor_email'] = (string)($impersonation['actor_email'] ?? '');
            $event['actor_name'] = (string)($impersonation['actor_name'] ?? 'Super Admin');
            $event['actor_role'] = 'super_admin';
            $originalMetadata = $event['metadata'] ?? null;
            $metadata = is_array($originalMetadata)
                ? $originalMetadata
                : ($originalMetadata !== null ? ['event_metadata' => $originalMetadata] : []);
            $metadata['impersonation'] = [
                'effective_user_id' => (int)($impersonation['target_user_id'] ?? 0),
                'effective_student_id' => !empty($impersonation['target_student_id']) ? (int)$impersonation['target_student_id'] : null,
                'effective_role' => (string)($impersonation['target_role'] ?? ''),
            ];
            $event['metadata'] = $metadata;
        }

        $registryMeta = AuditActionRegistry::get($actionCode);

        $actor = $this->resolveActor(
            $institutionId,
            isset($event['actor_user_id']) ? (int)$event['actor_user_id'] : null,
            trim((string)($event['actor_email'] ?? '')),
            isset($event['actor_student_id']) ? (int)$event['actor_student_id'] : null
        );
        $systemIdentity = self::systemIdentity($event['system_identity'] ?? null);
        $category = $systemIdentity !== null ? 'system' : $actor['category'];
        if ($category === 'unknown' && isset($event['actor_category']) && in_array($event['actor_category'], ['admin', 'staff', 'student', 'system', 'unknown'], true)) {
            $category = $event['actor_category'];
        }

        // P1-5: Check action registry actor_categories
        $allowedCategories = $registryMeta['actor_categories'] ?? [];
        if (!empty($allowedCategories)) {
            $isCompatible = false;
            if ($category === 'system') {
                $isCompatible = in_array('system', $allowedCategories, true) || in_array('admin', $allowedCategories, true) || in_array('staff', $allowedCategories, true);
            } else {
                $isCompatible = in_array($category, $allowedCategories, true);
            }
            if (!$isCompatible) {
                error_log("[AUDIT_CATEGORY_MISMATCH] Action {$actionCode} does not permit actor category {$category}");
                return false;
            }
        }

        $module = strtolower(trim((string)($event['module'] ?? ($registryMeta['module'] ?? strtok($actionCode, '_')))));
        $outcome = strtolower(trim((string)($event['outcome'] ?? 'success')));
        if (!in_array($outcome, ['success', 'failure', 'denied', 'partial'], true)) $outcome = 'success';

        $severity = strtolower(trim((string)($event['severity'] ?? ($registryMeta['severity'] ?? 'info'))));
        if (!in_array($severity, ['info', 'notice', 'warning', 'critical'], true)) $severity = 'info';
        $retentionClass = $this->resolveRetentionClass($event['retention_class'] ?? ($registryMeta['retention_class'] ?? null), $module, $category, $severity);

        $details = self::redact(self::bounded($event['details'] ?? '', 2000) ?? '');
        $summary = self::redact(self::bounded($event['summary'] ?? $details, 500) ?? '');
        $changesJson = self::encodeSafePayload($event['changes'] ?? null);
        $metadataJson = self::encodeSafePayload($event['metadata'] ?? null);

        $actorUserId = $actor['user_id'];
        $actorStudentId = $actor['student_id'];
        $actorName = self::bounded(
            $event['actor_name'] ?? ($systemIdentity !== null ? self::systemDisplayName($systemIdentity) : ($actor['name'] ?? null)),
            150
        );
        if ($actorName === null || trim($actorName) === '') {
            $actorName = $category === 'system' ? 'System' : 'Unknown';
        }
        $actorIdentifierSnapshot = self::bounded(
            ($actorUserId || $actorStudentId) ? $actor['email'] : ($category === 'system' ? ($systemIdentity ?? $event['actor_email'] ?? null) : null),
            255
        );
        $actorIdentifier = $category === 'system'
            ? (string)($systemIdentity ?? 'system')
            : self::maskIdentifier((string)($event['actor_email'] ?? $actor['email']));
        $actorRole = self::bounded($event['actor_role'] ?? ($category === 'system' ? 'system' : $actor['role']), 50);
        $targetType = self::bounded($event['target_type'] ?? ($registryMeta['target_type'] ?? null), 50);
        $targetId = self::bounded($event['target_id'] ?? null, 100);
        $targetLabel = self::bounded($event['target_label'] ?? null, 255);
        $ip = self::normalizeIp((string)($event['ip_address'] ?? getUserIP()));
        $userAgent = self::bounded($event['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 512) ?: 'Unknown';
        $requestId = self::bounded($event['request_id'] ?? AuthenticationEventService::requestId(), 64);
        $idempotencyKey = self::bounded($event['idempotency_key'] ?? null, 128);
        $sourceTable = self::bounded($event['source_table'] ?? null, 40);
        $sourceId = isset($event['source_id']) ? (int)$event['source_id'] : null;
        $createdAt = gmdate('Y-m-d H:i:s');
        $hashFields = [
            'institution_id' => $institutionId,
            'actor_category' => $category,
            'actor_user_id' => $actorUserId,
            'actor_student_id' => $actorStudentId,
            'actor_name_snapshot' => $actorName,
            'actor_identifier_snapshot' => $actorIdentifierSnapshot,
            'actor_identifier_masked' => $actorIdentifier,
            'actor_role_snapshot' => $actorRole,
            'action_code' => $actionCode,
            'module' => $module,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'outcome' => $outcome,
            'severity' => $severity,
            'retention_class' => $retentionClass,
            'summary' => $summary,
            'details' => $details,
            'changes_json' => $changesJson,
            'metadata_json' => $metadataJson,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'request_id' => $requestId,
            'idempotency_key' => $idempotencyKey,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'created_at' => $createdAt,
        ];

        $subjectRef = null;
        if ($actorStudentId) {
            $subjectRef = self::computeSubjectRef($institutionId, 'student', $actorStudentId);
        } elseif ($actorUserId) {
            $subjectRef = self::computeSubjectRef($institutionId, 'user', $actorUserId);
        } elseif (in_array($targetType, ['student', 'user', 'staff'], true) && ctype_digit((string)$targetId) && (int)$targetId > 0) {
            $type = $targetType === 'student' ? 'student' : 'user';
            $subjectRef = self::computeSubjectRef($institutionId, $type, (int)$targetId);
        }
        $hashFields['subject_ref'] = $subjectRef;

        $integrityHash = self::computeIntegrityHash($hashFields, null, 'v4');
        $integrityVersion = 'v4';

        $hasIntegrity = $this->hasIntegrityColumn();
        $hasVersion = $this->hasIntegrityVersionColumn();

        // P1-8: Fail closed if integrity schema is incomplete
        $hasSubjectRef = $this->hasSubjectRefColumn();
        if (!$hasIntegrity || !$hasVersion || !$hasSubjectRef) {
            $this->reportWriterFailure($institutionId, 'schema_check', 0, 'Incomplete audit integrity schema (missing integrity_hash, integrity_version, or subject_ref column). Failing closed.', $requestId);
            return false;
        }

        $cols = [
            'institution_id', 'actor_category', 'actor_user_id', 'actor_student_id', 'actor_name_snapshot',
            'actor_identifier_snapshot', 'actor_identifier_masked', 'actor_role_snapshot', 'action_code', 'module', 'target_type', 'target_id',
            'target_label', 'outcome', 'severity', 'retention_class', 'summary', 'details', 'changes_json', 'metadata_json', 'ip_address', 'user_agent', 'request_id',
            'idempotency_key', 'integrity_hash', 'integrity_version', 'source_table', 'source_id', 'created_at'
        ];
        $types = 'isiisssssssssssssssssssssssis';
        $params = [
            $institutionId, $category, $actorUserId, $actorStudentId, $actorName,
            $actorIdentifierSnapshot, $actorIdentifier, $actorRole, $actionCode, $module, $targetType, $targetId,
            $targetLabel, $outcome, $severity, $retentionClass, $summary, $details, $changesJson, $metadataJson, $ip, $userAgent, $requestId,
            $idempotencyKey, $integrityHash, $integrityVersion, $sourceTable, $sourceId, $createdAt
        ];

        $cols[] = 'subject_ref';
        $types .= 's';
        $params[] = $subjectRef;

        $colList = implode(', ', $cols);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $stmt = $this->conn->prepare("INSERT INTO audit_events ({$colList}) VALUES ({$placeholders})");
        if (!$stmt) {
            $this->reportWriterFailure($institutionId, 'prepare', $this->conn->errno, $this->conn->error, $requestId);
            return false;
        }
        $stmt->bind_param($types, ...$params);

        $ok = $stmt->execute();
        $errorCode = $stmt->errno;
        $errorMessage = $stmt->error;
        $insertedId = (int)$this->conn->insert_id;
        if (!$ok && $idempotencyKey !== null && $errorCode === 1062) {
            $checkStmt = $this->conn->prepare("SELECT institution_id, action_code, actor_category, actor_user_id, actor_student_id, target_type, target_id FROM audit_events WHERE institution_id = ? AND idempotency_key = ? LIMIT 1");
            if ($checkStmt) {
                $checkStmt->bind_param('is', $institutionId, $idempotencyKey);
                $checkStmt->execute();
                $existing = $checkStmt->get_result()->fetch_assoc();
                $checkStmt->close();
                if ($existing &&
                    (int)$existing['institution_id'] === $institutionId &&
                    (string)$existing['action_code'] === $actionCode &&
                    (string)$existing['actor_category'] === $category &&
                    (int)($existing['actor_user_id'] ?? 0) === (int)($actorUserId ?? 0) &&
                    (int)($existing['actor_student_id'] ?? 0) === (int)($actorStudentId ?? 0) &&
                    ($targetType === null || (string)($existing['target_type'] ?? '') === (string)$targetType) &&
                    ($targetId === null || (string)($existing['target_id'] ?? '') === (string)$targetId)
                ) {
                    $ok = true; // True idempotent replay
                } else {
                    $ok = false;
                    $errorMessage = "Idempotency collision with conflicting event payload for key: {$idempotencyKey}";
                }
            }
        }
        $stmt->close();
        if (!$ok) {
            $this->reportWriterFailure($institutionId, 'execute', $errorCode, $errorMessage, $requestId);
        } else {
            $this->markWriterRecovered($institutionId);
            if ($insertedId > 0 && (!$this->hasLedgerState($institutionId) || $insertedId % 100 === 0 || in_array($actionCode, ['PRIVACY_REDACTION_EXECUTED', 'DATABASE_BACKUP_CREATED'], true))) {
                $this->createLedgerCheckpoint($institutionId);
            }
            if ($insertedId > 0) {
                try {
                    require_once __DIR__ . '/SecurityAlertService.php';
                    (new SecurityAlertService($this->conn))->observeAuditEvent([
                        'institution_id' => $institutionId,
                        'actor_user_id' => $actorUserId,
                        'actor_email' => $actorIdentifier,
                        'action_code' => $actionCode,
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                        'metadata' => is_array($event['metadata'] ?? null) ? $event['metadata'] : [],
                    ], $insertedId);
                } catch (Throwable $e) {
                    error_log('[AUDIT_EVENT_ALERT_HOOK_FAILED] ' . $e->getMessage());
                }
            }
        }
        return $ok;
    }

    public static function getIntegrityKey(): string {
        if (defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '') {
            return (string)APP_ENCRYPTION_KEY;
        }
        $envKey = (string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: ($_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ''));
        if ($envKey !== '') {
            return $envKey;
        }
        throw new RuntimeException("Audit integrity key not configured. APP_KEY or APP_ENCRYPTION_KEY must be set.");
    }

    public static function getPreviousIntegrityKey(): ?string {
        if (defined('APP_KEY_PREVIOUS') && APP_KEY_PREVIOUS !== '') {
            return (string)APP_KEY_PREVIOUS;
        }
        $envKey = (string)($_ENV['APP_KEY_PREVIOUS'] ?? getenv('APP_KEY_PREVIOUS') ?: '');
        return $envKey !== '' ? $envKey : null;
    }

    public static function canonicalizeData(mixed $data): mixed {
        if ($data === null) {
            return null;
        }
        if (is_bool($data) || is_int($data) || is_float($data)) {
            return $data;
        }
        if (is_string($data)) {
            return $data;
        }
        if (is_object($data)) {
            $data = (array)$data;
        }
        if (is_array($data)) {
            if (array_is_list($data)) {
                $canonicalList = [];
                foreach ($data as $item) {
                    $canonicalList[] = self::canonicalizeData($item);
                }
                return $canonicalList;
            }
            ksort($data, SORT_STRING);
            $canonicalAssoc = [];
            foreach ($data as $key => $val) {
                $canonicalAssoc[(string)$key] = self::canonicalizeData($val);
            }
            return $canonicalAssoc;
        }
        return (string)$data;
    }

    public static function parseAndCanonicalizeJson(mixed $val): mixed {
        if ($val === null) {
            return null;
        }
        if (is_array($val) || is_object($val)) {
            return self::canonicalizeData($val);
        }
        if (is_string($val)) {
            if ($val === '') {
                return '';
            }
            $trimmed = trim($val);
            if ($trimmed === '') {
                return $val;
            }
            $firstChar = $trimmed[0] ?? '';
            if ($firstChar === '{' || $firstChar === '[') {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return self::canonicalizeData($decoded);
                }
            }
            return $val;
        }
        return self::canonicalizeData($val);
    }

    public static function buildIntegrityPayloadV1(array $fields): string {
        return implode('|', [
            (int)($fields['institution_id'] ?? 0),
            (string)($fields['actor_category'] ?? ''),
            (string)($fields['actor_user_id'] ?? ''),
            (string)($fields['actor_student_id'] ?? ''),
            (string)($fields['actor_name_snapshot'] ?? ''),
            (string)($fields['actor_identifier_snapshot'] ?? ''),
            (string)($fields['actor_identifier_masked'] ?? ''),
            (string)($fields['actor_role_snapshot'] ?? ''),
            (string)($fields['action_code'] ?? ''),
            (string)($fields['module'] ?? ''),
            (string)($fields['target_type'] ?? ''),
            (string)($fields['target_id'] ?? ''),
            (string)($fields['target_label'] ?? ''),
            (string)($fields['outcome'] ?? ''),
            (string)($fields['severity'] ?? ''),
            (string)($fields['retention_class'] ?? ''),
            (string)($fields['summary'] ?? ''),
            (string)($fields['details'] ?? ''),
            (string)($fields['changes_json'] ?? ''),
            (string)($fields['metadata_json'] ?? ''),
            (string)($fields['ip_address'] ?? ''),
            (string)($fields['user_agent'] ?? ''),
            (string)($fields['request_id'] ?? ''),
            (string)($fields['idempotency_key'] ?? ''),
            (string)($fields['source_table'] ?? ''),
            (string)($fields['source_id'] ?? ''),
            (string)($fields['created_at'] ?? ''),
        ]);
    }

    public static function buildIntegrityPayloadV2(array $fields): string {
        $canonical = [
            'algo' => 'sha256',
            'version' => 'v2',
            'institution_id' => (int)($fields['institution_id'] ?? 0),
            'actor_category' => isset($fields['actor_category']) && $fields['actor_category'] !== null ? (string)$fields['actor_category'] : null,
            'actor_user_id' => isset($fields['actor_user_id']) && $fields['actor_user_id'] !== null ? (int)$fields['actor_user_id'] : null,
            'actor_student_id' => isset($fields['actor_student_id']) && $fields['actor_student_id'] !== null ? (int)$fields['actor_student_id'] : null,
            'actor_name_snapshot' => isset($fields['actor_name_snapshot']) && $fields['actor_name_snapshot'] !== null ? (string)$fields['actor_name_snapshot'] : null,
            'actor_identifier_snapshot' => isset($fields['actor_identifier_snapshot']) && $fields['actor_identifier_snapshot'] !== null ? (string)$fields['actor_identifier_snapshot'] : null,
            'actor_identifier_masked' => isset($fields['actor_identifier_masked']) && $fields['actor_identifier_masked'] !== null ? (string)$fields['actor_identifier_masked'] : null,
            'actor_role_snapshot' => isset($fields['actor_role_snapshot']) && $fields['actor_role_snapshot'] !== null ? (string)$fields['actor_role_snapshot'] : null,
            'action_code' => (string)($fields['action_code'] ?? ''),
            'module' => (string)($fields['module'] ?? ''),
            'target_type' => isset($fields['target_type']) && $fields['target_type'] !== null ? (string)$fields['target_type'] : null,
            'target_id' => isset($fields['target_id']) && $fields['target_id'] !== null ? (string)$fields['target_id'] : null,
            'target_label' => isset($fields['target_label']) && $fields['target_label'] !== null ? (string)$fields['target_label'] : null,
            'outcome' => (string)($fields['outcome'] ?? ''),
            'severity' => (string)($fields['severity'] ?? ''),
            'retention_class' => (string)($fields['retention_class'] ?? ''),
            'summary' => isset($fields['summary']) && $fields['summary'] !== null ? (string)$fields['summary'] : null,
            'details' => isset($fields['details']) && $fields['details'] !== null ? (string)$fields['details'] : null,
            'changes' => self::parseAndCanonicalizeJson($fields['changes_json'] ?? ($fields['changes'] ?? null)),
            'metadata' => self::parseAndCanonicalizeJson($fields['metadata_json'] ?? ($fields['metadata'] ?? null)),
            'ip_address' => (string)($fields['ip_address'] ?? ''),
            'user_agent' => (string)($fields['user_agent'] ?? ''),
            'request_id' => (string)($fields['request_id'] ?? ''),
            'idempotency_key' => isset($fields['idempotency_key']) && $fields['idempotency_key'] !== null ? (string)$fields['idempotency_key'] : null,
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
        return json_encode(self::canonicalizeData($canonical), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function buildIntegrityPayloadV4(array $fields): string {
        $canonical = json_decode(self::buildIntegrityPayloadV3($fields), true, 512, JSON_THROW_ON_ERROR);
        $canonical['version'] = 'v4';
        unset($canonical['actor_user_id'], $canonical['actor_student_id']);
        return json_encode(self::canonicalizeData($canonical), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function buildTransitionalV2Payload(array $fields): string {
        $base = json_decode(self::buildIntegrityPayloadV2($fields), true, 512, JSON_THROW_ON_ERROR);
        $canonical = [];
        foreach ($base as $key => $value) {
            $canonical[$key] = $value;
            if ($key === 'actor_student_id') {
                $canonical['subject_ref'] = isset($fields['subject_ref']) && $fields['subject_ref'] !== ''
                    ? (string)$fields['subject_ref']
                    : null;
            }
        }
        return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function buildIntegrityPayload(array $fields, string $version = 'v2'): string {
        if ($version === 'v1') {
            return self::buildIntegrityPayloadV1($fields);
        }
        if ($version === 'v2') {
            return self::buildIntegrityPayloadV2($fields);
        }
        if ($version === 'v3') {
            return self::buildIntegrityPayloadV3($fields);
        }
        if ($version === 'v4') {
            return self::buildIntegrityPayloadV4($fields);
        }
        throw new InvalidArgumentException("Unsupported integrity payload version: {$version}");
    }

    public static function computeIntegrityHash(array $fields, ?string $key = null, string $version = 'v2'): string {
        $payload = self::buildIntegrityPayload($fields, $version);
        $hmacKey = $key ?? self::getIntegrityKey();
        return hash_hmac('sha256', $payload, $hmacKey);
    }

    public function verifyIntegrity(int $institutionId, int $limit = 500, int $offset = 0): array {
        $hasVersionCol = $this->hasIntegrityVersionColumn();
        $versionField = $hasVersionCol ? 'integrity_version' : "'v1' AS integrity_version";
        $hasSubjectRefCol = $this->hasSubjectRefColumn();
        $subjectRefField = $hasSubjectRefCol ? 'subject_ref' : "NULL AS subject_ref";

        $stmt = $this->conn->prepare("SELECT id, institution_id, actor_category, actor_user_id, actor_student_id,
            {$subjectRefField},
            actor_name_snapshot, actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot,
            action_code, module, target_type, target_id, target_label, outcome, severity, retention_class,
            summary, details, changes_json, metadata_json, ip_address, user_agent, request_id,
            idempotency_key, source_table, source_id, created_at, integrity_hash, {$versionField}
            FROM audit_events WHERE institution_id = ? ORDER BY id DESC LIMIT ? OFFSET ?");
        if (!$stmt) return ['verified' => false, 'error' => 'Unable to query audit events: ' . $this->conn->error];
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
                if ($status === 'missing_hash') $missingHashCount++;
                elseif ($status === 'malformed_hash') $malformedCount++;
                elseif ($status === 'unsupported_version') $unsupportedVersionCount++;
                else $mismatchedCount++;
                $tamperedIds[] = $rowId;
                $failureReason = $status === 'mismatched' ? 'mismatched_hash' : $status;
                $failures[] = [
                    'id' => $rowId,
                    'reason' => $failureReason,
                    'message' => "Integrity verification failed: {$failureReason}",
                ];
            }
        }

        $isVerified = ($totalRows === 0) || ($verifiedCount === $totalRows && empty($tamperedIds));

        // P1-9 & P1-4: Verify ledger checkpoints to fail closed on row deletions and sequence gaps
        $cpResult = $this->verifyLedgerCheckpoints($institutionId);
        $checkpointsVerified = (bool)($cpResult['checkpoints_verified'] ?? true);
        if (!$checkpointsVerified) {
            $isVerified = false;
            foreach ($cpResult['tampered_checkpoints'] ?? [] as $tcp) {
                $tcpId = (int)($tcp['checkpoint_id'] ?? 0);
                $tamperedIds[] = -$tcpId;
                $failures[] = [
                    'id' => -$tcpId,
                    'checkpoint_id' => $tcpId,
                    'reason' => $tcp['reason'] ?? 'row_deletion_or_gap_detected',
                    'message' => 'Ledger checkpoint verification failed: ' . ($tcp['reason'] ?? 'tampered'),
                    'checkpoint' => $tcp,
                ];
            }
        }

        return [
            'verified' => $isVerified,
            'checked_count' => $totalRows,
            'total_rows' => $totalRows,
            'verified_count' => $verifiedCount,
            'verified_rows' => $verifiedCount,
            'missing_hash_count' => $missingHashCount,
            'missing_hash_rows' => $missingHashCount,
            'malformed_count' => $malformedCount,
            'malformed_rows' => $malformedCount,
            'mismatched_count' => $mismatchedCount,
            'mismatched_rows' => $mismatchedCount,
            'unsupported_version_count' => $unsupportedVersionCount,
            'unsupported_version_rows' => $unsupportedVersionCount,
            'tampered_ids' => $tamperedIds,
            'failures' => $failures,
            'checkpoints_verified' => $checkpointsVerified,
            'checkpoints_checked' => (int)($cpResult['checkpoints_checked'] ?? 0),
            'tampered_checkpoints' => $cpResult['tampered_checkpoints'] ?? [],
        ];
    }

    public static function upgradeIntegrityHashes(mysqli $conn, int $batchSize = 250, ?int $targetInstitutionId = null, bool $throwOnFailure = false): array {
        $counts = [
            'verified_and_upgraded' => 0,
            'legacy_unverified' => 0,
            'already_current' => 0,
            'mismatched' => 0,
            'failed' => 0,
            'total_processed' => 0,
        ];

        // Ensure integrity_hash column exists
        $colCheck = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_hash'");
        if ($colCheck === false) {
            $counts['failed']++;
            error_log("Failed to inspect integrity_hash column: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to inspect integrity_hash column: " . $conn->error);
            return $counts;
        }
        if ($colCheck->num_rows === 0) {
            if ($conn->query("ALTER TABLE audit_events ADD COLUMN integrity_hash VARCHAR(64) NULL AFTER idempotency_key") === false) {
                $counts['failed']++;
                error_log("Failed to add integrity_hash column: " . $conn->error);
                if ($throwOnFailure) throw new RuntimeException("Failed to add integrity_hash column: " . $conn->error);
                return $counts;
            }
        }

        // Ensure integrity_version column exists
        $vCheck = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_version'");
        if ($vCheck === false) {
            $counts['failed']++;
            error_log("Failed to inspect integrity_version column: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to inspect integrity_version column: " . $conn->error);
            return $counts;
        }
        if ($vCheck->num_rows === 0) {
            if ($conn->query("ALTER TABLE audit_events ADD COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v4' AFTER integrity_hash") === false) {
                $counts['failed']++;
                error_log("Failed to add integrity_version column: " . $conn->error);
                if ($throwOnFailure) throw new RuntimeException("Failed to add integrity_version column: " . $conn->error);
                return $counts;
            }
        } else {
            if ($conn->query("ALTER TABLE audit_events MODIFY COLUMN integrity_version VARCHAR(32) NULL DEFAULT 'v4'") === false) {
                $counts['failed']++;
                error_log("Failed to modify integrity_version column: " . $conn->error);
                if ($throwOnFailure) throw new RuntimeException("Failed to modify integrity_version column: " . $conn->error);
                return $counts;
            }
        }

        // Ensure provenance migration log table exists
        $createLog = $conn->query("CREATE TABLE IF NOT EXISTS audit_integrity_migration_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            audit_event_id BIGINT UNSIGNED NOT NULL,
            institution_id INT NOT NULL,
            previous_version VARCHAR(32) NULL,
            previous_hash VARCHAR(64) NULL,
            new_version VARCHAR(32) NOT NULL,
            new_hash VARCHAR(64) NULL,
            migration_status ENUM('verified_and_upgraded', 'legacy_unverified', 'already_current', 'mismatched', 'failed') NOT NULL,
            failure_reason VARCHAR(255) NULL,
            migrated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_event_migration (audit_event_id, new_version),
            INDEX idx_mig_status (migration_status),
            INDEX idx_mig_inst (institution_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if ($createLog === false) {
            $counts['failed']++;
            error_log("Failed to create audit_integrity_migration_log table: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to create migration log table: " . $conn->error);
            return $counts;
        }

        $alterLog = $conn->query("ALTER TABLE audit_integrity_migration_log MODIFY COLUMN previous_version VARCHAR(32) NULL, MODIFY COLUMN new_version VARCHAR(32) NOT NULL");
        if ($alterLog === false) {
            $counts['failed']++;
            error_log("Failed to alter audit_integrity_migration_log table: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to alter migration log table: " . $conn->error);
            return $counts;
        }

        $prevKey = self::getPreviousIntegrityKey();
        $whereInst = $targetInstitutionId !== null ? "WHERE institution_id = " . (int)$targetInstitutionId : "";
        $lastId = 0;

        $logStmt = $conn->prepare("INSERT INTO audit_integrity_migration_log
            (audit_event_id, institution_id, previous_version, previous_hash, new_version, new_hash, migration_status, failure_reason)
            VALUES (?, ?, ?, ?, 'v2', ?, ?, ?)
            ON DUPLICATE KEY UPDATE migration_status = VALUES(migration_status), failure_reason = VALUES(failure_reason), new_hash = VALUES(new_hash)");
        if (!$logStmt) {
            $counts['failed']++;
            error_log("Failed to prepare audit_integrity_migration_log statement: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to prepare migration log statement: " . $conn->error);
            return $counts;
        }

        $updStmt = $conn->prepare("UPDATE audit_events SET integrity_hash = ?, integrity_version = ? WHERE id = ?");
        if (!$updStmt) {
            $logStmt->close();
            $counts['failed']++;
            error_log("Failed to prepare audit_events update statement: " . $conn->error);
            if ($throwOnFailure) throw new RuntimeException("Failed to prepare update statement: " . $conn->error);
            return $counts;
        }

        $resSubj = $conn->query("SHOW COLUMNS FROM audit_events LIKE 'subject_ref'");
        $subjectRefField = ($resSubj && $resSubj->num_rows > 0) ? 'subject_ref' : 'NULL AS subject_ref';

        while (true) {
            $clause = $whereInst !== "" ? "{$whereInst} AND id > {$lastId}" : "WHERE id > {$lastId}";
            $query = "SELECT id, institution_id, actor_category, actor_user_id, actor_student_id,
                {$subjectRefField},
                actor_name_snapshot, actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot,
                action_code, module, target_type, target_id, target_label, outcome, severity, retention_class,
                summary, details, changes_json, metadata_json, ip_address, user_agent, request_id,
                idempotency_key, source_table, source_id, created_at, integrity_hash, integrity_version
                FROM audit_events {$clause} ORDER BY id ASC LIMIT {$batchSize}";

            $res = $conn->query($query);
            if ($res === false) {
                $counts['failed']++;
                error_log("Integrity migration query failed: " . $conn->error);
                if ($throwOnFailure) {
                    $logStmt->close();
                    $updStmt->close();
                    throw new RuntimeException("Integrity migration query failed: " . $conn->error);
                }
                break;
            }

            if ($res->num_rows === 0) {
                $res->free();
                break;
            }

            $numRows = (int)$res->num_rows;
            $batchLastId = $lastId;
            $batchCounts = [
                'verified_and_upgraded' => 0,
                'legacy_unverified' => 0,
                'already_current' => 0,
                'mismatched' => 0,
                'total_processed' => 0,
            ];

            if (!$conn->begin_transaction()) {
                $res->free();
                $counts['failed'] += $numRows;
                error_log("Failed to begin transaction for migration batch: " . $conn->error);
                if ($throwOnFailure) {
                    $logStmt->close();
                    $updStmt->close();
                    throw new RuntimeException("Failed to begin transaction: " . $conn->error);
                }
                break;
            }

            try {
                while ($row = $res->fetch_assoc()) {
                    $rowId = (int)$row['id'];
                    $batchLastId = $rowId;
                    $batchCounts['total_processed']++;
                    $instId = (int)$row['institution_id'];
                    $prevHash = $row['integrity_hash'] !== null ? trim((string)$row['integrity_hash']) : null;
                    $prevVer = $row['integrity_version'] !== null ? trim((string)$row['integrity_version']) : null;

                    // Case A: Missing hash
                    if ($prevHash === null || $prevHash === '') {
                        $batchCounts['legacy_unverified']++;
                        $nullHash = null;
                        $status = 'legacy_unverified';
                        $reason = 'Historical record without integrity hash';
                        $logStmt->bind_param('iisssss', $rowId, $instId, $prevVer, $prevHash, $nullHash, $status, $reason);
                        if (!$logStmt->execute()) {
                            throw new RuntimeException("Failed to log legacy unverified record: " . $logStmt->error);
                        }

                        $legacyVer = 'legacy_unverified';
                        $updStmt->bind_param('ssi', $prevHash, $legacyVer, $rowId);
                        if (!$updStmt->execute()) {
                            throw new RuntimeException("Failed to update legacy unverified record: " . $updStmt->error);
                        }
                        continue;
                    }

                    // Case B: Already protected by a supported canonical version.
                    if (in_array($prevVer, ['v2', 'v3', 'v4'], true)) {
                        if (self::verifyRowIntegrity($row) === 'verified') {
                            $batchCounts['already_current']++;
                            if ($prevVer === 'v2') {
                                $status = 'already_current';
                                $noReason = null;
                                $logStmt->bind_param('iisssss', $rowId, $instId, $prevVer, $prevHash, $prevHash, $status, $noReason);
                                if (!$logStmt->execute()) {
                                    throw new RuntimeException("Failed to log already current record: " . $logStmt->error);
                                }
                            }
                            continue;
                        }

                        $batchCounts['mismatched']++;
                        $status = 'mismatched';
                        $reason = "Declared {$prevVer} hash does not verify";
                        $nullHash = null;
                        $logStmt->bind_param('iisssss', $rowId, $instId, $prevVer, $prevHash, $nullHash, $status, $reason);
                        if (!$logStmt->execute()) {
                            throw new RuntimeException("Failed to log mismatched canonical record: " . $logStmt->error);
                        }
                        $mismatchedVer = 'mismatched';
                        $updStmt->bind_param('ssi', $prevHash, $mismatchedVer, $rowId);
                        if (!$updStmt->execute()) {
                            throw new RuntimeException("Failed to update mismatched canonical record: " . $updStmt->error);
                        }
                        continue;
                    }

                    // Case C: Historical record with v1 hash -> verify provenance under v1
                    $v1Expected = self::computeIntegrityHash($row, null, 'v1');
                    $v1Valid = hash_equals($v1Expected, $prevHash);
                    if (!$v1Valid && $prevKey !== null) {
                        $v1Valid = hash_equals(self::computeIntegrityHash($row, $prevKey, 'v1'), $prevHash);
                    }

                    if ($v1Valid) {
                        // Previous integrity is established! Rehash with canonical v2
                        $newV2Hash = self::computeIntegrityHash($row, null, 'v2');
                        $status = 'verified_and_upgraded';
                        $noReason = null;
                        $v1Str = 'v1';
                        $logStmt->bind_param('iisssss', $rowId, $instId, $v1Str, $prevHash, $newV2Hash, $status, $noReason);
                        if (!$logStmt->execute()) {
                            throw new RuntimeException("Failed to log verified upgrade: " . $logStmt->error);
                        }

                        $newVer = 'v2';
                        $updStmt->bind_param('ssi', $newV2Hash, $newVer, $rowId);
                        if (!$updStmt->execute()) {
                            throw new RuntimeException("Failed to update upgraded record: " . $updStmt->error);
                        }
                        $batchCounts['verified_and_upgraded']++;
                    } else {
                        // Mismatched record! Do NOT bless it with a valid hash
                        $batchCounts['mismatched']++;
                        $status = 'mismatched';
                        $reason = 'Historical hash mismatch under algorithm v1';
                        $nullHash = null;
                        $v1Str = 'v1';
                        $logStmt->bind_param('iisssss', $rowId, $instId, $v1Str, $prevHash, $nullHash, $status, $reason);
                        if (!$logStmt->execute()) {
                            throw new RuntimeException("Failed to log mismatched record: " . $logStmt->error);
                        }

                        $mismatchedVer = 'mismatched';
                        $updStmt->bind_param('ssi', $prevHash, $mismatchedVer, $rowId);
                        if (!$updStmt->execute()) {
                            throw new RuntimeException("Failed to update mismatched record: " . $updStmt->error);
                        }
                    }
                }

                if (!$conn->commit()) {
                    throw new RuntimeException("Failed to commit transaction: " . $conn->error);
                }

                // Batch succeeded: atomically merge batch counts into overall totals and advance lastId
                $counts['total_processed'] += $batchCounts['total_processed'];
                $counts['verified_and_upgraded'] += $batchCounts['verified_and_upgraded'];
                $counts['legacy_unverified'] += $batchCounts['legacy_unverified'];
                $counts['already_current'] += $batchCounts['already_current'];
                $counts['mismatched'] += $batchCounts['mismatched'];
                $lastId = $batchLastId;
                $res->free();
            } catch (Throwable $e) {
                $conn->rollback();
                $counts['failed'] += $numRows;
                $res->free();
                error_log("Integrity migration batch failed: " . $e->getMessage());
                if ($throwOnFailure) {
                    $logStmt->close();
                    $updStmt->close();
                    throw new RuntimeException("Integrity migration batch failed: " . $e->getMessage(), 0, $e);
                }
                break;
            }
        }

        $logStmt->close();
        $updStmt->close();

        return $counts;
    }

    private function hasIntegrityVersionColumn(): bool {
        static $cache = [];
        $db = (string)($this->conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '');
        if (isset($cache[$db])) return $cache[$db];
        $res = $this->conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_version'");
        $cache[$db] = ($res && $res->num_rows > 0);
        return $cache[$db];
    }

    private function hasIntegrityColumn(): bool {
        static $cache = [];
        $db = (string)($this->conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '');
        if (isset($cache[$db])) return $cache[$db];
        $res = $this->conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_hash'");
        $cache[$db] = ($res && $res->num_rows > 0);
        return $cache[$db];
    }

    public function writerHealth(int $institutionId): array {
        $status = ['healthy' => true, 'open_failures' => 0, 'last_failed_at' => null];
        $stmt = $this->conn->prepare("SELECT COALESCE(SUM(failure_count), 0) AS open_failures, MAX(last_failed_at) AS last_failed_at
            FROM audit_writer_health WHERE institution_id = ? AND recovered_at IS NULL");
        if (!$stmt) return $status;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $status['open_failures'] = (int)($row['open_failures'] ?? 0);
        $status['last_failed_at'] = $row['last_failed_at'] ?? null;
        $status['healthy'] = $status['open_failures'] === 0;
        return $status;
    }

    private function reportWriterFailure(int $institutionId, string $source, int $errorCode, string $error, ?string $requestId): void {
        $summary = self::bounded(preg_replace('/[\r\n]+/', ' ', $error) ?: 'Unknown database error', 255);
        $stmt = $this->conn->prepare("INSERT INTO audit_writer_health
            (institution_id, failure_source, error_code, failure_count, first_failed_at, last_failed_at, recovered_at, last_request_id, last_error_summary)
            VALUES (?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, NULL, ?, ?)
            ON DUPLICATE KEY UPDATE failure_count = failure_count + 1, last_failed_at = CURRENT_TIMESTAMP,
                recovered_at = NULL, last_request_id = VALUES(last_request_id), last_error_summary = VALUES(last_error_summary)");
        if ($stmt) {
            $stmt->bind_param('isiss', $institutionId, $source, $errorCode, $requestId, $summary);
            $stmt->execute();
            $stmt->close();
        }
        error_log("Audit writer {$source} failure [{$errorCode}] request {$requestId}: {$summary}");
    }

    private function markWriterRecovered(int $institutionId): void {
        $stmt = $this->conn->prepare('UPDATE audit_writer_health SET recovered_at = CURRENT_TIMESTAMP WHERE institution_id = ? AND recovered_at IS NULL');
        if (!$stmt) return;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }

    public function hasSubjectRefColumn(): bool {
        static $hasCol = null;
        if ($hasCol !== null) return $hasCol;
        $res = $this->conn->query("SHOW COLUMNS FROM audit_events LIKE 'subject_ref'");
        $hasCol = $res && $res->num_rows > 0;
        return $hasCol;
    }

    public static function computeSubjectRef(int $institutionId, string $subjectType, int $subjectId): string {
        return self::computeSubjectRefWithKey($institutionId, $subjectType, $subjectId, self::getIntegrityKey());
    }

    private static function computeSubjectRefWithKey(int $institutionId, string $subjectType, int $subjectId, string $key): string {
        if ($institutionId <= 0) {
            throw new InvalidArgumentException("Invalid institution ID for subject reference: {$institutionId}");
        }
        if ($subjectId <= 0) {
            throw new InvalidArgumentException("Invalid subject ID for subject reference: {$subjectId}");
        }
        $subjectType = strtolower(trim($subjectType));
        if ($subjectType !== 'user' && $subjectType !== 'student') {
            throw new InvalidArgumentException("Unsupported subject type for subject reference: {$subjectType}");
        }

        return hash_hmac('sha256', "{$subjectType}:{$subjectId}", $key . ":{$institutionId}");
    }

    private static function hasValidV4ActorBinding(array $row, string $key): bool {
        $userId = (int)($row['actor_user_id'] ?? 0);
        $studentId = (int)($row['actor_student_id'] ?? 0);
        if ($userId > 0 && $studentId > 0) return false;
        if ($userId <= 0 && $studentId <= 0) return true;

        $subjectRef = trim((string)($row['subject_ref'] ?? ''));
        if ($subjectRef === '') return false;
        $expected = $studentId > 0
            ? self::computeSubjectRefWithKey((int)$row['institution_id'], 'student', $studentId, $key)
            : self::computeSubjectRefWithKey((int)$row['institution_id'], 'user', $userId, $key);
        return hash_equals($expected, $subjectRef);
    }

    public static function verifyRowIntegrity(array $row, ?string $key = null): string {
        $hash = isset($row['integrity_hash']) ? trim((string)$row['integrity_hash']) : '';
        if ($hash === '') return 'missing_hash';
        if (!preg_match('/^[0-9a-fA-F]{64}$/', $hash)) return 'malformed_hash';
        $version = strtolower(trim((string)($row['integrity_version'] ?? 'v1')));
        if (!in_array($version, ['v1', 'v2', 'v3', 'v4'], true)) return 'unsupported_version';

        $activeKey = $key ?? self::getIntegrityKey();
        $expected = self::computeIntegrityHash($row, $activeKey, $version);
        if (hash_equals($expected, $hash) && ($version !== 'v4' || self::hasValidV4ActorBinding($row, $activeKey))) return 'verified';

        // A short-lived pre-v3 writer signed subject_ref while still labelling rows v2.
        if ($version === 'v2') {
            $transitional = hash_hmac('sha256', self::buildTransitionalV2Payload($row), $activeKey);
            if (hash_equals($transitional, $hash)) return 'verified';
        }

        $prevKey = self::getPreviousIntegrityKey();
        if ($prevKey !== null) {
            $expectedPrev = self::computeIntegrityHash($row, $prevKey, $version);
            if (hash_equals($expectedPrev, $hash) && ($version !== 'v4' || self::hasValidV4ActorBinding($row, $prevKey))) return 'verified';
            if ($version === 'v2') {
                $transitionalPrev = hash_hmac('sha256', self::buildTransitionalV2Payload($row), $prevKey);
                if (hash_equals($transitionalPrev, $hash)) return 'verified';
            }
        }
        return 'mismatched';
    }

    public function createLedgerCheckpoint(int $institutionId): ?array {
        if ($institutionId <= 0) return null;
        $tableCheck = $this->conn->query("SHOW TABLES LIKE 'audit_ledger_checkpoints'");
        if (!$tableCheck || $tableCheck->num_rows === 0) return null;
        $stateCheck = $this->conn->query("SHOW TABLES LIKE 'audit_ledger_state'");
        if (!$stateCheck || $stateCheck->num_rows === 0) return null;

        $chainStmt = $this->conn->prepare("SELECT COUNT(*) AS checkpoint_count FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
        if (!$chainStmt) return null;
        $chainStmt->bind_param('i', $institutionId);
        if (!$chainStmt->execute()) { $chainStmt->close(); return null; }
        $checkpointCount = (int)($chainStmt->get_result()->fetch_assoc()['checkpoint_count'] ?? 0);
        $chainStmt->close();

        $stateStmt = $this->conn->prepare("SELECT 1 FROM audit_ledger_state WHERE institution_id = ? AND store_table = 'audit_events' LIMIT 1");
        if (!$stateStmt) return null;
        $stateStmt->bind_param('i', $institutionId);
        if (!$stateStmt->execute()) { $stateStmt->close(); return null; }
        $hasState = $stateStmt->get_result()->num_rows === 1;
        $stateStmt->close();

        // Never sign over a missing or altered chain. Only an empty, never-established
        // ledger may bootstrap without a state row; migration/retention perform explicit resets.
        if (($checkpointCount > 0 || $hasState) && !$hasState) return null;
        if ($checkpointCount === 0 && $hasState) return null;
        if ($checkpointCount > 0) {
            $existing = $this->verifyLedgerCheckpoints($institutionId);
            if (!($existing['checkpoints_verified'] ?? false)) return null;
        }

        $lastStmt = $this->conn->prepare("SELECT COALESCE(MAX(last_id), 0) AS m FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
        if (!$lastStmt) return null;
        $lastStmt->bind_param('i', $institutionId);
        if (!$lastStmt->execute()) { $lastStmt->close(); return null; }
        $maxLastId = (int)($lastStmt->get_result()->fetch_assoc()['m'] ?? 0);
        $lastStmt->close();
        $stmt = $this->conn->prepare("SELECT id, integrity_hash FROM audit_events WHERE institution_id = ? AND id > ? ORDER BY id ASC");
        if (!$stmt) return null;
        $stmt->bind_param('ii', $institutionId, $maxLastId);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $result = $stmt->get_result();
        $digestContext = hash_init('sha256');
        $firstId = 0;
        $lastId = 0;
        $cnt = 0;
        while ($event = $result->fetch_assoc()) {
            $eventId = (int)$event['id'];
            if ($firstId === 0) $firstId = $eventId;
            $lastId = $eventId;
            $cnt++;
            hash_update($digestContext, $eventId . ':' . (string)($event['integrity_hash'] ?? '') . "\n");
        }
        $stmt->close();

        if ($cnt === 0) return null;
        $rangeDigest = hash_final($digestContext);
        $checkpointHash = hash_hmac('sha256', "audit_events:{$institutionId}:{$firstId}:{$lastId}:{$cnt}:{$rangeDigest}", self::getIntegrityKey());

        $insStmt = $this->conn->prepare("INSERT INTO audit_ledger_checkpoints (institution_id, store_table, first_id, last_id, record_count, checkpoint_hash) VALUES (?, 'audit_events', ?, ?, ?, ?)");
        if (!$insStmt) return null;
        $insStmt->bind_param('iiiis', $institutionId, $firstId, $lastId, $cnt, $checkpointHash);
        if (!$insStmt->execute()) {
            $insStmt->close();
            return null;
        }
        $checkpointId = (int)$this->conn->insert_id;
        $insStmt->close();

        if (!$this->refreshLedgerState($institutionId)) {
            $deleteStmt = $this->conn->prepare("DELETE FROM audit_ledger_checkpoints WHERE id = ? AND institution_id = ?");
            if ($deleteStmt) {
                $deleteStmt->bind_param('ii', $checkpointId, $institutionId);
                $deleteStmt->execute();
                $deleteStmt->close();
            }
            return null;
        }

        return [
            'checkpoint_id' => $checkpointId,
            'first_id' => $firstId,
            'last_id' => $lastId,
            'record_count' => $cnt,
            'checkpoint_hash' => $checkpointHash,
        ];
    }

    public function verifyLedgerCheckpoints(int $institutionId): array {
        if ($institutionId <= 0) return ['checkpoints_verified' => false, 'checkpoint_state' => 'invalid_scope', 'checkpoints_checked' => 0, 'tampered_checkpoints' => []];
        $tableCheck = $this->conn->query("SHOW TABLES LIKE 'audit_ledger_checkpoints'");
        $stateCheck = $this->conn->query("SHOW TABLES LIKE 'audit_ledger_state'");
        if (!$tableCheck || $tableCheck->num_rows === 0 || !$stateCheck || $stateCheck->num_rows === 0) {
            return ['checkpoints_verified' => false, 'checkpoint_state' => 'not_established', 'checkpoints_checked' => 0, 'tampered_checkpoints' => []];
        }

        $stmt = $this->conn->prepare("SELECT * FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events' ORDER BY id ASC");
        if (!$stmt) return ['checkpoints_verified' => false, 'error' => 'Unable to query checkpoints'];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $checkpoints = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stateStmt = $this->conn->prepare("SELECT checkpoint_count, last_checkpoint_id, last_checkpoint_hash, state_signature FROM audit_ledger_state WHERE institution_id = ? AND store_table = 'audit_events' LIMIT 1");
        if (!$stateStmt) return ['checkpoints_verified' => false, 'checkpoint_state' => 'state_unavailable', 'checkpoints_checked' => count($checkpoints), 'tampered_checkpoints' => []];
        $stateStmt->bind_param('i', $institutionId);
        $stateStmt->execute();
        $state = $stateStmt->get_result()->fetch_assoc();
        $stateStmt->close();
        if (!$state) {
            return ['checkpoints_verified' => false, 'checkpoint_state' => 'not_established', 'checkpoints_checked' => count($checkpoints), 'tampered_checkpoints' => []];
        }

        $allOk = true;
        $tampered = [];
        $key = self::getIntegrityKey();
        $prevKey = self::getPreviousIntegrityKey();

        $actualCount = count($checkpoints);
        $lastCheckpoint = $actualCount > 0 ? $checkpoints[$actualCount - 1] : null;
        $statePayload = $this->ledgerStatePayload(
            $institutionId,
            $actualCount,
            (int)($lastCheckpoint['id'] ?? 0),
            (string)($lastCheckpoint['checkpoint_hash'] ?? '')
        );
        $stateHeadMatches = (int)$state['checkpoint_count'] === $actualCount
            && (int)$state['last_checkpoint_id'] === (int)($lastCheckpoint['id'] ?? 0)
            && hash_equals((string)$state['last_checkpoint_hash'], (string)($lastCheckpoint['checkpoint_hash'] ?? ''));
        $stateMatches = $stateHeadMatches
            && hash_equals(hash_hmac('sha256', $statePayload, $key), (string)$state['state_signature']);
        if (!$stateMatches && $prevKey !== null) {
            $stateMatches = $stateHeadMatches
                && hash_equals(hash_hmac('sha256', $statePayload, $prevKey), (string)$state['state_signature']);
        }
        if (!$stateMatches || $actualCount === 0) {
            $allOk = false;
            $tampered[] = ['checkpoint_id' => 0, 'reason' => $actualCount === 0 ? 'checkpoint_chain_missing' : 'checkpoint_state_mismatch'];
        }

        if ($actualCount > 0) {
            $minStmt = $this->conn->prepare("SELECT COALESCE(MIN(id), 0) AS m FROM audit_events WHERE institution_id = ?");
            if (!$minStmt) return ['checkpoints_verified' => false, 'checkpoint_state' => 'query_failed', 'checkpoints_checked' => count($checkpoints), 'tampered_checkpoints' => $tampered];
            $minStmt->bind_param('i', $institutionId);
            $minStmt->execute();
            $minEventId = (int)($minStmt->get_result()->fetch_assoc()['m'] ?? 0);
            $minStmt->close();
            if ($minEventId > 0 && (int)$checkpoints[0]['first_id'] !== $minEventId) {
                $allOk = false;
                $tampered[] = ['checkpoint_id' => (int)$checkpoints[0]['id'], 'reason' => 'uncheckpointed_prefix_detected'];
            }
        }

        foreach ($checkpoints as $cp) {
            $cpId = (int)$cp['id'];
            $firstId = (int)$cp['first_id'];
            $lastId = (int)$cp['last_id'];
            $expectedCount = (int)$cp['record_count'];

            $cStmt = $this->conn->prepare("SELECT id, integrity_hash FROM audit_events WHERE institution_id = ? AND id BETWEEN ? AND ? ORDER BY id ASC");
            if (!$cStmt) { $allOk = false; break; }
            $cStmt->bind_param('iii', $institutionId, $firstId, $lastId);
            if (!$cStmt->execute()) { $cStmt->close(); $allOk = false; break; }
            $rangeResult = $cStmt->get_result();
            $digestContext = hash_init('sha256');
            $actualCount = 0;
            while ($event = $rangeResult->fetch_assoc()) {
                $actualCount++;
                hash_update($digestContext, (int)$event['id'] . ':' . (string)($event['integrity_hash'] ?? '') . "\n");
            }
            $cStmt->close();

            if ($actualCount !== $expectedCount) {
                $allOk = false;
                $tampered[] = [
                    'checkpoint_id' => $cpId,
                    'reason' => 'row_deletion_or_gap_detected',
                    'expected_count' => $expectedCount,
                    'actual_count' => $actualCount,
                ];
                continue;
            }

            $rangeDigest = hash_final($digestContext);
            $payload = "audit_events:{$institutionId}:{$firstId}:{$lastId}:{$expectedCount}:{$rangeDigest}";
            $expectedHash = hash_hmac('sha256', $payload, $key);
            $matched = hash_equals($expectedHash, (string)$cp['checkpoint_hash']);
            if (!$matched && $prevKey !== null) {
                $expectedHashPrev = hash_hmac('sha256', $payload, $prevKey);
                $matched = hash_equals($expectedHashPrev, (string)$cp['checkpoint_hash']);
            }
            if (!$matched) {
                $allOk = false;
                $tampered[] = [
                    'checkpoint_id' => $cpId,
                    'reason' => 'checkpoint_hash_mismatch',
                ];
            }
        }

        return [
            'checkpoints_verified' => $allOk,
            'checkpoint_state' => $allOk ? 'verified' : 'failed',
            'checkpoints_checked' => count($checkpoints),
            'tampered_checkpoints' => $tampered,
        ];
    }

    public function resetLedgerAfterRetention(int $institutionId): bool {
        $deleteCheckpoints = $this->conn->prepare("DELETE FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
        $deleteState = $this->conn->prepare("DELETE FROM audit_ledger_state WHERE institution_id = ? AND store_table = 'audit_events'");
        if (!$deleteCheckpoints || !$deleteState) return false;
        $deleteCheckpoints->bind_param('i', $institutionId);
        $deleteState->bind_param('i', $institutionId);
        $ok = $deleteCheckpoints->execute() && $deleteState->execute();
        $deleteCheckpoints->close();
        $deleteState->close();
        return $ok && $this->createLedgerCheckpoint($institutionId) !== null;
    }

    private function refreshLedgerState(int $institutionId): bool {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS last_id FROM audit_ledger_checkpoints WHERE institution_id = ? AND store_table = 'audit_events'");
        if (!$stmt) return false;
        $stmt->bind_param('i', $institutionId);
        if (!$stmt->execute()) { $stmt->close(); return false; }
        $summary = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $count = (int)($summary['cnt'] ?? 0);
        $lastId = (int)($summary['last_id'] ?? 0);
        if ($count <= 0 || $lastId <= 0) return false;

        $hashStmt = $this->conn->prepare("SELECT checkpoint_hash FROM audit_ledger_checkpoints WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$hashStmt) return false;
        $hashStmt->bind_param('ii', $lastId, $institutionId);
        $hashStmt->execute();
        $lastHash = (string)($hashStmt->get_result()->fetch_assoc()['checkpoint_hash'] ?? '');
        $hashStmt->close();
        if ($lastHash === '') return false;

        $signature = hash_hmac('sha256', $this->ledgerStatePayload($institutionId, $count, $lastId, $lastHash), self::getIntegrityKey());
        $upsert = $this->conn->prepare("INSERT INTO audit_ledger_state (institution_id, store_table, checkpoint_count, last_checkpoint_id, last_checkpoint_hash, state_signature) VALUES (?, 'audit_events', ?, ?, ?, ?) ON DUPLICATE KEY UPDATE checkpoint_count = VALUES(checkpoint_count), last_checkpoint_id = VALUES(last_checkpoint_id), last_checkpoint_hash = VALUES(last_checkpoint_hash), state_signature = VALUES(state_signature), updated_at = CURRENT_TIMESTAMP");
        if (!$upsert) return false;
        $upsert->bind_param('iiiss', $institutionId, $count, $lastId, $lastHash, $signature);
        $ok = $upsert->execute();
        $upsert->close();
        return $ok;
    }

    private function ledgerStatePayload(int $institutionId, int $count, int $lastId, string $lastHash): string {
        return "audit_events:{$institutionId}:{$count}:{$lastId}:{$lastHash}";
    }

    private function hasLedgerState(int $institutionId): bool {
        $table = $this->conn->query("SHOW TABLES LIKE 'audit_ledger_state'");
        if (!$table || $table->num_rows === 0) return false;
        $stmt = $this->conn->prepare("SELECT 1 FROM audit_ledger_state WHERE institution_id = ? AND store_table = 'audit_events' LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('i', $institutionId);
        if (!$stmt->execute()) { $stmt->close(); return false; }
        $exists = $stmt->get_result()->num_rows === 1;
        $stmt->close();
        return $exists;
    }

    private function resolveActor(int $institutionId, ?int $userId, string $email, ?int $studentId = null): array {
        // P1-4: Verify studentId if supplied. Must belong strictly to $institutionId!
        $verifiedStudent = null;
        if ($studentId !== null && $studentId > 0) {
            $stmtS = $this->conn->prepare("SELECT s.id, s.name, s.roll_no, s.email, u.id AS user_id FROM students s LEFT JOIN users u ON u.institution_id = s.institution_id AND (u.email = s.email OR (s.username IS NOT NULL AND u.username = s.username)) WHERE s.institution_id = ? AND s.id = ? LIMIT 1");
            if ($stmtS) {
                $stmtS->bind_param('ii', $institutionId, $studentId);
                $stmtS->execute();
                $verifiedStudent = $stmtS->get_result()->fetch_assoc();
                $stmtS->close();
            }
        }

        // Direct student actor with no user/email provided
        if ($verifiedStudent && !$userId && $email === '') {
            $resolvedName = trim((string)($verifiedStudent['name'] ?? ''));
            if ($resolvedName === '') $resolvedName = 'Student #' . $verifiedStudent['id'];
            return [
                'category' => 'student',
                'user_id' => $verifiedStudent['user_id'] !== null ? (int)$verifiedStudent['user_id'] : null,
                'student_id' => (int)$verifiedStudent['id'],
                'name' => $resolvedName,
                'email' => $verifiedStudent['email'] ?: $verifiedStudent['roll_no'],
                'role' => 'student',
            ];
        }

        // User lookup
        if ($userId || $email !== '') {
            $sql = "SELECT u.id, u.name, u.email, u.username, u.role FROM users u WHERE u.institution_id = ? AND " . ($userId ? 'u.id = ?' : 'u.email = ?') . " LIMIT 1";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                if ($userId) $stmt->bind_param('ii', $institutionId, $userId);
                else $stmt->bind_param('is', $institutionId, $email);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $role = strtolower((string)$row['role']);
                    $category = $role === 'student' ? 'student'
                        : (in_array($role, ['super_admin', 'admin', 'owner', 'principal'], true) ? 'admin' : 'staff');
                    $resolvedName = trim((string)($row['name'] ?? ''));
                    if ($resolvedName === '') $resolvedName = trim((string)($row['username'] ?? ''));
                    if ($resolvedName === '') $resolvedName = trim((string)($row['email'] ?? ''));
                    if ($resolvedName === '') $resolvedName = 'User #' . $row['id'];

                    // P1-3: Never link staff/admin accounts to students! Only student role can have student_id.
                    $resStudentId = null;
                    if ($category === 'student') {
                        if ($verifiedStudent) {
                            $resStudentId = (int)$verifiedStudent['id'];
                        } else {
                            $stmtS = $this->conn->prepare("SELECT id FROM students WHERE institution_id = ? AND (email = ? OR (username IS NOT NULL AND username = ?)) LIMIT 1");
                            if ($stmtS) {
                                $stmtS->bind_param('iss', $institutionId, $row['email'], $row['username']);
                                $stmtS->execute();
                                $sRow = $stmtS->get_result()->fetch_assoc();
                                $stmtS->close();
                                if ($sRow) $resStudentId = (int)$sRow['id'];
                            }
                        }
                    }

                    return [
                        'category' => $category,
                        'user_id' => (int)$row['id'],
                        'student_id' => $resStudentId,
                        'name' => $resolvedName,
                        'email' => $row['email'],
                        'role' => $row['role'],
                    ];
                }
            }
        }

        // If user was not found, check if verified student in this institution
        if ($verifiedStudent) {
            $resolvedName = trim((string)($verifiedStudent['name'] ?? ''));
            if ($resolvedName === '') $resolvedName = 'Student #' . $verifiedStudent['id'];
            return [
                'category' => 'student',
                'user_id' => $verifiedStudent['user_id'] !== null ? (int)$verifiedStudent['user_id'] : null,
                'student_id' => (int)$verifiedStudent['id'],
                'name' => $resolvedName,
                'email' => $verifiedStudent['email'] ?: $verifiedStudent['roll_no'],
                'role' => 'student',
            ];
        }

        $system = in_array(strtolower($email), ['system', 'system-cli', 'scheduler', 'worker'], true);
        return [
            'category' => $system ? 'system' : 'unknown',
            'user_id' => null,
            'student_id' => null, // P1-4: Never fall back to unverified cross-tenant studentId!
            'name' => $system ? ucfirst($email) : 'Deleted or unknown account',
            'email' => $email,
            'role' => $system ? 'system' : null,
        ];
    }

    private static function redact(string $value): string {
        return preg_replace(
            '/\b(password|token|secret|api[_ -]?key|authorization)\s*[:=]\s*[^\s,;|]+/i',
            '$1=[REDACTED]',
            $value
        ) ?? $value;
    }

    private static function encodeSafePayload(mixed $value): ?string {
        if ($value === null) return null;
        $json = json_encode(self::sanitizePayload($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) return null;
        return strlen($json) <= 65535 ? $json : '{"truncated":true}';
    }

    private static function sanitizePayload(mixed $value, ?string $key = null): mixed {
        if ($key !== null && preg_match('/password|token|secret|api[_ -]?key|authorization/i', $key)) {
            return '[REDACTED]';
        }
        if (is_array($value)) {
            $safe = [];
            foreach ($value as $itemKey => $itemValue) {
                $safe[$itemKey] = self::sanitizePayload($itemValue, (string)$itemKey);
            }
            return $safe;
        }
        if (is_object($value)) return self::sanitizePayload((array)$value);
        if (is_string($value)) return self::redact(self::bounded($value, 2000) ?? '');
        return $value;
    }

    private static function maskIdentifier(string $identifier): string {
        $identifier = trim($identifier);
        if ($identifier === '') return 'unknown';
        if (str_contains($identifier, '@')) {
            [$local, $domain] = array_pad(explode('@', strtolower($identifier), 2), 2, '');
            return substr($local, 0, min(2, strlen($local))) . '***@' . $domain;
        }
        return strlen($identifier) > 4 ? substr($identifier, 0, 2) . '***' . substr($identifier, -2) : substr($identifier, 0, 1) . '***';
    }

    private static function systemIdentity(mixed $value): ?string {
        $identity = strtolower(trim((string)$value));
        return preg_match('/^[a-z0-9][a-z0-9._:-]{1,99}$/', $identity) ? $identity : null;
    }

    private static function systemDisplayName(string $identity): string {
        $name = ucwords(str_replace(['-', '_', '.'], ' ', $identity));
        return preg_replace('/\bCli\b/', 'CLI', $name) ?? $name;
    }

    private static function normalizeIp(string $ip): string {
        return filter_var(trim($ip), FILTER_VALIDATE_IP) ? trim($ip) : '0.0.0.0';
    }

    private function resolveRetentionClass(mixed $requested, string $module, string $category, string $severity): string {
        $requested = strtolower(trim((string)$requested));
        if (in_array($requested, ['operational', 'critical', 'student_activity'], true)) return $requested;
        if ($severity === 'critical' || in_array($module, ['finance', 'admission', 'permission', 'security', 'license', 'backup'], true)) {
            return 'critical';
        }
        return $category === 'student' && $severity === 'info' ? 'student_activity' : 'operational';
    }

    private static function bounded(mixed $value, int $length): ?string {
        if ($value === null) return null;
        $value = trim((string)$value);
        if ($value === '') return null;
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }
}
