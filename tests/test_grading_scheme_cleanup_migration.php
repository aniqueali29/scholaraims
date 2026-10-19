<?php

$source = file_get_contents(__DIR__ . '/../includes/migrations/list/m230_remove_jpi_demo_grading_schemes.php');
if ($source === false) {
    throw new RuntimeException('Could not read m230 grading-scheme cleanup migration.');
}

$checks = [
    "institution is explicitly scoped" => str_contains($source, "Jinnah Polytechnic Institute"),
    "all six confirmed names are present" => str_contains($source, "Verification Test Scheme")
        && substr_count($source, "Grading Scheme ") === 5,
    "exact six-row set is required" => str_contains($source, "HAVING COUNT(*) = 6 AND COUNT(DISTINCT s.name) = 6"),
    "delete remains tenant scoped" => str_contains($source, "WHERE institution_id = ? AND name IN"),
    "unexpected delete count fails closed" => str_contains($source, 'if ($deleted !== 6)'),
    "cleanup is transactional" => str_contains($source, '$conn->begin_transaction()')
        && str_contains($source, '$conn->rollback()')
        && str_contains($source, '$conn->commit()'),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        throw new RuntimeException("Failed: {$label}");
    }
}

echo "Grading scheme cleanup migration checks passed.\n";
