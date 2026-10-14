<?php
/**
 * Security Helper Functions for Student Management
 * Addresses critical security vulnerabilities identified in security audit
 */

// ============================================================================
// CSV INJECTION PREVENTION (Issue #3)
// ============================================================================

/**
 * Sanitize data for CSV export to prevent formula injection
 * Protects against Excel/Sheets executing formulas from user input
 * 
 * @param string $value The value to sanitize
 * @return string Sanitized value safe for CSV export
 */
function sanitizeCSVValue($value, $forFputcsv = false) {
    if (empty($value)) return '';
    
    $value = (string)$value;
    
    // Check if value starts with dangerous characters
    $dangerousChars = ['=', '+', '-', '@', "\t", "\r"];
    
    if (in_array(substr($value, 0, 1), $dangerousChars)) {
        // Prefix with single quote to force text interpretation
        $value = "'" . $value;
    }
    
    if ($forFputcsv) {
        // Return raw value (safe from injection) for fputcsv() to handle quoting
        return $value;
    }
    
    // Escape double quotes and wrap in quotes for manual CSV construction
    return '"' . str_replace('"', '""', $value) . '"';
}

// ============================================================================
// ENHANCED EMAIL VALIDATION (Issue #2)
// ============================================================================

/**
 * Validate email with enhanced security checks
 * Prevents disposable emails, homograph attacks, and injection patterns
 * 
 * @param string $email Email to validate
 * @return array ['valid' => bool, 'error' => string|null]
 */
function validateEmailSecure($email) {
    if (empty($email)) {
        return ['valid' => true, 'error' => null]; // Email is optional
    }
    
    // Basic format validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['valid' => false, 'error' => 'Invalid email format'];
    }
    
    // Check for SQL injection patterns
    $sqlPatterns = [
        '/[\'\";]/',           // Quotes and semicolons
        '/--/',                // SQL comments
        '/\/\*/',              // Multi-line comments
        '/union\s+select/i',   // Union injection
        '/drop\s+table/i',     // Drop table
        '/insert\s+into/i',    // Insert injection
    ];
    
    foreach ($sqlPatterns as $pattern) {
        if (preg_match($pattern, $email)) {
            return ['valid' => false, 'error' => 'Email contains invalid characters'];
        }
    }
    
    // Check for homograph attacks (non-ASCII characters)
    if (!mb_check_encoding($email, 'ASCII')) {
        return ['valid' => false, 'error' => 'Email must contain only ASCII characters'];
    }
    
    // Extract domain
    $parts = explode('@', $email);
    if (count($parts) !== 2) {
        return ['valid' => false, 'error' => 'Invalid email format'];
    }
    
    $domain = strtolower($parts[1]);
    
    // Block common disposable email domains
    $disposableDomains = [
        'temp-mail.org', 'tempmail.com', 'guerrillamail.com', 'mailinator.com',
        '10minutemail.com', 'throwaway.email', 'fakeinbox.com', 'trashmail.com',
        'yopmail.com', 'maildrop.cc', 'getnada.com', 'temp-mail.io'
    ];
    
    if (in_array($domain, $disposableDomains)) {
        return ['valid' => false, 'error' => 'Disposable email addresses are not allowed'];
    }
    
    // Check domain has valid MX record (optional - can be slow)
    // Uncomment if you want strict validation
    // if (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
    //     return ['valid' => false, 'error' => 'Email domain does not exist'];
    // }
    
    return ['valid' => true, 'error' => null];
}

// ============================================================================
// RATE LIMITING (Issue #4)
// ============================================================================

/**
 * Simple rate limiter using session storage
 * For production, use Redis or Memcached for distributed systems
 * 
 * @param string $action Action identifier (e.g., 'bulk_delete', 'csv_import')
 * @param int $maxAttempts Maximum attempts allowed
 * @param int $windowSeconds Time window in seconds
 * @return array ['allowed' => bool, 'retry_after' => int|null]
 */
