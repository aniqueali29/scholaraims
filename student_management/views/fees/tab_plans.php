<?php
/**
 * Fee Plans & Structures Tab Partial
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
$total_plans = count($fee_plans ?? []);
$total_policies = count($concession_policies ?? []);
$total_structures = count($structures ?? []);
?>
<div class="tab-pane fade <?php echo ($active_tab == 'structures' || !in_array($active_tab, ['structures','bank_scroll'])) ? 'show active' : ''; ?>" id="structures">

    <!-- ── SECTION HEADER & WORKSPACE ACTIONS ───────────── -->
    <div class="fees-section-toolbar d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 pb-2 border-bottom">
        <div>
            <h4 class="fw-bold mb-1 text-dark fees-heading">Fee Structures &amp; Academic Plans</h4>
            <p class="text-muted small mb-0 fees-subheading">Configure institutional tuition bundles, concession discount policies, and recurring catalog fee heads.</p>
        </div>
        <div class="fees-toolbar-actions d-flex flex-wrap align-items-center gap-2">
            <!-- Dynamic Primary Action Button (Controlled via JS depending on active subview) -->
            <button type="button" class="btn btn-fee-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" id="structuresPrimaryBtn" data-fees-action="open-plan-modal" data-tour="fees-btn-create-plan">
                <i class="fas fa-layer-group"></i>
                <span id="structuresPrimaryBtnText">Create Fee Plan</span>
            </button>
        </div>
    </div>

    <!-- ── SEGMENTED SUB-VIEWS CONTROL ──────────────────── -->
    <div class="fees-structures-subnav d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <ul class="nav nav-pills fees-segmented-control p-1 rounded-pill bg-light border shadow-2xs" id="structuresSubTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'plans' ? 'active' : ''; ?>"
                    id="subtab-plans-btn"
                    data-fees-subview="plans"
                    type="button"
                    role="tab">
                    <i class="fas fa-layer-group"></i>
                    <span>Fee Plans</span>
                    <span class="badge rounded-pill bg-white text-secondary border count-pill"><?php echo $total_plans; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'concessions' ? 'active' : ''; ?>"
                    id="subtab-concessions-btn"
                    data-fees-subview="concessions"
                    type="button"
                    role="tab">
                    <i class="fas fa-percent"></i>
                    <span>Concession Policies</span>
                    <span class="badge rounded-pill bg-white text-secondary border count-pill"><?php echo $total_policies; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 <?php echo $active_subview === 'catalog' ? 'active' : ''; ?>"
                    id="subtab-catalog-btn"
                    data-fees-subview="catalog"
                    type="button"
                    role="tab">
                    <i class="fas fa-bolt"></i>
                    <span>Quick Fee Types</span>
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

            <!-- Fee Plan View Switcher (Visible on Fee Plans tab only) -->
            <div class="fees-view-switcher rounded-pill" id="feePlansLayoutToggle" role="group" aria-label="Fee plans layout view">
                <button type="button" class="btn active" data-plans-view="table" title="Dense Table View">
                    <i class="fas fa-table-list"></i>
                </button>
                <button type="button" class="btn" data-plans-view="grid" title="Card Grid View">
                    <i class="fas fa-table-cells-large"></i>
                </button>
            </div>
        </div>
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
                                <th class="ps-3 py-2.5 text-secondary text-uppercase small fw-bold">Fee Plan &amp; Scope</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-lg-table-cell text-nowrap">Category</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Total Package</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Fee Heads</th>
                                <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-xl-table-cell text-nowrap">Concession Rule</th>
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
                                $conc = $plan['concession_policy'] ?? null;
                                $invCount = (int)($plan['invoice_count'] ?? 0);
                                $stdCount = (int)($plan['student_count'] ?? 0);
                                $status = !empty($plan['is_active']) ? 'active' : 'inactive';
                            ?>
                            <tr class="fees-plan-row"
                                data-plan-id="<?php echo (int)$plan['id']; ?>"
                                data-status="<?php echo $status; ?>"
                                data-category="<?php echo htmlspecialchars($plan['plan_type'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-search-text="<?php echo strtolower(htmlspecialchars($plan['name'] . ' ' . ($plan['session_name'] ?? '') . ' ' . ($plan['dept_name'] ?? '') . ' ' . ($plan['tech_name'] ?? '') . ' ' . ($plan['applies_to_class'] ?? ''), ENT_QUOTES, 'UTF-8')); ?>">
                                <td class="ps-3 py-2.5">
                                    <div class="d-flex align-items-center gap-2.5">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-table-icon fees-plan-<?php echo $planClass; ?>">
                                            <i class="fas <?php echo $meta['icon']; ?>"></i>
                                        </div>
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="fw-bold text-dark text-truncate plan-name-cell" title="<?php echo htmlspecialchars($plan['name']); ?>">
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
                                                <?php if ($conc): ?>
                                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle d-xl-none" style="font-size:0.68rem; padding: 2px 7px;" title="<?php echo htmlspecialchars($conc['name'] . ': ' . $conc['reason']); ?>">
                                                        <i class="fas fa-percent me-1"></i><?php echo htmlspecialchars($conc['name']); ?>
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
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5 py-1 text-secondary d-inline-flex align-items-center gap-1.5 plan-heads-toggle"
                                        data-fees-action="toggle-plan-breakdown"
                                        data-target="#planBreakdown-<?php echo (int)$plan['id']; ?>">
                                        <i class="fas fa-list-check text-primary"></i>
                                        <span><?php echo $headsCount; ?> <?php echo $headsCount === 1 ? 'Head' : 'Heads'; ?></span>
                                        <i class="fas fa-chevron-down ms-1 toggle-icon" style="font-size:0.65rem;"></i>
                                    </button>
                                </td>
                                <td class="py-2.5 d-none d-xl-table-cell text-nowrap">
                                    <?php if ($conc): ?>
                                        <div class="d-inline-flex align-items-center gap-1.5 px-2 py-1 rounded-pill bg-success-subtle text-success border border-success-subtle small fw-medium" title="<?php echo htmlspecialchars($conc['name'] . ': ' . $conc['reason']); ?>">
                                            <i class="fas fa-tags"></i>
                                            <span class="text-truncate" style="max-width: 140px;"><?php echo htmlspecialchars($conc['name']); ?></span>
                                            <span class="badge bg-success text-white rounded-pill ms-1" style="font-size: 0.68rem;">
                                                <?php echo $conc['discount_type'] === 'percent' ? number_format((float)$conc['discount_value'], 1) . '%' : INST_CURRENCY_SYMBOL . ' ' . number_format((float)$conc['discount_value'], 0); ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small"><i class="fas fa-minus me-1 opacity-50"></i>None</span>
                                    <?php endif; ?>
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
                                <td colspan="8" class="p-0 border-0">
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
                    $conc = $plan['concession_policy'] ?? null;
                    $invCount = (int)($plan['invoice_count'] ?? 0);
                    $stdCount = (int)($plan['student_count'] ?? 0);
                    $searchText = strtolower($plan['name'] . ' ' . $meta['label'] . ' ' . ($plan['session_name'] ?? '') . ' ' . ($plan['tech_name'] ?? '') . ' ' . ($plan['dept_name'] ?? ''));
                ?>
                <div class="col-12 col-lg-6 col-xxl-4 fees-plan-grid-col" data-status="<?php echo !empty($plan['is_active']) ? 'active' : 'inactive'; ?>" data-category="<?php echo htmlspecialchars($plan['plan_type'], ENT_QUOTES, 'UTF-8'); ?>" data-search-text="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="card border-0 shadow-sm rounded-4 h-100 fees-plan-card">
                        <div class="card-body p-0 d-flex flex-column justify-content-between h-100">
                            <div>
                                <!-- Plan Header -->
                                <div class="d-flex justify-content-between align-items-start p-3 pb-2 border-bottom border-light">
                                    <div class="d-flex align-items-start gap-2.5 flex-grow-1 me-2 min-w-0">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-icon-box fees-plan-<?php echo $planClass; ?>">
                                            <i class="fas <?php echo $meta['icon']; ?>"></i>
                                        </div>
                                        <div class="min-w-0 flex-grow-1">
                                            <h6 class="fw-bold mb-1 text-dark fees-plan-title" title="<?php echo htmlspecialchars($plan['name']); ?>">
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
                                        <?php if ($conc): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5 small fw-medium" title="<?php echo htmlspecialchars($conc['name'] . ': ' . $conc['reason']); ?>">
                                                <i class="fas fa-percent me-1"></i><?php echo $conc['discount_type'] === 'percent' ? number_format((float)$conc['discount_value'], 1) . '%' : INST_CURRENCY_SYMBOL . ' ' . number_format((float)$conc['discount_value'], 0); ?> off
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-white text-muted border rounded-pill px-2 py-0.5" style="font-size:0.68rem;">
                                                <i class="fas fa-check-circle me-1 text-secondary opacity-75"></i>Standard Rate
                                            </span>
                                        <?php endif; ?>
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
                <h5 class="fw-bold text-dark mb-1">No Academic Fee Plans Yet</h5>
                <p class="text-secondary small mx-auto mb-3" style="max-width:440px;">Create structured tuition packages and fee breakdowns linked to academic sessions.</p>
                <button type="button" class="btn btn-fee-primary rounded-pill px-4 py-2" data-fees-action="open-plan-modal">
                    <i class="fas fa-plus me-1.5"></i>Create Fee Plan
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- SUB-VIEW 2: CONCESSION POLICIES                    -->
    <!-- ═══════════════════════════════════════════════════ -->
    <div class="fees-subview-panel <?php echo $active_subview === 'concessions' ? 'active' : 'd-none'; ?>" id="subview-concessions">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4 concession-section-container">
            <div class="card-header bg-white border-bottom py-3 px-3 px-md-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="concession-header-icon bg-success-subtle text-success">
                        <i class="fas fa-percent"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold text-dark">Institutional Concession Policies</h6>
                        <small class="text-muted">Automatic plan-level discount rules applied during fee invoicing</small>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 py-1.5 d-inline-flex align-items-center gap-1.5 shadow-sm fw-bold"
                    data-fees-action="open-concession-modal">
                    <i class="fas fa-plus"></i>
                    <span>Add Policy</span>
                </button>
            </div>
            <div class="card-body p-0">
                <?php if (!empty($concession_policies)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 fees-dense-table">
                            <thead class="bg-light border-bottom">
                                <tr>
                                    <th class="ps-3 py-2.5 text-secondary text-uppercase small fw-bold">Policy Name</th>
                                    <th class="py-2.5 text-secondary text-uppercase small fw-bold">Fee Plan</th>
                                    <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Discount Rule</th>
                                    <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-lg-table-cell">Reason / Description</th>
                                    <th class="py-2.5 text-secondary text-uppercase small fw-bold text-nowrap">Status</th>
                                    <th class="py-2.5 text-secondary text-uppercase small fw-bold d-none d-xl-table-cell text-nowrap">Last Updated</th>
                                    <th class="pe-3 py-2.5 text-end text-secondary text-uppercase small fw-bold text-nowrap" style="min-width: 105px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="concessionsTableBody">
                                <?php foreach ($concession_policies as $policy):
                                    $status = !empty($policy['is_active']) ? 'active' : 'inactive';
                                ?>
                                <tr class="concession-table-row"
                                    data-policy-id="<?php echo (int)$policy['id']; ?>"
                                    data-status="<?php echo $status; ?>"
                                    data-search-text="<?php echo strtolower(htmlspecialchars($policy['name'] . ' ' . $policy['fee_plan_name'] . ' ' . ($policy['reason'] ?? ''), ENT_QUOTES, 'UTF-8')); ?>">
                                    <td class="ps-3 py-2.5">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="concession-policy-icon-box rounded-3 d-flex align-items-center justify-content-center flex-shrink-0">
                                                <i class="fas fa-tag text-success"></i>
                                            </div>
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="fw-bold text-dark policy-name-cell"><?php echo htmlspecialchars($policy['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php if (!empty($policy['reason'])): ?>
                                                    <div class="text-muted small d-lg-none mt-0.5 text-truncate" style="max-width: 220px;" title="<?php echo htmlspecialchars($policy['reason'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($policy['reason'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-2.5">
                                        <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-1 small">
                                            <i class="fas fa-layer-group me-1 text-primary opacity-75"></i><?php echo htmlspecialchars($policy['fee_plan_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="py-2.5 text-nowrap">
                                        <div class="fw-bold text-success">
                                            <?php echo $policy['discount_type'] === 'percent'
                                                ? number_format((float)$policy['discount_value'], 2) . '%'
                                                : INST_CURRENCY_SYMBOL . ' ' . number_format((float)$policy['discount_value'], 2); ?>
                                        </div>
                                        <small class="text-muted text-uppercase" style="font-size:0.68rem;"><?php echo htmlspecialchars($policy['discount_type'], ENT_QUOTES, 'UTF-8'); ?> deduction</small>
                                    </td>
                                    <td class="py-2.5 d-none d-lg-table-cell">
                                        <span class="text-secondary small"><?php echo htmlspecialchars($policy['reason'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td class="py-2.5 text-nowrap">
                                        <span class="badge rounded-pill <?php echo !empty($policy['is_active']) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border'; ?> concession-status-badge" style="font-size:0.75rem;">
                                            <i class="fas <?php echo !empty($policy['is_active']) ? 'fa-check-circle' : 'fa-pause-circle'; ?> me-1"></i>
                                            <span><?php echo !empty($policy['is_active']) ? 'Active' : 'Inactive'; ?></span>
                                        </span>
                                    </td>
                                    <td class="py-2.5 d-none d-xl-table-cell text-muted small text-nowrap">
                                        <?php echo !empty($policy['updated_at']) ? date('M j, Y', strtotime($policy['updated_at'])) : '-'; ?>
                                    </td>
                                    <td class="pe-3 py-2.5 text-end text-nowrap">
                                        <div class="d-inline-flex gap-1.5 align-items-center">
                                            <!-- Toggle Status Button -->
                                            <button type="button" class="btn btn-sm btn-light rounded-circle"
                                                data-fees-action="toggle-concession-policy"
                                                data-id="<?php echo (int)$policy['id']; ?>"
                                                title="<?php echo !empty($policy['is_active']) ? 'Disable Policy' : 'Enable Policy'; ?>">
                                                <i class="fas <?php echo !empty($policy['is_active']) ? 'fa-toggle-on text-success' : 'fa-toggle-off text-muted'; ?>"></i>
                                            </button>
                                            <!-- Edit Button -->
                                            <button type="button" class="btn btn-sm btn-light rounded-circle"
                                                data-fees-action="edit-concession-policy"
                                                data-policy='<?php echo htmlspecialchars(json_encode($policy), ENT_QUOTES, 'UTF-8'); ?>'
                                                title="Edit Policy">
                                                <i class="fas fa-pen text-primary"></i>
                                            </button>
                                            <!-- Delete Button -->
                                            <button type="button" class="btn btn-sm btn-light rounded-circle"
                                                data-fees-action="delete-concession-policy"
                                                data-id="<?php echo (int)$policy['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($policy['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Delete Policy">
                                                <i class="fas fa-trash text-danger"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="concession-empty-state text-center py-5 my-2">
                        <div class="concession-empty-icon mx-auto mb-3">
                            <i class="fas fa-tags"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">No Concession Policies Configured</h6>
                        <p class="text-muted small mx-auto mb-3" style="max-width:380px;">
                            Configure reusable discount policies (sibling discounts, staff child waivers, scholarships) to auto-apply on fee invoices.
                        </p>
                        <button type="button" class="btn btn-success rounded-pill px-4 py-2 fw-bold shadow-sm" data-fees-action="open-concession-modal">
                            <i class="fas fa-plus me-1.5"></i>Add Concession Policy
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- SUB-VIEW 3: QUICK FEE TYPES & CATALOG              -->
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
                    <span>All Heads</span>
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
                <h5 class="fw-bold text-dark mb-1">No Fee Types Configured</h5>
                <p class="text-secondary small mx-auto mb-3" style="max-width:440px;">Create quick fee types and catalog heads for simplified single-amount invoices.</p>
                <button type="button" class="btn btn-fee-primary rounded-pill px-4 py-2" data-fees-action="open-structure-modal">
                    <i class="fas fa-plus me-1.5"></i>Quick Fee Type
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
    <!-- RIGHT-SIDE OFFCANVAS: ADD / EDIT CONCESSION POLICY -->
    <!-- ═══════════════════════════════════════════════════ -->
    <div class="offcanvas offcanvas-end border-0 shadow-lg rounded-start-4 concession-policy-offcanvas" tabindex="-1" id="concessionPolicyOffcanvas" aria-labelledby="concessionOffcanvasTitle" style="max-width: 480px; width: 100%;">
        <div class="offcanvas-header border-bottom py-3 px-4 bg-light bg-opacity-50">
            <div class="d-flex align-items-center gap-2">
                <div class="concession-header-icon bg-success-subtle text-success">
                    <i class="fas fa-tags"></i>
                </div>
                <div>
                    <h5 class="offcanvas-title fw-bold text-dark" id="concessionOffcanvasTitle">Add Concession Policy</h5>
                    <small class="text-muted">Define auto-discount rule for fee plans</small>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <form id="concessionPolicyForm" class="d-flex flex-column h-100" method="POST" data-ajax-self="true" data-fees-submit="save-concession-policy">
            <div class="offcanvas-body p-4 flex-grow-1">
                <input type="hidden" name="action" value="save_concession_policy">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="policy_id" id="concessionPolicyId" value="">

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold small text-secondary mb-1">POLICY NAME</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="fas fa-tag"></i></span>
                            <input type="text" name="name" id="concessionPolicyName" class="form-control form-control-sm rounded-end-3 border-start-0 concession-input" maxlength="150" placeholder="Sibling Concession" required>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold small text-secondary mb-1">FEE PLAN</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="fas fa-layer-group"></i></span>
                            <select name="fee_plan_id" id="concessionPolicyPlanId" class="form-select form-select-sm rounded-end-3 border-start-0 concession-input" required>
                                <option value="">Select fee plan...</option>
                                <?php foreach ($fee_plans as $plan): ?>
                                    <option value="<?php echo (int)$plan['id']; ?>"><?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="col-sm-5 col-12">
                        <label class="form-label fw-semibold small text-secondary mb-1">DISCOUNT TYPE</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="fas fa-sliders-h"></i></span>
                            <select name="discount_type" id="concessionPolicyType" class="form-select form-select-sm rounded-end-3 border-start-0 concession-input">
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed (<?php echo INST_CURRENCY_SYMBOL; ?>)</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-sm-7 col-12">
                        <label class="form-label fw-semibold small text-secondary mb-1">DISCOUNT VALUE</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="fas fa-calculator"></i></span>
                            <input type="number" step="0.01" min="0.01" name="discount_value" id="concessionPolicyValue" class="form-control form-control-sm rounded-end-3 border-start-0 concession-input" placeholder="10.00" required>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold small text-secondary mb-1">REASON / DESCRIPTION</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="fas fa-comment-alt"></i></span>
                            <input type="text" name="reason" id="concessionPolicyReason" class="form-control form-control-sm rounded-end-3 border-start-0 concession-input" maxlength="255" placeholder="e.g. Sibling enrollment discount" required>
                        </div>
                    </div>

                    <div class="col-12 pt-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="concessionPolicyActive" checked>
                            <label class="form-check-label small fw-semibold text-dark" for="concessionPolicyActive">Policy is Active</label>
                        </div>
                        <small class="text-muted d-block mt-1" style="font-size:0.75rem;">When active, this concession is automatically deducted whenever an invoice is generated for the linked fee plan.</small>
                    </div>
                </div>
            </div>
            <div class="offcanvas-footer p-3 px-4 border-top bg-light bg-opacity-25 d-flex justify-content-between align-items-center gap-2">
                <button type="button" class="btn btn-light rounded-pill px-3 py-2 fw-semibold" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 fw-bold shadow-sm d-inline-flex align-items-center gap-2" id="concessionSubmitBtn">
                    <i class="fas fa-save"></i>
                    <span id="concessionSubmitBtnText">Save Policy</span>
                </button>
            </div>
        </form>
    </div>

</div>
