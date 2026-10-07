<?php

require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/AuditActionRegistry.php';

final class AuditService {
    public static function getStats(mysqli $conn, int $institutionId): array {
        $stats = ['admin_today' => 0, 'activity_today' => 0, 'student_today' => 0, 'logins_today' => 0, 'login_failures' => 0, 'source_available' => true];
        $localTz = new DateTimeZone(date_default_timezone_get() ?: 'UTC');
        $utcTz = new DateTimeZone('UTC');
        $todayStart = (new DateTimeImmutable('today', $localTz))->setTimezone($utcTz)->format('Y-m-d H:i:s');
        $todayEnd = (new DateTimeImmutable('tomorrow', $localTz))->setTimezone($utcTz)->format('Y-m-d H:i:s');

        try {
            $stmt = $conn->prepare("SELECT
            SUM(actor_category = 'admin') AS admin_today,
            SUM(actor_category = 'staff') AS activity_today,
            SUM(actor_category = 'student') AS student_today
            FROM audit_events
            WHERE institution_id = ? AND created_at >= ? AND created_at < ?");
            if (!$stmt) throw new RuntimeException('Audit statistics source is unavailable.');
            $stmt->bind_param('iss', $institutionId, $todayStart, $todayEnd);
            $stmt->execute();
            $stats = array_merge($stats, array_map('intval', $stmt->get_result()->fetch_assoc() ?: []));
            $stmt->close();
        } catch (Throwable) {
            $stats['source_available'] = false;
        }

        try {
            $stmt = $conn->prepare("SELECT
            SUM(event_type = 'login_success') AS logins_today,
            SUM(outcome IN ('failure', 'blocked')) AS login_failures
            FROM authentication_events
            WHERE institution_id = ? AND created_at >= ? AND created_at < ?");
            if (!$stmt) throw new RuntimeException('Authentication statistics source is unavailable.');
            $stmt->bind_param('iss', $institutionId, $todayStart, $todayEnd);
            $stmt->execute();
            $stats = array_merge($stats, array_map('intval', $stmt->get_result()->fetch_assoc() ?: []));
            $stmt->close();
        } catch (Throwable) {
            $stats['source_available'] = false;
        }
        try {
            $stats['writer_health'] = (new AuditEventService($conn))->writerHealth($institutionId);
        } catch (Throwable) {
            $stats['writer_health'] = ['healthy' => false, 'open_failures' => 0, 'last_failed_at' => null];
            $stats['source_available'] = false;
        }
        return $stats;
    }

    public static function getAuditData(
        mysqli $conn,
        int $institutionId,
        string $tab = 'admin',
        string $search = '',
        string $actionFilter = '',
        int $page = 1,
        int $limit = 20,
        string $actorFilter = '',
        bool $includePlatformUnknown = false,
        bool $revealSensitive = false,
        array $filters = [],
        int $maxLimit = 100,
        array $cursor = [],
        bool $useCursor = false
    ): array {
        if (!in_array($tab, ['all', 'admin', 'activity', 'student', 'login'], true)) $tab = 'admin';
        $page = max(1, $page);
        $maxLimit = max(5, min(5000, $maxLimit));
        $limit = max(5, min($maxLimit, $limit));
        $availableActions = [];
        $availableModules = [];
        $availableActionGroups = [];
        $sourceAvailable = true;
        $validatedFilters = self::validateFilters($filters);
        $validatedCursor = self::validateCursor($cursor);

        if ($tab === 'login') {
            if (!in_array($actorFilter, ['', 'users', 'students', 'unknown'], true)) $actorFilter = '';
            $from = $includePlatformUnknown
                ? "FROM authentication_events ae WHERE (ae.institution_id = ? OR (ae.institution_id IS NULL AND ae.scope = 'platform_unresolved'))"
                : 'FROM authentication_events ae WHERE ae.institution_id = ?';
            $params = [$institutionId];
            $types = 'i';
            if ($actorFilter === 'students') $from .= " AND ae.actor_category = 'student'";
            if ($actorFilter === 'users') $from .= " AND ae.actor_category = 'user_admin'";
            if ($actorFilter === 'unknown') $from .= " AND ae.actor_category = 'unknown'";
            self::applyCommonFilters($from, $types, $params, $validatedFilters, true);
            $identifierColumn = $revealSensitive
                ? 'COALESCE(ae.identifier_snapshot, ae.identifier_masked)'
                : 'ae.identifier_masked';
            if ($search !== '') {
                $term = "%$search%";
                $from .= " AND ({$identifierColumn} LIKE ? OR ae.ip_address LIKE ? OR ae.reason_code LIKE ? OR ae.event_type LIKE ?)";
                array_push($params, $term, $term, $term, $term);
                $types .= 'ssss';
            }
            $availableActions = ['success', 'failure', 'blocked', 'expired', 'revoked'];
            $availableActionGroups = ['Authentication outcomes' => $availableActions];
            if ($actionFilter !== '' && in_array($actionFilter, $availableActions, true)) {
                $from .= ' AND ae.outcome = ?';
                $params[] = $actionFilter;
                $types .= 's';
            }
            $count = self::countRows($conn, $from, $types, $params);
            $sourceAvailable = $count !== null;
            $total = $count ?? 0;
            $totalPages = max(1, (int)ceil($total / $limit));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * $limit;
            $selectColumns = "ae.id, 'authentication' AS _event_source, {$identifierColumn} AS actor_identifier,
                CASE WHEN ae.actor_category = 'student' THEN 'Student'
                     WHEN ae.actor_category = 'unknown' THEN 'Unknown account'
                     ELSE 'User or administrator' END AS actor_name_snapshot,
                ae.role_snapshot AS actor_role_snapshot, ae.outcome AS action_code,
                CONCAT(REPLACE(ae.event_type, '_', ' '), ' / ', REPLACE(ae.reason_code, '_', ' ')) AS details,
                ae.actor_category, ae.event_type, ae.authentication_stage, ae.outcome, ae.reason_code,
                ae.ip_address, ae.user_agent, ae.request_id, ae.created_at";
        } elseif ($tab === 'all') {
            $actorFilter = '';
            $auditIdentifier = $revealSensitive
                ? 'COALESCE(a.actor_identifier_snapshot, a.actor_identifier_masked)'
                : 'a.actor_identifier_masked';
            $authIdentifier = $revealSensitive
                ? 'COALESCE(h.identifier_snapshot, h.identifier_masked)'
                : 'h.identifier_masked';
            $auditCategories = $includePlatformUnknown
                ? "('admin', 'staff', 'student', 'system', 'unknown', 'anonymous')"
                : "('admin', 'staff', 'student')";
            $authScope = $includePlatformUnknown
                ? "(h.institution_id = ? OR (h.institution_id IS NULL AND h.scope = 'platform_unresolved'))"
                : 'h.institution_id = ?';
            $from = "FROM (
                SELECT (a.id * 2) AS sort_id, a.id, 'audit' COLLATE utf8mb4_unicode_ci AS _event_source,
                    a.actor_name_snapshot, {$auditIdentifier} AS actor_identifier,
                    a.actor_category, a.actor_role_snapshot, a.action_code, a.module,
                    a.target_type, a.target_id, a.target_label, a.outcome, a.severity,
                    a.summary, a.details, a.changes_json, a.metadata_json,
                    a.ip_address, a.user_agent, a.request_id, a.created_at,
                    NULL AS event_type, NULL AS authentication_stage, NULL AS reason_code
                FROM audit_events a
                WHERE a.institution_id = ? AND a.actor_category IN {$auditCategories}
                UNION ALL
                SELECT (h.id * 2 + 1) AS sort_id, h.id, 'authentication' COLLATE utf8mb4_unicode_ci AS _event_source,
                    (CASE WHEN h.actor_category = 'student' THEN 'Student'
                         WHEN h.actor_category = 'unknown' THEN 'Unknown account'
                         ELSE 'User or administrator' END) COLLATE utf8mb4_unicode_ci AS actor_name_snapshot,
                    {$authIdentifier} AS actor_identifier,
                    h.actor_category, h.role_snapshot AS actor_role_snapshot,
                    h.outcome AS action_code, 'authentication' COLLATE utf8mb4_unicode_ci AS module,
                    'authentication' COLLATE utf8mb4_unicode_ci AS target_type,
                    CONVERT(COALESCE(CAST(h.user_id AS CHAR), CAST(h.student_id AS CHAR)) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS target_id,
                    NULL AS target_label, h.outcome,
                    (CASE WHEN h.outcome IN ('failure', 'blocked', 'revoked') THEN 'warning' ELSE 'info' END) COLLATE utf8mb4_unicode_ci AS severity,
                    CONVERT(CONCAT(REPLACE(h.event_type, '_', ' '), ' / ', REPLACE(h.reason_code, '_', ' ')) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS summary,
                    CONVERT(CONCAT(REPLACE(h.event_type, '_', ' '), ' / ', REPLACE(h.reason_code, '_', ' ')) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS details,
                    NULL AS changes_json, NULL AS metadata_json,
                    h.ip_address, h.user_agent, h.request_id, h.created_at,
                    h.event_type, h.authentication_stage, h.reason_code
                FROM authentication_events h
                WHERE {$authScope}
            ) ae WHERE 1 = 1";
            $params = [$institutionId, $institutionId];
            $types = 'ii';
            self::applyCommonFilters($from, $types, $params, $validatedFilters, false);
            if ($validatedFilters['authentication_stage'] !== '') {
                $from .= ' AND ae.authentication_stage = ?';
                $params[] = $validatedFilters['authentication_stage'];
                $types .= 's';
            }
            if ($search !== '') {
                $term = "%$search%";
                $from .= ' AND (ae.actor_name_snapshot LIKE ? OR ae.actor_identifier LIKE ? OR ae.action_code LIKE ? OR ae.details LIKE ? OR ae.ip_address LIKE ?)';
                array_push($params, $term, $term, $term, $term, $term);
                $types .= 'sssss';
            }
            $metadata = self::getFilterMetadata($conn, $institutionId, '');
            $authOutcomes = ['success', 'failure', 'blocked', 'expired', 'revoked'];
            $availableActions = array_values(array_unique(array_merge($metadata['actions'], $authOutcomes)));
            $availableModules = array_values(array_unique(array_merge($metadata['modules'], ['authentication'])));
            $availableActionGroups = $metadata['groups'];
            $availableActionGroups['Authentication outcomes'] = $authOutcomes;
            if ($actionFilter !== '' && in_array($actionFilter, $availableActions, true)) {
                $from .= ' AND (ae.action_code = ? OR ae.outcome = ?)';
                array_push($params, $actionFilter, $actionFilter);
                $types .= 'ss';
            }
            $count = self::countRows($conn, $from, $types, $params);
            $sourceAvailable = $count !== null;
            $total = $count ?? 0;
            $totalPages = max(1, (int)ceil($total / $limit));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * $limit;
            $selectColumns = "ae.id, ae._event_source, ae.sort_id AS _cursor_id,
                ae.actor_name_snapshot, ae.actor_identifier, ae.actor_category, ae.actor_role_snapshot,
                ae.action_code, ae.module, ae.target_type, ae.target_id, ae.target_label,
                ae.outcome, ae.severity, ae.summary, ae.details, ae.changes_json, ae.metadata_json,
                ae.ip_address, ae.user_agent, ae.request_id, ae.created_at,
                ae.event_type, ae.authentication_stage, ae.reason_code";
        } else {
            $category = ['admin' => 'admin', 'activity' => 'staff', 'student' => 'student'][$tab];
            $from = 'FROM audit_events ae WHERE ae.institution_id = ? AND ae.actor_category = ?';
            $params = [$institutionId, $category];
            $types = 'is';
            self::applyCommonFilters($from, $types, $params, $validatedFilters, false);
            $identifierColumn = $revealSensitive
                ? 'COALESCE(ae.actor_identifier_snapshot, ae.actor_identifier_masked)'
                : 'ae.actor_identifier_masked';
            if ($search !== '') {
                $term = "%$search%";
                $from .= " AND (ae.actor_name_snapshot LIKE ? OR {$identifierColumn} LIKE ? OR ae.action_code LIKE ? OR ae.details LIKE ? OR ae.ip_address LIKE ?)";
                array_push($params, $term, $term, $term, $term, $term);
                $types .= 'sssss';
            }
            $metadata = self::getFilterMetadata($conn, $institutionId, $category);
            $availableActions = $metadata['actions'];
            $availableModules = $metadata['modules'];
            $availableActionGroups = $metadata['groups'];
            if ($actionFilter !== '' && preg_match('/^[A-Z0-9_]{2,100}$/', $actionFilter)) {
                $from .= ' AND ae.action_code = ?';
                $params[] = $actionFilter;
                $types .= 's';
            }
            $count = self::countRows($conn, $from, $types, $params);
            $sourceAvailable = $count !== null;
            $total = $count ?? 0;
            $totalPages = max(1, (int)ceil($total / $limit));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * $limit;
            $selectColumns = "ae.id, 'audit' AS _event_source, ae.actor_name_snapshot, {$identifierColumn} AS actor_identifier,
                ae.actor_category, ae.actor_role_snapshot, ae.action_code, ae.module, ae.target_type, ae.target_id,
                ae.target_label, ae.outcome, ae.severity, ae.summary, ae.details, ae.changes_json, ae.metadata_json,
                ae.ip_address, ae.user_agent, ae.request_id, ae.created_at";
        }

        $dataFrom = $from;
        $dataTypes = $types;
        $dataParams = $params;
        $cursorIdColumn = $tab === 'all' ? 'ae.sort_id' : 'ae.id';
        $baseSortDirection = $validatedFilters['sort_order'] === 'oldest' ? 'ASC' : 'DESC';
        $sortDirection = $baseSortDirection;
        $cursorActive = $useCursor && $validatedCursor['created_at'] !== '' && $validatedCursor['id'] > 0;
        if ($cursorActive) {
            $nextComparison = $baseSortDirection === 'ASC' ? '>' : '<';
            $previousComparison = $baseSortDirection === 'ASC' ? '<' : '>';
            $comparison = $validatedCursor['direction'] === 'previous' ? $previousComparison : $nextComparison;
            $sortDirection = $validatedCursor['direction'] === 'previous'
                ? ($baseSortDirection === 'ASC' ? 'DESC' : 'ASC')
                : $baseSortDirection;
            $dataFrom .= " AND (ae.created_at {$comparison} ? OR (ae.created_at = ? AND {$cursorIdColumn} {$comparison} ?))";
            array_push($dataParams, $validatedCursor['created_at'], $validatedCursor['created_at'], $validatedCursor['id']);
            $dataTypes .= 'ssi';
        }

        $fetchLimit = $useCursor ? $limit + 1 : $limit;
        $sql = "SELECT {$selectColumns} {$dataFrom} ORDER BY ae.created_at {$sortDirection}, {$cursorIdColumn} {$sortDirection} LIMIT ?";
        $queryTypes = $dataTypes . 'i';
        $queryParams = array_merge($dataParams, [$fetchLimit]);
        if (!$useCursor) {
            $sql .= ' OFFSET ?';
            $queryTypes .= 'i';
            $queryParams[] = $offset;
        }
        $logs = [];
        if ($sourceAvailable) {
            try {
                $stmt = $conn->prepare($sql);
                if (!$stmt) throw new RuntimeException('Audit event source is unavailable.');
                $stmt->bind_param($queryTypes, ...$queryParams);
                $stmt->execute();
                $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
            } catch (Throwable) {
                $sourceAvailable = false;
                $logs = [];
            }
        }

        $hasExtra = $useCursor && count($logs) > $limit;
        if ($hasExtra) $logs = array_slice($logs, 0, $limit);
        if ($cursorActive && $validatedCursor['direction'] === 'previous') $logs = array_reverse($logs);
        $hasPrevious = $useCursor && ($validatedCursor['direction'] === 'next' || ($validatedCursor['direction'] === 'previous' && $hasExtra));
        $hasNext = $useCursor && ($hasExtra || $validatedCursor['direction'] === 'previous');
        $previousCursor = [];
        $nextCursor = [];
        if ($logs !== []) {
            $first = $logs[0];
            $last = $logs[count($logs) - 1];
            if ($hasPrevious) $previousCursor = ['direction' => 'previous', 'created_at' => $first['created_at'], 'id' => (int)($first['_cursor_id'] ?? $first['id'])];
            if ($hasNext) $nextCursor = ['direction' => 'next', 'created_at' => $last['created_at'], 'id' => (int)($last['_cursor_id'] ?? $last['id'])];
        }

        if (!$revealSensitive && $logs !== []) {
            foreach ($logs as &$log) {
                if (!empty($log['ip_address'])) {
                    $log['ip_address'] = self::maskIp($log['ip_address']);
                }
                if (!empty($log['user_agent'])) {
                    $log['user_agent'] = 'Redacted (requires audit_sensitive_data)';
                }
                if (isset($log['changes_json']) && $log['changes_json'] !== null) {
                    $log['changes_json'] = json_encode([
                        '_restricted' => true,
                        '_notice' => 'Requires audit_sensitive_data permission',
                    ]);
                }
                if (isset($log['metadata_json']) && $log['metadata_json'] !== null) {
                    $meta = json_decode((string)$log['metadata_json'], true);
                    if (is_array($meta)) {
                        $safeKeys = ['event_type', 'authentication_stage', 'reason_code', 'page_size', 'format'];
                        $safeMeta = array_intersect_key($meta, array_flip($safeKeys));
                        if (count($safeMeta) < count($meta)) {
                            $safeMeta['_restricted'] = 'Sensitive metadata fields hidden';
                        }
                        $log['metadata_json'] = json_encode($safeMeta);
                    }
                }
                if (!empty($log['details'])) {
                    $mod = strtolower((string)($log['module'] ?? ''));
                    if (in_array($mod, ['payroll', 'finance', 'fee', 'admission', 'security'], true) ||
                        preg_match('/(salary|bank|cnic|phone|password|token|secret|installment|voucher)/i', (string)$log['details'])) {
                        $log['details'] = 'Redacted (requires audit_sensitive_data permission)';
                    }
                }
            }
            unset($log);
        }

        return [
            'tab' => $tab, 'page' => $page, 'limit' => $limit, 'total_records' => $total,
            'total_pages' => $totalPages, 'search' => $search, 'action_filter' => $actionFilter,
            'actor_filter' => $actorFilter, 'available_actions' => $availableActions,
            'available_modules' => $availableModules, 'available_action_groups' => $availableActionGroups,
            'filters' => $validatedFilters,
            'include_platform_unknown' => $includePlatformUnknown,
            'reveal_sensitive' => $revealSensitive,
            'source_available' => $sourceAvailable,
            'cursor_mode' => $useCursor, 'has_previous' => $hasPrevious, 'has_next' => $hasNext,
            'previous_cursor' => $previousCursor, 'next_cursor' => $nextCursor,
            'logs' => $logs, 'stats' => self::getStats($conn, $institutionId),
        ];
    }

    public static function maskIp(string $ip): string {
        $ip = trim($ip);
        if ($ip === '' || $ip === '—') return '—';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return $parts[0] . '.' . $parts[1] . '.***.***';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);
            return count($parts) > 2 ? $parts[0] . ':' . $parts[1] . ':****:****' : '****:****';
        }
        return '***.***.***.***';
    }

    private static function countRows(mysqli $conn, string $from, string $types, array $params): ?int {
        try {
            $stmt = $conn->prepare("SELECT COUNT(*) AS total $from");
            if (!$stmt) return null;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();
            return $total;
        } catch (Throwable) {
            return null;
        }
    }

    private static function getFilterMetadata(mysqli $conn, int $institutionId, string $category): array {
        $cacheKey = "scholaraims:audit-filter-metadata:v2:{$institutionId}:{$category}";
        if (function_exists('apcu_fetch')) {
            $cached = apcu_fetch($cacheKey, $found);
            if ($found && is_array($cached)) return $cached;
        }

        $metadata = AuditActionRegistry::getFilterMetadata($category);
        if (function_exists('apcu_store')) apcu_store($cacheKey, $metadata, 60);
        return $metadata;
    }

    private static function validateFilters(array $filters): array {
        $date = static function(mixed $value): string {
            $value = trim((string)$value);
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
        };
        $bounded = static fn(mixed $value, int $length): string => substr(trim((string)$value), 0, $length);
        $outcome = strtolower($bounded($filters['outcome'] ?? '', 20));
        if (!in_array($outcome, ['', 'success', 'failure', 'denied', 'partial', 'blocked', 'expired', 'revoked'], true)) $outcome = '';
        $severity = strtolower($bounded($filters['severity'] ?? '', 10));
        if (!in_array($severity, ['', 'info', 'notice', 'warning', 'critical'], true)) $severity = '';
        $sortOrder = strtolower($bounded($filters['sort_order'] ?? '', 10));
        if (!in_array($sortOrder, ['', 'oldest'], true)) $sortOrder = '';
        return [
            'date_from' => $date($filters['date_from'] ?? ''),
            'date_to' => $date($filters['date_to'] ?? ''),
            'module' => strtolower($bounded($filters['module'] ?? '', 50)),
            'outcome' => $outcome,
            'severity' => $severity,
            'target_type' => $bounded($filters['target_type'] ?? '', 50),
            'target_id' => $bounded($filters['target_id'] ?? '', 100),
            'ip_address' => $bounded($filters['ip_address'] ?? '', 45),
            'request_id' => $bounded($filters['request_id'] ?? '', 64),
            'authentication_stage' => strtolower($bounded($filters['authentication_stage'] ?? '', 30)),
            'sort_order' => $sortOrder,
        ];
    }

    private static function validateCursor(array $cursor): array {
        $direction = strtolower(trim((string)($cursor['direction'] ?? '')));
        if (!in_array($direction, ['next', 'previous'], true)) $direction = '';
        $createdAt = trim((string)($cursor['created_at'] ?? ''));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $createdAt);
        if (!$parsed || $parsed->format('Y-m-d H:i:s') !== $createdAt) $createdAt = '';
        $id = filter_var($cursor['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        if ($direction === '' || $createdAt === '' || $id === 0) return ['direction' => '', 'created_at' => '', 'id' => 0];
        return ['direction' => $direction, 'created_at' => $createdAt, 'id' => (int)$id];
    }

    private static function applyCommonFilters(string &$from, string &$types, array &$params, array $filters, bool $authentication): void {
        $localTz = new DateTimeZone(date_default_timezone_get() ?: 'UTC');
        $utcTz = new DateTimeZone('UTC');
        if ($filters['date_from'] !== '') {
            $fromDt = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['date_from'], $localTz);
            if ($fromDt) {
                $from .= ' AND ae.created_at >= ?';
                $params[] = $fromDt->setTimezone($utcTz)->format('Y-m-d H:i:s');
                $types .= 's';
            }
        }
        if ($filters['date_to'] !== '') {
            $toDt = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['date_to'], $localTz);
            if ($toDt) {
                $from .= ' AND ae.created_at < ?';
                $params[] = $toDt->modify('+1 day')->setTimezone($utcTz)->format('Y-m-d H:i:s');
                $types .= 's';
            }
        }
        foreach (['outcome', 'ip_address', 'request_id'] as $field) {
            if ($filters[$field] === '') continue;
            $from .= " AND ae.{$field} = ?";
            $params[] = $filters[$field];
            $types .= 's';
        }
        if ($authentication) {
            if ($filters['authentication_stage'] !== '') {
                $from .= ' AND ae.authentication_stage = ?';
                $params[] = $filters['authentication_stage'];
                $types .= 's';
            }
            return;
        }
        foreach (['module', 'severity', 'target_type', 'target_id'] as $field) {
            if ($filters[$field] === '') continue;
            $from .= " AND ae.{$field} = ?";
            $params[] = $filters[$field];
            $types .= 's';
        }
    }
}