function checkRateLimit($action, $maxAttempts = 5, $windowSeconds = 60) {
    if (!isset($_SESSION['rate_limit'])) {
        $_SESSION['rate_limit'] = [];
    }
    
    $now = time();
    $key = $action . '_' . ($_SESSION['email'] ?? 'anonymous');
    
    // Initialize or clean old entries
    if (!isset($_SESSION['rate_limit'][$key])) {
        $_SESSION['rate_limit'][$key] = ['attempts' => [], 'blocked_until' => 0];
    }
    
    $rateData = &$_SESSION['rate_limit'][$key];
    
    // Check if currently blocked
    if ($rateData['blocked_until'] > $now) {
        return [
            'allowed' => false,
            'retry_after' => $rateData['blocked_until'] - $now
        ];
    }
    
    // Remove attempts outside the window
    $rateData['attempts'] = array_filter($rateData['attempts'], function($timestamp) use ($now, $windowSeconds) {
        return ($now - $timestamp) < $windowSeconds;
    });
    
    // Check if limit exceeded
    if (count($rateData['attempts']) >= $maxAttempts) {
        // Block for the window duration
        $rateData['blocked_until'] = $now + $windowSeconds;
        return [
            'allowed' => false,
            'retry_after' => $windowSeconds
        ];
    }
    
    // Record this attempt
    $rateData['attempts'][] = $now;
    
    return ['allowed' => true, 'retry_after' => null];
}

// ============================================================================
// ENHANCED USERNAME GENERATION (Issue #1)
// ============================================================================

/**
 * Generate unique, clean username for student
 * Uses roll number and current year (e.g. std2026101 or std2026cs05)
 * 
 * @param mysqli $conn Database connection
 * @param int $institution_id Institution ID
 * @param string $rollNo Student roll number
 * @param string $studentName Optional student name for fallback
 * @return string Generated username
 */
function generateUniqueUsername($conn, $institution_id, $rollNo = '', $studentName = '') {
    $maxRetries = 20;
    $currYear = date('Y');
    
    // Clean roll number (e.g., "CS-101" -> "cs101", "101" -> "101")
    $cleanRoll = preg_replace('/[^a-z0-9]/', '', strtolower(trim($rollNo)));
    
    if (!empty($cleanRoll)) {
        $base = 'std' . $currYear . $cleanRoll;
    } elseif (!empty($studentName)) {
        // Fallback to student first name: e.g. "std_anique"
        $parts = explode(' ', trim($studentName));
        $cleanFirst = preg_replace('/[^a-z0-9]/', '', strtolower($parts[0]));
        $base = !empty($cleanFirst) ? 'std_' . $cleanFirst : 'std' . $currYear;
    } else {
        $base = 'std' . $currYear;
    }
    
    for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
        if ($attempt === 0) {
            $candidate = (!empty($cleanRoll)) ? $base : $base . random_int(100, 999);
        } else {
            $candidate = $base . ($attempt === 1 && !empty($cleanRoll) ? '_2' : '_' . ($attempt + 1));
        }
        
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        if (!$stmt) {
            return $base . random_int(1000, 9999);
        }
        
        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $res = $stmt->get_result();
        $isTaken = ($res && $res->num_rows > 0);
        $stmt->close();
        
        if (!$isTaken) {
            return $candidate;
        }
    }
    
    // Fallback if loop finishes
    return 'std' . $currYear . substr(md5(uniqid('', true)), 0, 5);
}

// ============================================================================
// INPUT SANITIZATION
// ============================================================================

/**
 * Sanitize roll number to prevent injection
 */
function sanitizeRollNumber($rollNo) {
    // Remove any non-alphanumeric characters except hyphens, underscores, dots, and slashes
    return preg_replace('/[^a-zA-Z0-9\-_\/\.]/', '', trim((string)$rollNo));
}

/**
 * Sanitize student name
 */
function sanitizeStudentName($name) {
    // Remove HTML tags and trim
    $name = strip_tags(trim($name));
    
    // Remove any control characters
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
    
    // Limit length
    return mb_substr($name, 0, 100);
}

