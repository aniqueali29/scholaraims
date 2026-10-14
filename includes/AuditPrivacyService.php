<?php
/**
 * AuditPrivacyService - Subject Access and Controlled Redaction Workflow
 *
 * Implements:
 * - LOG-049: Privacy subject-access export and controlled pseudonymization workflow
 *            that reconciles DPA / data subject rights with immutable audit integrity.
 * - LOG-052: Auditing of privacy exports and subject redaction operations.
 *
 * ScholarAIMS Enterprise Architecture
 */

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/AuthenticationEventService.php';

final class AuditPrivacyService {
    public function __construct(
        private mysqli $conn,
        private ?AuditEventWriterInterface $auditService = null
    ) {
        $this->auditService = $this->auditService ?? new AuditEventService($this->conn);
    }

    /**
     * Controlled pseudonymization / masking of an actor or data subject under DPA/GDPR.
     * Preserves legally required audit history (append-only integrity) while removing
     * raw personal identifiers from snapshots and logging the action.
     */
    public static function buildSubjectPredicate(string $subjectType, int $institutionId, int $subjectId): array {
        $subjectType = strtolower(trim($subjectType));
        $subjStr = (string)$subjectId;
        $subjectRefType = $subjectType === 'student' ? 'student' : 'user';
        $subjectRef = AuditEventService::computeSubjectRef($institutionId, $subjectRefType, $subjectId);
        $where = "institution_id = ? AND " . (
            $subjectType === 'student'
                ? "(subject_ref = ? OR actor_student_id = ? OR (target_type = 'student' AND target_id = ?) OR (source_table = 'students' AND source_id = ?))"
                : "(subject_ref = ? OR actor_user_id = ? OR (target_type IN ('user', 'staff') AND target_id = ?) OR (source_table = 'users' AND source_id = ?))"
        );
        return [
            'where' => $where,
            'types' => 'isisi',
            'params' => [$institutionId, $subjectRef, $subjectId, $subjStr, $subjectId],
        ];
    }

    public static function buildAuthSubjectPredicate(string $subjectType, int $institutionId, int $subjectId): array {
        $subjectType = strtolower(trim($subjectType));
        $subjectRefType = $subjectType === 'student' ? 'student' : 'user';
        $subjectRef = AuditEventService::computeSubjectRef($institutionId, $subjectRefType, $subjectId);
        $where = "institution_id = ? AND (subject_ref = ? OR " . (
            $subjectType === 'student'
                ? "(student_id = ? OR (source_table = 'students' AND source_id = ?))"
                : "(user_id = ? OR (source_table = 'users' AND source_id = ?))"
        ) . ")";
        return [
            'where' => $where,
            'types' => 'isii',
            'params' => [$institutionId, $subjectRef, $subjectId, $subjectId],
        ];
    }

    public static function generateSubjectPseudonym(int $institutionId, string $subjectType, int $subjectId): array {
        $key = AuditEventService::getIntegrityKey();
        $salt = "institution:{$institutionId}:subject:{$subjectType}:{$subjectId}";
        $token = strtoupper(substr(hash_hmac('sha256', $salt, $key), 0, 12));

        return [
            'token' => $token,
            'actor_name' => "Redacted Subject [{$token}]",
            'masked_identifier' => "redacted-{$token}",
            'target_label' => "Redacted Target [{$token}]",
            'dpa_reference' => "DPA-REF-{$token}",
        ];
    }

    public static function scrubString(?string $str, array $identifiers, string $replacement): ?string {
        if ($str === null || $str === '') return $str;
        $result = $str;
        foreach ($identifiers as $idVal) {
            $idVal = trim((string)$idVal);
            if ($idVal === '' || strlen($idVal) < 2) continue;
            // Prevent accidental redaction of common boolean or categorical tokens
            if (in_array(strtolower($idVal), ['true', 'false', 'null', 'yes', 'no', 'active', 'inactive', 'student', 'user', 'staff', 'admin'], true)) {
                continue;
            }

            if (str_contains($idVal, '@')) {
                // Email address boundary
                $pattern = '/(?<![a-zA-Z0-9._%+-])' . preg_quote($idVal, '/') . '(?![a-zA-Z0-9._%+-])/iu';
            } elseif (ctype_digit($idVal)) {
                // Pure numeric ID: strictly non-digit boundaries so dates or larger numbers are untouched
                $pattern = '/(?<!\d)' . preg_quote($idVal, '/') . '(?!\d)/';
            } elseif (preg_match('/^\w+$/u', $idVal)) {
                // Pure alphanumeric word
                $pattern = '/\b' . preg_quote($idVal, '/') . '\b/iu';
            } else {
                // Multi-word or symbols (e.g. full names)
                $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($idVal, '/') . '(?![\p{L}\p{N}])/iu';
            }

            $result = (string)preg_replace($pattern, $replacement, $result);
        }
        return $result;
    }

