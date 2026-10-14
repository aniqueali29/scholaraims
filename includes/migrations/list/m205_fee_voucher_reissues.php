<?php
/**
 * Migration m205: Preserve the audit trail when an unpaid fee voucher is reissued.
 */
return function(mysqli $conn): bool {
    $sql = "CREATE TABLE IF NOT EXISTS `fee_voucher_reissues` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `institution_id` int(11) NOT NULL,
        `invoice_id` int(11) NOT NULL,
        `student_id` int(11) NOT NULL,
        `old_consumer_number` varchar(50) DEFAULT NULL,
        `new_consumer_number` varchar(50) NOT NULL,
        `old_token` varchar(64) DEFAULT NULL,
        `new_token` varchar(64) NOT NULL,
        `old_due_date` date NOT NULL,
        `new_due_date` date NOT NULL,
        `reason` varchar(500) NOT NULL,
        `reissued_by_user_id` int(11) DEFAULT NULL,
        `reissued_by_email` varchar(255) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_fee_voucher_reissue_new_ref` (`institution_id`,`new_consumer_number`),
        UNIQUE KEY `uq_fee_voucher_reissue_new_token` (`new_token`),
        KEY `idx_fee_voucher_reissue_invoice` (`institution_id`,`invoice_id`,`created_at`),
        KEY `idx_fee_voucher_reissue_student` (`institution_id`,`student_id`),
        KEY `idx_fee_voucher_reissue_old_ref` (`institution_id`,`old_consumer_number`),
        KEY `idx_fee_voucher_reissue_old_token` (`old_token`),
        CONSTRAINT `fk_fee_voucher_reissue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_fee_voucher_reissue_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT,
        CONSTRAINT `fk_fee_voucher_reissue_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        throw new RuntimeException('m205 could not create fee_voucher_reissues: ' . $conn->error);
    }
    return true;
};
