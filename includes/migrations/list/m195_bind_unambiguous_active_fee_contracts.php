<?php
/** Bind legacy contracts when duplicate lifecycle history has exactly one active owner. */
return function(mysqli $conn): bool {
    if (!$conn->query("UPDATE student_fee_plan_assignments a
        JOIN (
            SELECT institution_id, student_id, academic_session_id,
                   MAX(CASE WHEN status = 'active' THEN id END) AS admission_id
            FROM student_admissions
            GROUP BY institution_id, student_id, academic_session_id
            HAVING SUM(status = 'active') = 1
        ) owner
          ON owner.institution_id = a.institution_id
         AND owner.student_id = a.student_id
         AND owner.academic_session_id = a.session_id
        SET a.admission_id = owner.admission_id
        WHERE a.admission_id IS NULL AND a.status = 'active'")) {
        throw new RuntimeException('m195 could not bind unambiguous active fee contracts: ' . $conn->error);
    }
    return true;
};
