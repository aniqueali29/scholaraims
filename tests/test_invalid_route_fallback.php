<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/index.php');
$layout = file_get_contents($root . '/student_management/views/layout/app_shell_layout.php');
$notFound = file_get_contents($root . '/student_management/views/shared/not_found.php');

if (in_array(false, [$controller, $layout, $notFound], true)) {
    fwrite(STDERR, "Unable to read invalid-route sources.\n");
    exit(1);
}

$checks = [
    'Missing module controllers return HTTP 404' => str_contains($controller, 'http_response_code(404)'),
    'AJAX missing modules return a terminal JSON response' => str_contains($controller, "'status' => 'not_found'")
        && str_contains($controller, "header('Content-Type: application/json; charset=utf-8')"),
    'Module paths reject traversal and remain below the controller root' => str_contains($controller, "preg_match('#^[a-zA-Z0-9_]+(?:/[a-zA-Z0-9_]+)*$#'")
        && str_contains($controller, '$moduleRoot . DIRECTORY_SEPARATOR'),
    'Direct missing routes render a standalone 404 without app chrome' => str_contains($layout, "if (!empty(\$routeNotFound))")
        && str_contains($layout, "require __DIR__ . '/../shared/not_found.php'")
        && strpos($layout, "require __DIR__ . '/../shared/not_found.php'") < strpos($layout, "require __DIR__ . '/sidebar.php'"),
    'The 404 view offers a dashboard recovery action' => str_contains($notFound, 'Page not found')
        && str_contains($notFound, "getAppBaseUrl() . 'dashboard'"),
    'The 404 icon has an explicit readable size' => str_contains($notFound, 'font-size: 42px'),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) {
        $failed++;
    }
}

echo PHP_EOL . (count($checks) - $failed) . ' passed, ' . $failed . ' failed.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
