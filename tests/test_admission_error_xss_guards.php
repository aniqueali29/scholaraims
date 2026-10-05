<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$lifecycleModal = file_get_contents($root . '/student_management/views/students/modals/admission_lifecycle_modal.php');
$lifecycleAjax = file_get_contents($root . '/student_management/student_lifecycle_ajax.php');
$provisionalService = file_get_contents($root . '/includes/ProvisionalAdmissionService.php');
$paymentService = file_get_contents($root . '/includes/FeePaymentService.php');
$studentService = file_get_contents($root . '/includes/StudentService.php');
$credentialService = file_get_contents($root . '/includes/StudentCredentialService.php');

if (in_array(false, [$lifecycleModal, $lifecycleAjax, $provisionalService, $paymentService, $studentService, $credentialService], true)) {
    fwrite(STDERR, "Unable to read admission security sources.\n");
    exit(1);
}

$checks = [
    'Timeline remarks are escaped before preserving line breaks' => str_contains($lifecycleModal, "escapeLifecycleHtml(adm.remarks).replace(/\\\\n/g, '<br>')"),
    'Timeline identity fields are escaped' => str_contains($lifecycleModal, "escapeLifecycleHtml(adm.session_name || 'Academic Session')")
        && str_contains($lifecycleModal, "escapeLifecycleHtml(adm.roll_number || '-')"),
    'Roll-history reason is escaped' => str_contains($lifecycleModal, "escapeLifecycleHtml(r.reason || '-')"),
    'Refund-history reason is escaped' => str_contains($lifecycleModal, "escapeLifecycleHtml(rf.reason || '-')"),
    'Lifecycle endpoint logs exceptions server-side' => str_contains($lifecycleAjax, "error_log('Student lifecycle action failed ('"),
    'Lifecycle endpoint does not return exception text' => !str_contains($lifecycleAjax, "'message' => \$e->getMessage()"),
    'Provisional service separates domain exceptions' => substr_count($provisionalService, 'catch (DomainException $e)') >= 2,
    'Provisional runtime failures are generic' => str_contains($provisionalService, 'Unable to create the provisional admission. Please try again or contact an administrator.'),
    'Payment runtime failures are generic' => str_contains($paymentService, 'Unable to record the payment. Please try again or contact an administrator.'),
    'Student runtime failures are logged' => str_contains($studentService, "error_log('Final admission confirmation failed: '")
        && str_contains($studentService, "error_log('Student update failed: '"),
    'Credential runtime failures are generic' => str_contains($credentialService, 'Password reset failed. Please try again or contact an administrator.')
        && str_contains($credentialService, 'Batch credential reset failed. Please try again or contact an administrator.'),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) {
        $failed++;
    }
}

echo PHP_EOL . (count($checks) - $failed) . ' passed, ' . $failed . ' failed.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
