<?php

class MailSecureIntent
{
    private const PREFIX = 'secure_intent_';
    private const TYPES = ['auth_verify', 'staff_credentials', 'staff_password_reset', 'admission_approved', 'admission_confirmed'];

    public static function templateKey(string $type): string
    {
        return in_array($type, self::TYPES, true) ? self::PREFIX . $type : '';
    }

    public static function isIntent(string $templateKey): bool
    {
        return str_starts_with($templateKey, self::PREFIX)
            && in_array(substr($templateKey, strlen(self::PREFIX)), self::TYPES, true);
    }

    public static function prepare(mysqli $conn, array $row): array
    {
        $templateKey = (string)($row['template_key'] ?? '');
        if (!self::isIntent($templateKey)) {
            throw new InvalidArgumentException('Unknown secure email intent.');
        }
        $type = substr($templateKey, strlen(self::PREFIX));
        $institutionId = (int)($row['institution_id'] ?? 0);
        $userId = (int)($row['recipient_owner_id'] ?? 0);
        $recipient = strtolower(trim((string)($row['recipient'] ?? '')));

        $stmt = $conn->prepare(
            "SELECT u.id, u.name, u.email, u.username, u.role, i.institution_name
             FROM users u
             INNER JOIN institutions i ON i.id = u.institution_id
             WHERE u.id = ? AND u.institution_id = ? AND LOWER(u.email) = ? AND u.blocked = 0
             LIMIT 1"
        );
        if (!$stmt) throw new RuntimeException('Secure email recipient lookup is unavailable.');
        $stmt->bind_param('iis', $userId, $institutionId, $recipient);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user) throw new RuntimeException('Secure email recipient is no longer eligible.');

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $purpose = $type === 'auth_verify'
            ? 'verify'
            : (in_array($type, ['staff_credentials', 'admission_approved', 'admission_confirmed'], true) ? 'setup' : 'reset');
        $tokenStmt = $conn->prepare(
            "INSERT INTO staff_password_tokens (institution_id, user_id, token_hash, purpose, expires_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
        );
        if (!$tokenStmt) throw new RuntimeException('Secure password token could not be prepared.');
        $tokenStmt->bind_param('iiss', $institutionId, $userId, $tokenHash, $purpose);
        if (!$tokenStmt->execute()) {
            $tokenStmt->close();
            throw new RuntimeException('Secure password token could not be created.');
        }
        $tokenId = (int)$conn->insert_id;
        $tokenStmt->close();
        $url = MailService::getAppBaseUrl(
            ($type === 'auth_verify' ? 'auth/verify_email.php' : 'auth/staff_set_password.php') . '?token=' . urlencode($token)
        );

        if ($type === 'auth_verify') {
            $data = [
                'name' => (string)$user['name'],
                'verify_url' => $url,
            ];
        } elseif ($type === 'staff_credentials') {
            $data = [
                'name' => (string)$user['name'],
                'role' => (string)$user['role'],
                'username' => (string)$user['username'],
                'email' => (string)$user['email'],
                'setup_url' => $url,
                'expires_in' => '30 minutes',
            ];
        } elseif ($type === 'staff_password_reset') {
            $data = [
                'name' => (string)$user['name'],
                'admin_name' => 'Administrator',
                'email' => (string)$user['email'],
                'reset_url' => $url,
                'expires_in' => '30 minutes',
            ];
        } elseif ($type === 'admission_approved') {
            $data = [
                'name' => (string)$user['name'],
                'username' => (string)$user['username'],
                'setup_url' => $url,
                'expires_in' => '30 minutes',
            ];
        } else {
            $studentStmt = $conn->prepare(
                "SELECT s.name, s.roll_no
                 FROM students s
                 WHERE s.institution_id = ? AND s.username = ? AND s.status = 'active'
                 ORDER BY s.id DESC LIMIT 1"
            );
            if (!$studentStmt) {
                self::finalize($conn, $institutionId, $userId, $tokenId, false);
                throw new RuntimeException('Confirmed student lookup is unavailable.');
            }
            $username = (string)$user['username'];
            $studentStmt->bind_param('is', $institutionId, $username);
            $studentStmt->execute();
            $student = $studentStmt->get_result()->fetch_assoc();
            $studentStmt->close();
            if (!$student) {
                self::finalize($conn, $institutionId, $userId, $tokenId, false);
                throw new RuntimeException('Confirmed student is no longer eligible for setup mail.');
            }
            $data = [
                'name' => (string)$student['name'],
                'roll_no' => (string)$student['roll_no'],
                'username' => $username,
                'setup_url' => $url,
                'expires_in' => '30 minutes',
            ];
        }

        $data['institution_name'] = (string)$user['institution_name'];
        try {
            $override = MailTemplate::overrides($conn, $institutionId)[$type] ?? null;
            $rendered = MailTemplate::render($type, $data, $override);
        } catch (Throwable $e) {
            self::finalize($conn, $institutionId, $userId, $tokenId, false);
            throw $e;
        }
        return [
            'recipient' => (string)$user['email'],
            'subject' => (string)$rendered['subject'],
            'body_html' => (string)$rendered['html'],
            'actual_template_key' => $type,
            'token_id' => $tokenId,
            'user_id' => $userId,
            'purpose' => $purpose,
        ];
    }

    public static function finalize(mysqli $conn, int $institutionId, int $userId, int $tokenId, bool $accepted, string $purpose = ''): bool
    {
        if ($accepted) {
            $stmt = $conn->prepare(
                "UPDATE staff_password_tokens SET used_at = NOW()
                 WHERE institution_id = ? AND user_id = ? AND purpose = ? AND used_at IS NULL AND id <> ?"
            );
            if (!$stmt) return false;
            $stmt->bind_param('iisi', $institutionId, $userId, $purpose, $tokenId);
        } else {
            $stmt = $conn->prepare(
                "DELETE FROM staff_password_tokens
                 WHERE id = ? AND institution_id = ? AND user_id = ? AND used_at IS NULL"
            );
            if (!$stmt) return false;
            $stmt->bind_param('iii', $tokenId, $institutionId, $userId);
        }
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok && $accepted && $purpose === 'verify') {
            $clear = $conn->prepare('UPDATE users SET verification_token = NULL WHERE id = ? AND institution_id = ? AND is_verified = 0');
            if (!$clear) return false;
            $clear->bind_param('ii', $userId, $institutionId);
            $ok = $clear->execute();
            $clear->close();
        }
        return $ok;
    }
}
