<?php
declare(strict_types=1);

// Check All used to store 145 explicit slugs. Freeze that catalog so later
// releases cannot change who qualifies. Never infer full access at login:
// an administrator may deliberately revoke this one grant after the upgrade.
return static function (mysqli $conn): bool {
    // SHA-256 of the sorted, comma-separated pre-exam_institution_wide MODULES keys.
    $previous = 'b374702ebf3375ae76b73e2dd497cebfc9bbfb53283d53a87d37e39c70c712ee';
    foreach (['roles'=>'role_slug', 'users'=>'role'] as $table=>$role) {
        $rows = $conn->prepare("SELECT p.id,p.institution_id,p.permissions FROM $table p
            JOIN institutions i ON i.id=p.institution_id
            WHERE p.institution_id > 0 AND LOWER(TRIM(p.$role)) NOT IN ('student','')
              AND p.permissions LIKE '%academic_policy_assign%' AND p.permissions NOT LIKE '%exam_institution_wide%'");
        $update = $conn->prepare("UPDATE $table SET permissions=CONCAT(permissions,',exam_institution_wide')
            WHERE institution_id=? AND id=? AND BINARY permissions=?");
        if (!$rows || !$update || !$rows->execute()) return false;
        $result = $rows->get_result();
        if (!$result) return false;
        while ($row = $result->fetch_assoc()) {
            $keys = array_unique(array_map('trim', explode(',', $row['permissions'])));
            sort($keys, SORT_STRING);
            if (hash('sha256', implode(',', $keys)) !== $previous) continue;
            $update->bind_param('iis', $row['institution_id'], $row['id'], $row['permissions']);
            if (!$update->execute()) return false;
        }
    }
    return true;
};
