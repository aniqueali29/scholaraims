<?php

/** Track system-generated assessment events so source modules can maintain them safely. */
return function(mysqli $conn): bool {
    $columns = [];
    $result = $conn->query("SHOW COLUMNS FROM assessment_events");
    while ($row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }

    if (!isset($columns['source_type'])) {
        if (!$conn->query("ALTER TABLE assessment_events ADD COLUMN source_type VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER created_by")) {
            throw new RuntimeException('m231 could not add assessment_events.source_type: ' . $conn->error);
        }
    }
    if (!isset($columns['source_id'])) {
        if (!$conn->query("ALTER TABLE assessment_events ADD COLUMN source_id INT NULL AFTER source_type")) {
            throw new RuntimeException('m231 could not add assessment_events.source_id: ' . $conn->error);
        }
    }

    $index = $conn->query("SHOW INDEX FROM assessment_events WHERE Key_name = 'uniq_assessment_event_source'");
    if ($index->num_rows === 0) {
        if (!$conn->query("ALTER TABLE assessment_events ADD UNIQUE KEY uniq_assessment_event_source (institution_id, source_type, source_id)")) {
            throw new RuntimeException('m231 could not add the assessment-event source identity: ' . $conn->error);
        }
    }

    return true;
};
