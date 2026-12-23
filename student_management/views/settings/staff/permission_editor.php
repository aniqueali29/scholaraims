<?php
// Each host supplies only the grants that the current administrator may assign.
return static function (string $prefix, array $permission_categories, array $full_modules_list, array $selected = []): void {
    $available = array_flip(array_merge(...array_values($permission_categories)));
    $sections = [];
    $navigation = [];
    foreach (require __DIR__ . '/access_pages.php' as $group => $areas) {
        foreach ($areas as $area => $pages) {
            foreach ($pages as $page => $keys) {
                foreach (explode(' ', $keys) as $key) {
                    if (isset($available[$key])) {
                        $sections[$area][$page][] = $key;
                        unset($available[$key]);
                    }
                }
            }
            if (isset($sections[$area])) $navigation[$group][] = $area;
        }
    }
    // Preserve newly introduced grants until their page is mapped.
    if ($available) {
        $sections['Other']['Additional permissions'] = array_keys($available);
        $navigation['System & Settings'][] = 'Other';
    }
    $shortLabels = [
        'students' => 'Directory', 'student_identity_edit' => 'Edit identity',
        'student_photo_edit' => 'Update photos', 'homework_grade' => 'Grade',
        'homework_bulk_grade' => 'Bulk grade', 'class_schedule' => 'Schedule',
        'class_cancel' => 'Cancel classes', 'quiz_attempt_delete' => 'Remove attempts',
        'registration_design' => 'Edit steps and fields', 'registration_open' => 'Open or close registration',
        'registration_payment' => 'Configure payments', 'registration_reset' => 'Reset form',
        'admission_students' => 'Roster access', 'admission_locations' => 'Access',
        'issue_admission_form_voucher' => 'Issue form vouchers', 'delete_admission_form_voucher' => 'Delete form vouchers',
        'admission_collect_fees' => 'Collect fees', 'override_seat_capacity' => 'Override seat capacity',
        'admission_lifecycle' => 'Manage lifecycle', 'view_lifecycle_history' => 'View history',
        'admission_installment_terms' => 'Set installment terms', 'freeze_admission' => 'Freeze admission',
        'resume_admission' => 'Resume admission', 'cancel_admission' => 'Cancel admission',
        'dropout_student' => 'Mark dropout', 'readmit_student' => 'Readmit student',
        'transfer_student' => 'Transfer student', 'roll_correction' => 'Correct roll numbers',
        'issue_refund' => 'Issue admission refunds', 'paid_concession_correct' => 'Correct paid concessions',
        'fee_invoices' => 'Invoices and dashboard', 'fee_payment_collect' => 'Collect payments',
        'fee_payment_reverse' => 'Reverse payments', 'fee_payment_date_adjust' => 'Correct payment dates',
        'admission_form_payment_date_adjust' => 'Correct admission payment dates',
        'fee_collection_source_correct' => 'Correct collection sources', 'student_payment_lifecycle_view' => 'View payment history',
        'bank_reverse' => 'Reverse bank postings',
        'exam_students' => 'View roster', 'exam_students_manage' => 'Edit registration forms',
        'sbte_correction_request' => 'Request dispatch corrections', 'sbte_correction_review' => 'Review dispatch corrections',
        'exam_institution_wide' => 'Institution-wide exam access', 'academic_policy_view' => 'View policy versions',
        'academic_policy_edit' => 'Draft and submit policies', 'academic_policy_assign' => 'Manage assignments',
        'academic_policy_activate' => 'Review and stop pilots', 'exam_cycle_manage' => 'Manage cycles and schedules',
        'exam_roster_review' => 'Review and freeze rosters', 'exam_eligibility' => 'Record eligibility',
        'exam_permit_issue' => 'Manage exam permits', 'exam_hold_manage' => 'Place and release result holds',
        'exam_exception_approve' => 'Review and revoke exceptions', 'exam_marks_verify' => 'Verify or return marks',
        'exam_marks_enter' => 'Enter and submit marks', 'exam_publish' => 'Prepare and approve publication',
        'exam_audit_view' => 'View gazettes and revisions', 'exam_export' => 'Export gazettes',
        'exam_amend' => 'Submit corrections', 'exam_enrollment_approve' => 'Review enrollment decisions',
        'exam_policy_convert' => 'Convert legacy policies to drafts',
    ];
    $areaIcons = [
        'Academic' => 'school', 'Learning' => 'book', 'Attendance' => 'calendar-check',
        'Admissions & Lifecycle' => 'user-plus', 'Registration & Examinations' => 'clipboard-list',
        'Library' => 'books', 'Finance & Payroll' => 'wallet', 'Online Admissions' => 'world',
        'Communication' => 'messages', 'Administration & Security' => 'shield-lock', 'Dashboards' => 'layout-dashboard',
    ];
    $escapeAccess = static fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
?>
<div class="permission-editor" data-permission-editor>
    <div class="access-tools">
        <div class="access-search"><i class="ti ti-search" aria-hidden="true"></i><input type="search" class="form-control access-search-input" placeholder="Search all pages and actions" aria-label="Search all pages and actions"></div>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" data-permission-bulk data-checked="1">Select all</button>
        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-permission-bulk data-checked="0">Clear all</button>
    </div>
    <div class="access-layout">
        <nav aria-label="Permission sections">
            <?php $index = 0; foreach ($navigation as $group => $areas): ?>
            <div class="access-nav-group"><?= $escapeAccess($group) ?></div>
                <?php foreach ($areas as $area): ?>
                <button type="button" aria-controls="<?= $prefix ?>Group<?= $index ?>" data-area="<?= $index ?>"><i class="ti ti-<?= $areaIcons[$area] ?? 'folder' ?>" aria-hidden="true"></i><?= $escapeAccess($area) ?><small></small></button>
                <?php $index++; endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <select class="form-select" aria-label="Permission section" data-permission-section>
            <option value="" disabled>Searching all sections</option>
            <?php $index = 0; foreach ($navigation as $group => $areas): ?>
            <optgroup label="<?= $escapeAccess($group) ?>">
                <?php foreach ($areas as $area): ?>
                <option value="<?= $index ?>"><?= $escapeAccess($area) ?></option>
                <?php $index++; endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
        </select>
        <div class="access-list" tabindex="0" aria-label="Page permissions">
            <p data-permission-empty hidden>No matching permissions.</p>
            <?php $index = 0; foreach ($sections as $area => $pages): ?>
            <section id="<?= $prefix ?>Group<?= $index ?>" <?= $index++ ? 'hidden' : '' ?>>
                <div class="access-section-head">
                    <h6><?= $escapeAccess($area) ?></h6>
                    <button type="button" class="access-section-toggle"></button>
                </div>
                <?php foreach ($pages as $page => $keys): ?>
                <div class="access-page" role="group" aria-label="<?= $escapeAccess($page) ?>">
                    <span class="access-page-name"><?= $escapeAccess($page) ?></span>
                    <div>
                        <?php foreach ($keys as $key):
                            $description = $full_modules_list[$key];
                            $caption = $shortLabels[$key] ?? ($description === $page ? 'Access' :
                                preg_replace('/^(Bank Reconciliation|Fee Invoices|Emergency Receipt Book|Student Fee Structure|Security Center|Audit|Student Exit Authorizations) - | \(Action\)$/', '', $description));
                        ?>
                        <label title="<?= $escapeAccess($full_modules_list[$key]) ?>" for="<?= $prefix ?>_p_<?= $escapeAccess($key) ?>">
                            <input class="form-check-input access-perm<?= $prefix === 'edit_role' ? ' role-perm-cb' : '' ?>" <?= in_array($key, $selected, true) || in_array('all', $selected, true) ? 'checked' : '' ?> aria-description="<?= $escapeAccess($description) ?>" type="checkbox" name="permissions[]" value="<?= $escapeAccess($key) ?>" id="<?= $prefix ?>_p_<?= $escapeAccess($key) ?>">
                            <?= $escapeAccess($caption) ?>
                        </label>
                        <?php endforeach; ?>
                        <?php if (in_array('admission_students', $keys, true) && in_array('student_identity_edit', $sections['Academic']['Students'] ?? [], true)): ?>
                        <small class="text-muted px-2" style="grid-column: 1 / -1">
                            <span data-identity-status></span>
                            <button type="button" class="btn btn-link btn-sm p-0" data-identity-settings>Academic → Students → Edit identity</button>
                        </small>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </section>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php
};
