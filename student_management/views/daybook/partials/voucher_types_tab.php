<?php
/**
 * ScholarAIMS - Voucher Types Configuration Tab Partial
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="ti ti-tags me-2 text-primary"></i>Voucher Types &amp; Prefixes
                </h5>
                <p class="text-muted small mb-0">Configurable receipt and payment voucher types with automatic sequential serial numbering</p>
            </div>
            <div>
                <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#voucherTypeModal" id="btnOpenAddVoucherType">
                    <i class="ti ti-plus me-1"></i>Add Voucher Type
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="voucherTypesTable">
                <thead class="table-light">
                    <tr>
                        <th class="border-0 rounded-start">Type Code</th>
                        <th class="border-0">Display Label</th>
                        <th class="border-0">Serial Prefix</th>
                        <th class="border-0 text-center">Affects Cashbook</th>
                        <th class="border-0 text-center">Affects Bankbook</th>
                        <th class="border-0 rounded-end text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($voucher_types)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <div class="mb-2"><i class="ti ti-tags fs-1 text-muted opacity-50"></i></div>
                                <h6 class="fw-semibold text-dark">No Voucher Types Configured</h6>
                                <p class="small text-muted mb-3">Create standard voucher types (CRV, CPV, BRV, BPV, JV) to enable transactions.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#voucherTypeModal">
                                    <i class="ti ti-plus me-1"></i>Add Voucher Type
                                </button>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($voucher_types as $vt): ?>
                            <tr>
                                <td>
                                    <span class="badge rounded-pill bg-primary-subtle text-primary font-monospace fw-bold px-3 py-1">
                                        <?= htmlspecialchars($vt['type_code'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($vt['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <span class="font-monospace text-dark fw-bold"><?= htmlspecialchars($vt['prefix'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if (!empty($vt['affects_cashbook'])): ?>
                                        <span class="badge rounded-pill bg-success-subtle text-success px-2 py-1 small">
                                            <i class="ti ti-check me-1"></i>Yes
                                        </span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-light text-muted px-2 py-1 small">No</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if (!empty($vt['affects_bankbook'])): ?>
                                        <span class="badge rounded-pill bg-info-subtle text-info px-2 py-1 small">
                                            <i class="ti ti-check me-1"></i>Yes
                                        </span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-light text-muted px-2 py-1 small">No</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-voucher-type"
                                            data-voucher-type='<?= json_encode($vt, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>'>
                                        <i class="ti ti-edit me-1"></i>Edit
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
