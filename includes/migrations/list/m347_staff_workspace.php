<?php
return static function (mysqli $conn): bool {
    return $conn->query("CREATE TABLE IF NOT EXISTS staff_workspace_preferences (
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    preference_key VARCHAR(48) NOT NULL,
    value_json MEDIUMTEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (institution_id,user_id,preference_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $conn->query("CREATE TABLE IF NOT EXISTS staff_transfer_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    direction ENUM('import','export') NOT NULL,
    label VARCHAR(100) NOT NULL,
    state ENUM('running','completed','failed','generated','requested','partial') NOT NULL,
    created_utc DATETIME NOT NULL,
    updated_utc DATETIME NOT NULL,
    INDEX ix_staff_tasks (institution_id,user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
