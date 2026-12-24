<?php
return static function (mysqli $db): bool {
    foreach ([
        ['staff_report_schedules','definition_json','TEXT NULL'],
        ['staff_report_schedules','group_id','BIGINT UNSIGNED NULL'],
        ['staff_report_runs','report_title','VARCHAR(80) NULL']
    ] as [$table,$column,$definition]) {
        $stmt=$db->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        if (!$stmt || !$stmt->execute([$table,$column])) return false;
        if (!$stmt->get_result()->num_rows && !$db->query("ALTER TABLE $table ADD COLUMN $column $definition")) return false;
    }
    return $db->query("CREATE TABLE IF NOT EXISTS staff_report_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    name VARCHAR(60) NOT NULL,
    members_json TEXT NOT NULL,
    UNIQUE KEY uq_report_group (institution_id,user_id,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $db->query("CREATE TABLE IF NOT EXISTS staff_report_shares (
    institution_id INT NOT NULL,
    group_id BIGINT UNSIGNED NOT NULL,
    run_id BIGINT UNSIGNED NOT NULL,
    recipient_id INT NOT NULL,
    PRIMARY KEY (institution_id,recipient_id,run_id),
    INDEX ix_report_share_group (institution_id,group_id,recipient_id),
    FOREIGN KEY (run_id) REFERENCES staff_report_runs(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES staff_report_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
