<?php
/**
 * Vendors & Suppliers Master Partial
 * FoxPro Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 */
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-4 w-100 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold mb-0 text-dark">Vendors & Suppliers Catalog</h5>
                <small class="text-muted">Manage registered commercial vendors, suppliers, and procurement accounts</small>
            </div>
            <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-vendor-modal" id="btnNewVendor">
                <i class="fas fa-plus"></i>
                <span>Add Vendor</span>
            </button>
        </div>
        <div class="table-responsive w-100">
            <table class="table table-hover align-middle mb-0" id="vendorsTable" data-tour="expense-vendors-table">
                <thead class="table-light">
                    <tr class="text-uppercase small">
                        <th>Vendor / Supplier</th>
                        <th>Contact Person</th>
                        <th>Phone & Email</th>
                        <th>NTN / Tax #</th>
                        <th class="text-end">Total Billed</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody id="vendorTableBody">
                    <?php if (empty($vendors)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted">No vendors registered yet. Click <strong>Add Vendor</strong> to create your first supplier profile.</td></tr>
                    <?php else: ?>
                        <?php foreach ($vendors as $v): ?>
                        <tr class="vendor-row" data-vendor-id="<?= (int)$v['id'] ?>">
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($v['vendor_name']) ?></div>
                                <?php if (!empty($v['address'])): ?>
                                    <small class="text-muted text-truncate d-inline-block max-w-200"><?= htmlspecialchars($v['address']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($v['contact_person'] ?: '—') ?></td>
                            <td>
                                <?php if (!empty($v['phone'])): ?>
                                    <div><i class="fas fa-phone-alt text-muted me-1 small"></i><?= htmlspecialchars($v['phone']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($v['email'])): ?>
                                    <div><i class="fas fa-envelope text-muted me-1 small"></i><small><?= htmlspecialchars($v['email']) ?></small></div>
                                <?php endif; ?>
                                <?php if (empty($v['phone']) && empty($v['email'])): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($v['ntn_tax_number'])): ?>
                                    <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($v['ntn_tax_number']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="fw-bold text-dark"><?= $currency ?> <?= number_format((float)($v['total_spent'] ?? 0), 2) ?></div>
                                <small class="text-muted"><?= (int)($v['expense_count'] ?? 0) ?> bill(s)</small>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($v['is_active'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 small">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 small">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex align-items-center justify-content-center gap-1">
                                    <button type="button" class="btn btn-sm btn-light text-primary rounded-circle p-0 action-icon-btn" data-fees-action="edit-vendor" data-vendor='<?= htmlspecialchars(json_encode($v), ENT_QUOTES, 'UTF-8') ?>' title="Edit Vendor">
                                        <i class="fas fa-pencil-alt"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0 action-icon-btn" data-fees-action="delete-vendor" data-id="<?= (int)$v['id'] ?>" data-name="<?= htmlspecialchars($v['vendor_name'], ENT_QUOTES, 'UTF-8') ?>" title="Delete / Deactivate Vendor">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
