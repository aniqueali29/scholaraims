<?php
/**
 * SecurityHelper.php
 * Handles Rate Limiting, Activity Logging, and 2FA (TOTP)
 */

class SecurityHelper {
    private $conn;

    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }

    public function ensureLoginTable() {
        $stmt = $this->conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'login_attempts' LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res || $res->num_rows === 0) {
            $stmt->close();
            error_log("[SECURITY_SCHEMA_MISSING] login_attempts table missing. Run migrations.");
            return false;
        }
        $stmt->close();
        return true;
    }

    public function checkLoginThrottle($ip, $email = '') {
        if (!$this->ensureLoginTable()) return false;
        // Allow max 5 failed attempts per minute per IP or account identifier.
        $limit = 5;
        $email = trim(strtolower((string)$email));
        
        if ($email !== '') {
            $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM login_attempts WHERE status = 'failure' AND attempt_time > (NOW() - INTERVAL 1 MINUTE) AND (ip_address = ? OR LOWER(email) = ?)");
            $stmt->bind_param("ss", $ip, $email);
        } else {
            $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM login_attempts WHERE ip_address = ? AND status = 'failure' AND attempt_time > (NOW() - INTERVAL 1 MINUTE)");
            $stmt->bind_param("s", $ip);
        }
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        return $res['count'] < $limit;
    }

    private function getGeoLocation($ip) {
        if (empty($ip) || $ip === '::1' || $ip === '127.0.0.1' || $ip === '0.0.0.0' || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
            return 'Localhost';
        }
        if (str_starts_with($ip, '172.')) {
            $parts = explode('.', $ip);
            if (isset($parts[1]) && (int)$parts[1] >= 16 && (int)$parts[1] <= 31) {
                return 'Localhost';
            }
        }
        
        // Fast GeoIP API call with 400ms micro-timeout to prevent blocking worker threads
        $url = "http://ip-api.com/json/{$ip}?fields=status,country,city";
        $ctx = stream_context_create(['http'=> ['timeout' => 0.4]]);
        
        try {
            $json = @file_get_contents($url, false, $ctx);
            if ($json) {
                $data = json_decode($json, true);
                if ($data && ($data['status'] ?? '') === 'success') {
                    return ($data['city'] ?? 'Unknown') . ', ' . ($data['country'] ?? 'Country');
                }
            }
        } catch (Exception $e) {}
        
        return 'Unknown';
    }

    public function logLogin($ip, $email, $status) {
        if (!$this->ensureLoginTable()) return;
        $location = $this->getGeoLocation($ip);
        
        $stmt = $this->conn->prepare("INSERT INTO login_attempts (ip_address, email, status, location) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $ip, $email, $status, $location);
        $stmt->execute();
        $stmt->close();
    }
    
    // Deprecated wrapper for backward compatibility
    public function logFailedLogin($ip, $email) {
        $this->logLogin($ip, $email, 'failure');
    }

    /**
     * Generic Rate Limiter
     * Usage: checkRateLimit('email_change', $ip, 5, 3600) -> Max 5 in 1 hr
     */
    public function checkRateLimit($action_type, $identifier, $limit, $window_seconds) {
        $tableStmt = $this->conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rate_limits' LIMIT 1");
        if (!$tableStmt) {
            return false;
        }
        $tableStmt->execute();
        $table = $tableStmt->get_result();
        if (!$table || $table->num_rows === 0) {
            $tableStmt->close();
            error_log("[SECURITY_SCHEMA_MISSING] rate_limits table missing. Run migrations.");
            return false;
        }
        $tableStmt->close();
        
        // Global opportunistic cleanup sweep (1% chance per call to clean stale identifiers)
        if (rand(1, 100) === 1) {
            $cleanupStmt = $this->conn->prepare("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 86400 SECOND)");
            if ($cleanupStmt) {
                $cleanupStmt->execute();
                $cleanupStmt->close();
            }
        }

        // Clean old records for this action/identifier
        $stmt = $this->conn->prepare("DELETE FROM rate_limits WHERE action_type = ? AND identifier = ? AND created_at < (NOW() - INTERVAL ? SECOND)");
        $stmt->bind_param("ssi", $action_type, $identifier, $window_seconds);
        $stmt->execute();
        $stmt->close();
        
        // Count recent
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM rate_limits WHERE action_type = ? AND identifier = ?");
        $stmt->bind_param("ss", $action_type, $identifier);
        $stmt->execute();
        $count = $stmt->get_result()->fetch_assoc()['count'];
        $stmt->close();
        
        if ($count >= $limit) {
            return false; // Limit exceeded
        }
        
        // Log new attempt
        $stmt = $this->conn->prepare("INSERT INTO rate_limits (action_type, identifier) VALUES (?, ?)");
        $stmt->bind_param("ss", $action_type, $identifier);
        $stmt->execute();
        $stmt->close();
        
        return true;
    }

    // -------------------------------------------------------------
    // ACTIVITY LOGGING
    // -------------------------------------------------------------

    public function logActivity($user_id, $email, $action, $description) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        
        $stmt = $this->conn->prepare("INSERT INTO activity_logs (user_id, user_email, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $user_id, $email, $action, $description, $ip, $ua);
        $stmt->execute();
        $stmt->close();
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
