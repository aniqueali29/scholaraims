<?php
/**
 * View Partial: Library Stock Audit Modals (Milestone 5)
 */
?>

<!-- 1. NEW AUDIT SESSION MODAL -->
<div class="modal fade" id="newAuditSessionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-clipboard-check text-primary"></i> Start Physical Stock-Take Session
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="newAuditSessionForm" method="POST" onsubmit="return false;">
                <input type="hidden" name="action" value="create_session">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Audit Session Name *</label>
                        <input type="text" name="session_name" class="form-control rounded-pill" value="Physical Stock Audit — <?= date('d M Y') ?>" required>
                        <div class="form-text small text-muted">A descriptive identifier for reporting and historical audits.</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Target Shelf Rack</label>
                            <select name="target_rack" class="form-select rounded-pill">
                                <option value="all">All Shelf Racks</option>
                                <?php foreach ($racks as $rk): ?>
                                    <option value="<?= htmlspecialchars((string)$rk) ?>"><?= htmlspecialchars((string)$rk) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Target Book Category</label>
                            <select name="target_category" class="form-select rounded-pill">
                                <option value="all">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars((string)$cat) ?>"><?= htmlspecialchars((string)$cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-bold text-dark">Session Notes</label>
                        <textarea name="notes" class="form-control rounded-3" rows="2" placeholder="Optional notes regarding staff assignments, shelf aisles, or objectives..."></textarea>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light">
                    <button type="button" class="btn btn-light fw-bold rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill px-4" id="btnCreateSessionSubmit">
                        <i class="ti ti-player-play me-1"></i> Initialize Stock-Take
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($active_session_id)): ?>
<div class="modal fade" id="cancelAuditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form id="cancelAuditForm" method="POST" onsubmit="return false;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="ti ti-alert-triangle text-danger me-2"></i>Cancel Stock Audit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">This closes the session without changing live catalog quantities. The scan history remains available for audit review.</p>
                    <label for="cancelAuditReason" class="form-label fw-semibold">Cancellation reason</label>
                    <textarea id="cancelAuditReason" class="form-control rounded-3" rows="3" required maxlength="500" placeholder="Explain why this stock audit is being cancelled..."></textarea>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Keep Audit</button>
                    <button type="submit" id="btnConfirmCancelAudit" class="btn btn-danger rounded-pill px-4 fw-bold">Cancel Audit</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 2. RECONCILE MODAL -->
<div class="modal fade" id="reconcileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <h5 class="modal-title fw-bold text-success d-flex align-items-center gap-2">
                    <i class="ti ti-checks text-success"></i> Confirm Inventory Reconciliation
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="reconcileAuditForm" method="POST" onsubmit="return false;">
                <input type="hidden" name="action" value="reconcile_session">
                <input type="hidden" name="session_id" value="<?= (int)($active_session_id ?? 0) ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body p-4">
                    <div class="alert alert-warning small mb-3 rounded-3">
                        <i class="ti ti-alert-triangle me-1"></i>
                        <strong>Notice:</strong> Finalizing this session will update live catalog quantities and record an immutable stock adjustment audit entry for each modified title.
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Audit Reconciliation Reason *</label>
                        <textarea name="reason" id="reconcileReasonInput" class="form-control rounded-3" rows="3" placeholder="Explain the reconciliation reason for institutional audit compliance..." required>Annual Physical Stock Audit Reconciliation</textarea>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light">
                    <button type="button" class="btn btn-light fw-bold rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success fw-bold rounded-pill px-4" id="btnConfirmReconcile">
                        <i class="ti ti-check me-1"></i> Finalize &amp; Apply Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
