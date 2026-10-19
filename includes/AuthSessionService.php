<?php

require_once __DIR__ . '/AuthenticationEventService.php';
require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/GeoIpService.php';
require_once __DIR__ . '/InstitutionService.php';
require_once __DIR__ . '/AuthService.php';

final class AuthSessionService
{
    private const DEVICE_COOKIE = 'scholaraims_device';
    private const HEARTBEAT_SECONDS = 60;
    private const TWO_FACTOR_TRUST_DAYS = 30;

    public function __construct(private mysqli $conn) {}

    /**
     * Establish the canonical authenticated session after all password/2FA checks pass.
     */
    public function establish(array $payload, SecurityHelper $security): array
    {
        $userId = (int)($payload['user_id'] ?? 0);
        $institutionId = (int)($payload['institution_id'] ?? 0);
        if ($userId <= 0 || $institutionId <= 0 || !$this->isAvailable()) {
            return ['success' => false, 'message' => 'Secure session storage is unavailable.'];
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return ['success' => false, 'message' => 'Secure session storage is unavailable.'];
        }
        session_regenerate_id(true);

        $sessionKey = bin2hex(random_bytes(32));
        $deviceToken = $this->deviceToken();
        $sessionHash = AuthenticationEventService::computeSessionHash($sessionKey);
        $deviceHash = $this->hashDeviceToken($deviceToken);
        $studentId = !empty($payload['is_student']) && !empty($payload['student_id'])
            ? (int)$payload['student_id']
            : null;
        $role = trim((string)($payload['role'] ?? 'staff')) ?: 'staff';
        $ip = getUserIP();
        $userAgent = $this->bounded((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 512);
        $deviceLabel = self::describeDevice($userAgent);
        $location = GeoIpService::lookup($ip) ?? [];
        $locationCountryCode = $location['country_code'] ?? null;
        $locationCountry = $location['country'] ?? null;
        $locationRegion = $location['region'] ?? null;
        $locationCity = $location['city'] ?? null;
        $locationLatitude = $location['latitude'] ?? null;
        $locationLongitude = $location['longitude'] ?? null;
        $locationSource = $location['source'] ?? null;
        $now = gmdate('Y-m-d H:i:s');

        $knownStmt = $this->conn->prepare(
            'SELECT COUNT(*) AS prior_sessions,
                    COALESCE(SUM(device_key_hash = ?), 0) AS same_device,
                    COALESCE(SUM(ip_address = ?), 0) AS same_network
             FROM active_login_sessions
             WHERE institution_id = ? AND owner_user_id = ?'
        );
        if (!$knownStmt) {
            return ['success' => false, 'message' => 'Secure session storage is unavailable.'];
        }
        $knownStmt->bind_param('ssii', $deviceHash, $ip, $institutionId, $userId);
        $knownStmt->execute();
        $known = $knownStmt->get_result()->fetch_assoc() ?: [];
        $hasPriorSessions = (int)($known['prior_sessions'] ?? 0) > 0;
        $isNewDevice = $hasPriorSessions && (int)($known['same_device'] ?? 0) === 0;
        $isNewNetwork = $hasPriorSessions && (int)($known['same_network'] ?? 0) === 0;
        $knownStmt->close();

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                'INSERT INTO active_login_sessions
                 (institution_id, owner_user_id, owner_student_id, effective_user_id, effective_student_id,
                  session_key_hash, device_key_hash, role_snapshot, ip_address, user_agent, device_label,
                  location_country_code, location_country, location_region, location_city,
                  location_latitude, location_longitude, location_source,
                  authenticated_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare secure session registration.');
            }
            $effectiveUserId = $userId;
            $effectiveStudentId = $studentId;
            $stmt->bind_param(
                'iiiiissssssssssddsss',
                $institutionId,
                $userId,
                $studentId,
                $effectiveUserId,
                $effectiveStudentId,
                $sessionHash,
                $deviceHash,
                $role,
                $ip,
                $userAgent,
                $deviceLabel,
                $locationCountryCode,
                $locationCountry,
                $locationRegion,
                $locationCity,
                $locationLatitude,
                $locationLongitude,
                $locationSource,
                $now,
                $now
            );
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to register secure session: ' . $error);
            }
            $sessionRowId = (int)$stmt->insert_id;
            $stmt->close();

            $eventRecorded = $security->logAuthenticationEvent([
                'institution_id' => $institutionId,
                'actor_category' => $role === 'student' ? 'student' : 'user_admin',
                'user_id' => $userId,
                'student_id' => $studentId,
                'role_snapshot' => $role,
                'identifier' => (string)($payload['email'] ?? $payload['username'] ?? 'unknown'),
                'event_type' => (string)($payload['_auth_event_type'] ?? 'login_success'),
                'authentication_stage' => (string)($payload['_auth_stage'] ?? (!empty($payload['require_2fa']) ? 'two_factor' : 'password')),
                'outcome' => 'success',
                'reason_code' => (string)($payload['_auth_reason'] ?? (!empty($payload['require_2fa']) ? 'two_factor_verified' : 'authenticated')),
                'session_id' => $sessionKey,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
            if (!$eventRecorded) {
                throw new RuntimeException('Unable to record authentication evidence.');
            }

            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('[AUTH_SESSION_ESTABLISH_FAILED] ' . $e->getMessage());
            return ['success' => false, 'message' => 'A secure login session could not be established.'];
        }

        $this->applyLoginPayload($payload);
        $_SESSION['auth_session_key'] = $sessionKey;
        $_SESSION['auth_session_id'] = $sessionRowId;
        $_SESSION['auth_session_owner_id'] = $userId;
        $_SESSION['auth_session_last_touch'] = time();

        try {
            require_once __DIR__ . '/SecurityAlertService.php';
            (new SecurityAlertService($this->conn))->observeNewSession([
                'institution_id' => $institutionId,
                'user_id' => $userId,
                'student_id' => $studentId,
                'identifier' => (string)($payload['email'] ?? $payload['username'] ?? 'unknown'),
                'ip_address' => $ip,
                'device_label' => $deviceLabel,
                'device_hash' => $deviceHash,
                'session_id' => $sessionRowId,
                'location' => $location,
                'is_new_device' => $isNewDevice,
                'is_new_network' => $isNewNetwork,
            ]);
        } catch (Throwable $e) {
            error_log('[AUTH_SESSION_ALERT_HOOK_FAILED] ' . $e->getMessage());
        }

        return ['success' => true, 'new_device' => $isNewDevice, 'new_network' => $isNewNetwork, 'session_id' => $sessionRowId];
    }

    /**
     * Validate the current login and write a throttled activity heartbeat.
     */
    public function enforceCurrent(): bool
    {
        $userId = (int)($_SESSION['auth_session_owner_id'] ?? $_SESSION['user_id'] ?? 0);
        $institutionId = (int)($_SESSION['institution_id'] ?? 0);
        if ($userId <= 0 || $institutionId <= 0 || !$this->isAvailable()) {
            return false;
        }

        if (empty($_SESSION['auth_session_key'])) {
            return $this->registerExistingSession($institutionId, $userId);
        }

        $sessionHash = AuthenticationEventService::computeSessionHash((string)$_SESSION['auth_session_key']);
        $stmt = $this->conn->prepare(
            "SELECT als.id, als.ended_at, als.revoked_at, u.blocked, u.is_verified, u.role, u.staff_status,
                    u.two_factor_enabled
             FROM active_login_sessions als
             JOIN users u ON u.id = als.owner_user_id AND u.institution_id = als.institution_id
             WHERE als.institution_id = ? AND als.owner_user_id = ? AND als.session_key_hash = ?
             LIMIT 1"
        );
        if (!$stmt) return false;
        $stmt->bind_param('iis', $institutionId, $userId, $sessionHash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || $row['ended_at'] !== null || $row['revoked_at'] !== null
            || !$this->accountCanUseSession($row, $institutionId)) {
            return false;
        }

        $_SESSION['auth_session_id'] = (int)$row['id'];
        $_SESSION['auth_session_owner_id'] = $userId;
        $_SESSION['force_2fa_setup'] = AuthService::requiresMandatory2FA(
            (string)($_SESSION['role'] ?? $row['role'] ?? ''),
            $_SESSION['permissions'] ?? []
        ) && (int)($row['two_factor_enabled'] ?? 0) !== 1;
        $lastTouch = (int)($_SESSION['auth_session_last_touch'] ?? 0);
        if ((time() - $lastTouch) >= self::HEARTBEAT_SECONDS) {
            $this->heartbeat((int)$row['id'], $institutionId);
            $_SESSION['auth_session_last_touch'] = time();
        }
        return true;
    }

    /**
     * A remembered 2FA context must match both the browser device and network.
     * IP-only trust is deliberately rejected because shared addresses are not identity.
     */
    public function hasRecentTwoFactorTrust(int $institutionId, int $userId): bool
    {
        $token = trim((string)($_COOKIE[self::DEVICE_COOKIE] ?? ''));
        if ($institutionId <= 0 || $userId <= 0 || !preg_match('/^[a-f0-9]{64}$/', $token) || !$this->isAvailable()) {
            return false;
        }

        $deviceHash = $this->hashDeviceToken($token);
        $ip = getUserIP();
        $trustDays = self::TWO_FACTOR_TRUST_DAYS;
        $stmt = $this->conn->prepare(
            "SELECT 1
             FROM active_login_sessions als
             JOIN authentication_events ae
               ON ae.institution_id = als.institution_id
              AND ae.user_id = als.owner_user_id
              AND ae.session_hash = als.session_key_hash
              AND ae.authentication_stage = 'two_factor'
              AND ae.outcome = 'success'
              AND ae.reason_code = 'two_factor_verified'
             WHERE als.institution_id = ? AND als.owner_user_id = ?
               AND als.device_key_hash = ? AND als.ip_address = ?
               AND als.revoked_at IS NULL
               AND als.authenticated_at >= UTC_TIMESTAMP() - INTERVAL {$trustDays} DAY
             LIMIT 1"
        );
        if (!$stmt) return false;
        $stmt->bind_param('iiss', $institutionId, $userId, $deviceHash, $ip);
        $stmt->execute();
        $trusted = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $trusted;
    }

    public function endCurrent(string $reason = 'logout'): void
    {
        $institutionId = (int)($_SESSION['institution_id'] ?? 0);
        $sessionKey = (string)($_SESSION['auth_session_key'] ?? '');
        if ($institutionId <= 0 || $sessionKey === '' || !$this->isAvailable()) return;
        $hash = AuthenticationEventService::computeSessionHash($sessionKey);
        $reason = $this->bounded($reason, 40);
        $stmt = $this->conn->prepare(
            'UPDATE active_login_sessions
             SET ended_at = COALESCE(ended_at, UTC_TIMESTAMP()), end_reason = COALESCE(end_reason, ?)
             WHERE institution_id = ? AND session_key_hash = ? AND ended_at IS NULL'
        );
        if (!$stmt) return;
        $stmt->bind_param('sis', $reason, $institutionId, $hash);
        $stmt->execute();
        $stmt->close();
    }

    public function syncEffectiveIdentity(): void
    {
        $sessionId = (int)($_SESSION['auth_session_id'] ?? 0);
        $institutionId = (int)($_SESSION['institution_id'] ?? 0);
        if ($sessionId > 0 && $institutionId > 0 && $this->isAvailable()) {
            $this->heartbeat($sessionId, $institutionId);
            $_SESSION['auth_session_last_touch'] = time();
        }
    }

    public function listSessions(int $institutionId, array $filters = [], int $limit = 100): array
    {
        $this->expireStaleSessions($institutionId);
        $limit = max(1, min(200, $limit));
        $search = trim((string)($filters['search'] ?? ''));
        $status = in_array(($filters['status'] ?? ''), ['active', 'ended', 'revoked'], true)
            ? (string)$filters['status']
            : '';
        $sql = "SELECT als.*, owner.name AS owner_name, owner.email AS owner_email, owner.username AS owner_username,
                       effective.name AS effective_name, effective.email AS effective_email
                FROM active_login_sessions als
                JOIN users owner ON owner.id = als.owner_user_id AND owner.institution_id = als.institution_id
                LEFT JOIN users effective ON effective.id = als.effective_user_id AND effective.institution_id = als.institution_id
                WHERE als.institution_id = ?";
        $types = 'i';
        $params = [$institutionId];
        if ($status === 'active') {
            $sql .= ' AND als.ended_at IS NULL AND als.revoked_at IS NULL AND als.last_seen_at >= UTC_TIMESTAMP() - INTERVAL 4 HOUR';
        } elseif ($status === 'ended') {
            $sql .= ' AND (als.ended_at IS NOT NULL OR (als.revoked_at IS NULL AND als.last_seen_at < UTC_TIMESTAMP() - INTERVAL 4 HOUR))';
        } elseif ($status === 'revoked') {
            $sql .= ' AND als.revoked_at IS NOT NULL';
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (owner.name LIKE ? OR owner.email LIKE ? OR owner.username LIKE ? OR als.ip_address LIKE ?)';
            $types .= 'ssss';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= " ORDER BY (als.ended_at IS NULL AND als.revoked_at IS NULL AND als.last_seen_at >= UTC_TIMESTAMP() - INTERVAL 4 HOUR) DESC,
                  als.last_seen_at DESC, als.id DESC LIMIT {$limit}";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $currentId = (int)($_SESSION['auth_session_id'] ?? 0);
        foreach ($rows as &$row) {
            $row = GeoIpService::withDisplayLocation($row);
            $row['is_current'] = (int)$row['id'] === $currentId;
            $row['is_active'] = $row['ended_at'] === null && $row['revoked_at'] === null
                && strtotime((string)$row['last_seen_at'] . ' UTC') >= time() - 14400;
        }
        return $rows;
    }

    public function countActiveSessions(int $institutionId): int
    {
        $this->expireStaleSessions($institutionId);
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) AS total FROM active_login_sessions
             WHERE institution_id = ? AND ended_at IS NULL AND revoked_at IS NULL
               AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 4 HOUR'
        );
        if (!$stmt) return 0;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $count;
    }

