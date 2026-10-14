<?php
/**
 * ScholarAIMS - Invoices Multi-Select Action Bar Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Floating Selection Toolbar -->
<div class="invoice-action-bar" id="invoiceToolbar">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary rounded-pill" id="selectedCount">0</span>
        <span class="small fw-bold text-secondary">Selected</span>
    </div>
    <div class="vr-divider"></div>
    <button class="action-btn print" data-fee-action="bulk-print">
        <i class="fas fa-print"></i> <span>Bulk Print</span>
    </button>
    <?php if (!empty($can_adjust_invoices)): ?>
    <button class="action-btn" data-fee-action="open-bulk-voucher-reissue">
        <i class="fas fa-calendar-plus"></i> <span>Extend Vouchers</span>
    </button>
    <?php endif; ?>
    <?php if (!empty($can_collect_payments)): ?>
    <select class="form-select form-select-sm rounded-pill w-auto" id="bulkPaymentMethod" aria-label="Bulk payment method">
        <?php foreach (($paymentMethods ?? []) as $methodKey => $methodMeta): ?>
            <option value="<?php echo htmlspecialchars($methodKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($methodMeta['label'], ENT_QUOTES, 'UTF-8'); ?></option>
        <?php endforeach; ?>
    </select>
    <button class="action-btn paid" data-fee-action="bulk-mark-paid">
        <i class="fas fa-check-double"></i> <span>Mark Paid</span>
    </button>
    <?php endif; ?>
    <?php if (!empty($can_delete_invoices)): ?>
    <button class="action-btn delete" data-fee-action="bulk-delete">
        <i class="fas fa-trash-alt"></i> <span>Delete</span>
    </button>
    <?php endif; ?>
</div>
