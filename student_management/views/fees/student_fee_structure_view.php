<?php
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
<div class="container-fluid py-4 fee-structure-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small text-primary fw-semibold text-uppercase mb-1">Finance / Student accounts</div>
            <h1 class="h3 fw-bold mb-1"><i class="fas fa-layer-group text-primary me-2" aria-hidden="true"></i>Student Fee Structure</h1>
            <p class="text-muted mb-0">Review assigned packages and each student’s fee position.</p>
        </div>
        <span class="badge text-bg-light border px-3 py-2"><i class="fas fa-calendar-check text-primary me-1" aria-hidden="true"></i> Active session</span>
    </div>

    <?php if ($notice): ?><div class="alert alert-<?= $h($notice[0]) ?>" role="status"><?= $h($notice[1]) ?></div><?php endif; ?>

    <section class="card shadow-sm border-0 mb-4 fee-structure-search"><div class="card-body p-4">
        <div class="d-flex align-items-start gap-3 mb-3"><span class="fee-structure-search-icon"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span><div><h2 class="h5 fw-bold mb-1">Find a student account</h2><p class="small text-muted mb-0">Search the active session by student name or roll number.</p></div></div>
        <form method="get" action="<?= $h($base) ?>student-fee-structure" data-native-submit class="row g-2 align-items-end">
            <div class="col-md"><label class="visually-hidden" for="structureSearch">Student name or roll number</label><input class="form-control" id="structureSearch" name="q" maxlength="80" value="<?= $h($query) ?>" placeholder="Enter name or roll number"></div>
            <div class="col-md-auto"><button class="btn btn-primary px-4 w-100" type="submit"><i class="fas fa-magnifying-glass me-2" aria-hidden="true"></i>Search</button></div>
            <?php if ($query !== ''): ?><div class="col-md-auto"><a class="btn btn-outline-secondary w-100" href="<?= $h($base) ?>student-fee-structure">Clear</a></div><?php endif; ?>
        </form>
    </div></section>

    <?php if ($account && !$ready): ?><div class="alert alert-warning"><?= $h($account['message'] ?? 'Unable to load this student account.') ?></div><?php endif; ?>

    <?php if (!$ready): ?>
        <section class="card shadow-sm border-0 fee-structure-results">
            <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2"><div><h2 class="h5 mb-1 fw-bold"><?= $query !== '' ? 'Search results' : 'Recent assigned accounts' ?></h2><span class="text-muted small"><?= $query !== '' ? 'Matching students in the active session' : 'Showing up to 8 recently created accounts with fee packages' ?></span></div><span class="badge text-bg-light border"><?= count($candidates) ?> students</span></div>
            <div class="card-body p-4">
                <?php if ($candidates): ?><div class="fee-structure-student-grid">
                    <?php foreach ($candidates as $candidate): ?>
                        <a class="fee-structure-student" href="<?= $h($base) ?>student-fee-structure?student_id=<?= (int)$candidate['id'] ?>">
                            <span class="fee-structure-avatar" aria-hidden="true"><i class="fas fa-user-graduate"></i></span>
                            <span class="fee-structure-student-details"><strong><?= $h($candidate['name']) ?></strong><small><?= $h($candidate['roll_no']) ?> <span aria-hidden="true">·</span> <?= (int)$candidate['package_count'] ?> <?= (int)$candidate['package_count'] === 1 ? 'package' : 'packages' ?></small></span>
                            <i class="fas fa-arrow-right text-primary" aria-hidden="true"></i><span class="visually-hidden">View fee structure</span>
                        </a>
                    <?php endforeach; ?>
                </div><?php else: ?><div class="text-center py-4"><i class="fas fa-user-magnifying-glass text-primary fs-3 mb-3" aria-hidden="true"></i><h3 class="h6 fw-bold">No student accounts found</h3><p class="text-muted small mb-0"><?= $query !== '' ? 'Try a different name or roll number.' : 'Search for a student to review their fee structure.' ?></p></div><?php endif; ?>
            </div>
        </section>
    <?php else: ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div><h2 class="h4 fw-bold mb-0"><?= $h($student['name']) ?></h2><span class="text-muted"><?= $h($student['roll_no']) ?></span></div>
            <a class="btn btn-outline-secondary btn-sm" href="<?= $h($base) ?>student-fee-structure<?= $query !== '' ? '?q=' . rawurlencode($query) : '' ?>">All students</a>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Contract net</div><div class="h4 fw-bold mb-0"><?= $contractTotalKnown ? 'Rs. ' . $money($contractTotal) : 'Unavailable' ?></div></div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Issued</div><div class="h4 fw-bold mb-0">Rs. <?= $money($ledger['issued']) ?></div></div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Received</div><div class="h4 fw-bold text-success mb-0">Rs. <?= $money($ledger['paid']) ?></div></div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Invoice balance</div><div class="h4 fw-bold text-danger mb-0">Rs. <?= $money(max(0, (float)$ledger['issued'] - (float)$ledger['paid'])) ?></div></div></div></div>
        </div>
        <?php if (!$account['can_change_packages']): ?><div class="alert alert-info"><?= $h($account['change_block_reason']) ?> Existing charges and payments remain intact. Use the invoice adjustment or concession workflow for eligible future terms.</div><?php endif; ?>
        <section class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"><h2 class="h5 fw-bold mb-0">Assigned packages</h2><span class="badge text-bg-primary"><?= count($assignments) ?></span></div>
            <div class="card-body p-4">
                <?php if (!$assignments): ?><p class="text-muted mb-0">No packages are assigned to this admission.</p><?php endif; ?>
                <?php foreach ($assignments as $assignment): ?>
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div><h3 class="h6 fw-bold mb-1"><?= $h($assignment['plan_name']) ?></h3><div class="text-muted small"><?= $h(ucfirst((string)$assignment['financial_purpose'])) ?> · <?= $h(str_replace('_', ' ', ucfirst((string)$assignment['billing_mode']))) ?><?php if ($assignment['billing_mode'] === 'installments'): ?> · <?= (int)$assignment['installment_count'] ?> installments<?php endif; ?></div><div class="small mt-2">First due: <?= $h($assignment['first_due_date'] ?: 'Not set') ?> · Next bill: <?= $h($assignment['next_due_date'] ?: 'Not scheduled') ?></div></div>
                            <div class="text-end"><strong>Rs. <?= $money($assignment['contract_net_amount']) ?></strong></div>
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
