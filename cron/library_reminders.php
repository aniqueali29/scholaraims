<?php
/**
 * CRON JOB: Library Overdue Reminders
 * Run this script daily at 8:00 AM.
 * Command: php /path/to/scholaraims/cron/library_reminders.php
 * Refactored Orchestrator CLI Controller (Step 113)
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/LibraryService.php');

$secure_token = $_ENV['CRON_TOKEN'] ?? getenv('CRON_TOKEN') ?: '';
if ($secure_token === '' && defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '') {
    $secure_token = hash('sha256', 'cron_library_reminders_' . APP_ENCRYPTION_KEY);
}
if (php_sapi_name() !== 'cli' && ($secure_token === '' || !is_string($_GET['token'] ?? null) || !hash_equals($secure_token, $_GET['token']))) {
    // Only allow CLI execution or URL execution with a secure token
    http_response_code(403);
    die("Access Denied.");
}

// Process and dispatch reminders via LibraryService
$released_holds = LibraryService::processExpiredReservationHolds($conn);
$sent_count = LibraryService::processOverdueReminders($conn);

echo "Library Reminders Cron Execution Complete. Sent: $sent_count reminder(s). Released holds: $released_holds.\n";
