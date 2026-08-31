<?php

require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/ModuleService.php';

final class AddonLicenseService {
    private const CACHE_FILE = __DIR__ . '/../config/addon_entitlements.key';

    public static function activateSmsPro(mysqli $conn, int $institutionId, string $licenseKey, string $portalLicenseEmail, string $userEmail): array {
        $licenseKey = trim($licenseKey);
        $portalLicenseEmail = strtolower(trim($portalLicenseEmail));
        if ($institutionId < 1 || $licenseKey === '' || strlen($licenseKey) > 96 || !filter_var($portalLicenseEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Enter a valid Pro SMS license key.', 'code' => 400];
        }

        $verification = self::verifyRemote('sms_pro', $licenseKey, $institutionId, $portalLicenseEmail);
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

        self::saveCache('sms_pro', $licenseKey, $institutionId, (string)($verification['expires_at'] ?? 'lifetime'));
        unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
        logAdminAction($conn, $institutionId, $userEmail, 'ADDON_LICENSE_ACTIVATE', 'Activated Pro SMS Gateway Addon through the licensing server.');
        return ['success' => true, 'message' => 'Pro SMS Gateway Addon activated.', 'code' => 200];
    }

    private static function verifyRemote(string $addonSlug, string $licenseKey, int $institutionId, string $portalLicenseEmail): array {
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
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $body = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false || $code !== 200) return ['status' => 'error', 'message' => $error ?: 'Add-on licensing server is unavailable.', 'code' => $code ?: 503];
        $result = json_decode($body, true);
        return is_array($result) ? $result + ['code' => $code] : ['status' => 'error', 'message' => 'Invalid licensing server response.', 'code' => 502];
    }

    private static function getApiUrl(): string {
        EnvLoader::load(__DIR__ . '/../.env');
        $configured = trim((string)(getenv('ADDON_LICENSE_VERIFY_URL') ?: ($_ENV['ADDON_LICENSE_VERIFY_URL'] ?? '')));
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) return $configured;
        require_once __DIR__ . '/license_helper.php';
        return preg_replace('/verify-license\\.php$/', 'verify-addon-license.php', LicenseHelper::getApiUrl()) ?: 'https://scholaraims.pro/api/verify-addon-license.php';
    }

    private static function host(): string { return strtolower(trim(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0])); }
    private static function appInstanceId(): string {
        EnvLoader::load(__DIR__ . '/../.env');
        require_once __DIR__ . '/license_helper.php';
        $license = LicenseHelper::getLicenseData();
        $licenseKey = (string)($license['license_key'] ?? $license['purchase_code'] ?? '');
        if ($licenseKey === '') throw new RuntimeException('The portal license is not available.');
        $seed = hash('sha256', $licenseKey . '_' . self::host());
        return 'SAI-' . strtoupper(substr($seed, 0, 4)) . '-' . strtoupper(substr($seed, 4, 4));
    }
    private static function saveCache(string $addonSlug, string $licenseKey, int $institutionId, string $expiresAt): void {
        $payload = json_encode(['addon_slug' => $addonSlug, 'license_key' => $licenseKey, 'institution_id' => $institutionId, 'expires_at' => $expiresAt, 'verified_at' => time()]);
        $key = hash('sha256', self::appInstanceId());
        $iv = random_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $ciphertext = openssl_encrypt($payload, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) return;
        file_put_contents(self::CACHE_FILE, json_encode(['payload' => base64_encode($iv . $ciphertext), 'signature' => hash_hmac('sha256', $iv . $ciphertext, $key)]), LOCK_EX);
    }
}
