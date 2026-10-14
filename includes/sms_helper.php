<?php

require_once __DIR__ . '/MessagingQueueService.php';

function classifyMessagingProviderFailure(string $provider, int $httpCode, bool $transportError): array {
    $prefix = strtoupper($provider === 'twilio' ? 'TWILIO' : 'SMSGATE');
    if ($transportError) {
        return [
            'status' => 'uncertain',
            'error' => 'The provider outcome is uncertain because the transport did not complete cleanly.',
            'error_code' => 'DELIVERY_OUTCOME_UNCERTAIN',
            'retryable' => false,
        ];
    }
    if ($httpCode === 401 || $httpCode === 403) {
        return ['status' => 'failed', 'error' => 'Provider authentication was rejected.', 'error_code' => $prefix . '_AUTH_REJECTED', 'retryable' => false];
    }
    if ($httpCode === 408 || $httpCode === 429 || $httpCode >= 500) {
        return ['status' => 'failed', 'error' => 'The provider temporarily rejected the request.', 'error_code' => $prefix . '_HTTP_' . $httpCode, 'retryable' => true];
    }
    return ['status' => 'failed', 'error' => 'The provider rejected the request.', 'error_code' => $prefix . '_HTTP_' . $httpCode, 'retryable' => false];
}

/**
 * Resolve only the supported SMS Gate Cloud host or a literal RFC1918 device IP.
 * Redirects remain disabled by cURL, preventing an allowed target from escaping.
 */
function resolveSmsGateEndpoint(string $endpoint): array {
    $endpoint = trim($endpoint);
    if ($endpoint === '') {
        return ['success' => false, 'error' => 'SMS Gate server address is required.'];
    }

    if (preg_match('#^(?:https://)?api\.sms-gate\.app(?::443)?/?$#i', $endpoint)) {
        return [
            'success' => true,
            'mode' => 'cloud',
            'send_url' => 'https://api.sms-gate.app/3rdparty/v1/messages',
            'status_base_url' => 'https://api.sms-gate.app/3rdparty/v1/messages/',
            'token_url' => 'https://api.sms-gate.app/3rdparty/v1/auth/token',
        ];
    }

    if (!preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})(?::(\d{1,5}))?$/', $endpoint, $matches)) {
        return ['success' => false, 'error' => 'Local SMS Gate must use a private IPv4 address and port.'];
    }
    $host = $matches[1];
    $port = isset($matches[2]) ? (int)$matches[2] : 8080;
    if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $port < 1 || $port > 65535) {
        return ['success' => false, 'error' => 'Local SMS Gate address or port is invalid.'];
    }
    $octets = array_map('intval', explode('.', $host));
    $private = $octets[0] === 10
        || ($octets[0] === 172 && $octets[1] >= 16 && $octets[1] <= 31)
        || ($octets[0] === 192 && $octets[1] === 168);
    if (!$private) {
        return ['success' => false, 'error' => 'Local SMS Gate must use an RFC1918 private address.'];
    }

    $base = 'http://' . $host . ':' . $port;
    return [
        'success' => true,
        'mode' => 'local',
        'send_url' => $base . '/message',
        'status_base_url' => $base . '/messages/',
    ];
}

