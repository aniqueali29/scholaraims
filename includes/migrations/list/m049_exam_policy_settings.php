<?php
/**
 * Add configurable board exam policies and admit-card clearance rules.
 */
return function(mysqli $conn): bool {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `exam_policies` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(120) NOT NULL DEFAULT 'Default Exam Policy',
            `board_label` VARCHAR(120) NOT NULL DEFAULT 'Examination Board',
            `result_label` VARCHAR(80) NOT NULL DEFAULT 'Result',
            `pass_percentage` DECIMAL(5,2) NOT NULL DEFAULT 40.00,
            `grace_marks_limit` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            `is_default` TINYINT(1) NOT NULL DEFAULT 1,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_exam_policies_inst_default` (`institution_id`, `is_default`, `is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `exam_policy_components` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `policy_id` INT UNSIGNED NOT NULL,
            `institution_id` INT UNSIGNED NOT NULL,
            `component_key` VARCHAR(40) NOT NULL,
            `label` VARCHAR(100) NOT NULL,
            `weight_percentage` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `max_marks` DECIMAL(8,2) NOT NULL DEFAULT 100.00,
            `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_exam_policy_component` (`policy_id`, `component_key`),
            KEY `idx_exam_components_inst_policy` (`institution_id`, `policy_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `admit_card_clearance_rules` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT UNSIGNED NOT NULL,
            `policy_id` INT UNSIGNED NULL,
            `rule_group` VARCHAR(80) NOT NULL DEFAULT 'default',
            `fee_head_label` VARCHAR(120) NOT NULL,
            `fee_plan_item_id` INT UNSIGNED NULL,
            `required_status` ENUM('paid','not_overdue','zero_balance') NOT NULL DEFAULT 'zero_balance',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_admit_rules_inst_policy` (`institution_id`, `policy_id`, `is_active`),
            KEY `idx_admit_rules_fee_item` (`fee_plan_item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update exam policy settings: ' . $conn->error);
        }
    }

    return true;
};
