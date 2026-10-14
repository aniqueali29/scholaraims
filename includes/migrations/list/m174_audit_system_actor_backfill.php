<?php

return function(mysqli $conn): bool {
    $sql = "UPDATE audit_events ae
            INNER JOIN admin_logs al
              ON ae.source_table = 'admin_logs' AND ae.source_id = al.id
            SET ae.actor_category = 'system',
                ae.actor_user_id = NULL,
                ae.actor_student_id = NULL,
                ae.actor_name_snapshot = 'System CLI',
                ae.actor_identifier_snapshot = 'system-cli',
                ae.actor_identifier_masked = 'system-cli',
                ae.actor_role_snapshot = 'system'
            WHERE LOWER(TRIM(al.admin_email)) = 'system-cli'";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m174 could not classify historical system CLI events: ' . $conn->error);
    }
    return true;
};
