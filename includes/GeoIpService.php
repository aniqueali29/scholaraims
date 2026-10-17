<?php

/** Optional, local-only GeoIP lookup. No network request is ever made. */
final class GeoIpService
{
    public static function lookup(string $ip): ?array
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        $configured = trim((string)($_ENV['GEOIP_DB_PATH'] ?? getenv('GEOIP_DB_PATH') ?: ''));
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!class_exists('MaxMind\\Db\\Reader', false) && is_file($autoload)) require_once $autoload;
        if ($configured === '' || !is_file($configured) || !class_exists('MaxMind\\Db\\Reader')) return null;
        try {
            $reader = new \MaxMind\Db\Reader($configured);
            $record = $reader->get($ip);
            $reader->close();
            if (!is_array($record)) return null;
            $latitude = isset($record['location']['latitude']) ? (float)$record['location']['latitude'] : null;
            $longitude = isset($record['location']['longitude']) ? (float)$record['location']['longitude'] : null;
            return [
                'country_code' => self::bounded((string)($record['country']['iso_code'] ?? ''), 2),
                'country' => self::bounded((string)($record['country']['names']['en'] ?? ''), 100),
                'region' => self::bounded((string)($record['subdivisions'][0]['names']['en'] ?? ''), 150),
                'city' => self::bounded((string)($record['city']['names']['en'] ?? ''), 150),
                'latitude' => $latitude,
                'longitude' => $longitude,
                'source' => 'local_maxmind',
            ];
        } catch (Throwable $e) {
            error_log('[LOCAL_GEOIP_LOOKUP_FAILED] Approved local GeoIP lookup failed.');
            return null;
        }
    }

    private static function bounded(string $value, int $max): ?string
    {
        $value = trim($value);
        if ($value === '') return null;
        return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
    }
}
