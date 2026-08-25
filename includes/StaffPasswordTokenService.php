<?php
/**
 * ScholarAIMS - Password Token Service
 *
 * Issues single-use, hashed password setup/reset tokens for non-admin user accounts.
 */

require_once __DIR__ . '/email_service.php';

class StaffPasswordTokenService
{
    public const PURPOSE_SETUP = 'setup';
    public const PURPOSE_RESET = 'reset';
    private const TTL_MINUTES = 30;

    public static function issue(mysqli $conn, int $institutionId, int $userId, string $purpose): ?array
    {
        if (!in_array($purpose, [self::PURPOSE_SETUP, self::PURPOSE_RESET], true)) {
            return null;
        }

        $userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'institution_admin')");
        if (!$userStmt) {
            return null;
        }
        $userStmt->bind_param('ii', $userId, $institutionId);
        $userStmt->execute();
        $userStmt->store_result();
        if ($userStmt->num_rows === 0) {
            $userStmt->close();
            return null;
        }
        $userStmt->close();

        self::invalidateOutstanding($conn, $institutionId, $userId);

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $stmt = $conn->prepare(
            "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL " . self::TTL_MINUTES . " MINUTE))"
        );
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('iiss', $institutionId, $userId, $hash, $purpose);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
            return null;
        }

        return [
            'token' => $token,
            'url' => EmailService::getAppBaseUrl('auth/staff_set_password.php?token=' . urlencode($token)),
            'expires_in' => self::TTL_MINUTES . ' minutes',
        ];
    }

    public static function findValid(mysqli $conn, string $token): ?array
    {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $hash = hash('sha256', $token);
        $stmt = $conn->prepare(
            "SELECT t.id, t.institution_id, t.user_id, t.purpose, t.expires_at, u.name, u.email, i.institution_name
             FROM staff_password_tokens t
             INNER JOIN users u ON u.id = t.user_id AND u.institution_id = t.institution_id
             LEFT JOIN institutions i ON i.id = t.institution_id
             WHERE t.token_hash = ?
               AND t.used_at IS NULL
               AND t.expires_at > NOW()
               AND u.role NOT IN ('super_admin', 'institution_admin')
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('s', $hash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    public static function consume(mysqli $conn, string $token, string $password): array
    {
        $row = self::findValid($conn, $token);
        if (!$row) {
            return ['success' => false, 'message' => 'This password link is invalid or expired. Ask your administrator to send a new link.'];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
        }

        $conn->begin_transaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $userId = (int)$row['user_id'];
            $tokenId = (int)$row['id'];

            $userStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ? AND institution_id = ?");
            if (!$userStmt) {
                throw new RuntimeException('Unable to update password.');
            }
            $institutionId = (int)$row['institution_id'];
            $userStmt->bind_param('sii', $hash, $userId, $institutionId);
            $userStmt->execute();
            $userStmt->close();

            $tokenStmt = $conn->prepare("UPDATE staff_password_tokens SET used_at = NOW() WHERE id = ? AND institution_id = ?");
            if (!$tokenStmt) {
                throw new RuntimeException('Unable to consume password token.');
            }
            $tokenStmt->bind_param('ii', $tokenId, $institutionId);
            $tokenStmt->execute();
            $tokenStmt->close();

            $conn->commit();
            EmailService::sendPasswordChanged((string)$row['email']);
            return ['success' => true, 'message' => 'Password set successfully. You can now sign in.'];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Staff password token consume failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to set password. Please try again.'];
        }
    }

    private static function invalidateOutstanding(mysqli $conn, int $institutionId, int $userId): void
    {
        $stmt = $conn->prepare(
            "UPDATE staff_password_tokens
             SET used_at = NOW()
             WHERE institution_id = ? AND user_id = ? AND used_at IS NULL"
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ii', $institutionId, $userId);
        $stmt->execute();
        $stmt->close();
    }
}
