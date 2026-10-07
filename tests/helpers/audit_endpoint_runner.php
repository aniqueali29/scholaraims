<?php
/**
 * Helper script to execute student_management audit endpoints in isolated subprocesses
 * with controlled session permissions, GET/POST parameters, and capture HTTP status + output.
 */

define('SUPPRESS_ERROR_HANDLER', true);

$rawInput = file_get_contents('php://stdin');
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    echo json_encode(['code' => 500, 'body' => 'Invalid runner input']);
    exit(1);
}

$GLOBALS['__result_file'] = $input['result_file'] ?? null;

$_SERVER['REQUEST_METHOD'] = $input['method'] ?? 'GET';
$_SERVER['REQUEST_URI'] = $input['uri'] ?? '/student_management/audit_logs.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTP_USER_AGENT'] = 'AuditPermissionMatrixTest/1.0';

if (!empty($input['ajax'])) {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
}
if (!empty($input['csrf_token'])) {
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $input['csrf_token'];
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = $input['session'] ?? [];
$_GET = $input['get'] ?? [];
$_POST = $input['post'] ?? [];

register_shutdown_function(function() {
    $content = ob_get_clean();
    $code = http_response_code();
    if ($code === false || $code === 0) {
        $code = 200;
    }
    if (!empty($GLOBALS['__result_file'])) {
        file_put_contents(
            $GLOBALS['__result_file'],
            json_encode([
                'code' => $code,
                'body' => $content,
            ])
        );
    }
});

ob_start();
$targetFile = $input['file'];
chdir(dirname($targetFile));
include $targetFile;
