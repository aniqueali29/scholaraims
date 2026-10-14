<?php

return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `student_fee_plan_assignments` LIKE 'financial_purpose'");
    if (!$column) throw new RuntimeException('m197 could not inspect assignment financial purpose: ' . $conn->error);
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD COLUMN `financial_purpose` ENUM('admission','tuition','other') NOT NULL DEFAULT 'other' AFTER `fee_plan_id`")) {
        throw new RuntimeException('m197 could not add assignment financial purpose: ' . $conn->error);
    }

    if (!$conn->query("UPDATE student_fee_plan_assignments a
        JOIN fee_plans fp ON fp.id = a.fee_plan_id AND fp.institution_id = a.institution_id
        SET a.financial_purpose = CASE
            WHEN fp.plan_type = 'admission' THEN 'admission'
            WHEN fp.plan_type IN ('tuition','monthly','scholarship') THEN 'tuition'
            ELSE 'other'
        END")) {
        throw new RuntimeException('m197 could not backfill assignment financial purpose: ' . $conn->error);
    }

    return true;
};
