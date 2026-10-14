<?php
/**
 * Public favicon endpoint.
 *
 * The implementation lives in includes/ for reuse, but includes/ is protected
 * from direct HTTP access by .htaccess. This wrapper keeps that protection while
 * exposing the browser favicon from a public route.
 */
require_once __DIR__ . '/includes/favicon_icon.php';
