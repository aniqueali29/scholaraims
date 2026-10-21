<?php

/**
 * Backdate every existing 2026-2027 first-year invoice issue date by seven
 * days from its immutable creation timestamp. Re-running is idempotent.
 */
return function(mysqli $conn): bool {
    if (!$conn->begin_transaction()) {
        return false;
    }

    try {
        $sql = "UPDATE fee_invoices fi
            JOIN students s
              ON s.id = fi.student_id
             AND s.institution_id = fi.institution_id
            JOIN academic_sessions ses
              ON ses.id = fi.session_id
             AND ses.institution_id = fi.institution_id
            LEFT JOIN academic_classes ac
              ON ac.id = s.academic_class_id
             AND ac.institution_id = s.institution_id
            SET fi.issued_at = DATE_SUB(fi.created_at, INTERVAL 7 DAY)
            WHERE COALESCE(NULLIF(ses.session_name, ''), ses.name) IN ('2026-2027', '2026–2027')
              AND (
                    fi.academic_year_no = 1
                 OR ac.academic_year_no = 1
                 OR LOWER(TRIM(s.class_name)) IN ('1st year', 'first year', '1st')
              )
              AND NOT (fi.issued_at <=> DATE_SUB(fi.created_at, INTERVAL 7 DAY))";

        if (!$conn->query($sql)) {
            throw new RuntimeException('Unable to backdate first-year invoice issue dates: ' . $conn->error);
        }

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit the invoice issue-date correction.');
        }
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('m234 invoice issue-date correction failed: ' . $e->getMessage());
        return false;
    }
};