function smsGateCloudAccessToken(array $resolvedEndpoint, string $username, string $password, array $scopes): array {
    static $cache = [];
    if (($resolvedEndpoint['mode'] ?? '') !== 'cloud' || empty($resolvedEndpoint['token_url'])
        || trim($username) === '' || trim($password) === '') {
        return ['success' => false, 'error_code' => 'SMSGATE_JWT_CONFIG_INVALID', 'retryable' => false];
    }
    sort($scopes);
    $cacheKey = hash('sha256', $resolvedEndpoint['token_url'] . '|' . $username . '|' . $password . '|' . implode(',', $scopes));
    if (!empty($cache[$cacheKey]['token']) && (int)$cache[$cacheKey]['expires_at'] > time() + 30) {
        return ['success' => true, 'access_token' => $cache[$cacheKey]['token']];
    }

    $payload = json_encode(['ttl' => 900, 'scopes' => array_values($scopes)]);
    if ($payload === false) {
        return ['success' => false, 'error_code' => 'REQUEST_ENCODING_FAILED', 'retryable' => false];
    }
    $ch = curl_init((string)$resolvedEndpoint['token_url']);
    if ($ch === false) {
        return ['success' => false, 'error_code' => 'TRANSPORT_INIT_FAILED', 'retryable' => true];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => trim($username) . ':' . trim($password),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch);
    $transportError = curl_errno($ch) !== 0;
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($transportError || !in_array($httpCode, [200, 201], true)) {
        return [
            'success' => false,
            'error_code' => $transportError ? 'TRANSPORT_ERROR' : 'SMSGATE_JWT_HTTP_' . $httpCode,
            'retryable' => $transportError || $httpCode === 408 || $httpCode === 429 || $httpCode >= 500,
        ];
    }
    $decoded = json_decode((string)$body, true);
    $token = is_array($decoded) ? trim((string)($decoded['access_token'] ?? '')) : '';
    if ($token === '' || strlen($token) > 8192 || substr_count($token, '.') !== 2) {
        return ['success' => false, 'error_code' => 'SMSGATE_JWT_RESPONSE_INVALID', 'retryable' => false];
    }
    $providerExpiry = is_array($decoded) ? strtotime((string)($decoded['expires_at'] ?? '')) : false;
    $cache[$cacheKey] = [
        'token' => $token,
        'expires_at' => $providerExpiry !== false ? min($providerExpiry, time() + 840) : time() + 840,
    ];
    return ['success' => true, 'access_token' => $token];
}