    public function revokeSession(int $institutionId, int $sessionId, int $actorUserId, string $reason = 'admin_revoke'): array
    {
        if ($institutionId <= 0 || $sessionId <= 0 || $actorUserId <= 0) {
            return ['success' => false, 'message' => 'Invalid session request.'];
        }
        if ($sessionId === (int)($_SESSION['auth_session_id'] ?? 0)) {
            return ['success' => false, 'message' => 'Use normal logout for your current session.'];
        }
        $row = $this->sessionForUpdate($institutionId, $sessionId);
        if (!$row) return ['success' => false, 'message' => 'Session not found.'];
        if ($row['revoked_at'] !== null || $row['ended_at'] !== null) {
            return ['success' => true, 'message' => 'Session is already closed.'];
        }
        $reason = $this->bounded($reason, 40) ?: 'admin_revoke';
        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare(
            'UPDATE active_login_sessions
             SET revoked_at = UTC_TIMESTAMP(), revoked_by_user_id = ?, ended_at = UTC_TIMESTAMP(), end_reason = ?
             WHERE id = ? AND institution_id = ? AND ended_at IS NULL AND revoked_at IS NULL'
        );
        if (!$stmt) { $this->conn->rollback(); return ['success' => false, 'message' => 'Session revocation is unavailable.']; }
        $stmt->bind_param('isii', $actorUserId, $reason, $sessionId, $institutionId);
        $ok = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        if (!$ok || !$this->recordRevocationEvidence($institutionId, $actorUserId, $row, 'LOGIN_SESSION_REVOKED', 1)) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Session could not be revoked.'];
        }
        $this->conn->commit();
        return ['success' => true, 'message' => 'Session revoked.'];
    }

    public function revokeAccountSessions(int $institutionId, int $ownerUserId, int $actorUserId): array
    {
        if ($institutionId <= 0 || $ownerUserId <= 0 || $actorUserId <= 0) {
            return ['success' => false, 'message' => 'Invalid account request.'];
        }
        $currentId = (int)($_SESSION['auth_session_id'] ?? 0);
        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare(
            "UPDATE active_login_sessions
             SET revoked_at = UTC_TIMESTAMP(), revoked_by_user_id = ?, ended_at = UTC_TIMESTAMP(), end_reason = 'admin_revoke_all'
             WHERE institution_id = ? AND owner_user_id = ? AND ended_at IS NULL AND revoked_at IS NULL AND id <> ?"
        );
        if (!$stmt) { $this->conn->rollback(); return ['success' => false, 'message' => 'Account revocation is unavailable.']; }
        $stmt->bind_param('iiii', $actorUserId, $institutionId, $ownerUserId, $currentId);
        $ok = $stmt->execute();
        $count = $stmt->affected_rows;
        $stmt->close();
        if (!$ok) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Account sessions could not be revoked.'];
        }
        if ($count === 0) {
            $this->conn->commit();
            return ['success' => true, 'message' => 'No other active sessions found.', 'count' => 0];
        }
        if (!$this->recordRevocationEvidence($institutionId, $actorUserId, [
            'owner_user_id' => $ownerUserId,
            'owner_student_id' => null,
            'owner_email' => null,
            'id' => 0,
        ], 'ACCOUNT_SESSIONS_REVOKED', $count)) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Account sessions could not be revoked.'];
        }
        $this->conn->commit();
        return ['success' => true, 'message' => $count > 0 ? "Revoked {$count} session(s)." : 'No other active sessions found.', 'count' => $count];
    }

    public static function clearLocalSession(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function describeDevice(string $userAgent): string
    {
        $ua = strtolower($userAgent);
        $browser = str_contains($ua, 'edg/') ? 'Edge'
            : (str_contains($ua, 'opr/') || str_contains($ua, 'opera') ? 'Opera'
            : (str_contains($ua, 'chrome/') ? 'Chrome'
            : (str_contains($ua, 'firefox/') ? 'Firefox'
            : (str_contains($ua, 'safari/') ? 'Safari' : 'Unknown browser'))));
        $os = str_contains($ua, 'windows') ? 'Windows'
            : (str_contains($ua, 'android') ? 'Android'
            : (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') ? 'iOS'
            : (str_contains($ua, 'mac os') || str_contains($ua, 'macintosh') ? 'macOS'
            : (str_contains($ua, 'linux') ? 'Linux' : 'Unknown OS'))));
        $type = str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')
            ? 'Mobile'
            : (str_contains($ua, 'ipad') || str_contains($ua, 'tablet') ? 'Tablet' : 'Desktop');
        return "{$browser} on {$os} ({$type})";
    }

    private function registerExistingSession(int $institutionId, int $userId): bool
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, email, username, institution_id, role, permissions, technology_id, department_id,
                    force_password_change, blocked, is_verified, staff_status, two_factor_enabled
             FROM users WHERE id = ? AND institution_id = ? LIMIT 1'
        );
        if (!$stmt) return false;
        $stmt->bind_param('ii', $userId, $institutionId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user || !$this->accountCanUseSession($user, $institutionId)) return false;

        $studentId = !empty($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null;
        $payload = $user;
        $payload['user_id'] = $userId;
        $payload['is_student'] = strtolower((string)$user['role']) === 'student';
        $payload['student_id'] = $studentId;
        $payload['permissions'] = $_SESSION['permissions'] ?? [];
        $payload['require_2fa'] = false;
        $payload['force_2fa_setup'] = AuthService::requiresMandatory2FA(
            (string)($user['role'] ?? ''),
            $payload['permissions']
        ) && (int)($user['two_factor_enabled'] ?? 0) !== 1;
        $payload['_auth_event_type'] = 'session_registered';
        $payload['_auth_stage'] = 'session';
        $payload['_auth_reason'] = 'deployment_compatibility';
        $security = new SecurityHelper($this->conn);
        $result = $this->establish($payload, $security);
        return !empty($result['success']);
    }

    private function heartbeat(int $sessionId, int $institutionId): void
    {
        $effectiveUserId = (int)($_SESSION['user_id'] ?? 0) ?: null;
        $effectiveStudentId = !empty($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null;
        $ip = getUserIP();
        $userAgent = $this->bounded((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 512);
        $deviceLabel = self::describeDevice($userAgent);
        $stmt = $this->conn->prepare(
            'UPDATE active_login_sessions
             SET effective_user_id = ?, effective_student_id = ?, ip_address = ?, user_agent = ?,
                 device_label = ?, last_seen_at = UTC_TIMESTAMP()
             WHERE id = ? AND institution_id = ? AND ended_at IS NULL AND revoked_at IS NULL'
        );
        if (!$stmt) return;
        $stmt->bind_param('iisssii', $effectiveUserId, $effectiveStudentId, $ip, $userAgent, $deviceLabel, $sessionId, $institutionId);
        $stmt->execute();
        $stmt->close();
    }

    private function sessionForUpdate(int $institutionId, int $sessionId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT als.*, u.email AS owner_email FROM active_login_sessions als
             JOIN users u ON u.id = als.owner_user_id AND u.institution_id = als.institution_id
             WHERE als.id = ? AND als.institution_id = ? LIMIT 1'
        );
        if (!$stmt) return null;
        $stmt->bind_param('ii', $sessionId, $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function expireStaleSessions(int $institutionId): void
    {
        $stmt = $this->conn->prepare(
            "SELECT als.id, als.owner_user_id, als.owner_student_id, u.email AS owner_email
             FROM active_login_sessions als
             JOIN users u ON u.id = als.owner_user_id AND u.institution_id = als.institution_id
             WHERE als.institution_id = ? AND als.ended_at IS NULL AND als.revoked_at IS NULL
               AND als.last_seen_at < UTC_TIMESTAMP() - INTERVAL 4 HOUR LIMIT 200"
        );
        if (!$stmt) return;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$rows) return;
        $ids = array_map(static fn(array $row): int => (int)$row['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $update = $this->conn->prepare(
            "UPDATE active_login_sessions SET ended_at = UTC_TIMESTAMP(), end_reason = 'inactivity_timeout'
             WHERE institution_id = ? AND id IN ({$placeholders}) AND ended_at IS NULL AND revoked_at IS NULL"
        );
        if (!$update) return;
        $types = str_repeat('i', count($ids) + 1);
        $params = array_merge([$institutionId], $ids);
        $update->bind_param($types, ...$params);
        $updated = $update->execute();
        $update->close();
        if (!$updated) return;
        foreach ($rows as $row) {
            (new AuthenticationEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_category' => !empty($row['owner_student_id']) ? 'student' : 'user_admin',
                'user_id' => (int)$row['owner_user_id'],
                'student_id' => (int)($row['owner_student_id'] ?? 0) ?: null,
                'identifier' => (string)$row['owner_email'],
                'event_type' => 'session_expired',
                'authentication_stage' => 'session',
                'outcome' => 'expired',
                'reason_code' => 'inactivity_timeout',
                'source_table' => 'active_login_sessions',
                'source_id' => (int)$row['id'],
            ]);
        }
    }

    private function recordRevocationEvidence(int $institutionId, int $actorUserId, array $row, string $actionCode, int $count): bool
    {
        try {
            $authRecorded = (new AuthenticationEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_category' => !empty($row['owner_student_id']) ? 'student' : 'user_admin',
                'user_id' => (int)($row['owner_user_id'] ?? 0) ?: null,
                'student_id' => (int)($row['owner_student_id'] ?? 0) ?: null,
                'identifier' => (string)($row['owner_email'] ?? 'account'),
                'event_type' => 'session_revoked',
                'authentication_stage' => 'session',
                'outcome' => 'revoked',
                'reason_code' => strtolower($actionCode),
                'ip_address' => getUserIP(),
            ]);
            require_once __DIR__ . '/AuditEventService.php';
            $auditRecorded = (new AuditEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $actorUserId,
                'action_code' => $actionCode,
                'module' => 'security',
                'target_type' => $actionCode === 'LOGIN_SESSION_REVOKED' ? 'login_session' : 'user',
                'target_id' => $actionCode === 'LOGIN_SESSION_REVOKED' ? (string)($row['id'] ?? '') : (string)($row['owner_user_id'] ?? ''),
                'summary' => $actionCode === 'LOGIN_SESSION_REVOKED' ? 'Login session revoked' : 'Account sessions revoked',
                'severity' => 'warning',
                'retention_class' => 'critical',
                'metadata' => ['revoked_session_count' => $count],
            ]);
            return $authRecorded && $auditRecorded;
        } catch (Throwable $e) {
            error_log('[SESSION_REVOCATION_EVIDENCE_FAILED] ' . $e->getMessage());
            return false;
        }
    }

    private function applyLoginPayload(array $payload): void
    {
        foreach (['user_id', 'email', 'username', 'name', 'institution_id', 'technology_id', 'department_id', 'role', 'permissions'] as $key) {
            $_SESSION[$key] = $payload[$key] ?? null;
        }
        if (!empty($payload['is_student']) && !empty($payload['student_id'])) {
            $_SESSION['student_id'] = (int)$payload['student_id'];
        } else {
            unset($_SESSION['student_id']);
        }
        $_SESSION['force_password_change'] = !empty($payload['force_password_change']);
        $_SESSION['force_2fa_setup'] = !empty($payload['force_2fa_setup']);
        $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));
    }

    private function deviceToken(): string
    {
        $token = trim((string)($_COOKIE[self::DEVICE_COOKIE] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = bin2hex(random_bytes(32));
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || in_array(strtolower((string)($_ENV['SESSION_SECURE_COOKIE'] ?? getenv('SESSION_SECURE_COOKIE') ?: '')), ['1', 'true', 'yes', 'on'], true);
            setcookie(self::DEVICE_COOKIE, $token, [
                'expires' => time() + 31536000,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            $_COOKIE[self::DEVICE_COOKIE] = $token;
        }
        return $token;
    }

    private function hashDeviceToken(string $token): string
    {
        $key = defined('APP_ENCRYPTION_KEY') ? (string)APP_ENCRYPTION_KEY : (string)($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '');
        if ($key === '') throw new RuntimeException('APP_KEY is required for device hashing.');
        return hash_hmac('sha256', 'device:' . $token, $key);
    }

    private function accountCanUseSession(array $account, int $institutionId): bool
    {
        if ((int)($account['blocked'] ?? 0) === 1) return false;
        if ((int)($account['is_verified'] ?? 0) !== 1
            && !InstitutionService::isLoginVerificationBypassActive($this->conn, $institutionId)) {
            return false;
        }
        $role = strtolower((string)($account['role'] ?? 'staff'));
        return in_array($role, ['super_admin', 'admin', 'owner', 'student'], true)
            || !in_array(strtolower((string)($account['staff_status'] ?? 'active')), ['inactive', 'left'], true);
    }

    private function isAvailable(): bool
    {
        $result = $this->conn->query(
            "SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'active_login_sessions' LIMIT 1"
        );
        return $result && $result->num_rows > 0;
    }

    private function bounded(string $value, int $length): string
    {
        $value = trim($value);
        if ($value === '') return '';
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }
}

