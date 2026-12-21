<?php
/**
 * License Verification Helper (Client Side)
 * Author: Antigravity
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
} elseif (!isset($_SESSION)) {
    $_SESSION = [];
}

class LicenseHelper {
    private static $license_file = __DIR__ . '/../config/license.key';
    private static $api_url = null;

    private static function getSecretKey() {
        if (file_exists(__DIR__ . '/../includes/EnvLoader.php')) {
            require_once(__DIR__ . '/../includes/EnvLoader.php');
            EnvLoader::load(__DIR__ . '/../.env');
        }
        return (string)(getenv('LICENSE_HMAC_SECRET') ?: ($_ENV['LICENSE_HMAC_SECRET'] ?? ''));
    }

    private static function getLocalKey() {
        if (!defined('APP_ENCRYPTION_KEY')) {
            if (file_exists(__DIR__ . '/../includes/EnvLoader.php')) {
                require_once(__DIR__ . '/../includes/EnvLoader.php');
                EnvLoader::load(__DIR__ . '/../.env');
            }
            $appKey = $_ENV['APP_KEY'] ?? getenv('APP_KEY') ?: '';
            if ($appKey === '') {
                throw new Exception('APP_KEY is not configured.');
            }
            define('APP_ENCRYPTION_KEY', $appKey);
        }
        return hash('sha256', 'license_local_key_' . APP_ENCRYPTION_KEY);
    }

    public static function resetApiUrl() {
        self::$api_url = null;
    }

    /**
     * Safely validates and normalizes a candidate licensing endpoint URL.
     * Supports http and https schemes. Appends /api/verify-license.php if not ending in .php.
     * Returns normalized URL string if valid, or null if invalid/malformed.
     */
    public static function validateAndNormalizeUrl($url) {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }
        $url = trim($url);

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $path = $parts['path'] ?? '';
        if ($path === '' || !preg_match('/\.php$/i', $path)) {
            $url = rtrim($url, '/') . '/api/verify-license.php';
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                return null;
            }
        }

        return $url;
    }

    public static function getApiUrl() {
        if (self::$api_url !== null) return self::$api_url;

        if (file_exists(__DIR__ . '/../includes/EnvLoader.php')) {
            require_once(__DIR__ . '/../includes/EnvLoader.php');
            EnvLoader::load(__DIR__ . '/../.env');
        }

        // 1. Explicit environment override (development/testing)
        $configuredUrl = trim((string)($_ENV['LICENSE_VERIFY_URL'] ?? getenv('LICENSE_VERIFY_URL') ?: ($_ENV['LICENSE_SERVER_URL'] ?? getenv('LICENSE_SERVER_URL') ?: '')));
        if ($configuredUrl !== '') {
            $validatedUrl = self::validateAndNormalizeUrl($configuredUrl);
            if ($validatedUrl !== null) {
                self::$api_url = $validatedUrl;
                return self::$api_url;
            }
        }

        // 2. Canonical production authority default
        self::$api_url = 'https://scholaraims.pro/api/verify-license.php';
        return self::$api_url;
    }

    private static $FAIL_SOFT = false; // Fail closed when license verification cannot be trusted.

    /**
     * Store license locally with encryption
     */
    public static function saveLicense($data) {
        if (!is_dir(dirname(self::$license_file))) {
            mkdir(dirname(self::$license_file), 0755, true);
        }

        // Encryption
        $data['domain'] = self::getHost();
        $data['status'] = $data['status'] ?? 'active';
        $plaintext = json_encode($data);
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($plaintext, 'aes-256-cbc', self::getLocalKey(), 0, $iv);
        
        // Final storage (IV + Encrypted + Signature)
        $payload = base64_encode($iv . $encrypted);
        $signature = hash_hmac('sha256', $payload, self::getLocalKey());

        $storage = [
            'payload' => $payload,
            'signature' => $signature,
            'timestamp' => time()
        ];

        return file_put_contents(self::$license_file, json_encode($storage));
    }


    /**
     * Global License Check
     * Verifies domain lock and server cache
     */
    public static function checkLicense($forceSync = false) {
        $is_force_sync = $forceSync || isset($_GET['sync_license']) || isset($_GET['sync']);
        
        if (!$is_force_sync && session_status() !== PHP_SESSION_NONE && isset($_SESSION['license_v_session_expires']) && $_SESSION['license_v_session_expires'] > time()) {
            return true;
        }

        if (!file_exists(self::$license_file)) return false;

        $storage = json_decode(file_get_contents(self::$license_file), true);
        if (!$storage) return false;

        // Verify local signature
        $expected_sig = hash_hmac('sha256', $storage['payload'], self::getLocalKey());
        if (!hash_equals($expected_sig, $storage['signature'])) return false;

        // Decrypt
        $combined = base64_decode($storage['payload']);
        $ivlen = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($combined, 0, $ivlen);
        $encrypted = substr($combined, $ivlen);
        $plaintext = openssl_decrypt($encrypted, 'aes-256-cbc', self::getLocalKey(), 0, $iv);
        if ($plaintext === false) return false;
        
        $data = json_decode($plaintext, true);
        if (!$data) return false;

        // Legacy Support: Map old Envato keys to new Gumroad keys if present
        $license_key = $data['license_key'] ?? $data['purchase_code'] ?? '';
        $email = $data['email'] ?? $data['envato_username'] ?? '';

        if (empty($license_key) || empty($email)) return false;

        // Domain check
        if (isset($data['domain']) && $data['domain'] !== self::getHost()) {
            return self::remoteVerify($license_key, $email);
        }

        // Periodic Server Verification & Status Recovery
        // We MUST verify if:
        // 1. Manual sync requested
        // 2. Last check was too old
        // 3. LOCAL STATUS IS BLOCKED (Crucial for recovery)
        
        $last_verify = $storage['timestamp'] ?? 0;
        $is_locally_blocked = isset($data['status']) && $data['status'] === 'blocked';

        if ($is_force_sync || (time() - $last_verify > 86400) || $is_locally_blocked) {
            $isValid = self::remoteVerify($license_key, $email);
            if ($isValid === true && session_status() !== PHP_SESSION_NONE) {
                $_SESSION['license_v_session'] = true;
                $_SESSION['license_v_session_expires'] = time() + 300;
            }
            return $isValid;
        }

        if (session_status() !== PHP_SESSION_NONE) {
            $_SESSION['license_v_session_expires'] = time() + 300;
        }

        return true;
    }

    /**
     * Public Activation Entry Point (Used by forms)
     */
    public static function activate($license_key, $email, $activation_token = '') {
        $isValid = self::remoteVerify($license_key, $email, 'activate', $activation_token);
        if (!$isValid) {
            throw new Exception($_SESSION['sync_error'] ?? 'License activation failed. Please check your details or contact support.');
        }
        return $isValid;
    }

    /**
     * Remote verification with the license server
     */
    public static function remoteVerify($license_key, $email, $request_type = 'check', $activation_token = '') {
        $license_key = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)$license_key));
        $email = strtolower(trim((string)$email));
        $apiUrl = self::getApiUrl();
        $ch = curl_init($apiUrl);
        
        $timestamp = time();
        $domain = self::getHost();
        $secretKey = self::getSecretKey();
        $appInstanceId = hash('sha256', self::getLocalKey() . '_' . $domain);
        // The controller normalizes the posted host before verifying the signature.
        // Keep the original host (including port) in the installation ID and cache.
        $signedPayload = implode('|', [$license_key, self::verificationDomain($domain), $timestamp, $appInstanceId]);
        $token = $secretKey !== '' ? hash_hmac('sha256', $signedPayload, $secretKey) : '';

        // Licensing metadata must never inspect another institution's record.
        $institution_name = trim((string)($_SESSION['institution_cache']['institution_name'] ?? ''));
        if ($institution_name === '') {
            $institution_name = 'Unknown Institution';
        }

        $postData = [
            'license_key' => $license_key,
            'email' => $email,
            'domain' => $domain,
            'timestamp' => $timestamp,
            'app_instance_id' => $appInstanceId,
            'request_type' => $request_type,
            'institution_name' => $institution_name
        ];
        $actToken = !empty($activation_token) ? trim((string)$activation_token) : trim((string)($_POST['activation_token'] ?? ''));
        if ($actToken !== '') {
            $postData['activation_token'] = $actToken;
        }
        if ($token !== '') {
            $postData['token'] = $token;
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        $result = $response !== false ? json_decode((string)$response, true) : null;
        if (is_array($result) && isset($result['status'])) {
            if ($result['status'] === 'valid') {
                $license_data = [
                    'license_key' => $license_key,
                    'email' => $email,
                    'license_type' => $result['license_type'] ?? 'single',
                    'expires' => $result['expires'] ?? 'lifetime',
                    'domain' => $domain,
                    'status' => 'active'
                ];
                self::saveLicense($license_data);
                unset($_SESSION['sync_error']);
                return true;
            } elseif ($result['status'] === 'blocked') {
                // Persistent Blocking: Update local file
                $license_data = self::getLicenseData() ?: ['license_key' => $license_key, 'email' => $email];
                $license_data['status'] = 'blocked';
                self::saveLicense($license_data);
                
                unset($_SESSION['license_v_session']);
                $_SESSION['sync_error'] = "Suspended: " . ($result['message'] ?? "This license has been blocked.");
                return false;
            } elseif (in_array($result['status'], ['migration_required', 'assigned_elsewhere'], true)) {
                unset($_SESSION['license_v_session']);
                $message = $result['message'] ?? 'This license is registered to another installation. A support-approved reset is required before transfer.';
                $_SESSION['sync_error'] = $message;
                throw new Exception($message);
            } else {
                $_SESSION['sync_error'] = $result['message'] ?? "Invalid license details.";
                unset($_SESSION['license_v_session']);
                return false;
            }
        }

        if ($curl_error || $http_code !== 200) {
            $is_sync_request = isset($_GET['sync_license']) || isset($_GET['sync']) || $request_type === 'activate';
            if ($is_sync_request) {
                $error_msg = "Server Error ($http_code). ";
                if (strpos($curl_error, 'Could not resolve host') !== false) {
                    $error_msg .= "License server unreachable. Please check your internet connection and try again.";
                } else {
                    $error_msg .= ($curl_error ?: "License server unreachable.");
                }
                $_SESSION['sync_error'] = $error_msg;
                return false;
            }
            return self::$FAIL_SOFT;
        }
        
        $is_sync_request = isset($_GET['sync_license']) || isset($_GET['sync']) || $request_type === 'activate';
        if ($is_sync_request) {
             $_SESSION['sync_error'] = "Invalid server response.";
             return false;
        }
        return self::$FAIL_SOFT;
    }

    /**
     * Get decrypted license data
     */
    public static function getLicenseData() {
        if (!file_exists(self::$license_file)) return null;
        $storage = json_decode(file_get_contents(self::$license_file), true);
        if (!$storage || !isset($storage['payload'], $storage['signature'])) return null;

        $expectedSignature = hash_hmac('sha256', (string)$storage['payload'], self::getLocalKey());
        if (!hash_equals($expectedSignature, (string)$storage['signature'])) return null;

        $combined = base64_decode((string)$storage['payload'], true);
        if ($combined === false) return null;
        $ivlen = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($combined) <= $ivlen) return null;
        $iv = substr($combined, 0, $ivlen);
        $encrypted = substr($combined, $ivlen);
        $plaintext = openssl_decrypt($encrypted, 'aes-256-cbc', self::getLocalKey(), 0, $iv);
        if ($plaintext === false) return null;
        
        $data = json_decode($plaintext, true);
        if ($data) {
            $data['timestamp'] = $storage['timestamp'] ?? 0;
        }
        return $data;
    }

    /**
     * Enforce License Check
     * Redirects to license_failed.php if invalid, supports AJAX
     */
    public static function enforce() {
        try {
            $isValid = self::checkLicense();
        } catch (Exception $e) {
            $isValid = false;
            // Capture the detailed exception message (e.g., domain lock details)
            $_SESSION['sync_error'] = $e->getMessage();
        }

        if (!$isValid) {
            $is_ajax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] == 'XMLHttpRequest');
            
            // Use the app base helper (defined in session_config.php, always included first)
            $app_base = function_exists('getAppBaseUrl') ? rtrim(getAppBaseUrl(), '/') : '';
            $redirect_url = $app_base . '/student_management/license_failed.php';

            // Map common errors for the UI
            $error_type = 'invalid_license';
            if (isset($_SESSION['sync_error']) && (
                strpos($_SESSION['sync_error'], 'Domain') !== false ||
                strpos($_SESSION['sync_error'], 'domain') !== false
            )) {
                $error_type = 'domain_mismatch';
            }

            if ($is_ajax) {
                http_response_code(402); // Payment Required
                die(json_encode([
                    'status'   => 'license_error',
                    'message'  => $_SESSION['sync_error'] ?? 'License verification failed.',
                    'redirect' => $redirect_url . '?error=' . $error_type
                ]));
            }

            header('Location: ' . $redirect_url . '?error=' . $error_type);
            exit;
        }
    }

    private static function verificationDomain(string $host): string {
        $parts = parse_url(trim($host));
        $domain = $parts['host'] ?? $parts['path'] ?? trim($host);
        return substr(strtolower(trim(preg_replace('/^www\./i', '', $domain), '/ ')), 0, 255);
    }

    public static function getHost() {
        return $_SERVER['HTTP_HOST'] ?? 'localhost';
    }

    public static function getLicenseActivities(mysqli $conn, int $institutionId, int $limit = 4): array {
        $activities = [];
        $limit = max(1, min(20, $limit));
        $stmt = $conn->prepare("SELECT action, details, created_at FROM admin_logs WHERE institution_id = ? AND (action LIKE '%license%' OR action LIKE '%activation%' OR action LIKE '%entitlement%' OR action LIKE '%domain_lock%') ORDER BY id DESC LIMIT ?");
        if (!$stmt) return $activities;
        $stmt->bind_param("ii", $institutionId, $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $activities[] = $row;
        }
        $stmt->close();
        return $activities;
    }
}
