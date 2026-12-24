<?php
/**
 * Security Helper Functions
 * CSRF Protection, Anti-CSV Injection, and Security Utilities
 */

if (!function_exists('generateCSRFToken')) {
    /**
     * Generate CSRF token and store in session
     */
    function generateCSRFToken() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validateCSRFToken')) {
    /**
     * Validate CSRF token
     */
    function validateCSRFToken($token) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (empty($_SESSION['csrf_token']) || !is_string($token)) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('getCSRFTokenField')) {
    /**
     * Get CSRF token field HTML
     */
    function getCSRFTokenField() {
        $token = generateCSRFToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }
}

/**
 * Verify CSRF token from POST request or custom header
 */
if (!function_exists('verifyCSRFToken')) {
    function verifyCSRFToken() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return true; // CSRF only applies to state-changing operations (POST)
        }
        
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (empty($token)) {
            return false;
        }
        
        return validateCSRFToken($token);
    }
}

/**
 * Neutralize CSV / Spreadsheet Formula Injection (CWE-1236)
 * Prefixes cells beginning with =, +, -, @, tab, or newline with a single quote.
 */
if (!function_exists('sanitizeCsvCell')) {
    function sanitizeCsvCell($value) {
        if ($value === null || $value === '') {
            return '';
        }
        $str = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
        if (preg_match('/^[=+\-@]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }
}

if (!function_exists('sanitizeCsvRow')) {
    function sanitizeCsvRow(array $row): array {
        $clean = [];
        foreach ($row as $k => $v) {
            $clean[$k] = sanitizeCsvCell($v);
        }
        return $clean;
    }
}

/**
 * Check if an IP address falls within a CIDR range or matches an exact IP
 */
function ipInCidrRange($ip, $range) {
    $range = trim($range);
    if (empty($range)) return false;

    if (strpos($range, '/') === false) {
        return $ip === $range;
    }

    list($subnet, $bits) = explode('/', $range, 2);
    $ipLong = ip2long($ip);
    $subnetLong = ip2long($subnet);

    if ($ipLong === false || $subnetLong === false) return false;

    $mask = -1 << (32 - (int)$bits);
    $subnetLong &= $mask;

    return ($ipLong & $mask) === $subnetLong;
}

/**
 * Robustly get the user's IP address
 * Prioritizes REMOTE_ADDR and parses proxy headers right-to-left if REMOTE_ADDR is a trusted proxy/CDN range
 */
function getUserIP() {
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $remoteIp = normalizeLocalhost(trim($remoteIp));

    // Trust proxy headers ONLY if REMOTE_ADDR is a known trusted proxy (localhost or TRUSTED_PROXIES env)
    $trustedProxies = getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '');
    $isTrusted = ($remoteIp === '127.0.0.1');

    if (!$isTrusted && !empty($trustedProxies)) {
        $allowedList = array_map('trim', explode(',', $trustedProxies));
        foreach ($allowedList as $allowed) {
            if (ipInCidrRange($remoteIp, $allowed)) {
                $isTrusted = true;
                break;
            }
        }
    }

    if (!$isTrusted) {
        return $remoteIp;
    }

    // CF-Connecting-IP is set by Cloudflare and cannot be forged by clients
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfIp = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return normalizeLocalhost($cfIp);
        }
    }

    // X-Forwarded-For appends to the RIGHT. Parse right-to-left to find the client IP set by the proxy.
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
        $ips = array_reverse($ips);
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return normalizeLocalhost($ip);
            }
        }
    }

    return $remoteIp;
}

/**
 * Normalize localhost addresses to prevent IPv6/IPv4 mismatch
 */
function normalizeLocalhost($ip) {
    // Convert IPv6 localhost to IPv4
    if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') {
        return '127.0.0.1';
    }
    return $ip;
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Require an authenticated application session.
 */
