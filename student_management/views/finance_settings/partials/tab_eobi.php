<?php
/**
 * Finance Settings - EOBI Statutory Contribution Policies Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="tab-pane fade <?= $active_tab === 'eobi_policy' ? 'show active' : '' ?>" id="tab-eobi-policy" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-amber">
                    <i class="fas fa-receipt fs-5"></i>
                </div>
                <div>
                    <h5 class="fw-bold mb-0 text-dark">EOBI Statutory Contribution Policies</h5>
                    <p class="text-muted small mb-0">Manage federal Employees Old-Age Benefits Institution (EOBI) wage ceilings and dual contribution schedules</p>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm" id="btnAddNewEobi" data-bs-toggle="modal" data-bs-target="#eobiPolicyModal">
                <i class="fas fa-plus me-1"></i>Add EOBI Policy
            </button>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="py-2.5 px-3 small text-uppercase">POLICY</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">WAGE CEILING</th>
                        <th class="py-2.5 px-3 small text-uppercase">BASIS</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">EMPLOYEE</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">EMPLOYER</th>
                        <th class="py-2.5 px-3 small text-uppercase">EFFECTIVE</th>
                        <th class="py-2.5 px-3 small text-uppercase">STATUS</th>
                        <th class="py-2.5 px-3 text-end small text-uppercase">ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($eobi_slabs)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted small">No EOBI contribution tiers configured yet. Click "Add EOBI Policy" above to create one.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($eobi_slabs as $sl): ?>
                            <tr>
                                <td class="px-3 fw-bold"><?= htmlspecialchars($sl['slab_name']) ?></td>
                                <td class="px-3 text-end font-monospace"><?= $currency ?> <?= number_format($sl['minimum_wage'], 2) ?></td>
                                <td class="px-3"><?= htmlspecialchars(str_replace('_', ' ', ucfirst($sl['contribution_basis'] ?? 'fixed'))) ?></td>
                                <td class="px-3 text-end font-monospace"><?= $currency ?> <?= number_format($sl['employee_fixed_amount'], 2) ?></td>
                                <td class="px-3 text-end font-monospace"><?= $currency ?> <?= number_format($sl['employer_fixed_amount'], 2) ?></td>
                                <td class="px-3 small text-muted">
                                    <?= htmlspecialchars($sl['effective_from'] ?? '1970-01-01') ?>
                                    <?= !empty($sl['effective_to']) ? ' to ' . htmlspecialchars($sl['effective_to']) : ' onward' ?>
                                </td>
                                <td class="px-3"><span class="badge <?= $sl['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $sl['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                <td class="px-3 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-eobi"
                                            data-id="<?= (int)$sl['id'] ?>"
                                            data-name="<?= htmlspecialchars($sl['slab_name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-wage="<?= htmlspecialchars((string)$sl['minimum_wage'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-basis="<?= htmlspecialchars($sl['contribution_basis'] ?? 'fixed', ENT_QUOTES, 'UTF-8') ?>"
                                            data-employee="<?= htmlspecialchars((string)$sl['employee_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-employer="<?= htmlspecialchars((string)$sl['employer_fixed_amount'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-employee-rate="<?= htmlspecialchars((string)($sl['employee_rate_percent'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-employer-rate="<?= htmlspecialchars((string)($sl['employer_rate_percent'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"
                                            data-effective-from="<?= htmlspecialchars($sl['effective_from'] ?? '1970-01-01', ENT_QUOTES, 'UTF-8') ?>"
                                            data-effective-to="<?= htmlspecialchars($sl['effective_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-active="<?= $sl['is_active'] ? '1' : '0' ?>">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
