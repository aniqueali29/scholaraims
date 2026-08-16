<?php
/**
 * Global Security Headers
 */
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("X-Permitted-Cross-Domain-Policies: none");

// Strict Transport Security (HSTS) when running under HTTPS
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains; preload");
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    require_once __DIR__ . '/session_config.php';
}

$cspNonce = defined('CSP_NONCE') ? CSP_NONCE : bin2hex(random_bytes(16));

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $cspNonce);
}

if (!defined('SCHOLARAIMS_CSP_NONCE_BUFFER')) {
    define('SCHOLARAIMS_CSP_NONCE_BUFFER', true);
    ob_start(function($html) use ($cspNonce) {
        if (stripos($html, '<script') === false && stripos($html, '<style') === false) {
            return $html;
        }
        $html = preg_replace('/<script\b(?![^>]*\bnonce=)/i', '<script nonce="' . $cspNonce . '"', $html);
        return preg_replace('/<style\b(?![^>]*\bnonce=)/i', '<style nonce="' . $cspNonce . '"', $html);
    });
}

$csp = "default-src 'self'; ";
$csp .= "script-src 'self' 'nonce-{$cspNonce}' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com; ";
$csp .= "script-src-attr 'none'; ";
$csp .= "style-src 'self' 'unsafe-inline' 'nonce-{$cspNonce}' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; ";
$csp .= "style-src-attr 'unsafe-inline'; ";
$csp .= "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; ";
$csp .= "img-src 'self' data: blob: https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://fonts.gstatic.com https://api.qrserver.com https://ui-avatars.com; ";
$csp .= "connect-src 'self' https://www.googleapis.com https://oauth2.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; ";
$csp .= "frame-src 'self'; ";
$csp .= "frame-ancestors 'self'; ";
$csp .= "base-uri 'self'; ";
$csp .= "form-action 'self'; ";
$csp .= "object-src 'none';";

header("Content-Security-Policy: $csp");