<?php
/**
 * Student directory export configuration modal.
 */
if (!defined('CSP_NONCE')) exit;

$studentExportColumns = [
    'Student identity' => [
        'roll_no' => 'Roll No',
        'old_roll_no' => 'Previous Roll No',
        'technology_transfer_from_roll' => 'COT',
        'shift_transfer_from_roll' => 'COS',
        'name' => 'Student Name',
        'father_name' => 'Father / Guardian Name',
        'cnic' => 'CNIC',
        'gender' => 'Gender',
        'dob' => 'Date of Birth',
    ],
    'Academic placement' => [
        'session_name' => 'Session',
        'technology_name' => 'Technology / Department',
        'class_name' => 'Class',
        'section' => 'Section',
        'shift' => 'Shift',
        'admission_type_name' => 'Admission Type',
        'concession_type' => 'Concession',
        'previous_academic_record_status' => 'Academic Record Status',
    ],
    'Contact & account' => [
        'phone' => 'Phone',
        'parent_phone' => 'Parent / Guardian Phone',
        'email' => 'Email',
        'address' => 'Address',
        'username' => 'Account Username',
        'status' => 'Student Status',
        'admission_status' => 'Admission Status',
        'enrollment_date' => 'Enrollment Date',
    ],
];
if (($students_context ?? 'academic') !== 'admission') {
    $studentExportColumns['SBTE registration'] = [
        'sbte_lifecycle_status' => 'SBTE Registration Status',
        'sbte_form_issue_date' => 'Form Issue Date',
        'sbte_form_returned_date' => 'Form Returned Date',
        'sbte_forward_date' => 'Sent to SBTE Date',
    ];
}
$studentExportDefaultColumns = [
    'roll_no', 'technology_transfer_from_roll', 'shift_transfer_from_roll', 'name', 'father_name', 'cnic', 'session_name', 'technology_name',
    'class_name', 'section', 'shift', 'phone', 'email', 'status',
];
if (($students_context ?? 'academic') !== 'admission') {
    array_push($studentExportDefaultColumns, 'sbte_lifecycle_status', 'sbte_form_issue_date', 'sbte_form_returned_date', 'sbte_forward_date');
}
$studentExportColumnCount = array_sum(array_map('count', $studentExportColumns));
?>
<div class="modal fade" id="studentExportModal" tabindex="-1" aria-labelledby="studentExportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow-lg student-export-modal-content">
            <div class="modal-header border-bottom px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold" id="studentExportModalLabel"><i class="fas fa-file-export me-2 text-primary"></i>Export Students</h5>
                    <div class="small text-muted mt-1">Choose the format and student details to include. Recommended columns are preselected.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="studentExportForm">
                <div class="modal-body p-4">
                    <fieldset class="mb-3">
                        <legend class="student-export-section-title">Export format</legend>
                        <div class="student-export-format-grid">
                            <label class="student-export-format-card">
                                <span class="student-export-format-icon student-export-format-pdf"><i class="fas fa-file-pdf" aria-hidden="true"></i></span>
                                <span><strong>PDF</strong><small>Print-ready report</small></span>
                                <input class="form-check-input" type="radio" name="doc_type" value="pdf" checked>
                            </label>
                            <label class="student-export-format-card">
                                <span class="student-export-format-icon student-export-format-csv"><i class="fas fa-file-csv" aria-hidden="true"></i></span>
                                <span><strong>CSV</strong><small>Spreadsheet data</small></span>
                                <input class="form-check-input" type="radio" name="doc_type" value="csv">
                            </label>
                        </div>
                    </fieldset>

                    <div class="student-export-record-filter mb-3">
                        <span class="student-export-section-title mb-2">Records to export</span>
                        <div class="form-control bg-white">Current filtered student directory</div>
                        <div class="small text-muted mt-2">Your current context, session, status, class, section, technology, concession, academic-record, queue, and search filters will be applied automatically.</div>
                    </div>

                    <details class="student-export-column-customizer">
                        <summary>
                            <span>
                                <strong>Customize columns</strong>
                                <small><span id="studentExportSelectedCount"><?php echo count($studentExportDefaultColumns); ?></span> of <?php echo $studentExportColumnCount; ?> selected</small>
                            </span>
                            <i class="fas fa-chevron-down student-export-column-customizer-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="student-export-column-customizer-body">
                            <div class="d-flex justify-content-end mb-3">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Column selection controls">
                                    <button type="button" class="btn btn-outline-primary" data-students-action="select-all-export-columns">Select all</button>
                                    <button type="button" class="btn btn-outline-secondary" data-students-action="clear-export-columns">Clear</button>
                                </div>
                            </div>
                            <div class="student-export-column-groups">
                                <?php foreach ($studentExportColumns as $groupLabel => $groupColumns): ?>
                                    <fieldset class="student-export-column-group">
                                        <legend><?php echo htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8'); ?></legend>
                                        <div class="student-export-column-grid">
                                            <?php foreach ($groupColumns as $columnKey => $columnLabel): ?>
                                                <label class="student-export-column-option">
                                                    <input class="form-check-input student-export-column" type="checkbox" name="export_columns[]" value="<?php echo htmlspecialchars($columnKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo in_array($columnKey, $studentExportDefaultColumns, true) ? 'checked' : ''; ?>>
                                                    <span><?php echo htmlspecialchars($columnLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </details>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">
                        <i class="fas fa-eye me-2"></i>Open Export Preview
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
