<?php
/**
 * Database-backed Rate Limiter for OTP and other sensitive operations
 * Prevents bypass through session clearing or incognito mode
 */

class DatabaseRateLimiter {
    private $conn;
    private $tableReady = false;
    private static ?bool $cachedTableReady = null;
    
    public function __construct($db_connection) {
        $this->conn = $db_connection;
        if (self::$cachedTableReady !== null) {
            $this->tableReady = self::$cachedTableReady;
        } else {
            $this->tableReady = $this->ensureTable();
            self::$cachedTableReady = $this->tableReady;
        }
    }
    
    /**
     * Verify rate_limit_log table exists. Migrations own schema changes.
     */
    private function ensureTable() {
        if (!$this->conn || $this->conn->connect_error) return false;
        
        $stmt = $this->conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rate_limit_log' LIMIT 1");
        if (!$stmt) return false;
        $stmt->execute();
        $table = $stmt->get_result();
        if (!$table || $table->num_rows === 0) {
            $stmt->close();
            error_log("[SECURITY_SCHEMA_MISSING] rate_limit_log table missing. Run migrations.");
            return false;
        }
        $stmt->close();
        return true;
    }
    
    /**
     * Check if action is rate limited
     * 
     * @param string $identifier Unique identifier (user_id, IP, institution_id, etc.)
     * @param string $action Action being performed
     * @param int $max_attempts Maximum attempts allowed
     * @param int $window_seconds Time window in seconds
     * @return array ['allowed' => bool, 'remaining' => int, 'reset_in' => int]
     */
    public function check($identifier, $action, $max_attempts = 5, $window_seconds = 300) {
        if (!$this->tableReady) {
            return ['allowed' => false, 'remaining' => 0, 'reset_in' => $window_seconds];
        }

        // Clean old entries first (older than window)
        $cleanup_stmt = $this->conn->prepare(
            "DELETE FROM rate_limit_log 
             WHERE attempt_time < DATE_SUB(NOW(), INTERVAL ? SECOND)"
        );
        $cleanup_stmt->bind_param("i", $window_seconds);
        $cleanup_stmt->execute();
        $cleanup_stmt->close();
        
        // Count recent attempts
        $count_stmt = $this->conn->prepare(
            "SELECT COUNT(*) as attempt_count, MIN(attempt_time) as first_attempt
             FROM rate_limit_log 
             WHERE identifier = ? 
             AND action = ? 
             AND attempt_time > DATE_SUB(NOW(), INTERVAL ? SECOND)"
        );
        $count_stmt->bind_param("ssi", $identifier, $action, $window_seconds);
        $count_stmt->execute();
        $result = $count_stmt->get_result()->fetch_assoc();
        $count_stmt->close();
        
        $current_attempts = $result['attempt_count'] ?? 0;
        $first_attempt = $result['first_attempt'];
        
        $remaining = max(0, $max_attempts - $current_attempts);
        $reset_in = 0;
        
        if ($first_attempt) {
            $first_timestamp = strtotime($first_attempt);
            $reset_in = max(0, $window_seconds - (time() - $first_timestamp));
        }
        
        if ($current_attempts >= $max_attempts) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_in' => $reset_in
            ];
        }
        
        // Log this attempt
        $log_stmt = $this->conn->prepare(
            "INSERT INTO rate_limit_log (identifier, action) VALUES (?, ?)"
        );
        $log_stmt->bind_param("ss", $identifier, $action);
        $log_stmt->execute();
        $log_stmt->close();
        
        return [
            'allowed' => true,
            'remaining' => $remaining - 1, // Subtract 1 because we just logged this attempt
            'reset_in' => $window_seconds
        ];
    }
    
    /**
     * Reset rate limit for identifier
     */
    public function reset($identifier, $action) {
        $stmt = $this->conn->prepare(
            "DELETE FROM rate_limit_log WHERE identifier = ? AND action = ?"
        );
        $stmt->bind_param("ss", $identifier, $action);
        $stmt->execute();
        $stmt->close();
    }
}
