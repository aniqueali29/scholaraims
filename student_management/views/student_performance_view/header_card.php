<?php
// Compute overall standing badge from recorded assessment percentage.
$hero_avg_pct = (float)($dossier['perf_stats']['avg_percentage'] ?? 0);
$hero_has_exams = !empty($dossier['subject_perf']);
$hero_academic_text = 'Pending Evaluation';
$hero_academic_badge_class = 'badge-glass';
$hero_academic_icon = 'fa-clock';

if ($hero_has_exams && $hero_avg_pct > 0) {
    if ($hero_avg_pct >= 90) {
        $hero_academic_text = 'Academic: A+';
        $hero_academic_badge_class = 'bg-success text-white border-0';
        $hero_academic_icon = 'fa-star';
    } elseif ($hero_avg_pct >= 80) {
        $hero_academic_text = 'Academic: A';
        $hero_academic_badge_class = 'bg-success bg-opacity-75 text-white border-0';
        $hero_academic_icon = 'fa-award';
    } elseif ($hero_avg_pct >= 70) {
        $hero_academic_text = 'Academic: B';
        $hero_academic_badge_class = 'bg-primary text-white border-0';
        $hero_academic_icon = 'fa-certificate';
    } elseif ($hero_avg_pct >= 60) {
        $hero_academic_text = 'Academic: C';
        $hero_academic_badge_class = 'bg-info text-dark border-0';
        $hero_academic_icon = 'fa-check';
    } elseif ($hero_avg_pct >= 50) {
        $hero_academic_text = 'Academic: D';
        $hero_academic_badge_class = 'bg-warning text-dark border-0';
        $hero_academic_icon = 'fa-info-circle';
    } else {
        $hero_academic_text = 'Academic: F';
        $hero_academic_badge_class = 'bg-danger text-white border-0';
        $hero_academic_icon = 'fa-exclamation-triangle';
    }
}

$student_tok = !empty($dossier['student']['username']) ? $dossier['student']['username'] : (!empty($dossier['student']['student_token']) ? $dossier['student']['student_token'] : '');
if (!empty($student_tok)) {
    $print_dossier_url = 'print-dossier/' . urlencode($student_tok);
} else {
    $print_dossier_url = 'print-dossier?student_id=' . (int)$student_id;
}

