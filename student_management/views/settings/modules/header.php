<?php
/**
 * ScholarAIMS - Module Management Header Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
require_once __DIR__ . '/../../layout/page_header.php';

renderPageHeader([
    'icon' => 'ti ti-settings-automation',
    'title' => 'Module Management',
    'subtitle' => 'Control which features are active across your entire institution.',
]);
