<?php
/**
 * Migration m206: Preserve superseded admission-form voucher identities.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `admission_form_voucher_reissues` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `voucher_id` int(10) unsigned NOT NULL,
        `old_voucher_no` varchar(50) NOT NULL,
        `new_voucher_no` varchar(50) NOT NULL,
        `old_token` varchar(64) NOT NULL,
        `new_token` varchar(64) NOT NULL,
        `old_due_date` date NOT NULL,
        `new_due_date` date NOT NULL,
        `reason` varchar(500) NOT NULL,
        `reissued_by_user_id` int(11) DEFAULT NULL,
        `reissued_by_email` varchar(255) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_afv_reissue_new_no` (`institution_id`,`new_voucher_no`),
        UNIQUE KEY `uq_afv_reissue_new_token` (`new_token`),
        KEY `idx_afv_reissue_voucher` (`institution_id`,`voucher_id`,`created_at`),
        KEY `idx_afv_reissue_old_no` (`institution_id`,`old_voucher_no`),
        KEY `idx_afv_reissue_old_token` (`old_token`),
        CONSTRAINT `fk_afv_reissue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_afv_reissue_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `admission_form_vouchers` (`id`) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m206 could not create admission_form_voucher_reissues: ' . $conn->error);
    }
    return true;
};
