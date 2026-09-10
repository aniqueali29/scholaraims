<?php
/**
 * Fee Plans & Structures Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo ($active_tab == 'structures' || !in_array($active_tab, ['structures','bank_scroll'])) ? 'show active' : ''; ?>" id="structures">

    <!-- ── SECTION HEADER ─────────────────────────────── -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark fees-heading">Fee Management</h4>
            <p class="text-muted small mb-0 fees-subheading">Manage fee plans, categories and quick fee types for your institution.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-fee-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-plan-modal" data-tour="fees-btn-create-plan">
                <i class="fas fa-layer-group"></i>
                <span>Create Fee Plan</span>
            </button>
            <button type="button" class="btn btn-fee-outline rounded-pill px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-structure-modal" data-tour="fees-btn-quick-type">
                <i class="fas fa-plus"></i>
                <span>Quick Fee Type</span>
            </button>
        </div>
    </div>

    <?php if (!empty($fee_plans)): ?>
    <!-- ── FEE PLANS SECTION ───────────────────────────── -->
    <div class="mb-5">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-2 fw-bold badge-fee-plans">FEE PLANS</span>
            <small class="text-muted fees-plans-desc">Grouped multi-line fee structures (e.g. Admission Package, Tuition Breakdown)</small>
        </div>
        <div class="row g-4" data-tour="fees-plans-grid">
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
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden fees-plan-card">
                    <div class="card-body p-0 d-flex flex-column justify-content-between">
                        <div>
                            <!-- Plan Header -->
                            <div class="d-flex justify-content-between align-items-start p-3 pb-2">
                                <div class="d-flex align-items-center gap-3 flex-grow-1 me-2">
                                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fees-plan-icon-box fees-plan-<?php echo $planClass; ?>">
                                        <i class="fas <?php echo $meta['icon']; ?>"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark fees-plan-title"><?php echo htmlspecialchars($plan['name']); ?></h6>
                                        <div class="d-flex align-items-center gap-1 flex-wrap">
                                            <span class="badge rounded-pill small fw-normal fees-plan-badge fees-plan-<?php echo $planClass; ?>"><?php echo $meta['label']; ?></span>
                                            <?php if (!empty($plan['session_name'])): ?>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 rounded-pill fees-session-badge"><?php echo htmlspecialchars($plan['session_name']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex gap-1 flex-shrink-0">
                                    <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-clone-modal" data-id="<?php echo (int)$plan['id']; ?>" data-name="<?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Clone Plan"><i class="fas fa-copy icon-plan-action-blue"></i></button>
                                    <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="open-plan-modal" data-id="<?php echo (int)$plan['id']; ?>" title="Edit Plan"><i class="fas fa-pen icon-plan-action-blue"></i></button>
                                    <button type="button" class="btn btn-sm btn-light rounded-circle btn-plan-action" data-fees-action="delete-plan" data-id="<?php echo (int)$plan['id']; ?>" title="Delete Plan"><i class="fas fa-trash icon-plan-action-red"></i></button>
                                </div>
                            </div>

                            <!-- Total -->
                            <div class="text-center py-2 border-top border-bottom mx-3 fees-plan-total-wrap">
                                <div class="small text-muted fw-bold text-uppercase fees-plan-total-label">TOTAL PACKAGE</div>
                                <div class="fw-bold fees-plan-total fees-plan-text-<?php echo $planClass; ?>"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total, 2); ?></div>
                            </div>

                            <!-- Line Items -->
                            <div class="p-3 pt-2">
                                <?php if (!empty($plan['items'])): ?>
                                <div class="d-flex flex-column gap-1 fees-plan-items">
                                    <?php foreach ($plan['items'] as $item): ?>
                                    <div class="d-flex justify-content-between align-items-center py-1.5 border-bottom fees-plan-item">
                                        <div class="d-flex align-items-center gap-1 overflow-hidden me-2 flex-wrap">
                                            <?php if (!$item['is_mandatory']): ?>
                                            <span class="badge bg-light text-muted fees-opt-badge" title="Optional line item">OPT</span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['academic_year_no'])): ?>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-10 fees-opt-badge" title="Academic Period / Year">Period <?php echo (int)$item['academic_year_no']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['installment_no'])): ?>
                                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-10 fees-opt-badge" title="Installment Schedule">Inst <?php echo (int)$item['installment_no']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['skip_for_direct_entry'])): ?>
                                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-10 fees-opt-badge" title="Excluded for Direct / Transfer Entry">Direct Skip</span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['fee_head_id']) && !empty($item['head_title'])): ?>
                                            <span class="badge bg-teal bg-opacity-10 text-teal border border-opacity-10 fees-opt-badge" style="color:#0d9488;border-color:#99f6e4;" title="Linked to catalog fee head: <?php echo htmlspecialchars($item['head_title']); ?>"><i class="fas fa-link me-1" style="font-size:0.6rem;"></i><?php echo htmlspecialchars($item['head_title']); ?></span>
                                            <?php endif; ?>
                                            <span class="text-secondary small text-truncate fees-plan-item-label"><?php echo htmlspecialchars($item['label']); ?></span>
                                        </div>
                                        <span class="fw-bold small text-dark flex-shrink-0 fees-plan-item-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($item['amount'], 0); ?></span>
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

    <?php if (!empty($fee_plans)): ?>
    <div class="mb-5">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-2 fw-bold badge-fee-plans">CONCESSION POLICIES</span>
            <small class="text-muted fees-plans-desc">Reusable plan-level discounts applied automatically to generated invoices</small>
        </div>
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <?php if (!empty($concession_policies)): ?>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($concession_policies as $policy): ?>
                                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2">
                                        <div class="min-w-0 pe-3">
                                            <div class="fw-bold text-dark small"><?php echo htmlspecialchars($policy['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small">
                                                <?php echo htmlspecialchars($policy['fee_plan_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <span class="mx-1">•</span>
                                                <?php echo htmlspecialchars($policy['reason'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <div class="fw-bold text-success small">
                                                <?php echo $policy['discount_type'] === 'percent'
                                                    ? number_format((float)$policy['discount_value'], 2) . '%'
                                                    : INST_CURRENCY_SYMBOL . ' ' . number_format((float)$policy['discount_value'], 2); ?>
                                            </div>
                                            <span class="badge rounded-pill <?php echo !empty($policy['is_active']) ? 'bg-success-subtle text-success' : 'bg-light text-muted'; ?>">
                                                <?php echo !empty($policy['is_active']) ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center text-muted small py-4">No concession policies configured.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <form class="card border-0 shadow-sm rounded-4 h-100" method="POST" data-ajax-self="true" data-fees-submit="save-concession-policy">
                    <div class="card-body p-3">
                        <input type="hidden" name="action" value="save_concession_policy">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">POLICY NAME</label>
                                <input type="text" name="name" class="form-control rounded-3 border-0 bg-light" maxlength="150" placeholder="Sibling Concession" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">FEE PLAN</label>
                                <select name="fee_plan_id" class="form-select rounded-3 border-0 bg-light" required>
                                    <option value="">Select plan...</option>
                                    <?php foreach ($fee_plans as $plan): ?>
                                        <option value="<?php echo (int)$plan['id']; ?>"><?php echo htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="form-label fw-bold small text-secondary">TYPE</label>
                                <select name="discount_type" class="form-select rounded-3 border-0 bg-light">
                                    <option value="fixed">Fixed</option>
                                    <option value="percent">Percent</option>
                                </select>
                            </div>
                            <div class="col-7">
                                <label class="form-label fw-bold small text-secondary">VALUE</label>
                                <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control rounded-3 border-0 bg-light" placeholder="10.00" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">REASON</label>
                                <input type="text" name="reason" class="form-control rounded-3 border-0 bg-light" maxlength="255" placeholder="Sibling Concession" required>
                            </div>
                            <div class="col-12 d-flex justify-content-between align-items-center">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="concessionPolicyActive" checked>
                                    <label class="form-check-label small fw-semibold" for="concessionPolicyActive">Active</label>
                                </div>
                                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">
                                    <i class="fas fa-save me-2"></i>Save Policy
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── QUICK FEE TYPES (fee_structures) ──────────────── -->
    <?php if (!empty($structures)): ?>
    <div class="mt-4" data-tour="fees-structures-list">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-1.5 fw-bold badge-quick-fee-types">QUICK FEE TYPES</span>
            <small class="text-muted fees-quick-desc-header">Simple single-amount fee types used for bulk invoice generation</small>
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
            <h6 class="fw-bold text-uppercase mb-2 fees-cat-header"><?php echo htmlspecialchars($cat_name); ?></h6>
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($cat_structures as $st): ?>
                <div class="card border-0 shadow-sm fees-structure-card <?php echo !($st['is_active'] ?? 1) ? 'opacity-50' : ''; ?>">
                    <div class="card-body p-3 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start mb-1.5 gap-2">
                                <h6 class="fw-bold text-dark mb-0 fees-quick-title"><?php echo htmlspecialchars($st['title']); ?></h6>
                                <div class="d-flex gap-2 flex-shrink-0 pt-0.5">
                                    <i class="fas fa-pen icon-structure-action text-primary"
                                        data-fees-action="open-edit-structure-modal" data-structure='<?php echo htmlspecialchars(json_encode($st), ENT_QUOTES, 'UTF-8'); ?>' title="Edit"></i>
                                    <i class="fas fa-trash icon-structure-action text-danger"
                                        data-fees-action="delete-structure" data-id="<?php echo (int)$st['id']; ?>" title="Delete"></i>
                                </div>
                            </div>
                            <div class="fw-bold text-primary mb-1.5 fees-quick-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($st['amount'], 2); ?></div>
                            <?php if (!empty($st['description'])): ?>
                            <p class="text-muted small mb-2 fees-quick-desc"><?php echo htmlspecialchars($st['description']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-auto fees-structure-footer">
                            <span class="badge rounded-pill fw-normal px-2 py-0.5 fees-frequency-badge"><?php echo ucfirst(str_replace('_',' ',$st['frequency'])); ?></span>
                            <div class="text-muted small fees-quick-meta">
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
