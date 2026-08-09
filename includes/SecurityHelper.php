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
        // Create table if not exists
        $this->conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            email VARCHAR(255) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(20) DEFAULT 'failure',
            location VARCHAR(100) DEFAULT 'Unknown',
            INDEX (ip_address),
            INDEX (attempt_time)
        )");

        // Add columns if missing (Simple Migration)
        $cols = $this->conn->query("SHOW COLUMNS FROM login_attempts");
        $existing = [];
        while($row = $cols->fetch_assoc()) $existing[] = $row['Field'];
        
        if (!in_array('status', $existing)) {
            $this->conn->query("ALTER TABLE login_attempts ADD COLUMN status VARCHAR(20) DEFAULT 'failure'");
        }
        if (!in_array('location', $existing)) {
            $this->conn->query("ALTER TABLE login_attempts ADD COLUMN location VARCHAR(100) DEFAULT 'Unknown'");
        }
    }

    public function checkLoginThrottle($ip) {
        $this->ensureLoginTable();
        // Allow max 5 FAILED attempts per minute
        $limit = 5;
        
        $stmt = $this->conn->prepare("SELECT COUNT(*) as count FROM login_attempts WHERE ip_address = ? AND status = 'failure' AND attempt_time > (NOW() - INTERVAL 1 MINUTE)");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        return $res['count'] < $limit;
    }

    private function getGeoLocation($ip) {
        if ($ip == '::1' || $ip == '127.0.0.1') return 'Localhost';
        
        // Use a fast, free public API (ip-api.com) with timeout
        // Note: Production systems should use a local DB (MaxMind) to avoid latency/rate limits
        $url = "http://ip-api.com/json/{$ip}?fields=status,country,city";
        $ctx = stream_context_create(['http'=> ['timeout' => 2]]); // 2s timeout
        
        try {
            $json = @file_get_contents($url, false, $ctx);
            if ($json) {
                $data = json_decode($json, true);
                if ($data && $data['status'] == 'success') {
                    return $data['city'] . ', ' . $data['country'];
                }
            }
        } catch (Exception $e) {}
        
        return 'Unknown';
    }

    public function logLogin($ip, $email, $status) {
        $this->ensureLoginTable();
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
        // Ensure table exists (Lazy migration)
        $this->conn->query("CREATE TABLE IF NOT EXISTS rate_limits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action_type VARCHAR(50) NOT NULL,
            identifier VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (action_type, identifier)
        )");
        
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
        $ip = $_SERVER['REMOTE_ADDR'];
        $ua = $_SERVER['HTTP_USER_AGENT'];
        
        $stmt = $this->conn->prepare("INSERT INTO activity_logs (user_id, user_email, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $user_id, $email, $action, $description, $ip, $ua);
        $stmt->execute();
        $stmt->close();
    }

    // -------------------------------------------------------------
    // 2FA (TOTP) - Simple RFC 6238 Implementation
    // -------------------------------------------------------------

    public function generate2FASecret() {
        // Generate 16 chars base32 secret
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < 16; $i++) {
            $secret .= $chars[rand(0, 31)];
        }
        return $secret;
    }

    public function verifyTOTP($secret, $code) {
        if (empty($secret) || empty($code)) return false;

        // Check current slice and adjacent previous/next for generic drift allowance
        $ts = floor(time() / 30);
        for ($i = -1; $i <= 1; $i++) {
            if ($this->getCode($secret, $ts + $i) == $code) {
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
        $salt = defined('APP_ENCRYPTION_KEY') && !empty(APP_ENCRYPTION_KEY) 
            ? APP_ENCRYPTION_KEY 
            : ($_ENV['APP_ENCRYPTION_KEY'] ?? getenv('APP_ENCRYPTION_KEY') ?: ($_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: 'SA_FALLBACK_KEY_2025'));
        $key_base = defined('DB_NAME') ? DB_NAME : 'SHARE';
        return hash('sha256', $salt . $key_base, true);
    }

    public static function encrypt($data) {
        if (empty($data)) return '';
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($data, 'aes-256-cbc', self::getEncryptionKey(), 0, $iv);
        return base64_encode($iv . $encrypted);
    }

    public static function decrypt($data) {
        if (empty($data)) return '';
        $decoded = base64_decode($data);
        if ($decoded === false) return '';
        $iv_len = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($decoded) < $iv_len) return '';
        $iv = substr($decoded, 0, $iv_len);
        $encrypted = substr($decoded, $iv_len);
        $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', self::getEncryptionKey(), 0, $iv);
        if ($decrypted === false) {
            return '';
        }
        return $decrypted;
    }
}
?>
