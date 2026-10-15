<?php
/**
 * SecurityHelper.php
 * Handles Rate Limiting, Activity Logging, and 2FA (TOTP)
 */

require_once __DIR__ . '/AuthenticationEventService.php';
require_once __DIR__ . '/AuditEventService.php';

class SecurityHelper {
    private $conn;
    private AuthenticationEventService $authenticationEvents;

    public function __construct($db_connection) {
        $this->conn = $db_connection;
        $this->authenticationEvents = new AuthenticationEventService($db_connection);
    }

    public function ensureLoginTable() {
        $res = $this->conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'login_attempts' LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            error_log("[SECURITY_SCHEMA_MISSING] login_attempts table missing. Run migrations.");
            return false;
        }
        return true;
    }

    public function checkLoginThrottle($ip, $email = '', int $limit = 5, int $windowSeconds = 60) {
        $limit = max(1, $limit);
        $windowSeconds = max(1, $windowSeconds);
        if ($this->authenticationEvents->isAvailable()) {
            return $this->authenticationEvents->isAllowed((string)$ip, (string)$email, $limit, $windowSeconds);
        }

        // Upgrade compatibility only. New installations use authentication_events.
        if (!$this->ensureLoginTable()) return false;
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS count FROM login_attempts WHERE status = 'failure' AND attempt_time > (NOW() - INTERVAL {$windowSeconds} SECOND) AND ip_address = ?");
        $stmt->bind_param('s', $ip);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['count'] ?? 0);
        $stmt->close();
        return $count < $limit;
    }

    public function logAuthenticationEvent(array $event): bool {
        return $this->authenticationEvents->record($event);
    }

    public function logLogin($ip, $email, $status, array $context = []): bool {
        $context['ip_address'] = (string)$ip;
        $context['identifier'] = (string)$email;
        $context['event_type'] = $context['event_type'] ?? 'login_attempt';
        $context['authentication_stage'] = $context['authentication_stage'] ?? 'password';
        $context['outcome'] = $status === 'success' ? 'success' : 'failure';
        $context['reason_code'] = $context['reason_code'] ?? ($status === 'success' ? 'authenticated' : 'invalid_credentials');
        return $this->logAuthenticationEvent($context);
    }
    
    // Deprecated wrapper for backward compatibility
    public function logFailedLogin($ip, $email) {
        return $this->logLogin($ip, $email, 'failure');
    }

    /**
     * Generic Rate Limiter
     * Usage: checkRateLimit('email_change', $ip, 5, 3600) -> Max 5 in 1 hr
     */
    public function checkRateLimit($action_type, $identifier, $limit, $window_seconds) {
        $table = $this->conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rate_limits' LIMIT 1");
        if (!$table || $table->num_rows === 0) {
            error_log("[SECURITY_SCHEMA_MISSING] rate_limits table missing. Run migrations.");
            return false;
        }
        
        // Global opportunistic cleanup sweep (1% chance per call to clean stale identifiers)
        if (rand(1, 100) === 1) {
            $this->conn->query("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 86400 SECOND)");
        }

        // Clean old records for this action/identifier
        $stmt = $this->conn->prepare("DELETE FROM rate_limits WHERE action_type = ? AND identifier = ? AND created_at < (NOW() - INTERVAL ? SECOND)");
        $stmt->bind_param("ssi", $action_type, $identifier, $window_seconds);
        $stmt->execute();
        
        // Count recent
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM rate_limits WHERE action_type = ? AND identifier = ?");
        $stmt->bind_param("ss", $action_type, $identifier);
        $stmt->execute();
        $count = $stmt->get_result()->fetch_assoc()['count'];
        
        if ($count >= $limit) {
            return false; // Limit exceeded
        }
        
        // Log new attempt
        $stmt = $this->conn->prepare("INSERT INTO rate_limits (action_type, identifier) VALUES (?, ?)");
        $stmt->bind_param("ss", $action_type, $identifier);
        $stmt->execute();
        
        return true;
    }

    // -------------------------------------------------------------
    // ACTIVITY LOGGING
    // -------------------------------------------------------------

    public function logActivity($user_id, $email, $action, $description) {
        $ip = getUserIP();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        
        $stmt = $this->conn->prepare("INSERT INTO activity_logs (user_id, user_email, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $user_id, $email, $action, $description, $ip, $ua);
        $stmt->execute();
        $stmt->close();

        $actorStmt = $this->conn->prepare('SELECT institution_id FROM users WHERE id = ? LIMIT 1');
        if ($actorStmt) {
            $actorStmt->bind_param('i', $user_id);
            $actorStmt->execute();
            $institutionId = (int)($actorStmt->get_result()->fetch_assoc()['institution_id'] ?? 0);
            $actorStmt->close();
            if ($institutionId > 0) {
                (new AuditEventService($this->conn))->record([
                    'institution_id' => $institutionId,
                    'actor_user_id' => (int)$user_id,
                    'actor_email' => (string)$email,
                    'action_code' => AuditActionRegistry::normalize((string)$action),
                    'details' => (string)$description,
                    'ip_address' => $ip,
                    'user_agent' => $ua,
                ]);
            }
        }
    }

    // -------------------------------------------------------------
    // 2FA (TOTP) - Simple RFC 6238 Implementation
    // -------------------------------------------------------------

    public function generate2FASecret() {
        // Generate 16 chars base32 secret using CSPRNG
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < 16; $i++) {
            $secret .= $chars[random_int(0, 31)];
        }
        return $secret;
    }

    public function verifyTOTP($secret, $code) {
        if (empty($secret) || empty($code)) return false;

        // Check current slice and adjacent previous/next for generic drift allowance
        $ts = floor(time() / 30);
        for ($i = -1; $i <= 1; $i++) {
            if (hash_equals($this->getCode($secret, $ts + $i), (string)$code)) {
                return true;
            }
        }
        return false;
    }

    private function getCode($secret, $timeSlice) {
        $secretKey = $this->base32_decode($secret);
        
        // Pack time into binary string
        $time = chr(0).chr(0).chr(0).chr(0).pack('N*', $timeSlice);
        
        // HMAC-SHA1
        $hmac = hash_hmac('sha1', $time, $secretKey, true);
        
        // Get offset
        $offset = ord(substr($hmac, -1)) & 0x0F;
        
        // Read 4 bytes
        $hashPart = substr($hmac, $offset, 4);
        
        // Unpack
        $value = unpack('N', $hashPart);
        $value = $value[1];
        $value = $value & 0x7FFFFFFF;
        
        $modulo = pow(10, 6);
        return str_pad($value % $modulo, 6, '0', STR_PAD_LEFT);
    }
    
    private function base32_decode($base32) {
        $base32 = strtoupper($base32);
        if (!preg_match('/^[A-Z2-7]+$/', $base32)) return '';
        
        $l = strlen($base32);
        $n = 0; $j = 0;
        $binary = "";
        
        for ($i = 0; $i < $l; $i++) {
            $n = $n << 5;
            $n = $n + stripos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $base32[$i]);
            $j = $j + 5;
            if ($j >= 8) {
                $j = $j - 8;
                $binary .= chr(($n & (0xFF << $j)) >> $j);
            }
        }
        return $binary;
    }

    public static function getEncryptionKey() {
        $masterSecret = defined('APP_ENCRYPTION_KEY') && !empty(APP_ENCRYPTION_KEY)
            ? APP_ENCRYPTION_KEY
            : ($_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: ''));
        if ($masterSecret === '') {
            throw new RuntimeException('Application encryption key is not configured.');
        }
        return hash_hmac('sha256', 'scholaraims_sec_key_v1', $masterSecret, true);
    }

    public static function encrypt($data) {
        if (empty($data)) return '';
        $key = self::getEncryptionKey();
        $macKey = hash_hmac('sha256', 'mac_key_v1', $key, true);
        $encKey = hash_hmac('sha256', 'enc_key_v1', $key, true);

        $iv = openssl_random_pseudo_bytes(16);
        $ciphertext = openssl_encrypt($data, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        $magic = 'SEC_V1'; // 6 bytes
        
        // Payload: Magic (6b) | IV (16b) | HMAC-SHA256 (32b) | Ciphertext
        $hmacTag = hash_hmac('sha256', $magic . $iv . $ciphertext, $macKey, true);
        return base64_encode($magic . $iv . $hmacTag . $ciphertext);
    }

    public static function decrypt($data) {
        if (empty($data)) return '';
        $decoded = base64_decode($data, true);
        if ($decoded === false) return '';

        $key = self::getEncryptionKey();
        $macKey = hash_hmac('sha256', 'mac_key_v1', $key, true);
        $encKey = hash_hmac('sha256', 'enc_key_v1', $key, true);

        // Check SEC_V1 Encrypt-then-MAC Container
        if (substr($decoded, 0, 6) === 'SEC_V1') {
            if (strlen($decoded) < 54) return '';
            $magic = substr($decoded, 0, 6);
            $iv = substr($decoded, 6, 16);
            $hmacTag = substr($decoded, 22, 32);
            $ciphertext = substr($decoded, 54);

            $expectedHmac = hash_hmac('sha256', $magic . $iv . $ciphertext, $macKey, true);
            if (!hash_equals($expectedHmac, $hmacTag)) {
                return ''; // HMAC failure
            }

            $decrypted = openssl_decrypt($ciphertext, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
            return $decrypted !== false ? $decrypted : '';
        }

        // Legacy Fallback (Handles legacy raw IV + base64 openssl output, or double base64)
        $iv_len = 16;
        if (strlen($decoded) < $iv_len) return '';
        $iv = substr($decoded, 0, $iv_len);
        $encrypted = substr($decoded, $iv_len);
        
        // Try raw AES-256-CBC decrypt with encKey first, then masterKey
        $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $encKey, 0, $iv);
        if ($decrypted === false) {
            $legacyKey_base = defined('DB_NAME') ? DB_NAME : 'SHARE';
            $salt = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '');
            if ($salt === '') return '';
            $legacyKey = hash('sha256', $salt . $legacyKey_base, true);
            $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $legacyKey, 0, $iv);
        }

        return $decrypted !== false ? $decrypted : '';
    }
}
?>
