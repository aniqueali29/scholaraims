<?php
/**
 * ScholarAIMS - Academic Session & Term Management Domain Service
 * 
 * Encapsulates multi-session lifecycle, temporary browser overrides,
 * global active session activation transactions, OTP generation/verification,
 * rate limiting, and atomic cascade session deletions with audit logging.
 */

require_once __DIR__ . '/app_context.php';
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/database_rate_limiter.php';

class SessionService {

    /**
     * Verify if the given user role is an authorized administrator.
     */
    public static function isAdminRole(string $role): bool {
        return in_array($role, ['admin', 'super_admin'], true);
    }

    /**
     * Fetch all academic sessions for an institution and resolve canonical effective active session ID.
     */
    public static function getAllSessions(mysqli $conn, int $institutionId): array {
        self::normalizeActiveSession($conn, $institutionId);

        $sessions = [];
        $stmt = $conn->prepare(
            "SELECT id, name, is_active, start_date, end_date
             FROM academic_sessions
             WHERE institution_id = ?
             ORDER BY
                COALESCE(NULLIF(start_date, '0000-00-00'), STR_TO_DATE(CONCAT(SUBSTRING(COALESCE(NULLIF(name, ''), session_name), 1, 4), '-01-01'), '%Y-%m-%d')) ASC,
                COALESCE(NULLIF(name, ''), session_name) ASC,
                id ASC"
        );
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $sessions[] = $row;
            }
            $stmt->close();
        }

        // Canonical resolver for effective session ID
        $current_active_id = getEffectiveSessionId($conn, $institutionId);

        return [
            'sessions'  => $sessions,
            'active_id' => $current_active_id
        ];
    }

    /**
     * Create a new inactive academic session.
     */
    public static function createSession(mysqli $conn, int $institutionId, string $name, string $userEmail, string $userRole): array {
        if (!self::isAdminRole($userRole)) {
            return ['success' => false, 'message' => 'Unauthorized: Only admins can create sessions', 'code' => 403];
        }

        $name = trim($name);
        if (empty($name)) {
            return ['success' => false, 'message' => 'Session name is required', 'code' => 400];
        }

        // Duplicate name collision check
        $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND name = ?");
        if (!$chk) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $chk->bind_param("is", $institutionId, $name);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $chk->close();
            return ['success' => false, 'message' => 'Session already exists', 'code' => 409];
        }
        $chk->close();

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare academic session creation.');
            }
            $stmt->bind_param("iss", $institutionId, $name, $name);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to create academic session: ' . $error);
            }
            $stmt->close();
            if (!logAdminAction($conn, $institutionId, $userEmail, "SESSION_CREATE", "Created new academic session: $name")) {
                throw new RuntimeException('Academic session audit evidence could not be recorded.');
            }
            $conn->commit();
            return ['success' => true, 'message' => 'Session created'];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Session Create Error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Session could not be created.', 'code' => 500];
        }
    }

    /**
     * Switch user's temporary browser session view override.
     */
    public static function switchSession(mysqli $conn, int $institutionId, int $sessionId): array {
        if ($sessionId === 0) {
            // Auto Active — clear the browser-session override for this institution
            if (isset($_SESSION['override_session_id'][$institutionId])) {
                unset($_SESSION['override_session_id'][$institutionId]);
            }
            unset($_SESSION['institution_cache']);
            return ['success' => true, 'message' => 'Switched to Auto Active Session'];

        } elseif (defined('ALL_TIME_SENTINEL') && $sessionId === ALL_TIME_SENTINEL) {
            // All Time view — store sentinel value, institution-keyed
            if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
                $_SESSION['override_session_id'] = [];
            }
            $_SESSION['override_session_id'][$institutionId] = ALL_TIME_SENTINEL;
            unset($_SESSION['institution_cache']);
            return ['success' => true, 'message' => 'Switched to All Time View'];

        } elseif ($sessionId > 0) {
            // Validate session belongs to this institution
            $chk = $conn->prepare("SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if (!$chk) {
                return ['success' => false, 'message' => 'Database error', 'code' => 500];
            }
            $chk->bind_param("ii", $sessionId, $institutionId);
            $chk->execute();
            $res = $chk->get_result();

            if ($res->num_rows === 0) {
                $chk->close();
                return ['success' => false, 'message' => 'Session not found or does not belong to your institution', 'code' => 404];
            }
            $sessionData = $res->fetch_assoc();
            $chk->close();

            if (!isset($_SESSION['override_session_id']) || !is_array($_SESSION['override_session_id'])) {
                $_SESSION['override_session_id'] = [];
            }
            $_SESSION['override_session_id'][$institutionId] = $sessionId;
            unset($_SESSION['institution_cache']);

            return ['success' => true, 'message' => 'Temporary view switched to ' . $sessionData['name']];
        }

        return ['success' => false, 'message' => 'Invalid Session ID', 'code' => 400];
    }

    /**
     * Permanently designate a session as the global System Active default in a database transaction.
     */
    public static function activateSession(mysqli $conn, int $institutionId, int $sessionId, string $userEmail, string $userRole): array {
        if (!self::isAdminRole($userRole)) {
            return ['success' => false, 'message' => 'Unauthorized: Only admins can change the System Active session', 'code' => 403];
        }

        if ($sessionId <= 0) {
            return ['success' => false, 'message' => 'Invalid session ID', 'code' => 400];
        }

        // Confirm institution ownership
        $ownChk = $conn->prepare("SELECT id, name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$ownChk) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $ownChk->bind_param("ii", $sessionId, $institutionId);
        $ownChk->execute();
        $ownRes = $ownChk->get_result();
        if ($ownRes->num_rows === 0) {
            $ownChk->close();
            return ['success' => false, 'message' => 'Session not found or does not belong to your institution', 'code' => 404];
        }
        $targetSession = $ownRes->fetch_assoc();
        $ownChk->close();

        $conn->begin_transaction();
        try {
            // Step 1: Deactivate all sessions for this institution
            $deact = $conn->prepare("UPDATE academic_sessions SET is_active = 0 WHERE institution_id = ?");
            $deact->bind_param("i", $institutionId);
            $deact->execute();
            $deact->close();

            // Step 2: Activate the selected session
            $act = $conn->prepare("UPDATE academic_sessions SET is_active = 1 WHERE id = ? AND institution_id = ?");
            $act->bind_param("ii", $sessionId, $institutionId);
            $act->execute();
            $act->close();

            $inst = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
            $inst->bind_param("ii", $sessionId, $institutionId);
            $inst->execute();
            $inst->close();

            if (!logAdminAction(
                $conn, $institutionId, $userEmail,
                "SESSION_ACTIVATE",
                "Set session '{$targetSession['name']}' (ID: $sessionId) as System Active."
            )) {
                throw new RuntimeException('Academic session activation audit evidence could not be recorded.');
            }

            $conn->commit();

            // Evict session cache
            unset($_SESSION['institution_cache']);

            return ['success' => true, 'message' => "'{$targetSession['name']}' is now the System Active session."];

        } catch (Throwable $e) {
            $conn->rollback();
            error_log("Session Activate Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update System Active session.', 'code' => 500];
        }
    }

    /**
     * Keep the legacy is_active flag and institutions.active_session_id in one-to-one sync.
     */
    private static function normalizeActiveSession(mysqli $conn, int $institutionId): void {
        $targetId = 0;

        $stmt = $conn->prepare("
            SELECT s.id
            FROM institutions i
            JOIN academic_sessions s ON s.id = i.active_session_id AND s.institution_id = i.id
            WHERE i.id = ?
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $targetId = (int)($row['id'] ?? 0);
        }

        if ($targetId <= 0) {
            $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $institutionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $targetId = (int)($row['id'] ?? 0);
            }
        }

        if ($targetId <= 0) {
            return;
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE academic_sessions SET is_active = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE institution_id = ?");
            $stmt->bind_param("ii", $targetId, $institutionId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $targetId, $institutionId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log("Session Normalize Error: " . $e->getMessage());
        }
    }

    /**
     * Send OTP email for session deletion verification.
     */
    public static function sendDeleteOtp(mysqli $conn, int $institutionId, int $sessionId, string $userEmail, string $userRole): array {
        if (!self::isAdminRole($userRole)) {
            return ['success' => false, 'message' => 'Unauthorized', 'code' => 401];
        }

        // Dual-layer Rate Limiter (User + Institution)
        $limiter = new DatabaseRateLimiter($conn);
        $limitCheck = $limiter->check('u_' . $userEmail, 'session_delete_otp', 3, 300);
        $instCheck  = $limiter->check('inst_' . $institutionId, 'session_delete_otp_global', 10, 300); 

        if (!$limitCheck['allowed'] || !$instCheck['allowed']) {
            $reset = max($limitCheck['reset_in'], $instCheck['reset_in']);
            return [
                'success' => false,
                'message' => 'Too many OTP requests. Please wait ' . ceil($reset / 60) . ' minutes.',
                'code'    => 429
            ];
        }

        $chk = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
        if (!$chk) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $chk->bind_param("ii", $sessionId, $institutionId);
        $chk->execute();
        if ($chk->get_result()->num_rows === 0) {
            $chk->close();
            return ['success' => false, 'message' => 'Session not found or access denied.', 'code' => 404];
        }
        $chk->close();

        $otp = random_int(100000, 999999);
        $otpState = [
            'code'              => $otp,
            'target_session_id' => $sessionId,
            'expires'           => time() + 300,
            'attempts'          => 0
        ];

        $delivery = ['accepted' => false];
        try {
            $delivery = EmailService::sendSessionDeleteOTPResult($userEmail, $otp, $institutionId);
        } catch (Throwable $e) {
            error_log("Session OTP Send Error: " . $e->getMessage());
        }

        if (!empty($delivery['accepted'])) {
            $_SESSION['delete_session_otp'] = $otpState;
            return ['success' => true, 'message' => 'OTP sent to ' . $userEmail];
        } elseif (EnvLoader::allowsDebugOtp()) {
            $_SESSION['delete_session_otp'] = $otpState;
            return ['success' => true, 'message' => 'OTP sent (Simulated)', 'debug_otp' => $otp];
        } else {
            return ['success' => false, 'message' => 'Could not send OTP. Please contact support.', 'code' => 500];
        }
    }

    /**
     * Delete an academic session and execute cascade purge of student records in a database transaction.
     */
    public static function deleteSession(mysqli $conn, int $institutionId, int $sessionId, string $otpInput, string $userEmail, string $userRole): array {
        if (!self::isAdminRole($userRole)) {
            return ['success' => false, 'message' => 'Unauthorized', 'code' => 401];
        }

        $otpInput = trim($otpInput);

        // Verify Institution Ownership
        $chk = $conn->prepare("SELECT id, is_active FROM academic_sessions WHERE id = ? AND institution_id = ?");
        if (!$chk) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $chk->bind_param("ii", $sessionId, $institutionId);
        $chk->execute();
        $res = $chk->get_result();
        if ($res->num_rows === 0) {
            $chk->close();
            return ['success' => false, 'message' => 'Access Denied: Session does not belong to your institution.', 'code' => 403];
        }
        $sessionRow = $res->fetch_assoc();
        $chk->close();

        // Rate limit verification failures
        $limiter = new DatabaseRateLimiter($conn);
        $verifyCheck = $limiter->check('u_' . $userEmail, 'otp_verify_fail', 5, 1800);
        if (!$verifyCheck['allowed']) {
            return [
                'success' => false,
                'message' => 'Too many failed attempts. Security lockout active for another ' . ceil($verifyCheck['reset_in'] / 60) . ' minutes.',
                'code'    => 429
            ];
        }

        // 1. Validate OTP Existence and Expiry
        if (!isset($_SESSION['delete_session_otp']) || !is_array($_SESSION['delete_session_otp'])) {
            return ['success' => false, 'message' => 'No OTP request found. Please request a new code.', 'code' => 400];
        }

        $otpData = &$_SESSION['delete_session_otp'];

        if (time() > $otpData['expires']) {
            unset($_SESSION['delete_session_otp']);
            return ['success' => false, 'message' => 'OTP has expired. Please request a new one.', 'code' => 400];
        }

        // 2. Validate Target Session
        if ($otpData['target_session_id'] !== $sessionId) {
            return ['success' => false, 'message' => 'OTP Invalid for this session.', 'code' => 400];
        }

        // 3. Max Attempts Check
        if ($otpData['attempts'] >= 3) {
            unset($_SESSION['delete_session_otp']);
            return ['success' => false, 'message' => 'Too many failed attempts. Code invalidated.', 'code' => 400];
        }

        // 4. Verify Code with constant-time comparison
        if (!hash_equals((string)$otpData['code'], $otpInput)) {
            $otpData['attempts']++;
            $limiter->check('u_' . $userEmail, 'otp_verify_fail', 5, 1800);
            $limiter->check('inst_' . $institutionId, 'otp_verify_fail_global', 20, 1800);
            return [
                'success' => false,
                'message' => 'Invalid OTP code. Attempts remaining: ' . (3 - $otpData['attempts']),
                'code'    => 400
            ];
        }

        // 5. Active Session Lockout Protection
        if ((int)$sessionRow['is_active'] === 1) {
            return ['success' => false, 'message' => 'Cannot delete the currently Active session. Switch sessions first.', 'code' => 403];
        }

        // 6. Execute atomic cascade purge in transaction
        $conn->begin_transaction();
        try {
            // Delete related records in dependency order with tenant isolation
            $d1 = $conn->prepare("DELETE FROM performance WHERE student_id IN (SELECT id FROM students WHERE session_id = ? AND institution_id = ?) AND institution_id = ?");
            $d1->bind_param("iii", $sessionId, $institutionId, $institutionId);
            $d1->execute();
            $d1->close();

            $d2 = $conn->prepare("DELETE FROM attendance WHERE student_id IN (SELECT id FROM students WHERE session_id = ? AND institution_id = ?) AND institution_id = ?");
            $d2->bind_param("iii", $sessionId, $institutionId, $institutionId);
            $d2->execute();
            $d2->close();

            $d3 = $conn->prepare("DELETE FROM homework WHERE session_id = ? AND institution_id = ?");
            $d3->bind_param("ii", $sessionId, $institutionId);
            $d3->execute();
            $d3->close();

            $d4 = $conn->prepare("DELETE FROM quizzes WHERE session_id = ? AND institution_id = ?");
            $d4->bind_param("ii", $sessionId, $institutionId);
            $d4->execute();
            $d4->close();

            $d5 = $conn->prepare("DELETE FROM students WHERE session_id = ? AND institution_id = ?");
            $d5->bind_param("ii", $sessionId, $institutionId);
            $d5->execute();
            $d5->close();

            $del = $conn->prepare("DELETE FROM academic_sessions WHERE id = ? AND institution_id = ?");
            $del->bind_param("ii", $sessionId, $institutionId);
            $del->execute();
            $del->close();

            $conn->commit();

            logAdminAction($conn, $institutionId, $userEmail, "SESSION_DELETE", "Permanently deleted academic session ID: $sessionId and all associated student data.");

            // Clear OTP session state
            unset($_SESSION['delete_session_otp']);
            unset($_SESSION['delete_session_otp_expires']);

            return ['success' => true, 'message' => 'Session and all related data deleted successfully'];

        } catch (Throwable $e) {
            $conn->rollback();
            error_log("Session Delete Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Error deleting session: Data dependency issue.', 'code' => 500];
        }
    }

    /**
     * Resolve institution ID for a user.
     */
    public static function getUserInstitutionId(mysqli $conn, int $userId): int {
        if ($userId <= 0) return 0;
        $stmt = $conn->prepare("SELECT institution_id FROM users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $stmt->close();
                return (int)$row['institution_id'];
            }
            $stmt->close();
        }
        return 0;
    }

    /**
     * Check if a session ID exists and belongs to the given institution.
     */
    public static function isValidSession(mysqli $conn, int $institutionId, int $sessionId): bool {
        if ($sessionId <= 0 || $institutionId <= 0) return false;
        $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND id = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $institutionId, $sessionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $valid = ($res && $res->fetch_assoc() !== null);
        $stmt->close();
        return $valid;
    }
}