$studentAction = $dossier['student'] ?? [];
$studentDataAttr = static function (string $key, string $fallback = '') use ($studentAction): string {
    return htmlspecialchars((string)($studentAction[$key] ?? $fallback), ENT_QUOTES, 'UTF-8');
};
$studentShift = trim((string)($dossier['student']['shift'] ?? ''));
$rawStatus = strtolower(trim((string)($dossier['student']['admission_status'] ?? $dossier['student']['status'] ?? 'active')));
$statusMap = [
    'active' => ['label' => 'Active', 'dot' => 'bg-success', 'pill' => 'badge-glass'],
    'pending_payment' => ['label' => 'Pending Payment', 'dot' => 'bg-warning', 'pill' => 'bg-warning text-dark border-0'],
    'pending_transfer' => ['label' => 'Pending Transfer', 'dot' => 'bg-warning', 'pill' => 'bg-warning text-dark border-0'],
    'frozen' => ['label' => 'Frozen', 'dot' => 'bg-info', 'pill' => 'bg-info text-dark border-0'],
    'cancelled' => ['label' => 'Cancelled', 'dot' => 'bg-danger', 'pill' => 'bg-danger text-white border-0'],
    'dropout' => ['label' => 'Dropout', 'dot' => 'bg-secondary', 'pill' => 'bg-secondary text-white border-0'],
    'completed' => ['label' => 'Completed', 'dot' => 'bg-primary', 'pill' => 'bg-primary text-white border-0'],
];
$statusDisplay = $statusMap[$rawStatus] ?? [
    'label' => ucwords(str_replace('_', ' ', $rawStatus !== '' ? $rawStatus : 'active')),
    'dot' => 'bg-secondary',
    'pill' => 'bg-secondary text-white border-0',
];
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-lg rounded-4 p-3 p-md-4 profile-card">
            <div class="d-flex flex-column flex-md-row align-items-center align-items-md-start gap-3 gap-md-4 position-relative z-1">
                <div class="position-relative flex-shrink-0 mb-2 mb-md-0">
                    <img src="<?php echo htmlspecialchars($avatar); ?>" class="rounded-circle shadow-sm profile-img" style="width: 110px; height: 110px; min-width: 110px; min-height: 110px; object-fit: cover;" alt="<?php echo htmlspecialchars($dossier['student']['name']); ?>">
                    <span class="profile-status-indicator <?php echo htmlspecialchars($statusDisplay['dot']); ?>" title="<?php echo htmlspecialchars($statusDisplay['label']); ?>"></span>
                </div>
                <div class="flex-grow-1 min-w-0 text-center text-md-start">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-center align-items-lg-start gap-3 mb-4 pb-1">
                        <div class="min-w-0">
                            <h2 class="fw-bold mb-2 text-white profile-name"><?php echo htmlspecialchars($dossier['student']['name']); ?></h2>
                            <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-md-start gap-2 mb-1">
                                <span class="badge badge-glass px-3 py-2 rounded-pill text-nowrap">
                                    <i class="fas fa-id-card me-1 opacity-75"></i> Roll: <strong><?php echo htmlspecialchars($dossier['student']['roll_no']); ?></strong>
                                </span>
                                <span class="badge badge-glass px-3 py-2 rounded-pill text-nowrap">
                                    <i class="fas fa-graduation-cap me-1 opacity-75"></i> Class: <strong><?php echo htmlspecialchars($dossier['student']['class_name']); ?></strong>
                                </span>
                                <?php if (!empty($dossier['student']['section'])): ?>
                                    <span class="badge badge-glass px-3 py-2 rounded-pill text-nowrap">
                                        <i class="fas fa-layer-group me-1 opacity-75"></i> Sec: <strong><?php echo htmlspecialchars($dossier['student']['section']); ?></strong>
                                    </span>
                                <?php endif; ?>
                                <?php if ($studentShift !== ''): ?>
                                    <span class="badge badge-glass px-3 py-2 rounded-pill text-nowrap">
                                        Shift: <strong><?php echo htmlspecialchars($studentShift); ?></strong>
                                    </span>
                                <?php endif; ?>
                                <span class="badge <?php echo htmlspecialchars($statusDisplay['pill']); ?> px-3 py-2 rounded-pill text-nowrap">
                                    Status: <strong><?php echo htmlspecialchars($statusDisplay['label']); ?></strong>
                                </span>
                                <span class="badge <?php echo $hero_academic_badge_class; ?> px-3 py-2 rounded-pill text-nowrap shadow-sm">
                                    <i class="fas <?php echo $hero_academic_icon; ?> me-1"></i> <?php echo htmlspecialchars($hero_academic_text); ?>
                                </span>
                                <?php if (($dossier['student']['previous_academic_record_status'] ?? '') === 'pending'): ?>
                                    <span class="badge bg-warning bg-opacity-75 text-dark border-0 px-3 py-2 rounded-pill text-nowrap shadow-sm" title="Previous academic record documents are pending">
                                        <i class="fas fa-clock me-1"></i> Prev. Acad: <strong>Pending</strong>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center justify-content-md-end gap-2 flex-shrink-0 pt-1">
                            <div class="dropdown">
                                <button class="btn btn-primary btn-sm rounded-pill px-3 py-2 shadow-sm border-0 fw-semibold text-nowrap dropdown-toggle js-spv-dropdown-menu" type="button" id="btnExportStudentFile" aria-expanded="false">
                                    <i class="fas fa-file-export me-1"></i> Export
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnExportStudentFile">
                                    <li>
                                        <a href="<?php echo htmlspecialchars($print_dossier_url); ?>" target="_blank" class="dropdown-item">
                                            <i class="fas fa-file-pdf me-2 text-danger"></i> PDF
                                        </a>
                                    </li>
                                    <li>
                                        <form method="POST" action="preview" target="scholaraims_student_record_preview" class="m-0">
                                            <input type="hidden" name="source" value="student_record">
                                            <input type="hidden" name="doc_type" value="csv">
                                            <input type="hidden" name="student_id" value="<?php echo (int)$student_id; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="dropdown-item">
                                                <i class="fas fa-file-csv me-2 text-success"></i> CSV
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                            <div class="dropdown">
                                <button class="btn btn-light btn-sm rounded-pill px-3 py-2 shadow-sm border-0 fw-bold text-dark text-nowrap js-spv-dropdown-menu" type="button" id="btnStudentDossierActions" aria-expanded="false" title="Student actions">
                                    <i class="fas fa-ellipsis-h"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnStudentDossierActions">
                                    <li>
                                        <button type="button" class="dropdown-item js-spv-edit-student">
                                            <i class="fas fa-pen me-2 text-primary"></i> Edit Student
                                        </button>
                                    </li>
                                    <?php if (!empty($lifecycleAvailable)): ?>
                                    <li>
                                        <button type="button" class="dropdown-item js-btn-lifecycle"
                                            data-student-id="<?php echo (int)$student_id; ?>"
                                            data-student-name="<?php echo htmlspecialchars($dossier['student']['name'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?>"
                                            title="Student Timeline">
                                            <i class="fas fa-clock-rotate-left me-2 text-info"></i> Timeline
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-light btn-sm rounded-pill px-3 py-2 shadow-sm border-0 fw-bold text-dark text-nowrap js-btn-load-module" data-module="<?php echo htmlspecialchars($back_module); ?>">
                                <i class="fas fa-arrow-left me-1"></i> <?php echo htmlspecialchars($back_label); ?>
                            </a>
                        </div>
                    </div>
                    <div class="row g-3 pt-3 border-top border-white border-opacity-10 text-start">
                        <div class="col-6 col-sm-6 col-md-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Father's Name</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['father_name'] ?? ''); ?>">
                                <?php echo !empty($dossier['student']['father_name']) ? htmlspecialchars($dossier['student']['father_name']) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-md-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Gender</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate">
                                <?php echo !empty($dossier['student']['gender']) ? ucfirst(htmlspecialchars($dossier['student']['gender'])) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-md-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Email Address</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['email'] ?? ''); ?>">
                                <?php echo !empty($dossier['student']['email']) ? htmlspecialchars($dossier['student']['email']) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-md-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Phone / Mobile</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['phone'] ?? ''); ?>">
                                <?php 
                                    $phone = !empty($dossier['student']['phone']) ? $dossier['student']['phone'] : ($dossier['student']['parent_phone'] ?? '');
                                    echo !empty($phone) ? htmlspecialchars($phone) : 'N/A';
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<button type="button" class="d-none js-btn-edit-student" id="spvEditStudentTrigger"
    data-id="<?php echo (int)$student_id; ?>"
    data-roll="<?php echo $studentDataAttr('roll_no'); ?>"
    data-name="<?php echo $studentDataAttr('name'); ?>"
    data-father="<?php echo $studentDataAttr('father_name'); ?>"
    data-father_cnic="<?php echo $studentDataAttr('father_cnic'); ?>"
    data-father_profession="<?php echo $studentDataAttr('father_profession'); ?>"
    data-gender="<?php echo $studentDataAttr('gender'); ?>"
    data-dob="<?php echo $studentDataAttr('dob'); ?>"
    data-address="<?php echo $studentDataAttr('address'); ?>"
    data-nationality="<?php echo $studentDataAttr('nationality'); ?>"
    data-place_of_birth="<?php echo $studentDataAttr('place_of_birth'); ?>"
    data-permanent_address="<?php echo $studentDataAttr('permanent_address'); ?>"
    data-domicile_province="<?php echo $studentDataAttr('domicile_province'); ?>"
    data-domicile_district="<?php echo $studentDataAttr('domicile_district'); ?>"
    data-domicile_town="<?php echo $studentDataAttr('domicile_town'); ?>"
    data-cnic="<?php echo $studentDataAttr('cnic'); ?>"
    data-religion="<?php echo $studentDataAttr('religion'); ?>"
    data-admission_form_no="<?php echo $studentDataAttr('admission_form_no'); ?>"
    data-session_id="<?php echo $studentDataAttr('session_id'); ?>"
    data-enrollment_date="<?php echo $studentDataAttr('enrollment_date'); ?>"
    data-email="<?php echo $studentDataAttr('email'); ?>"
    data-phone="<?php echo $studentDataAttr('phone'); ?>"
    data-parent_phone="<?php echo $studentDataAttr('parent_phone'); ?>"
    data-class="<?php echo $studentDataAttr('class_name'); ?>"
    data-section="<?php echo $studentDataAttr('section'); ?>"
    data-shift="<?php echo $studentDataAttr('shift', 'Morning'); ?>"
    data-technology="<?php echo $studentDataAttr('technology_id'); ?>"
    data-department="<?php echo $studentDataAttr('department_id'); ?>"
    data-image="<?php echo $studentDataAttr('student_image', 'placeholder.png'); ?>"
    data-plan="<?php echo $studentDataAttr('fee_plan_id'); ?>"
    data-concession="<?php echo $studentDataAttr('concession_type', 'None'); ?>"
    data-ssc_exam_passed="<?php echo $studentDataAttr('ssc_exam_passed'); ?>"
    data-ssc_board="<?php echo $studentDataAttr('ssc_board'); ?>"
    data-ssc_roll_no="<?php echo $studentDataAttr('ssc_roll_no'); ?>"
    data-ssc_passing_year="<?php echo $studentDataAttr('ssc_passing_year'); ?>"
    data-ssc_marks_obtained="<?php echo $studentDataAttr('ssc_marks_obtained'); ?>"
    data-ssc_total_marks="<?php echo $studentDataAttr('ssc_total_marks'); ?>"
    data-ssc_grade="<?php echo $studentDataAttr('ssc_grade'); ?>"
    data-docs_provisional_certificate="<?php echo !empty($studentAction['docs_provisional_certificate']) ? '1' : '0'; ?>"
    data-docs_marks_sheet="<?php echo !empty($studentAction['docs_marks_sheet']) ? '1' : '0'; ?>"
    data-docs_photographs="<?php echo !empty($studentAction['docs_photographs']) ? '1' : '0'; ?>"
    data-docs_cnic_bform="<?php echo !empty($studentAction['docs_cnic_bform']) ? '1' : '0'; ?>"
    data-docs_migration_certificate="<?php echo !empty($studentAction['docs_migration_certificate']) ? '1' : '0'; ?>"
    data-created_at="<?php echo $studentDataAttr('created_at'); ?>"
    data-updated_at="<?php echo $studentDataAttr('updated_at'); ?>">
</button>
