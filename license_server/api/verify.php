<?php
header('Content-Type: application/json');
http_response_code(410);
echo json_encode([
    'status' => 'retired',
    'message' => 'Purchase-code verification is retired. Use the current portal license verification flow.',
]);
