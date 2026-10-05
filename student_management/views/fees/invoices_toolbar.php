<?php
/**
 * ScholarAIMS - Invoices Filter Toolbar Partial (Single Unified Row)
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Search & Filter Bar (Single Unified Row) -->
<div class="invoice-filter-toolbar w-100">
    <div class="position-relative flex-grow-1 d-flex align-items-center toolbar-search-container">
        <span class="position-absolute start-0 top-50 translate-middle-y ms-3 text-muted"><i class="fas fa-search"></i></span>
        <input type="text" id="invoiceSearch" class="form-control rounded-pill ps-5 py-2 border-0 shadow-sm search-input-clearable" placeholder="ID, Voucher #..." value="<?php echo htmlspecialchars($q_inv); ?>" data-tour="inv-search">
        <button type="button" class="btn-search-clear <?php echo empty($q_inv) ? '' : 'is-visible'; ?>" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="d-block pe-none"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
    </div>
    <select id="filterSession" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-session-select" data-tour="inv-filter-session">
        <option value="all" <?php echo ($f_sess === 'all') ? 'selected' : ''; ?>>All Sessions</option>
        <?php foreach ($sessions as $sess): ?>
            <option value="<?php echo $sess['id']; ?>" <?php echo ($f_sess == $sess['id'] || (empty($f_sess) && $sess['id'] == $active_session_id)) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($sess['name']); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select id="filterDeptTech" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-dept-select" data-tour="inv-filter-dept">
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
    <select id="filterStatus" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-status-select" data-tour="inv-filter-status">
        <option value="all">All Status</option>
        <option value="paid" <?php echo ($f_status === 'paid') ? 'selected' : ''; ?>>Paid</option>
        <option value="unpaid" <?php echo ($f_status === 'unpaid') ? 'selected' : ''; ?>>Unpaid</option>
        <option value="partial" <?php echo ($f_status === 'partial') ? 'selected' : ''; ?>>Partial</option>
        <option value="installments" <?php echo ($f_status === 'installments') ? 'selected' : ''; ?>>Installments</option>
        <option value="overdue" <?php echo ($f_status === 'overdue') ? 'selected' : ''; ?>>Overdue</option>
    </select>
    <select id="filterRecordType" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-4 text-nowrap toolbar-status-select">
        <option value="all" <?php echo (($f_type ?? 'all') === 'all') ? 'selected' : ''; ?>>All Records</option>
        <option value="student_invoices" <?php echo (($f_type ?? 'all') === 'student_invoices') ? 'selected' : ''; ?>>Student Invoices</option>
        <option value="admission_forms" <?php echo (($f_type ?? 'all') === 'admission_forms') ? 'selected' : ''; ?>>Admission Forms</option>
        <option value="transfer" <?php echo (($f_type ?? 'all') === 'transfer') ? 'selected' : ''; ?>>All Transfers</option>
        <option value="shift_transfer" <?php echo (($f_type ?? 'all') === 'shift_transfer') ? 'selected' : ''; ?>>Shift Transfer</option>
        <option value="technology_transfer" <?php echo (($f_type ?? 'all') === 'technology_transfer') ? 'selected' : ''; ?>>Technology Transfer</option>
    </select>
    <div class="d-flex align-items-center gap-2 ms-auto invoice-filter-actions flex-shrink-0">
        <button class="btn btn-dark rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap" data-fee-action="open-scanner-modal" data-tour="inv-btn-late-fees">
            <i class="fas fa-clock me-1.5 text-warning"></i> Late Fees
        </button>
        <form id="exportCsvForm" method="POST" action="fees.php" class="d-none">
            <input type="hidden" name="action" value="export_invoices">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="q_inv" id="export_q_inv">
            <input type="hidden" name="f_sess" id="export_f_sess">
            <input type="hidden" name="filter_dt" id="export_filter_dt">
            <input type="hidden" name="f_status" id="export_f_status">
            <input type="hidden" name="f_type" id="export_f_type">
            <input type="hidden" name="page" id="export_page">
            <input type="hidden" name="limit" id="export_limit">
        </form>
        <div class="dropdown sa-export-dropdown">
            <button class="btn btn-outline-primary rounded-pill shadow-sm fw-bold px-3 py-2 text-nowrap dropdown-toggle sa-btn-export" type="button" data-fee-action="toggle-export-menu" aria-expanded="false" data-tour="inv-btn-export">
                <i class="fas fa-file-export me-1.5"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu">
                <li>
                    <button type="button" class="dropdown-item py-2" data-fee-action="export-pdf" data-format="pdf">
                        <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
                    </button>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button type="button" class="dropdown-item py-2" data-fee-action="export-csv" data-format="csv">
                        <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
                    </button>
                </li>
            </ul>
        </div>
        <button class="btn btn-white rounded-circle shadow-sm flex-shrink-0 btn-refresh-module" title="Refresh" data-fee-action="refresh-module">
            <i class="fas fa-sync-alt text-primary"></i>
        </button>
    </div>
</div>
