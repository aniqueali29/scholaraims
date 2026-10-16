<?php

require_once __DIR__ . '/../includes/StudentService.php';

$service = (new ReflectionClass(StudentService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(StudentService::class, 'hasPreviousAcademicRecordChanges');
$method->setAccessible(true);

function checkStudentAcademicGuard(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$fields = [
    'ssc_exam_passed' => '', 'ssc_board' => '', 'ssc_roll_no' => '',
    'ssc_passing_year' => '', 'ssc_marks_obtained' => '', 'ssc_total_marks' => '',
    'ssc_grade' => '', 'ssc_letter_grade' => '',
];
$current = $fields + ['previous_academic_record_status' => 'complete'];
$unchanged = $fields + ['previous_academic_record_status' => 'complete'];
$changed = $unchanged;
$changed['ssc_board'] = 'Matric';

checkStudentAcademicGuard($method->invoke($service, $unchanged, $current) === false, 'Unchanged legacy academic data must not block an identity edit.');
checkStudentAcademicGuard($method->invoke($service, $changed, $current) === true, 'Academic field changes must still trigger validation.');
checkStudentAcademicGuard($method->invoke($service, $fields + ['previous_academic_record_status' => 'pending'], $current) === true, 'Academic status changes must still trigger validation.');

$js = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
checkStudentAcademicGuard(str_contains($js, 'academicRecordChanged && !hasRequiredAcademicData'), 'Browser guard is missing.');
checkStudentAcademicGuard(str_contains($js, 'academicRecordInitial = getEditAcademicRecordSnapshot()'), 'Browser snapshot is missing.');

echo "Student edit academic guard checks passed.\n";
