<?php
/**
 * Fee Packages & Structures Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
$plan_type_meta = [
    'admission'    => ['label'=>'Admission',    'color'=>'#0ea5e9', 'bg'=>'#e0f2fe', 'icon'=>'fa-door-open'],
    'tuition'      => ['label'=>'Tuition',      'color'=>'#7c3aed', 'bg'=>'#ede9fe', 'icon'=>'fa-graduation-cap'],
    'monthly'      => ['label'=>'Monthly',      'color'=>'#16a34a', 'bg'=>'#dcfce7', 'icon'=>'fa-calendar-alt'],
    'scholarship'  => ['label'=>'Scholarship',  'color'=>'#d97706', 'bg'=>'#fef3c7', 'icon'=>'fa-star'],
    'supplementary'=> ['label'=>'Supplementary','color'=>'#db2777', 'bg'=>'#fce7f3', 'icon'=>'fa-file-alt'],
    'custom'       => ['label'=>'Custom',       'color'=>'#64748b', 'bg'=>'#f1f5f9', 'icon'=>'fa-tag'],
];

$active_subview = $active_subview ?? 'plans';
$scholarship_plans = array_values(array_filter($fee_plans ?? [], static function ($plan) {
    return strtolower((string)($plan['plan_type'] ?? '')) === 'scholarship';
}));
$findScholarshipPlan = static function (array $plans, string $code, string $needle): array {
    foreach ($plans as $plan) {
        $shortCode = strtoupper(trim((string)($plan['short_code'] ?? '')));
        $name = strtolower((string)($plan['name'] ?? ''));
        if ($shortCode === strtoupper($code) || str_contains($name, strtolower($needle))) {
            return $plan;
        }
    }
    return [];
};
$concession_usage_counts = $concession_usage_counts ?? [];
$concession_policies = $concession_policies ?? [];
$scholarship_policy_rows = [
    [
        'type' => 'Quarter',
        'short_code' => 'QF',
        'name' => ($findScholarshipPlan($scholarship_plans, 'QF', 'Quarter Freeship')['name'] ?? 'Quarter Freeship'),
        'description' => '25% tuition concession from the admission form',
        'regular_total' => 60000,
        'concession' => 10000,
        'payable' => 50000,
        'students' => (int)($concession_usage_counts['Quarter'] ?? 0),
    ],
    [
        'type' => 'Half',
        'short_code' => 'HF',
        'name' => ($findScholarshipPlan($scholarship_plans, 'HF', 'Half Freeship')['name'] ?? 'Half Freeship'),
        'description' => '50% tuition concession from the admission form',
        'regular_total' => 60000,
        'concession' => 20000,
        'payable' => 40000,
        'students' => (int)($concession_usage_counts['Half'] ?? 0),
    ],
    [
        'type' => 'Full',
        'short_code' => 'FF',
        'name' => ($findScholarshipPlan($scholarship_plans, 'FF', 'Full Freeship')['name'] ?? 'Full Freeship'),
        'description' => '100% tuition waiver; admission and fixed charges remain payable',
        'regular_total' => 60000,
        'concession' => 30000,
        'payable' => 30000,
        'students' => (int)($concession_usage_counts['Full'] ?? 0),
    ],
];
$fee_plans = array_values(array_filter($fee_plans ?? [], static function ($plan) {
    return strtolower((string)($plan['plan_type'] ?? '')) !== 'scholarship';
}));
$feePlanTotalsById = [];
foreach ($fee_plans as $plan) {
    $feePlanTotalsById[(int)($plan['id'] ?? 0)] = (float)($plan['total_amount'] ?? 0);
}
foreach ($concession_policies as $policy) {
    $planTotal = $feePlanTotalsById[(int)($policy['fee_plan_id'] ?? 0)] ?? 0.0;
    $discountValue = (float)($policy['discount_value'] ?? 0);
    $discount = ($policy['discount_type'] ?? '') === 'percent'
        ? round($planTotal * ($discountValue / 100), 2)
        : round($discountValue, 2);
    $discount = max(0.0, min($discount, max(0.0, $planTotal)));
    $scholarship_policy_rows[] = [
        'type' => 'Custom',
        'short_code' => '',
        'name' => (string)($policy['name'] ?? 'Custom Scholarship'),
        'description' => trim((string)($policy['reason'] ?? 'Custom scholarship policy')),
        'regular_total' => $planTotal,
        'concession' => $discount,
        'payable' => max(0.0, $planTotal - $discount),
        'students' => 0,
        'is_active' => (int)($policy['is_active'] ?? 0) === 1,
    ];
}
$total_plans = count($fee_plans ?? []);
$total_scholarships = count($scholarship_policy_rows);
$total_structures = count($structures ?? []);
?>
<div class="tab-pane fade <?php echo ($active_tab == 'structures') ? 'show active' : ''; ?>" id="structures">

    <!-- ── SEGMENTED SUB-VIEWS CONTROL ──────────────────── -->
    <div class="fees-structures-subnav d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <ul class="nav nav-pills fees-segmented-control p-1 rounded-pill bg-light border shadow-2xs" id="structuresSubTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'plans' ? 'active' : ''; ?>"
                    id="subtab-plans-btn"
                    data-fees-subview="plans"
                    type="button"
                    role="tab">
                    <i class="fas fa-layer-group"></i>
                    <span>Fee Packages</span>
                    <span class="badge rounded-pill bg-white text-secondary border count-pill"><?php echo $total_plans; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'scholarships' ? 'active' : ''; ?>"
                    id="subtab-scholarships-btn"
                    data-fees-subview="scholarships"
                    type="button"
                    role="tab">
                    <i class="fas fa-star"></i>
                    <span>Concession Policies</span>
                    <span class="badge rounded-pill bg-white text-secondary border count-pill"><?php echo $total_scholarships; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'catalog' ? 'active' : ''; ?>"
                    id="subtab-catalog-btn"
                    data-fees-subview="catalog"
                    type="button"
                    role="tab">
                    <i class="fas fa-bolt"></i>
                    <span>One-off Templates</span>
                    <span class="badge rounded-pill bg-white text-secondary border count-pill"><?php echo $total_structures; ?></span>
                </button>
            </li>
        </ul>

        <!-- Right Side: Search & Filter Toolbar -->
        <div class="fees-structures-toolbar d-flex flex-wrap align-items-center gap-2 flex-grow-1 flex-md-grow-0">
            <div class="input-group input-group-sm fees-search-box">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill text-muted">
                    <i class="fas fa-search"></i>
                </span>
                <input type="text" id="structuresLiveSearch" class="form-control border-start-0 rounded-end-pill" placeholder="Search...">
            </div>

            <!-- Status Filter -->
            <select id="structuresStatusFilter" class="form-select form-select-sm rounded-pill" style="width: auto; min-width: 110px;">
                <option value="all">All Status</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
            </select>

            <!-- Fee Package View Switcher (Visible on Fee Packages tab only) -->
            <div class="fees-view-switcher rounded-pill <?php echo $active_subview === 'plans' ? '' : 'd-none'; ?>" id="feePlansLayoutToggle" role="group" aria-label="Fee plans layout view">
                <button type="button" class="btn active" data-plans-view="table" title="Dense Table View">
                    <i class="fas fa-table-list"></i>
                </button>
                <button type="button" class="btn" data-plans-view="grid" title="Card Grid View">
                    <i class="fas fa-table-cells-large"></i>
                </button>
    </div>
</div>

<script nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : '' ?>">
(function() {
    function applyStructuresFilter() {
        const activePanel = document.querySelector('.fees-subview-panel.active');
        if (!activePanel || typeof window.applyStructuresLiveFilter === 'function') {
            if (typeof window.applyStructuresLiveFilter === 'function') window.applyStructuresLiveFilter();
            return;
        }
    }

    window.switchStructuresSubview = window.switchStructuresSubview || function(subview) {
        subview = subview || 'plans';
        document.querySelectorAll('#structuresSubTabs [data-fees-subview]').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.feesSubview === subview);
        });
        document.querySelectorAll('.fees-subview-panel').forEach(panel => {
            const active = panel.id === 'subview-' + subview;
            panel.classList.toggle('d-none', !active);
            panel.classList.toggle('active', active);
        });

        const primaryBtn = document.getElementById('structuresPrimaryBtn');
        const plansToggle = document.getElementById('feePlansLayoutToggle');
        if (primaryBtn) {
            if (subview === 'scholarships') {
                primaryBtn.dataset.feesAction = 'open-concession-modal';
                delete primaryBtn.dataset.defaultPlanType;
                primaryBtn.className = 'btn btn-warning rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap fw-bold';
                primaryBtn.innerHTML = '<i class="fas fa-star"></i><span>Add Scholarship</span>';
                plansToggle?.classList.add('d-none');
            } else if (subview === 'catalog') {
                primaryBtn.dataset.feesAction = 'open-structure-modal';
                delete primaryBtn.dataset.defaultPlanType;
                primaryBtn.className = 'btn btn-outline-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap';
                primaryBtn.innerHTML = '<i class="fas fa-bolt"></i><span>One-off Template</span>';
                plansToggle?.classList.add('d-none');
            } else {
                primaryBtn.dataset.feesAction = 'open-plan-modal';
                delete primaryBtn.dataset.defaultPlanType;
                primaryBtn.className = 'btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap';
                primaryBtn.innerHTML = '<i class="fas fa-layer-group"></i><span>Create Fee Package</span>';
                plansToggle?.classList.remove('d-none');
            }
        }
        applyStructuresFilter();
    };

    if (!window.__feesSubviewFallbackBound) {
        window.__feesSubviewFallbackBound = true;
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('#structuresSubTabs [data-fees-subview]');
            if (!btn) return;
            e.preventDefault();
            window.switchStructuresSubview(btn.dataset.feesSubview || 'plans');
        });
    }
})();
</script>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- SUB-VIEW 1: FEE PLANS (DEFAULT VIEW)               -->
    <!-- ═══════════════════════════════════════════════════ -->
    <div class="fees-subview-panel <?php echo $active_subview === 'plans' ? 'active' : 'd-none'; ?>" id="subview-plans">
        <?php if (!empty($fee_plans)): ?>
            <!-- ── DENSE TABLE VIEW ─────────────────────────── -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4" id="plansTableView">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 fees-dense-table">
                        <thead class="bg-light border-bottom">
                            <tr>
                                <th class="ps-3 py-2.5 text-secondary text-uppercase small fw-bold">Fee Package &amp; Scope</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-lg-table-cell text-nowrap">Category</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Total Package</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Fee Heads</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-xxl-table-cell text-nowrap">Usage</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Status</th>
                                <th class="pe-3 py-2.5 text-end text-secondary text-uppercase small fw-bold text-nowrap" style="min-width: 105px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="plansTableBody">
                            <?php foreach ($fee_plans as $plan):
                                $meta = $plan_type_meta[$plan['plan_type']] ?? $plan_type_meta['custom'];
                                $planClass = array_key_exists($plan['plan_type'], $plan_type_meta) ? $plan['plan_type'] : 'custom';
                                $items = $plan['items'] ?? [];
                                $total = array_sum(array_column($items, 'amount'));
                                $headsCount = count($items);
                                $shortCode = trim((string)($plan['short_code'] ?? ''));
                                $invCount = (int)($plan['invoice_count'] ?? 0);
                                $stdCount = (int)($plan['student_count'] ?? 0);
                                $status = !empty($plan['is_active']) ? 'active' : 'inactive';
                            ?>
                            <tr class="fees-plan-row"
                                data-plan-id="<?php echo (int)$plan['id']; ?>"
                                data-status="<?php echo $status; ?>"
                                data-category="<?php echo htmlspecialchars($plan['plan_type'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-search-text="<?php echo strtolower(htmlspecialchars($shortCode . ' ' . $plan['name'] . ' ' . ($plan['session_name'] ?? '') . ' ' . ($plan['dept_name'] ?? '') . ' ' . ($plan['tech_name'] ?? '') . ' ' . ($plan['applies_to_class'] ?? ''), ENT_QUOTES, 'UTF-8')); ?>">
                                <td class="ps-3 py-2.5">
                                    <div class="d-flex align-items-center">
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="fw-bold text-dark text-truncate plan-name-cell" title="<?php echo htmlspecialchars($plan['name']); ?>">
                                                <?php if ($shortCode !== ''): ?>
                                                    <span class="fees-plan-short-code me-1">[<?php echo htmlspecialchars($shortCode, ENT_QUOTES, 'UTF-8'); ?>]</span>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars($plan['name']); ?>
                                            </div>
                                            <div class="d-flex align-items-center gap-1.5 flex-wrap small text-muted mt-0.5">
                                                <span class="badge rounded-pill fw-medium fees-plan-badge fees-plan-<?php echo $planClass; ?> d-lg-none" style="font-size:0.68rem; padding: 2px 7px;">
                                                    <?php echo $meta['label']; ?>
                                                </span>
                                                <?php if (!empty($plan['session_name'])): ?>
                                                    <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                                        <i class="fas fa-calendar-alt me-1 text-muted"></i><?php echo htmlspecialchars($plan['session_name']); ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($plan['tech_name'])): ?>
                                                    <span class="badge bg-light text-primary border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                                        <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($plan['tech_name']); ?>
                                                    </span>
                                                <?php elseif (!empty($plan['dept_name'])): ?>
                                                    <span class="badge bg-light text-primary border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                                        <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($plan['dept_name']); ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($plan['applies_to_class'])): ?>
                                                    <span class="badge bg-light text-info border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                                        <i class="fas fa-users me-1"></i><?php echo htmlspecialchars($plan['applies_to_class']); ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($invCount > 0): ?>
                                                    <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5 d-xxl-none" style="font-size:0.68rem;" title="<?php echo $invCount; ?> invoices created (<?php echo $stdCount; ?> students)">
                                                        <i class="fas fa-file-invoice text-primary me-1"></i><?php echo $invCount; ?> inv
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-2.5 d-none d-lg-table-cell text-nowrap">
                                    <span class="badge rounded-pill fw-medium fees-plan-badge fees-plan-<?php echo $planClass; ?>">
                                        <?php echo $meta['label']; ?>
                                    </span>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <div class="fw-bold text-dark fees-plan-amount">
                                        <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total, 2); ?>
                                    </div>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5 py-1 text-secondary d-inline-flex align-items-center gap-2 plan-heads-toggle"
                                        data-fees-action="toggle-plan-breakdown"
                                        data-target="#planBreakdown-<?php echo (int)$plan['id']; ?>">
                                        <i class="fas fa-list-check text-primary"></i>
                                        <span><?php echo $headsCount; ?> <?php echo $headsCount === 1 ? 'Head' : 'Heads'; ?></span>
                                        <i class="fas fa-chevron-down ms-1 toggle-icon" style="font-size:0.65rem;"></i>
                                    </button>
                                </td>
                                <td class="py-2.5 d-none d-xxl-table-cell text-nowrap">
                                    <?php if ($invCount > 0): ?>
                                        <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1 small fw-medium" title="<?php echo $invCount; ?> invoices created (<?php echo $stdCount; ?> students)">
                                            <i class="fas fa-file-invoice me-1 text-primary"></i><?php echo $invCount; ?> <?php echo $invCount === 1 ? 'inv' : 'invs'; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small opacity-75">0 inv</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <span class="badge rounded-pill <?php echo !empty($plan['is_active']) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border'; ?>" style="font-size:0.75rem;">
                                        <i class="fas <?php echo !empty($plan['is_active']) ? 'fa-check-circle' : 'fa-pause-circle'; ?> me-1"></i>
                                        <?php echo !empty($plan['is_active']) ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td class="pe-3 py-2.5 text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan">
                                            <i class="fas fa-copy icon-plan-action-blue"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan">
                                            <i class="fas fa-pen icon-plan-action-blue"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan">
                                            <i class="fas fa-trash icon-plan-action-red"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <!-- Expandable Itemized Breakdown Row -->
                            <tr class="plan-breakdown-row d-none" id="planBreakdown-<?php echo (int)$plan['id']; ?>">
                                <td colspan="7" class="p-0 border-0">
                                    <div class="p-3 bg-light bg-opacity-50 border-bottom">
                                        <div class="card border border-light-subtle rounded-3 shadow-2xs">
                                            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                                                <div class="small fw-bold text-dark d-flex align-items-center gap-1.5">
                                                    <i class="fas fa-layer-group text-primary"></i>
                                                    <span>Itemized Fee Breakdown for: <?php echo htmlspecialchars($plan['name']); ?></span>
                                                </div>
                                                <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5 small">
                                                    <?php echo count($items); ?> Items Total
                                                </span>
                                            </div>
                                            <div class="card-body p-0">
                                                <?php if (!empty($items)): ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm mb-0 align-middle">
                                                            <thead class="bg-light" style="font-size: 0.72rem;">
                                                                <tr>
                                                                    <th class="ps-3 py-1.5 text-secondary">LINE ITEM</th>
                                                                    <th class="py-1.5 text-secondary">LINKED HEAD</th>
                                                                    <th class="py-1.5 text-secondary">PERIOD</th>
                                                                    <th class="py-1.5 text-secondary">INSTALLMENT</th>
                                                                    <th class="py-1.5 text-secondary">RULES</th>
                                                                    <th class="pe-3 py-1.5 text-end text-secondary">AMOUNT</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody style="font-size: 0.8rem;">
                                                                <?php foreach ($items as $item): ?>
                                                                    <tr>
                                                                        <td class="ps-3 py-2 fw-medium text-dark"><?php echo htmlspecialchars($item['label']); ?></td>
                                                                        <td class="py-2">
                                                                            <?php if (!empty($item['head_title'])): ?>
                                                                                <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5" style="font-size:0.7rem;">
                                                                                    <i class="fas fa-link me-1 text-teal"></i><?php echo htmlspecialchars($item['head_title']); ?>
                                                                                </span>
                                                                            <?php else: ?>
                                                                                <span class="text-muted small">-</span>
                                                                            <?php endif; ?>
                                                                        </td>
                                                                        <td class="py-2 text-muted"><?php echo !empty($item['academic_year_no']) ? 'Period ' . (int)$item['academic_year_no'] : '-'; ?></td>
                                                                        <td class="py-2 text-muted"><?php echo !empty($item['installment_no']) ? 'Inst ' . (int)$item['installment_no'] : '-'; ?></td>
                                                                        <td class="py-2">
                                                                            <?php if (!$item['is_mandatory']): ?>
                                                                                <span class="badge bg-light text-muted border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">Optional</span>
                                                                            <?php endif; ?>
                                                                            <?php if (!empty($item['skip_for_direct_entry'])): ?>
                                                                                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-10 rounded-pill px-2 py-0.5 ms-1" style="font-size:0.68rem;">Direct Skip</span>
                                                                            <?php endif; ?>
                                                                        </td>
                                                                        <td class="pe-3 py-2 text-end fw-bold text-dark">
                                                                            <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 2); ?>
                                                                        </td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="text-center py-3 text-muted small">No line items configured.</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ── CARD GRID VIEW (Alternate view toggled from toolbar) ── -->
            <div class="row g-3 g-xl-4 d-none" id="plansGridView" data-tour="fees-plans-grid">
                <?php foreach ($fee_plans as $plan):
                    $meta = $plan_type_meta[$plan['plan_type']] ?? $plan_type_meta['custom'];
                    $planClass = array_key_exists($plan['plan_type'], $plan_type_meta) ? $plan['plan_type'] : 'custom';
                    $items = $plan['items'] ?? [];
                    $total = array_sum(array_column($items, 'amount'));
                    $headsCount = count($items);
                    $shortCode = trim((string)($plan['short_code'] ?? ''));
                    $invCount = (int)($plan['invoice_count'] ?? 0);
                    $stdCount = (int)($plan['student_count'] ?? 0);
                    $searchText = strtolower($shortCode . ' ' . $plan['name'] . ' ' . $meta['label'] . ' ' . ($plan['session_name'] ?? '') . ' ' . ($plan['tech_name'] ?? '') . ' ' . ($plan['dept_name'] ?? ''));
                ?>
                <div class="col-12 col-lg-6 col-xxl-4 fees-plan-grid-col" data-status="<?php echo !empty($plan['is_active']) ? 'active' : 'inactive'; ?>" data-category="<?php echo htmlspecialchars($plan['plan_type'], ENT_QUOTES, 'UTF-8'); ?>" data-search-text="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="card border-0 shadow-sm rounded-4 h-100 fees-plan-card">
                        <div class="card-body p-0 d-flex flex-column justify-content-between h-100">
                            <div>
                                <!-- Plan Header -->
                                <div class="d-flex justify-content-between align-items-start p-3 pb-2 border-bottom border-light">
                                    <div class="d-flex align-items-start flex-grow-1 me-2 min-w-0">
                                        <div class="min-w-0 flex-grow-1">
                                            <h6 class="fw-bold mb-1 text-dark fees-plan-title" title="<?php echo htmlspecialchars($plan['name']); ?>">
                                                <?php if ($shortCode !== ''): ?>
                                                    <span class="fees-plan-short-code me-1">[<?php echo htmlspecialchars($shortCode, ENT_QUOTES, 'UTF-8'); ?>]</span>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars($plan['name']); ?>
                                            </h6>
                                            <div class="d-flex align-items-center gap-1.5 flex-wrap mt-1">
                                                <span class="badge rounded-pill fw-medium fees-plan-badge fees-plan-<?php echo $planClass; ?>">
                                                    <?php echo $meta['label']; ?>
                                                </span>
                                                <?php if (!empty($plan['session_name'])): ?>
                                                    <span class="badge bg-light text-secondary border rounded-pill fees-session-badge px-2 py-0.5">
                                                        <i class="fas fa-calendar-alt me-1 text-muted"></i><?php echo htmlspecialchars($plan['session_name']); ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($plan['tech_name'])): ?>
                                                    <span class="badge bg-light text-primary border rounded-pill fees-session-badge px-2 py-0.5">
                                                        <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($plan['tech_name']); ?>
                                                    </span>
                                                <?php elseif (!empty($plan['dept_name'])): ?>
                                                    <span class="badge bg-light text-primary border rounded-pill fees-session-badge px-2 py-0.5">
                                                        <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($plan['dept_name']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1 flex-shrink-0 pt-0.5">
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan">
                                            <i class="fas fa-copy icon-plan-action-blue"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan">
                                            <i class="fas fa-pen icon-plan-action-blue"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan">
                                            <i class="fas fa-trash icon-plan-action-red"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- Total Package Hero Banner -->
                                <div class="p-3 py-2.5 mx-3 my-2 fees-plan-total-wrap rounded-3 border d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div>
                                        <div class="small text-muted fw-bold text-uppercase fees-plan-total-label">TOTAL PACKAGE</div>
                                        <div class="fw-bold fees-plan-total fees-plan-text-<?php echo $planClass; ?> mb-0">
                                            <span class="fees-currency-symbol"><?php echo INST_CURRENCY_SYMBOL; ?></span> <?php echo number_format($total, 2); ?>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-column align-items-end gap-1">
                                        <span class="badge bg-white text-secondary border rounded-pill px-2.5 py-1 small fw-semibold shadow-2xs">
                                            <i class="fas fa-list-check text-primary me-1"></i><?php echo $headsCount; ?> <?php echo $headsCount === 1 ? 'Head' : 'Heads'; ?>
                                        </span>
                                        <span class="badge bg-white text-muted border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                            <i class="fas fa-check-circle me-1 text-secondary opacity-75"></i>Payable Rate
                                        </span>
                                    </div>
                                </div>

                                <!-- Inside Line Items Breakdown -->
                                <div class="px-3 py-2 flex-grow-1 fees-plan-items-box">
                                    <?php if (!empty($items)):
                                        $previewItems = array_slice($items, 0, 4);
                                        $remainingItems = array_slice($items, 4);
                                    ?>
                                    <div class="d-flex flex-column gap-1 fees-plan-items">
                                        <?php foreach ($previewItems as $item): ?>
                                        <div class="d-flex justify-content-between align-items-center py-1.5 border-bottom border-light fees-plan-item-row">
                                            <div class="d-flex align-items-center gap-2 min-w-0 pe-2">
                                                <span class="fees-item-bullet fees-bullet-<?php echo $planClass; ?>"></span>
                                                <span class="fees-plan-item-name text-truncate" title="<?php echo htmlspecialchars($item['label']); ?>">
                                                    <?php echo htmlspecialchars($item['label']); ?>
                                                </span>
                                                <?php if (!$item['is_mandatory']): ?>
                                                    <span class="badge bg-light text-muted border rounded-pill px-1.5 py-0" style="font-size:0.62rem;">Opt</span>
                                                <?php endif; ?>
                                                <?php if (!empty($item['installment_no'])): ?>
                                                    <span class="badge bg-light text-secondary border rounded-pill px-1.5 py-0" style="font-size:0.62rem;">Inst <?php echo (int)$item['installment_no']; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="fw-bold fees-plan-item-val flex-shrink-0">
                                                <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?>
                                            </span>
                                        </div>
                                        <?php endforeach; ?>

                                        <?php if (!empty($remainingItems)): ?>
                                        <div class="collapse fees-card-collapse" id="cardMoreItems-<?php echo (int)$plan['id']; ?>">
                                            <?php foreach ($remainingItems as $item): ?>
                                            <div class="d-flex justify-content-between align-items-center py-1.5 border-bottom border-light fees-plan-item-row">
                                                <div class="d-flex align-items-center gap-2 min-w-0 pe-2">
                                                    <span class="fees-item-bullet fees-bullet-<?php echo $planClass; ?>"></span>
                                                    <span class="fees-plan-item-name text-truncate" title="<?php echo htmlspecialchars($item['label']); ?>">
                                                        <?php echo htmlspecialchars($item['label']); ?>
                                                    </span>
                                                    <?php if (!$item['is_mandatory']): ?>
                                                        <span class="badge bg-light text-muted border rounded-pill px-1.5 py-0" style="font-size:0.62rem;">Opt</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($item['installment_no'])): ?>
                                                        <span class="badge bg-light text-secondary border rounded-pill px-1.5 py-0" style="font-size:0.62rem;">Inst <?php echo (int)$item['installment_no']; ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="fw-bold fees-plan-item-val flex-shrink-0">
                                                    <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?>
                                                </span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="text-center pt-2">
                                            <button type="button" class="btn btn-xs btn-link text-decoration-none text-primary fw-semibold p-0 fees-card-collapse-toggle" data-bs-toggle="collapse" data-bs-target="#cardMoreItems-<?php echo (int)$plan['id']; ?>" aria-expanded="false">
                                                <span class="show-label"><i class="fas fa-chevron-down me-1"></i>+ <?php echo count($remainingItems); ?> more items</span>
                                                <span class="hide-label d-none"><i class="fas fa-chevron-up me-1"></i>Show fewer items</span>
                                            </button>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php else: ?>
                                    <p class="text-muted small text-center my-3"><i class="fas fa-inbox text-muted opacity-50 me-1"></i>No items defined yet.</p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Meta Footer -->
                            <div class="px-3 pb-3 pt-1 mt-auto">
                                <div class="p-2 rounded-3 small text-muted fees-plan-meta border border-light d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center gap-2 overflow-hidden me-2 min-w-0">
                                        <span class="text-truncate fw-medium text-secondary">
                                            <?php if (!empty($plan['tech_name'])): ?>
                                                <i class="fas fa-microchip me-1 text-primary"></i><?php echo htmlspecialchars($plan['tech_name']); ?>
                                            <?php elseif (!empty($plan['dept_name'])): ?>
                                                <i class="fas fa-building me-1 text-primary"></i><?php echo htmlspecialchars($plan['dept_name']); ?>
                                            <?php else: ?>
                                                <i class="fas fa-layer-group me-1 text-secondary"></i>General
                                            <?php endif; ?>
                                        </span>
                                        <?php if ($invCount > 0): ?>
                                            <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5 flex-shrink-0" style="font-size:0.68rem;" title="<?php echo $invCount; ?> invoices created (<?php echo $stdCount; ?> students)">
                                                <i class="fas fa-file-invoice text-primary me-1"></i><?php echo $invCount; ?> inv
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge rounded-pill flex-shrink-0 <?php echo !empty($plan['is_active']) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border'; ?>" style="font-size:0.75rem;">
                                        <i class="fas <?php echo !empty($plan['is_active']) ? 'fa-circle-check' : 'fa-pause-circle'; ?> me-1"></i>
                                        <?php echo !empty($plan['is_active']) ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- Actionable Empty State -->
            <div class="text-center py-5 fees-empty-state-wrap rounded-4 border bg-white p-4">
                <div class="mb-3"><i class="fas fa-layer-group text-muted opacity-50 fees-empty-icon" style="font-size: 2.5rem;"></i></div>
                <h5 class="fw-bold text-dark mb-1">No Academic Fee Packages Yet</h5>
                <p class="text-secondary small mx-auto mb-3" style="max-width:440px;">Create structured tuition packages and fee breakdowns linked to academic sessions.</p>
                <button type="button" class="btn btn-fee-primary rounded-pill px-4 py-2" data-fees-action="open-plan-modal">
                    <i class="fas fa-plus me-1.5"></i>Create Fee Package
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- SUB-VIEW 2: SCHOLARSHIPS & CONCESSIONS             -->
    <!-- ═══════════════════════════════════════════════════ -->
    <div class="fees-subview-panel <?php echo $active_subview === 'scholarships' ? 'active' : 'd-none'; ?>" id="subview-scholarships">
        <?php if (!empty($scholarship_policy_rows)): ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 fees-dense-table">
                        <thead class="bg-light border-bottom">
                            <tr>
                                <th class="ps-3 py-2.5 text-secondary text-uppercase small fw-bold">Concession Policy</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Regular Total</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Concession</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Net Payable</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-xl-table-cell text-nowrap">Students</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody id="scholarshipsTableBody">
                            <?php foreach ($scholarship_policy_rows as $policy):
                                $shortCode = trim((string)($policy['short_code'] ?? ''));
                                $isPolicyActive = (bool)($policy['is_active'] ?? true);
                                $status = $isPolicyActive ? 'active' : 'inactive';
                            ?>
                            <tr class="fees-scholarship-row"
                                data-status="<?php echo $status; ?>"
                                data-search-text="<?php echo strtolower(htmlspecialchars($shortCode . ' ' . $policy['name'] . ' scholarship concession freeship ' . $policy['type'], ENT_QUOTES, 'UTF-8')); ?>">
                                <td class="ps-3 py-2.5">
                                    <div class="fw-bold text-dark text-truncate" title="<?php echo htmlspecialchars($policy['name']); ?>">
                                        <?php if ($shortCode !== ''): ?>
                                            <span class="fees-plan-short-code me-1">[<?php echo htmlspecialchars($shortCode, ENT_QUOTES, 'UTF-8'); ?>]</span>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($policy['name']); ?>
                                    </div>
                                    <div class="small text-muted mt-0.5">
                                        <i class="fas fa-star text-warning me-1"></i><?php echo htmlspecialchars($policy['description']); ?>
                                    </div>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <div class="fw-bold text-dark fees-plan-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format((float)$policy['regular_total'], 2); ?></div>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <div class="fw-bold text-danger">-<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format((float)$policy['concession'], 2); ?></div>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <div class="fw-bold text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format((float)$policy['payable'], 2); ?></div>
                                </td>
                                <td class="py-2.5 d-none d-xl-table-cell text-nowrap">
                                    <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1 small fw-medium">
                                        <i class="fas fa-user-graduate me-1 text-primary"></i><?php echo (int)$policy['students']; ?>
                                    </span>
                                </td>
                                <td class="py-2.5 text-nowrap">
                                    <span class="badge rounded-pill <?php echo $isPolicyActive ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border'; ?>" style="font-size:0.75rem;">
                                        <i class="fas <?php echo $isPolicyActive ? 'fa-check-circle' : 'fa-pause-circle'; ?> me-1"></i><?php echo $isPolicyActive ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="text-center py-5 fees-empty-state-wrap rounded-4 border bg-white p-4">
                <div class="mb-3"><i class="fas fa-star text-muted opacity-50 fees-empty-icon" style="font-size: 2.5rem;"></i></div>
                <h5 class="fw-bold text-dark mb-1">No Concession Policies Yet</h5>
                <p class="text-secondary small mx-auto mb-0" style="max-width:440px;">Student concessions are selected on the admission form and applied to the assigned regular fee packages.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- SUB-VIEW 3: ONE-OFF INVOICE TEMPLATES              -->
    <!-- ═══════════════════════════════════════════════════ -->
    <div class="fees-subview-panel <?php echo $active_subview === 'catalog' ? 'active' : 'd-none'; ?>" id="subview-catalog">
        <?php if (!empty($structures)): ?>
            <!-- Category Chips Nav -->
            <?php
            $grouped = [];
            $cat_counts = ['ALL' => count($structures)];
            foreach ($structures as $st) {
                $cat = !empty($st['category']) ? strtoupper($st['category']) : 'GENERAL';
                $grouped[$cat][] = $st;
                $cat_counts[$cat] = ($cat_counts[$cat] ?? 0) + 1;
            }
            ?>
            <div class="d-flex align-items-center gap-2 mb-3 pb-1 overflow-auto flex-nowrap fee-category-chips-scroll">
                <button type="button" class="btn btn-sm btn-category-chip active rounded-pill px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-filter-cat="all">
                    <span>All Templates</span>
                    <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary"><?php echo $cat_counts['ALL']; ?></span>
                </button>
                <?php foreach ($grouped as $c_name => $c_items): ?>
                    <button type="button" class="btn btn-sm btn-category-chip rounded-pill px-3 py-1.5 d-inline-flex align-items-center gap-1.5" data-filter-cat="<?php echo htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8'); ?>">
                        <span><?php echo htmlspecialchars($c_name); ?></span>
                        <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary"><?php echo count($c_items); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Compact Catalog Grid -->
            <div class="row g-3" id="catalogStructuresGrid">
                <?php foreach ($structures as $st):
                    $cat = !empty($st['category']) ? strtoupper($st['category']) : 'GENERAL';
                    $status = !empty($st['is_active']) ? 'active' : 'inactive';
                ?>
                <div class="col-sm-6 col-lg-4 col-xl-3 fee-structure-catalog-col"
                    data-cat="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"
                    data-status="<?php echo $status; ?>"
                    data-search-text="<?php echo strtolower(htmlspecialchars($st['title'] . ' ' . $cat . ' ' . ($st['description'] ?? '') . ' ' . ($st['dept_name'] ?? '') . ' ' . ($st['tech_name'] ?? ''), ENT_QUOTES, 'UTF-8')); ?>">
                    <div class="card border-0 shadow-sm rounded-4 h-100 fees-structure-card <?php echo !($st['is_active'] ?? 1) ? 'opacity-75' : ''; ?>">
                        <div class="card-body p-3 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start mb-2 gap-2">
                                    <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                        <?php echo htmlspecialchars($cat); ?>
                                    </span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-light rounded-circle fees-quick-action-btn"
                                            data-fees-action="open-edit-structure-modal" data-structure='<?php echo htmlspecialchars(json_encode($st), ENT_QUOTES, 'UTF-8'); ?>' title="Edit">
                                            <i class="fas fa-pen icon-structure-action text-primary"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-circle fees-quick-action-btn"
                                            data-fees-action="delete-structure" data-id="<?php echo (int)$st['id']; ?>" title="Delete">
                                            <i class="fas fa-trash icon-structure-action text-danger"></i>
                                        </button>
                                    </div>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 fees-quick-title text-truncate" title="<?php echo htmlspecialchars($st['title']); ?>">
                                    <?php echo htmlspecialchars($st['title']); ?>
                                </h6>
                                <div class="fw-bold text-primary mb-2 fees-quick-amount">
                                    <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($st['amount'], 2); ?>
                                </div>
                                <?php if (!empty($st['description'])): ?>
                                    <p class="text-muted small mb-2 fees-quick-desc line-clamp-2" style="font-size:0.75rem;"><?php echo htmlspecialchars($st['description']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-auto fees-structure-footer">
                                <span class="badge rounded-pill fw-normal px-2 py-0.5 fees-frequency-badge" style="font-size:0.7rem;">
                                    <?php echo ucfirst(str_replace('_',' ',$st['frequency'])); ?>
                                </span>
                                <div class="text-muted small fees-quick-meta" style="font-size:0.72rem;">
                                    <?php if ($st['tech_name']): ?>
                                        <i class="fas fa-microchip me-1 text-primary"></i><?php echo htmlspecialchars($st['tech_name']); ?>
                                    <?php elseif ($st['dept_name']): ?>
                                        <i class="fas fa-building me-1 text-primary"></i><?php echo htmlspecialchars($st['dept_name']); ?>
                                    <?php else: ?>
                                        <i class="fas fa-users me-1 text-secondary"></i>All
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-5 fees-empty-state-wrap rounded-4 border bg-white p-4">
                <div class="mb-3"><i class="fas fa-bolt text-muted opacity-50 fees-empty-icon" style="font-size: 2.5rem;"></i></div>
                <h5 class="fw-bold text-dark mb-1">No One-off Templates Configured</h5>
                <p class="text-secondary small mx-auto mb-3" style="max-width:440px;">Create reusable templates for simple single-amount invoices like certificates, fines, or repeat exam charges.</p>
                <button type="button" class="btn btn-fee-primary rounded-pill px-4 py-2" data-fees-action="open-structure-modal">
                    <i class="fas fa-plus me-1.5"></i>One-off Template
                </button>
            </div>
        <?php endif; ?>
    </div>

</div>
