<?php

return function(mysqli $conn): bool {
    $institutionIds = [];
    $result = $conn->query('SELECT id FROM institutions ORDER BY id');
    if (!$result) {
        throw new RuntimeException('m134 could not load institutions: ' . $conn->error);
    }
    while ($row = $result->fetch_assoc()) {
        $institutionIds[] = (int)$row['id'];
    }
    $result->free();

    $appendPayrollToRoles = $conn->prepare(
        "UPDATE roles
         SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',payroll')
         WHERE institution_id = ?
           AND permissions IS NOT NULL
           AND permissions <> ''
           AND permissions <> 'all'
           AND FIND_IN_SET('payroll', REPLACE(permissions, ' ', '')) = 0
           AND (
               FIND_IN_SET('finance', REPLACE(permissions, ' ', '')) > 0
               OR FIND_IN_SET('staff_management', REPLACE(permissions, ' ', '')) > 0
           )"
    );
    $appendPayrollToUsers = $conn->prepare(
        "UPDATE users
         SET permissions = CONCAT(TRIM(BOTH ',' FROM permissions), ',payroll')
         WHERE institution_id = ?
           AND permissions IS NOT NULL
           AND permissions <> ''
           AND permissions <> 'all'
           AND FIND_IN_SET('payroll', REPLACE(permissions, ' ', '')) = 0
           AND (
               FIND_IN_SET('finance', REPLACE(permissions, ' ', '')) > 0
               OR FIND_IN_SET('staff_management', REPLACE(permissions, ' ', '')) > 0
           )"
    );

    if (!$appendPayrollToRoles || !$appendPayrollToUsers) {
        throw new RuntimeException('m134 could not prepare payroll RBAC migration: ' . $conn->error);
    }

    foreach ($institutionIds as $institutionId) {
        $appendPayrollToRoles->bind_param('i', $institutionId);
        $appendPayrollToRoles->execute();
        $appendPayrollToUsers->bind_param('i', $institutionId);
        $appendPayrollToUsers->execute();
    }

    $appendPayrollToRoles->close();
    $appendPayrollToUsers->close();
    return true;
};