function requireLogin($redirectUri = null, bool $json = false, ?array $jsonPayload = null, ?string $textPayload = null): void {
    if (isLoggedIn()) {
        global $conn;
        if (!($conn instanceof mysqli)) {
            return;
        }
        require_once __DIR__ . '/AuthSessionService.php';
        if ((new AuthSessionService($conn))->enforceCurrent()) {
            $isSetupPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'setup_2fa.php';
            if (empty($_SESSION['force_2fa_setup']) || $isSetupPage) {
                require_once __DIR__ . '/StaffTransfer.php';
                StaffTransfer::watchDownloads($conn);
                return;
            }
            if ($json) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'code' => 'two_factor_setup_required', 'message' => 'Two-factor authentication setup is required.']);
                exit;
            }
            if ($textPayload !== null) {
                http_response_code(403);
                echo 'Two-factor authentication setup is required.';
                exit;
            }
            header('Location: ' . getAppBaseUrl() . 'auth/setup_2fa.php');
            exit;
        }
        AuthSessionService::clearLocalSession();
    }

    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode($jsonPayload ?? ['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }

    if ($textPayload !== null) {
        http_response_code(401);
        echo $textPayload;
        exit;
    }

    header("Location: " . getLoginUrl($redirectUri ?? ($_SERVER['REQUEST_URI'] ?? null)));
    exit;
}

/**
 * Strict File Signature & MIME Validator (CWE-434 Defense)
 * 
 * Verifies uploaded files against:
 * 1. Native PHP upload error flags
 * 2. Hard file size thresholds
 * 3. Whitelisted file extensions
 * 4. Genuine MIME type detected via finfo (magic bytes inspection)
 * 5. Image structural validation via getimagesize() with anti-bomb pixel limits
 * 6. Code injection defense (blocks embedded <?php, <?=, <script signatures)
 * 
 * @param array $file The $_FILES['input_name'] array
 * @param array $allowedCategories e.g. ['image', 'document', 'archive'] or specific custom types
 * @param int $maxBytes Maximum allowed size in bytes (default: 10MB)
 * @return array ['valid' => bool, 'ext' => string, 'mime' => string, 'error' => string|null]
 */
function validateUploadedFile(array $file, array $allowedCategories = ['image'], int $maxBytes = 10485760): array {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $errMap = [
            UPLOAD_ERR_INI_SIZE   => 'Uploaded file exceeds server upload_max_filesize limit.',
            UPLOAD_ERR_FORM_SIZE  => 'Uploaded file exceeds form MAX_FILE_SIZE limit.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
        ];
        return [
            'valid' => false,
            'ext'   => '',
            'mime'  => '',
            'error' => $errMap[$file['error'] ?? UPLOAD_ERR_NO_FILE] ?? 'Upload failed with error code: ' . ($file['error'] ?? 'unknown')
        ];
    }

    // 1. File size check
    if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
        $maxMb = round($maxBytes / (1024 * 1024), 2);
        return [
            'valid' => false,
            'ext'   => '',
            'mime'  => '',
            'error' => "File size (" . round($file['size'] / (1024 * 1024), 2) . " MB) exceeds maximum allowed limit of {$maxMb} MB."
        ];
    }

    if (php_sapi_name() !== 'cli' && !is_uploaded_file($file['tmp_name'])) {
        return [
            'valid' => false,
            'ext'   => '',
            'mime'  => '',
            'error' => 'Security Error: File is not a valid uploaded file.'
        ];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    // Category mappings: Extension => Allowed MIME types
    $typeDefinitions = [
        'image' => [
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'webp' => ['image/webp'],
            'gif'  => ['image/gif'],
            'ico'  => ['image/x-icon', 'image/vnd.microsoft.icon', 'image/ico'],
        ],
        'document' => [
            'pdf'  => ['application/pdf'],
            'doc'  => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'txt'  => ['text/plain'],
            'csv'  => ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv', 'text/x-csv', 'application/x-csv'],
            'xls'  => ['application/vnd.ms-excel'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'ppt'  => ['application/vnd.ms-powerpoint'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        ],
        'archive' => [
            'zip'  => ['application/zip', 'application/x-zip-compressed'],
        ],
    ];

    $allowedMap = [];
    foreach ($allowedCategories as $catOrExt) {
        if (isset($typeDefinitions[$catOrExt])) {
            $allowedMap = array_merge($allowedMap, $typeDefinitions[$catOrExt]);
        } elseif (is_string($catOrExt)) {
            // Direct extension match across all categories
            foreach ($typeDefinitions as $def) {
                if (isset($def[$catOrExt])) {
                    $allowedMap[$catOrExt] = $def[$catOrExt];
                }
            }
        }
    }

    if (empty($allowedMap) || !isset($allowedMap[$ext])) {
        $allowedExts = implode(', ', array_keys($allowedMap));
        return [
            'valid' => false,
            'ext'   => $ext,
            'mime'  => '',
            'error' => "Invalid file extension '.$ext'. Allowed extensions: {$allowedExts}."
        ];
    }

    // 2. MIME inspection using finfo (magic bytes)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']);
    if (!$detectedMime) {
        return [
            'valid' => false,
            'ext'   => $ext,
            'mime'  => '',
            'error' => 'Unable to verify file format signature.'
        ];
    }

    if (!in_array($detectedMime, $allowedMap[$ext], true)) {
        return [
            'valid' => false,
            'ext'   => $ext,
            'mime'  => $detectedMime,
            'error' => "Security Error: File extension '.$ext' does not match genuine file signature ($detectedMime)."
        ];
    }

    // 3. Image deep inspection (Anti-Polyglot / Anti-Bomb)
    if (strpos($detectedMime, 'image/') === 0 && $ext !== 'ico') {
        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false || $imgInfo[0] <= 0 || $imgInfo[1] <= 0) {
            return [
                'valid' => false,
                'ext'   => $ext,
                'mime'  => $detectedMime,
                'error' => 'Security Error: File content is not a valid or readable image structure.'
            ];
        }
        if ($imgInfo[0] > 6000 || $imgInfo[1] > 6000) {
            return [
                'valid' => false,
                'ext'   => $ext,
                'mime'  => $detectedMime,
                'error' => 'Image dimensions are too large (maximum 6000x6000px).'
            ];
        }
    }

    // 4. Text/Document safety check for PHP tags
    if (in_array($detectedMime, ['text/plain', 'text/csv', 'application/csv', 'text/x-csv', 'application/x-csv'], true)) {
        $sample = file_get_contents($file['tmp_name'], false, null, 0, 4096);
        if ($sample !== false && (stripos($sample, '<?php') !== false || stripos($sample, '<?=') !== false || stripos($sample, '<script') !== false)) {
            return [
                'valid' => false,
                'ext'   => $ext,
                'mime'  => $detectedMime,
                'error' => 'Security Error: File contains executable code signatures.'
            ];
        }
    }

    return [
        'valid' => true,
        'ext'   => $ext,
        'mime'  => $detectedMime,
        'error' => null
    ];
}
?>
