<?php

require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once __DIR__ . '/../includes/FeeExemptionService.php';

if (!checkPermission('paid_concession_correct') || !checkPermission('admission_lifecycle') || !checkPermission('fee_invoices')) {
    http_response_code(403);
    exit('Access denied: paid concession correction, admission and invoice permissions are required.');
}
$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$sessionId = (int)($institution['active_session_id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = (string)($_SESSION['email'] ?? '');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$service = new FeeExemptionService($conn, $institutionId, $sessionId);
$approvers = $service->getEligibleApprovers($userId);
$roll = trim((string)($_POST['roll'] ?? $_GET['roll'] ?? ''));
$roll = mb_substr($roll, 0, 60);
$student = null;
$preview = null;
$adjustmentMode = 'paid_advance_two_months';
$notice = null;
$caseId = 0;

if ($roll !== '' && $sessionId > 0) {
    $student = $service->findActiveStudentByRoll($roll, $sessionId);
    if ($student) {
        $firstMonthPreview = $service->previewPaidMixedFirstMonth((int)$student['student_id'], (int)$student['admission_id'], $sessionId);
        $preview = $firstMonthPreview;
        if (($preview['status'] ?? '') === 'success') {
            $adjustmentMode = 'paid_mixed_first_month';
        } else {
            $preview = $service->previewPaidAdvanceHalf((int)$student['student_id'], (int)$student['admission_id'], $sessionId);
        }
        if (($preview['status'] ?? '') !== 'success') {
            $mixedPreview = $service->previewPaidMixedHalf((int)$student['student_id'], (int)$student['admission_id'], $sessionId);
            if (($mixedPreview['status'] ?? '') === 'success') {
                $preview = $mixedPreview;
                $adjustmentMode = 'paid_mixed_three_months';
            } else {
                $preview = $firstMonthPreview;
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    if (!$student || ($preview['status'] ?? '') !== 'success') {
        $notice = ['danger', 'The student or fee schedule is not eligible for this correction.'];
    } else {
        $approverId = (int)($_POST['approver_user_id'] ?? 0);
        $validApproverIds = array_map(static fn(array $row): int => (int)$row['id'], $approvers);
        if (!in_array($approverId, $validApproverIds, true)) {
            $notice = ['danger', 'Select an authorized finance approver other than the requester.'];
        } else {
            $reason = trim((string)($_POST['reason'] ?? ''));
            $reference = trim((string)($_POST['evidence_reference'] ?? ''));
            $result = $service->request((int)$student['student_id'], (int)$student['admission_id'],
                $sessionId, 'Half', $reason, $reference, $userId, $userEmail, true,
                [$approverId], 'tuition', $adjustmentMode);
            $notice = [($result['status'] ?? '') === 'success' ? 'success' : 'danger',
                (string)($result['message'] ?? 'Unable to create the concession request.')];
            if (($result['status'] ?? '') === 'success') $caseId = (int)($result['exemption_id'] ?? 0);
        }
    }
}

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$money = static fn($value): string => number_format((float)$value, 2);
$base = getAppBaseUrl();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paid Tuition Half Freeship</title>
    <link href="<?= $h($base) ?>student_management/assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style nonce="<?= CSP_NONCE ?>">body{background:#f2f6fc;color:#17233c}.correction-card{max-width:800px;margin:32px auto;border:1px solid #dce5f3;border-radius:16px;background:#fff;padding:28px}.amount{font-weight:700;font-size:1.25rem}</style>
</head>
<body>
<main class="correction-card shadow-sm">
    <h1 class="h3 mb-2">Paid tuition Half Freeship</h1>
    <p class="text-muted">Request a controlled correction for paid tuition under Half Freeship. A separate finance approver must decide the request.</p>
    <?php if (checkPermission('student_fee_structure_view')): ?><p><a href="<?= $h($base) ?>student-fee-structure<?= $student ? '?student_id=' . (int)$student['student_id'] : '' ?>">Open the official Student Fee Structure page</a></p><?php endif; ?>
    <?php if ($notice): ?><div class="alert alert-<?= $h($notice[0]) ?>"><?= $h($notice[1]) ?><?php if ($caseId): ?> <a href="<?= $h($base) ?>fee-concession-case?id=<?= $caseId ?>">View case</a><?php endif; ?></div><?php endif; ?>
    <form method="get" class="row g-2 mb-4">
        <div class="col"><label for="roll" class="form-label">Student roll number</label><input id="roll" name="roll" class="form-control" maxlength="60" value="<?= $h($roll) ?>" required></div>
        <div class="col-auto d-flex align-items-end"><button class="btn btn-outline-primary" type="submit">Review account</button></div>
    </form>
    <?php if ($roll !== '' && !$student): ?><div class="alert alert-warning">No active admission matches this roll in the current session.</div><?php endif; ?>
    <?php if ($student): ?>
        <h2 class="h5"><?= $h($student['student_name']) ?> <small class="text-muted"><?= $h($student['roll_no']) ?></small></h2>
        <?php if (($preview['status'] ?? '') !== 'success'): ?>
            <div class="alert alert-warning"><?= $h($preview['message'] ?? 'This account needs a separate finance review.') ?></div>
        <?php else: ?>
            <?php $isFirstMonth = $adjustmentMode === 'paid_mixed_first_month'; $isMixed = in_array($adjustmentMode, ['paid_mixed_three_months', 'paid_mixed_first_month'], true); ?>
            <div class="row g-3 my-2">
                <div class="col-md-6"><div class="border rounded p-3 h-100"><div class="text-muted">Captured tuition, unchanged</div><div class="amount">Rs. <?= $money($preview['captured_tuition']) ?></div><small>Invoice #<?= (int)$preview['paid_invoice_id'] ?><?php if ($adjustmentMode === 'paid_mixed_three_months'): ?> and combined invoice #<?= (int)$preview['mixed_invoice_id'] ?><?php endif; ?></small></div></div>
                <div class="col-md-6"><div class="border rounded p-3 h-100"><div class="text-muted">Tuition after Half Freeship</div><div class="amount"><?= $isFirstMonth ? '1' : ($adjustmentMode === 'paid_mixed_three_months' ? '3' : '2') ?> × Rs. <?= $money($preview['half_monthly']) ?></div><small><?php if ($isFirstMonth): ?><?= (int)$preview['open_invoice_count'] ?> open tuition invoice(s) will each be reduced by 50%<?php else: ?>Duplicate unpaid invoice #<?= (int)$preview['unpaid_invoice_id'] ?> will be cancelled<?php endif; ?></small></div></div>
                <div class="col-md-6"><div class="border rounded p-3 h-100"><div class="text-muted">Future tuition</div><div class="amount"><?= (int)$preview['future_months'] ?> × Rs. <?= $money($preview['half_monthly']) ?></div><small>Rs. <?= $money($preview['future_tuition']) ?> remaining</small></div></div>
                <div class="col-md-6"><div class="border rounded p-3 h-100"><div class="text-muted">Half-fee tuition contract</div><div class="amount">Rs. <?= $money($preview['tuition_contract_net']) ?></div><small>Admission fee and captured bank payment stay intact</small></div></div>
            </div>
            <form method="post" class="mt-4">
                <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="roll" value="<?= $h($roll) ?>">
                <div class="mb-3"><label for="evidence_reference" class="form-label">Bank voucher / office order reference<?= $isMixed ? ' (if available)' : '' ?></label><input id="evidence_reference" name="evidence_reference" class="form-control" maxlength="150" <?= $isMixed ? '' : 'required' ?>></div>
                <div class="mb-3"><label for="reason" class="form-label">Correction reason</label><textarea id="reason" name="reason" class="form-control" minlength="5" maxlength="500" rows="3" required><?= $isMixed ? 'Management approved Half Freeship under Hafiz-e-Quran quota, effective from the first tuition charge.' : 'Half Freeship approved; captured tuition covers the first two half-fee months.' ?></textarea></div>
                <div class="mb-3"><label for="approver_user_id" class="form-label">Independent finance approver</label><select id="approver_user_id" name="approver_user_id" class="form-select" required><option value="">Select approver</option><?php foreach ($approvers as $approver): ?><option value="<?= (int)$approver['id'] ?>"><?= $h($approver['name']) ?></option><?php endforeach; ?></select></div>
                <button class="btn btn-primary" type="submit" <?= $approvers ? '' : 'disabled' ?>>Submit for approval</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
