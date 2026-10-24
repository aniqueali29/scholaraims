<?php
$student = $dossier['student'] ?? [];
$field = static function (string $key, string $fallback = 'N/A') use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    return $value !== '' ? $value : $fallback;
};
$dateField = static function (string $key) use ($student): string {
    $value = trim((string)($student[$key] ?? ''));
    if ($value === '' || preg_match('/^0{4}-0{2}-0{2}/', $value)) {
        return 'N/A';
    }
    $time = strtotime($value);
    return $time ? date('d M Y', $time) : 'N/A';
};
$locationField = static function () use ($student): string {
    $parts = array_filter([
        trim((string)($student['domicile_province'] ?? '')),
        trim((string)($student['domicile_city'] ?? '')),
        trim((string)($student['domicile_district'] ?? '')),
        trim((string)($student['domicile_town'] ?? '')),
    ]);
    return $parts ? implode(' / ', $parts) : 'N/A';
};
$docChecks = [
    'docs_provisional_certificate' => 'Provisional Certificate',
    'docs_marks_sheet' => 'Marks Sheet',
    'docs_photographs' => '4 x Photographs',
    'docs_cnic_bform' => 'CNIC / Form-B',
    'docs_migration_certificate' => 'Migration Certificate',
];
$admissionDetails = [
    'Admission / Form No' => $field('admission_form_no'),
    'Session' => $field('session_name'),
    'Enrollment Date' => $dateField('enrollment_date'),
    'Shift' => $field('shift'),
    'Program Group' => $field('department_name'),
    'Technology / Program' => $field('technology_name'),
];
$technologyTransferFromRoll = trim((string)($student['technology_transfer_from_roll'] ?? ''));
if ($technologyTransferFromRoll !== '') {
    $admissionDetails['COT'] = $technologyTransferFromRoll;
}
$shiftTransferFromRoll = trim((string)($student['shift_transfer_from_roll'] ?? ''));
if ($shiftTransferFromRoll !== '') {
    $admissionDetails['COS'] = $shiftTransferFromRoll;
}
$admissionDetails['Concession / Scholarship'] = $field('concession_type', 'None');
$admissionDetails['Remarks'] = $field('admission_remarks');
$detailGroups = [
    'Personal & Contact' => [
        'Date of Birth' => $dateField('dob'),
        'CNIC / B-Form' => $field('cnic'),
        'Nationality' => $field('nationality'),
        'Place of Birth' => $field('place_of_birth'),
        'Domicile' => $locationField(),
        'Religion' => $field('religion'),
        'Father Phone' => $field('parent_phone'),
        'Residential Address' => $field('address'),
        'Permanent Address' => $field('permanent_address'),
    ],
    'Admission & Program' => $admissionDetails,
    'Previous Academic Record' => [
        'Record Status' => (($student['previous_academic_record_status'] ?? '') === 'pending' ? 'Pending (Documents Awaited)' : 'Complete'),
        'Exam Passed' => $field('ssc_exam_passed'),
        'Board' => $field('ssc_board'),
        'Roll / Seat No' => $field('ssc_roll_no'),
        'Passing Year' => $field('ssc_passing_year'),
        'Marks Obtained' => $field('ssc_marks_obtained'),
        'Total Marks' => $field('ssc_total_marks'),
        'Percentage' => $field('ssc_grade'),
        'Grade' => $field('ssc_letter_grade'),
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
