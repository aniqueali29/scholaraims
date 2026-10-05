<?php
require_once __DIR__ . '/../mail_provider_events.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'method_not_allowed']);
    exit;
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!LicenseMailProviderEvents::authenticateBearer($authorization)) {
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized']);
    exit;
}

$rawBody = file_get_contents('php://input');
try {
    $payload = json_decode((string)$rawBody, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
        throw new JsonException('Expected object.');
    }
    $result = LicenseMailProviderEvents::ingestBrevo($l_conn, $payload, (string)$rawBody);
    if (($result['status'] ?? '') === 'invalid') {
        http_response_code(422);
    }
    echo json_encode($result, JSON_UNESCAPED_SLASHES);
} catch (JsonException $e) {
    http_response_code(400);
    echo json_encode(['status' => 'invalid_json']);
} catch (Throwable $e) {
    error_log('[Scholar Aims License Server] Provider webhook failed: ' . license_mail_safe_error($e->getMessage()));
    http_response_code(500);
    echo json_encode(['status' => 'error']);
}