function sendTwilioSMS($sid, $token, $fromPhone, $toPhone, $messageText, $isWhatsApp = false, string $contentSid = '') {
    if (empty($sid) || empty($token) || empty($fromPhone) || empty($toPhone) || empty($messageText)) {
        return ['status' => 'failed', 'error' => 'Twilio configuration or message is incomplete', 'error_code' => 'TWILIO_CONFIG_INVALID', 'retryable' => false];
    }

    // Twilio expects E.164 format and 'whatsapp:' prefix for WhatsApp messages
    if ($isWhatsApp) {
        if (strpos($fromPhone, 'whatsapp:') !== 0) $fromPhone = 'whatsapp:' . $fromPhone;
        if (strpos($toPhone, 'whatsapp:') !== 0) $toPhone = 'whatsapp:' . $toPhone;
    } else {
        if (strpos($toPhone, '+') !== 0) {
            $toPhone = '+' . ltrim($toPhone, '0');
        }
    }

    $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
    $data = ['From' => $fromPhone, 'To' => $toPhone];
    if ($isWhatsApp) {
        if (!preg_match('/^HX[0-9a-f]{32}$/i', $contentSid)) {
            return ['status' => 'failed', 'error' => 'An approved WhatsApp content template is required', 'error_code' => 'WHATSAPP_TEMPLATE_REQUIRED', 'retryable' => false];
        }
        $variables = json_encode(['1' => $messageText], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($variables === false) {
            return ['status' => 'failed', 'error' => 'Unable to encode WhatsApp template variables', 'error_code' => 'REQUEST_ENCODING_FAILED', 'retryable' => false];
        }
        $data['ContentSid'] = $contentSid;
        $data['ContentVariables'] = $variables;
    } else {
        $data['Body'] = $messageText;
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['status' => 'failed', 'error' => 'Unable to initialize the Twilio transport', 'error_code' => 'TRANSPORT_INIT_FAILED', 'retryable' => true];
    }
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$sid:$token");
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respData = json_decode((string)$response, true);
    if ($error || $httpCode >= 400) {
        return classifyMessagingProviderFailure('twilio', (int)$httpCode, $error !== '') + ['http_code' => $httpCode];
    }

    $providerId = (string)($respData['sid'] ?? '');
    if (!is_array($respData) || !preg_match('/^(SM|MM)[0-9a-f]{32}$/i', $providerId)) {
        return ['status' => 'uncertain', 'error' => 'Twilio accepted the HTTP request but returned no valid message ID.', 'error_code' => 'TWILIO_RESPONSE_INVALID', 'retryable' => false, 'http_code' => $httpCode];
    }

    return [
        'status' => 'provider_accepted',
        'provider_message_id' => $providerId,
        'retryable' => false,
        'error' => null, 
        'http_code' => $httpCode
    ];
}



/**
 * Centrally enclaves an SMS/WhatsApp message into the background queue.
 * @return bool True if queued successfully
 */
function enqueueSMS($conn, $inst_id, $student_id, $phone, $message, $mode = 'sms', $source = 'general') {
    $sid = (!empty($student_id) && is_numeric($student_id)) ? (int)$student_id : null;
    $result = MessagingQueueService::enqueue($conn, (int)$inst_id, $sid, (string)$phone, (string)$message, (string)$mode, (string)$source);
    return !empty($result['success']);
}

/**
 * sendSmsGateApp - Support for SMS Gate App (Cloud and Local Server)
 * @param string $url API URL (Cloud or Local IP:Port)
 * @param string $username Username
 * @param string $password Password
 * @param string $phone Recipient Phone
 * @param string $message Message Text
 * @param string $deviceId Optional Device ID
 */
function sendSmsGateApp($url, $username, $password, $phone, $message, $deviceId = null, bool $allowInsecureLan = false, ?string $messageId = null) {
    if (empty($url) || empty($username) || empty($password) || empty($phone) || empty($message)) {
        return ['status' => 'failed', 'error' => 'SMS Gate configuration or message is incomplete', 'error_code' => 'SMSGATE_CONFIG_INVALID', 'retryable' => false];
    }

    $resolvedEndpoint = resolveSmsGateEndpoint((string)$url);
    if (empty($resolvedEndpoint['success'])) {
        return ['status' => 'failed', 'error' => $resolvedEndpoint['error'], 'error_code' => 'SMSGATE_ENDPOINT_REJECTED', 'retryable' => false];
    }
    if (($resolvedEndpoint['mode'] ?? '') === 'local' && !$allowInsecureLan) {
        return ['status' => 'failed', 'error' => 'Local SMS Gate HTTP requires an explicit trusted-LAN opt-in', 'error_code' => 'SMSGATE_INSECURE_LAN_NOT_ALLOWED', 'retryable' => false];
    }
    $apiUrl = $resolvedEndpoint['send_url'];
    $cloudToken = null;
    if (($resolvedEndpoint['mode'] ?? '') === 'cloud') {
        $auth = smsGateCloudAccessToken($resolvedEndpoint, (string)$username, (string)$password, ['messages:send']);
        if (empty($auth['success'])) {
            return [
                'status' => 'failed',
                'error' => 'SMS Gate token authentication failed.',
                'error_code' => $auth['error_code'] ?? 'SMSGATE_JWT_FAILED',
                'retryable' => !empty($auth['retryable']),
            ];
        }
        $cloudToken = (string)$auth['access_token'];
    }

    $phone = trim((string)$phone);
    if (!preg_match('/^\+[1-9][0-9]{6,14}$/', $phone)) {
        return ['status' => 'failed', 'error' => 'Recipient must be a normalized E.164 number', 'error_code' => 'INVALID_PHONE', 'retryable' => false];
    }

    $payload = [
        "textMessage" => [
            "text" => trim((string)$message)
        ],
        "phoneNumbers" => [$phone],
        "withDeliveryReport" => true,
        "ttl" => 86400
    ];

    $messageId = trim((string)$messageId);
    if ($messageId !== '') {
        $payload['id'] = $messageId;
    }

    $deviceId = trim((string)$deviceId);
    if (!empty($deviceId)) {
        $payload["deviceId"] = $deviceId;
    }

    $jsonPayload = json_encode($payload);
    if ($jsonPayload === false) {
        return ['status' => 'failed', 'error' => 'Unable to encode the SMS Gate request', 'error_code' => 'REQUEST_ENCODING_FAILED', 'retryable' => false];
    }
    $ch = curl_init($apiUrl);
    if ($ch === false) {
        return ['status' => 'failed', 'error' => 'Unable to initialize the SMS Gate transport', 'error_code' => 'TRANSPORT_INIT_FAILED', 'retryable' => true];
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    if ($cloudToken !== null) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json", "Accept: application/json", 'Authorization: Bearer ' . $cloudToken]);
    } else {
        curl_setopt($ch, CURLOPT_USERPWD, trim($username) . ":" . trim($password));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json", "Accept: application/json"]);
    }
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respData = json_decode((string)$response, true);

    if ($error || $httpCode >= 400 || (is_array($respData) && !empty($respData['error']))) {
        return classifyMessagingProviderFailure('smsgate', (int)$httpCode, $error !== '') + ['http_code' => $httpCode];
    }
    $providerId = is_array($respData) ? (string)($respData['id'] ?? $respData['messageId'] ?? $respData['uuid'] ?? '') : '';
    if ($providerId === '' && $messageId !== '') $providerId = $messageId;
    if (!preg_match('/^[A-Za-z0-9_-]{1,191}$/', $providerId)) {
        return ['status' => 'uncertain', 'error' => 'SMS Gate accepted the HTTP request but returned no valid message ID.', 'error_code' => 'SMSGATE_RESPONSE_INVALID', 'retryable' => false];
    }

    return [
        'status' => 'provider_accepted',
        'provider_message_id' => $providerId,
        'retryable' => false,
        'message' => 'Successfully sent to SMS Gate'
    ];
}

function mapMessagingProviderState(string $provider, string $providerState): array {
    $state = strtolower(trim($providerState));
    if ($provider === 'twilio') {
        if (in_array($state, ['delivered', 'read'], true)) return ['status' => 'delivered', 'terminal' => true];
        if (in_array($state, ['failed', 'undelivered'], true)) return ['status' => 'failed', 'terminal' => true];
        if ($state === 'canceled') return ['status' => 'canceled', 'terminal' => true];
        if (in_array($state, ['accepted', 'scheduled', 'queued', 'sending', 'sent'], true)) {
            return ['status' => 'provider_accepted', 'terminal' => false];
        }
    }
    if ($provider === 'smsgate') {
        if ($state === 'delivered') return ['status' => 'delivered', 'terminal' => true];
        if ($state === 'failed') return ['status' => 'failed', 'terminal' => true];
        if (in_array($state, ['cancelled', 'canceled'], true)) return ['status' => 'canceled', 'terminal' => true];
        if (in_array($state, ['pending', 'processed', 'sent', 'cancelling'], true)) {
            return ['status' => 'provider_accepted', 'terminal' => false];
        }
    }
    return ['status' => 'unknown', 'terminal' => false];
}

function queryTwilioMessageStatus(string $sid, string $token, string $messageSid): array {
    if (!preg_match('/^AC[0-9a-f]{32}$/i', $sid) || !preg_match('/^(SM|MM)[0-9a-f]{32}$/i', $messageSid) || $token === '') {
        return ['success' => false, 'error_code' => 'TWILIO_RECONCILE_CONFIG_INVALID', 'retryable' => false];
    }
    $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages/' . rawurlencode($messageSid) . '.json';
    $ch = curl_init($url);
    if ($ch === false) return ['success' => false, 'error_code' => 'TRANSPORT_INIT_FAILED', 'retryable' => true];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $sid . ':' . $token,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch);
    $transportError = curl_errno($ch) !== 0;
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($transportError || $httpCode < 200 || $httpCode >= 300) {
        return ['success' => false, 'error_code' => $transportError ? 'TRANSPORT_ERROR' : 'TWILIO_HTTP_' . $httpCode, 'retryable' => $transportError || $httpCode === 429 || $httpCode >= 500];
    }
    $payload = json_decode((string)$body, true);
    if (!is_array($payload) || !isset($payload['status'])) {
        return ['success' => false, 'error_code' => 'TWILIO_RESPONSE_INVALID', 'retryable' => true];
    }
    $mapped = mapMessagingProviderState('twilio', (string)$payload['status']);
    return [
        'success' => $mapped['status'] !== 'unknown',
        'status' => $mapped['status'],
        'provider_state' => strtolower((string)$payload['status']),
        'safe_code' => isset($payload['error_code']) && $payload['error_code'] !== null ? 'TWILIO_' . (int)$payload['error_code'] : null,
        'retryable' => false,
    ];
}

