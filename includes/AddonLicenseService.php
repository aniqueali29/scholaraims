<?php

require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/ModuleService.php';

final class AddonLicenseService {
    private const CACHE_FILE = __DIR__ . '/../config/addon_entitlements.key';
    private const CACHE_DIR = __DIR__ . '/../config/addon_entitlements';
    private const RECHECK_AFTER = 86400;
    private const OUTAGE_GRACE = 259200;

    public static function activateSmsPro(mysqli $conn, int $institutionId, string $licenseKey, string $activationSecret, string $portalLicenseEmail, string $userEmail): array {
        $licenseKey = trim($licenseKey);
        $activationSecret = trim($activationSecret);
        $portalLicenseEmail = strtolower(trim($portalLicenseEmail));
        if ($institutionId < 1 || $licenseKey === '' || strlen($licenseKey) > 96 || $activationSecret === '' || strlen($activationSecret) > 128 || !filter_var($portalLicenseEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Enter a valid Pro SMS license key and activation secret.', 'code' => 400];
        }

        $verification = self::verifyRemote('sms_pro', $licenseKey, $institutionId, $portalLicenseEmail, $activationSecret);
        if (($verification['status'] ?? '') !== 'valid') {
            return ['success' => false, 'message' => $verification['message'] ?? 'The add-on license could not be verified.', 'code' => $verification['code'] ?? 403];
        }

        $stmt = $conn->prepare('SELECT enabled_modules FROM institutions WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $institution = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$institution) return ['success' => false, 'message' => 'Institution not found.', 'code' => 404];

        $enabled = ModuleService::getEnabledModules($institution);
        $enabled[] = 'sms_pro';
        $enabled = implode(',', array_unique($enabled));

        $stmt = $conn->prepare('UPDATE institutions SET has_pro_sms_addon = 1, enabled_modules = ? WHERE id = ?');
        $stmt->bind_param('si', $enabled, $institutionId);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['success' => false, 'message' => 'Could not activate the add-on.', 'code' => 500];
        }
        $stmt->close();

        self::saveCache('sms_pro', $licenseKey, $institutionId, $portalLicenseEmail, (string)($verification['expires_at'] ?? 'lifetime'));
        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
        logAdminAction($conn, $institutionId, $userEmail, 'ADDON_LICENSE_ACTIVATE', 'Activated Pro SMS Gateway Addon through the licensing server.');
        return ['success' => true, 'message' => 'Pro SMS Gateway Addon activated.', 'code' => 200];
    }

    private static function verifyRemote(string $addonSlug, string $licenseKey, int $institutionId, string $portalLicenseEmail, string $activationSecret = ''): array {
        $url = self::getApiUrl();
        if (!function_exists('curl_init')) return ['status' => 'error', 'message' => 'cURL is required for add-on activation.', 'code' => 500];

        $post = [
            'addon_slug' => $addonSlug,
            'license_key' => $licenseKey,
            'customer_email' => $portalLicenseEmail,
            'institution_id' => $institutionId,
            'domain' => self::host(),
            'app_instance_id' => self::appInstanceId(),
        ];
        if ($activationSecret !== '') $post['activation_token'] = $activationSecret;
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $body = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        $result = json_decode($body, true);
        if (is_array($result)) return $result + ['code' => $code ?: 200];
        if ($body === false || $code !== 200) return ['status' => 'error', 'message' => $error ?: 'Add-on licensing server is unavailable.', 'code' => $code ?: 503];
        return ['status' => 'error', 'message' => 'Invalid licensing server response.', 'code' => 502];
    }

    public static function hasValidSmsProEntitlement(mysqli $conn, int $institutionId): bool {
        if ($institutionId < 1) return false;

        $stmt = $conn->prepare('SELECT has_pro_sms_addon FROM institutions WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $enabled = !empty($stmt->get_result()->fetch_assoc()['has_pro_sms_addon']);
        $stmt->close();
        if (!$enabled) return false;

        $cached = self::loadCache($institutionId);
        if (!$cached || ($cached['addon_slug'] ?? '') !== 'sms_pro' || (int)($cached['institution_id'] ?? 0) !== $institutionId) {
            self::disableSmsPro($conn, $institutionId);
            return false;
        }

        $expiresAt = (string)($cached['expires_at'] ?? '');
        if ($expiresAt !== '' && $expiresAt !== 'lifetime' && strtotime($expiresAt) !== false && strtotime($expiresAt) < time()) {
            self::disableSmsPro($conn, $institutionId);
            return false;
        }

        $verifiedAt = (int)($cached['verified_at'] ?? 0);
        if ($verifiedAt >= time() - self::RECHECK_AFTER) return true;

        $customerEmail = (string)($cached['customer_email'] ?? '');
        if ($customerEmail === '') {
            require_once __DIR__ . '/license_helper.php';
            $customerEmail = (string)(LicenseHelper::getLicenseData()['email'] ?? '');
        }
        $verification = self::verifyRemote(
            'sms_pro',
            (string)($cached['license_key'] ?? ''),
            $institutionId,
            $customerEmail
        );
        if (($verification['status'] ?? '') === 'valid') {
            self::saveCache('sms_pro', (string)$cached['license_key'], $institutionId, $customerEmail, (string)($verification['expires_at'] ?? 'lifetime'));
            return true;
        }

        if (($verification['status'] ?? '') === 'error' && $verifiedAt >= time() - self::OUTAGE_GRACE) return true;
        self::disableSmsPro($conn, $institutionId);
        return false;
    }

    private static function getApiUrl(): string {
        EnvLoader::load(__DIR__ . '/../.env');
        $configured = trim((string)(getenv('ADDON_LICENSE_VERIFY_URL') ?: ($_ENV['ADDON_LICENSE_VERIFY_URL'] ?? '')));
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) return $configured;
        require_once __DIR__ . '/license_helper.php';
        return preg_replace('/verify-license\\.php$/', 'verify-addon-license.php', LicenseHelper::getApiUrl()) ?: 'https://scholaraims.pro/api/verify-addon-license.php';
    }

    private static function host(): string {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        if ($host === '') {
            EnvLoader::load(__DIR__ . '/../.env');
            $appUrl = trim((string)(getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '')));
            $host = (string)(parse_url($appUrl, PHP_URL_HOST) ?: '');
        }
        if ($host === '') {
            require_once __DIR__ . '/license_helper.php';
            $host = trim((string)(LicenseHelper::getLicenseData()['domain'] ?? ''));
        }
        return strtolower(trim(explode(':', $host ?: 'localhost')[0]));
    }
    private static function appInstanceId(): string {
        EnvLoader::load(__DIR__ . '/../.env');
        require_once __DIR__ . '/license_helper.php';
        $license = LicenseHelper::getLicenseData();
        $licenseKey = (string)($license['license_key'] ?? $license['purchase_code'] ?? '');
        if ($licenseKey === '') throw new RuntimeException('The portal license is not available.');
        $seed = hash('sha256', $licenseKey . '_' . self::host());
        return 'SAI-' . strtoupper(substr($seed, 0, 4)) . '-' . strtoupper(substr($seed, 4, 4));
    }
    private static function saveCache(string $addonSlug, string $licenseKey, int $institutionId, string $customerEmail, string $expiresAt): void {
        $payload = json_encode(['addon_slug' => $addonSlug, 'license_key' => $licenseKey, 'institution_id' => $institutionId, 'customer_email' => strtolower(trim($customerEmail)), 'expires_at' => $expiresAt, 'verified_at' => time()]);
        $key = hash('sha256', self::appInstanceId() . '|' . $institutionId);
        $iv = random_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $ciphertext = openssl_encrypt($payload, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) return;
        if (!is_dir(self::CACHE_DIR) && !@mkdir(self::CACHE_DIR, 0700, true) && !is_dir(self::CACHE_DIR)) return;
        $path = self::cacheFile($institutionId);
        if (file_put_contents($path, json_encode(['payload' => base64_encode($iv . $ciphertext), 'signature' => hash_hmac('sha256', $iv . $ciphertext, $key)]), LOCK_EX) !== false) {
            @chmod($path, 0600);
        }
    }

