<?php

$table = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
$script = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$service = file_get_contents(__DIR__ . '/../includes/StudentService.php');
$filters = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');

$checks = [
    str_contains($table, 'class="students-table-toolbar"'),
    str_contains($table, 'id="selectAllTable"'),
    str_contains($table, '<span>Roll No.</span>'),
    str_contains($table, '<span>Status</span>'),
    str_contains($table, '<span>Session</span>'),
    str_contains($table, '<span>Contact</span>'),
    str_contains($table, "'details_missing'"),
    str_contains($table, '<span>Missing Details</span>'),
    str_contains($table, "' has-missing-details'"),
    str_contains($table, "' has-awaiting-payment'"),
    str_contains($table, '<span>Payment Due</span>'),
    str_contains($table, '<span>Hold Until</span>'),
    str_contains($table, 'missing-detail-pill is-critical'),
    str_contains($table, 'missing-detail-pill is-warning'),
    str_contains($table, 'missing-detail-pill is-complete'),
    str_contains($table, 'student-shift-icon'),
    str_contains($table, 'student-class-line'),
    str_contains($table, 'student-shift-line'),
    str_contains($table, 'fa-book-open student-class-icon'),
    str_contains($table, 'fa-users student-section-icon'),
    str_contains($table, 'fa-award student-concession-icon'),
    str_contains($table, "'Exempted'      => 'EX - Exempted'"),
    str_contains($table, "'fa-moon' : 'fa-sun'"),
    str_contains($table, 'class="student-demographics"'),
    str_contains($table, 'class="student-session-cell"'),
    str_contains($table, 'class="student-contact-cell"'),
    str_contains($table, 'class="student-payment-due-cell"'),
    str_contains($table, 'student-hold-until-cell'),
    str_contains($table, 'student-transferred-roll-badge'),
    str_contains($table, '<span>COT:'),
    str_contains($table, '<span>COS:'),
    str_contains($service, "'transfer_technology', 'technology_transfer_from_roll'"),
    str_contains($service, "'transfer_shift', 'shift_transfer_from_roll'"),
    str_contains($styles, 'grid-template-columns: 28px 44px'),
    str_contains($styles, '.student-results-wrap.is-list-view .students-pagination-wrap'),
    str_contains($table, 'class="students-page-size"'),
    str_contains($table, 'id="studentLimitFilter"'),
    !str_contains($filters, 'id="studentLimitFilter"'),
    str_contains($table, 'students-pagination-gap'),
    str_contains($table, '<?php if ($students_total_pages > 1): ?>')
        && strpos($table, '<?php if ($students_total_pages > 1): ?>') < strpos($table, 'class="students-pagination-wrap'),
    !str_contains($table, 'id="studentTableBulkActions"'),
    !str_contains($table, 'class="students-table-tool dropdown-toggle"'),
    str_contains($styles, 'white-space: nowrap;'),
    str_contains($styles, '.students-page-size {'),
    str_contains($styles, '#studentsGrid.student-list-view .student-missing-details-cell'),
    str_contains($styles, '.student-results-wrap.is-list-view.has-missing-details .students-list-header'),
    str_contains($styles, '.student-results-wrap.is-list-view.has-awaiting-payment .students-list-header'),
    str_contains($styles, '.student-results-wrap.is-list-view.has-sbte-columns {') && str_contains($styles, 'overflow-x: auto;'),
    str_contains($styles, '#studentsGrid.student-list-view .student-payment-due-cell'),
    str_contains($styles, '.student-status-cell .student-transferred-roll-badge'),
    str_contains($styles, 'overflow-wrap: anywhere;'),
    str_contains($styles, 'minmax(0, 1.45fr)'),
    str_contains($styles, '.missing-detail-pill.is-critical'),
    str_contains($styles, '.missing-detail-pill.is-complete'),
    str_contains($styles, '.info-pill i.student-shift-icon'),
    str_contains($styles, '.info-pill i.student-class-icon'),
    str_contains($styles, '.info-pill i.student-section-icon'),
    str_contains($styles, '.info-pill i.student-concession-icon'),
    str_contains($styles, 'border-radius: 0 0 14px 14px;'),
    str_contains($styles, '.students-page-wrap.students-list-active .student-filter-bar .select-all-wrap'),
    substr_count($script, "document.getElementById('selectAllTable')") >= 1,
    str_contains($script, 'const selectedQueue = admissionQueueBtn.classList.contains'),
    str_contains($script, "button.setAttribute('aria-pressed', isActive ? 'true' : 'false')"),
    str_contains($script, "e.target.id === 'selectAllTable'"),
    str_contains($script, "const editStudentDraftPrefix = 'scholaraims:admission-details-draft:v1:'"),
    str_contains($script, "sessionStorage.setItem(key"),
    str_contains($script, "restoreEditStudentDraft(editForm)"),
    str_contains($script, "clearEditStudentDraft(editForm)"),
    substr_count($service, 'AS admission_session_id') >= 2,
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Enhanced student table structure or select-all wiring is incomplete.\n");
    exit(1);
}

echo "Enhanced student table design check passed.\n";
