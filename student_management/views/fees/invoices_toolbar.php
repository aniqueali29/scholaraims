<?php
/**
 * ScholarAIMS - Invoices Filter Toolbar Partial (Single Unified Row)
 */
if (!defined('CSP_NONCE')) exit;
require_once __DIR__ . '/../layout/responsive_filter_drawer.php';

$invoiceActiveFilterCount = (int)(trim((string)$q_inv) !== '')
    + (int)(trim((string)($filter_dt ?? '')) !== '')
    + (int)(!in_array((string)$f_sess, ['', 'all', (string)$active_session_id], true))
    + (int)((string)$f_status !== 'all')
    + (int)((string)($f_type ?? 'all') !== 'all');
ob_start();
?>
<!-- Search & Filter Bar (Single Unified Row) -->
<div class="invoice-filter-toolbar w-100">
    <div class="position-relative flex-grow-1 d-flex align-items-center toolbar-search-container">
        <span class="position-absolute start-0 top-50 translate-middle-y ms-3 text-muted"><i class="fas fa-search"></i></span>
        <input type="text" id="invoiceSearch" class="form-control rounded-pill ps-5 py-2 border-0 shadow-sm search-input-clearable" placeholder="ID, Voucher #..." value="<?php echo htmlspecialchars($q_inv); ?>" data-tour="inv-search" data-invoice-filter-default="">
        <button type="button" class="btn-search-clear <?php echo empty($q_inv) ? '' : 'is-visible'; ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="d-block pe-none"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
    </div>
    <select id="filterSession" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-session-select" data-tour="inv-filter-session" data-invoice-filter-default="<?php echo (int)$active_session_id; ?>">
        <option value="all" <?php echo ($f_sess === 'all') ? 'selected' : ''; ?>>All Sessions</option>
        <?php foreach ($sessions as $sess): ?>
            <option value="<?php echo $sess['id']; ?>" <?php echo ($f_sess == $sess['id'] || (empty($f_sess) && $sess['id'] == $active_session_id)) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($sess['name']); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select id="filterDeptTech" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-dept-select" data-tour="inv-filter-dept" data-invoice-filter-default="">
        <option value="">All Departs/Progs</option>
        <?php foreach ($departments as $dept): ?>
            <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                <option value="<?php echo $dept['id']; ?>_" <?php echo (($filter_dt ?? '') == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                <?php foreach (($dept['programs'] ?? []) as $prog): ?>
                    <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo (($filter_dt ?? '') == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($prog['name']); ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>
    <select id="filterStatus" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-status-select" data-tour="inv-filter-status" data-invoice-filter-default="all">
        <option value="all">All Status</option>
        <option value="paid" <?php echo ($f_status === 'paid') ? 'selected' : ''; ?>>Paid</option>
        <option value="unpaid" <?php echo ($f_status === 'unpaid') ? 'selected' : ''; ?>>Unpaid</option>
        <option value="partial" <?php echo ($f_status === 'partial') ? 'selected' : ''; ?>>Partial</option>
        <option value="installments" <?php echo ($f_status === 'installments') ? 'selected' : ''; ?>>Installments</option>
        <option value="overdue" <?php echo ($f_status === 'overdue') ? 'selected' : ''; ?>>Overdue</option>
        <option value="cancelled" <?php echo ($f_status === 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
        <option value="exempted" <?php echo ($f_status === 'exempted') ? 'selected' : ''; ?>>Exempted</option>
    </select>
    <select id="filterRecordType" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-status-select" data-invoice-filter-default="all">
        <option value="all" <?php echo (($f_type ?? 'all') === 'all') ? 'selected' : ''; ?>>All Records</option>
        <option value="student_invoices" <?php echo (($f_type ?? 'all') === 'student_invoices') ? 'selected' : ''; ?>>Student Invoices</option>
        <option value="admission_forms" <?php echo (($f_type ?? 'all') === 'admission_forms') ? 'selected' : ''; ?>>Admission Forms</option>
        <?php foreach (($readmission_filters ?? []) as $readmissionFilter): ?>
            <option value="<?php echo htmlspecialchars((string)$readmissionFilter['value'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($f_type ?? 'all') === $readmissionFilter['value']) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$readmissionFilter['label'], ENT_QUOTES, 'UTF-8'); ?></option>
        <?php endforeach; ?>
        <option value="transfer" <?php echo (($f_type ?? 'all') === 'transfer') ? 'selected' : ''; ?>>All Transfers</option>
        <option value="shift_transfer" <?php echo (($f_type ?? 'all') === 'shift_transfer') ? 'selected' : ''; ?>>Shift Transfer</option>
        <option value="technology_transfer" <?php echo (($f_type ?? 'all') === 'technology_transfer') ? 'selected' : ''; ?>>Technology Transfer</option>
    </select>
    <div class="d-flex align-items-center gap-2 ms-auto invoice-filter-actions flex-shrink-0">
        <?php if (!empty($can_adjust_invoices)): ?>
        <button class="btn btn-dark rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" data-fee-action="open-scanner-modal" data-tour="inv-btn-late-fees">
            <i class="fas fa-clock me-1.5 text-warning"></i> Late Fees
        </button>
        <?php endif; ?>
        <?php if (!empty($can_export_invoices)): ?>
        <button class="btn btn-outline-primary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" type="button" data-fee-action="open-export-modal" data-tour="inv-btn-export">
            <i class="fas fa-file-export me-1.5"></i> Export
        </button>
        <?php endif; ?>
        <button class="btn btn-white rounded-circle shadow-sm flex-shrink-0 btn-refresh-module" title="Refresh" data-fee-action="refresh-module">
            <i class="fas fa-sync-alt text-primary"></i>
        </button>
        <button type="button" class="btn btn-outline-secondary d-lg-none sa-filter-drawer-reset" data-fee-action="reset-invoice-filters">
            <i class="fas fa-rotate-left me-2"></i>Reset filters
        </button>
    </div>
</div>
<?php
$invoiceFilterControls = ob_get_clean();
renderResponsiveFilterDrawer([
    'id' => 'invoiceFilterDrawer',
    'title' => 'Filter invoices',
    'content' => $invoiceFilterControls,
    'active_count' => $invoiceActiveFilterCount,
]);
