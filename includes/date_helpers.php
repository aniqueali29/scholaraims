<?php
/**
 * Canonical human-facing date formats.
 *
 * Storage, HTML date inputs, API payloads, and query parameters must continue
 * using ISO values. These helpers are only for text shown to people.
 */

if (!function_exists('formatDisplayDate')) {
    function formatDisplayDate($value, string $fallback = '—'): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d-M-Y');
        }
        if (is_int($value) || is_float($value)) {
            return $value > 0 ? date('d-M-Y', (int)$value) : $fallback;
        }

        $raw = trim((string)$value);
        if ($raw === '' || $raw === '0000-00-00' || str_starts_with($raw, '0000-00-00 ')) {
            return $fallback;
        }

        $timestamp = strtotime($raw);
        return ($timestamp !== false && $timestamp > 0) ? date('d-M-Y', $timestamp) : $fallback;
    }
}

if (!function_exists('formatDisplayDateTime')) {
    function formatDisplayDateTime($value, string $fallback = '—'): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d-M-Y, h:i A');
        }
        if (is_int($value) || is_float($value)) {
            return $value > 0 ? date('d-M-Y, h:i A', (int)$value) : $fallback;
        }

        $raw = trim((string)$value);
        if ($raw === '' || $raw === '0000-00-00 00:00:00' || str_starts_with($raw, '0000-00-00 ')) {
            return $fallback;
        }

        $timestamp = strtotime($raw);
        return ($timestamp !== false && $timestamp > 0) ? date('d-M-Y, h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('formatDisplayMonth')) {
    function formatDisplayMonth($value, string $fallback = '—'): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('M-Y');
        }
        if (is_int($value) || is_float($value)) {
            return $value > 0 ? date('M-Y', (int)$value) : $fallback;
        }

        $raw = trim((string)$value);
        if ($raw === '' || $raw === '0000-00' || $raw === '0000-00-00') {
            return $fallback;
        }

        if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $matches) === 1) {
            $raw .= '-01';
        }

        $timestamp = strtotime($raw);
        return ($timestamp !== false && $timestamp > 0) ? date('M-Y', $timestamp) : $fallback;
    }
}

if (!function_exists('formatDisplayPeriodText')) {
    function formatDisplayPeriodText($value): string
    {
        $text = (string)$value;
        return (string)preg_replace_callback(
            '/(?<!\d)(\d{4})-(0[1-9]|1[0-2])(?!-\d)/',
            static fn(array $match): string => formatDisplayMonth($match[1] . '-' . $match[2], $match[0]),
            $text
        );
    }
}
