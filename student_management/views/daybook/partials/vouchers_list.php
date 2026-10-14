<?php
/**
 * ScholarAIMS - Daybook Vouchers List Partial
 * View Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="ti ti-file-text me-2 text-primary"></i>Posted Accounting Vouchers
                </h5>
                <p class="text-muted small mb-0">Immutable multi-entry vouchers with sequential audit tracking</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#postVoucherModal">
                    <i class="ti ti-plus me-1"></i>Post New Voucher
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="vouchersTable">
                <thead class="table-light">
                    <tr>
                        <th class="border-0 rounded-start">Voucher No</th>
                        <th class="border-0">Date</th>
                        <th class="border-0">Type</th>
                        <th class="border-0">Narration</th>
                        <th class="border-0 text-end">Amount</th>
                        <th class="border-0 text-center">Status</th>
                        <th class="border-0 rounded-end text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_vouchers)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <div class="mb-2"><i class="ti ti-notebook fs-1 text-muted opacity-50"></i></div>
                                <h6 class="fw-semibold text-dark">No Accounting Vouchers Found</h6>
                                <p class="small text-muted mb-3">Post your first cash or bank voucher using the button above.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#postVoucherModal">
                                    <i class="ti ti-plus me-1"></i>Post Voucher Now
                                </button>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_vouchers as $v): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-dark font-monospace"><?= htmlspecialchars($v['voucher_no'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <span class="small text-muted"><?= htmlspecialchars(formatDisplayDate($v['voucher_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <?php
                                    $prefix = $v['prefix'] ?? 'JV';
                                    $badgeClass = 'bg-secondary-subtle text-secondary';
                                    if (str_contains($prefix, 'CR')) $badgeClass = 'bg-success-subtle text-success';
                                    elseif (str_contains($prefix, 'CP')) $badgeClass = 'bg-danger-subtle text-danger';
                                    elseif (str_contains($prefix, 'BR')) $badgeClass = 'bg-info-subtle text-info';
                                    elseif (str_contains($prefix, 'BP')) $badgeClass = 'bg-warning-subtle text-warning';
                                    ?>
                                    <span class="badge rounded-pill <?= $badgeClass ?> fw-bold px-3 py-1">
                                        <?= htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-dark small"><?= htmlspecialchars($v['description'] ?: '—', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td class="text-end fw-bold text-dark">
                                    <?= $currency ?> <?= number_format((float)($v['total_amount'] ?? 0), 2) ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge rounded-pill bg-success-subtle text-success px-2 py-1 small">
                                        <i class="ti ti-check me-1"></i><?= ucfirst(htmlspecialchars($v['status'], ENT_QUOTES, 'UTF-8')) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 btn-view-voucher" 
                                            data-voucher-id="<?= (int)$v['id'] ?>">
                                        <i class="ti ti-eye me-1"></i>View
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
