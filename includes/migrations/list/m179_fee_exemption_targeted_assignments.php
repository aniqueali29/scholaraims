<?php

return function(mysqli $conn): bool {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'fee_exemption_assignees'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        $sql = "CREATE TABLE IF NOT EXISTS fee_exemption_assignees (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            institution_id INT NOT NULL,
            exemption_id BIGINT UNSIGNED NOT NULL,
            approver_user_id INT NOT NULL,
            assigned_by_user_id INT NULL,
            assignment_status ENUM('pending', 'completed', 'closed') NOT NULL DEFAULT 'pending',
            assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_fee_exemption_assignee (institution_id, exemption_id, approver_user_id),
            KEY idx_fee_exemption_assignee_lookup (institution_id, approver_user_id, assignment_status),
            KEY idx_fee_exemption_assignee_exemption (institution_id, exemption_id),
            CONSTRAINT fk_fee_exemption_assignee_inst FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE,
            CONSTRAINT fk_fee_exemption_assignee_exemption FOREIGN KEY (exemption_id) REFERENCES fee_exemptions(id) ON DELETE CASCADE,
            CONSTRAINT fk_fee_exemption_assignee_approver FOREIGN KEY (approver_user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_fee_exemption_assignee_assigned_by FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        if (!$conn->query($sql)) {
            throw new RuntimeException('m179 could not create fee_exemption_assignees: ' . $conn->error);
        }
    }

    return true;
};
