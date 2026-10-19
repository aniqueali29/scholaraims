<?php

/** Remove the six confirmed demo grading schemes from Jinnah Polytechnic Institute. */
return function(mysqli $conn): bool {
    $institutionName = 'Jinnah Polytechnic Institute';
    $schemeNames = [
        'Verification Test Scheme',
        'Grading Scheme 2',
        'Grading Scheme 3',
        'Grading Scheme 4',
        'Grading Scheme 5',
        'Grading Scheme 6',
    ];
    $placeholders = implode(',', array_fill(0, count($schemeNames), '?'));

    $find = $conn->prepare("SELECT i.id
        FROM institutions i
        JOIN grading_schemes s ON s.institution_id = i.id
        WHERE i.institution_name = ? AND s.name IN ({$placeholders})
        GROUP BY i.id
        HAVING COUNT(*) = 6 AND COUNT(DISTINCT s.name) = 6");
    if (!$find) {
        throw new RuntimeException('m230 could not prepare the demo grading-scheme lookup: ' . $conn->error);
    }
    $lookupParams = array_merge([$institutionName], $schemeNames);
    $find->bind_param(str_repeat('s', count($lookupParams)), ...$lookupParams);
    if (!$find->execute()) {
        $error = $find->error;
        $find->close();
        throw new RuntimeException('m230 could not inspect demo grading schemes: ' . $error);
    }
    $institutions = $find->get_result()->fetch_all(MYSQLI_ASSOC);
    $find->close();

    // Fresh installations and databases without this exact demo set are untouched.
    if ($institutions === []) {
        return true;
    }
    if (count($institutions) !== 1) {
        throw new RuntimeException('m230 found the exact demo grading-scheme set in more than one institution.');
    }

    $institutionId = (int)$institutions[0]['id'];
    $conn->begin_transaction();
    try {
        $delete = $conn->prepare("DELETE FROM grading_schemes
            WHERE institution_id = ? AND name IN ({$placeholders})");
        if (!$delete) {
            throw new RuntimeException('Could not prepare the tenant-scoped grading-scheme cleanup: ' . $conn->error);
        }
        $deleteParams = array_merge([$institutionId], $schemeNames);
        $delete->bind_param('i' . str_repeat('s', count($schemeNames)), ...$deleteParams);
        if (!$delete->execute()) {
            $error = $delete->error;
            $delete->close();
            throw new RuntimeException('Could not delete the confirmed demo grading schemes: ' . $error);
        }
        $deleted = $delete->affected_rows;
        $delete->close();
        if ($deleted !== 6) {
            throw new RuntimeException("Expected to delete 6 demo grading schemes; deleted {$deleted}.");
        }
        if (!$conn->commit()) {
            throw new RuntimeException('Could not commit the demo grading-scheme cleanup: ' . $conn->error);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return true;
};
