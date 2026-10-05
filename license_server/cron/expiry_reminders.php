<?php
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../mailer.php';

$dry_run = in_array('--dry-run', $argv);

if ($dry_run) {
    echo "--- DRY RUN MODE: No emails will be sent and database will not be updated ---\n";
}

$target_days = [30, 14, 3];

function get_days_until($expiry_date_str) {
    try {
        $now = new DateTime();
        $now->setTime(0, 0, 0);
        $exp = new DateTime($expiry_date_str);
        $exp->setTime(0, 0, 0);
        $interval = $now->diff($exp);
        return $interval->invert ? -($interval->days) : $interval->days;
    } catch (Exception $e) {
        return null;
    }
}

function render_email_html($type, $key, $name, $days, $expiry) {
    $safeType = htmlspecialchars((string)$type, ENT_QUOTES, 'UTF-8');
    $safeKey = htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8');
    $safeName = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');
    $safeDays = (int)$days;
    $title = "Your {$safeName} License is Expiring Soon";
    $date_formatted = htmlspecialchars(date('F j, Y', strtotime($expiry)), ENT_QUOTES, 'UTF-8');
    
    return "
    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333; line-height: 1.6;'>
        <div style='background: #1e293b; padding: 20px; text-align: center; color: white;'>
            <h2 style='margin: 0;'>" . APP_NAME . "</h2>
        </div>
        <div style='padding: 20px; border: 1px solid #e2e8f0; border-top: none;'>
            <h3 style='margin-top: 0; color: #0f172a;'>$title</h3>
            <p>Hello,</p>
            <p>This is a friendly reminder that your <strong>{$safeName}</strong> ({$safeType}) is set to expire in <strong>{$safeDays} days</strong>.</p>
            <div style='background: #f8fafc; border: 1px solid #cbd5e1; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                <p style='margin: 0 0 10px 0;'><strong>License Key:</strong> <code style='background:#e2e8f0; padding:2px 6px; border-radius:3px;'>{$safeKey}</code></p>
                <p style='margin: 0;'><strong>Expiry Date:</strong> $date_formatted</p>
            </div>
            <p>To avoid any interruption in service, please renew your license before the expiry date.</p>
            <p>If you have any questions or need assistance, feel free to reply to this email.</p>
            <p style='margin-bottom: 0;'>Best regards,<br>The " . APP_NAME . " Team</p>
        </div>
        <div style='text-align: center; padding: 15px; font-size: 12px; color: #64748b;'>
            &copy; " . date('Y') . " " . APP_NAME . ". All rights reserved.
        </div>
    </div>";
}

function process_license($l_conn, $dry_run, $target_days, $type, $id, $email, $key, $name, $expiry_date) {
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
    
    $days = get_days_until($expiry_date);
    $threshold = $days === null ? null : license_mail_due_threshold($days, $target_days);
    if ($threshold === null) return;

    // Retain compatibility with reminders accepted before the outbox migration.
    $stmt = $l_conn->prepare("SELECT id FROM license_reminders WHERE license_type = ? AND license_id = ? AND reminder_days = ? AND expiry_date = DATE(?)");
    $stmt->bind_param("siis", $type, $id, $threshold, $expiry_date);
    $stmt->execute();
    $already_sent = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($already_sent) return;

    echo "[$type ID $id] Threshold: {$threshold}d | Remaining: {$days}d | To: " . license_mail_mask_recipient($email) . "\n";

    if (!$dry_run) {
        $subject = "Action Required: Your $name License expires in $days days";
        $html = render_email_html($type, $key, $name, $days, $expiry_date);
        $expiryDay = date('Y-m-d', strtotime($expiry_date));
        $result = LicenseMailService::stage(
            $l_conn,
            'expiry_reminder',
            $type,
            (int)$id,
            $email,
            $subject,
            $html,
            "expiry:{$type}:{$id}:{$threshold}:{$expiryDay}",
            $threshold,
            $expiryDay
        );
        echo !empty($result['duplicate'])
            ? "  -> Already staged; no duplicate created.\n"
            : "  -> Queued in the license email outbox.\n";
    } else {
        echo "  -> (Dry Run) Would stage one idempotent reminder.\n";
    }
}

// 1. Process Portal Licenses
echo "Checking Portal Licenses...\n";
$stmt = $l_conn->prepare("SELECT id, license_key, email, expires, activation_date, license_type FROM licenses WHERE status = 'active' AND expires != 'lifetime' AND activation_date IS NOT NULL");
$stmt->execute();
$portal_licenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($portal_licenses as $row) {
    try {
        $activation = new DateTime($row['activation_date']);
        $activation->modify('+' . $row['expires']);
        $expiry_date = $activation->format('Y-m-d H:i:s');
        
        $name = "Portal License (" . ucfirst($row['license_type']) . ")";
        process_license($l_conn, $dry_run, $target_days, 'portal', $row['id'], $row['email'], $row['license_key'], $name, $expiry_date);
    } catch (Exception $e) {
        echo "  -> Skipping Portal ID {$row['id']} due to invalid date interval: {$row['expires']}\n";
    }
}

// 2. Process Addon Licenses
echo "\nChecking Add-on Licenses...\n";
$stmt = $l_conn->prepare("
    SELECT al.id, al.license_key, al.customer_email, al.expires_at, a.name as addon_name 
    FROM addon_licenses al 
    LEFT JOIN addons a ON al.addon_slug = a.slug
    WHERE al.status = 'active' AND al.expires_at IS NOT NULL
");
$stmt->execute();
$addon_licenses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($addon_licenses as $row) {
    $name = ($row['addon_name'] ?: 'Add-on');
    process_license($l_conn, $dry_run, $target_days, 'addon', $row['id'], $row['customer_email'], $row['license_key'], $name, $row['expires_at']);
}

echo "\nDone.\n";
