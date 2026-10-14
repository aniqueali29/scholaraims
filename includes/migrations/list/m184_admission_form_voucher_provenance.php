<?php
/**
 * Migration m184: Admission Form Voucher Provenance, Historical Tracking, and Tenant Uniqueness
 *
 * Implements:
 * - Provenance columns on admission_form_vouchers:
 *   legacy_source, legacy_record_no, legacy_form_no, source_cohort, is_historical, fee_verified
 * - Unique index on (institution_id, legacy_source, legacy_record_no) to guarantee deterministic idempotency
 * - Lookup index on (institution_id, legacy_form_no) and (institution_id, is_historical)
 * - Provenance backfill for the 25 previously imported FoxPro vouchers in institution 1
 */

return function(mysqli $conn): bool {
    // 1. Add columns to admission_form_vouchers if they do not exist
    $columns = [
        'legacy_source'   => "VARCHAR(100) NULL DEFAULT NULL AFTER notes",
        'legacy_record_no' => "INT(11) NULL DEFAULT NULL AFTER legacy_source",
        'legacy_form_no'  => "VARCHAR(50) NULL DEFAULT NULL AFTER legacy_record_no",
        'source_cohort'   => "VARCHAR(20) NULL DEFAULT NULL AFTER legacy_form_no",
        'is_historical'   => "TINYINT(1) NOT NULL DEFAULT 0 AFTER source_cohort",
        'fee_verified'    => "TINYINT(1) NOT NULL DEFAULT 0 AFTER is_historical",
    ];

    foreach ($columns as $colName => $colDef) {
        $check = $conn->query("SHOW COLUMNS FROM admission_form_vouchers LIKE '{$colName}'");
        if ($check && $check->num_rows === 0) {
            if (!$conn->query("ALTER TABLE admission_form_vouchers ADD COLUMN {$colName} {$colDef}")) {
                throw new RuntimeException("m184 could not add column {$colName}: " . $conn->error);
            }
        }
    }

    // 2. Add unique index on (institution_id, legacy_source, legacy_record_no)
    $idxCheck = $conn->query("SHOW INDEX FROM admission_form_vouchers WHERE Key_name = 'uniq_afv_inst_legacy'");
    if (!$idxCheck || $idxCheck->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admission_form_vouchers ADD UNIQUE KEY uniq_afv_inst_legacy (institution_id, legacy_source, legacy_record_no)")) {
            throw new RuntimeException("m184 could not add unique index uniq_afv_inst_legacy: " . $conn->error);
        }
    }

    // 3. Add lookup index on (institution_id, legacy_form_no)
    $idxFormCheck = $conn->query("SHOW INDEX FROM admission_form_vouchers WHERE Key_name = 'idx_afv_legacy_form_no'");
    if (!$idxFormCheck || $idxFormCheck->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admission_form_vouchers ADD KEY idx_afv_legacy_form_no (institution_id, legacy_form_no)")) {
            throw new RuntimeException("m184 could not add index idx_afv_legacy_form_no: " . $conn->error);
        }
    }

    // 4. Add index on (institution_id, is_historical)
    $idxHistCheck = $conn->query("SHOW INDEX FROM admission_form_vouchers WHERE Key_name = 'idx_afv_is_historical'");
    if (!$idxHistCheck || $idxHistCheck->num_rows === 0) {
        if (!$conn->query("ALTER TABLE admission_form_vouchers ADD KEY idx_afv_is_historical (institution_id, is_historical)")) {
            throw new RuntimeException("m184 could not add index idx_afv_is_historical: " . $conn->error);
        }
    }

    // 5. Backfill provenance for existing legacy vouchers linked to legacy admissions
    $updateSql = "
        UPDATE admission_form_vouchers v
        INNER JOIN student_admissions sa
           ON sa.student_id = v.student_id
          AND sa.institution_id = v.institution_id
        LEFT JOIN academic_sessions sess
           ON sess.id = sa.academic_session_id
          AND sess.institution_id = sa.institution_id
        SET v.legacy_source = sa.legacy_source,
            v.legacy_record_no = sa.legacy_record_no,
            v.legacy_form_no = CASE
                WHEN v.legacy_form_no IS NOT NULL AND v.legacy_form_no <> '' THEN v.legacy_form_no
                WHEN v.voucher_no LIKE '%-%-%' THEN SUBSTRING_INDEX(v.voucher_no, '-', 2)
                ELSE v.voucher_no
            END,
            v.source_cohort = COALESCE(v.source_cohort, SUBSTRING(sess.session_name, 1, 4)),
            v.is_historical = 1,
            v.fee_verified = 0
        WHERE v.created_by = 'FoxPro Migration'
          AND v.legacy_source IS NULL
          AND sa.legacy_source IS NOT NULL
          AND sa.legacy_record_no IS NOT NULL
    ";
    if (!$conn->query($updateSql)) {
        throw new RuntimeException("m184 failed to backfill existing FoxPro vouchers provenance: " . $conn->error);
    }

    // 6. Ensure existing non-historical paid vouchers created within ScholarAIMS have fee_verified = 1
    $verifyPortalSql = "
        UPDATE admission_form_vouchers
        SET fee_verified = 1
        WHERE is_historical = 0
          AND status = 'paid'
          AND fee_verified = 0
    ";
    if (!$conn->query($verifyPortalSql)) {
        throw new RuntimeException("m184 failed to mark portal vouchers as fee_verified: " . $conn->error);
    }

    return true;
};
