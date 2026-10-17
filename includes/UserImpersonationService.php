<?php

require_once __DIR__ . '/RolePermissionCatalog.php';
require_once __DIR__ . '/AuditEventService.php';
require_once __DIR__ . '/InstitutionService.php';
require_once __DIR__ . '/AuthSessionService.php';

final class UserImpersonationService
{
    private const AUTH_KEYS = [
        'user_id', 'email', 'username', 'name', 'institution_id',
        'technology_id', 'department_id', 'role', 'permissions',
        'student_id', 'force_password_change', 'is_demo',
    ];

    public function __construct(private mysqli $conn) {}

    public function start(int $targetUserId, int $targetStudentId = 0): array
    {
        if (!empty($_SESSION['impersonation'])) {
            return ['success' => false, 'message' => 'End the current user view before opening another account.', 'code' => 409];
        }

        $actorRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
        $actorUserId = (int)($_SESSION['user_id'] ?? 0);
        $institutionId = (int)($_SESSION['institution_id'] ?? 0);
        if ($actorRole !== 'super_admin' || $actorUserId <= 0 || $institutionId <= 0) {
            return ['success' => false, 'message' => 'Only the institution Super Admin can use Login as User.', 'code' => 403];
        }

        $target = $targetStudentId > 0
            ? $this->findStudentAccount($institutionId, $targetStudentId)
            : $this->findUserAccount($institutionId, $targetUserId);
        if (!$target) {
            return ['success' => false, 'message' => 'The selected account was not found in your institution.', 'code' => 404];
        }
        if ((int)$target['id'] === $actorUserId) {
            return ['success' => false, 'message' => 'You are already using this account.', 'code' => 400];
        }
        if ((int)($target['blocked'] ?? 0) === 1) {
            return ['success' => false, 'message' => 'Suspended accounts cannot be opened.', 'code' => 403];
        }
        if ((int)($target['is_verified'] ?? 0) !== 1
            && !InstitutionService::isLoginVerificationBypassActive($this->conn, $institutionId)) {
            return ['success' => false, 'message' => 'Unverified accounts cannot be opened.', 'code' => 403];
        }
        $targetRole = strtolower(trim((string)$target['role']));
        if (!in_array($targetRole, ['super_admin', 'admin', 'owner', 'student'], true)
            && in_array(strtolower((string)($target['staff_status'] ?? 'active')), ['inactive', 'left'], true)) {
            return ['success' => false, 'message' => 'Inactive staff accounts cannot be opened.', 'code' => 403];
        }

        $studentId = (int)($target['student_id'] ?? 0);
        if ($targetRole === 'student' && $studentId <= 0) {
            return ['success' => false, 'message' => 'This student account is not linked to a student profile.', 'code' => 409];
        }

        $original = [];
        foreach (self::AUTH_KEYS as $key) {
            if (array_key_exists($key, $_SESSION)) {
                $original[$key] = $_SESSION[$key];
            }
        }

        $permissions = $this->resolvePermissions($institutionId, $targetRole, $target['permissions']);

        $audit = new AuditEventService($this->conn);
        if (!$audit->record([
            'institution_id' => $institutionId,
            'actor_user_id' => $actorUserId,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'actor_role' => 'super_admin',
            'action_code' => 'USER_IMPERSONATION_STARTED',
            'module' => 'security',
            'target_type' => 'user',
            'target_id' => (string)$target['id'],
            'target_label' => (string)$target['name'],
            'summary' => 'Super Admin opened the account in Login as User mode.',
            'metadata' => [
                'effective_role' => $targetRole,
                'effective_student_id' => $studentId ?: null,
            ],
        ])) {
            return ['success' => false, 'message' => 'The secure audit record could not be created.', 'code' => 500];
        }

        $_SESSION['impersonation'] = [
            'original' => $original,
            'actor_user_id' => $actorUserId,
            'actor_email' => (string)($_SESSION['email'] ?? ''),
            'actor_name' => (string)($_SESSION['name'] ?? 'Super Admin'),
            'target_user_id' => (int)$target['id'],
            'target_student_id' => $studentId ?: null,
            'target_name' => (string)$target['name'],
            'target_role' => $targetRole,
            'institution_id' => $institutionId,
            'started_at' => time(),
        ];

        $_SESSION['user_id'] = (int)$target['id'];
        $_SESSION['email'] = (string)($target['email'] ?? '');
        $_SESSION['username'] = (string)($target['username'] ?? '');
        $_SESSION['name'] = (string)$target['name'];
        $_SESSION['institution_id'] = $institutionId;
        $_SESSION['technology_id'] = $target['technology_id'] !== null ? (int)$target['technology_id'] : null;
        $_SESSION['department_id'] = $target['department_id'] !== null ? (int)$target['department_id'] : null;
        $_SESSION['role'] = $targetRole;
        $_SESSION['permissions'] = $permissions;
        $_SESSION['force_password_change'] = !empty($target['force_password_change']);
        if ($studentId > 0) {
            $_SESSION['student_id'] = $studentId;
        } else {
            unset($_SESSION['student_id']);
        }
        unset($_SESSION['is_demo']);
        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time'], $_SESSION['user_default_session_id'], $_SESSION['override_session_id']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));
        session_regenerate_id(true);
        (new AuthSessionService($this->conn))->syncEffectiveIdentity();

        return [
            'success' => true,
            'message' => 'Now viewing ' . (string)$target['name'] . '.',
            'redirect' => $targetRole === 'student' ? 'portal' : 'dashboard',
        ];
    }

