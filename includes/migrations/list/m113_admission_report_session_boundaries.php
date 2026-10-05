<?php

return function(mysqli $conn): bool {
    $boundaries = [
        '2025-2026' => ['2025-07-01', '2026-06-30'],
        '2026-2027' => ['2026-07-01', '2027-06-30'],
    ];

    $stmt = $conn->prepare(
        "UPDATE academic_sessions
         SET start_date = COALESCE(start_date, ?),
             end_date = COALESCE(end_date, ?)
         WHERE institution_id = ?
           AND (name = ? OR session_name = ?)
           AND (start_date IS NULL OR end_date IS NULL)"
    );
    if (!$stmt) {
        throw new RuntimeException('m113 failed preparing session boundary update: ' . $conn->error);
    }

    $institutions = $conn->query(
        "SELECT DISTINCT institution_id
         FROM academic_sessions
         WHERE name IN ('2025-2026', '2026-2027')
            OR session_name IN ('2025-2026', '2026-2027')"
    );
    if (!$institutions) {
        throw new RuntimeException('m113 failed loading tenant sessions: ' . $conn->error);
    }

    while ($row = $institutions->fetch_assoc()) {
        $institutionId = (int)$row['institution_id'];
        foreach ($boundaries as $sessionName => [$startDate, $endDate]) {
            $stmt->bind_param('ssiss', $startDate, $endDate, $institutionId, $sessionName, $sessionName);
            if (!$stmt->execute()) {
                throw new RuntimeException('m113 failed updating tenant session boundaries: ' . $stmt->error);
            }
        }
    }
    $stmt->close();

    $invalid = $conn->query(
        "SELECT id
         FROM academic_sessions
         WHERE start_date IS NOT NULL
           AND end_date IS NOT NULL
           AND (name IN ('2025-2026', '2026-2027')
                OR session_name IN ('2025-2026', '2026-2027'))
           AND end_date < start_date
         LIMIT 1"
    );
    if (!$invalid) {
        throw new RuntimeException('m113 failed validating session boundaries: ' . $conn->error);
    }
    if ($invalid->num_rows > 0) {
        throw new RuntimeException('m113 found an academic session whose end date precedes its start date.');
    }

    return true;
};
