<?php
/**
 * ScholarAIMS Application Bootstrap
 * Standardized initialization baseline for web controllers.
 * Consolidates session hardening, security headers, database configuration,
 * security helpers, and application context (adopted in core controllers
 * like index.php and fees.php as part of phased modernization).
 */

// 1. Session Configuration & Cookie Hardening
require_once __DIR__ . '/session_config.php';

// 2. Security Headers (CSP, Frame-Options, XSS protection)
require_once __DIR__ . '/security_headers.php';

// 3. Database Connection & Environment Loading
require_once dirname(__DIR__) . '/connection/db_config.php';

// 4. Security Helpers & Authentication Functions (requireLogin, requireRole, etc.)
require_once __DIR__ . '/security.php';

// 5. Application Context & URL Routing Helpers
require_once __DIR__ . '/app_context.php';

// 6. Database Rate Limiter & Tenant Security Helpers
require_once __DIR__ . '/database_rate_limiter.php';
require_once __DIR__ . '/student_security_helpers.php';
