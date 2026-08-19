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
            <h4 class="fw-bold mb-1 text-dark" style="color: #0f172a !important;">Fee Management</h4>
            <p class="text-muted small mb-0" style="font-size: 0.88rem; color: #64748b !important;">Manage fee plans, categories and quick fee types for your institution.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-plan-modal" style="background-color: #2563eb; border-color: #2563eb; font-weight: 600; font-size: 0.88rem;">
                <i class="fas fa-layer-group"></i>
                <span>Create Fee Plan</span>
            </button>
            <button type="button" class="btn btn-outline-primary rounded-pill px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-structure-modal" style="color: #2563eb; border-color: #2563eb; font-weight: 600; font-size: 0.88rem; background-color: #ffffff;">
                <i class="fas fa-plus"></i>
                <span>Quick Fee Type</span>
            </button>
        </div>
    </div>

    <?php if (!empty($fee_plans)): ?>
    <!-- ── FEE PLANS SECTION ───────────────────────────── -->
    <div class="mb-5">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-2 fw-bold" style="background-color: #1d4ed8; color: #ffffff; font-size: 0.72rem; letter-spacing: 0.5px;">FEE PLANS</span>
            <small class="text-muted" style="font-size: 0.88rem; color: #64748b !important;">Grouped multi-line fee structures (e.g. Admission Package, Tuition Breakdown)</small>
        </div>
        <div class="row g-4">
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
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important;">
                    <div class="card-body p-0 d-flex flex-column justify-content-between">
                        <div>
                            <!-- Plan Header -->
                            <div class="d-flex justify-content-between align-items-start p-3 pb-2">
                                <div class="d-flex align-items-center gap-3 flex-grow-1 me-2">
                                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-icon-box fees-plan-<?php echo $planClass; ?>" style="width: 42px; height: 42px; font-size: 1.1rem; border-radius: 12px !important;">
                                        <i class="fas <?php echo $meta['icon']; ?>"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark fees-plan-title" style="font-size: 0.95rem; line-height: 1.25; color: #0f172a !important;"><?php echo htmlspecialchars($plan['name']); ?></h6>
                                        <div class="d-flex align-items-center gap-1 flex-wrap">
                                            <span class="badge rounded-pill small fw-normal fees-plan-badge fees-plan-<?php echo $planClass; ?>" style="padding: 3px 10px; font-size: 0.68rem; font-weight: 500;"><?php echo $meta['label']; ?></span>
                                            <?php if (!empty($plan['session_name'])): ?>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 rounded-pill fees-session-badge"><?php echo htmlspecialchars($plan['session_name']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex gap-1 flex-shrink-0">
                                    <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan" style="width: 30px; height: 30px; padding: 0; display: inline-flex; align-items: center; justify-content: center; background: #f8fafc;"><i class="fas fa-copy" style="font-size: 0.75rem; color: #2563eb;"></i></button>
                                    <button type="button" class="btn btn-sm btn-light text-primary rounded-circle" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan" style="width: 30px; height: 30px; padding: 0; display: inline-flex; align-items: center; justify-content: center; background: #f8fafc;"><i class="fas fa-pen" style="font-size: 0.75rem; color: #2563eb;"></i></button>
                                    <button type="button" class="btn btn-sm btn-light text-danger rounded-circle" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan" style="width: 30px; height: 30px; padding: 0; display: inline-flex; align-items: center; justify-content: center; background: #f8fafc;"><i class="fas fa-trash" style="font-size: 0.75rem; color: #ef4444;"></i></button>
                                </div>
                            </div>

                            <!-- Total -->
                            <div class="text-center py-2 border-top border-bottom mx-3 fees-plan-total-wrap" style="border-color: #f1f5f9 !important;">
                                <div class="small text-muted fw-bold text-uppercase fees-plan-total-label" style="letter-spacing: 0.8px; font-size: 0.68rem; color: #94a3b8 !important;">TOTAL PACKAGE</div>
                                <div class="fw-bold fees-plan-total fees-plan-text-<?php echo $planClass; ?>" style="font-size: 1.45rem; font-weight: 700;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total, 2); ?></div>
                            </div>

                            <!-- Line Items -->
                            <div class="p-3 pt-2">
                                <?php if (!empty($plan['items'])): ?>
                                <div class="d-flex flex-column gap-1 fees-plan-items" style="max-height: 190px; overflow-y: auto;">
                                    <?php foreach ($plan['items'] as $item): ?>
                                    <div class="d-flex justify-content-between align-items-center py-1.5 border-bottom fees-plan-item" style="border-color: #f8fafc !important;">
                                        <div class="d-flex align-items-center gap-1 overflow-hidden me-2">
                                            <?php if (!$item['is_mandatory']): ?>
                                            <span class="badge bg-light text-muted fees-opt-badge" style="font-size: 0.55rem;">OPT</span>
                                            <?php endif; ?>
                                            <span class="text-secondary small text-truncate" style="font-size: 0.85rem; color: #475569 !important;"><?php echo htmlspecialchars($item['label']); ?></span>
                                        </div>
                                        <span class="fw-bold small text-dark flex-shrink-0" style="font-size: 0.85rem; color: #0f172a !important;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted small text-center my-2">No items yet.</p>
                                <?php endif; ?>
                            </div>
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
    <div class="mt-4">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-1.5 fw-bold" style="background-color: #eff6ff; color: #2563eb; font-size: 0.68rem; letter-spacing: 0.5px;">QUICK FEE TYPES</span>
            <small class="text-muted" style="font-size: 0.8rem; color: #94a3b8 !important;">Simple single-amount fee types used for bulk invoice generation</small>
        </div>
        <?php
        $grouped = [];
        foreach ($structures as $st) {
            $cat = !empty($st['category']) ? strtoupper($st['category']) : 'GENERAL';
            $grouped[$cat][] = $st;
        }
        ?>
        <?php foreach ($grouped as $cat_name => $cat_structures): ?>
        <div class="mb-4">
            <h6 class="fw-bold text-uppercase mb-2" style="color: #2563eb; font-size: 0.75rem; letter-spacing: 0.5px;"><?php echo htmlspecialchars($cat_name); ?></h6>
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($cat_structures as $st): ?>
                <div class="card border-0 shadow-sm <?php echo !($st['is_active'] ?? 1) ? 'opacity-50' : ''; ?>" style="width: 280px; max-width: 100%; border: 1px solid #eef2f7 !important; border-radius: 12px !important;">
                    <div class="card-body p-3 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start mb-1.5 gap-2">
                                <h6 class="fw-bold text-dark mb-0 fees-quick-title" style="font-size: 0.85rem; line-height: 1.25; color: #1e293b !important;"><?php echo htmlspecialchars($st['title']); ?></h6>
                                <div class="d-flex gap-2 flex-shrink-0 pt-0.5">
                                    <i class="fas fa-pen text-primary cursor-pointer"
                                        data-fees-action="open-edit-structure-modal" data-structure='<?php echo htmlspecialchars(json_encode($st), ENT_QUOTES, 'UTF-8'); ?>' title="Edit"
                                        style="font-size: 0.7rem; color: #2563eb !important; cursor: pointer;"></i>
                                    <i class="fas fa-trash text-danger cursor-pointer"
                                        data-fees-action="delete-structure" data-id="<?php echo (int)$st['id']; ?>" title="Delete"
                                        style="font-size: 0.7rem; color: #ef4444 !important; cursor: pointer;"></i>
                                </div>
                            </div>
                            <div class="fw-bold text-primary mb-1.5 fees-quick-amount" style="font-size: 1.15rem; color: #2563eb !important; font-weight: 700;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($st['amount'], 2); ?></div>
                            <?php if (!empty($st['description'])): ?>
                            <p class="text-muted small mb-2 fees-quick-desc" style="font-size: 0.72rem; color: #94a3b8 !important; line-height: 1.35;"><?php echo htmlspecialchars($st['description']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-auto" style="border-color: #f1f5f9 !important;">
                            <span class="badge rounded-pill fw-normal px-2 py-0.5" style="background-color: #eff6ff; color: #2563eb; font-size: 0.62rem; font-weight: 500;"><?php echo ucfirst(str_replace('_',' ',$st['frequency'])); ?></span>
                            <div class="text-muted small fees-quick-meta" style="font-size: 0.65rem; color: #94a3b8 !important;">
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
