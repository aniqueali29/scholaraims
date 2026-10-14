<?php
/**
 * ScholarAIMS - Chart of Accounts Tab Partial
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
                    <i class="ti ti-chart-dots me-2 text-primary"></i>Chart of Accounts
                </h5>
                <p class="text-muted small mb-0">Multi-tenant account heads, cash/bank flags, and initial opening balance reserves</p>
            </div>
            <div>
                <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#accountModal" id="btnOpenAddAccount">
                    <i class="ti ti-plus me-1"></i>Add Account
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="accountsTable">
                <thead class="table-light">
                    <tr>
                        <th class="border-0 rounded-start">Account Code</th>
                        <th class="border-0">Account Name</th>
                        <th class="border-0">Type</th>
                        <th class="border-0">Classification</th>
                        <th class="border-0">Normal Balance</th>
                        <th class="border-0 text-end">Opening Balance</th>
                        <th class="border-0 rounded-end text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($accounts)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <div class="mb-2"><i class="ti ti-receipt-tax fs-1 text-muted opacity-50"></i></div>
                                <h6 class="fw-semibold text-dark">No Accounts Configured</h6>
                                <p class="small text-muted mb-3">Set up standard cash, bank, fee income, and expense accounts to begin posting.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#accountModal">
                                    <i class="ti ti-plus me-1"></i>Create First Account
                                </button>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $acc): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-primary font-monospace"><?= htmlspecialchars($acc['account_code'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($acc['account_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <?php
                                    $type = strtolower($acc['account_type']);
                                    $typeBadge = 'bg-secondary-subtle text-secondary';
                                    if ($type === 'asset') $typeBadge = 'bg-primary-subtle text-primary';
                                    elseif ($type === 'liability') $typeBadge = 'bg-warning-subtle text-warning';
                                    elseif ($type === 'equity') $typeBadge = 'bg-dark-subtle text-dark';
                                    elseif ($type === 'income') $typeBadge = 'bg-success-subtle text-success';
                                    elseif ($type === 'expense') $typeBadge = 'bg-danger-subtle text-danger';
                                    ?>
                                    <span class="badge rounded-pill <?= $typeBadge ?> px-3 py-1 text-capitalize fw-bold">
                                        <?= htmlspecialchars($acc['account_type'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($acc['is_cash_account'])): ?>
                                        <span class="badge rounded-pill bg-success-subtle text-success px-2 py-1 small">
                                            <i class="ti ti-cash me-1"></i>Cash Counter
                                        </span>
                                    <?php elseif (!empty($acc['is_bank_account'])): ?>
                                        <span class="badge rounded-pill bg-info-subtle text-info px-2 py-1 small">
                                            <i class="ti ti-building-bank me-1"></i>Bank Account
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Standard Ledger</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="small font-monospace text-uppercase fw-semibold <?= $acc['normal_balance'] === 'debit' ? 'text-primary' : 'text-success' ?>">
                                        <?= htmlspecialchars($acc['normal_balance'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-dark font-monospace">
                                    <?= $currency ?> <?= number_format((float)($acc['opening_balance'] ?? 0), 2) ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-account"
                                            data-account='<?= json_encode($acc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>'>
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
