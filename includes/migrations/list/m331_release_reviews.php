<?php
return static function (mysqli $conn): bool {
    return (bool)$conn->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_release_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    resolution VARCHAR(500) NULL,
    UNIQUE KEY uq_release_review (institution_id,cycle_id,publication_id,candidate_id),
    CONSTRAINT fk_release_review_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_release_review_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
};
