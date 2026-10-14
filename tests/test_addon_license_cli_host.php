<?php

require_once __DIR__ . '/../includes/AddonLicenseService.php';

$originalServer = $_SERVER;
$originalEnv = $_ENV;
$originalAppUrl = getenv('APP_URL');

try {
    unset($_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME']);
    $_ENV['APP_URL'] = 'https://School.Example.test/lms';
    $_SERVER['APP_URL'] = $_ENV['APP_URL'];
    putenv('APP_URL=' . $_ENV['APP_URL']);

    $method = (new ReflectionClass(AddonLicenseService::class))->getMethod('host');
    if ($method->invoke(null) !== 'school.example.test') {
        throw new RuntimeException('CLI add-on licensing did not resolve the APP_URL host.');
    }

    $_SERVER['HTTP_HOST'] = 'Portal.Example.test:8443';
    if ($method->invoke(null) !== 'portal.example.test') {
        throw new RuntimeException('Web add-on licensing did not prefer the request host.');
    }

    echo "Addon license CLI host tests passed.\n";
} finally {
    $_SERVER = $originalServer;
    $_ENV = $originalEnv;
    $originalAppUrl === false ? putenv('APP_URL') : putenv('APP_URL=' . $originalAppUrl);
}
