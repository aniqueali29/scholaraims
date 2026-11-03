<?php

declare(strict_types=1);

function contractAuthAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/student_management/students.php');
$service = file_get_contents($root . '/includes/StudentService.php');
$plans = file_get_contents($root . '/includes/StudentFeePlanService.php');
$modal = file_get_contents($root . '/student_management/views/students/modals/edit_student_modal.php');
$client = file_get_contents($root . '/student_management/assets/js/students.js');

contractAuthAssert($controller !== false && $service !== false && $plans !== false && $modal !== false && $client !== false, 'Unable to read student financial-contract sources.');
contractAuthAssert(str_contains($controller, 'if (!$can_access_admission_form || !$can_view_student_finance)'), 'Student fee-plan endpoint is not restricted to authorized Admission users.');
contractAuthAssert(str_contains($controller, "\$all_fee_plans = \$can_view_student_finance ? \$filterOptions['fee_plans'] : [];"), 'Fee-plan catalog is exposed to non-finance users.');
contractAuthAssert(str_contains($controller, "checkPermission('fee_plan_configure')"), 'Controller does not resolve the dedicated fee-plan configuration permission.');
contractAuthAssert(str_contains($controller, '$can_access_admission_form, $can_edit_student_financial_contract'), 'Controller does not pass the dedicated financial-contract authorization to StudentService.');
contractAuthAssert(str_contains($service, 'bool $canEditFinancialContract = true'), 'StudentService has no explicit financial-contract authorization boundary.');
contractAuthAssert(str_contains($service, "if (!\$canEditFinancialContract && (array_key_exists('fee_plan_id', \$postData)"), 'StudentService does not reject unauthorized financial-contract fields.');
contractAuthAssert(str_contains($service, 'Fee-plan configuration permission is required'), 'StudentService does not return an actionable permission error.');
contractAuthAssert(str_contains($modal, '<?php if (!empty($can_access_admission_form) && !empty($can_view_student_finance)): ?>'), 'Financial package controls are visible outside the authorized Admission context.');
contractAuthAssert(str_contains($modal, '<?php if (!empty($can_edit_student_financial_contract)): ?>'), 'Financial mutation controls are not restricted to fee-plan configuration permission.');
contractAuthAssert(str_contains($modal, 'window.canEditStudentFinancialContract'), 'The client does not receive the read-only financial-contract state.');
contractAuthAssert(!str_contains($modal, 'json_encode(!empty($can_view_student_finance) ? ($all_fee_plans ?? []) : []'), 'Edit Student still embeds the institution-wide fee-plan catalogue.');
contractAuthAssert(str_contains($modal, 'window.editStudentEligibleFeePlans = []'), 'Edit Student does not initialize its fee-plan catalogue fail-closed.');
contractAuthAssert(str_contains($controller, 'getStudentFeePlanEditorData'), 'Student fee-plan endpoint does not use the admission-scoped catalogue service.');
contractAuthAssert(str_contains($service, 'getEligiblePlansForAdmissionContext('), 'Edit Student does not use the canonical admission package catalogue.');
contractAuthAssert(str_contains($plans, 'public function getEligiblePlansForAdmissionContext('), 'Canonical admission package catalogue is missing.');
contractAuthAssert(str_contains($plans, '(fp.session_id IS NULL OR fp.session_id = ?)'), 'Fee-plan catalogue is not session scoped.');
contractAuthAssert(str_contains($plans, '(fp.department_id IS NULL OR fp.department_id = ?)'), 'Fee-plan catalogue is not department scoped.');
contractAuthAssert(str_contains($plans, '(fp.technology_id IS NULL OR fp.technology_id = ?)'), 'Fee-plan catalogue is not technology scoped.');
contractAuthAssert(str_contains($plans, 'LOWER(fp.applies_to_class) = LOWER(?)'), 'Fee-plan catalogue is not class scoped.');
contractAuthAssert(str_contains($client, 'window.editStudentEligibleFeePlans || []'), 'Edit Student does not render the scoped fee-plan catalogue.');
contractAuthAssert(substr_count($client, "fetch('students.php?context=admission'") >= 2, 'Financial-contract requests do not retain the Admission context.');
contractAuthAssert(str_contains($client, 'if (feePlanInput) feePlanInput.value = data.plan;'), 'Edit Student crashes when financial controls are hidden from non-finance staff.');
contractAuthAssert(!str_contains($client, 'const plans = window.allFeePlansData || [];'), 'Edit Student still renders the institution-wide fee-plan catalogue.');
contractAuthAssert(!str_contains($client, 'window.addEditFeePlanRow({ fee_plan_id: defaultPlanId })'), 'Failed assignment fetch still reconstructs a financial contract from the legacy primary plan.');
contractAuthAssert(!str_contains($client, 'The authoritative fee-package assignment is missing.'), 'A stale legacy primary plan still blocks an authorized user from initializing the authoritative contract.');
contractAuthAssert(str_contains($client, 'const installmentCount = 8;'), 'Readmission tuition packages do not receive the standard eight-installment default.');
contractAuthAssert(str_contains($client, 'packageAmount / count'), 'Readmission installment amounts are not derived from the selected package total.');
contractAuthAssert(str_contains($client, '[initial_installment_count]'), 'Readmission editor does not expose the number of installments due now.');
contractAuthAssert(str_contains($client, 'installmentAmount * dueNow'), 'Readmission first invoice does not combine every installment selected as due now.');
contractAuthAssert(str_contains($service, 'saveAssignmentsAndGenerateInvoices('), 'The initial readmission fee contract does not generate its first invoices.');
contractAuthAssert(str_contains($service, "plan_type'] ?? '')) !== 'scholarship'"), 'New base-package choices still expose scholarship packages instead of the concession workflow.');
contractAuthAssert(str_contains($client, "editForm.dataset.feePlansState = 'loading'"), 'Edit Student does not hold submission while the authoritative financial contract loads.');
contractAuthAssert(str_contains($client, "setFeePlanLoadState('failed'"), 'Edit Student has no fail-closed profile-only state for a failed financial-contract fetch.');
contractAuthAssert(str_contains($client, "if (hiddenPrimary) hiddenPrimary.disabled = true"), 'Failed financial loading can still submit the legacy primary plan field.');
contractAuthAssert(str_contains($client, 'discount-policy-input'), 'Edit Student does not preserve the assignment-bound discount policy identity.');
contractAuthAssert(str_contains($client, 'discount_policy_snapshot'), 'Edit Student does not render the immutable discount-policy snapshot.');
contractAuthAssert(str_contains($plans, 'allowedExistingPolicyIds'), 'StudentFeePlanService cannot preserve an archived policy already bound to a contract.');

echo "Student fee-contract authorization checks passed.\n";
