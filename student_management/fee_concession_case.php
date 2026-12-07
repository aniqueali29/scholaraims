<?php

require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null);
require_once __DIR__ . '/../includes/FeeExemptionService.php';

$institution = requireInstitutionApproval($conn);
$institutionId = (int)$institution['id'];
$sessionId = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$canApprove = checkPermission('approve_fee_exemption');
$canManageStaff = checkPermission('staff_management');
$canManageAssignments = $canApprove && $canManageStaff;

if (!$canApprove && !$canManageAssignments) {
    http_response_code(403);
    exit('Access denied: Approve Fee Concessions permission is required.');
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$caseId = (int)($_GET['id'] ?? $_POST['exemption_id'] ?? 0);
$service = new FeeExemptionService($conn, $institutionId, $sessionId);
$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = (string)($_SESSION['email'] ?? '');

$case = $service->getCaseFile($caseId, $userId, $canManageAssignments);
if (!$case) {
    http_response_code(404);
    exit('Concession case file not found.');
}
$request = $case['request'];
$concessionName = static fn($value): string => (string)$value === 'LumpSum10' ? 'Lump-sum 10%' : (string)$value;
$feeScopeLabel = match ((string)($request['requested_fee_scope'] ?? '')) {
    'admission' => 'Admission fee only',
    'tuition' => 'Tuition fee package only',
    'both' => 'Admission and tuition fee packages',
    default => (string)$request['requested_concession_type'] === 'Exempted' ? 'Admission and tuition fee packages (legacy request)' : 'Tuition fee package',
};
$assignees = $case['assignees'] ?? [];
$isPending = ($request['status'] === 'pending');
$eligibleApprovers = ($canManageAssignments && $isPending) ? $service->getEligibleApprovers((int)$request['requested_by_user_id']) : [];

// Strict authorization check for all requests
if ($case['view_denied_reason'] === 'requester_self_decision') {
    $service->recordDecisionDenied($caseId, (int)$request['student_id'], $userId, $userEmail, 'requester_self_decision', 'Requester cannot view or decide own pending concession case.');
    http_response_code(403);
    exit('Access denied: Requesters cannot approve or reject their own concession requests.');
}
if ($case['view_denied_reason'] === 'unassigned_approver') {
    $service->recordDecisionDenied($caseId, (int)$request['student_id'], $userId, $userEmail, 'unassigned_approver', 'Unassigned user attempted to view concession case.');
    http_response_code(403);
    exit('Access denied: You are not an assigned approver for this concession case.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION['fee_concession_case_flash'] = ['danger', 'Invalid or expired security token. Please try again.'];
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'assign_approvers') {
            if (!$canManageAssignments) {
                $_SESSION['fee_concession_case_flash'] = ['danger', 'Staff management and concession approval permissions are required to assign approvers.'];
            } elseif ($userId === (int)$request['requested_by_user_id']) {
                $_SESSION['fee_concession_case_flash'] = ['danger', 'Requesters cannot assign approvers to their own concession requests.'];
            } else {
                $submittedIds = (array)($_POST['approver_user_ids'] ?? []);
                $result = $service->assignApprovers($caseId, $submittedIds, $userId, $userEmail, true);
                $_SESSION['fee_concession_case_flash'] = [
                    ($result['status'] ?? '') === 'success' ? 'success' : 'danger',
                    (string)($result['message'] ?? 'Unable to update approver assignments.')
                ];
            }
        } elseif (!empty($case['assignment_required'])) {
            $_SESSION['fee_concession_case_flash'] = ['danger', 'Targeted staff assignment is required before this concession request can be decided.'];
        } else {
            $result = $action === 'approve_fee_exemption'
                ? $service->approve($caseId, $userId, $userEmail, true)
                : ($action === 'reject_fee_exemption'
                    ? $service->reject($caseId, trim((string)($_POST['reason'] ?? '')), $userId, $userEmail, true)
                    : ['status' => 'error', 'message' => 'Invalid concession decision.']);
            $_SESSION['fee_concession_case_flash'] = [($result['status'] ?? '') === 'success' ? 'success' : 'danger', (string)($result['message'] ?? 'Unable to update the request.')];
        }
    }
    header('Location: ' . getAppBaseUrl() . 'fee-concession-case?id=' . $caseId);
    exit;
}

