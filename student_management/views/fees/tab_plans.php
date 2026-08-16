<?php
/**
 * Fee Plans & Structures Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo ($active_tab == 'structures' || !in_array($active_tab, ['structures','expenses','salary','settings'])) ? 'show active' : ''; ?>" id="structures">

    <!-- ── SECTION HEADER ─────────────────────────────── -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h5 class="fw-bold mb-0 text-dark">Fee Management</h5>
            <p class="text-muted small mb-0">Manage fee plans, categories and quick fee types for your institution.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4" data-fees-action="open-plan-modal">
                <i class="fas fa-layer-group me-2"></i>Create Fee Plan
            </button>
            <button type="button" class="btn btn-outline-primary rounded-pill px-4" data-fees-action="open-structure-modal">
                <i class="fas fa-plus me-2"></i>Quick Fee Type
            </button>
        </div>
    </div>

    <?php if (!empty($fee_plans)): ?>
    <!-- ── FEE PLANS SECTION ───────────────────────────── -->
    <div class="mb-5">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill bg-primary px-3 py-2 fw-bold fees-section-badge">FEE PLANS</span>
            <small class="text-muted">Grouped multi-line fee structures (e.g. Admission Package, Tuition Breakdown)</small>
        </div>
        <div class="row g-3">
            <?php
            $plan_type_meta = [
                'admission'    => ['label'=>'Admission',    'color'=>'#0ea5e9', 'bg'=>'#e0f2fe', 'icon'=>'fa-door-open'],
                'tuition'      => ['label'=>'Tuition',      'color'=>'#7c3aed', 'bg'=>'#ede9fe', 'icon'=>'fa-graduation-cap'],
                'monthly'      => ['label'=>'Monthly',      'color'=>'#16a34a', 'bg'=>'#dcfce7', 'icon'=>'fa-calendar-alt'],
                'scholarship'  => ['label'=>'Scholarship',  'color'=>'#d97706', 'bg'=>'#fef3c7', 'icon'=>'fa-star'],
                'supplementary'=> ['label'=>'Supplementary','color'=>'#db2777', 'bg'=>'#fce7f3', 'icon'=>'fa-file-alt'],
                'custom'       => ['label'=>'Custom',       'color'=>'#64748b', 'bg'=>'#f1f5f9', 'icon'=>'fa-tag'],
            ];
            ?>
            <?php foreach ($fee_plans as $plan):
                $meta  = $plan_type_meta[$plan['plan_type']] ?? $plan_type_meta['custom'];
                $planClass = array_key_exists($plan['plan_type'], $plan_type_meta) ? $plan['plan_type'] : 'custom';
                $total = array_sum(array_column($plan['items'], 'amount'));
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                    <div class="card-body p-0">
                        <!-- Plan Header -->
                        <div class="d-flex justify-content-between align-items-start p-3 pb-2">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 me-2">
                                <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-icon-box fees-plan-<?php echo $planClass; ?>">
                                    <i class="fas <?php echo $meta['icon']; ?> small"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-0 text-dark fees-plan-title"><?php echo htmlspecialchars($plan['name']); ?></h6>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="badge rounded-pill small fw-normal fees-plan-badge fees-plan-<?php echo $planClass; ?>"><?php echo $meta['label']; ?></span>
                                        <?php if (!empty($plan['session_name'])): ?>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 rounded-pill fees-session-badge"><?php echo htmlspecialchars($plan['session_name']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex gap-1 flex-shrink-0">
                                <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan"><i class="fas fa-copy fees-plan-action-icon"></i></button>
                                <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan"><i class="fas fa-pen fees-plan-action-icon"></i></button>
                                <button type="button" class="btn btn-sm btn-light text-danger rounded-circle" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan"><i class="fas fa-trash fees-plan-action-icon"></i></button>
                            </div>
                        </div>

                        <!-- Total -->
                        <div class="text-center py-2 border-top border-bottom mx-3 fees-plan-total-wrap">
                            <div class="small text-muted fw-bold text-uppercase fees-plan-total-label">Total Package</div>
                            <div class="fw-bold fees-plan-total fees-plan-text-<?php echo $planClass; ?>"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total, 2); ?></div>
                        </div>

                        <!-- Line Items -->
                        <div class="p-3 pt-2">
                            <?php if (!empty($plan['items'])): ?>
                            <div class="d-flex flex-column gap-1 fees-plan-items">
                                <?php foreach ($plan['items'] as $item): ?>
                                <div class="d-flex justify-content-between align-items-center py-1 border-bottom fees-plan-item">
                                    <div class="d-flex align-items-center gap-1">
                                        <?php if (!$item['is_mandatory']): ?>
                                        <span class="badge bg-light text-muted fees-opt-badge">OPT</span>
                                        <?php endif; ?>
                                        <span class="text-dark small"><?php echo htmlspecialchars($item['label']); ?></span>
                                    </div>
                                    <span class="fw-bold small text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <p class="text-muted small text-center my-2">No items yet.</p>
                            <?php endif; ?>
                        </div>

                        <!-- Meta Footer -->
                        <?php if ($plan['applies_to_class'] || $plan['dept_name'] || $plan['tech_name']): ?>
                        <div class="px-3 pb-3">
                            <div class="p-2 rounded-3 small text-muted fees-plan-meta">
                                <?php if ($plan['tech_name']): ?>
                                    <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($plan['tech_name']); ?>
                                <?php elseif ($plan['dept_name']): ?>
                                    <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($plan['dept_name']); ?>
                                <?php endif; ?>
                                <?php if ($plan['applies_to_class']): ?>
                                    <i class="fas fa-users ms-2 me-1"></i><?php echo htmlspecialchars($plan['applies_to_class']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── QUICK FEE TYPES (fee_structures) ──────────────── -->
    <?php if (!empty($structures)): ?>
    <div>
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary px-3 py-2 fw-bold fees-section-badge">QUICK FEE TYPES</span>
            <small class="text-muted">Simple single-amount fee types used for bulk invoice generation</small>
        </div>
        <?php
        $grouped = [];
        foreach ($structures as $st) {
            $cat = $st['category'] ?? 'General';
            $grouped[$cat][] = $st;
        }
        ?>
        <?php foreach ($grouped as $cat_name => $cat_structures): ?>
        <div class="mb-4">
            <?php if (count($grouped) > 1): ?>
            <h6 class="fw-bold text-secondary text-uppercase small mb-2 fees-category-title"><?php echo htmlspecialchars($cat_name); ?></h6>
            <?php endif; ?>
            <div class="row g-3">
                <?php foreach ($cat_structures as $st): ?>
                <div class="col-md-4 col-lg-3">
                    <div class="card h-100 border-0 shadow-sm rounded-4 <?php echo !($st['is_active'] ?? 1) ? 'opacity-50' : ''; ?>">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="fw-bold text-dark mb-0 fees-quick-title"><?php echo htmlspecialchars($st['title']); ?></h6>
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-light text-primary rounded-circle p-1 fees-quick-action-btn"
                                        data-fees-action="open-edit-structure-modal" data-structure='<?php echo htmlspecialchars(json_encode($st), ENT_QUOTES, 'UTF-8'); ?>' title="Edit">
                                        <i class="fas fa-pen fees-quick-action-icon"></i>
                                    </button>
                                    <button class="btn btn-sm btn-light text-danger rounded-circle p-1 fees-quick-action-btn"
                                        data-fees-action="delete-structure" data-id="<?php echo (int)$st['id']; ?>" title="Delete">
                                        <i class="fas fa-trash fees-quick-action-icon"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="fw-bold text-primary mb-2 fees-quick-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($st['amount'], 2); ?></div>
                            <?php if (!empty($st['description'])): ?>
                            <p class="text-muted small mb-2 fees-quick-desc"><?php echo htmlspecialchars($st['description']); ?></p>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-1">
                                <span class="badge bg-light text-secondary border fees-quick-badge"><?php echo ucfirst(str_replace('_',' ',$st['frequency'])); ?></span>
                                <div class="text-muted fees-quick-meta">
                                    <?php if ($st['tech_name']): ?>
                                        <i class="fas fa-microchip me-1"></i><?php echo htmlspecialchars($st['tech_name']); ?>
                                    <?php elseif ($st['dept_name']): ?>
                                        <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($st['dept_name']); ?>
                                    <?php else: ?>
                                        <i class="fas fa-users me-1"></i>All
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <?php if (empty($fee_plans)): ?>
    <div class="text-center py-5">
        <div class="mb-3"><i class="fas fa-layer-group text-muted fees-empty-icon"></i></div>
        <h5 class="fw-bold text-muted">No Fee Structures Yet</h5>
        <p class="text-secondary small">Create a <strong>Fee Plan</strong> for complex, grouped fee breakdowns (e.g. Admission Package)<br>or a <strong>Quick Fee Type</strong> for simple recurring fees (e.g. Monthly Tuition).</p>
        <div class="d-flex justify-content-center gap-2 mt-3">
            <button type="button" class="btn btn-primary rounded-pill px-4" data-fees-action="open-plan-modal"><i class="fas fa-layer-group me-2"></i>Create Fee Plan</button>
            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-fees-action="open-structure-modal"><i class="fas fa-plus me-2"></i>Quick Fee Type</button>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
