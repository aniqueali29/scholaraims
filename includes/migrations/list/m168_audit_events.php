<?php

return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS audit_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        actor_category VARCHAR(20) NOT NULL,
        actor_user_id INT NULL,
        actor_student_id INT NULL,
        actor_name_snapshot VARCHAR(150) NOT NULL,
        actor_identifier_masked VARCHAR(255) NOT NULL,
        actor_role_snapshot VARCHAR(50) NULL,
        action_code VARCHAR(100) NOT NULL,
        module VARCHAR(50) NOT NULL,
        target_type VARCHAR(50) NULL,
        target_id VARCHAR(100) NULL,
        target_label VARCHAR(255) NULL,
        outcome VARCHAR(20) NOT NULL DEFAULT 'success',
        details TEXT NULL,
        metadata_json LONGTEXT NULL,
        ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0',
        user_agent VARCHAR(512) NOT NULL DEFAULT 'Unknown',
        request_id VARCHAR(64) NOT NULL,
        source_table VARCHAR(40) NULL,
        source_id BIGINT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_audit_source (source_table, source_id),
        KEY idx_audit_inst_category_created (institution_id, actor_category, created_at, id),
        KEY idx_audit_inst_action_created (institution_id, action_code, created_at, id),
        KEY idx_audit_actor_created (institution_id, actor_user_id, created_at),
        KEY idx_audit_target (institution_id, target_type, target_id),
        KEY idx_audit_request (request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) throw new RuntimeException('m168 could not create audit_events: ' . $conn->error);

    if (!$conn->query("INSERT IGNORE INTO audit_events
        (institution_id, actor_category, actor_user_id, actor_student_id, actor_name_snapshot,
         actor_identifier_masked, actor_role_snapshot, action_code, module, outcome, details,
         ip_address, user_agent, request_id, source_table, source_id, created_at)
        SELECT al.institution_id,
               CASE WHEN u.role IN ('super_admin','admin','owner','principal') THEN 'admin'
                    WHEN u.role = 'student' THEN 'student'
                    WHEN u.id IS NOT NULL THEN 'staff' ELSE 'unknown' END,
               u.id, (SELECT MIN(s.id) FROM students s WHERE s.institution_id = al.institution_id
                       AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))),
               COALESCE(u.name, 'Deleted or unknown account'),
               CASE WHEN LOCATE('@', al.admin_email) > 0
                    THEN CONCAT(LEFT(al.admin_email, 2), '***@', SUBSTRING_INDEX(al.admin_email, '@', -1))
                    ELSE CONCAT(LEFT(al.admin_email, 2), '***') END,
               u.role, UPPER(al.action), LOWER(SUBSTRING_INDEX(al.action, '_', 1)), 'success', al.details,
               al.ip_address, 'Unknown', CONCAT('legacy-admin-', al.id), 'admin_logs', al.id, al.created_at
        FROM admin_logs al
        LEFT JOIN users u ON u.institution_id = al.institution_id AND u.email = al.admin_email")) {
        throw new RuntimeException('m168 could not backfill admin audit events: ' . $conn->error);
    }

    if (!$conn->query("INSERT IGNORE INTO audit_events
        (institution_id, actor_category, actor_user_id, actor_student_id, actor_name_snapshot,
         actor_identifier_masked, actor_role_snapshot, action_code, module, outcome, details,
         ip_address, user_agent, request_id, source_table, source_id, created_at)
        SELECT u.institution_id,
               CASE WHEN u.role IN ('super_admin','admin','owner','principal') THEN 'admin'
                    WHEN u.role = 'student' THEN 'student' ELSE 'staff' END,
               u.id, (SELECT MIN(s.id) FROM students s WHERE s.institution_id = u.institution_id
                       AND (s.email = u.email OR (u.username IS NOT NULL AND s.username = u.username))), u.name,
               CASE WHEN LOCATE('@', al.user_email) > 0
                    THEN CONCAT(LEFT(al.user_email, 2), '***@', SUBSTRING_INDEX(al.user_email, '@', -1))
                    ELSE CONCAT(LEFT(al.user_email, 2), '***') END,
               u.role, UPPER(REPLACE(al.action, ' ', '_')), LOWER(SUBSTRING_INDEX(REPLACE(al.action, ' ', '_'), '_', 1)),
               'success', al.description, al.ip_address, COALESCE(al.user_agent, 'Unknown'),
               CONCAT('legacy-activity-', al.id), 'activity_logs', al.id, al.created_at
        FROM activity_logs al
        JOIN users u ON u.id = al.user_id")) {
        throw new RuntimeException('m168 could not backfill user audit events: ' . $conn->error);
    }
    return true;
};
