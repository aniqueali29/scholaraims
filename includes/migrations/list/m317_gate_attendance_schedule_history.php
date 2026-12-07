<?php

return static function (mysqli $conn): bool {
    return $conn->query("CREATE TABLE IF NOT EXISTS attendance_gate_schedule_history (
    id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id int(11) NOT NULL,
    replaced_at_utc datetime NOT NULL,
    schedule_json longtext NOT NULL,
    KEY idx_gate_schedule_history (institution_id, replaced_at_utc, id),
    CONSTRAINT fk_gate_schedule_history_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")
        && $conn->query("CREATE TABLE IF NOT EXISTS holidays (
    id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id int(11) NOT NULL,
    holiday_date date NOT NULL,
    UNIQUE KEY uq_attendance_holiday (institution_id, holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
