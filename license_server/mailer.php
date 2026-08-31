<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../includes/SmtpClient.php';

function send_license_email($to, $subject, $html_body) {
    global $l_conn;

    $host = license_server_env_value('SMTP_HOST');
    $port = (int)license_server_env_value('SMTP_PORT', '587');
    $user = license_server_env_value('SMTP_USERNAME');
    $pass = license_server_env_value('SMTP_PASSWORD');
    $from = license_server_env_value('SMTP_FROM_EMAIL', APP_MAIL_FROM);
    $from_name = license_server_env_value('SMTP_FROM_NAME', APP_NAME);
    $smtp_enabled = license_server_env_value('SMTP_ENABLED', 'true');

    if (strtolower($smtp_enabled) === 'false') {
        log_admin_activity($l_conn, 'email_skipped', "SMTP globally disabled. Email to $to not sent.");
        return false;
    }

    if (empty($host) || empty($user) || empty($pass)) {
        log_admin_activity($l_conn, 'email_failed', "SMTP config missing for $to");
        return false;
    }

    try {
        $mailer = new SmtpClient($host, $port, $user, $pass);
        $mailer->setFrom($from, $from_name);
        $result = $mailer->send($to, $subject, $html_body, true);
        return !empty($result['success']);
    } catch (Exception $e) {
        $error_msg = substr($e->getMessage(), 0, 150);
        log_admin_activity($l_conn, 'email_failed', "Failed sending to $to: $error_msg");
        error_log('[Scholar Aims License Server] Mailer Error: ' . $e->getMessage());
        return false;
    }
}