    private static function loadCache(int $institutionId): ?array {
        $path = self::cacheFile($institutionId);
        if (!is_file($path)) {
            $legacy = self::loadLegacyCache($institutionId);
            if ($legacy) return $legacy;
            return null;
        }
        $record = json_decode((string)file_get_contents($path), true);
        if (!is_array($record) || empty($record['payload']) || empty($record['signature'])) return null;
        $raw = base64_decode((string)$record['payload'], true);
        if ($raw === false) return null;
        $key = hash('sha256', self::appInstanceId() . '|' . $institutionId);
        if (!hash_equals(hash_hmac('sha256', $raw, $key), (string)$record['signature'])) return null;
        $ivLength = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($raw) <= $ivLength) return null;
        $plain = openssl_decrypt(substr($raw, $ivLength), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, $ivLength));
        $payload = $plain === false ? null : json_decode($plain, true);
        return is_array($payload) ? $payload : null;
    }

    private static function cacheFile(int $institutionId): string {
        return self::CACHE_DIR . '/institution_' . $institutionId . '.key';
    }

    private static function loadLegacyCache(int $institutionId): ?array {
        if (!is_file(self::CACHE_FILE)) return null;
        $record = json_decode((string)file_get_contents(self::CACHE_FILE), true);
        if (!is_array($record) || empty($record['payload']) || empty($record['signature'])) return null;
        $raw = base64_decode((string)$record['payload'], true);
        if ($raw === false) return null;
        $key = hash('sha256', self::appInstanceId());
        if (!hash_equals(hash_hmac('sha256', $raw, $key), (string)$record['signature'])) return null;
        $ivLength = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($raw) <= $ivLength) return null;
        $plain = openssl_decrypt(substr($raw, $ivLength), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, $ivLength));
        $payload = $plain === false ? null : json_decode($plain, true);
        return is_array($payload) && (int)($payload['institution_id'] ?? 0) === $institutionId ? $payload : null;
    }

    private static function disableSmsPro(mysqli $conn, int $institutionId): void {
        $stmt = $conn->prepare('UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
    }
}
