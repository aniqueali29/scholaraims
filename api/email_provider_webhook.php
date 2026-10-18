<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/Mail/MailConfig.php';
require_once __DIR__ . '/../includes/Mail/MailProviderEventService.php';

header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}

$authorization = MailProviderEventService::requestAuthorization($_SERVER);
$token = MailConfig::value('BREVO_WEBHOOK_TOKEN');
if (!MailProviderEventService::authenticateBearer($authorization, $token)) {
    http_response_code(401);
    echo json_encode(['success' => false]);
    exit;
}
MailProviderEventService::recordHealth($conn, 'authenticated');

$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '' || strlen($raw) > 65536) {
    MailProviderEventService::recordHealth($conn, 'invalid_payload');
    http_response_code(400);
    echo json_encode(['success' => false]);
    exit;
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    MailProviderEventService::recordHealth($conn, 'invalid_payload');
    http_response_code(400);
    echo json_encode(['success' => false]);
    exit;
}

$result = MailProviderEventService::ingestBrevo($conn, $payload, $raw);
MailProviderEventService::recordHealth($conn, (string)($result['status'] ?? 'storage_error'));
if (empty($result['success'])) {
    http_response_code(($result['status'] ?? '') === 'unknown_message' ? 202 : 422);
}
echo json_encode($result);
