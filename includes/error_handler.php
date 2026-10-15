<?php
/**
 * Custom Error Handler
 * Logs errors but doesn't display sensitive information
 */

// Determine if we're in development or production from explicit configuration only.
$is_development = (getenv('APP_ENV') === 'development');

$display = $is_development ? '1' : '0';
error_reporting(E_ALL);
ini_set('display_errors', $display);
ini_set('display_startup_errors', $display);

// Always log errors. Production packages intentionally exclude runtime log
// directories, so keep the host PHP log as the fallback when the application
// log directory has not been provisioned or is not writable.
ini_set('log_errors', 1);
$application_log_dir = __DIR__ . '/../logs';
if (is_dir($application_log_dir) && is_writable($application_log_dir)) {
    ini_set('error_log', $application_log_dir . '/php_errors.log');
}

// Custom error handler
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    global $is_development;
    
    // Log the error
    $error_message = "PHP Error [$errno]: $errstr in $errfile on line $errline";
    error_log($error_message);
    
    // Display error only in development
    if ($is_development) {
        $is_api_request = (isset($_SERVER['REQUEST_URI']) && (strpos($_SERVER['REQUEST_URI'], 'api/') !== false || strpos($_SERVER['REQUEST_URI'], '_ajax.php') !== false));

        if ($is_api_request && !headers_sent()) {
            // Force JSON only for dedicated API endpoints
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'status' => 'error', 'message' => $error_message]);
            exit;
        } 
        
        // For general AJAX (like module loading) or direct loads, show HTML-friendly error
        if (!headers_sent()) {
            echo "<div style='background: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 4px; font-family: sans-serif; font-size: 13px;'>";
            echo "<strong>PHP Error:</strong> " . htmlspecialchars($errstr, ENT_QUOTES, 'UTF-8');
            echo " Index: " . basename($errfile) . " (L$errline)";
            echo "</div>";
        }
    } else {
        // In production, show generic error message
        if ($errno === E_ERROR || $errno === E_USER_ERROR) {
            if (php_sapi_name() === 'cli') {
                fwrite(STDERR, "[PHP ERROR] {$errstr} in {$errfile} on line {$errline}\n");
                exit(1);
            }
            http_response_code(500);
            echo "An error occurred. Please try again later.";
        }
    }
    
    return true; // Don't execute PHP internal error handler
}

// Set custom error handler
set_error_handler('customErrorHandler');

// Custom exception handler
function customExceptionHandler($exception) {
    global $is_development;
    
    $error_message = date('[Y-m-d H:i:s] ') . "Uncaught Exception: " . $exception->getMessage() . 
                     " in " . $exception->getFile() . " on line " . $exception->getLine() . "\n";
    error_log($error_message);
    
    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, $error_message . $exception->getTraceAsString() . "\n");
        exit(1);
    }
    
    global $is_development;
    if ($is_development) {
        // Detect if client expects JSON
        $accepts_json = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') || 
                   (isset($_GET['ajax']) || isset($_POST['ajax'])) ||
                   (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty') ||
                   (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                   (isset($_SERVER['REQUEST_URI']) && (strpos($_SERVER['REQUEST_URI'], 'api/') !== false || strpos($_SERVER['REQUEST_URI'], 'save_') !== false));

        if ($is_ajax) {
            while (ob_get_level()) ob_end_clean();
            if (!headers_sent()) {
                header('Content-Type: application/json');
            }
            echo json_encode(['success' => false, 'status' => 'error', 'message' => "Uncaught Exception: " . $exception->getMessage()]);
            exit;
        } 
        
        if (!headers_sent()) {
            echo "<div style='background: #f8d7da; color: #721c24; padding: 10px; margin: 10px; border: 1px solid #f5c6cb; border-radius: 4px;'>";
            echo "<strong>Uncaught Exception:</strong> " . htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8');
            echo "<br><small>File: " . $exception->getFile() . ", Line: " . $exception->getLine() . "</small>";
            echo "<details><summary style='cursor:pointer; color:#721c24; margin-top:5px;'>View Stack Trace</summary><pre>" . htmlspecialchars($exception->getTraceAsString(), ENT_QUOTES, 'UTF-8') . "</pre></details>";
            echo "</div>";
        }
    } else {
        http_response_code(500);
        echo "An error occurred. Please try again later.";
    }
}

set_exception_handler('customExceptionHandler');

// Ensure logs directory exists
// $logs_dir = __DIR__ . '/../logs';
// if (!is_dir($logs_dir)) {
//     mkdir($logs_dir, 0755, true);
// }

/**
 * Handle general application errors with redirection
 * @param string $message Error message
 * @param string $redirect Redirect location
 * @param string $logLevel Log level (ERROR, WARNING, INFO)
 * @return void
 */
function handleError($message, $redirect = 'resources.php', $logLevel = 'ERROR') {
    $sanitizedMessage = sanitizeLogMessage($message);
    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    error_log("[$timestamp] [$logLevel] IP: $ip | $sanitizedMessage");
    
    $errorCode = substr(md5($message . time()), 0, 8);
    header("Location: $redirect?error=system_error&code=$errorCode");
    exit();
}

/**
 * Handle security-related errors
 * @param string $message Security error message
 * @param string|null $ip IP address
 * @param bool $ban Whether to log for potential ban
 * @return void
 */
function handleSecurityError($message, $ip = null, $ban = false) {
    $ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $timestamp = date('Y-m-d H:i:s');
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    $logMessage = "[$timestamp] [SECURITY] IP: $ip | UA: $userAgent | $message";
    error_log($logMessage);
    
    if ($ban) {
        logPotentialBan($ip, $message);
    }
    
    http_response_code(403);
    header("Location: index.php?error=access_denied");
    exit();
}

/**
 * Handle database errors
 * @param string $query Query that failed (will be sanitized)
 * @param string $error Error message
 * @param string $redirect Redirect location
 * @return void
 */
function handleDatabaseError($query, $error, $redirect = 'resources.php') {
    $timestamp = date('Y-m-d H:i:s');
    $queryPreview = substr($query, 0, 50) . '...';
    $errorPreview = substr($error, 0, 100);
    error_log("[$timestamp] [DB_ERROR] Query: $queryPreview | Error: $errorPreview");
    
    handleError("Database operation failed", $redirect, 'ERROR');
}

/**
 * Sanitize log message to remove sensitive data
 * @param string $message Message to sanitize
 * @return string Sanitized message
 */
function sanitizeLogMessage($message) {
    $message = preg_replace('/SELECT .* FROM/i', 'SELECT [REDACTED] FROM', $message);
    $message = preg_replace('/password[\'"]?\s*[:=]\s*[\'"]?[^\s\'"]+/i', 'password=[REDACTED]', $message);
    $message = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[EMAIL_REDACTED]', $message);
    return substr($message, 0, 500);
}

/**
 * Log potential ban candidate
 * @param string $ip IP address
 * @param string $reason Reason for potential ban
 * @return void
 */
function logPotentialBan($ip, $reason) {
    global $conn;
    if (!$conn) return;
    
    $stmt = $conn->prepare("
        INSERT INTO security_log (ip_address, event_type, description, created_at) 
        VALUES (?, 'potential_ban', ?, NOW())
        ON DUPLICATE KEY UPDATE event_count = event_count + 1, last_event = NOW()
    ");
    
    if ($stmt) {
        $stmt->bind_param("ss", $ip, $reason);
        $stmt->execute();
        $stmt->close();
    }
}
