<?php
$student = $dossier['student'] ?? [];
$field = static function (string $key, string $fallback = 'N/A') use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    return $value !== '' ? $value : $fallback;
};
$dateField = static function (string $key) use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    if ($value === '' || $value === '0000-00-00') {
        return 'N/A';
    }
    $time = strtotime($value);
    return $time ? date('d M Y', $time) : 'N/A';
};
$docChecks = [
    'docs_provisional_certificate' => 'Provisional Certificate',
    'docs_marks_sheet' => 'Marks Sheet',
    'docs_photographs' => 'Photographs',
    'docs_cnic_bform' => 'CNIC / Form-B',
    'docs_migration_certificate' => 'Migration Certificate',
];
$detailGroups = [
    'Personal & Contact' => [
        'Date of Birth' => $dateField('dob'),
        'CNIC / B-Form' => $field('cnic'),
        'Nationality' => $field('nationality'),
        'Place of Birth' => $field('place_of_birth'),
        'Domicile Province / State' => $field('domicile_province'),
        'Domicile District' => $field('domicile_district'),
        'Domicile City / Town' => $field('domicile_town'),
        'Religion' => $field('religion'),
        'Father Phone' => $field('parent_phone'),
        'Residential Province / State' => $field('residential_province'),
        'Residential City / Town' => $field('residential_city'),
        'Residential Area' => $field('residential_area'),
        'Residential Address' => $field('address'),
        'Permanent Address' => $field('permanent_address'),
    ],
    'Admission & Program' => [
        'Admission / Form No' => $field('admission_form_no'),
        'Session' => $field('session_name'),
        'Enrollment Date' => $dateField('enrollment_date'),
        'Program Group' => $field('department_name'),
        'Technology / Program' => $field('technology_name'),
        'Concession / Scholarship' => $field('concession_type', 'None'),
    ],
    'Previous Academic Record' => [
        'Exam Passed' => $field('ssc_exam_passed'),
        'Board' => $field('ssc_board'),
        'Roll / Seat No' => $field('ssc_roll_no'),
        'Passing Year' => $field('ssc_passing_year'),
        'Marks Obtained' => $field('ssc_marks_obtained'),
        'Total Marks' => $field('ssc_total_marks'),
        'Grade / Division / %' => $field('ssc_grade'),
    ],
];
?>
<div class="row g-3 mb-4">
    <?php foreach ($detailGroups as $groupTitle => $items): ?>
        <div class="col-12 col-xl-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3">
                    <h6 class="fw-bold text-dark mb-3"><?php echo htmlspecialchars($groupTitle); ?></h6>
                    <div class="row g-2">
                        <?php foreach ($items as $label => $value): ?>
                            <div class="col-12">
                                <div class="d-flex justify-content-between gap-3 border-bottom border-light-subtle pb-2">
                                    <span class="text-muted small"><?php echo htmlspecialchars($label); ?></span>
                                    <span class="fw-semibold text-dark small text-end"><?php echo htmlspecialchars($value); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-3">
                <h6 class="fw-bold text-dark mb-3">Documents Submitted</h6>
                <div class="row g-2">
                    <?php foreach ($docChecks as $key => $label): ?>
                        <?php $done = !empty($student[$key]); ?>
                        <div class="col-12 col-sm-6 col-lg">
                            <div class="rounded-3 border px-3 py-2 d-flex align-items-center gap-2 <?php echo $done ? 'bg-success bg-opacity-10 border-success border-opacity-25' : 'bg-light'; ?>">
                                <i class="fas <?php echo $done ? 'fa-check-circle text-success' : 'fa-circle text-muted opacity-25'; ?>"></i>
                                <span class="small fw-semibold text-dark"><?php echo htmlspecialchars($label); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
