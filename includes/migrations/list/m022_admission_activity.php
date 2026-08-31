<?php

return function($conn) {
    return (bool)$conn->query("CREATE TABLE IF NOT EXISTS admission_activity (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        submission_id INT NOT NULL,
        event_type VARCHAR(40) NOT NULL,
        message VARCHAR(2000) NOT NULL,
        actor_email VARCHAR(255) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_admission_activity_timeline (institution_id, submission_id, created_at),
        CONSTRAINT fk_admission_activity_submission FOREIGN KEY (submission_id) REFERENCES reg_submissions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
};
