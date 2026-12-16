<?php
/**
 * Admission and student export permission alignment guards.
 */

function admission_preview_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "[FAIL] {$message}\n";
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$preview = file_get_contents(__DIR__ . '/../student_management/preview.php');
$intake = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
$intakeStyles = file_get_contents(__DIR__ . '/../student_management/assets/css/student_owner_portal.css');
$intakeScript = file_get_contents(__DIR__ . '/../student_management/assets/js/admission_form_vouchers.js');
$provisionalController = file_get_contents(__DIR__ . '/../student_management/provisional_admission.php');
$studentTable = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
$provisionalLayout = file_get_contents(__DIR__ . '/../student_management/views/admissions/provisional_admission_layout.php');
$provisionalScript = file_get_contents(__DIR__ . '/../student_management/assets/js/provisional_admission.js');

admission_preview_assert($preview !== false, 'Preview endpoint source is readable');
admission_preview_assert(
    preg_match("/source === 'admission_form_vouchers'[\\s\\S]*?checkPermission\\('admission_lifecycle'\\)/", $preview) === 1,
    'Admission lifecycle permission can export Admission Intake records'
);
admission_preview_assert(
    str_contains($preview, "'admissions_comparison' => ['permission' => 'students']")
    && str_contains($preview, "'admission_workflow' => ['permission' => 'students']")
    && str_contains($preview, "['admission_reports', 'admissions_comparison', 'admission_workflow']"),
    'Admissions comparison and workflow exports share the authorized admission reports boundary'
);
admission_preview_assert(
    preg_match("/source === 'student_record'[\\s\\S]*?checkPermission\\('students'\\)[\\s\\S]*?checkPermission\\('performance'\\)/", $preview) === 1,
    'Student record preview accepts both Students and Performance permissions'
);
admission_preview_assert(
    $intake !== false && str_contains($intake, "'source' => 'admission_form_vouchers'"),
    'Admission Intake export uses the permission-aligned preview source'
);
admission_preview_assert(
    $provisionalController !== false
    && str_contains($provisionalController, "checkPermission('admission_lifecycle')")
    && !str_contains($provisionalController, "in_array(\$role, ['teacher', 'staff', 'hod', 'coordinator', 'student'], true)"),
    'Provisional admission accepts any account granted the admission lifecycle permission'
);
admission_preview_assert(
    $intake !== false
    && str_contains($intake, 'assets/vendors/intl-tel-input/css/intlTelInput.css')
    && str_contains($intake, 'id="issueVoucherPhone"')
    && str_contains($intake, 'assets/js/admission_form_vouchers.js'),
    'Issue Form Voucher loads the shared international phone control'
);
admission_preview_assert(
    $intakeScript !== false
    && str_contains($intakeScript, "initialCountry: 'pk'")
    && str_contains($intakeScript, 'phone.getNumber()')
    && str_contains($intakeScript, 'intlTelInputGlobals.getInstance(input)'),
    'Issue Form Voucher initializes once and submits a normalized international phone number'
);
admission_preview_assert(
    $studentTable !== false && str_contains($studentTable, "'source' => 'student_record'"),
    'Per-student exports use the permission-aligned preview source'
);
admission_preview_assert(
    $intake !== false
    && str_contains($intake, 'admission-intake-action-column')
    && str_contains($intake, 'admission-intake-row-actions'),
    'Admission Intake actions use a dedicated non-compressing layout rail'
);
admission_preview_assert(
    $intakeStyles !== false
    && str_contains($intakeStyles, 'min-width: 190px')
    && str_contains($intakeStyles, 'min-width: max-content')
    && str_contains($intakeStyles, 'width: 32px'),
    'Admission Intake action column reserves space for fixed-size icon controls'
);
admission_preview_assert(
    str_contains($intake, 'READY TO CONFIRM')
    && str_contains($intake, 'FORM FEE <?php echo strtoupper')
    && str_contains($intake, 'Academic fees paid:')
    && str_contains($intake, '$admissionFeeSummary[\'total_paid\']')
    && str_contains($intake, 'ADMISSION FEES PENDING')
    && str_contains($intake, 'Admission fee')
    && str_contains($intake, 'First tuition installment')
    && !str_contains($intake, '>PAYMENT COMPLETE<'),
    'Admission Intake separates form payment from required provisional-admission payments'
);
admission_preview_assert(
    str_contains($intake, 'name="admission_stage"')
    && str_contains($intake, 'admission-intake-stage-nav')
    && str_contains($intake, 'Apply Filters')
    && str_contains($intake, 'HOLD EXPIRED - REVIEW')
    && str_contains($intake, '> Continue Admission')
    && str_contains($intake, 'View Fee Challans'),
    'Admission Intake exposes stage filtering, hold state, and explicit next actions'
);
admission_preview_assert(
    str_contains($intake, 'data-bs-boundary="viewport"')
    && str_contains($intake, 'data-bs-popper-config=\'{"strategy":"fixed"}\'')
    && str_contains($intake, 'admission-intake-correction-menu'),
    'Admission Intake correction dropdown uses viewport-aware fixed positioning'
);
admission_preview_assert(
    str_contains($intake, 'admission-intake-voucher-no')
    && str_contains($intake, '> View Challans')
    && str_contains($intake, '> Continue Admission')
    && str_contains($intake, '> View Admission')
    && str_contains($intake, 'Print Current Voucher'),
    'Admission Intake preserves voucher width with one primary action and a compact secondary menu'
);
admission_preview_assert(
    $provisionalLayout !== false
    && str_contains($provisionalLayout, 'provisional-fee-plans-builder')
    && str_contains($provisionalLayout, 'provisionalFeePlansPayableSummary')
    && str_contains($provisionalLayout, 'id="provisionalAdmissionPlan"')
    && str_contains($provisionalLayout, 'id="provisionalTuitionPlan"'),
    'Provisional admission uses the established fee package builder layout'
);
admission_preview_assert(
    $provisionalScript !== false
    && str_contains($provisionalScript, 'updateFeeSummary')
    && str_contains($provisionalScript, 'provisional-fee-plan-select')
    && str_contains($provisionalScript, 'provisionalConcession'),
    'Provisional fee package selections update the payable summary'
);

echo "All admission preview permission checks passed.\n";
