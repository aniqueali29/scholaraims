<?php
class EnvLoader {
    public static function getEnvPath($preferredPath = null) {
        if ($preferredPath && file_exists($preferredPath)) {
            return realpath($preferredPath) ?: $preferredPath;
        }

        $customPath = getenv('SCHOLARAIMS_ENV_PATH') ?: ($_ENV['SCHOLARAIMS_ENV_PATH'] ?? '');
        if ($customPath !== '' && file_exists($customPath)) {
            return realpath($customPath) ?: $customPath;
        }

        $candidates = [
            __DIR__ . '/../.env',
            dirname(__DIR__, 2) . '/.env',
            dirname(__DIR__, 3) . '/.env',
        ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return realpath($candidate) ?: $candidate;
            }
        }

        return null;
    }

    public static function load($path = null) {
        $resolvedPath = self::getEnvPath($path);
        if (!$resolvedPath) {
            return;
        }

        $path = $resolvedPath;

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) {
                continue;
            }

            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);

                if ($name !== '' && !array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                    putenv(sprintf('%s=%s', $name, $value));
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
        }
    }

    public static function getAppEnv(): string {
        $env = getenv('APP_ENV');
        if ($env === false && isset($_ENV['APP_ENV'])) {
            $env = $_ENV['APP_ENV'];
        }
        if ($env === false && isset($_SERVER['APP_ENV'])) {
            $env = $_SERVER['APP_ENV'];
        }
        return strtolower(trim((string)($env ?: '')));
    }

    public static function isLocalDevelopment(): bool {
        $env = self::getAppEnv();
        if (in_array($env, ['development', 'dev', 'local', 'test', 'testing'], true)) {
            return true;
        }
        if (in_array($env, ['production', 'prod'], true)) {
            return false;
        }

        // Host / IP fallback when APP_ENV is unset or not explicitly 'production'
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''))));
        $host = explode(':', $host)[0];
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.test') || str_ends_with($host, '.local')) {
            return true;
        }

        $remoteIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteIp === '127.0.0.1' || $remoteIp === '::1') {
            return true;
        }

        return false;
    }

    public static function allowsDebugOtp(): bool {
        $env = self::getAppEnv();
        if (!in_array($env, ['development', 'dev', 'local', 'test', 'testing'], true)) {
            return false;
        }

        $flag = strtolower(trim((string)(getenv('ALLOW_DEBUG_OTP') ?: ($_ENV['ALLOW_DEBUG_OTP'] ?? ''))));
        if (in_array($flag, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }

        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''))));
        $host = explode(':', $host)[0];
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.test') || str_ends_with($host, '.local')) {
            return true;
        }

        $remoteIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        return $remoteIp === '127.0.0.1' || $remoteIp === '::1';
    }
}
?>
