<?php
$closedThroughDate = (string)($finance_period_control['closed_through_date'] ?? '');
$periodReason = (string)($finance_period_control['close_reason'] ?? '');
?>
<div class="tab-pane fade <?= $active_tab === 'accounting_period' ? 'show active' : '' ?>" id="tab-accounting-period" role="tabpanel">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4 p-lg-5">
            <div class="d-flex align-items-start gap-3 mb-4">
                <div class="finance-section-icon"><i class="fas fa-lock"></i></div>
                <div>
                    <h4 class="fw-bold mb-1">Accounting Period Lock</h4>
                    <p class="text-muted mb-0">Block payments, refunds, emergency collections, corrections, and daybook postings dated on or before the closing date.</p>
                </div>
            </div>
            <form id="accountingPeriodForm" method="post">
                <input type="hidden" name="action" value="save_accounting_period">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-bold" for="closedThroughDate">Closed through</label>
                        <input type="date" class="form-control" id="closedThroughDate" name="closed_through_date" max="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($closedThroughDate, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-text">Leave blank to reopen all dates.</div>
                    </div>
                    <div class="col-12 col-md-8">
                        <label class="form-label fw-bold" for="accountingCloseReason">Closing or reopening reason</label>
                        <input type="text" class="form-control" id="accountingCloseReason" name="close_reason" maxlength="500" minlength="5" required value="<?= htmlspecialchars($periodReason, ENT_QUOTES, 'UTF-8') ?>" placeholder="Example: September accounts finalized and approved">
                    </div>
                </div>
                <div class="alert alert-warning mt-4 mb-0">
                    Existing records remain unchanged. Changing this lock is audit logged; it does not delete or rewrite financial history.
                </div>
                <div class="d-flex justify-content-end mt-4">
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold"><i class="fas fa-save me-2"></i>Save Period Lock</button>
                </div>
            </form>
        </div>
    </div>
</div>