$summary = $case['summary'];
$flash = $_SESSION['fee_concession_case_flash'] ?? null;
unset($_SESSION['fee_concession_case_flash']);
$status = strtolower((string)$request['status']);
$institutionName = (string)($institution['institution_name'] ?? 'ScholarAIMS');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$assetBase = getAppBaseUrl() . 'student_management/';
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$money = static fn($value): string => number_format((float)$value, 2);

if (isset($_GET['print'])) {
    $recorded = (new AuditEventService($conn))->record([
        'institution_id' => $institutionId,
        'actor_user_id' => $userId > 0 ? $userId : null,
        'actor_email' => $userEmail,
        'action_code' => 'FEE_CONCESSION_CASE_EXPORTED',
        'module' => 'finance',
        'target_type' => 'exemption',
        'target_id' => (string)$caseId,
        'target_label' => (string)$request['authority_reference'],
        'outcome' => 'success',
        'severity' => 'notice',
        'retention_class' => 'critical',
        'summary' => 'Exported fee concession approval case file.',
        'metadata' => [
            'student_id' => (int)$request['student_id'],
            'session_id' => (int)$request['session_id'],
            'request_number' => (string)$request['authority_reference'],
            'requested_concession_type' => (string)$request['requested_concession_type'],
            'status' => (string)$request['status'],
            'assigned_approvers' => $case['assigned_names'] ?? [],
        ],
    ]);
    if (!$recorded) {
        http_response_code(500);
        exit('The case file was not exported because its audit event could not be recorded.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Concession Case <?= $h($request['authority_reference']) ?></title>
    <link href="<?= $h($assetBase) ?>assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($assetBase) ?>assets/vendors/font-awesome-6/css/all.min.css">
    <style nonce="<?= CSP_NONCE ?>">
        @page { size: A4 portrait; margin: 10mm; }
        body { background:#eef3fb; color:#17233c; font-size:14px; }
        .case-sheet { max-width:1000px; margin:24px auto; background:#fff; border-radius:16px; box-shadow:0 8px 30px rgba(26,54,93,.10); overflow:hidden; }
        .case-head { padding:28px 32px; border-bottom:2px solid #e8eef8; }
        .case-body { padding:28px 32px; }
        .label { color:#64748b; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
        .value { font-weight:600; margin-top:3px; overflow-wrap:anywhere; }
        .info-card { border:1px solid #dfe7f3; border-radius:12px; padding:16px; height:100%; }
        .amount-card { background:#f6f9ff; border:1px solid #d9e6ff; border-radius:12px; padding:15px; }
        .timeline { border-left:2px solid #d7e2f2; margin-left:7px; padding-left:20px; }
        .timeline-item { position:relative; margin-bottom:18px; }
        .timeline-item::before { content:""; position:absolute; width:12px; height:12px; background:#1769ff; border-radius:50%; left:-27px; top:4px; }
        .status-stamp { font-weight:800; letter-spacing:.08em; border:2px solid currentColor; border-radius:8px; padding:7px 12px; text-transform:uppercase; }
        .decision-box { border-top:1px solid #dfe7f3; margin-top:24px; padding-top:22px; }
        .decision-actions { display:grid; grid-template-columns:minmax(240px, .8fr) minmax(420px, 1.7fr); gap:14px; }
        .decision-action { border:1px solid #dfe7f3; border-radius:12px; padding:16px; background:#f8fafc; }
        .decision-action-approve { border-color:#b7e4c7; background:#f1fbf5; }
        .decision-action-reject { border-color:#fecdd3; background:#fff7f8; }
        .reject-form { display:grid; grid-template-columns:minmax(220px, 1fr) auto; gap:10px; }
        @media (max-width: 800px) {
            .decision-actions, .reject-form { grid-template-columns:1fr; }
        }
        @media print {
            html, body { width:190mm; }
            body { background:#fff; font-size:11px; }
            .container-fluid { padding:0 !important; }
            .case-sheet { width:190mm; max-width:190mm; margin:0; box-shadow:none; border-radius:0; }
            .no-print, .alert { display:none !important; }
            .case-head { padding:8mm 7mm 5mm; }
            .case-body { padding:5mm 7mm; }
            .case-head h1 { font-size:20px; }
            .info-card { padding:10px; }
            .amount-card { padding:9px; }
            .case-body .mb-4 { margin-bottom:12px !important; }
            .case-body .mb-3 { margin-bottom:8px !important; }
            .case-body .g-4, .case-body .g-3 { --bs-gutter-y:8px; }
            .timeline-item { margin-bottom:8px; }
            .info-card, .amount-card { break-inside:avoid; }
        }
    </style>
</head>
<body>
<div class="container-fluid px-3">
    <div class="d-flex justify-content-end align-items-center gap-2 py-3 no-print" style="max-width:1000px;margin:auto">
        <a href="<?= $h(getAppBaseUrl()) ?>fee-concession-case?id=<?= $caseId ?>&amp;print=1" class="btn btn-primary rounded-pill"><i class="fas fa-file-pdf me-1"></i>Export / Print PDF</a>
    </div>

    <article class="case-sheet">
        <header class="case-head d-flex justify-content-between align-items-start gap-3">
            <div>
                <div class="text-primary fw-bold text-uppercase small"><?= $h($institutionName) ?></div>
                <h1 class="h3 fw-bold mb-1">Concession Approval Case File</h1>
                <div class="text-muted">Reference <?= $h($request['authority_reference']) ?></div>
            </div>
            <?php if (!empty($case['assignment_required'])): ?>
                <span class="status-stamp text-warning border-warning">Assignment Required</span>
            <?php else: ?>
                <span class="status-stamp text-<?= $status === 'approved' ? 'success' : ($status === 'rejected' ? 'danger' : 'warning') ?>"><?= $h($status) ?></span>
            <?php endif; ?>
        </header>

        <div class="case-body">
            <?php if ($flash): ?><div class="alert alert-<?= $h($flash[0]) ?> no-print"><?= $h($flash[1]) ?></div><?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-md-6"><div class="info-card">
                    <h2 class="h6 fw-bold mb-3"><i class="fas fa-user-graduate text-primary me-2"></i>Student and Admission</h2>
                    <div class="row g-3">
                        <div class="col-6"><div class="label">Student</div><div class="value"><?= $h($request['student_name']) ?></div></div>
                        <div class="col-6"><div class="label">Roll / Reference</div><div class="value"><?= $h($request['admission_roll_number'] ?: $request['roll_no']) ?></div></div>
                        <div class="col-6"><div class="label">Father Name</div><div class="value"><?= $h($request['father_name'] ?: '-') ?></div></div>
                        <div class="col-6"><div class="label">Session</div><div class="value"><?= $h($request['session_name']) ?></div></div>
                        <div class="col-6"><div class="label">Program</div><div class="value"><?= $h($request['technology_name'] ?: $request['department_name']) ?></div></div>
                        <div class="col-6"><div class="label">Placement</div><div class="value"><?= $h(trim($request['class_name'] . ' / ' . ($request['section'] ?: '-') . ' / ' . $request['shift'], ' /')) ?></div></div>
                    </div>
                </div></div>
                <div class="col-md-6"><div class="info-card">
                    <h2 class="h6 fw-bold mb-3"><i class="fas fa-file-signature text-primary me-2"></i>Request Evidence</h2>
                    <div class="mb-3"><div class="label">Requested Concession</div><div class="value fs-5 text-primary"><?= in_array(($request['adjustment_mode'] ?? ''), ['future_amendment', 'settled_reversal'], true) ? $h($concessionName((string)$request['previous_concession_type'])) . ' → ' : '' ?><?= $h($concessionName($request['requested_concession_type'])) ?></div></div>
                    <?php if (($request['adjustment_mode'] ?? '') === 'future_amendment'): ?><div class="alert alert-info py-2 small">Future tuition amendment. Paid invoices remain unchanged. The approval step checks the current contract and payment ledger again.</div><?php endif; ?>
                    <?php if (($request['adjustment_mode'] ?? '') === 'paid_lump_sum_10'): ?><div class="alert alert-info py-2 small">10% lump-sum tuition correction. The paid invoice and captured payment remain unchanged; approval reduces only the tuition contract balance.</div><?php endif; ?>
                    <?php if (($request['adjustment_mode'] ?? '') === 'settled_reversal'): ?><div class="alert alert-warning py-2 small">Settled tuition concession removal. Approval restores the full tuition contract and issues a separate charge. The original paid invoice and receipt remain unchanged.</div><?php endif; ?>
                    <?php if (($request['adjustment_mode'] ?? 'standard') === 'paid_advance_two_months'): ?>
                    <div class="alert alert-info py-2 small">Paid tuition advance correction: the captured first installment will be itemized as two half-fee months. The still-unpaid second installment will be cancelled. The admission payment remains unchanged. Future tuition installments become half-rate. Approval rechecks every amount and payment before applying these changes.</div>
                    <?php endif; ?>
                    <?php if (($request['adjustment_mode'] ?? 'standard') === 'paid_mixed_three_months'): ?>
                    <div class="alert alert-info py-2 small">Mixed paid-invoice correction: the combined admission and first tuition receipt stays at its captured amount. The next paid tuition receipt covers two half-fee installments, and the duplicate unpaid third invoice is cancelled. Five future tuition installments remain at the half rate. Approval rechecks the contract, invoice items, and captured payments.</div>
                    <?php endif; ?>
                    <?php if (($request['adjustment_mode'] ?? 'standard') === 'paid_mixed_first_month'): ?>
                    <div class="alert alert-info py-2 small">Combined paid-invoice correction: the captured admission and first half-fee tuition payment remain unchanged. Open and future tuition installments become half-rate. Approval rechecks the contract, invoice items, and captured payment.</div>
                    <?php endif; ?>
                    <div class="mb-3"><div class="label">Applies To</div><div class="value fw-bold"><?= $h($feeScopeLabel) ?></div></div>
                    <div class="mb-3"><div class="label">Reason</div><div class="value"><?= nl2br($h($request['reason'])) ?></div></div>
                    <div class="mb-3"><div class="label">Office Order / External Reference</div><div class="value"><?= $h($request['external_reference'] ?: 'Not provided') ?></div></div>
                    <div><div class="label">Assigned Approvers</div><div class="value"><?= $h(!empty($case['assigned_names']) ? implode(', ', $case['assigned_names']) : 'None (Assignment required)') ?></div></div>
                </div></div>
            </div>

            <h2 class="h6 fw-bold mb-3"><i class="fas fa-calculator text-primary me-2"></i>Financial Impact</h2>
            <?php if (!empty($case['held_tuition_contract'])): ?>
                <div class="alert alert-info py-2 small">Tuition billing is on hold until the admission balance is paid. This decision applies to the full tuition contract of <?= $h($currency) ?> <?= $money($case['held_tuition_contract']['contract_gross_amount']) ?> before its first invoice is issued.</div>
            <?php endif; ?>
            <?php if (!empty($case['future_amendment_error'])): ?><div class="alert alert-warning py-2 small">This amendment cannot currently be applied: <?= $h($case['future_amendment_error']) ?></div><?php endif; ?>
            <?php if (!empty($case['future_amendment']['settled_reversal'])): ?><div class="alert alert-warning py-2 small">Additional tuition invoice on approval: <?= $h($currency) ?> <?= $money($case['future_amendment']['additional_due']) ?>. Due 10 days after approval. Paid invoices remain unchanged.</div>
            <?php elseif (!empty($case['future_amendment'])): ?><div class="alert alert-light border py-2 small">Unpaid invoices: <?= $h($currency) ?> <?= $money($case['future_amendment']['unpaid_before']) ?> → <?= $h($currency) ?> <?= $money($case['future_amendment']['unpaid_after']) ?>. Unissued fees: <?= $h($currency) ?> <?= $money($case['future_amendment']['unissued_before']) ?> → <?= $h($currency) ?> <?= $money($case['future_amendment']['unissued_after']) ?>.</div><?php endif; ?>
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3"><div class="amount-card"><div class="label"><?= in_array(($request['adjustment_mode'] ?? ''), ['future_amendment', 'settled_reversal'], true) ? 'Tuition Gross' : 'Gross Fees' ?></div><div class="value fs-5"><?= $h($currency) ?> <?= $money($summary['gross_amount']) ?></div></div></div>
                <div class="col-6 col-lg-3"><div class="amount-card"><div class="label"><?= ($request['adjustment_mode'] ?? '') === 'settled_reversal' ? 'Concession Remaining' : (($request['adjustment_mode'] ?? '') === 'future_amendment' ? 'Total Contract Discount' : ($status === 'approved' ? 'Applied Concession' : 'Requested Concession')) ?></div><div class="value fs-5 text-danger">- <?= $h($currency) ?> <?= $money($summary['requested_discount']) ?></div></div></div>
                <div class="col-6 col-lg-3"><div class="amount-card"><div class="label"><?= $status === 'approved' ? 'Net Payable' : 'Projected Payable' ?></div><div class="value fs-5 text-primary"><?= $h($currency) ?> <?= $money($summary['projected_payable']) ?></div></div></div>
                <div class="col-6 col-lg-3"><div class="amount-card"><div class="label">Already Paid</div><div class="value fs-5"><?= $h($currency) ?> <?= $money($summary['paid_amount']) ?></div></div></div>
            </div>

            <div class="row g-4">
                <div class="col-md-7">
                    <h2 class="h6 fw-bold mb-3"><i class="fas fa-clock-rotate-left text-primary me-2"></i>Decision Timeline</h2>
                    <div class="timeline">
                        <div class="timeline-item"><strong>Requested by <?= $h($request['requested_by_name'] ?: 'System user') ?></strong><div class="text-muted small"><?= $h($request['requested_at']) ?></div></div>
                        <?php if (!empty($case['assigned_names'])): ?>
                            <div class="timeline-item"><strong>Assigned to <?= $h(implode(', ', $case['assigned_names'])) ?></strong><div class="text-muted small">Targeted approver assignment (First decision wins)</div></div>
                        <?php endif; ?>
                        <?php if ($status === 'approved'): ?><div class="timeline-item"><strong>Approved by <?= $h($request['approved_by_name'] ?: 'Authorized user') ?></strong><div class="text-muted small"><?= $h($request['approved_at']) ?></div></div><?php endif; ?>
                        <?php if ($status === 'rejected'): ?><div class="timeline-item"><strong>Rejected by <?= $h($request['rejected_by_name'] ?: 'Authorized user') ?></strong><div class="text-muted small"><?= $h($request['rejected_at']) ?></div><div class="mt-1"><?= $h($request['rejection_reason']) ?></div></div><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="label">Document Control</div>
                    <div class="small mt-2">Generated from tenant-scoped ScholarAIMS records on <?= $h(date('Y-m-d H:i:s')) ?>.</div>
                    <div class="small text-muted mt-2">This document records the case. The authenticated system decision remains authoritative.</div>
                </div>
            </div>

            <?php 
            $isAssignedPendingApprover = false;
            foreach ($assignees as $a) {
                if ((int)$a['approver_user_id'] === $userId && $a['assignment_status'] === 'pending') {
                    $isAssignedPendingApprover = true;
                    break;
                }
            }
            ?>
            <?php if ($status === 'pending'): ?>
                <?php if (!empty($case['assignment_required'])): ?>
                    <div class="alert alert-warning rounded-3 mt-4 no-print border-0 shadow-sm">
                        <i class="fas fa-triangle-exclamation me-1"></i> <strong>Assignment required:</strong> This legacy concession request does not have assigned staff approvers. An administrator must assign eligible staff before it can be decided.
                    </div>
                <?php elseif ($isAssignedPendingApprover): ?>
                    <section class="decision-box no-print">
                        <h2 class="h6 fw-bold mb-3">Authority Decision</h2>
                        <div class="decision-actions">
                            <div class="decision-action decision-action-approve">
                                <div class="fw-bold mb-1"><?= ($request['adjustment_mode'] ?? '') === 'settled_reversal' ? 'Approve removal and new charge' : (($request['adjustment_mode'] ?? '') === 'future_amendment' ? 'Approve future amendment' : 'Approve concession') ?></div>
                                <div class="small text-muted mb-3"><?= ($request['adjustment_mode'] ?? '') === 'settled_reversal' ? 'Issue the additional tuition charge without changing the paid invoice.' : (($request['adjustment_mode'] ?? '') === 'future_amendment' ? 'Change only unpaid and unissued tuition. Paid invoices remain unchanged.' : 'Apply this concession to the eligible fees.') ?> First decision finalizes the case.</div>
                                <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="exemption_id" value="<?= $caseId ?>">
                                <input type="hidden" name="action" value="approve_fee_exemption">
                                    <button class="btn btn-success rounded-pill px-4" type="submit" <?= !empty($case['future_amendment_error']) ? 'disabled' : '' ?>><i class="fas fa-check me-1"></i>Approve and Apply</button>
                                </form>
                            </div>
                            <div class="decision-action decision-action-reject">
                                <div class="fw-bold mb-1">Reject request</div>
                                <div class="small text-muted mb-3">A clear rejection reason is required for the audit record.</div>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="exemption_id" value="<?= $caseId ?>">
                                    <input type="hidden" name="action" value="reject_fee_exemption">
                                    <input class="form-control" name="reason" minlength="5" maxlength="500" required placeholder="Enter rejection reason">
                                    <button class="btn btn-outline-danger rounded-pill px-4" type="submit"><i class="fas fa-xmark me-1"></i>Reject</button>
                                </form>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if ($canManageAssignments && $isPending && $userId !== (int)$request['requested_by_user_id']): ?>
                    <section class="card shadow-sm border-0 rounded-3 mt-4 no-print" id="assignApproversSection">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center py-2 px-3">
                            <h2 class="h6 fw-bold mb-0 text-dark">
                                <i class="fas fa-user-shield text-primary me-2"></i><?= !empty($case['assignment_required']) ? 'Assign Approvers' : 'Reassign Approvers' ?>
                            </h2>
                            <span class="badge bg-secondary"><?= count($eligibleApprovers) ?> eligible</span>
                        </div>
                        <div class="card-body p-3">
                            <p class="small text-muted mb-3">
                                <?= !empty($case['assignment_required'])
                                    ? 'Select one or more eligible staff members with fee-concession approval authority to activate this request.'
                                    : 'Update targeted approver assignments. Removed pending approvers will be closed and newly selected staff will be notified.' ?>
                            </p>
                            <form method="post" id="assignApproversForm">
                                <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="exemption_id" value="<?= $caseId ?>">
                                <input type="hidden" name="action" value="assign_approvers">

                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm mb-2" id="approverFilterInput" placeholder="Filter eligible staff..." autocomplete="off">
                                </div>
                                <div class="border rounded p-2 bg-white" style="max-height: 200px; overflow-y: auto;" id="approverCheckboxesContainer">
                                    <?php
                                    $assignedUserIds = array_map(static fn($a) => (int)$a['approver_user_id'], array_filter($assignees, static fn($a) => $a['assignment_status'] === 'pending'));
                                    foreach ($eligibleApprovers as $ea):
                                        $isChecked = in_array((int)$ea['id'], $assignedUserIds, true);
                                    ?>
                                        <div class="form-check approver-option py-1" data-label="<?= strtolower($h($ea['name'] . ' ' . $ea['designation'] . ' ' . $ea['email'])) ?>">
                                            <input class="form-check-input" type="checkbox" name="approver_user_ids[]" value="<?= (int)$ea['id'] ?>" id="assign_app_<?= (int)$ea['id'] ?>" <?= $isChecked ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="assign_app_<?= (int)$ea['id'] ?>">
                                                <strong><?= $h($ea['name']) ?></strong>
                                                <?php if (!empty($ea['designation'])): ?><span class="text-muted">(<?= $h($ea['designation']) ?>)</span><?php endif; ?>
                                                <span class="text-muted d-block small"><?= $h($ea['email']) ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (empty($eligibleApprovers)): ?>
                                        <div class="text-muted small py-2">No eligible staff found with fee concession approval authority.</div>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-3">
                                    <span class="small text-muted" id="approverSelectionCount"></span>
                                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3" <?= empty($eligibleApprovers) ? 'disabled' : '' ?>>
                                        <i class="fas fa-save me-1"></i><?= !empty($case['assignment_required']) ? 'Assign Approvers' : 'Update Assignments' ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>
                    <script nonce="<?= CSP_NONCE ?>">
                    (function() {
                        var searchInput = document.getElementById('approverFilterInput');
                        var container = document.getElementById('approverCheckboxesContainer');
                        var countEl = document.getElementById('approverSelectionCount');
                        function updateCount() {
                            if (!container || !countEl) return;
                            var checked = container.querySelectorAll('input[type="checkbox"]:checked').length;
                            countEl.textContent = checked + ' approver(s) selected';
                        }
                        if (searchInput && container) {
                            searchInput.addEventListener('input', function() {
                                var term = searchInput.value.toLowerCase().trim();
                                var items = container.querySelectorAll('.approver-option');
                                items.forEach(function(item) {
                                    var text = item.getAttribute('data-label') || '';
                                    item.style.display = (!term || text.indexOf(term) !== -1) ? '' : 'none';
                                });
                            });
                        }
                        if (container) {
                            container.addEventListener('change', updateCount);
                            updateCount();
                        }
                    })();
                    </script>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </article>
</div>
<?php if (isset($_GET['print'])): ?>
<script nonce="<?= CSP_NONCE ?>">window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
