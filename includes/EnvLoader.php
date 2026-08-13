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
}
?>
