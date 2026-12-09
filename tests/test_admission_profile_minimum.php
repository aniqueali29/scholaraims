<?php

require_once __DIR__ . '/../includes/StudentService.php';

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    $condition ? $passed++ : $failed++;
};

$service = (new ReflectionClass(StudentService::class))->newInstanceWithoutConstructor();
$admissionModal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
$createForm = file_get_contents(__DIR__ . '/../student_management/views/students/create_layout.php');

$minimumProfile = [
    'name' => 'DEV_TEST_Minimal Student',
    'father_name' => 'DEV_TEST_Guardian',
    'gender' => 'Male',
    'dob' => '2008-01-01',
    'cnic' => '42101-1234567-1',
    'phone' => '+923001234567',
    'parent_phone' => '+923007654321',
    'nationality' => 'Pakistani',
    'place_of_birth' => 'Karachi',
    'permanent_address' => 'DEV_TEST Permanent Address',
    'admission_form_no' => 'DEV_TEST_FORM',
    'session_id' => 1,
    'technology_id' => 1,
    'class_name' => '1st Year',
    'section' => 'A',
    'roll_no' => 'DEV_TEST_ROLL',
    'shift' => 'Morning',
    'enrollment_date' => '2026-10-06',
    'previous_academic_record_status' => 'complete',
    'ssc_exam_passed' => 'SSC',
    'ssc_board' => 'Matric',
    'ssc_roll_no' => 'DEV_TEST_SSC',
    'ssc_passing_year' => '2026',
    'ssc_marks_obtained' => '850',
    'ssc_total_marks' => '1100',
    'ssc_grade' => '77.27',
    'ssc_letter_grade' => 'A+',
    'docs_marks_sheet' => 0,
    'docs_cnic_bform' => 0,
    // Deliberately blank optional enrichment fields.
    'father_cnic' => '',
    'address' => '',
    'student_image' => 'student_default.png',
    'docs_photographs' => 0,
];

$readiness = $service->getAdmissionProfileReadiness($minimumProfile);
$assert(!empty($readiness['complete']), 'Minimal profile is ready for final admission confirmation');
$assert(($readiness['missing_fields'] ?? []) === [], 'Optional enrichment fields do not appear as missing');
$assert(!empty($readiness['documents_complete']), 'All admission documents are optional');

$deferredProfile = $minimumProfile;
$deferredProfile['previous_academic_record_status'] = 'pending';
foreach (['ssc_exam_passed', 'ssc_board', 'ssc_roll_no', 'ssc_passing_year', 'ssc_marks_obtained', 'ssc_total_marks', 'ssc_grade', 'ssc_letter_grade'] as $field) {
    $deferredProfile[$field] = '';
}
$deferredReadiness = $service->getAdmissionProfileReadiness($deferredProfile);
$assert(
    !empty($deferredReadiness['complete'])
        && !empty($deferredReadiness['academic_deferred'])
        && empty($deferredReadiness['academic_complete']),
    'Skipped academic details are deferred and do not block confirmation'
);

$minimumProfile['cnic'] = '';
$missingIdentity = $service->getAdmissionProfileReadiness($minimumProfile);
$assert(
    !empty($missingIdentity['complete'])
        && !in_array('Student CNIC/B-Form', $missingIdentity['missing_fields'] ?? [], true),
    'CNIC / B-Form is optional for admission confirmation'
);
$readinessSql = (new ReflectionMethod(StudentService::class, 'admissionProfileCompleteSql'))->invoke($service, 'students');
$assert(!str_contains($readinessSql, 'students.cnic'), 'Admission queue SQL does not require a CNIC / B-Form');
$minimumProfile['cnic'] = '42101-1234567-1';
$minimumProfile['parent_phone'] = '';
$missingGuardianPhone = $service->getAdmissionProfileReadiness($minimumProfile);
$assert(
    empty($missingGuardianPhone['complete'])
        && in_array('Parent/guardian phone', $missingGuardianPhone['missing_fields'] ?? [], true),
    'Parent/guardian phone blocks confirmation when missing'
);
$minimumProfile['parent_phone'] = '+923007654321';
$minimumProfile['nationality'] = '';
$missingNationality = $service->getAdmissionProfileReadiness($minimumProfile);
$assert(
    empty($missingNationality['complete'])
        && in_array('Nationality', $missingNationality['missing_fields'] ?? [], true),
    'Newly required admission fields block confirmation when missing'
);
$assert(
    str_contains($admissionModal, 'Student Name <span class="text-danger">*</span>')
        && !str_contains($admissionModal, "['docs_marks_sheet', 'docs_cnic_bform']")
        && str_contains($admissionModal, 'Optional checklist for the physical admission file')
        && str_contains($createForm, 'Father / Guardian Name <span class="text-danger">*</span>')
        && str_contains($createForm, 'Parent / Guardian Phone <span class="text-danger">*</span>'),
    'Required fields are visibly marked in both admission forms'
);
$assert(
    !str_contains($admissionModal, 'Father CNIC <span class="text-danger">*</span>')
        && !str_contains($admissionModal, 'Residential Address <span class="text-danger">*</span>')
        && str_contains($admissionModal, 'CNIC / B-Form <span class="fw-normal text-muted">(Optional)</span>')
        && str_contains($createForm, 'National ID / CNIC / B-Form <span class="fw-normal">(Optional)</span>'),
    'Optional fields remain unmarked'
);

echo "Passed: {$passed}, Failed: {$failed}" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
