<?php
/**
 * ScholarAIMS - Invoices Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Page Header -->
<div class="d-md-flex align-items-center justify-content-between gap-3 mb-3 mb-md-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
            <i class="fas fa-file-invoice-dollar text-primary"></i>
            <span>Invoices</span>
        </h4>
        <div class="text-muted small">
            <i class="fas fa-globe text-primary me-1"></i>Session-aware &bull; Live financial records
        </div>
    </div>
    <div class="invoice-header-actions mt-3 mt-md-0">
        <button class="btn btn-success rounded-pill shadow-sm px-3 px-md-4 text-nowrap invoice-btn-collect" data-fee-action="open-voucher-ref" data-tour="inv-btn-collect">
            <i class="fas fa-money-check-alt me-1.5"></i><span>Collect Fee</span>
        </button>
        <button class="btn btn-primary rounded-pill shadow-sm px-3 px-md-4 text-nowrap invoice-btn-create" data-fee-action="show-create-invoice-modal" data-tour="inv-btn-create">
            <i class="fas fa-plus me-1.5"></i><span>Create Invoice</span>
        </button>
        <button class="btn btn-outline-primary rounded-pill shadow-sm px-3 px-md-4 text-nowrap invoice-btn-bulk" data-fee-action="show-bulk-modal" data-tour="inv-btn-bulk">
            <i class="fas fa-magic me-1.5"></i><span>Bulk Tool Kits</span>
        </button>
    </div>
</div>
