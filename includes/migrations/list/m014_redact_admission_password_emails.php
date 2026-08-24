<?php
/**
 * m014_redact_admission_password_emails.php
 * Cancels queued admission approval emails that may contain temporary passwords.
 */
return function($conn) {
    $sql = "UPDATE email_queue
        SET status = 'canceled',
            body_html = '[redacted obsolete admission password email]',
            last_error = 'Canceled after migration to one-time admission password links'
        WHERE template_key = 'admission_approved'
          AND status IN ('pending', 'failed')";

    $conn->query($sql);

    return true;
};
