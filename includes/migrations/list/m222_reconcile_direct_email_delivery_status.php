<?php

return function(mysqli $conn): bool {
    $sql = "UPDATE email_logs l
            INNER JOIN (
                SELECT message_id, institution_id, MAX(occurred_at) AS delivered_at
                FROM email_provider_events
                WHERE provider = 'brevo' AND event_type = 'delivered'
                GROUP BY message_id, institution_id
            ) e ON e.message_id = l.message_id AND e.institution_id = l.institution_id
            SET l.status = 'delivered',
                l.provider_status = 'delivered',
                l.tracking_mode = 'webhook',
                l.delivered_at = COALESCE(l.delivered_at, e.delivered_at)
            WHERE l.status = 'provider_accepted'";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m222 could not reconcile recorded direct-email deliveries: ' . $conn->error);
    }
    return true;
};