/**
 * Validate and store a student profile image.
 */
function validateImageUploadSecure(array $file): array {
    require_once __DIR__ . '/security.php';

    $validation = validateUploadedFile($file, ['image'], 2 * 1024 * 1024);
    if (!$validation['valid']) {
        return ['valid' => false, 'error' => $validation['error'] ?? 'Invalid image upload.'];
    }

    $uploadDir = dirname(__DIR__) . '/uploads/student_images/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return ['valid' => false, 'error' => 'Unable to create student image directory.'];
    }

    $filename = 'student_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $validation['ext'];
    $target = $uploadDir . $filename;
    $moved = php_sapi_name() === 'cli'
        ? @rename($file['tmp_name'], $target)
        : move_uploaded_file($file['tmp_name'], $target);

    if (!$moved) {
        return ['valid' => false, 'error' => 'Unable to save uploaded student image.'];
    }

    return ['valid' => true, 'filename' => $filename];
}

// ============================================================================
// TRANSACTION SAFETY (Issue #6)
// ============================================================================

/**
 * Safe transaction rollback that checks state
 */
function safeRollback($conn) {
    try {
        // Universal safe rollback for all PHP versions
        // We suppress the warning if there is no active transaction
        @$conn->rollback();
    } catch (Exception $e) {
        // error_log("Rollback error: " . $e->getMessage());
    }
}

/**
 * Safe transaction commit with error handling
 */
function safeCommit($conn) {
    try {
        // Universal safe commit for all PHP versions
        return @$conn->commit();
    } catch (Exception $e) {
        error_log("Commit error: " . $e->getMessage());
        safeRollback($conn);
        return false;
    }
}

// ============================================================================
// DATABASE HELPERS
// ============================================================================

/**
 * Check if roll number exists (excluding specific student ID)
 */
