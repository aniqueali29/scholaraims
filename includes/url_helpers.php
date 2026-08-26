<?php

if (!function_exists('scholaraimsKnownWebDirs')) {
    function scholaraimsKnownWebDirs(): array
    {
        return ['student_management', 'auth', 'connection', 'includes', 'uploads', 'license_server', 'api', 'registration-portal', 'portal'];
    }
}

if (!function_exists('getAppBaseUrl')) {
    function getAppBaseUrl(): string
    {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $parts = array_values(array_filter(explode('/', $scriptName)));
        $base = '/';

        if (!empty($parts[0]) && !in_array($parts[0], scholaraimsKnownWebDirs(), true) && strpos($parts[0], '.php') === false) {
            $base = '/' . $parts[0] . '/';
        }

        return $base;
    }
}

if (!function_exists('getAbsoluteAppBaseUrl')) {
    function getAbsoluteAppBaseUrl(string $path = '', string $configuredBase = ''): string
    {
        $configured = $configuredBase !== ''
            ? $configuredBase
            : (string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ($_ENV['PUBLIC_APP_URL'] ?? getenv('PUBLIC_APP_URL') ?: ''));

        if ($configured !== '') {
            $base = rtrim($configured, '/');
        } else {
            $isHttps = (
                (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ||
                (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
                (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
                (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            );
            $scheme = $isHttps ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
            $base = $scheme . '://' . $host . rtrim(getAppBaseUrl(), '/');
        }

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}
