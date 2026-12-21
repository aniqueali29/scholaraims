<?php
declare(strict_types=1);

// Only the exact previous full set qualifies. Preserve null inheritance, partial grants and explicit denial.
return static function (mysqli $conn): bool {
    // SHA-256 of the sorted, comma-separated pre-action-split MODULES keys.
    $previous = '091e23853c3ec2c38e87b08456d4bec06d479bbfea816bb703cc5b904d50ba5a';
    $suffix = ',' . implode(',', [
        'scanner_institution_wide', 'student_identity_edit', 'student_photo_edit', 'sbte_forward',
        'roll_correction', 'paid_concession_correct', 'staff_create', 'staff_edit',
        'staff_access', 'staff_status_manage', 'staff_reset', 'staff_delete',
        'payroll_config', 'payroll_statutory', 'payroll_adjust', 'payroll_loans',
        'payroll_recover', 'payroll_run', 'payroll_finalize', 'payroll_letters',
        'payroll_advances', 'payroll_settle', 'payroll_print', 'payroll_export',
        'email_worker', 'email_retry', 'email_bulk_retry', 'email_cancel',
        'class_schedule', 'class_cancel', 'class_catalog', 'subject_catalog_manage',
        'homework_grade', 'homework_bulk_grade', 'quiz_attempt_delete', 'vendor_manage',
        'vendor_remove', 'expense_write', 'expense_remove', 'expense_post',
        'daybook_config', 'daybook_post', 'bank_reverse', 'registration_design',
        'registration_open', 'registration_payment', 'registration_reset', 'library_maintain',
        'library_bulk', 'library_circulate', 'library_damage', 'announcement_write',
        'announcement_remove',
    ]);
    foreach (['roles'=>'role_slug', 'users'=>'role'] as $table=>$role) {
        $rows = $conn->prepare("SELECT p.id,p.institution_id,p.permissions FROM $table p
            JOIN institutions i ON i.id=p.institution_id
            WHERE p.institution_id > 0 AND LOWER(TRIM(p.$role)) NOT IN ('student','')
              AND p.permissions LIKE '%academic_policy_assign%' AND p.permissions NOT LIKE '%scanner_institution_wide%'");
        $update = $conn->prepare("UPDATE $table SET permissions=CONCAT(permissions,?)
            WHERE institution_id=? AND id=? AND BINARY permissions=?");
        if (!$rows || !$update || !$rows->execute()) return false;
        $result = $rows->get_result();
        if (!$result) return false;
        while ($row = $result->fetch_assoc()) {
            $keys = array_unique(array_map('trim', explode(',', $row['permissions'])));
            sort($keys, SORT_STRING);
            if (hash('sha256', implode(',', $keys)) !== $previous) continue;
            $update->bind_param('siis', $suffix, $row['institution_id'], $row['id'], $row['permissions']);
            if (!$update->execute()) return false;
        }
    }
    return true;
};
