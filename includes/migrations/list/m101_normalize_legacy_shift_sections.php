<?php
/**
 * Migration: m101_normalize_legacy_shift_sections
 * Repairs legacy rows where shift codes were stored in section columns.
 */

return function(mysqli $conn): bool {
    $shiftLike = "
        UPPER(
            REPLACE(
                REPLACE(
                    REPLACE(TRIM(COALESCE(%s, '')), ' ', ''),
                '-', ''),
            '_', '')
        ) IN ('M', 'E', 'W', 'MORNING', 'EVENING', 'WEEKEND', 'SECM', 'SECE', 'SECW')
    ";

    $admissionShiftLike = sprintf($shiftLike, 'sa.section');
    $studentShiftLike = sprintf($shiftLike, 's.section');

    $queries = [
        "
            UPDATE student_admissions sa
            SET sa.section = 'A'
            WHERE (
                    TRIM(COALESCE(sa.section, '')) = ''
                    OR {$admissionShiftLike}
                )
              AND EXISTS (
                    SELECT 1
                    FROM academic_class_sections acs_a
                    WHERE acs_a.institution_id = sa.institution_id
                      AND acs_a.class_name = sa.class_name
                      AND acs_a.section = 'A'
                      AND acs_a.is_active = 1
                )
              AND NOT EXISTS (
                    SELECT 1
                    FROM academic_class_sections acs_keep
                    WHERE acs_keep.institution_id = sa.institution_id
                      AND acs_keep.class_name = sa.class_name
                      AND acs_keep.is_active = 1
                      AND UPPER(TRIM(acs_keep.section)) = UPPER(TRIM(COALESCE(sa.section, '')))
                )
        ",
        "
            UPDATE students s
            SET s.section = 'A'
            WHERE (
                    TRIM(COALESCE(s.section, '')) = ''
                    OR {$studentShiftLike}
                )
              AND EXISTS (
                    SELECT 1
                    FROM academic_class_sections acs_a
                    WHERE acs_a.institution_id = s.institution_id
                      AND acs_a.class_name = s.class_name
                      AND acs_a.section = 'A'
                      AND acs_a.is_active = 1
                )
              AND NOT EXISTS (
                    SELECT 1
                    FROM academic_class_sections acs_keep
                    WHERE acs_keep.institution_id = s.institution_id
                      AND acs_keep.class_name = s.class_name
                      AND acs_keep.is_active = 1
                      AND UPPER(TRIM(acs_keep.section)) = UPPER(TRIM(COALESCE(s.section, '')))
                )
        ",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log('Migration m101 Error normalizing legacy shift sections: ' . $conn->error);
            return false;
        }
    }

    return true;
};
