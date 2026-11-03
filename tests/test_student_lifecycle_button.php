<?php

$studentsJs = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
$studentTable = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
$layout = file_get_contents(__DIR__ . '/../student_management/views/students/students_layout.php');
$controller = file_get_contents(__DIR__ . '/../student_management/students.php');
$modals = file_get_contents(__DIR__ . '/../student_management/views/students/modals.php');
$sidebar = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
$studentCreate = file_get_contents(__DIR__ . '/../student_management/student_create.php');
$editModal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
$printUniform = file_get_contents(__DIR__ . '/../student_management/print_uniform_form.php');
$studentService = file_get_contents(__DIR__ . '/../includes/StudentService.php');
$feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
$feesInvoicesTable = file_get_contents(__DIR__ . '/../student_management/views/fees/invoices_table.php');
$admissionFormVouchers = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
$admissionReports = file_get_contents(__DIR__ . '/../student_management/admission_reports.php');
$admissionReportsLayout = file_get_contents(__DIR__ . '/../student_management/views/admission_reports/reports_layout.php');
$lifecycleAjax = file_get_contents(__DIR__ . '/../student_management/student_lifecycle_ajax.php');
$lifecycleModal = file_get_contents(__DIR__ . '/../student_management/views/students/modals/admission_lifecycle_modal.php');
$transferService = file_get_contents(__DIR__ . '/../includes/AdmissionTransferService.php');
$feeOverrideService = file_get_contents(__DIR__ . '/../includes/AdmissionTransferFeeOverrideService.php');

if (strpos($studentsJs, "e.target.closest('.js-btn-lifecycle')") === false
    || strpos($studentsJs, 'window.openLifecycleModal(lifecycleBtn.dataset.studentId, lifecycleBtn.dataset.studentName)') === false
    || strpos($studentsJs, "params.append('context', contextVal)") === false
    || strpos($studentTable, '!empty($can_manage_lifecycle)') === false
    || strpos($controller, '$can_manage_lifecycle = !$is_examination_context && $can_manage_admissions;') === false
    || strpos($modals, '!empty($can_manage_lifecycle)') === false
    || strpos($modals, '!empty($can_access_admission_form)') === false
    || strpos($sidebar, 'students.php?context=academic') === false
    || strpos($sidebar, 'students.php?context=admission') === false
    || strpos($studentCreate, 'Only Admissions users can add students') === false
    || strpos($controller, 'Direct student creation is disabled. Start from a paid Form Voucher') === false
    || strpos($controller, 'Only Admissions users can import students') === false
    || strpos($controller, 'Only Admissions users can confirm admissions') === false
    || strpos($studentTable, '!empty($can_access_admission_form) && ($student[\'status\'] ?? \'active\') === \'pending_confirmation\'') === false
    || substr_count($editModal, '!empty($can_access_admission_form)') < 2
    || strpos($editModal, '$admissionEditDisabled') === false
    || strpos($editModal, '$admissionEditReadOnly') === false
    || strpos($controller, '$can_access_admission_form, $can_edit_student_financial_contract);') === false
    || strpos($studentService, 'bool $canEditAdmissionForm = true') === false
    || strpos($studentService, 'if (!$canEditAdmissionForm)') === false
    || strpos($printUniform, "checkPermission('admission_lifecycle')") === false
    || strpos($feesController, '$can_manage_admissions = checkPermission(\'admission_lifecycle\')') === false
    || strpos($feesInvoicesTable, '$renderAdmissionVoucherRow = function(array $row) use ($renderDatesCell, $can_manage_admissions, $can_collect_payments, $can_adjust_admission_form_payment_dates)') === false
    || strpos($feesInvoicesTable, '$status === \'paid\' && !$isLinked && $can_manage_admissions') === false
    || strpos($admissionFormVouchers, '$can_manage_admissions = checkPermission(\'admission_lifecycle\')') === false
    || strpos($admissionFormVouchers, '$status === \'paid\' && empty($row[\'student_id\']) && $can_manage_admissions') === false
    || strpos($admissionReports, '$canManageAdmissions = checkPermission(\'admission_lifecycle\')') === false
    || strpos($admissionReportsLayout, '$lead[\'funnel_status\'] === \'pending_admission\' && !empty($lead[\'voucher_no\']) && !empty($canManageAdmissions)') === false
    || strpos($lifecycleAjax, "case 'preview_transfer_technology_roll'") === false
    || strpos($lifecycleAjax, '$lifecycleService->previewTechnologyTransferRoll($admissionId, $newTechId)') === false
    || strpos($lifecycleModal, 'function previewTechnologyTransferRoll') === false
    || strpos($lifecycleModal, "formData.append('action', 'preview_transfer_technology_roll')") === false
    || strpos($lifecycleModal, "['new_technology_id', 'new_shift'].includes(e.target.name)") === false
    || strpos($lifecycleModal, 'Select technology to auto-generate') === false
    || strpos($lifecycleAjax, "case 'preview_transfer_shift_roll'") === false
    || strpos($lifecycleAjax, '$lifecycleService->previewShiftTransferRoll(') === false
    || strpos($lifecycleModal, 'function previewShiftTransferRoll') === false
    || strpos($lifecycleModal, "formData.append('action', 'preview_transfer_shift_roll')") === false
    || strpos($lifecycleModal, 'Select shift to auto-generate') === false
    || substr_count($lifecycleModal, 'js-edit-transfer-fee') < 3
    || strpos($lifecycleModal, "formData.append('action', 'request_transfer_fee_override_otp')") === false
    || strpos($lifecycleModal, 'name="fee_override_otp"') === false
    || strpos($lifecycleAjax, "case 'request_transfer_fee_override_otp'") === false
    || strpos($lifecycleAjax, "'fee_override_otp' => \$_POST['fee_override_otp'] ?? ''") === false
    || strpos($feeOverrideService, "'FEE_OVERRIDE_OTP_REQUIRED'") === false
    || strpos($feeOverrideService, 'password_verify($otp') === false
    || strpos($transferService, "'error' => 'ROLL_GENERATION_FAILED'") === false
    || strpos($transferService, "'error' => 'ROLL_GENERATION_UNCHANGED'") === false
    || strpos($layout, 'filemtime($studentsJsFile)') === false) {
    fwrite(STDERR, "FAIL: Student lifecycle card button is not wired or cache-busted.\n");
    exit(1);
}

echo "Student lifecycle button check passed.\n";
