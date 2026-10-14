<?php
/**
 * ScholarAIMS - Password Token Service
 *
 * Issues single-use, hashed password setup/reset tokens for non-admin user accounts.
 */

require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/AuthenticationEventService.php';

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
            'id' => (int)$conn->insert_id,
            'token' => $token,
            'url' => EmailService::getAppBaseUrl('auth/staff_set_password.php?token=' . urlencode($token)),
            'expires_in' => self::TTL_MINUTES . ' minutes',
        ];
    }

    public static function finalizeDelivery(mysqli $conn, int $institutionId, int $userId, int $tokenId, bool $accepted): bool
    {
        if ($institutionId <= 0 || $userId <= 0 || $tokenId <= 0) {
            return false;
        }

        if (!$accepted) {
            $stmt = $conn->prepare(
                "DELETE FROM staff_password_tokens
                 WHERE id = ? AND institution_id = ? AND user_id = ? AND used_at IS NULL"
            );
            if (!$stmt) return false;
            $stmt->bind_param('iii', $tokenId, $institutionId, $userId);
        } else {
            $stmt = $conn->prepare(
                "UPDATE staff_password_tokens
                 SET used_at = NOW()
                 WHERE institution_id = ? AND user_id = ? AND used_at IS NULL AND id <> ?"
            );
            if (!$stmt) return false;
            $stmt->bind_param('iii', $institutionId, $userId, $tokenId);
        }

        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function findValid(mysqli $conn, string $token): ?array
    {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $hash = hash('sha256', $token);
        $stmt = $conn->prepare(
            "SELECT t.id, t.institution_id, t.user_id, t.purpose, t.expires_at, u.name, u.email, u.is_verified, i.institution_name
             FROM staff_password_tokens t
             INNER JOIN users u ON u.id = t.user_id AND u.institution_id = t.institution_id
             LEFT JOIN institutions i ON i.id = t.institution_id
             WHERE t.token_hash = ?
               AND t.used_at IS NULL
               AND t.expires_at > NOW()
               AND u.role NOT IN ('super_admin')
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
            $institutionId = (int)$row['institution_id'];

            $tokenStmt = $conn->prepare(
                "UPDATE staff_password_tokens SET used_at = NOW()
                 WHERE id = ? AND institution_id = ? AND user_id = ? AND used_at IS NULL AND expires_at > NOW()"
            );
            if (!$tokenStmt) {
                throw new RuntimeException('Unable to consume password token.');
            }
            $tokenStmt->bind_param('iii', $tokenId, $institutionId, $userId);
            $tokenConsumed = $tokenStmt->execute() && $tokenStmt->affected_rows === 1;
            $tokenStmt->close();
            if (!$tokenConsumed) {
                throw new RuntimeException('Password token was already consumed or expired.');
            }

            $isSetup = $row['purpose'] === self::PURPOSE_SETUP;
            $verifiedBySetup = $isSetup && (int)$row['is_verified'] !== 1;
            $userSql = $isSetup
                ? "UPDATE users SET password = ?, is_verified = 1, verification_token = NULL WHERE id = ? AND institution_id = ?"
                : "UPDATE users SET password = ? WHERE id = ? AND institution_id = ?";
            $userStmt = $conn->prepare($userSql);
            if (!$userStmt) {
                throw new RuntimeException('Unable to update password.');
            }
            $userStmt->bind_param('sii', $hash, $userId, $institutionId);
            $passwordUpdated = $userStmt->execute() && $userStmt->affected_rows === 1;
            $userStmt->close();
            if (!$passwordUpdated) {
                throw new RuntimeException('Unable to update password.');
            }

            $delivery = EmailService::sendPasswordChangedResult(
                (string)$row['email'],
                $institutionId,
                [
                    'business_type' => 'staff_password_token',
                    'business_id' => (string)$tokenId,
                    'recipient_owner_type' => 'user',
                    'recipient_owner_id' => (string)$userId,
                    'transactional_outbox' => true,
                ]
            );
            if (($delivery['status'] ?? '') === 'failed') {
                throw new RuntimeException('Password change notice could not be staged for delivery.');
            }
            $roleStmt = $conn->prepare('SELECT role FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
            if (!$roleStmt) throw new RuntimeException('Unable to resolve password-change actor.');
            $roleStmt->bind_param('ii', $userId, $institutionId);
            $roleStmt->execute();
            $role = (string)($roleStmt->get_result()->fetch_assoc()['role'] ?? 'staff');
            $roleStmt->close();
            if (!(new AuthenticationEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_category' => $role === 'student' ? 'student' : 'user_admin',
                'user_id' => $userId,
                'role_snapshot' => $role,
                'identifier' => (string)$row['email'],
                'event_type' => $row['purpose'] === self::PURPOSE_SETUP ? 'password_setup_completed' : 'password_reset_completed',
                'authentication_stage' => 'recovery',
                'outcome' => 'success',
                'reason_code' => 'password_updated',
            ])) {
                throw new RuntimeException('Password-change security event could not be recorded.');
            }
            if ($verifiedBySetup && !(new AuthenticationEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_category' => $role === 'student' ? 'student' : 'user_admin',
                'user_id' => $userId,
                'role_snapshot' => $role,
                'identifier' => (string)$row['email'],
                'event_type' => 'email_verification',
                'authentication_stage' => 'recovery',
                'outcome' => 'success',
                'reason_code' => 'email_verified_via_staff_setup',
            ])) {
                throw new RuntimeException('Email-verification security event could not be recorded.');
            }
            $conn->commit();
            try {
                EmailService::dispatchStagedResult($institutionId, $delivery);
            } catch (Throwable $e) {
                error_log('Password change notice dispatch failed after commit: ' . $e->getMessage());
            }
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
