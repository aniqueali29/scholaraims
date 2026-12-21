<?php
return static function (mysqli $conn): bool {
    if (!$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_enrollment_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    review_id BIGINT UNSIGNED NOT NULL,
    target_id INT NOT NULL,
    state ENUM('open','pending','approved','rejected') NOT NULL DEFAULT 'open',
    version INT UNSIGNED NOT NULL DEFAULT 0,
    decision ENUM('retain','reverse') NULL,
    evidence CHAR(64) NULL,
    requested_by INT NULL,
    decided_by INT NULL,
    history_json LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enrollment_review (institution_id,review_id),
    KEY ix_enrollment_state (institution_id,state,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL)) return false;
    // Carry forward unresolved corrections only when promotion already existed at publication.
    return (bool)$conn->query(<<<'SQL'
INSERT INTO exam_enrollment_reviews(institution_id,review_id,target_id,history_json)
SELECT DISTINCT r.institution_id,r.id,t.id,'[]'
FROM exam_release_reviews r
JOIN exam_publications p ON p.institution_id=r.institution_id AND p.id=r.publication_id AND p.cycle_id=r.cycle_id
JOIN exam_candidates e ON e.institution_id=r.institution_id AND e.id=r.candidate_id AND e.cycle_id=r.cycle_id
JOIN student_admission_status_history h ON h.institution_id=e.institution_id AND h.student_id=e.student_id
    AND h.admission_id=e.admission_id AND h.action_type='promote' AND h.created_at<=r.created_at
JOIN student_admissions t ON t.institution_id=e.institution_id AND t.student_id=e.student_id
    AND t.academic_session_id=h.new_session_id AND t.admission_type='promotion' AND t.status='active'
    AND t.legacy_import_key=CONCAT('promote:',e.student_id,':',h.new_session_id)
JOIN exam_publication_items i ON i.institution_id=r.institution_id AND i.cycle_id=r.cycle_id
    AND i.publication_id=p.id AND i.candidate_id=r.candidate_id
JOIN exam_publication_items b ON b.institution_id=i.institution_id AND b.cycle_id=i.cycle_id
    AND b.publication_id=p.previous_id AND b.candidate_id=i.candidate_id AND b.paper_id=i.paper_id
WHERE r.reviewed_at IS NULL AND p.state='published' AND b.held=0 AND i.held=0
    AND JSON_UNQUOTE(JSON_EXTRACT(b.snapshot_json,'$.score.status')) IN ('pass','grace')
    AND JSON_UNQUOTE(JSON_EXTRACT(i.snapshot_json,'$.score.status')) IN ('fail','fail_component')
    AND NOT EXISTS (SELECT 1 FROM exam_enrollment_reviews v WHERE v.institution_id=r.institution_id AND v.review_id=r.id)
SQL);
};
