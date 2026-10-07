<?php

return function(mysqli $conn): bool {
    $addColumn = static function(mysqli $conn, string $name, string $definition): void {
        $result = $conn->query("SHOW COLUMNS FROM authentication_events LIKE '" . $conn->real_escape_string($name) . "'");
        if ($result && $result->num_rows > 0) return;
        if (!$conn->query("ALTER TABLE authentication_events ADD COLUMN {$name} {$definition}")) {
            throw new RuntimeException("m173 could not add authentication_events.{$name}: " . $conn->error);
        }
    };
    $addColumn($conn, 'source_table', 'VARCHAR(40) NULL AFTER expires_at');
    $addColumn($conn, 'source_id', 'BIGINT NULL AFTER source_table');

    $index = $conn->query("SHOW INDEX FROM authentication_events WHERE Key_name = 'uq_auth_source'");
    if (!$index || $index->num_rows === 0) {
        if (!$conn->query('ALTER TABLE authentication_events ADD UNIQUE KEY uq_auth_source (source_table, source_id)')) {
            throw new RuntimeException('m173 could not add authentication source uniqueness: ' . $conn->error);
        }
    }

    $key = defined('APP_ENCRYPTION_KEY') ? (string)APP_ENCRYPTION_KEY : '';
    if ($key === '') $key = (string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
    if ($key === '') throw new RuntimeException('m173 requires APP_KEY for historical authentication identifier hashing.');

    $mask = static function(string $identifier): string {
        $identifier = strtolower(trim($identifier));
        if ($identifier === '') return 'unknown';
        if (str_contains($identifier, '@')) {
            [$local, $domain] = array_pad(explode('@', $identifier, 2), 2, '');
            return substr($local, 0, min(2, strlen($local))) . '***@' . $domain;
        }
        return strlen($identifier) <= 4
            ? substr($identifier, 0, 1) . '***'
            : substr($identifier, 0, 2) . '***' . substr($identifier, -2);
    };

    $resolveByEmail = static function(mysqli $conn, string $email): ?array {
        $stmt = $conn->prepare("SELECT u.id, u.institution_id, u.role,
            (SELECT MIN(s.id) FROM students s WHERE s.institution_id = u.institution_id
             AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))) AS student_id
            FROM users u WHERE LOWER(u.email) = LOWER(?) LIMIT 2");
        if (!$stmt) return null;
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return count($rows) === 1 ? $rows[0] : null;
    };

    $insert = $conn->prepare('INSERT IGNORE INTO authentication_events
        (institution_id, scope, actor_category, user_id, student_id, role_snapshot,
         identifier_masked, identifier_snapshot, identifier_hash, event_type, authentication_stage,
         outcome, reason_code, ip_address, user_agent, request_id, source_table, source_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    if (!$insert) throw new RuntimeException('m173 could not prepare historical authentication insert: ' . $conn->error);

    $write = static function(array $source, ?array $actor, string $sourceTable, string $eventType, string $outcome, string $reason, string $createdAt) use ($insert, $key, $mask): void {
        $identifier = strtolower(trim((string)($source['identifier'] ?? '')));
        if ($identifier === '') $identifier = 'unknown';
        $institutionId = $actor ? (int)$actor['institution_id'] : null;
        $scope = $actor ? 'tenant' : 'platform_unresolved';
        $role = $actor ? (string)$actor['role'] : null;
        $category = !$actor ? 'unknown' : ($role === 'student' ? 'student' : 'user_admin');
        $userId = $actor ? (int)$actor['id'] : null;
        $studentId = $actor && !empty($actor['student_id']) ? (int)$actor['student_id'] : null;
        $masked = $mask($identifier);
        $snapshot = $actor ? $identifier : null;
        $identifierHash = hash_hmac('sha256', 'identifier:' . $identifier, $key);
        $stage = 'password';
        $ip = filter_var((string)($source['ip_address'] ?? ''), FILTER_VALIDATE_IP) ? (string)$source['ip_address'] : '0.0.0.0';
        $userAgent = 'Legacy client metadata unavailable';
        $requestId = 'legacy-' . str_replace('_', '-', $sourceTable) . '-' . (int)$source['id'];
        $sourceId = (int)$source['id'];
        $insert->bind_param(
            'issiissssssssssssis',
            $institutionId, $scope, $category, $userId, $studentId, $role,
            $masked, $snapshot, $identifierHash, $eventType, $stage, $outcome, $reason,
            $ip, $userAgent, $requestId, $sourceTable, $sourceId, $createdAt
        );
        if (!$insert->execute()) throw new RuntimeException('m173 historical authentication insert failed: ' . $insert->error);
    };

    $tableExists = static function(mysqli $conn, string $table): bool {
        $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        return $result && $result->num_rows > 0;
    };

    if ($tableExists($conn, 'login_logs')) {
        $rows = $conn->query('SELECT id, user_id, user_email AS identifier, ip_address, COALESCE(login_time, created_at) AS occurred_at FROM login_logs ORDER BY id');
        while ($rows && ($row = $rows->fetch_assoc())) {
            $actor = $resolveByEmail($conn, (string)$row['identifier']);
            if ($actor && (int)$actor['id'] !== (int)$row['user_id']) $actor = null;
            $write($row, $actor, 'login_logs', 'login_success', 'success', 'legacy_login_log', (string)$row['occurred_at']);
        }
    }

    if ($tableExists($conn, 'login_attempts')) {
        $rows = $conn->query('SELECT id, email AS identifier, ip_address, status, COALESCE(attempt_time, created_at) AS occurred_at FROM login_attempts ORDER BY id');
        while ($rows && ($row = $rows->fetch_assoc())) {
            $actor = $resolveByEmail($conn, (string)$row['identifier']);
            $legacyStatus = strtolower((string)$row['status']);
            $outcome = in_array($legacyStatus, ['success', 'failure', 'blocked'], true) ? $legacyStatus : 'failure';
            $eventType = $outcome === 'success' ? 'login_success' : 'login_attempt';
            $write($row, $actor, 'login_attempts', $eventType, $outcome, 'legacy_login_attempt', (string)$row['occurred_at']);
        }
    }

    $insert->close();
    return true;
};
