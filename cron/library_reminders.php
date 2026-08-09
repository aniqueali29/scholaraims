<?php
/**
 * CRON JOB: Library Overdue Reminders
 * Run this script daily at 8:00 AM.
 * Command: php /path/to/scholaraims/cron/library_reminders.php
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/email_service.php');

$secure_token = $_ENV['CRON_TOKEN'] ?? getenv('CRON_TOKEN') ?: '';
if ($secure_token === '' && defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '') {
    $secure_token = hash('sha256', 'cron_library_reminders_' . APP_ENCRYPTION_KEY);
}
if (php_sapi_name() !== 'cli' && (!isset($_GET['token']) || !hash_equals($secure_token, $_GET['token']))) {
    // Only allow CLI execution or URL execution with a secure token
    die("Access Denied.");
}

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

// Fetch all active library transactions that haven't had a reminder sent TODAY
$query = "
    SELECT t.*, b.title, i.institution_name 
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    JOIN institutions i ON t.institution_id = i.id
    WHERE t.status = 'issued' 
    AND (DATE(t.last_reminder_sent) != '$today' OR t.last_reminder_sent IS NULL)
";

$res = $conn->query($query);
$sent_count = 0;

if ($res && $res->num_rows > 0) {
    while ($tx = $res->fetch_assoc()) {
        $due_date = $tx['due_date'];
        
        $is_due_tomorrow = ($due_date === $tomorrow);
        $is_overdue = ($due_date < $today);
        
        if (!$is_due_tomorrow && !$is_overdue) {
            continue; // Not time for a reminder yet
        }

        // Fetch Borrower Details
        $recipient_email = '';
        $recipient_name = '';
        
        if ($tx['borrower_type'] === 'student' && $tx['student_id']) {
            $sq = $conn->query("SELECT name, email FROM students WHERE id = {$tx['student_id']} LIMIT 1");
            if ($sq && $s = $sq->fetch_assoc()) {
                $recipient_email = $s['email'];
                $recipient_name = $s['name'];
            }
        } else if ($tx['borrower_type'] === 'staff' && $tx['staff_id']) {
            $uq = $conn->query("SELECT name, email FROM users WHERE id = {$tx['staff_id']} LIMIT 1");
            if ($uq && $u = $uq->fetch_assoc()) {
                $recipient_email = $u['email'];
                $recipient_name = $u['name'];
            }
        }

        if (empty($recipient_email)) continue;

        // Compose Email
        $inst_name = $tx['institution_name'] ?: 'ScholarAims Library';
        $book_title = $tx['title'];
        $formatted_due = date('l, F j, Y', strtotime($due_date));

        if ($is_overdue) {
            $subject = "⚠️ OVERDUE BOOK: Please return $book_title immediately";
            $body = "Dear **$recipient_name**,\n\nOur records indicate that you have an overdue library book from **$inst_name**.\n\n"
                  . "📖 **Title:** $book_title\n"
                  . "📅 **Due Date:** $formatted_due (Past Due)\n\n"
                  . "Please return this book immediately to the library to avoid any further overdue fines or penalties.\n\nThank you.";
        } else {
            $subject = "⏰ Reminder: Library book due tomorrow ($book_title)";
            $body = "Dear **$recipient_name**,\n\nThis is a friendly reminder from **$inst_name** that your library book is due tomorrow.\n\n"
                  . "📖 **Title:** $book_title\n"
                  . "📅 **Due Date:** $formatted_due (Tomorrow)\n\n"
                  . "Please ensure the book is returned on time to avoid overdue fines.\n\nThank you for using our library services!";
        }

        // Dispatch
        if (EmailService::sendCustomEmail($recipient_email, $subject, $body, $inst_name)) {
            // Log that a reminder was sent today to prevent spam
            $conn->query("UPDATE library_transactions SET last_reminder_sent = NOW() WHERE id = {$tx['id']}");
            $sent_count++;
        }
    }
}

echo "Library Reminders Cron Execution Complete. Sent: $sent_count reminder(s).\n";
?>
