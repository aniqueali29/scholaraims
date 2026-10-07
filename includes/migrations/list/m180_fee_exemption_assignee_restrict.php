<?php

return function(mysqli $conn): bool {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'fee_exemption_assignees'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return true;
    }

    $stmt = $conn->prepare(
        "SELECT kcu.CONSTRAINT_NAME, rc.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE kcu
         JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
           ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
          AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
          AND rc.TABLE_NAME = kcu.TABLE_NAME
         WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
           AND kcu.TABLE_NAME = 'fee_exemption_assignees'
           AND kcu.COLUMN_NAME = 'approver_user_id'
           AND kcu.REFERENCED_TABLE_NAME = 'users'"
    );
    if (!$stmt || !$stmt->execute()) {
        throw new RuntimeException('m180 could not inspect fee_exemption_assignees approver reference: ' . $conn->error);
    }
    $references = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $alreadyRestricted = false;
    foreach ($references as $reference) {
        if (in_array(strtoupper((string)$reference['DELETE_RULE']), ['RESTRICT', 'NO ACTION'], true)) {
            $alreadyRestricted = true;
            continue;
        }
        $name = str_replace('`', '``', (string)$reference['CONSTRAINT_NAME']);
        if (!$conn->query("ALTER TABLE `fee_exemption_assignees` DROP FOREIGN KEY `{$name}`")) {
            throw new RuntimeException('m180 could not drop cascading approver foreign key: ' . $conn->error);
        }
    }

    if (!$alreadyRestricted) {
        if (!$conn->query("ALTER TABLE `fee_exemption_assignees`
            ADD CONSTRAINT `fk_fee_exemption_assignee_approver`
            FOREIGN KEY (`approver_user_id`) REFERENCES `users` (`id`)
            ON DELETE RESTRICT")) {
            throw new RuntimeException('m180 could not add restricted approver foreign key: ' . $conn->error);
        }
    }

    return true;
};
