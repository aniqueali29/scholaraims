<?php
/**
 * api/oauth_gateway.php
 * Centralized ScholarAIMS OAuth Gateway
 * Allows 1-Click Google Drive Authentication across all client instances & custom domains
 */

require_once(__DIR__ . '/../includes/EnvLoader.php');
require_once(__DIR__ . '/../includes/SecurityHelper.php');
require_once(__DIR__ . '/../includes/GoogleDriveAdapter.php');

EnvLoader::load(__DIR__ . '/../.env');

$action = $_GET['action'] ?? 'authorize';

// -------------------------------------------------------------
// STEP 1: INITIALIZE OAUTH FLOW (Client Portal -> Gateway -> Google)
// -------------------------------------------------------------
if ($action === 'authorize') {
    $returnUrl = $_GET['return_url'] ?? '';
    if (empty($returnUrl)) {
        die("Error: Missing return_url parameter.");
    }

    // Validate return_url scheme and host to prevent Open Redirect vulnerabilities
    $lowerUrl = strtolower($returnUrl);
    if (!str_starts_with($lowerUrl, 'http://') && !str_starts_with($lowerUrl, 'https://')) {
        die("Security Alert: Invalid return_url scheme. Only http:// and https:// URLs are allowed.");
    }

    $parsed = parse_url($returnUrl);
    $targetHost = strtolower($parsed['host'] ?? '');
    $currentHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);

    $appUrl = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: '';
    $allowedHost = !empty($appUrl) ? strtolower(parse_url($appUrl, PHP_URL_HOST) ?? '') : '';
    $appEnv = strtolower($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production');
    $isDevHost = in_array($targetHost, ['localhost', '127.0.0.1'], true);

    if (empty($targetHost)) {
        die("Security Alert: Invalid return_url format.");
    }

    if (!empty($allowedHost)) {
        $isAllowed = ($targetHost === $allowedHost || ($appEnv !== 'production' && $isDevHost));
    } else {
        $isAllowed = ($targetHost === $currentHost || ($appEnv !== 'production' && $isDevHost));
    }

    if (!$isAllowed) {
        die("Security Alert: Unauthorized return_url host domain [{$targetHost}]. Direct redirection rejected.");
    }

    // Secure state with HMAC-SHA256 signature and timestamp using unified SecurityHelper KDF
    $secretKey = SecurityHelper::getEncryptionKey();
    $payload = json_encode(['return_url' => $returnUrl, 'timestamp' => time()]);
    $signature = hash_hmac('sha256', $payload, $secretKey);
    $state = base64_encode(json_encode(['payload' => $payload, 'sig' => $signature]));

    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $gatewayCallback = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/oauth_gateway.php?action=callback';

    $creds = GoogleDriveAdapter::getCredentials();
    if (empty($creds['client_id']) || $creds['client_id'] === 'YOUR_MASTER_GOOGLE_CLIENT_ID') {
        $creds['client_id'] = $_ENV['SCHOLARAIMS_MASTER_GOOGLE_CLIENT_ID'] ?? '';
    }

    if (empty($creds['client_id']) || $creds['client_id'] === 'YOUR_MASTER_GOOGLE_CLIENT_ID') {
        die("Configuration Error: Google OAuth Master Client ID is not configured on this server.");
    }

    $params = [
        'response_type' => 'code',
        'client_id' => $creds['client_id'],
        'redirect_uri' => $gatewayCallback,
        'scope' => 'https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/userinfo.email',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'state' => $state
    ];

    $googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    header("Location: " . $googleAuthUrl);
    exit;
}

// -------------------------------------------------------------
// STEP 2: HANDLE GOOGLE CALLBACK (Google -> Gateway -> Client Portal)
// -------------------------------------------------------------
if ($action === 'callback') {
    $code = $_GET['code'] ?? '';
    $stateRaw = $_GET['state'] ?? '';

    if (empty($code) || empty($stateRaw)) {
        die("Error: Invalid OAuth callback parameters.");
    }

    $secretKey = SecurityHelper::getEncryptionKey();
    $stateDecoded = json_decode(base64_decode($stateRaw), true);

    if (empty($stateDecoded['payload']) || empty($stateDecoded['sig'])) {
        die("Error: Invalid state signature structure.");
    }

    $expectedSig = hash_hmac('sha256', $stateDecoded['payload'], $secretKey);
    if (!hash_equals($expectedSig, $stateDecoded['sig'])) {
        die("Security Alert: OAuth state signature mismatch.");
    }

    $payload = json_decode($stateDecoded['payload'], true);
    $returnUrl = $payload['return_url'] ?? '';

    // Enforce 15 minute state expiration
    if (empty($payload['timestamp']) || (time() - (int)$payload['timestamp']) > 900) {
        die("Security Alert: OAuth state signature expired. Please re-initiate login.");
    }

    if (empty($returnUrl)) {
        die("Error: Target return_url not found.");
    }

    // Forward auth code back to client return URL
    $delimiter = (strpos($returnUrl, '?') !== false) ? '&' : '?';
    $finalRedirect = $returnUrl . $delimiter . 'code=' . urlencode($code);

    header("Location: " . $finalRedirect);
    exit;
}
?>
