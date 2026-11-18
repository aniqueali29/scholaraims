<?php
require_once __DIR__ . '/AcademicClassService.php';
/**
 * StudentCredentialService.php
 * Centralized Domain Service for Student Credentials, Password Structure,
 * Login Authentication Resolution, and Batch Distribution in ScholarAIMS ERP.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once(__DIR__ . '/security.php');
require_once(__DIR__ . '/audit_helpers.php');

class StudentCredentialService {
    private mysqli $conn;
    private int $institutionId;

    public function __construct(mysqli $conn, int $institutionId) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
    }

    /**
     * Retrieve institutional credential settings or default baseline
     */
    public function getSettings(): array {
        $defaults = [
            'institution_id'            => $this->institutionId,
            'password_pattern'          => 'prefix_roll',
            'password_prefix'           => 'Std@',
            'fixed_password'            => 'Scholar@123',
            'dob_format'                => 'dmY',
            'roll_transform'            => 'raw',
            'username_prefix'           => 'std',
            'username_pattern'          => 'tech_short_year_roll',
            'allow_roll_login'          => 1,
            'force_password_change'     => 1,
            'allow_portal_self_service' => 1,
            'min_password_length'       => 6,
        ];

        $stmt = $this->conn->prepare("
            SELECT institution_id, password_pattern, password_prefix, fixed_password,
                   dob_format, roll_transform, username_prefix, username_pattern,
                   allow_roll_login, force_password_change, allow_portal_self_service,
                   min_password_length
            FROM student_credential_settings
            WHERE institution_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            return $defaults;
        }

        $stmt->bind_param("i", $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return $defaults;
        }

        return array_merge($defaults, $row);
    }

    /**
     * Save institutional credential settings
     */
    public function saveSettings(array $data, string $userEmail): array {
        $validPatterns   = ['prefix_roll', 'roll_number', 'dob', 'fixed', 'random_memorable', 'random_hex'];
        $validTransforms = ['raw', 'clean', 'upper', 'lower'];
        $validDobFormats = ['dmY', 'Ymd', 'd-m-Y', 'Y-m-d'];
        $validUserPatterns = ['prefix_year_roll', 'tech_full_year_roll', 'tech_short_year_roll', 'roll_only', 'custom'];

        $password_pattern = trim((string)($data['password_pattern'] ?? 'prefix_roll'));
        if (!in_array($password_pattern, $validPatterns, true)) {
            $password_pattern = 'prefix_roll';
        }

        $password_prefix = preg_replace('/[^\w@#\$\.\-_]/u', '', trim((string)($data['password_prefix'] ?? 'Std@')));
        if (mb_strlen($password_prefix) > 30) {
            $password_prefix = mb_substr($password_prefix, 0, 30);
        }

        $fixed_password = trim((string)($data['fixed_password'] ?? 'Scholar@123'));
        if (mb_strlen($fixed_password) < 4 || mb_strlen($fixed_password) > 100) {
            return ['status' => 'error', 'message' => 'Fixed default password must be between 4 and 100 characters.'];
        }

        $dob_format = trim((string)($data['dob_format'] ?? 'dmY'));
        if (!in_array($dob_format, $validDobFormats, true)) {
            $dob_format = 'dmY';
        }

        $roll_transform = trim((string)($data['roll_transform'] ?? 'raw'));
        if (!in_array($roll_transform, $validTransforms, true)) {
            $roll_transform = 'raw';
        }

        $username_prefix = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($data['username_prefix'] ?? 'std'))));
        if (empty($username_prefix)) {
            $username_prefix = 'std';
        }
        if (mb_strlen($username_prefix) > 20) {
            $username_prefix = mb_substr($username_prefix, 0, 20);
        }

        $username_pattern = trim((string)($data['username_pattern'] ?? 'tech_short_year_roll'));
        if (!in_array($username_pattern, $validUserPatterns, true)) {
            $username_pattern = 'tech_short_year_roll';
        }

        $allow_roll_login          = !empty($data['allow_roll_login']) ? 1 : 0;
        $force_password_change     = !empty($data['force_password_change']) ? 1 : 0;
        $allow_portal_self_service = !empty($data['allow_portal_self_service']) ? 1 : 0;

        $min_password_length = (int)($data['min_password_length'] ?? 6);
        if ($min_password_length < 4) $min_password_length = 4;
        if ($min_password_length > 32) $min_password_length = 32;

        $stmt = $this->conn->prepare("
            INSERT INTO student_credential_settings (
                institution_id, password_pattern, password_prefix, fixed_password,
                dob_format, roll_transform, username_prefix, username_pattern,
                allow_roll_login, force_password_change, allow_portal_self_service,
                min_password_length
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                password_pattern = VALUES(password_pattern),
                password_prefix = VALUES(password_prefix),
                fixed_password = VALUES(fixed_password),
                dob_format = VALUES(dob_format),
                roll_transform = VALUES(roll_transform),
                username_prefix = VALUES(username_prefix),
                username_pattern = VALUES(username_pattern),
                allow_roll_login = VALUES(allow_roll_login),
                force_password_change = VALUES(force_password_change),
                allow_portal_self_service = VALUES(allow_portal_self_service),
                min_password_length = VALUES(min_password_length)
        ");

        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Failed to prepare settings update: ' . $this->conn->error];
        }

        $stmt->bind_param(
            "isssssssiiii",
            $this->institutionId,
            $password_pattern,
            $password_prefix,
            $fixed_password,
            $dob_format,
            $roll_transform,
            $username_prefix,
            $username_pattern,
            $allow_roll_login,
            $force_password_change,
            $allow_portal_self_service,
            $min_password_length
        );

        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            return ['status' => 'error', 'message' => 'Database save failed: ' . $err];
        }
        $stmt->close();

        logAdminAction(
            $this->conn,
            $this->institutionId,
            $userEmail,
            "STUDENT_CREDENTIAL_SETTINGS_UPDATE",
            "Updated student password & credential policy (Pattern: $password_pattern, Roll Login: $allow_roll_login, Force Change: $force_password_change)"
        );

        return ['status' => 'success', 'message' => 'Student credential settings updated successfully.'];
    }

    /**
     * Transform roll number based on institutional format rules
     */
    public function formatRollNumber(string $rollNo, string $transform): string {
        $trimmed = trim($rollNo);
        switch ($transform) {
            case 'clean':
                return preg_replace('/[^a-zA-Z0-9]/', '', $trimmed);
            case 'upper':
                return strtoupper($trimmed);
            case 'lower':
                return strtolower($trimmed);
            case 'raw':
            default:
                return $trimmed;
        }
    }

    /**
     * Generate password according to institutional rules
     */
    public function generateDefaultPassword(array $studentData, ?array $settings = null): string {
        if ($settings === null) {
            $settings = $this->getSettings();
        }

        $pattern   = $settings['password_pattern'] ?? 'prefix_roll';
        $prefix    = $settings['password_prefix'] ?? 'Std@';
        $transform = $settings['roll_transform'] ?? 'raw';
        $fixed     = $settings['fixed_password'] ?? 'Scholar@123';
        $dobFmt    = $settings['dob_format'] ?? 'dmY';

        $rollNo = (string)($studentData['roll_no'] ?? '');
        $dob    = (string)($studentData['dob'] ?? '');
        $formattedRoll = $this->formatRollNumber($rollNo, $transform);

        switch ($pattern) {
            case 'roll_number':
                return !empty($formattedRoll) ? $formattedRoll : (!empty($fixed) ? $fixed : 'Pass@1234');

            case 'prefix_roll':
                return !empty($formattedRoll) ? ($prefix . $formattedRoll) : (!empty($fixed) ? $fixed : 'Pass@1234');

            case 'dob':
                if (!empty($dob) && strtotime($dob)) {
                    return date($dobFmt, strtotime($dob));
                }
                // Fallback if DOB is not provided
                return !empty($formattedRoll) ? ($prefix . $formattedRoll) : $fixed;

            case 'fixed':
                return !empty($fixed) ? $fixed : 'Scholar@123';

            case 'random_memorable':
                // Readable 8-char pattern: 2 consonants/vowels, uppercase, symbol, 3 digits
                $words = ['Alpha', 'Falcon', 'Delta', 'Eagle', 'Swift', 'Solar', 'Orbit', 'Pulse', 'Cyber', 'Titan', 'Viper', 'Nexus'];
                $word = $words[random_int(0, count($words) - 1)];
                $digits = str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
                return $word . '#' . $digits;

            case 'random_hex':
            default:
                return substr(bin2hex(random_bytes(6)), 0, 10);
        }
    }

    /**
     * Resolve the password that is safe to print on a credential slip.
     */
    public function resolvePrintablePassword(array $studentData, array $settings, ?string $recentPlainPassword = null): string {
        if ($recentPlainPassword !== null && $recentPlainPassword !== '') {
            return $recentPlainPassword;
        }

        $privateMask = '•••••••• (Private / Set by Student)';
        $pattern = $settings['password_pattern'] ?? 'prefix_roll';
        if ((int)($studentData['force_password_change'] ?? 1) !== 1 || !in_array($pattern, ['prefix_roll', 'roll_number', 'dob', 'fixed'], true)) {
            return $privateMask;
        }

        $candidatePassword = $this->generateDefaultPassword($studentData, $settings);
        return (!empty($studentData['password_hash']) && password_verify($candidatePassword, $studentData['password_hash']))
            ? $candidatePassword
            : $privateMask;
    }

    /**
     * Generate standard username according to institutional rules
     */
    public function generateUsername(string $rollNo, string $studentName = '', ?array $settings = null, array $studentData = []): string {
        if ($settings === null) {
            $settings = $this->getSettings();
        }

        $pattern = $settings['username_pattern'] ?? 'tech_short_year_roll';
        $prefix  = $settings['username_prefix'] ?? 'std';
        $currYear = date('Y');
        $cleanRoll = preg_replace('/[^a-z0-9]/', '', strtolower(trim($rollNo)));

        if ($pattern === 'roll_only' && !empty($cleanRoll)) {
            $base = $cleanRoll;
        } elseif ($pattern === 'tech_full_year_roll' || $pattern === 'tech_short_year_roll') {
            $techCode = $this->resolveTechnologyCode($studentData);
            $year = $this->resolveUsernameSessionYear($studentData, $pattern === 'tech_short_year_roll');
            $base = $techCode . $year . $this->extractRollSerialForUsername($rollNo);
        } else {
            $base = $prefix . $currYear . $cleanRoll;
        }

        if (empty($base)) {
            $cleanName = preg_replace('/[^a-z0-9]/', '', strtolower(explode(' ', trim($studentName))[0] ?? ''));
            $base = $prefix . $currYear . ($cleanName ?: 'user' . random_int(100, 999));
        }

        // Uniqueness retry check in users table
        $excludeUserId = (int)($studentData['exclude_user_id'] ?? 0);
        $attempt = 0;
        $maxAttempts = 15;
        do {
            $attempt++;
            $candidate = ($attempt === 1) ? $base : ($base . $attempt);

            $stmt = $this->conn->prepare("SELECT id FROM users WHERE username = ?" . ($excludeUserId > 0 ? " AND id != ?" : "") . " LIMIT 1");
            if (!$stmt) {
                return $base . random_int(100, 999);
            }
            if ($excludeUserId > 0) {
                $stmt->bind_param("si", $candidate, $excludeUserId);
            } else {
                $stmt->bind_param("s", $candidate);
            }
            $stmt->execute();
            $taken = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$taken) {
                return $candidate;
            }
        } while ($attempt < $maxAttempts);

        return $base . substr(md5(uniqid('', true)), 0, 4);
    }

    private function resolveTechnologyCode(array $studentData): string {
        foreach (['technology_code', 'tech_code', 'program_code'] as $key) {
            if (!empty($studentData[$key])) {
                return $this->cleanUsernameToken((string)$studentData[$key], 'GEN');
            }
        }

        $technologyId = (int)($studentData['technology_id'] ?? 0);
        if ($technologyId > 0) {
            $stmt = $this->conn->prepare("
                SELECT t.code, t.name
                FROM technologies t
                JOIN departments d ON d.id = t.dept_id
                WHERE t.id = ? AND d.institution_id = ?
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("ii", $technologyId, $this->institutionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $this->cleanUsernameToken((string)($row['code'] ?: $row['name']), 'GEN');
                }
            }
        }

        foreach (['technology_name', 'tech_name', 'program_name'] as $key) {
            if (!empty($studentData[$key])) {
                return $this->cleanUsernameToken((string)$studentData[$key], 'GEN');
            }
        }

        return 'GEN';
    }

    private function resolveUsernameSessionYear(array $studentData, bool $short): string {
        foreach (['session_name', 'academic_session', 'session'] as $key) {
            if (!empty($studentData[$key]) && preg_match('/(?:19|20)\d{2}/', (string)$studentData[$key], $m)) {
                return $short ? substr($m[0], -2) : $m[0];
            }
        }

        $sessionId = (int)($studentData['session_id'] ?? $studentData['academic_session_id'] ?? 0);
        if ($sessionId > 0) {
            $stmt = $this->conn->prepare("
                SELECT session_name, name
                FROM academic_sessions
                WHERE id = ? AND institution_id = ?
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("ii", $sessionId, $this->institutionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $label = (string)(($row['session_name'] ?? '') ?: ($row['name'] ?? ''));
                if (preg_match('/(?:19|20)\d{2}/', $label, $m)) {
                    return $short ? substr($m[0], -2) : $m[0];
                }
            }
        }

        $year = date('Y');
        return $short ? substr($year, -2) : $year;
    }

    private function cleanUsernameToken(string $value, string $fallback): string {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', trim($value));
        return $clean !== '' ? strtoupper($clean) : $fallback;
    }

    private function extractRollSerialForUsername(string $rollNo): string {
        $rollNo = trim($rollNo);
        if (preg_match('/(\d+)\s*$/', $rollNo, $m)) {
            return $m[1];
        }

        $parts = preg_split('/[^A-Za-z0-9]+/', $rollNo, -1, PREG_SPLIT_NO_EMPTY);
        if (!empty($parts)) {
            return strtoupper((string)end($parts));
        }

        return '0';
    }

    /**
     * Resolve student user account by Roll Number for direct Roll Number login
     */
    public function resolveUserByRollNo(string $loginIdentifier, int $institutionId): ?array {
        $settings = $this->getSettings();
        if (empty($settings['allow_roll_login'])) {
            return null;
        }

        $cleanIdentifier = trim($loginIdentifier);
        if (empty($cleanIdentifier) || strlen($cleanIdentifier) > 50) {
            return null;
        }

        $compactIdentifier = preg_replace('/[^a-zA-Z0-9]/', '', $cleanIdentifier);

        $stmt = $this->conn->prepare("
            SELECT s.id AS student_id, s.name, s.roll_no, s.username AS student_username, s.status AS student_status,
                   u.id AS user_id, u.email, u.username, u.password, u.blocked, u.suspension_reason,
                   u.is_verified, u.institution_id, u.role, u.force_password_change,
                   u.technology_id, u.department_id, u.permissions
            FROM students s
            JOIN users u ON (
                u.institution_id = s.institution_id 
                AND u.role = 'student'
                AND (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email))
            )
            WHERE s.institution_id = ?
              AND (
                  s.roll_no = ?
                  OR REPLACE(REPLACE(s.roll_no, '-', ''), ' ', '') = ?
              )
            LIMIT 1
        ");

        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("iss", $institutionId, $cleanIdentifier, $compactIdentifier);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        $stmt->close();

        return $user ?: null;
    }

    /**
     * Live search for students by roll no, name, class or username
     */
    public function searchStudentCredentials(string $query, int $limit = 25): array {
        $cleanQuery = trim($query);
        $limit = max(1, min($limit, 100));

        $sql = "
            SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username, s.status,
                   COALESCE(NULLIF(s.email, ''), u.email) AS email, s.phone, s.dob,
                   u.id AS user_id, u.blocked, u.suspension_reason, u.force_password_change, u.last_password_change, u.created_at AS user_created_at
            FROM students s
            " . self::getUserJoinClause() . "
            WHERE s.institution_id = ?
        ";

        $params = [$this->institutionId];
        $types  = "i";

        if (!empty($cleanQuery)) {
            $like = '%' . $cleanQuery . '%';
            $cleanUnpunctuated = str_replace(['-', ' ', '_'], '', $cleanQuery);
            $cleanLike = '%' . $cleanUnpunctuated . '%';

            $sql .= " AND (
                s.roll_no LIKE ?
                OR REPLACE(REPLACE(REPLACE(s.roll_no, '-', ''), ' ', ''), '_', '') LIKE ?
                OR s.name LIKE ?
                OR s.username LIKE ?
                OR s.class_name LIKE ?
                OR s.section LIKE ?
                OR s.email LIKE ?
                OR u.email LIKE ?
                OR s.phone LIKE ?
            )";
            $types .= "sssssssss";
            $params[] = $like;
            $params[] = $cleanLike;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= " ORDER BY s.id DESC LIMIT ?";
        $types .= "i";
        $params[] = $limit;

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();

        return $rows;
    }

    /**
     * Reset a single student's password to default pattern or explicit password
     */
    public function resetStudentPassword(int $studentId, ?string $customPassword, bool $usePattern, string $userEmail): array {
        if ($studentId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid student ID.'];
        }

        $s_stmt = $this->conn->prepare("
            SELECT id, name, roll_no, class_name, section, username, email, dob, session_id, technology_id
            FROM students
            WHERE id = ? AND institution_id = ?
            LIMIT 1
        ");
        if (!$s_stmt) {
            return ['status' => 'error', 'message' => 'Database error preparing student query.'];
        }
        $s_stmt->bind_param("ii", $studentId, $this->institutionId);
        if (!$s_stmt->execute()) {
            $err = $s_stmt->error;
            $s_stmt->close();
            return ['status' => 'error', 'message' => 'Database error loading student record: ' . $err];
        }
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();

        if (!$student) {
            return ['status' => 'error', 'message' => 'Student record not found.'];
        }

        $settings = $this->getSettings();
        $targetPassword = '';

        if ($usePattern || empty($customPassword)) {
            $targetPassword = $this->generateDefaultPassword($student, $settings);
        } else {
            $targetPassword = trim($customPassword);
            if (mb_strlen($targetPassword) < (int)$settings['min_password_length']) {
                return ['status' => 'error', 'message' => 'Password must be at least ' . $settings['min_password_length'] . ' characters.'];
            }
        }

        $hashed = password_hash($targetPassword, PASSWORD_DEFAULT);
        $forceChange = $settings['force_password_change'] ? 1 : 0;
        $username = trim((string)($student['username'] ?? ''));

        $this->conn->begin_transaction();
        try {
            if (empty($username)) {
                $username = $this->generateUsername($student['roll_no'], $student['name'], $settings, $student);
                $syncS = $this->conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
                if (!$syncS) {
                    throw new RuntimeException('Failed to prepare student username sync.');
                }
                $syncS->bind_param("sii", $username, $studentId, $this->institutionId);
                if (!$syncS->execute()) {
                    throw new RuntimeException('Failed to assign student username: ' . $syncS->error);
                }
                $syncS->close();
            }

            // Username is the canonical student-to-portal-account link. Email may be shared by siblings.
            $u_find = $this->conn->prepare("
                SELECT id FROM users
                WHERE institution_id = ?
                  AND role = 'student'
                  AND username = ?
                LIMIT 1
            ");
            if (!$u_find) {
                throw new RuntimeException('Failed to prepare user lookup.');
            }
            $u_find->bind_param("is", $this->institutionId, $username);
            if (!$u_find->execute()) {
                throw new RuntimeException('Failed to lookup student user account.');
            }
            $existingUser = $u_find->get_result()->fetch_assoc();
            $u_find->close();

            if ($existingUser) {
                $u_upd = $this->conn->prepare("
                    UPDATE users
                    SET password = ?, username = ?, blocked = 0, suspension_reason = NULL, is_verified = 1,
                        force_password_change = ?, last_password_change = CURRENT_TIMESTAMP
                    WHERE id = ? AND institution_id = ? AND role = 'student'
                ");
                if (!$u_upd) {
                    throw new RuntimeException('Failed to prepare student user password update.');
                }
                $userId = (int)$existingUser['id'];
                $u_upd->bind_param("ssiii", $hashed, $username, $forceChange, $userId, $this->institutionId);
                if (!$u_upd->execute()) {
                    throw new RuntimeException('Failed to update student user password: ' . $u_upd->error);
                }
                $u_upd->close();
            } else {
                // If username is already held by a non-student account (staff/admin/teacher), regenerate a unique student username
                $chkTaken = $this->conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                if (!$chkTaken) {
                    throw new RuntimeException('Failed to prepare username uniqueness check.');
                }
                $chkTaken->bind_param("s", $username);
                $chkTaken->execute();
                $isTaken = $chkTaken->get_result()->num_rows > 0;
                $chkTaken->close();

                if ($isTaken) {
                    $username = $this->generateUsername($student['roll_no'], $student['name'], $settings, $student);
                    $syncS = $this->conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
                    if (!$syncS) {
                        throw new RuntimeException('Failed to prepare student username sync.');
                    }
                    $syncS->bind_param("sii", $username, $studentId, $this->institutionId);
                    if (!$syncS->execute()) {
                        throw new RuntimeException('Failed to sync regenerated student username: ' . $syncS->error);
                    }
                    $syncS->close();
                }

                // Re-create user account if missing
                $user_email = !empty($student['email']) ? $student['email'] : null;
                $ins_u = $this->conn->prepare("
                    INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change)
                    VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)
                ");
                if (!$ins_u) {
                    throw new RuntimeException('Failed to prepare student user account creation.');
                }
                $ins_u->bind_param("issssi", $this->institutionId, $student['name'], $user_email, $username, $hashed, $forceChange);
                if (!$ins_u->execute()) {
                    throw new RuntimeException('Failed to create student user account: ' . $ins_u->error);
                }
                $ins_u->close();
            }

            logAdminAction(
                $this->conn,
                $this->institutionId,
                $userEmail,
                "STUDENT_PASSWORD_RESET",
                "Reset password for student: " . $student['name'] . " (Roll: " . $student['roll_no'] . ", User: " . $username . ")"
            );

            $this->conn->commit();

            return [
                'status'    => 'success',
                'message'   => 'Password reset successfully for ' . htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'),
                'username'  => $username,
                'password'  => $targetPassword,
                'student'   => $student,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student password reset failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Password reset failed. Please try again or contact an administrator.'];
        }
    }

    /**
     * Get deterministic student-to-user LEFT JOIN SQL clause.
     * Prevents duplicate student rows when legacy data has divergent username and email matches.
     */
    public static function getUserJoinClause(): string {
        return "LEFT JOIN users u ON u.id = COALESCE(
            (SELECT u1.id FROM users u1 WHERE u1.institution_id = s.institution_id AND u1.role = 'student' AND s.username IS NOT NULL AND s.username != '' AND u1.username = s.username LIMIT 1),
            (SELECT u2.id FROM users u2 WHERE u2.institution_id = s.institution_id AND u2.role = 'student' AND s.email IS NOT NULL AND s.email != '' AND u2.email = s.email LIMIT 1)
        )";
    }

    /**
     * Build parameterized WHERE conditions, types, and bind parameters for student credential queries.
     *
     * @param int $institutionId
     * @param array $filters Supported keys: student_id, session_id, technology_id, class_name, section, selected_ids, status, uninitialized_only
     * @return array{where_sql: string, types: string, params: array}
     */
    public static function buildCredentialFilterConditions(int $institutionId, array $filters): array {
        $conditions = ["s.institution_id = ?"];
        $params = [$institutionId];
        $types = "i";

        if (!empty($filters['student_id'])) {
            $conditions[] = "s.id = ?";
            $params[] = (int)$filters['student_id'];
            $types .= "i";
        }
        if (!empty($filters['session_id'])) {
            $conditions[] = "s.session_id = ?";
            $params[] = (int)$filters['session_id'];
            $types .= "i";
        }
        if (!empty($filters['technology_id'])) {
            $conditions[] = "s.technology_id = ?";
            $params[] = (int)$filters['technology_id'];
            $types .= "i";
        }
        if (!empty($filters['class_name'])) {
            $conditions[] = "s.class_name = ?";
            $params[] = trim((string)$filters['class_name']);
            $types .= "s";
        }
        if (!empty($filters['section'])) {
            $conditions[] = "s.section = ?";
            $params[] = trim((string)$filters['section']);
            $types .= "s";
        }

        // Selected specific IDs override all enrollment status filters (e.g. for chunked batch execution)
        if (!empty($filters['selected_ids']) && is_array($filters['selected_ids'])) {
            $cleanIds = array_filter(array_map('intval', $filters['selected_ids']), fn($id) => $id > 0);
            if (!empty($cleanIds)) {
                $conditions[] = "s.id IN (" . implode(',', $cleanIds) . ")";
            }
        } else {
            if (!empty($filters['status'])) {
                if (trim((string)$filters['status']) === 'all') {
                    // Include all statuses
                } else {
                    $conditions[] = "s.status = ?";
                    $params[] = trim((string)$filters['status']);
                    $types .= "s";
                }
            } else {
                $conditions[] = "s.status IN ('active', 'pending_payment')";
            }
        }

        if (!empty($filters['uninitialized_only'])) {
            $conditions[] = "(u.id IS NULL OR s.username IS NULL OR s.username = '' OR u.password IS NULL OR u.password = '')";
        }

        return [
            'where_sql' => implode(" AND ", $conditions),
            'types'     => $types,
            'params'    => $params,
        ];
    }

    /**
     * Get pre-reset matched student counts (total, uninitialized, already initialized)
     */
    public function getBatchStudentCount(array $filters): array {
        $filterMeta = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $userJoin = self::getUserJoinClause();

        $sql = "
            SELECT COUNT(*) AS total_count,
                   SUM(CASE WHEN (u.id IS NULL OR s.username IS NULL OR s.username = '' OR u.password IS NULL OR u.password = '') THEN 1 ELSE 0 END) AS uninitialized_count
            FROM students s
            {$userJoin}
            WHERE {$filterMeta['where_sql']}
        ";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['total' => 0, 'uninitialized' => 0, 'initialized' => 0];
        }

        $stmt->bind_param($filterMeta['types'], ...$filterMeta['params']);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['total' => 0, 'uninitialized' => 0, 'initialized' => 0];
        }

        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $total = (int)($res['total_count'] ?? 0);
        $uninitialized = (int)($res['uninitialized_count'] ?? 0);
        $initialized = max(0, $total - $uninitialized);

        return [
            'total'         => $total,
            'uninitialized' => $uninitialized,
            'initialized'   => $initialized,
        ];
    }

    /**
     * Get ordered list of matching student IDs for chunked execution
     */
    public function getBatchStudentIds(array $filters): array {
        $filterMeta = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $userJoin = self::getUserJoinClause();

        $sql = "
            SELECT s.id
            FROM students s
            {$userJoin}
            WHERE {$filterMeta['where_sql']}
            ORDER BY s.class_name ASC, s.section ASC, s.roll_no ASC
        ";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param($filterMeta['types'], ...$filterMeta['params']);
        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }

        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int)$row['id'];
        }
        $stmt->close();

        return $ids;
    }

    public function getSlipRoster(array $filters): array {
        unset($filters['uninitialized_only']);
        $filter = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $status = (string)($filters['slip_status'] ?? '');
        $where = $filter['where_sql'];
        if ($status === 'unmarked') $where .= ' AND css.id IS NULL';
        elseif ($status === 'printed') $where .= " AND css.status IN ('printed','delivered')";
        elseif ($status === 'delivered') $where .= " AND css.status = 'delivered'";
        $sql = "SELECT s.id, s.name, s.roll_no, COALESCE(css.status, 'unmarked') AS slip_status
            FROM students s LEFT JOIN student_credential_slip_status css
              ON css.institution_id = s.institution_id AND css.student_id = s.id AND css.session_id = s.session_id
            WHERE $where
            ORDER BY LEFT(s.roll_no, LENGTH(s.roll_no) - LENGTH(SUBSTRING_INDEX(s.roll_no, '-', -1))),
                     CAST(SUBSTRING_INDEX(s.roll_no, '-', -1) AS UNSIGNED), s.roll_no, s.id LIMIT 500";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($filter['types'], ...$filter['params']);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function markSlipStatus(array $ids, string $status, string $actor): array {
        if (!$ids || count($ids) > 500 || array_filter($ids, fn($id) => !is_scalar($id) || !ctype_digit((string)$id))
            || !in_array($status, ['unmarked', 'printed', 'delivered'], true)) {
            return ['status' => 'error', 'message' => 'Select 1–500 students and a valid slip status.'];
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        try {
            $this->conn->begin_transaction();
            $find = $this->conn->prepare('SELECT session_id FROM students WHERE institution_id = ? AND id = ? FOR UPDATE');
            $save = $this->conn->prepare("INSERT INTO student_credential_slip_status (institution_id, student_id, session_id, status, updated_by)
                VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status=VALUES(status), updated_at=CURRENT_TIMESTAMP, updated_by=VALUES(updated_by)");
            $clear = $this->conn->prepare('DELETE FROM student_credential_slip_status WHERE institution_id = ? AND student_id = ? AND session_id = ?');
            foreach ($ids as $id) {
                if ($id <= 0) throw new DomainException('Invalid student selection.');
                $find->bind_param('ii', $this->institutionId, $id);
                $find->execute();
                $student = $find->get_result()->fetch_assoc();
                if (!$student || (int)$student['session_id'] <= 0) throw new DomainException('A selected student is unavailable or has no session.');
                $session = (int)$student['session_id'];
                if ($status === 'unmarked') {
                    $clear->bind_param('iii', $this->institutionId, $id, $session);
                    $clear->execute();
                } else {
                    $save->bind_param('iiiss', $this->institutionId, $id, $session, $status, $actor);
                    $save->execute();
                }
            }
            $this->conn->commit();
            logAdminAction($this->conn, $this->institutionId, $actor, 'CREDENTIAL_SLIP_STATUS_UPDATE', 'Marked credential slip status ' . $status . ' for student IDs ' . implode(',', $ids) . '.');
            return ['status' => 'success', 'message' => count($ids) . ' slip statuses updated.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Could not update slip status.'];
        }
    }

    public function copyIdCardStatus(array $filters, string $actor, bool $preview = false): array {
        if ((int)($filters['session_id'] ?? 0) <= 0) {
            return ['status' => 'error', 'message' => 'Select an academic session first.'];
        }
        unset($filters['uninitialized_only'], $filters['selected_ids']);
        $filter = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $from = "FROM students s JOIN student_id_card_status ic
            ON ic.institution_id = s.institution_id AND ic.student_id = s.id AND ic.session_id = s.session_id
            LEFT JOIN student_credential_slip_status css
            ON css.institution_id = s.institution_id AND css.student_id = s.id AND css.session_id = s.session_id
            WHERE {$filter['where_sql']} AND css.id IS NULL";
        try {
            if (!$preview) $this->conn->begin_transaction();
            $count = $this->conn->prepare("SELECT COUNT(*) AS total $from");
            $count->bind_param($filter['types'], ...$filter['params']);
            $count->execute();
            $total = (int)$count->get_result()->fetch_assoc()['total'];
            $count->close();
            if ($total > 500) throw new DomainException('More than 500 matches. Narrow the program or class filter.');
            if ($preview) return ['status' => 'success', 'count' => $total];
            $insert = $this->conn->prepare("INSERT IGNORE INTO student_credential_slip_status (institution_id, student_id, session_id, status, updated_by)
                SELECT s.institution_id, s.id, s.session_id, ic.status, ? $from");
            $types = 's' . $filter['types'];
            $params = array_merge([$actor], $filter['params']);
            $insert->bind_param($types, ...$params);
            $insert->execute();
            $copied = $insert->affected_rows;
            $insert->close();
            $this->conn->commit();
            if ($copied) logAdminAction($this->conn, $this->institutionId, $actor, 'CREDENTIAL_SLIP_STATUS_UPDATE', 'Copied ID card status to ' . $copied . ' previously unmarked credential slips.');
            return ['status' => 'success', 'count' => $copied, 'message' => $copied . ' slip statuses copied from ID cards.'];
        } catch (Throwable $e) {
            if (!$preview) $this->conn->rollback();
            return ['status' => 'error', 'message' => $e instanceof DomainException ? $e->getMessage() : 'Could not copy ID card statuses.'];
        }
    }

    /**
     * Batch reset student credentials by class/section/technology and export CSV + printable slips
     */
    public function batchResetCredentials(array $filters, ?string $overridePassword, string $userEmail): array {
        $settings = $this->getSettings();
        $overridePassword = ($overridePassword !== null) ? trim($overridePassword) : null;
        if (!empty($overridePassword)) {
            $minLen = (int)($settings['min_password_length'] ?? 6);
            if (mb_strlen($overridePassword) < $minLen) {
                return [
                    'status'  => 'error',
                    'message' => "Override password must be at least {$minLen} characters."
                ];
            }
        }
        $filterMeta = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $userJoin = self::getUserJoinClause();

        $sql = "
            SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username, s.email, s.dob,
                   s.session_id, s.technology_id, sess.session_name, sess.name AS academic_session,
                   t.code AS technology_code, t.name AS technology_name,
                   u.id AS user_id,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            LEFT JOIN academic_sessions sess ON sess.id = s.session_id AND sess.institution_id = s.institution_id
            LEFT JOIN (technologies t JOIN departments td ON td.id = t.dept_id)
              ON t.id = s.technology_id AND td.institution_id = s.institution_id
            {$userJoin}
            WHERE {$filterMeta['where_sql']}
            ORDER BY s.class_name ASC, s.section ASC, s.roll_no ASC
        ";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Failed to prepare batch query: ' . $this->conn->error];
        }

        $stmt->bind_param($filterMeta['types'], ...$filterMeta['params']);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            return ['status' => 'error', 'message' => 'Failed to load batch students: ' . $err];
        }
        $res = $stmt->get_result();
        $students = [];
        while ($row = $res->fetch_assoc()) {
            $students[] = $row;
        }
        $stmt->close();

        if (empty($students)) {
            return ['status' => 'error', 'message' => 'No matching student records found for the selected filters.'];
        }

        $forceChange = $settings['force_password_change'] ? 1 : 0;
        $csvRows = [];
        $csvRows[] = ['Roll No', 'Student Name', 'Class', 'Section', 'Username', 'Initial Password', 'Status'];
        $slips = [];

        $this->conn->begin_transaction();
        try {
            $u_upd_id = $this->conn->prepare("
                UPDATE users
                SET password = ?, username = ?, blocked = 0, suspension_reason = NULL, is_verified = 1,
                    force_password_change = ?, last_password_change = CURRENT_TIMESTAMP
                WHERE id = ? AND institution_id = ? AND role = 'student'
            ");

            $sync_stmt = $this->conn->prepare("
                UPDATE students SET username = ? WHERE id = ? AND institution_id = ?
            ");

            $ins_user = $this->conn->prepare("
                INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change)
                VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)
            ");

            $chk_user = $this->conn->prepare("SELECT id, role FROM users WHERE username = ? AND institution_id = ? LIMIT 1");

            if (!$u_upd_id || !$sync_stmt || !$ins_user || !$chk_user) {
                throw new RuntimeException('Failed to prepare batch credential reset statements.');
            }

            $batchCost = 10;

            foreach ($students as $stu) {
                $plainPass = !empty($overridePassword) 
                    ? trim($overridePassword) 
                    : $this->generateDefaultPassword($stu, $settings);

                // Run bcrypt per-user to ensure each student receives a cryptographically unique salt
                $hashedPass = password_hash($plainPass, PASSWORD_DEFAULT, ['cost' => $batchCost]);

                $username = trim((string)($stu['username'] ?? ''));

                if (empty($username)) {
                    $username = $this->generateUsername($stu['roll_no'], $stu['name'], $settings, $stu);
                }
                $sync_stmt->bind_param("sii", $username, $stu['id'], $this->institutionId);
                if (!$sync_stmt->execute()) {
                    throw new RuntimeException('Failed to sync student username for ' . $stu['roll_no'] . ': ' . $sync_stmt->error);
                }

                $targetUserId = !empty($stu['user_id']) ? (int)$stu['user_id'] : 0;

                if ($targetUserId > 0) {
                    $u_upd_id->bind_param("ssiii", $hashedPass, $username, $forceChange, $targetUserId, $this->institutionId);
                    if (!$u_upd_id->execute()) {
                        throw new RuntimeException('Failed to update credentials for user ID ' . $targetUserId . ' (' . $stu['roll_no'] . '): ' . $u_upd_id->error);
                    }
                } else {
                    $chk_user->bind_param("si", $username, $this->institutionId);
                    if (!$chk_user->execute()) {
                        throw new RuntimeException('Failed to verify user account existence for ' . $stu['roll_no'] . '.');
                    }
                    $chkRow = $chk_user->get_result()->fetch_assoc();

                    if ($chkRow && ($chkRow['role'] ?? '') === 'student') {
                        $targetUserId = (int)$chkRow['id'];
                        $u_upd_id->bind_param("ssiii", $hashedPass, $username, $forceChange, $targetUserId, $this->institutionId);
                        if (!$u_upd_id->execute()) {
                            throw new RuntimeException('Failed to update credentials for existing student user ' . $username . ': ' . $u_upd_id->error);
                        }
                    } else {
                        // Protect non-student accounts from overwrite upon username collision
                        if ($chkRow && ($chkRow['role'] ?? '') !== 'student') {
                            $username = $this->generateUsername($stu['roll_no'], $stu['name'], $settings, $stu);
                            $sync_stmt->bind_param("sii", $username, $stu['id'], $this->institutionId);
                            $sync_stmt->execute();
                        }

                        $sEmail = !empty($stu['email']) ? $stu['email'] : null;
                        $ins_user->bind_param("issssi", $this->institutionId, $stu['name'], $sEmail, $username, $hashedPass, $forceChange);
                        if (!$ins_user->execute()) {
                            throw new RuntimeException('Failed to create user account for ' . $stu['roll_no'] . ': ' . $ins_user->error);
                        }
                        $targetUserId = (int)$ins_user->insert_id;
                    }
                }

                $csvRows[] = [
                    $stu['roll_no'],
                    $stu['name'],
                    $stu['class_name'],
                    $stu['section'],
                    $username,
                    $plainPass,
                    'Active / Credentials Reset'
                ];

                $slips[] = [
                    'id'               => $stu['id'],
                    'user_id'          => $targetUserId,
                    'name'             => $stu['name'],
                    'roll_no'          => $stu['roll_no'],
                    'class_name'       => $stu['class_name'],
                    'section'          => $stu['section'],
                    'username'         => $username,
                    'password'         => $plainPass,
                    'institution_name' => $stu['institution_name'] ?? 'ScholarAIMS',
                    'force_change'     => $forceChange,
                ];
            }

            if ($u_upd_id) $u_upd_id->close();
            if ($sync_stmt) $sync_stmt->close();
            if ($ins_user) $ins_user->close();
            if ($chk_user) $chk_user->close();

            if (empty($filters['skip_audit_log'])) {
                logAdminAction(
                    $this->conn,
                    $this->institutionId,
                    $userEmail,
                    "STUDENT_BATCH_CREDENTIAL_RESET",
                    "Batch reset credentials for " . count($students) . " students using pattern: " . $settings['password_pattern']
                );
            }

            $this->conn->commit();

            // Format CSV String
            $output = fopen('php://temp', 'r+');
            foreach ($csvRows as $r) {
                fputcsv($output, $r);
            }
            rewind($output);
            $csvContent = stream_get_contents($output);
            fclose($output);

            return [
                'status'    => 'success',
                'count'     => count($students),
                'csv'       => $csvContent,
                'slips'     => $slips,
                'message'   => 'Successfully reset credentials for ' . count($students) . ' students.'
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student batch credential reset failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Batch credential reset failed. Please try again or contact an administrator.'];
        }
    }

    /**
     * Interactive preview for sandbox / configuration testing
     */
    public function previewPattern(array $previewConfig): array {
        $dummy = [
            'name'    => 'Muhammad Mudassir',
            'roll_no' => '25-CH-01',
            'dob'     => '2006-05-14',
            'technology_code' => 'CH',
            'session_name' => '2026-2027',
        ];

        $pass = $this->generateDefaultPassword($dummy, $previewConfig);
        $user = $this->generateUsername($dummy['roll_no'], $dummy['name'], $previewConfig, $dummy);

        return [
            'status'             => 'success',
            'sample_student'     => $dummy['name'],
            'sample_roll'        => $dummy['roll_no'],
            'sample_dob'         => $dummy['dob'],
            'generated_password' => $pass,
            'generated_username' => $user,
        ];
    }

    /**
     * Fetch single student credential slip row
     */
    public function getStudentSlipData(int $studentId): ?array {
        $sStmt = $this->conn->prepare("
            SELECT s.id, s.name, s.roll_no, s.class_name, s.section, s.username, s.dob,
                   u.force_password_change, u.password AS password_hash,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            LEFT JOIN users u ON u.id = COALESCE(
                (SELECT u1.id FROM users u1 WHERE u1.institution_id = s.institution_id AND u1.role = 'student' AND s.username IS NOT NULL AND s.username != '' AND u1.username = s.username LIMIT 1),
                (SELECT u2.id FROM users u2 WHERE u2.institution_id = s.institution_id AND u2.role = 'student' AND s.email IS NOT NULL AND s.email != '' AND u2.email = s.email LIMIT 1)
            )
            WHERE s.id = ? AND s.institution_id = ?
            LIMIT 1
        ");
        if (!$sStmt) {
            return null;
        }
        $sStmt->bind_param("ii", $studentId, $this->institutionId);
        $sStmt->execute();
        $row = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();
        return $row ?: null;
    }

    /**
     * Fetch filter-based students for credential slips
     */
    public function getFilterSlipData(array $filters, int $limit = 500): array {
        $filterMeta = self::buildCredentialFilterConditions($this->institutionId, $filters);
        $userJoin = self::getUserJoinClause();

        $sql = "
            SELECT s.id, s.name, s.roll_no, s.class_name, s.section, s.username, s.dob,
                   u.force_password_change, u.password AS password_hash,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            {$userJoin}
            WHERE {$filterMeta['where_sql']}
            ORDER BY s.roll_no ASC
            LIMIT ?
        ";
        $types = $filterMeta['types'] . "i";
        $params = array_merge($filterMeta['params'], [$limit]);

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    /**
     * Get filter dropdown options for credential management UI
     */
    public function getFilterDropdownOptions(): array {
        $sessions = [];
        $sessionsQuery = $this->conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($sessionsQuery) {
            $sessionsQuery->bind_param("i", $this->institutionId);
            $sessionsQuery->execute();
            $sRes = $sessionsQuery->get_result();
            while ($r = $sRes->fetch_assoc()) $sessions[] = $r;
            $sessionsQuery->close();
        }

        $technologies = [];
        $techQuery = $this->conn->prepare("
            SELECT t.id, t.name, t.code, d.name AS department_name
            FROM technologies t
            JOIN departments d ON d.id = t.dept_id AND d.institution_id = ?
            ORDER BY t.name ASC
        ");
        if ($techQuery) {
            $techQuery->bind_param("i", $this->institutionId);
            $techQuery->execute();
            $tRes = $techQuery->get_result();
            while ($r = $tRes->fetch_assoc()) $technologies[] = $r;
            $techQuery->close();
        }

        $configured = (new AcademicClassService($this->conn, $this->institutionId))->getActiveClasses();
        $classList = array_column($configured, 'class_name');
        if (!$classList) {
            $classQuery = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' ORDER BY class_name ASC");
            if ($classQuery) {
                $classQuery->bind_param('i', $this->institutionId);
                $classQuery->execute();
                $classList = array_column($classQuery->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $classQuery->close();
            }
        }

        $sectionList = [];
        $secQuery = $this->conn->prepare("SELECT DISTINCT section FROM students WHERE institution_id = ? AND section != '' ORDER BY section ASC");
        if ($secQuery) {
            $secQuery->bind_param("i", $this->institutionId);
            $secQuery->execute();
            $secRes = $secQuery->get_result();
            while ($r = $secRes->fetch_assoc()) $sectionList[] = $r['section'];
            $secQuery->close();
        }

        return [
            'sessions'     => $sessions,
            'technologies' => $technologies,
            'classList'    => $classList,
            'sectionList'  => $sectionList,
        ];
    }

    /**
     * Get password status (force change status and password hash) for a user
     */
    public function getUserPasswordStatus(int $userId): ?array {
        if ($userId <= 0) return null;
        $stmt = $this->conn->prepare("SELECT force_password_change, password FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $userId, $this->institutionId);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();
        if (!$row) return null;
        return [
            'force_password_change' => (int)($row['force_password_change'] ?? 0) === 1,
            'password_hash'         => (string)($row['password'] ?? ''),
        ];
    }

    /**
     * Update user password for student portal self-service
     */
    public function updatePortalPassword(int $userId, string $newPassword, ?int $studentId = null): bool {
        if ($userId <= 0 || $newPassword === '') return false;
        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->conn->prepare("UPDATE users SET password = ?, force_password_change = 0, last_password_change = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param("sii", $hashed, $userId, $this->institutionId);
        $success = $stmt->execute() && ($stmt->affected_rows === 1);
        $stmt->close();
        if ($success) {
            require_once __DIR__ . '/AuditEventService.php';
            (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institutionId,
                'actor_category' => 'student',
                'actor_user_id' => $userId,
                'actor_student_id' => $studentId,
                'action_code' => 'STUDENT_PASSWORD_CHANGED',
                'module' => 'student',
                'target_type' => 'user',
                'target_id' => (string)$userId,
                'target_label' => 'Student User #' . $userId,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'student_activity',
                'summary' => "Student updated portal password",
                'details' => "Student self-service portal password updated successfully for user ID {$userId}.",
                'metadata' => [
                    'user_id' => $userId,
                    'student_id' => $studentId,
                ],
            ]);
        }
        return $success;
    }
}
