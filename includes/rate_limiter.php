<?php
/**
 * Rate Limiting Implementation
 * Prevents abuse through request throttling
 */

/**
 * Check rate limit for an action
 * @param string $action Action identifier (e.g., 'search', 'download', 'comment')
 * @param int $limit Maximum requests allowed
 * @param int $window Time window in seconds
 * @return bool True if within limit, false if exceeded
 */
function checkRateLimit($action, $limit = 10, $window = 60) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = "rate_limit_{$action}_{$ip}";
    
    // Use APCu if available for better performance
    if (function_exists('apcu_fetch')) {
        return checkRateLimitAPCu($key, $limit, $window);
    } else {
        return checkRateLimitSession($action, $limit, $window);
    }
}

/**
 * APCu-based rate limiting
 * @param string $key Cache key
 * @param int $limit Request limit
 * @param int $window Time window
 * @return bool
 */
function checkRateLimitAPCu($key, $limit, $window) {
    $count = apcu_fetch($key);
    
    if ($count === false) {
        // First request
        apcu_store($key, 1, $window);
        return true;
    }
    
    if ($count >= $limit) {
        // Limit exceeded
        http_response_code(429);
        header('Retry-After: ' . $window);
        header('Content-Type: application/json');
        die(json_encode([
            'error' => 'Too many requests. Please try again later.',
            'retry_after' => $window
        ]));
    }
    
    // Increment counter
    apcu_inc($key);
    return true;
}

/**
 * Session-based rate limiting (fallback)
 * @param string $action Action identifier
 * @param int $limit Request limit
 * @param int $window Time window
 * @return bool
 */
function checkRateLimitSession($action, $limit, $window) {
    if (!isset($_SESSION)) {
        session_start();
    }
    
    if (!isset($_SESSION['rate_limit'])) {
        $_SESSION['rate_limit'] = [];
    }
    
    if (!isset($_SESSION['rate_limit'][$action])) {
        $_SESSION['rate_limit'][$action] = [
            'count' => 0,
            'reset' => time() + $window
        ];
    }
    
    $data = &$_SESSION['rate_limit'][$action];
    
    // Reset if window expired
    if (time() > $data['reset']) {
        $data = [
            'count' => 0,
            'reset' => time() + $window
        ];
    }
    
    if ($data['count'] >= $limit) {
        $retryAfter = $data['reset'] - time();
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        header('Content-Type: application/json');
        die(json_encode([
            'error' => 'Too many requests. Please try again later.',
            'retry_after' => $retryAfter
        ]));
    }
    
    $data['count']++;
    return true;
}

/**
 * Get remaining requests for an action
 * @param string $action Action identifier
 * @param int $limit Maximum requests
 * @return int Remaining requests
 */
function getRemainingRequests($action, $limit = 10) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = "rate_limit_{$action}_{$ip}";
    
    if (function_exists('apcu_fetch')) {
        $count = apcu_fetch($key);
        return $count === false ? $limit : max(0, $limit - $count);
    } else {
        if (!isset($_SESSION['rate_limit'][$action])) {
            return $limit;
        }
        return max(0, $limit - $_SESSION['rate_limit'][$action]['count']);
    }
}

/**
 * Reset rate limit for an action (admin use)
 * @param string $action Action identifier
 * @param string|null $ip IP address (null for current)
 * @return bool Success
 */
function resetRateLimit($action, $ip = null) {
    $ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $key = "rate_limit_{$action}_{$ip}";
    
    if (function_exists('apcu_delete')) {
        return apcu_delete($key);
    } else {
        if (isset($_SESSION['rate_limit'][$action])) {
            unset($_SESSION['rate_limit'][$action]);
            return true;
        }
    }
    
    return false;
}
?>
