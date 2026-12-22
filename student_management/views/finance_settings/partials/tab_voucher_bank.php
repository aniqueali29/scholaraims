<?php
/**
 * Finance Settings - Voucher & Bank Settings Tab Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="tab-pane fade <?= $active_tab === 'voucher_bank' ? 'show active' : '' ?>" id="tab-voucher-bank" role="tabpanel">
    <div class="card finance-settings-card border-0 shadow-sm rounded-4 p-4">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 fs-card-icon-blue">
                <i class="fas fa-university fs-5"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark">Voucher &amp; Bank Settings</h5>
                <p class="text-muted small mb-0">Configure your banking institution details and brand logo for printed challans</p>
            </div>
        </div>

        <form id="voucherBankForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_voucher_bank">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <!-- Voucher Brand Logo -->
            <div class="mb-4">
                <label class="form-label fw-bold small text-uppercase mb-2 text-muted">Voucher logo</label>
                <div class="d-flex flex-column flex-md-row align-items-md-center gap-3 p-3 bg-light rounded-3 border">
                    <div class="bg-white rounded-3 p-2 border d-flex align-items-center justify-content-center flex-shrink-0 fs-logo-preview">
                        <?php if (!empty($institution['voucher_logo_url'])): ?>
                            <img src="../<?= htmlspecialchars($institution['voucher_logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="Voucher Logo" class="fs-logo-img">
                        <?php else: ?>
                            <i class="fas fa-image text-muted fa-2x"></i>
                        <?php endif; ?>
                    </div>
                    <div class="flex-grow-1">
                        <input type="file" class="form-control bg-white" name="voucher_logo" accept="image/*">
                        <div class="form-text mt-1 text-muted small">Recommended: 300x120px PNG with transparency. Max 2MB.</div>
                    </div>
                </div>
            </div>

            <!-- Banking Institution -->
            <div class="mb-3">
                <label class="form-label fw-bold small text-uppercase mb-2 text-muted">BANKING INSTITUTION</label>
                <div class="input-group">
                    <span class="input-group-text border-0 bg-light"><i class="fas fa-landmark text-primary"></i></span>
                    <input type="text" class="form-control border-0 bg-light fw-semibold" name="bank_name" placeholder="e.g. Meezan Bank Limited" value="<?= htmlspecialchars($institution['bank_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <!-- Account Title & IBAN -->
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">ACCOUNT TITLE</label>
                    <input type="text" class="form-control border-0 bg-light fw-semibold" name="account_title" placeholder="e.g. Institution Fee Collection Account" value="<?= htmlspecialchars($institution['account_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted">IBAN / ACCOUNT NO</label>
                    <input type="text" class="form-control border-0 bg-light fw-semibold font-monospace" name="account_number" placeholder="PK00MEZN0000000000000000" value="<?= htmlspecialchars($institution['account_number'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary rounded-pill px-4 py-2.5 fw-bold shadow-sm">
                    <i class="fas fa-save me-2"></i>Save Banking Details
                </button>
            </div>
        </form>

        <hr class="my-4">
        <?php $manualBankMode = (string)($payment_channel_policy['manual_bank_verification_mode'] ?? 'direct'); ?>
        <form id="manualBankVerificationForm" method="POST">
            <input type="hidden" name="action" value="save_manual_bank_verification_mode">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <div class="row g-3 align-items-end">
                <div class="col-lg-8">
                    <label class="form-label fw-bold small text-uppercase mb-2 text-muted" for="manualBankVerificationMode">MANUAL BANK PAYMENT VERIFICATION</label>
                    <select class="form-select" id="manualBankVerificationMode" name="manual_bank_verification_mode">
                        <option value="direct" <?= $manualBankMode === 'direct' ? 'selected' : '' ?>>Direct Staff Confirmation — mark paid immediately</option>
                        <option value="reconciliation" <?= $manualBankMode === 'reconciliation' ? 'selected' : '' ?>>Reconciliation Required — keep verification pending</option>
                    </select>
                    <div class="form-text">Direct confirmation restores the original workflow: authorized staff records the bank reference and the voucher is paid immediately.</div>
                </div>
                <div class="col-lg-4 d-grid">
                    <button type="submit" class="btn btn-outline-primary rounded-pill px-4 fw-bold"><i class="fas fa-shield-alt me-2"></i>Save Verification Mode</button>
                </div>
            </div>
            <?php if ($manualBankMode === 'direct'): ?>
                <div class="alert alert-info border-0 mt-3 mb-0"><i class="fas fa-user-check me-2"></i><strong>Direct mode is active.</strong> New voucher/deposit-slip payments bypass reconciliation but remain protected by permissions, reference uniqueness, accounting, and audit logs.</div>
            <?php else: ?>
                <div class="alert alert-warning border-0 mt-3 mb-0"><i class="fas fa-clock me-2"></i><strong>Reconciliation is required.</strong> New voucher/deposit-slip payments remain unpaid until bank evidence is matched.</div>
            <?php endif; ?>
        </form>
    </div>
</div>
