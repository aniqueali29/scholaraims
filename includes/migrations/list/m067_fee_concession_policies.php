<?php
/**
 * Migration: m067_fee_concession_policies
 * Adds reusable plan-level concession rules so discounts are not personalized per invoice.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `fee_concession_policies` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `institution_id` INT(11) NOT NULL,
        `fee_plan_id` INT(11) NOT NULL,
        `name` VARCHAR(150) NOT NULL,
        `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
        `discount_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `discount_scope` ENUM('package','tuition') NOT NULL DEFAULT 'package',
        `payment_condition` ENUM('none','lump_sum') NOT NULL DEFAULT 'none',
        `academic_year_no` TINYINT UNSIGNED NULL,
        `session_id` INT NULL,
        `effective_from` DATE NULL,
        `effective_to` DATE NULL,
        `reason` VARCHAR(255) NOT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uk_fee_concession_policy_name` (`institution_id`, `fee_plan_id`, `name`),
        KEY `idx_fee_concession_policy_plan` (`fee_plan_id`),
        KEY `idx_fee_concession_policy_active` (`institution_id`, `is_active`),
        KEY `idx_fee_discount_policy_session` (`institution_id`, `session_id`, `is_active`, `effective_from`, `effective_to`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new Exception('Failed to create fee_concession_policies: ' . $conn->error);
    }

    return true;
};