function rollNumberExists($conn, $institution_id, $rollNo, $excludeStudentId = null) {
    if ($excludeStudentId) {
        $stmt = $conn->prepare("SELECT 1
            FROM (
                SELECT s.id AS student_id
                FROM students s
                WHERE s.institution_id = ? AND s.roll_no = ? AND s.id != ?
                UNION ALL
                SELECT sa.student_id
                FROM student_admissions sa
                WHERE sa.institution_id = ? AND sa.roll_number = ? AND sa.status = 'active' AND sa.student_id != ?
                UNION ALL
                SELECT tr.student_id
                FROM student_transfer_requests tr
                WHERE tr.institution_id = ? AND tr.new_roll_number = ? AND tr.status = 'pending_payment' AND tr.student_id != ?
            ) occupied_rolls
            LIMIT 1");
        $stmt->bind_param("isiisiisi", $institution_id, $rollNo, $excludeStudentId, $institution_id, $rollNo, $excludeStudentId, $institution_id, $rollNo, $excludeStudentId);
    } else {
        $stmt = $conn->prepare("SELECT 1
            FROM (
                SELECT s.id AS student_id
                FROM students s
                WHERE s.institution_id = ? AND s.roll_no = ?
                UNION ALL
                SELECT sa.student_id
                FROM student_admissions sa
                WHERE sa.institution_id = ? AND sa.roll_number = ? AND sa.status = 'active'
                UNION ALL
                SELECT tr.student_id
                FROM student_transfer_requests tr
                WHERE tr.institution_id = ? AND tr.new_roll_number = ? AND tr.status = 'pending_payment'
            ) occupied_rolls
            LIMIT 1");
        $stmt->bind_param("isisis", $institution_id, $rollNo, $institution_id, $rollNo, $institution_id, $rollNo);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    
    return $exists;
}

/**
 * Cascade delete student related records
 * Prevents orphaned records (Issue #10)
 */
function cascadeDeleteStudent($conn, $studentId, $institutionId) {
    $tables = [
        'performance' => 'student_id',
        'attendance' => 'student_id',
        'student_promotion_history' => 'student_id',
        // Add other related tables as needed
    ];
    
    foreach ($tables as $table => $column) {
        $stmt = $conn->prepare("DELETE FROM $table WHERE $column = ? AND institution_id = ?");
        $stmt->bind_param("ii", $studentId, $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

// ============================================================================
// TIMEZONE HANDLING (Issue #23)
// ============================================================================

/**
 * Get current date in institution timezone
 */
function getInstitutionDate($institution) {
    $timezone = $institution['timezone'] ?? 'UTC';
    
    try {
        $tz = new DateTimeZone($timezone);
        $dt = new DateTime('now', $tz);
        return $dt->format('Y-m-d');
    } catch (Exception $e) {
        // Fallback to UTC
        return gmdate('Y-m-d');
    }
}

/**
 * Get current datetime in institution timezone
 */
function getInstitutionDateTime($institution) {
    $timezone = $institution['timezone'] ?? 'UTC';
    
    try {
        $tz = new DateTimeZone($timezone);
        $dt = new DateTime('now', $tz);
        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return gmdate('Y-m-d H:i:s');
    }
}
/**
 * Robustly identify the current student ID for the session
 * Handles both student role and admin demo preview mode
 * 
 * @param mysqli $conn Database connection
 * @return int|null Found student ID or null
 */
function getStudentIdForSession($conn) {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $sessionRole = $_SESSION['role'] ?? '';
    $isDemoStudentPreview = !empty($_SESSION['is_demo']) && $_SESSION['is_demo'] === true;
    if ($sessionRole !== 'student' && !$isDemoStudentPreview) {
        return null;
    }

    $sessionInstitutionId = (int)($_SESSION['institution_id'] ?? 0);

    // 1. Try session first, but only when it belongs to the session institution.
    if ($sessionInstitutionId > 0 && isset($_SESSION['student_id']) && !empty($_SESSION['student_id'])) {
        $sid = (int)$_SESSION['student_id'];
        
        // Optional: Verify if this is an "Active" profile. 
        // If it's graduated/inactive, we might want to re-check if a better one exists
        // to handle cases where a student was promoted or re-enrolled.
        $check = $conn->prepare("SELECT status FROM students WHERE id = ? AND institution_id = ?");
        $check->bind_param("ii", $sid, $sessionInstitutionId);
        $check->execute();
        $st = $check->get_result()->fetch_assoc();
        $check->close();
        
        if ($st && $st['status'] === 'active') {
             return $sid;
        }
        // If not active, flow down to re-lookup logic
    }
    
    // 2. Fallback to lookup from User ID
    if (isset($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
        
        $u_stmt = $conn->prepare("SELECT username, institution_id, role FROM users WHERE id = ?");
        $u_stmt->bind_param("i", $uid);
        $u_stmt->execute();
        $u_res = $u_stmt->get_result();
        
        if ($u_row = $u_res->fetch_assoc()) {
            $username = $u_row['username'];
            $inst_id = (int)$u_row['institution_id'];
            $role = $u_row['role'];
            
            // Sync institution_id in session if missing
            if (!isset($_SESSION['institution_id'])) $_SESSION['institution_id'] = $inst_id;
            
            $found_id = null;
            
            // Find specific student for this user (Favoring Active profiles)
            if ($role === 'student' && !empty($username)) {
                $s_stmt = $conn->prepare("SELECT id FROM students WHERE username = ? AND institution_id = ? ORDER BY (status = 'active') DESC, id DESC LIMIT 1");
                $s_stmt->bind_param("si", $username, $inst_id);
                $s_stmt->execute();
                if ($s_row = $s_stmt->get_result()->fetch_assoc()) {
                    $found_id = (int)$s_row['id'];
                    $_SESSION['student_id'] = $found_id; // Cache it
                }
                $s_stmt->close();
            }
            

            $u_stmt->close();
            return $found_id;
        }
        $u_stmt->close();
    }
    
    return null;
}