    public static function scrubPayload(mixed $payload, array $identifiers, string $replacement): mixed {
        if ($payload === null) return null;
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))) {
                $scrubbed = self::scrubPayload($decoded, $identifiers, $replacement);
                return json_encode($scrubbed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            return self::scrubString($payload, $identifiers, $replacement);
        }
        if (is_array($payload)) {
            $out = [];
            foreach ($payload as $k => $v) {
                // Preserve keys intact (P1-11) - only scrub data values
                $out[$k] = self::scrubPayload($v, $identifiers, $replacement);
            }
            return $out;
        }
        return $payload;
    }

    /**
     * Preview matching audit events for a DPA subject access / redaction request.
     */
    public function previewSubjectRedaction(int $institutionId, string $subjectType, int $subjectId, bool $revealSensitive = false): array {
        if ($institutionId <= 0 || $subjectId <= 0) {
            return ['success' => false, 'error' => 'Invalid parameters provided.'];
        }

        $subjectType = strtolower(trim($subjectType));
        if (!in_array($subjectType, ['student', 'user', 'staff'], true)) {
            return ['success' => false, 'error' => 'Invalid subject type. Must be student, user, or staff.'];
        }

        $predicate = self::buildSubjectPredicate($subjectType, $institutionId, $subjectId);
        $stmt = $this->conn->prepare("SELECT id, institution_id, action_code, module, actor_category,
            target_type, target_id, target_label, summary, details, created_at
            FROM audit_events WHERE {$predicate['where']} ORDER BY id ASC");
        if (!$stmt) {
            return ['success' => false, 'error' => 'Failed to prepare preview query: ' . $this->conn->error];
        }
        $stmt->bind_param($predicate['types'], ...$predicate['params']);
        $stmt->execute();
        $auditRecords = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($auditRecords as &$ar) {
            $ar['event_source'] = 'audit_events';
        }
        unset($ar);

        // Also query authentication_events (P1-2)
        $authRecords = [];
        $hasAuthTable = (bool)($this->conn->query("SHOW TABLES LIKE 'authentication_events'")?->num_rows > 0);
        if ($hasAuthTable) {
            $authPredicate = self::buildAuthSubjectPredicate($subjectType, $institutionId, $subjectId);
            $aStmt = $this->conn->prepare("SELECT id, institution_id, event_type, authentication_stage, outcome,
                reason_code, actor_category, role_snapshot, identifier_masked, ip_address, user_agent, created_at
                FROM authentication_events WHERE {$authPredicate['where']} ORDER BY id ASC");
            if ($aStmt) {
                $aStmt->bind_param($authPredicate['types'], ...$authPredicate['params']);
                $aStmt->execute();
                $rawAuth = $aStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $aStmt->close();
                foreach ($rawAuth as $ra) {
                    $authRecords[] = [
                        'id' => (int)$ra['id'],
                        'institution_id' => (int)$ra['institution_id'],
                        'action_code' => (string)$ra['event_type'],
                        'module' => 'auth',
                        'actor_category' => (string)$ra['actor_category'],
                        'target_type' => $subjectType,
                        'target_id' => (string)$subjectId,
                        'target_label' => (string)$ra['identifier_masked'],
                        'summary' => "Authentication attempt: {$ra['event_type']} ({$ra['outcome']})",
                        'details' => "Stage: {$ra['authentication_stage']}, Reason: {$ra['reason_code']}",
                        'created_at' => (string)$ra['created_at'],
                        'event_source' => 'authentication_events',
                    ];
                }
            }
        }

        $allRecords = array_merge($auditRecords, $authRecords);

        if (!$revealSensitive && count($allRecords) > 0) {
            $allRecords = $this->maskSubjectRecords($allRecords, $institutionId, $subjectType, $subjectId);
            $auditCount = count($auditRecords);
            $auditRecords = array_slice($allRecords, 0, $auditCount);
            $authRecords = array_slice($allRecords, $auditCount);
        }

        return [
            'success' => true,
            'record_count' => count($allRecords),
            'records' => $allRecords,
            'record_ids' => array_column($auditRecords, 'id'),
            'audit_records' => $auditRecords,
            'auth_records' => $authRecords,
            'auth_record_ids' => array_column($authRecords, 'id'),
        ];
    }

    /**
     * Controlled pseudonymization / masking of an actor or data subject under DPA/GDPR.
     * Preserves legally required audit history (append-only integrity) while removing
     * raw personal identifiers from snapshots and logging the action.
     */
    public function executeSubjectRedaction(int $institutionId, string $subjectType, int $subjectId, int $operatorUserId, string $legalBasis): array {
        if ($institutionId <= 0 || $subjectId <= 0 || $operatorUserId <= 0) {
            return ['success' => false, 'error' => 'Invalid parameters provided.'];
        }

        $subjectType = strtolower(trim($subjectType));
        if (!in_array($subjectType, ['student', 'user', 'staff'], true)) {
            return ['success' => false, 'error' => 'Invalid subject type. Must be student, user, or staff.'];
        }

        $pseudo = self::generateSubjectPseudonym($institutionId, $subjectType, $subjectId);
        $subjStr = (string)$subjectId;
        $predicate = self::buildSubjectPredicate($subjectType, $institutionId, $subjectId);
        $subjectRefType = $subjectType === 'student' ? 'student' : 'user';
        $subjectRef = AuditEventService::computeSubjectRef($institutionId, $subjectRefType, $subjectId);

        // Fetch subject identifiers to redact from details/summaries (active DB records + immutable snapshots)
        $identifiersToScrub = $this->collectSubjectIdentifiers($institutionId, $subjectType, $subjectId);

        $hasVersionCol = (bool)($this->conn->query("SHOW COLUMNS FROM audit_events LIKE 'integrity_version'")?->num_rows > 0);

        $this->conn->begin_transaction();
        try {
            $hasSubjRef = (bool)($this->conn->query("SHOW COLUMNS FROM audit_events LIKE 'subject_ref'")?->num_rows > 0);
            $subjRefField = $hasSubjRef ? 'subject_ref' : 'NULL AS subject_ref';
            $selectStmt = $this->conn->prepare("SELECT id, institution_id, actor_category, actor_user_id, actor_student_id,
                {$subjRefField},
                actor_name_snapshot, actor_identifier_snapshot, actor_identifier_masked, actor_role_snapshot,
                action_code, module, target_type, target_id, target_label, outcome, severity, retention_class,
                summary, details, changes_json, metadata_json, ip_address, user_agent, request_id,
                idempotency_key, source_table, source_id, created_at, integrity_hash, integrity_version
                FROM audit_events WHERE {$predicate['where']} FOR UPDATE");
            if (!$selectStmt) throw new RuntimeException("Failed to prepare audit query: " . $this->conn->error);
            $selectStmt->bind_param($predicate['types'], ...$predicate['params']);
            $selectStmt->execute();
            $records = $selectStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $selectStmt->close();

            $redactedIds = [];
            $totalFound = count($records);

            if ($totalFound > 0) {
                $verSql = $hasVersionCol ? ", integrity_version = 'v4'" : "";
                $updStmt = $this->conn->prepare("UPDATE audit_events
                    SET actor_user_id = ?,
                        actor_student_id = ?,
                        actor_name_snapshot = ?,
                        actor_identifier_snapshot = ?,
                        actor_identifier_masked = ?,
                        target_id = ?,
                        target_label = ?,
                        source_id = ?,
                        summary = ?,
                        details = ?,
                        changes_json = ?,
                        metadata_json = ?,
                        ip_address = ?,
                        user_agent = ?,
                        integrity_hash = ?
                        {$verSql}
                    WHERE id = ? AND institution_id = ?");
                if (!$updStmt) throw new RuntimeException("Failed to prepare redaction update: " . $this->conn->error);

                $manifestStmt = $this->conn->prepare("INSERT INTO audit_redaction_manifest
                    (institution_id, event_table, event_id, dpa_reference, operator_user_id, before_hash, after_hash, reason)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$manifestStmt) throw new RuntimeException("Failed to prepare manifest statement: " . $this->conn->error);
                $auditTableStr = 'audit_events';

                foreach ($records as $row) {
                    $rowId = (int)$row['id'];
                    $redactedIds[] = $rowId;
                    $beforeHash = (string)($row['integrity_hash'] ?? '');

                    $rowSubjectRef = (string)($row['subject_ref'] ?? '');
                    $isTarget = ($subjectType === 'student' && ($row['target_type'] ?? '') === 'student' && (string)($row['target_id'] ?? '') === $subjStr)
                        || ($subjectType !== 'student' && in_array($row['target_type'] ?? '', ['user', 'staff'], true) && (string)($row['target_id'] ?? '') === $subjStr);

                    $isSource = ($subjectType === 'student' && ($row['source_table'] ?? '') === 'students' && (int)($row['source_id'] ?? 0) === $subjectId)
                        || ($subjectType !== 'student' && ($row['source_table'] ?? '') === 'users' && (int)($row['source_id'] ?? 0) === $subjectId);

                    $actorCategory = strtolower((string)($row['actor_category'] ?? ''));
                    $referenceCanIdentifyActor = $subjectType === 'student'
                        ? $actorCategory === 'student'
                        : in_array($actorCategory, ['admin', 'staff', 'user'], true);
                    $isActor = ($subjectType === 'student' && (int)($row['actor_student_id'] ?? 0) === $subjectId)
                        || ($subjectType !== 'student' && (int)($row['actor_user_id'] ?? 0) === $subjectId)
                        || ($rowSubjectRef !== '' && $referenceCanIdentifyActor && hash_equals($subjectRef, $rowSubjectRef));

                    $actorUserId = isset($row['actor_user_id']) ? (int)$row['actor_user_id'] : null;
                    $actorStudentId = isset($row['actor_student_id']) ? (int)$row['actor_student_id'] : null;
                    $actorName = (string)($row['actor_name_snapshot'] ?? '');
                    $actorIdSnapshot = $row['actor_identifier_snapshot'] ?? null;
                    $actorIdMasked = (string)($row['actor_identifier_masked'] ?? '');
                    $ip = (string)($row['ip_address'] ?? '0.0.0.0');
                    $userAgent = (string)($row['user_agent'] ?? 'Unknown');

                    $targetType = (string)($row['target_type'] ?? '');
                    $targetId = $row['target_id'] ?? null;
                    $targetLabel = $row['target_label'] ?? null;
                    $sourceTable = $row['source_table'] ?? null;
                    $sourceId = isset($row['source_id']) ? (int)$row['source_id'] : null;

                    if ($isActor) {
                        // Subject was the actor: remove personal identity
                        $actorUserId = null;
                        $actorStudentId = null;
                        $actorName = $pseudo['actor_name'];
                        $actorIdSnapshot = null;
                        $actorIdMasked = $pseudo['masked_identifier'];
                        $ip = '0.0.0.0';
                        $userAgent = 'Redacted (DPA)';
                        $summary = "Activity record de-identified under DPA ({$pseudo['dpa_reference']})";
                        $details = "Personal content redacted pursuant to DPA subject erasure right";
                        $changesJson = json_encode(['dpa_redacted' => true, 'dpa_reference' => $pseudo['dpa_reference']]);
                        $metadataJson = json_encode([
                            'dpa_redacted' => true,
                            'dpa_reference' => $pseudo['dpa_reference'],
                            'redacted_by_user_id' => $operatorUserId,
                            'redacted_at' => gmdate('Y-m-d H:i:s'),
                            'legal_basis' => $legalBasis,
                        ]);
                    } else {
                        // Subject was NOT actor (e.g. administrator performed action on student as target):
                        // Preserve administrator evidence and accountability!
                        $summary = self::scrubString($row['summary'] ?? '', $identifiersToScrub, "[Redacted Subject]");
                        $details = self::scrubString($row['details'] ?? '', $identifiersToScrub, "[Redacted Subject]");
                        $changesJson = self::scrubPayload($row['changes_json'], $identifiersToScrub, "[Redacted Subject]");
                        $metadataJson = self::scrubPayload($row['metadata_json'], $identifiersToScrub, "[Redacted Subject]");
                    }

                    if ($isTarget) {
                        $targetId = '0';
                        $targetLabel = $pseudo['target_label'];
                    }

                    if ($isSource) {
                        $sourceId = null;
                    }

                    $hashFields = [
                        'institution_id' => (int)$row['institution_id'],
                        'actor_category' => (string)($row['actor_category'] ?? ''),
                        'actor_user_id' => $actorUserId,
                        'actor_student_id' => $actorStudentId,
                        'subject_ref' => $row['subject_ref'] ?? null,
                        'actor_name_snapshot' => $actorName,
                        'actor_identifier_snapshot' => $actorIdSnapshot,
                        'actor_identifier_masked' => $actorIdMasked,
                        'actor_role_snapshot' => (string)($row['actor_role_snapshot'] ?? ''),
                        'action_code' => (string)$row['action_code'],
                        'module' => (string)$row['module'],
                        'target_type' => $targetType,
                        'target_id' => $targetId,
                        'target_label' => $targetLabel,
                        'outcome' => (string)($row['outcome'] ?? ''),
                        'severity' => (string)($row['severity'] ?? ''),
                        'retention_class' => (string)($row['retention_class'] ?? ''),
                        'summary' => $summary,
                        'details' => $details,
                        'changes_json' => $changesJson,
                        'metadata_json' => $metadataJson,
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                        'request_id' => (string)($row['request_id'] ?? ''),
                        'idempotency_key' => $row['idempotency_key'] ?? null,
                        'source_table' => $sourceTable,
                        'source_id' => $sourceId,
                        'created_at' => (string)$row['created_at'],
                    ];
                    $newHash = AuditEventService::computeIntegrityHash($hashFields, null, 'v4');

                    $updStmt->bind_param(
                        'iisssssisssssssii',
                        $actorUserId,
                        $actorStudentId,
                        $actorName,
                        $actorIdSnapshot,
                        $actorIdMasked,
                        $targetId,
                        $targetLabel,
                        $sourceId,
                        $summary,
                        $details,
                        $changesJson,
                        $metadataJson,
                        $ip,
                        $userAgent,
                        $newHash,
                        $rowId,
                        $institutionId
                    );
                    if (!$updStmt->execute()) {
                        throw new RuntimeException("Failed to update redacted row #{$rowId}: " . $updStmt->error);
                    }

                    $manifestStmt->bind_param('isisssss', $institutionId, $auditTableStr, $rowId, $pseudo['dpa_reference'], $operatorUserId, $beforeHash, $newHash, $legalBasis);
                    $manifestStmt->execute();
                }
                $updStmt->close();
                $manifestStmt->close();
            }

            // Also redact matching authentication_events (P1-2, P1-10)
            $authTableStr = 'authentication_events';
            $hasAuthTable = (bool)($this->conn->query("SHOW TABLES LIKE 'authentication_events'")?->num_rows > 0);
            $redactedAuthIds = [];
            $authTotalFound = 0;
            if ($hasAuthTable) {
                $authPredicate = self::buildAuthSubjectPredicate($subjectType, $institutionId, $subjectId);
                $hasAuthSubjRef = (bool)($this->conn->query("SHOW COLUMNS FROM authentication_events LIKE 'subject_ref'")?->num_rows > 0);
                $authSubjRefField = $hasAuthSubjRef ? 'subject_ref' : 'NULL AS subject_ref';
                $authSel = $this->conn->prepare("SELECT id, institution_id, scope, actor_category, user_id, student_id,
                    {$authSubjRefField},
                    role_snapshot, identifier_masked, identifier_snapshot, identifier_hash, event_type, authentication_stage,
                    outcome, reason_code, ip_address, user_agent, session_hash, request_id, expires_at, source_table, source_id,
                    created_at, integrity_hash, integrity_version
                    FROM authentication_events WHERE {$authPredicate['where']} FOR UPDATE");
                if ($authSel) {
                    $authSel->bind_param($authPredicate['types'], ...$authPredicate['params']);
                    $authSel->execute();
                    $authRows = $authSel->get_result()->fetch_all(MYSQLI_ASSOC);
                    $authSel->close();
                    $authTotalFound = count($authRows);

                    if ($authTotalFound > 0) {
                        $authUpd = $this->conn->prepare("UPDATE authentication_events
                            SET user_id = ?,
                                student_id = ?,
                                identifier_masked = ?,
                                identifier_snapshot = NULL,
                                identifier_hash = ?,
                                ip_address = '0.0.0.0',
                                user_agent = 'Redacted (DPA)',
                                session_hash = NULL,
                                request_id = 'redacted',
                                integrity_hash = ?,
                                integrity_version = 'v4'
                            WHERE id = ? AND institution_id = ?");
                        if (!$authUpd) throw new RuntimeException("Failed to prepare auth redaction update: " . $this->conn->error);

                        $manifestAuthStmt = $this->conn->prepare("INSERT INTO audit_redaction_manifest
                            (institution_id, event_table, event_id, dpa_reference, operator_user_id, before_hash, after_hash, reason)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        if (!$manifestAuthStmt) throw new RuntimeException("Failed to prepare auth manifest: " . $this->conn->error);

                        foreach ($authRows as $aRow) {
                            $aRowId = (int)$aRow['id'];
                            $redactedAuthIds[] = $aRowId;
                            $beforeAuthHash = (string)($aRow['integrity_hash'] ?? '');

                            $authUserId = ($subjectType === 'student') ? (isset($aRow['user_id']) ? (int)$aRow['user_id'] : null) : null;
                            $authStudentId = ($subjectType === 'student') ? null : (isset($aRow['student_id']) ? (int)$aRow['student_id'] : null);
                            $authIdMasked = $pseudo['masked_identifier'];
                            $authIdHash = AuthenticationEventService::computeIdentifierHash($pseudo['masked_identifier']);

                            $authHashFields = [
                                'institution_id' => (int)$aRow['institution_id'],
                                'scope' => (string)($aRow['scope'] ?? 'platform_unresolved'),
                                'actor_category' => (string)($aRow['actor_category'] ?? 'unknown'),
                                'user_id' => $authUserId,
                                'student_id' => $authStudentId,
                                'subject_ref' => $aRow['subject_ref'] ?? null,
                                'role_snapshot' => isset($aRow['role_snapshot']) ? (string)$aRow['role_snapshot'] : null,
                                'identifier_masked' => $authIdMasked,
                                'identifier_snapshot' => null,
                                'identifier_hash' => $authIdHash,
                                'event_type' => (string)($aRow['event_type'] ?? ''),
                                'authentication_stage' => (string)($aRow['authentication_stage'] ?? ''),
                                'outcome' => (string)($aRow['outcome'] ?? ''),
                                'reason_code' => (string)($aRow['reason_code'] ?? ''),
                                'ip_address' => '0.0.0.0',
                                'user_agent' => 'Redacted (DPA)',
                                'session_hash' => null,
                                'request_id' => 'redacted',
                                'expires_at' => isset($aRow['expires_at']) ? (string)$aRow['expires_at'] : null,
                                'source_table' => isset($aRow['source_table']) ? (string)$aRow['source_table'] : null,
                                'source_id' => isset($aRow['source_id']) ? (int)$aRow['source_id'] : null,
                                'created_at' => (string)($aRow['created_at'] ?? ''),
                            ];
                            $newAuthHash = AuthenticationEventService::computeIntegrityHash($authHashFields, null, 'v4');

                            $authUpd->bind_param('iisssii', $authUserId, $authStudentId, $authIdMasked, $authIdHash, $newAuthHash, $aRowId, $institutionId);
                            if (!$authUpd->execute()) {
                                throw new RuntimeException("Failed to update redacted auth row #{$aRowId}: " . $authUpd->error);
                            }

                            $manifestAuthStmt->bind_param('isisssss', $institutionId, $authTableStr, $aRowId, $pseudo['dpa_reference'], $operatorUserId, $beforeAuthHash, $newAuthHash, $legalBasis);
                            $manifestAuthStmt->execute();
                        }
                        $authUpd->close();
                        $manifestAuthStmt->close();
                    }
                }
            }

            $totalRedactedCount = $totalFound + $authTotalFound;

            // Record canonical PRIVACY_REDACTION_EXECUTED audit event WITHOUT raw subject ID
            $recorded = $this->auditService->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $operatorUserId,
                'action_code' => 'PRIVACY_REDACTION_EXECUTED',
                'module' => 'security',
                'target_type' => 'privacy',
                'target_id' => "{$subjectType}:{$pseudo['token']}",
                'severity' => 'critical',
                'retention_class' => 'critical',
                'summary' => "DPA privacy redaction executed for {$subjectType} subject [{$pseudo['token']}] ({$totalRedactedCount} records de-identified)",
                'details' => "Legal basis: " . substr(trim($legalBasis), 0, 500),
                'changes' => [
                    'subject_type' => $subjectType,
                    'dpa_reference' => $pseudo['dpa_reference'],
                    'redacted_event_ids' => $redactedIds,
                    'redacted_auth_ids' => $redactedAuthIds,
                    'records_pseudonymized' => $totalRedactedCount,
                    'audit_records_redacted' => $totalFound,
                    'auth_records_redacted' => $authTotalFound,
                    'legal_basis' => $legalBasis,
                ],
            ]);

            if (!$recorded) {
                throw new RuntimeException("Failed to record canonical PRIVACY_REDACTION_EXECUTED audit event.");
            }
            if ($totalFound > 0) {
                $ledgerService = new AuditEventService($this->conn);
                if (!$ledgerService->resetLedgerAfterRetention($institutionId)) {
                    throw new RuntimeException('Failed to re-establish the audit ledger after authorized privacy redaction.');
                }
            }

            $this->conn->commit();
            return [
                'success' => true,
                'records_redacted' => $totalRedactedCount,
                'audit_records_redacted' => $totalFound,
                'auth_records_redacted' => $authTotalFound,
                'subject_type' => $subjectType,
                'dpa_reference' => $pseudo['dpa_reference'],
                'pseudonym_token' => $pseudo['token'],
                'redacted_event_ids' => $redactedIds,
                'redacted_auth_ids' => $redactedAuthIds,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Export data subject access records and audit the export operation.
     */
    public function exportSubjectData(int $institutionId, string $subjectType, int $subjectId, int $operatorUserId, string $purpose, bool $revealSensitive = false): array {
        if ($institutionId <= 0 || $subjectId <= 0 || $operatorUserId <= 0) {
            return ['success' => false, 'error' => 'Invalid parameters provided.'];
        }

        $subjectType = strtolower(trim($subjectType));
        if (!in_array($subjectType, ['student', 'user', 'staff'], true)) {
            return ['success' => false, 'error' => 'Invalid subject type.'];
        }

        $predicate = self::buildSubjectPredicate($subjectType, $institutionId, $subjectId);
        $stmt = $this->conn->prepare("SELECT id, action_code, module, actor_category, target_type, target_id, target_label, outcome, severity, summary, details, created_at
            FROM audit_events WHERE {$predicate['where']} ORDER BY id ASC");
        if (!$stmt) {
            return ['success' => false, 'error' => 'Failed to prepare query: ' . $this->conn->error];
        }
        $stmt->bind_param($predicate['types'], ...$predicate['params']);
        $stmt->execute();
        $auditRecords = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($auditRecords as &$ar) {
            $ar['event_source'] = 'audit_events';
        }
        unset($ar);

        // Also query authentication_events (P1-2)
        $authRecords = [];
        $hasAuthTable = (bool)($this->conn->query("SHOW TABLES LIKE 'authentication_events'")?->num_rows > 0);
        if ($hasAuthTable) {
            $authPredicate = self::buildAuthSubjectPredicate($subjectType, $institutionId, $subjectId);
            $aStmt = $this->conn->prepare("SELECT id, institution_id, event_type, authentication_stage, outcome,
                reason_code, actor_category, role_snapshot, identifier_masked, ip_address, user_agent, created_at
                FROM authentication_events WHERE {$authPredicate['where']} ORDER BY id ASC");
            if ($aStmt) {
                $aStmt->bind_param($authPredicate['types'], ...$authPredicate['params']);
                $aStmt->execute();
                $rawAuth = $aStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $aStmt->close();
                foreach ($rawAuth as $ra) {
                    $authRecords[] = [
                        'id' => (int)$ra['id'],
                        'action_code' => (string)$ra['event_type'],
                        'module' => 'auth',
                        'actor_category' => (string)$ra['actor_category'],
                        'target_type' => $subjectType,
                        'target_id' => (string)$subjectId,
                        'target_label' => (string)$ra['identifier_masked'],
                        'outcome' => (string)$ra['outcome'],
                        'severity' => 'notice',
                        'summary' => "Authentication attempt: {$ra['event_type']} ({$ra['outcome']})",
                        'details' => "Stage: {$ra['authentication_stage']}, Reason: {$ra['reason_code']}",
                        'created_at' => (string)$ra['created_at'],
                        'event_source' => 'authentication_events',
                    ];
                }
            }
        }

        $allRecords = array_merge($auditRecords, $authRecords);

        // Audit the export itself - must fail closed
        $pseudo = self::generateSubjectPseudonym($institutionId, $subjectType, $subjectId);
        $recorded = $this->auditService->record([
            'institution_id' => $institutionId,
            'actor_user_id' => $operatorUserId,
            'action_code' => 'PRIVACY_SUBJECT_ACCESS_EXPORTED',
            'module' => 'security',
            'target_type' => 'privacy',
            'target_id' => "{$subjectType}:{$pseudo['token']}",
            'severity' => 'notice',
            'retention_class' => 'critical',
            'summary' => "Subject access report exported for {$subjectType} subject [{$pseudo['token']}] (" . count($allRecords) . " records)",
            'details' => "Purpose: " . substr(trim($purpose), 0, 500),
            'metadata' => [
                'record_count' => count($allRecords),
                'audit_count' => count($auditRecords),
                'auth_count' => count($authRecords),
                'purpose' => $purpose,
                'dpa_reference' => $pseudo['dpa_reference'],
            ],
        ]);

        if (!$recorded) {
            return ['success' => false, 'error' => 'Failed to record canonical privacy audit event for subject access export.'];
        }

        if (!$revealSensitive && count($allRecords) > 0) {
            $allRecords = $this->maskSubjectRecords($allRecords, $institutionId, $subjectType, $subjectId);
        }

        return [
            'success' => true,
            'record_count' => count($allRecords),
            'records' => $allRecords,
            'dpa_reference' => $pseudo['dpa_reference'],
        ];
    }

    /**
     * Collect all known personal identifiers for a subject from current tables
     * as well as immutable audit event snapshots (ensuring resilience if the
     * record has already been deleted or is incomplete).
     */
    private function collectSubjectIdentifiers(int $institutionId, string $subjectType, int $subjectId, array $records = []): array {
        $subjStr = (string)$subjectId;
        $identifiers = [$subjStr];

        // 1. Fetch from active student/user table if record still exists
        if ($subjectType === 'student') {
            $sInfo = $this->conn->prepare("SELECT name, email, roll_no, username FROM students WHERE institution_id = ? AND id = ? LIMIT 1");
            if ($sInfo) {
                $sInfo->bind_param('ii', $institutionId, $subjectId);
                $sInfo->execute();
                $sRow = $sInfo->get_result()->fetch_assoc();
                $sInfo->close();
                if ($sRow) {
                    if (!empty($sRow['name'])) $identifiers[] = trim((string)$sRow['name']);
                    if (!empty($sRow['email'])) $identifiers[] = trim((string)$sRow['email']);
                    if (!empty($sRow['roll_no'])) $identifiers[] = trim((string)$sRow['roll_no']);
                    if (!empty($sRow['username'])) $identifiers[] = trim((string)$sRow['username']);
                }
            }
        } else {
            $uInfo = $this->conn->prepare("SELECT name, email, username FROM users WHERE institution_id = ? AND id = ? LIMIT 1");
            if ($uInfo) {
                $uInfo->bind_param('ii', $institutionId, $subjectId);
                $uInfo->execute();
                $uRow = $uInfo->get_result()->fetch_assoc();
                $uInfo->close();
                if ($uRow) {
                    if (!empty($uRow['name'])) $identifiers[] = trim((string)$uRow['name']);
                    if (!empty($uRow['email'])) $identifiers[] = trim((string)$uRow['email']);
                    if (!empty($uRow['username'])) $identifiers[] = trim((string)$uRow['username']);
                }
            }
        }

        // 2. Derive subject identifiers from immutable event snapshots in case the record is deleted
        if ($subjectType === 'student') {
            // When student was actor
            $snapStmt = $this->conn->prepare("SELECT DISTINCT actor_name_snapshot, actor_identifier_snapshot
                FROM audit_events
                WHERE institution_id = ? AND actor_student_id = ? AND actor_category = 'student'");
            if ($snapStmt) {
                $snapStmt->bind_param('ii', $institutionId, $subjectId);
                $snapStmt->execute();
                $res = $snapStmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['actor_name_snapshot'])) $identifiers[] = trim((string)$row['actor_name_snapshot']);
                    if (!empty($row['actor_identifier_snapshot'])) $identifiers[] = trim((string)$row['actor_identifier_snapshot']);
                }
                $snapStmt->close();
            }
            // When student was target (target_label is student's name)
            $targetSnap = $this->conn->prepare("SELECT DISTINCT target_label
                FROM audit_events
                WHERE institution_id = ? AND target_type = 'student' AND target_id = ?");
            if ($targetSnap) {
                $targetSnap->bind_param('is', $institutionId, $subjStr);
                $targetSnap->execute();
                $res = $targetSnap->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['target_label'])) $identifiers[] = trim((string)$row['target_label']);
                }
                $targetSnap->close();
            }
        } else {
            // When user was actor
            $snapStmt = $this->conn->prepare("SELECT DISTINCT actor_name_snapshot, actor_identifier_snapshot
                FROM audit_events
                WHERE institution_id = ? AND actor_user_id = ? AND actor_category IN ('user', 'staff', 'admin')");
            if ($snapStmt) {
                $snapStmt->bind_param('ii', $institutionId, $subjectId);
                $snapStmt->execute();
                $res = $snapStmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['actor_name_snapshot'])) $identifiers[] = trim((string)$row['actor_name_snapshot']);
                    if (!empty($row['actor_identifier_snapshot'])) $identifiers[] = trim((string)$row['actor_identifier_snapshot']);
                }
                $snapStmt->close();
            }
            // When user was target
            $targetSnap = $this->conn->prepare("SELECT DISTINCT target_label
                FROM audit_events
                WHERE institution_id = ? AND target_type IN ('user', 'staff') AND target_id = ?");
            if ($targetSnap) {
                $targetSnap->bind_param('is', $institutionId, $subjStr);
                $targetSnap->execute();
                $res = $targetSnap->get_result();
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row['target_label'])) $identifiers[] = trim((string)$row['target_label']);
                }
                $targetSnap->close();
            }
        }

        // 3. Inspect authentication_events snapshots
        $hasAuthTable = (bool)($this->conn->query("SHOW TABLES LIKE 'authentication_events'")?->num_rows > 0);
        if ($hasAuthTable) {
            $authSnap = $this->conn->prepare("SELECT DISTINCT identifier_snapshot, identifier_masked
                FROM authentication_events
                WHERE institution_id = ? AND " . ($subjectType === 'student' ? 'student_id = ?' : 'user_id = ?'));
            if ($authSnap) {
                $authSnap->bind_param('ii', $institutionId, $subjectId);
                $authSnap->execute();
                $aRes = $authSnap->get_result();
                while ($aRow = $aRes->fetch_assoc()) {
                    if (!empty($aRow['identifier_snapshot'])) $identifiers[] = trim((string)$aRow['identifier_snapshot']);
                    if (!empty($aRow['identifier_masked'])) $identifiers[] = trim((string)$aRow['identifier_masked']);
                }
                $authSnap->close();
            }
        }

        // 4. Inspect in-memory records passed in
        foreach ($records as $r) {
            if (($r['target_type'] ?? '') === $subjectType && (string)($r['target_id'] ?? '') === $subjStr && !empty($r['target_label']) && $r['target_label'] !== '[Masked]') {
                $identifiers[] = trim((string)$r['target_label']);
            }
            if ($subjectType === 'student' && ($r['actor_category'] ?? '') === 'student' && (int)($r['actor_student_id'] ?? 0) === $subjectId) {
                if (!empty($r['actor_name_snapshot'])) $identifiers[] = trim((string)$r['actor_name_snapshot']);
                if (!empty($r['actor_identifier_snapshot'])) $identifiers[] = trim((string)$r['actor_identifier_snapshot']);
            } elseif ($subjectType !== 'student' && (int)($r['actor_user_id'] ?? 0) === $subjectId) {
                if (!empty($r['actor_name_snapshot'])) $identifiers[] = trim((string)$r['actor_name_snapshot']);
                if (!empty($r['actor_identifier_snapshot'])) $identifiers[] = trim((string)$r['actor_identifier_snapshot']);
            }
        }

        return array_values(array_unique(array_filter($identifiers, static fn($v) => strlen(trim((string)$v)) >= 2)));
    }

    private function maskSubjectRecords(array $records, int $institutionId, string $subjectType, int $subjectId): array {
        $identifiersToScrub = $this->collectSubjectIdentifiers($institutionId, $subjectType, $subjectId, $records);

        foreach ($records as &$rec) {
            if (isset($rec['target_id']) && $rec['target_id'] !== null && $rec['target_id'] !== '') {
                $rec['target_id'] = '[Masked]';
            }
            if (isset($rec['target_label']) && $rec['target_label'] !== null && $rec['target_label'] !== '') {
                $rec['target_label'] = '[Masked]';
            }
            if (isset($rec['actor_name_snapshot']) && $rec['actor_name_snapshot'] !== null && $rec['actor_name_snapshot'] !== '') {
                $rec['actor_name_snapshot'] = '[Masked]';
            }
            if (isset($rec['actor_identifier_snapshot']) && $rec['actor_identifier_snapshot'] !== null && $rec['actor_identifier_snapshot'] !== '') {
                $rec['actor_identifier_snapshot'] = '[Masked]';
            }
            if (isset($rec['summary']) && $rec['summary'] !== null && $rec['summary'] !== '') {
                // Redact complete summary for non-sensitive responses to guarantee zero personal data leakage (e.g. for deleted subjects or summaries containing CNIC, phone, etc.)
                $rec['summary'] = '[Summary redacted - requires audit_sensitive permission]';
            }
            if (isset($rec['details']) && $rec['details'] !== null && $rec['details'] !== '') {
                $rec['details'] = 'Redacted (requires audit_sensitive permission)';
            }
        }
        unset($rec);

        return $records;
    }
}
