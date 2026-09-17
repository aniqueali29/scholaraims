<?php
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
            'username_pattern'          => 'prefix_year_roll',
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
        $validUserPatterns = ['prefix_year_roll', 'roll_only', 'custom'];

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

        $username_pattern = trim((string)($data['username_pattern'] ?? 'prefix_year_roll'));
        if (!in_array($username_pattern, $validUserPatterns, true)) {
            $username_pattern = 'prefix_year_roll';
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
    public function generateUsername(string $rollNo, string $studentName = '', ?array $settings = null): string {
        if ($settings === null) {
            $settings = $this->getSettings();
        }

        $pattern = $settings['username_pattern'] ?? 'prefix_year_roll';
        $prefix  = $settings['username_prefix'] ?? 'std';
        $currYear = date('Y');
        $cleanRoll = preg_replace('/[^a-z0-9]/', '', strtolower(trim($rollNo)));

        if ($pattern === 'roll_only' && !empty($cleanRoll)) {
            $base = $cleanRoll;
        } else {
            $base = $prefix . $currYear . $cleanRoll;
        }

        if (empty($base)) {
            $cleanName = preg_replace('/[^a-z0-9]/', '', strtolower(explode(' ', trim($studentName))[0] ?? ''));
            $base = $prefix . $currYear . ($cleanName ?: 'user' . random_int(100, 999));
        }

        // Uniqueness retry check in users table
        $attempt = 0;
        $maxAttempts = 15;
        do {
            $attempt++;
            $candidate = ($attempt === 1) ? $base : ($base . $attempt);

            $stmt = $this->conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            if (!$stmt) {
                return $base . random_int(100, 999);
            }
            $stmt->bind_param("s", $candidate);
            $stmt->execute();
            $taken = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$taken) {
                return $candidate;
            }
        } while ($attempt < $maxAttempts);

        return $base . substr(md5(uniqid('', true)), 0, 4);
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
            SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username, s.status, s.email, s.phone, s.dob,
                   u.id AS user_id, u.blocked, u.suspension_reason, u.force_password_change, u.last_password_change, u.created_at AS user_created_at
            FROM students s
            LEFT JOIN users u ON (
                u.institution_id = s.institution_id 
                AND u.role = 'student'
                AND (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email))
            )
            WHERE s.institution_id = ?
        ";

        $params = [$this->institutionId];
        $types  = "i";

        if (!empty($cleanQuery)) {
            $like = '%' . $cleanQuery . '%';
            $sql .= " AND (s.roll_no LIKE ? OR s.name LIKE ? OR s.username LIKE ? OR s.class_name LIKE ?)";
            $types .= "ssss";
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
            SELECT id, name, roll_no, class_name, section, username, email, dob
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
            // Check if user account exists
            $u_find = $this->conn->prepare("
                SELECT id FROM users 
                WHERE institution_id = ? AND role = 'student'
                  AND ((username = ? AND ? != '') OR (email = ? AND ? != ''))
                LIMIT 1
            ");
            if (!$u_find) {
                throw new RuntimeException('Failed to prepare user lookup.');
            }
            $email = trim((string)($student['email'] ?? ''));
            $u_find->bind_param("issss", $this->institutionId, $username, $username, $email, $email);
            if (!$u_find->execute()) {
                throw new RuntimeException('Failed to lookup student user account.');
            }
            $existingUser = $u_find->get_result()->fetch_assoc();
            $u_find->close();

            if ($existingUser) {
                $u_upd = $this->conn->prepare("
                    UPDATE users
                    SET password = ?, blocked = 0, suspension_reason = NULL,
                        force_password_change = ?, last_password_change = CURRENT_TIMESTAMP
                    WHERE id = ? AND institution_id = ?
                ");
                if (!$u_upd) {
                    throw new RuntimeException('Failed to prepare student user password update.');
                }
                $userId = (int)$existingUser['id'];
                $u_upd->bind_param("siii", $hashed, $forceChange, $userId, $this->institutionId);
                if (!$u_upd->execute() || $u_upd->affected_rows !== 1) {
                    throw new RuntimeException('Failed to update student user password.');
                }
                $u_upd->close();
            } else {
                // Re-create user account if missing
                if (empty($username)) {
                    $username = $this->generateUsername($student['roll_no'], $student['name'], $settings);
                    $syncS = $this->conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
                    if (!$syncS) {
                        throw new RuntimeException('Failed to prepare student username sync.');
                    }
                    $syncS->bind_param("sii", $username, $studentId, $this->institutionId);
                    if (!$syncS->execute() || $syncS->affected_rows !== 1) {
                        throw new RuntimeException('Failed to assign student username.');
                    }
                    $syncS->close();
                }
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
                    throw new RuntimeException('Failed to create student user account.');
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
            return ['status' => 'error', 'message' => 'Password reset failed: ' . $e->getMessage()];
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

        $conditions = ["s.institution_id = ?"];
        $types = "i";
        $params = [$this->institutionId];

        if (!empty($filters['session_id'])) {
            $conditions[] = "s.session_id = ?";
            $types .= "i";
            $params[] = (int)$filters['session_id'];
        }
        if (!empty($filters['technology_id'])) {
            $conditions[] = "s.technology_id = ?";
            $types .= "i";
            $params[] = (int)$filters['technology_id'];
        }
        if (!empty($filters['class_name'])) {
            $conditions[] = "s.class_name = ?";
            $types .= "s";
            $params[] = trim($filters['class_name']);
        }
        if (!empty($filters['section'])) {
            $conditions[] = "s.section = ?";
            $types .= "s";
            $params[] = trim($filters['section']);
        }
        if (!empty($filters['status'])) {
            $conditions[] = "s.status = ?";
            $types .= "s";
            $params[] = trim($filters['status']);
        } else {
            $conditions[] = "s.status IN ('active', 'pending_payment')";
        }

        // Selected specific IDs override
        if (!empty($filters['selected_ids']) && is_array($filters['selected_ids'])) {
            $cleanIds = array_filter(array_map('intval', $filters['selected_ids']), fn($id) => $id > 0);
            if (!empty($cleanIds)) {
                $conditions = ["s.institution_id = ?", "s.id IN (" . implode(',', $cleanIds) . ")"];
                $types = "i";
                $params = [$this->institutionId];
            }
        }

        $sql = "
            SELECT s.id, s.roll_no, s.name, s.class_name, s.section, s.username, s.email, s.dob,
                   inst.institution_name AS institution_name
            FROM students s
            JOIN institutions inst ON inst.id = s.institution_id
            WHERE " . implode(" AND ", $conditions) . "
            ORDER BY s.class_name ASC, s.section ASC, s.roll_no ASC
        ";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Failed to prepare batch query: ' . $this->conn->error];
        }

        $stmt->bind_param($types, ...$params);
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
            $u_upd = $this->conn->prepare("
                UPDATE users
                SET password = ?, blocked = 0, suspension_reason = NULL,
                    force_password_change = ?, last_password_change = CURRENT_TIMESTAMP
                WHERE institution_id = ? AND role = 'student'
                  AND username = ?
            ");

            $sync_stmt = $this->conn->prepare("
                UPDATE students SET username = ? WHERE id = ? AND institution_id = ?
            ");

            $ins_user = $this->conn->prepare("
                INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, last_password_change)
                VALUES (?, ?, ?, ?, ?, 'student', 1, ?, CURRENT_TIMESTAMP)
            ");

            if (!$u_upd || !$sync_stmt || !$ins_user) {
                throw new RuntimeException('Failed to prepare batch credential reset statements.');
            }

            foreach ($students as $stu) {
                $plainPass = !empty($overridePassword) 
                    ? trim($overridePassword) 
                    : $this->generateDefaultPassword($stu, $settings);

                $hashedPass = password_hash($plainPass, PASSWORD_DEFAULT);
                $username = trim((string)($stu['username'] ?? ''));

                if (empty($username)) {
                    $username = $this->generateUsername($stu['roll_no'], $stu['name'], $settings);
                    $sync_stmt->bind_param("sii", $username, $stu['id'], $this->institutionId);
                    if (!$sync_stmt->execute() || $sync_stmt->affected_rows !== 1) {
                        throw new RuntimeException('Failed to assign username for ' . $stu['roll_no'] . '.');
                    }
                }

                // Update user password
                $u_upd->bind_param("siis", $hashedPass, $forceChange, $this->institutionId, $username);
                if (!$u_upd->execute()) {
                    throw new RuntimeException('Failed to update password for ' . $stu['roll_no'] . '.');
                }

                if ($u_upd->affected_rows === 0) {
                    // Check if account exists by username
                    $chk = $this->conn->prepare("SELECT id FROM users WHERE username = ? AND institution_id = ? LIMIT 1");
                    if (!$chk) {
                        throw new RuntimeException('Failed to prepare user account existence check.');
                    }
                    $chk->bind_param("si", $username, $this->institutionId);
                    if (!$chk->execute()) {
                        throw new RuntimeException('Failed to verify user account existence for ' . $stu['roll_no'] . '.');
                    }
                    $chkRow = $chk->get_result()->fetch_assoc();
                    $chk->close();

                    if (!$chkRow) {
                        $sEmail = !empty($stu['email']) ? $stu['email'] : null;
                        $ins_user->bind_param("issssi", $this->institutionId, $stu['name'], $sEmail, $username, $hashedPass, $forceChange);
                        if (!$ins_user->execute()) {
                            throw new RuntimeException('Failed to create user account for ' . $stu['roll_no'] . '.');
                        }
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
                    'name'             => $stu['name'],
                    'roll_no'          => $stu['roll_no'],
                    'class_name'       => $stu['class_name'],
                    'section'          => $stu['section'],
                    'username'         => $username,
                    'password'         => $plainPass,
                    'institution_name' => $stu['institution_name'] ?? 'ScholarAIMS Academy',
                    'force_change'     => $forceChange,
                ];
            }

            if ($u_upd) $u_upd->close();
            if ($sync_stmt) $sync_stmt->close();
            if ($ins_user) $ins_user->close();

            logAdminAction(
                $this->conn,
                $this->institutionId,
                $userEmail,
                "STUDENT_BATCH_CREDENTIAL_RESET",
                "Batch reset credentials for " . count($students) . " students using pattern: " . $settings['password_pattern']
            );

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
            return ['status' => 'error', 'message' => 'Batch credential reset failed: ' . $e->getMessage()];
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
        ];

        $pass = $this->generateDefaultPassword($dummy, $previewConfig);
        $user = $this->generateUsername($dummy['roll_no'], $dummy['name'], $previewConfig);

        return [
            'status'             => 'success',
            'sample_student'     => $dummy['name'],
            'sample_roll'        => $dummy['roll_no'],
            'sample_dob'         => $dummy['dob'],
            'generated_password' => $pass,
            'generated_username' => $user,
        ];
    }
}
