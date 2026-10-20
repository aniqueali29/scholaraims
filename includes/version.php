<?php
/**
 * ScholarAims Official Version Configuration
 * Used across the installer and main portal for synchronization.
 */
if (!defined('SA_VERSION')) {
    define('SA_VERSION', '4.4.0-rc20');
}
if (!defined('SA_CODENAME')) {
    define('SA_CODENAME', 'Titan Evolution');
}

// PERFORMANCE: Use build timestamp for asset versioning instead of filemtime()
// This reduces disk I/O on every request.
if (!defined('SA_BUILD')) {
    define('SA_BUILD', '20261020_0020_production_rc26'); // Format: YYYYMMDD
}

/**
 * Returns a consistent version string for static assets
 */
function getAssetVersion() {
    return SA_VERSION . '.' . SA_BUILD;
}
