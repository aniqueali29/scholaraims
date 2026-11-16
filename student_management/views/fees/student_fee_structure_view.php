<?php
require_once __DIR__ . '/../layout/page_header.php';
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$money = static fn($value): string => number_format((float)$value, 2);
$base = getAppBaseUrl();
$ready = ($account['status'] ?? '') === 'success';
$student = $ready ? $account['student'] : null;
$assignments = $ready ? $account['editor']['assignments'] : [];
$plans = $ready ? $account['editor']['plans'] : [];
$ledger = $ready ? $account['ledger'] : [];
$expectedIds = array_map(static fn(array $row): int => (int)$row['id'], $assignments);
sort($expectedIds);
$expectedIds = implode(',', $expectedIds);
$contractTotalKnown = !array_filter($assignments, static fn(array $row): bool => $row['contract_net_amount'] === null);
$contractTotal = array_sum(array_map(static fn(array $row): float => (float)($row['contract_net_amount'] ?? 0), $assignments));
$canEdit = $ready && $canManage && $account['can_change_packages'];
$postUrl = $base . 'student_management/student_fee_structure.php';
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?= $h(getAssetVersion()) ?>">
<div class="sa-module-page fee-structure-page">
    <?php renderPageHeader([
        'icon' => 'fas fa-layer-group',
        'title' => 'Student Fees & Concessions',
        'subtitle' => 'Review fee contracts, concession decisions, issued charges, and payments.',
    ]); ?>

    <?php if ($notice): ?><div class="alert alert-<?= $h($notice[0]) ?>" role="status"><?= $h($notice[1]) ?></div><?php endif; ?>

    <section class="fee-structure-panel fee-structure-search mb-4">
        <form method="get" action="<?= $h($base) ?>student-fee-structure" data-native-submit class="fee-structure-search-form">
            <div class="fee-structure-search-field"><label for="structureSearch">Find a student</label><div class="fee-structure-input-wrap"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input class="form-control" id="structureSearch" name="q" maxlength="80" value="<?= $h($query) ?>" placeholder="Search student name or roll number"></div></div>
            <button class="btn btn-primary" type="submit">Search accounts</button>
            <?php if ($query !== ''): ?><a class="btn btn-outline-secondary" href="<?= $h($base) ?>student-fee-structure">Clear</a><?php endif; ?>
        </form>
        <p class="fee-structure-search-help mb-0">Select an account to review its packages and billing position.</p>
    </section>

    <?php if ($account && !$ready): ?><div class="alert alert-warning"><?= $h($account['message'] ?? 'Unable to load this student account.') ?></div><?php endif; ?>

    <?php if (!$ready): ?>
        <section class="fee-structure-panel fee-structure-results">
            <div class="fee-structure-panel-head"><div><h2><?= $query !== '' ? 'Search results' : 'Recently assigned students' ?></h2><p><?= $query !== '' ? 'Matching students in the active session' : 'Recent accounts with assigned fee packages' ?></p></div><span class="fee-structure-count"><?= count($candidates) ?> shown</span></div>
            <div class="fee-structure-directory">
                <?php if ($candidates): ?>
                    <div class="fee-structure-directory-head" aria-hidden="true"><span>Student</span><span>Roll number</span><span>Fee packages</span><span>Action</span></div>
                    <?php foreach ($candidates as $candidate): ?>
                        <a class="fee-structure-directory-row" href="<?= $h($base) ?>student-fee-structure?student_id=<?= (int)$candidate['id'] ?>">
                            <span class="fee-structure-person"><span class="fee-structure-avatar" aria-hidden="true"><i class="fas fa-user-graduate"></i></span><strong><?= $h($candidate['name']) ?></strong></span>
                            <span class="fee-structure-roll"><?= $h($candidate['roll_no']) ?></span>
                            <span><span class="fee-structure-package-count"><?= (int)$candidate['package_count'] ?> <?= (int)$candidate['package_count'] === 1 ? 'package' : 'packages' ?></span></span>
                            <span class="fee-structure-view">View structure <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?><div class="text-center py-5"><i class="fas fa-user-magnifying-glass text-primary fs-3 mb-3" aria-hidden="true"></i><h3 class="h6 fw-bold">No student accounts found</h3><p class="text-muted small mb-0"><?= $query !== '' ? 'Try a different name or roll number.' : 'Search for a student to review their fee structure.' ?></p></div><?php endif; ?>
            </div>
        </section>
    <?php else: ?>
        <section class="fee-structure-panel fee-structure-account-head mb-3">
            <div class="fee-structure-person"><span class="fee-structure-avatar" aria-hidden="true"><i class="fas fa-user-graduate"></i></span><div><h2 class="h5 fw-bold mb-1"><?= $h($student['name']) ?></h2><span class="fee-structure-roll"><?= $h($student['roll_no']) ?></span></div></div>
            <a class="btn btn-outline-primary btn-sm" href="<?= $h($base) ?>student-fee-structure<?= $query !== '' ? '?q=' . rawurlencode($query) : '' ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i> Back to students</a>
        </section>
        <div class="fee-structure-metrics mb-4" aria-label="Student fee position">
            <article class="fee-structure-metric"><span class="fee-structure-metric-icon is-primary"><i class="fas fa-file-contract" aria-hidden="true"></i></span><span>Contract net</span><strong><?= $contractTotalKnown ? 'Rs. ' . $money($contractTotal) : 'Unavailable' ?></strong></article>
            <article class="fee-structure-metric"><span class="fee-structure-metric-icon is-info"><i class="fas fa-file-invoice" aria-hidden="true"></i></span><span>Issued</span><strong>Rs. <?= $money($ledger['issued']) ?></strong></article>
            <article class="fee-structure-metric"><span class="fee-structure-metric-icon is-success"><i class="fas fa-circle-check" aria-hidden="true"></i></span><span>Received</span><strong>Rs. <?= $money($ledger['paid']) ?></strong></article>
            <article class="fee-structure-metric"><span class="fee-structure-metric-icon is-danger"><i class="fas fa-clock" aria-hidden="true"></i></span><span>Invoice balance</span><strong>Rs. <?= $money(max(0, (float)$ledger['issued'] - (float)$ledger['paid'])) ?></strong></article>
        </div>
        <?php if (!$account['can_change_packages']): ?><div class="alert alert-info"><?= $h($account['change_block_reason']) ?> Package editing is separate from concession requests below.</div><?php endif; ?>
        <section class="card shadow-sm border-0 mb-4 fee-structure-concessions">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center gap-2"><h2 class="h5 fw-bold mb-0"><i class="fas fa-percent text-primary me-2" aria-hidden="true"></i>Student concession</h2><span class="fee-structure-count"><?= $h($concessionOverview['current_type'] ?? 'None') ?></span></div>
            <div class="card-body p-4">
                <div class="fee-structure-concession-summary mb-4"><div><span class="text-muted small">Admission concession label</span><strong><?= $h($concessionOverview['current_type'] ?? 'None') ?></strong></div><p class="mb-0 small text-muted">The request history below is the approval record. Compare it with the contract amounts and invoices before treating a concession as applied. Recorded payments remain in the ledger.</p></div>
                <h3 class="h6 fw-bold mb-3">Request history</h3>
                <?php if (!empty($concessionOverview['requests'])): ?>
                    <div class="fee-structure-request-list mb-4">
                        <?php foreach ($concessionOverview['requests'] as $request): ?>
                            <div class="fee-structure-request-row">
                                <div><strong><?= $h($request['requested_concession_type']) ?><?= $request['requested_concession_type'] === 'Exempted' ? ' · ' . $h(ucfirst((string)($request['requested_fee_scope'] ?: 'both'))) : ' tuition' ?></strong><div class="small text-muted"><?= $h($request['authority_reference']) ?> · <?= $h(date('d M Y', strtotime((string)$request['requested_at']))) ?></div><div class="small text-muted mt-1"><?= $h($request['reason']) ?></div></div>
                                <span class="badge <?= $request['status'] === 'approved' ? 'text-bg-success' : ($request['status'] === 'pending' ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= $h(ucfirst((string)$request['status'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="small text-muted mb-4">No concession requests recorded for this admission.</p><?php endif; ?>
                <?php if ($canRequestConcession && ($concessionOverview['current_type'] ?? 'None') === 'None' && empty($concessionOverview['has_pending']) && empty($concessionOverview['has_approved'])): ?>
                    <div class="fee-structure-request-form"><h3 class="h6 fw-bold mb-1">Request a concession</h3><p class="small text-muted mb-3">Quarter is 25%, Half is 50%, Full is 75%, and Exempted is 100%. The approver decides whether it applies.</p>
                        <form method="get" action="<?= $h($base) ?>student-fee-structure" data-native-submit class="row g-3">
                            <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
                            <div class="col-md-6 col-xl-4"><label class="form-label" for="preview_type">Concession</label><select class="form-select" name="preview_type" id="preview_type" required><option value="">Select</option><?php foreach (['Quarter' => 'Quarter · 25%', 'Half' => 'Half · 50%', 'Full' => 'Full · 75%', 'Exempted' => 'Exempted · 100%'] as $value => $label): ?><option value="<?= $h($value) ?>" <?= $previewType === $value ? 'selected' : '' ?>><?= $h($label) ?></option><?php endforeach; ?></select></div>
                            <div class="col-md-6 col-xl-4"><label class="form-label" for="preview_scope">Fee scope</label><select class="form-select" name="preview_scope" id="preview_scope"><option value="tuition" <?= $previewScope === 'tuition' ? 'selected' : '' ?>>Tuition only</option><option value="admission" <?= $previewScope === 'admission' ? 'selected' : '' ?>>Admission only</option><option value="both" <?= $previewScope === 'both' ? 'selected' : '' ?>>Admission and tuition</option></select><div class="form-text">Admission and both apply to Exempted only.</div></div>
                            <div class="col-md-6 col-xl-4 d-flex align-items-start pt-xl-4"><button class="btn btn-outline-primary" type="submit">Review billing impact</button></div>
                        </form>
                        <?php if ($concessionPreview): ?>
                            <?php if ($concessionPreview['status'] !== 'success'): ?><div class="alert alert-danger mt-3 mb-0"><?= $h($concessionPreview['message']) ?></div>
                            <?php else: ?>
                                <div class="fee-structure-preview mt-3" role="status"><strong><?= $h($concessionPreview['type']) ?> · <?= $h(ucfirst($concessionPreview['scope'])) ?></strong><div class="small mt-2"><?= (int)$concessionPreview['invoice_count'] ?> eligible unpaid invoices · estimated discount on issued invoices: Rs. <?= $money($concessionPreview['estimated_invoice_discount']) ?></div><div class="small text-muted mt-1">Future installments are reviewed by the approver. This estimate does not change charges or payments.</div>
                                    <?php if (!$concessionPreview['can_request']): ?><div class="small text-danger mt-2">Standard request unavailable: <?= (int)$concessionPreview['paid_invoice_count'] ?> targeted invoices have payment activity; <?= (int)$concessionPreview['late_invoice_count'] ?> have late fees<?= $concessionPreview['has_contract_discount'] ? '; an existing payment discount must be resolved' : '' ?>. Review the authorized finance correction workflow.</div><?php endif; ?>
                                </div>
                                <?php if ($concessionPreview['can_request'] && $concessionApprovers): ?>
                                    <form method="post" action="<?= $h($postUrl) ?>" data-native-submit class="row g-3 mt-1">
                                        <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>"><input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>"><input type="hidden" name="action" value="request_concession"><input type="hidden" name="concession_type" value="<?= $h($concessionPreview['type']) ?>"><input type="hidden" name="fee_scope" value="<?= $h($concessionPreview['scope']) ?>">
                                        <div class="col-md-6"><label class="form-label" for="approver_user_id">Independent approver</label><select class="form-select" name="approver_user_id" id="approver_user_id" required><option value="">Select approver</option><?php foreach ($concessionApprovers as $approver): ?><option value="<?= (int)$approver['id'] ?>"><?= $h($approver['name']) ?></option><?php endforeach; ?></select></div>
                                        <div class="col-md-6"><label class="form-label" for="external_reference">Office order reference <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" name="external_reference" id="external_reference" maxlength="150"></div>
                                        <div class="col-12"><label class="form-label" for="concession_reason">Reason for request</label><textarea class="form-control" name="reason" id="concession_reason" minlength="5" maxlength="500" rows="2" required placeholder="State the basis for the concession"></textarea></div>
                                        <div class="col-12"><button class="btn btn-primary" type="submit">Submit for approval</button></div>
                                    </form>
                                <?php elseif ($concessionPreview['can_request']): ?><div class="alert alert-warning mt-3 mb-0">No independent concession approver is available. Grant “Approve Fee Concessions” to another authorized staff member first.</div><?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php elseif (!empty($concessionOverview['has_pending'])): ?><div class="alert alert-warning mb-0">A concession request is awaiting approval. Another request cannot be submitted for this admission.</div>
                <?php elseif (($concessionOverview['current_type'] ?? 'None') !== 'None' || !empty($concessionOverview['has_approved'])): ?><div class="alert alert-light border mb-0">Changing or removing an approved concession needs an audited finance correction. Existing payments cannot be rewritten here.</div>
                <?php else: ?><p class="small text-muted mb-0">Requesting a concession requires the <strong>Student Fee Structure - Request Concessions</strong> permission.</p><?php endif; ?>
                <?php if ($canUsePaidCorrection && ($concessionOverview['current_type'] ?? 'None') === 'None'): ?><div class="small mt-3"><a href="<?= $h($base) ?>fee-paid-advance-concession?roll=<?= rawurlencode((string)$student['roll_no']) ?>">Review paid tuition Half Freeship correction</a> <span class="text-muted">(eligible installment schedules only)</span></div><?php endif; ?>
            </div>
        </section>
        <section class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center"><h2 class="h5 fw-bold mb-0"><i class="fas fa-layer-group text-primary me-2" aria-hidden="true"></i>Assigned packages</h2><span class="fee-structure-count"><?= count($assignments) ?> assigned</span></div>
            <div class="card-body p-4">
                <?php if (!$assignments): ?><p class="text-muted mb-0">No packages are assigned to this admission.</p><?php endif; ?>
                <?php foreach ($assignments as $assignment): ?>
                    <div class="fee-structure-assignment mb-3">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div><span class="fee-structure-purpose"><?= $h(ucfirst((string)$assignment['financial_purpose'])) ?></span><h3 class="h6 fw-bold mt-2 mb-1"><?= $h($assignment['plan_name']) ?></h3><div class="text-muted small"><?= $h(str_replace('_', ' ', ucfirst((string)$assignment['billing_mode']))) ?><?php if ($assignment['billing_mode'] === 'installments'): ?> · <?= (int)$assignment['installment_count'] ?> installments<?php endif; ?></div><div class="small mt-2 text-muted">First due: <?= $h($assignment['first_due_date'] ?: 'Not set') ?> · Next bill: <?= $h($assignment['next_due_date'] ?: 'Not scheduled') ?></div></div>
                            <div class="fee-structure-assignment-amount"><small>Contract amount</small><strong>Rs. <?= $money($assignment['contract_net_amount']) ?></strong></div>
                        </div>
                        <?php if ($canEdit): ?>
                            <form method="post" action="<?= $h($postUrl) ?>" data-native-submit class="row g-2 align-items-end mt-2">
                                <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>"><input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>"><input type="hidden" name="expected_assignment_ids" value="<?= $h($expectedIds) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
                                <div class="col-md-8"><label class="form-label small" for="reason-<?= (int)$assignment['id'] ?>">Reason for removal</label><input id="reason-<?= (int)$assignment['id'] ?>" class="form-control form-control-sm" name="reason" minlength="5" maxlength="500" placeholder="Required for audit trail" required></div><div class="col-md-4"><button class="btn btn-sm btn-outline-danger w-100" type="submit">Remove package</button></div>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php if ($canEdit): ?>
            <section class="card shadow-sm border-0"><div class="card-header bg-white py-3"><h2 class="h5 fw-bold mb-0">Add an eligible package</h2></div><div class="card-body p-4">
                <form method="post" action="<?= $h($postUrl) ?>" data-native-submit class="row g-3">
                    <input type="hidden" name="csrf_token" value="<?= $h($_SESSION['csrf_token']) ?>"><input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>"><input type="hidden" name="expected_assignment_ids" value="<?= $h($expectedIds) ?>"><input type="hidden" name="action" value="add">
                    <div class="col-lg-6"><label class="form-label fw-semibold" for="plan_id">Fee package</label><select class="form-select" name="plan_id" id="plan_id" required><option value="">Select package</option><?php foreach ($plans as $plan): ?><?php if (empty($plan['current_only'])): ?><option value="<?= (int)$plan['id'] ?>"><?= $h($plan['formatted_label']) ?> · Rs. <?= $money($plan['total_amount']) ?></option><?php endif; ?><?php endforeach; ?></select></div>
                    <div class="col-sm-6 col-lg-3"><label class="form-label fw-semibold" for="billing_mode">Billing mode</label><select class="form-select" name="billing_mode" id="billing_mode"><option value="annual">Annual</option><option value="one_time">Pay at once</option><option value="installments">Equal installments</option></select></div>
                    <div class="col-sm-6 col-lg-3"><label class="form-label fw-semibold" for="installment_count">Installments (if selected)</label><input class="form-control" type="number" name="installment_count" id="installment_count" min="2" max="14" value="8"></div>
                    <div class="col-sm-6"><label class="form-label fw-semibold" for="first_due_date">First due date</label><input class="form-control" type="date" name="first_due_date" id="first_due_date" value="<?= $h(date('Y-m-d')) ?>" required></div>
                    <div class="col-sm-6"><label class="form-label fw-semibold" for="reason">Reason / authorization reference</label><input class="form-control" name="reason" id="reason" minlength="5" maxlength="500" placeholder="Required for audit trail" required></div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">Add package</button></div>
                </form>
            </div></section>
        <?php elseif (!$canManage): ?><div class="alert alert-light border">You have view access. Package changes require the separate <strong>Student Fee Structure - Manage Packages</strong> permission.</div><?php endif; ?>
    <?php endif; ?>
</div>
