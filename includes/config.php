<?php
/**
 * Global Configuration
 */

// Business Logic Constants
define('RESOURCE_UNLOCK_COST', 5);
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10MB in bytes

// Allowed file extensions
define('ALLOWED_EXTENSIONS', ['pdf', 'docx', 'doc', 'pptx', 'ppt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'rar', '7z']);

// Security Settings
define('SESSION_TIMEOUT', 14400); // 4 hours
define('SESSION_REGENERATE_INTERVAL', 3600); // 1 hour
define('CSRF_TOKEN_NAME', 'csrf_token');
// Paths and Assets
define('ADMIN_ASSETS_PATH', 'assets/star-admin2');

// System Performance
define('ADMIN_NOTIF_CACHE_TIME', 60); 

define('RATE_LIMIT_ACTIONS', [
    'like' => ['limit' => 30, 'window' => 60],
    'bookmark' => ['limit' => 30, 'window' => 60],
    'comment' => ['limit' => 10, 'window' => 60],
    'report' => ['limit' => 5, 'window' => 300]
]);
