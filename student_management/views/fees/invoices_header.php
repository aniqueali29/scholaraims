<?php
/**
 * ScholarAIMS - Invoices Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Page Header -->
<div class="sa-page-header">
    <div class="sa-page-header-main">
        <h2 class="head-header sa-page-title">Fee invoices</h2>
        <p class="page-subtitle sa-page-subtitle">Review charges, payments and balances by session.</p>
    </div>
    <div class="invoice-header-actions mt-3 mt-md-0 d-flex flex-wrap align-items-center gap-2">
        <?php if (!empty($can_collect_payments)): ?>
        <button class="btn btn-success rounded-pill shadow-sm px-3 px-md-4 text-nowrap d-inline-flex align-items-center gap-2 invoice-btn-collect" data-fee-action="open-voucher-ref" data-tour="inv-btn-collect" data-invoice-deferred-action <?php echo !empty($invoiceDeferred) ? 'disabled' : ''; ?>>
            <i class="fas fa-money-check-alt"></i><span>Collect Fee</span>
        </button>
        <?php endif; ?>
        <?php if (!empty($can_issue_invoices)): ?>
        <div class="dropdown">
            <button class="btn btn-primary rounded-pill shadow-sm px-3 px-md-4 text-nowrap d-inline-flex align-items-center gap-2 invoice-btn-create dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" data-tour="inv-btn-create" data-invoice-deferred-action <?php echo !empty($invoiceDeferred) ? 'disabled' : ''; ?>>
                <i class="fas fa-plus"></i><span>Create</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 py-2">
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" data-fee-action="show-create-invoice-modal">
                        <i class="fas fa-file-invoice-dollar text-primary"></i><span>Create Invoice</span>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" data-fee-action="show-scheduled-billing-modal">
                        <i class="fas fa-calendar-check text-info"></i><span>Bulk Scheduled Challans</span>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" data-fee-action="show-bulk-modal">
                        <i class="fas fa-layer-group text-warning"></i><span>Bulk One-off Fees</span>
                    </button>
                </li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>