    public function stop(): array
    {
        $state = $_SESSION['impersonation'] ?? null;
        if (!is_array($state) || empty($state['original'])) {
            return ['success' => false, 'message' => 'No Login as User session is active.', 'code' => 409];
        }

        $institutionId = (int)($state['institution_id'] ?? 0);
        $audit = new AuditEventService($this->conn);
        if (!$audit->record([
            'institution_id' => $institutionId,
            'actor_user_id' => (int)($state['actor_user_id'] ?? 0),
            'actor_email' => (string)($state['actor_email'] ?? ''),
            'actor_role' => 'super_admin',
            'action_code' => 'USER_IMPERSONATION_ENDED',
            'module' => 'security',
            'target_type' => 'user',
            'target_id' => (string)($state['target_user_id'] ?? ''),
            'target_label' => (string)($state['target_name'] ?? 'User'),
            'summary' => 'Super Admin returned from Login as User mode.',
            'metadata' => [
                'effective_role' => (string)($state['target_role'] ?? ''),
                'duration_seconds' => max(0, time() - (int)($state['started_at'] ?? time())),
            ],
        ])) {
            return ['success' => false, 'message' => 'The secure audit record could not be created.', 'code' => 500];
        }

        $original = $state['original'];
        foreach (self::AUTH_KEYS as $key) {
            unset($_SESSION[$key]);
        }
        foreach ($original as $key => $value) {
            $_SESSION[$key] = $value;
        }
        unset($_SESSION['impersonation'], $_SESSION['institution_cache'], $_SESSION['institution_cache_time'], $_SESSION['user_default_session_id'], $_SESSION['override_session_id']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['announcement_login_token'] = bin2hex(random_bytes(32));
        session_regenerate_id(true);
        (new AuthSessionService($this->conn))->syncEffectiveIdentity();

        return ['success' => true, 'message' => 'Returned to the Super Admin account.', 'redirect' => 'dashboard'];
    }

    private function findUserAccount(int $institutionId, int $userId): ?array
    {
        if ($userId <= 0) return null;
        $stmt = $this->conn->prepare(
            "SELECT id, name, email, username, institution_id, role, permissions,
                    technology_id, department_id, force_password_change, blocked, is_verified, staff_status,
                    NULL AS student_id
             FROM users
             WHERE id = ? AND institution_id = ?
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('ii', $userId, $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    private function resolvePermissions(int $institutionId, string $role, ?string $userPermissions): array
    {
        if (in_array($role, ['super_admin', 'owner', 'admin'], true)) return ['all'];
        if ($userPermissions !== null) {
            return array_values(array_filter(array_map('trim', explode(',', $userPermissions))));
        }

        $stmt = $this->conn->prepare('SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('si', $role, $institutionId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $raw = trim((string)($row['permissions'] ?? ''));
            if ($raw !== '') return array_values(array_filter(array_map('trim', explode(',', $raw))));
        }

        return RolePermissionCatalog::permissionsForRole($role);
    }

    private function findStudentAccount(int $institutionId, int $studentId): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT u.id, u.name, u.email, u.username, u.institution_id, u.role, u.permissions,
                    u.technology_id, u.department_id, u.force_password_change, u.blocked, u.is_verified, u.staff_status,
                    s.id AS student_id, s.status AS student_status
             FROM students s
             JOIN users u
               ON u.institution_id = s.institution_id
              AND u.role = 'student'
              AND ((s.username IS NOT NULL AND s.username <> '' AND u.username = s.username)
                   OR (s.email IS NOT NULL AND s.email <> '' AND u.email = s.email))
             WHERE s.id = ? AND s.institution_id = ?
             ORDER BY (u.username = s.username) DESC, u.id DESC
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('ii', $studentId, $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if (!$row || in_array((string)($row['student_status'] ?? ''), ['pending_payment', 'pending_confirmation'], true)) {
            return null;
        }
        return $row;
    }
}
