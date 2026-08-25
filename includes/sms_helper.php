<?php

function sendTwilioSMS($sid, $token, $fromPhone, $toPhone, $messageText, $isWhatsApp = false) {
    if (empty($toPhone) || empty($messageText)) {
        return ['status' => 'failed', 'error' => 'Phone or Message empty'];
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
    $data = [
        'From' => $fromPhone,
        'To' => $toPhone,
        'Body' => $messageText
    ];

    $ch = curl_init($url);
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

    $respData = json_decode($response, true);
    if ($error || $httpCode >= 400) {
        return [
            'status' => 'failed', 
            'error' => "Curl Error: $error | HTTP: $httpCode",
            'http_code' => $httpCode,
            'response' => $respData
        ];
    }

    return [
        'status' => 'sent', 
        'error' => null, 
        'http_code' => $httpCode,
        'response' => $respData
    ];
}

/**
 * sendAiSMS - Support for aisms.pk API
 * @param string $secret API Secret
 * @param string $phone Recipient Phone
 * @param string $message Message Text
 * @param string $type Enum('sms', 'whatsapp')
 * @param array $config Additional configuration (mode, device, sim)
 */
function sendAiSMS($secret, $phone, $message, $type = 'sms', $config = []) {
    if (empty($secret) || empty($phone) || empty($message)) {
        return ['status' => 'failed', 'error' => 'Secret, Phone, or Message empty'];
    }

    // Normalize phone number to Pakistan international format (923xxxxxxxxx)
    $phone = preg_replace('/[^0-9]/', '', $phone); // strip all non-digits (including +)
    if (strlen($phone) === 10 && $phone[0] === '3') {
        $phone = '92' . $phone; // 3xxxxxxxxx → 923xxxxxxxxx
    } elseif (strlen($phone) === 11 && $phone[0] === '0') {
        $phone = '92' . substr($phone, 1); // 03xxxxxxxxx → 923xxxxxxxxx
    } elseif (strlen($phone) === 12 && substr($phone, 0, 2) === '92') {
        // Already in correct format: 923xxxxxxxxx
    } elseif (strlen($phone) === 13 && substr($phone, 0, 3) === '092') {
        $phone = substr($phone, 1); // 0923xxxxxxxxx → 923xxxxxxxxx
    }
    // else — keep as-is, let API reject it if invalid

    // Endpoints based on documentation
    $endpoint = ($type === 'whatsapp') ? 'send/whatsapp' : 'send/sms';
    $url = "https://aisms.pk/api/" . $endpoint;

    $data = [
        'secret' => $secret,
        'message' => $message
    ];

    if ($type === 'whatsapp') {
        $data['recipient'] = $phone;
        $data['account'] = $config['account'] ?? ''; // WhatsApp unique ID
        $data['type'] = 'text'; // Default to text
    } else {
        $data['phone'] = $phone;
        $data['mode'] = $config['mode'] ?? 'devices'; // devices or credits
        if ($data['mode'] === 'devices') {
            $data['device'] = $config['device'] ?? '';
            $data['sim'] = $config['sim'] ?? 1;
        } else {
            $data['gateway'] = $config['gateway'] ?? '';
        }
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respData = json_decode($response, true);

    if ($error || $httpCode >= 400 || !is_array($respData) || (isset($respData['status']) && $respData['status'] != 200)) {
        $errorMessage = ($error ?: "HTTP Error: $httpCode | Resp: $response");
        if (is_array($respData) && isset($respData['message'])) {
            $errorMessage = $respData['message'];
        }
        return [
            'status' => 'failed',
            'error' => $errorMessage,
            'response' => $respData
        ];
    }

    return [
        'status' => 'sent',
        'message' => $respData['message'] ?? 'Message queued/sent',
        'response' => $respData
    ];
}

/**
 * sendTelerivetSMS - Support for Telerivet.com API
 * @param string $apiKey API Key
 * @param string $projectId Project ID
 * @param string $phone Recipient Phone
 * @param string $message Message Text
 * @param string $phoneId Optional Phone ID
 */
function sendTelerivetSMS($apiKey, $projectId, $phone, $message, $phoneId = null) {
    if (empty($apiKey) || empty($projectId) || empty($phone) || empty($message)) {
        return ['status' => 'failed', 'error' => 'API Key, Project ID, Phone, or Message empty'];
    }

    $projectId = trim($projectId);
    $apiKey = trim($apiKey);
    $phone = trim($phone);
    $phoneId = !empty($phoneId) ? trim($phoneId) : null;

    $url = "https://api.telerivet.com/v1/projects/" . urlencode($projectId) . "/messages/send";
    $data = [
        'to_number' => $phone,
        'content' => $message
    ];
    if (!empty($phoneId)) {
        $data['phone_id'] = $phoneId;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$apiKey:");
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respData = json_decode($response, true);

    if ($error || $httpCode >= 400 || !is_array($respData) || (isset($respData['error']))) {
        $errorMessage = ($error ?: "HTTP Error: $httpCode | Resp: $response");
        if (is_array($respData) && isset($respData['error']['message'])) {
            $errorMessage = $respData['error']['message'];
        }
        return [
            'status' => 'failed',
            'error' => $errorMessage,
            'response' => $respData
        ];
    }

    return [
        'status' => 'sent',
        'message' => 'Status: ' . ($respData['status'] ?? 'queued'),
        'response' => $respData
    ];
}

/**
 * Centrally enclaves an SMS/WhatsApp message into the background queue.
 * @return bool True if queued successfully
 */
function enqueueSMS($conn, $inst_id, $student_id, $phone, $message, $mode = 'sms', $source = 'general') {
    if (empty($phone) || empty($message)) return false;
    // Strip empty student_id (convert to NULL)
    $sid = (!empty($student_id) && is_numeric($student_id)) ? intval($student_id) : null;
    if ($sid !== null) {
        $chk = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ?");
        if (!$chk) return false;
        $chk->bind_param("ii", $sid, $inst_id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows === 0) {
            $chk->close();
            return false;
        }
        $chk->close();
    }
    $stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, student_id, source, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) return false;
    $stmt->bind_param("iissss", $inst_id, $sid, $source, $phone, $message, $mode);
    $res = $stmt->execute();
    $stmt->close();
    return $res;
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
function sendSmsGateApp($url, $username, $password, $phone, $message, $deviceId = null) {
    if (empty($url) || empty($username) || empty($password) || empty($phone) || empty($message)) {
        return ['status' => 'failed', 'error' => 'Missing SMS Gate parameters'];
    }

    if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) {
        $apiUrl = rtrim($url, '/') . "/3rdparty/v1/messages";
    } else {
        $scheme = (strpos($url, 'localhost') === 0 || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $url)) ? 'http' : 'https';
        $apiUrl = $scheme . "://" . rtrim($url, '/') . "/3rdparty/v1/messages";
    }

    // Normalize phone to E.164 format (+923xxxxxxxxx) required by SMS Gate API
    $phone = preg_replace('/[^0-9]/', '', trim((string)$phone));
    if (strlen($phone) === 10 && $phone[0] === '3') {
        $phone = '+92' . $phone;           // 3xxxxxxxxx → +923xxxxxxxxx
    } elseif (strlen($phone) === 11 && $phone[0] === '0') {
        $phone = '+92' . substr($phone, 1); // 03xxxxxxxxx → +923xxxxxxxxx
    } elseif (strlen($phone) === 12 && substr($phone, 0, 2) === '92') {
        $phone = '+' . $phone;             // 923xxxxxxxxx → +923xxxxxxxxx
    } elseif ($phone[0] !== '+') {
        $phone = '+' . $phone;             // fallback: prepend +
    }

    $payload = [
        "textMessage" => [
            "text" => trim((string)$message)
        ],
        "phoneNumbers" => [$phone]
    ];

    $deviceId = trim((string)$deviceId);
    if (!empty($deviceId)) {
        $payload["deviceId"] = $deviceId;
    }

    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, trim($username) . ":" . trim($password));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json", "Accept: application/json"]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respData = @json_decode($response, true) ?: [];

    if ($error || $httpCode >= 400 || !empty($respData['error'])) {
        $errorMessage = ($error ?: "HTTP Code: $httpCode | Resp: $response");
        if (!empty($respData['message'])) {
            $errorMessage = $respData['message'];
        }
        return [
            'status' => 'failed',
            'error' => $errorMessage,
            'response' => $respData
        ];
    }

    return [
        'status' => 'sent',
        'message' => 'Successfully sent to SMS Gate',
        'response' => $respData
    ];
}
