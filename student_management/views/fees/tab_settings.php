<?php
/**
 * Payment & Banking Settings Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'settings' ? 'show active' : ''; ?>" id="settings">
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white border-bottom-0 pt-4 px-4 pb-0">
                    <div class="d-flex align-items-center gap-3">
                        <div class="bg-primary bg-opacity-10 text-primary rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                            <i class="fas fa-university fs-5"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">Voucher & Bank Settings</h5>
                            <p class="text-muted small mb-0">Configure your bank details for printed challans</p>
                        </div>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form id="settingsForm" data-ajax-self data-fees-submit="save-settings" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_settings">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        
                        <div class="row g-4">
                            <div class="col-12">
                                <label class="form-label fw-bold text-secondary small text-uppercase">Voucher Brand Logo</label>
                                <div class="d-flex align-items-center gap-4 p-3 rounded-4 bg-light border border-dashed">
                                    <div class="bg-white rounded-3 p-2 shadow-sm border fees-voucher-logo-box">
                                        <?php if (!empty($institution['voucher_logo_url'])): ?>
                                            <img src="../<?php echo htmlspecialchars($institution['voucher_logo_url']); ?>" alt="Voucher Logo" class="fees-voucher-logo-img">
                                        <?php else: ?>
                                            <i class="fas fa-image text-muted fa-2x"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-grow-1">
                                        <input type="file" class="form-control form-control-sm border-0 bg-white" name="voucher_logo" accept="image/*">
                                        <div class="form-text x-small mt-2">Recommended: 300x120px PNG with transparency. Max 2MB.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-bold small text-secondary">BANKING INSTITUTION</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-0"><i class="fas fa-landmark text-muted"></i></span>
                                    <input type="text" class="form-control border-0 bg-light fw-bold" name="bank_name" placeholder="e.g. Meezan Bank Limited" value="<?php echo htmlspecialchars($institution['bank_name'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">ACCOUNT TITLE</label>
                                <input type="text" class="form-control border-0 bg-light fw-bold" name="account_title" placeholder="School Name" value="<?php echo htmlspecialchars($institution['account_title'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">IBAN / ACCOUNT NO</label>
                                <input type="text" class="form-control border-0 bg-light fw-bold" name="account_number" placeholder="0101-0101-01" value="<?php echo htmlspecialchars($institution['account_number'] ?? ''); ?>">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">CHALLAN INSTRUCTIONS</label>
                                <textarea class="form-control border-0 bg-light" name="challan_notes" rows="2" placeholder="Note: Please deposit fee by 10th of every month."><?php echo htmlspecialchars($institution['challan_instructions'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <hr class="my-5 opacity-10">

                        <div class="d-flex align-items-center gap-3 mb-4">
                            <div class="bg-warning bg-opacity-10 text-warning rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                                <i class="fas fa-clock fs-5"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0 text-dark">Late Fee Automation</h5>
                                <p class="text-muted small mb-0">Define how overdue penalties are computed</p>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-muted">Policy Type</label>
                                <select id="lateFeeType" class="form-select rounded-3 border-0 bg-light fw-bold" name="late_fee_type">
                                    <option value="fixed" <?php echo ($sms_settings['late_fee_type'] === 'fixed') ? 'selected' : ''; ?>>Fixed Fine</option>
                                    <option value="percentage" <?php echo ($sms_settings['late_fee_type'] === 'percentage') ? 'selected' : ''; ?>>% of Total</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-muted">Fine Amount</label>
                                <div class="input-group">
                                    <span class="input-group-text border-0 bg-light fw-bold text-muted" id="lateFeeUnit"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? '%' : INST_CURRENCY_SYMBOL); ?></span>
                                    <input type="number" step="0.01" class="form-control rounded-end-3 border-0 bg-light fw-bold" name="late_fee_value" value="<?php echo floatval($sms_settings['late_fee_value'] ?? 0); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-muted">Grace Days</label>
                                <input type="number" class="form-control rounded-3 border-0 bg-light fw-bold" name="late_fee_grace" value="<?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?>">
                            </div>
                        </div>

                        <div class="mt-5">
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg">
                                <i class="fas fa-save me-2"></i>Apply Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <!-- Enterprise Challan Info Card -->
            <div class="card border-0 shadow-sm rounded-4 bg-dark text-white mb-4 overflow-hidden position-relative">
                <div class="card-body p-4 position-relative fees-z2">
                    <h6 class="fw-bold text-primary mb-3">Professional Challans</h6>
                    <h4 class="fw-bold mb-3 fees-muted-title">Enterprise Billing</h4>
                    <p class="text-white text-opacity-75 small mb-4">Your students see these details when they view their fee vouchers online or download the PDF of the bank challan.</p>
                    
                    <ul class="list-unstyled small mb-0">
                        <li class="mb-2 d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Centralized Ledger Integration</li>
                        <li class="mb-2 d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Multi-Bank Support</li>
                        <li class="d-flex gap-2 align-items-center"><i class="fas fa-check-circle text-success"></i> Automated Penalty Calculation</li>
                    </ul>
                </div>
                <i class="fas fa-file-invoice position-absolute text-white opacity-10 fees-bg-invoice-icon"></i>
            </div>

            <!-- Historic CSV Importer -->
            <div class="card border-0 shadow-sm rounded-4 bg-white border border-dashed border-success">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <div class="bg-success bg-opacity-10 text-success rounded-4 d-flex align-items-center justify-content-center fees-icon-45">
                            <i class="fas fa-file-csv fs-5"></i>
                        </div>
                        <h5 class="fw-bold mb-0 text-dark">Data Import</h5>
                    </div>
                    <p class="text-muted small mb-4">Migrating from another software? Use our CSV importer to bring in historical records safely.</p>
                    
                    <form id="importFinanceForm" data-ajax-self data-fees-submit="import-historical-data" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="import_historic_csv">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="mb-3">
                            <div class="p-3 bg-light rounded-4 border border-1 text-center py-4">
                                <i class="fas fa-cloud-upload-alt text-muted fa-2x mb-2"></i>
                                <input type="file" class="form-control form-control-sm" name="csv_file" accept=".csv" required>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-3">
                                <a href="fees.php?action=download_csv_template" target="_blank" class="btn btn-light w-100 rounded-4" title="Download CSV Template">
                                    <i class="fas fa-download"></i>
                                </a>
                            </div>
                            <div class="col-9">
                                <button type="submit" class="btn btn-success w-100 rounded-4 fw-bold">
                                    Start Import
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
