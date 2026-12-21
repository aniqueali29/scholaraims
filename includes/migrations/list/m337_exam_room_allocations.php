<?php
return static function(mysqli $conn): bool {
    $sql=<<<'SQL'
CREATE TABLE IF NOT EXISTS exam_slot_rooms (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    room VARCHAR(50) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,slot_id,position_no),
    UNIQUE KEY uq_exam_slot_room (institution_id,slot_id,room),
    KEY ix_exam_room_booking (institution_id,room,slot_id),
    CONSTRAINT fk_room_slot FOREIGN KEY (slot_id) REFERENCES exam_schedule_slots(id) ON DELETE CASCADE,
    CHECK (capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_slot_duties (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    staff_id INT NOT NULL,
    PRIMARY KEY (institution_id,slot_id,staff_id),
    KEY ix_exam_duty_booking (institution_id,staff_id,slot_id),
    CONSTRAINT fk_duty_room FOREIGN KEY (institution_id,slot_id,position_no)
        REFERENCES exam_slot_rooms(institution_id,slot_id,position_no) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_slot_seats (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    seat_no INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,slot_id,candidate_id),
    UNIQUE KEY uq_exam_room_seat (institution_id,slot_id,position_no,seat_no),
    CONSTRAINT fk_seat_room FOREIGN KEY (institution_id,slot_id,position_no)
        REFERENCES exam_slot_rooms(institution_id,slot_id,position_no) ON DELETE CASCADE,
    CHECK (seat_no>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO exam_slot_rooms (institution_id,slot_id,position_no,room,capacity)
SELECT s.institution_id,s.id,1,s.room,s.capacity FROM exam_schedule_slots s
WHERE NOT EXISTS (SELECT 1 FROM exam_slot_rooms r WHERE r.institution_id=s.institution_id AND r.slot_id=s.id);

INSERT INTO exam_slot_duties (institution_id,slot_id,position_no,staff_id)
SELECT s.institution_id,s.id,1,s.invigilator_id FROM exam_schedule_slots s
WHERE NOT EXISTS (SELECT 1 FROM exam_slot_duties d WHERE d.institution_id=s.institution_id AND d.slot_id=s.id);

INSERT INTO exam_slot_seats (institution_id,slot_id,position_no,seat_no,candidate_id)
SELECT s.institution_id,s.id,1,ROW_NUMBER() OVER (PARTITION BY s.institution_id,s.id ORDER BY r.candidate_id),r.candidate_id
FROM exam_schedule_slots s JOIN exam_paper_roster r ON r.institution_id=s.institution_id AND r.paper_id=s.active_paper
WHERE NOT EXISTS (SELECT 1 FROM exam_slot_seats a WHERE a.institution_id=s.institution_id AND a.slot_id=s.id);
SQL;
    foreach (explode(';',trim($sql)) as $statement) {
        if (trim($statement)!=='' && !$conn->query($statement)) return false;
    }
    return true;
};
