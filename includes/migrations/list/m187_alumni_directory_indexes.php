<?php

return function (mysqli $conn): bool {
    $indexes = [
        ['student_admission_status_history', 'idx_sash_inst_action_date_student', '(`institution_id`,`action_type`,`effective_date`,`student_id`)'],
        ['student_admissions', 'idx_sa_inst_status_tech_session_student', '(`institution_id`,`status`,`technology_id`,`academic_session_id`,`student_id`)'],
        ['student_promotion_history', 'idx_sph_inst_student_action_date', '(`institution_id`,`student_id`,`action_type`,`promotion_date`)'],
    ];
    foreach ($indexes as [$table, $name, $columns]) {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $stmt->bind_param('ss', $table, $name);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$columns}")) {
            throw new RuntimeException("m187 failed adding {$name}: " . $conn->error);
        }
    }
    return true;
};
