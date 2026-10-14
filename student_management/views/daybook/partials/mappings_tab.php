<?php
/**
 * ScholarAIMS - Automated Account Mappings Tab Partial
 * View Partial for Module F
 */
defined('APP_SECURE') or define('APP_SECURE', true);

// Build map lookup for easy status checking: [mapping_key => account_id]
$mapLookup = [];
if (!empty($account_mappings)) {
    foreach ($account_mappings as $m) {
        $mapLookup[$m['mapping_key']] = (int)$m['account_id'];
    }
}

// Group accounts by type for optgroups
$groupedAccounts = [];
foreach ($accounts as $acc) {
    $t = ucfirst(strtolower($acc['account_type'] ?? 'other'));
    $groupedAccounts[$t][] = $acc;
}

$mappingDefinitions = [
    'fees' => [
        'title' => 'Fee Management Integration',
        'icon'  => 'ti-cash-banknote',
        'color' => 'text-success',
        'desc'  => 'Automated double-entry vouchers generated when student fees are collected.',
        'items' => [
            [
                'key'         => 'fee_cash',
                'label'       => 'Fee Cash in Hand Account',
                'badge'       => 'Asset — Cash',
                'voucher'     => 'CRV (Debit)',
                'description' => 'Debited when student pays via cash at counter.',
                'target_type' => 'asset'
            ],
            [
                'key'         => 'fee_bank',
                'label'       => 'Fee Bank Deposit Account',
                'badge'       => 'Asset — Bank',
                'voucher'     => 'BRV (Debit)',
                'description' => 'Debited when student pays via bank transfer, challan, or online gateway.',
                'target_type' => 'asset'
            ],
            [
                'key'         => 'fee_income',
                'label'       => 'Student Fee Revenue Account',
                'badge'       => 'Income / Revenue',
                'voucher'     => 'CRV / BRV (Credit)',
                'description' => 'Credited as institutional revenue across all student collections.',
                'target_type' => 'income'
            ]
        ]
    ],
    'payroll' => [
        'title' => 'Staff Payroll Integration',
        'icon'  => 'ti-users',
        'color' => 'text-primary',
        'desc'  => 'Automated disbursement vouchers generated when monthly payroll runs are finalized.',
        'items' => [
            [
                'key'         => 'payroll_expense',
                'label'       => 'Staff Salary Expense Account',
                'badge'       => 'Expense',
                'voucher'     => 'CPV / BPV (Debit)',
                'description' => 'Debited for operational gross salary and staff allowances.',
                'target_type' => 'expense'
            ],
            [
                'key'         => 'payroll_cash',
                'label'       => 'Payroll Cash Disbursement Account',
                'badge'       => 'Asset — Cash',
                'voucher'     => 'CPV (Credit)',
                'description' => 'Credited when staff salary is disbursed in cash.',
                'target_type' => 'asset'
            ],
            [
                'key'         => 'payroll_bank',
                'label'       => 'Payroll Bank Disbursement Account',
                'badge'       => 'Asset — Bank',
                'voucher'     => 'BPV (Credit)',
                'description' => 'Credited when staff salary is disbursed via bank transfer schedule.',
                'target_type' => 'asset'
            ]
        ]
    ]
];
?>

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="ti ti-link me-2 text-primary"></i>Automated Ledger Account Mappings
                </h5>
                <p class="text-muted small mb-0">
                    Configure institutional chart of accounts heads for automatic operational voucher posting.
                </p>
            </div>
            <div>
                <button type="submit" form="accountMappingsForm" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" id="btnSaveMappingsTop">
                    <i class="ti ti-device-floppy me-1"></i>Save All Mappings
                </button>
            </div>
        </div>

        <div class="alert alert-info border-0 rounded-3 shadow-none p-3 mb-4 d-flex align-items-start gap-3">
            <i class="ti ti-info-circle fs-4 text-info mt-1"></i>
            <div class="small">
                <strong>Zero Configuration Burden:</strong> If a mapping is left on <em>Auto-Discovery Fallback</em>, ScholarAIMS automatically matches the appropriate active account using standard naming conventions (e.g. cash accounts for receipts, bank accounts for transfers, tuition income, and salary expense). Explicit mapping allows you to route postings to specific accounts.
            </div>
        </div>

        <form id="accountMappingsForm" method="POST" data-ajax-self="true">
            <?php foreach ($mappingDefinitions as $sectionKey => $section): ?>
                <div class="card daybook-card p-3 p-md-4 mb-4">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="ti <?= htmlspecialchars($section['icon'], ENT_QUOTES, 'UTF-8') ?> fs-4 <?= htmlspecialchars($section['color'], ENT_QUOTES, 'UTF-8') ?>"></i>
                        <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($section['title'], ENT_QUOTES, 'UTF-8') ?></h6>
                    </div>
                    <p class="text-muted small mb-4"><?= htmlspecialchars($section['desc'], ENT_QUOTES, 'UTF-8') ?></p>

                    <div class="row g-3">
                        <?php foreach ($section['items'] as $item): 
                            $currAccId = $mapLookup[$item['key']] ?? 0;
                            $isConfigured = $currAccId > 0;
                        ?>
                            <div class="col-12 col-lg-4">
                                <div class="border rounded-3 p-3 h-100 bg-light-subtle d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle mapping-badge">
                                                <?= htmlspecialchars($item['voucher'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                            <?php if ($isConfigured): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle mapping-badge">
                                                    <i class="ti ti-check me-1"></i>Configured
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle mapping-badge">
                                                    <i class="ti ti-sparkles me-1"></i>Auto Fallback
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <label class="form-label fw-bold text-dark mb-1" for="select_map_<?= htmlspecialchars($item['key'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                                        </label>
                                        <div class="text-muted small mb-3 mapping-desc">
                                            <?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    </div>
                                    <div>
                                        <select class="form-select form-select-sm font-monospace mapping-account-select rounded-3 shadow-none" 
                                                id="select_map_<?= htmlspecialchars($item['key'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-mapping-key="<?= htmlspecialchars($item['key'], ENT_QUOTES, 'UTF-8') ?>">
                                            <option value="0">-- Auto-Discovery Fallback --</option>
                                            <?php foreach ($groupedAccounts as $groupLabel => $accGroup): ?>
                                                <optgroup label="<?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?>">
                                                    <?php foreach ($accGroup as $acc): ?>
                                                        <option value="<?= (int)$acc['id'] ?>" <?= ((int)$acc['id'] === $currAccId) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($acc['account_code'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($acc['account_name'], ENT_QUOTES, 'UTF-8') ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" id="btnSaveMappingsBottom">
                    <i class="ti ti-device-floppy me-1"></i>Save All Mappings
                </button>
            </div>
        </form>
    </div>
</div>
