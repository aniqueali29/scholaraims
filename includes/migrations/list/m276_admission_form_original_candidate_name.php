<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM admission_form_vouchers LIKE 'candidate_name_at_issue'");
    if (!$column) throw new RuntimeException('m276 could not inspect admission form vouchers.');
    if (!$column->fetch_assoc() && !$conn->query('ALTER TABLE admission_form_vouchers ADD COLUMN candidate_name_at_issue VARCHAR(150) NULL AFTER candidate_name')) {
        throw new RuntimeException('m276 could not add the original candidate name.');
    }
    if (!$conn->query('UPDATE admission_form_vouchers SET candidate_name_at_issue = candidate_name WHERE candidate_name_at_issue IS NULL')) {
        throw new RuntimeException('m276 could not preserve issued candidate names.');
    }
    return true;
};