function querySmsGateMessageStatus(string $endpoint, string $username, string $password, string $messageId, bool $allowInsecureLan = false): array {
    $resolved = resolveSmsGateEndpoint($endpoint);
    if (empty($resolved['success']) || $username === '' || $password === '' || !preg_match('/^[A-Za-z0-9_-]{1,191}$/', $messageId)) {
        return ['success' => false, 'error_code' => 'SMSGATE_RECONCILE_CONFIG_INVALID', 'retryable' => false];
    }
    if (($resolved['mode'] ?? '') === 'local' && !$allowInsecureLan) {
        return ['success' => false, 'error_code' => 'SMSGATE_INSECURE_LAN_NOT_ALLOWED', 'retryable' => false];
    }
    $url = $resolved['status_base_url'] . rawurlencode($messageId);
    $cloudToken = null;
    if (($resolved['mode'] ?? '') === 'cloud') {
        $auth = smsGateCloudAccessToken($resolved, $username, $password, ['messages:read']);
        if (empty($auth['success'])) {
            return ['success' => false, 'error_code' => $auth['error_code'] ?? 'SMSGATE_JWT_FAILED', 'retryable' => !empty($auth['retryable'])];
        }
        $cloudToken = (string)$auth['access_token'];
    }
    $ch = curl_init($url);
    if ($ch === false) return ['success' => false, 'error_code' => 'TRANSPORT_INIT_FAILED', 'retryable' => true];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($cloudToken !== null) {
        $options[CURLOPT_HTTPHEADER] = ['Accept: application/json', 'Authorization: Bearer ' . $cloudToken];
    } else {
        $options[CURLOPT_USERPWD] = trim($username) . ':' . trim($password);
    }
    curl_setopt_array($ch, $options);
    $body = curl_exec($ch);
    $transportError = curl_errno($ch) !== 0;
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($transportError || $httpCode < 200 || $httpCode >= 300) {
        return ['success' => false, 'error_code' => $transportError ? 'TRANSPORT_ERROR' : 'SMSGATE_HTTP_' . $httpCode, 'retryable' => $transportError || $httpCode === 429 || $httpCode >= 500];
    }
    $payload = json_decode((string)$body, true);
    if (!is_array($payload) || !isset($payload['state'])) {
        return ['success' => false, 'error_code' => 'SMSGATE_RESPONSE_INVALID', 'retryable' => true];
    }
    $mapped = mapMessagingProviderState('smsgate', (string)$payload['state']);
    $safeDetail = '';
    if ($mapped['status'] === 'failed') {
        $details = [];
        if (isset($payload['reason']) && is_scalar($payload['reason'])) $details[] = (string)$payload['reason'];
        foreach ((array)($payload['recipients'] ?? []) as $recipient) {
            if (is_array($recipient) && isset($recipient['error']) && is_scalar($recipient['error'])) $details[] = (string)$recipient['error'];
        }
        $details = array_values(array_unique(array_filter(array_map(static fn(string $detail): string => trim((string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', $detail)), $details))));
        $safeDetail = mb_substr(implode('; ', $details), 0, 255);
    }
    return [
        'success' => $mapped['status'] !== 'unknown',
        'status' => $mapped['status'],
        'provider_state' => strtolower((string)$payload['state']),
        'safe_code' => $mapped['status'] === 'failed' ? 'SMSGATE_FAILED' : null,
        'safe_detail' => $safeDetail !== '' ? $safeDetail : null,
        'retryable' => false,
    ];
}
