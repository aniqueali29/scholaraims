<?php
/**
<?php
/**
 * Payment & Banking Settings Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'settings' ? 'show active' : ''; ?>" id="settings">
    <div class="row g-4">
        <!-- Left Column: Voucher & Bank Settings + Late Fee Automation -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-4 settings-card">
                <div class="card-body p-0">
                    
                    <!-- Header -->
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 settings-icon-blue">
                            <i class="fas fa-university fs-5"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0 text-dark settings-title">Voucher & Bank Settings</h5>
                            <p class="text-muted small mb-0 settings-subtitle">Configure your bank details for printed challans</p>
                        </div>
                    </div>

                    <form id="settingsForm" method="POST" data-ajax-self="true" data-fees-submit="save-settings" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_settings">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        
                        <!-- Voucher Brand Logo -->
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">VOUCHER BRAND LOGO</label>
                            <div class="d-flex align-items-center gap-3 p-3 settings-logo-container">
                                <div class="bg-white rounded-3 p-2 border d-flex align-items-center justify-content-center flex-shrink-0 settings-logo-preview">
                                    <?php if (!empty($institution['voucher_logo_url'])): ?>
                                        <img src="../<?php echo htmlspecialchars($institution['voucher_logo_url']); ?>" alt="Voucher Logo" class="settings-logo-img">
                                    <?php else: ?>
                                        <i class="fas fa-image text-muted fa-2x"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control" name="voucher_logo" accept="image/*">
                                    <div class="form-text mt-1.5 ms-2 settings-hint-text">Recommended: 300x120px PNG with transparency. Max 2MB.</div>
                                </div>
                            </div>
                        </div>

                        <!-- Banking Institution -->
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">BANKING INSTITUTION</label>
                            <div class="input-group">
                                <span class="input-group-text border-0 settings-input-icon"><i class="fas fa-landmark"></i></span>
                                <input type="text" class="form-control border-0 fw-semibold settings-input-control has-addon-left" name="bank_name" placeholder="e.g. Meezan Bank Limited" value="<?php echo htmlspecialchars($institution['bank_name'] ?? ''); ?>">
                            </div>
                        </div>

                        <!-- Account Title & IBAN -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">ACCOUNT TITLE</label>
                                <input type="text" class="form-control border-0 fw-semibold settings-input-control" name="account_title" placeholder="School Name" value="<?php echo htmlspecialchars($institution['account_title'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">IBAN / ACCOUNT NO</label>
                                <input type="text" class="form-control border-0 fw-semibold settings-input-control" name="account_number" placeholder="0101-0101-01" value="<?php echo htmlspecialchars($institution['account_number'] ?? ''); ?>">
                            </div>
                        </div>

                        <!-- Challan Instructions -->
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">CHALLAN INSTRUCTIONS</label>
                            <textarea class="form-control border-0 settings-input-control" name="challan_notes" rows="2" placeholder="Note: Please deposit fee by 10th of every month."><?php echo htmlspecialchars($institution['challan_instructions'] ?? ''); ?></textarea>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-8">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">CHALLAN COPY LABELS</label>
                                <textarea class="form-control border-0 settings-input-control" name="challan_copy_labels" rows="4" placeholder="Bank Copy&#10;Office Copy&#10;Student Copy"><?php echo htmlspecialchars($institution['challan_copy_labels'] ?? "Bank Copy\nOffice Copy\nStudent/Cust File Copy\nStudent/Customer Copy"); ?></textarea>
                                <div class="form-text ms-2 settings-hint-text">One label per printed copy.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">MIN FEE LINES</label>
                                <input type="number" min="0" max="20" class="form-control border-0 fw-semibold settings-input-control" name="challan_line_padding" value="<?php echo (int)($institution['challan_line_padding'] ?? 1); ?>">
                                <div class="form-text ms-2 settings-hint-text">Use 9 for legacy physical slips.</div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-7">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">CHALLAN SERIAL PATTERN</label>
                                <input type="text" class="form-control border-0 fw-semibold settings-input-control" name="challan_serial_pattern" placeholder="{YEAR_4} - {SEQ_PAD6}" value="<?php echo htmlspecialchars($institution['challan_serial_pattern'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-text ms-2 settings-hint-text">Tokens: {YEAR_4}, {YEAR_2}, {MONTH}, {INVOICE_ID}, {STUDENT_ID}, {SEQ}, {SEQ_PAD4}, {SEQ_PAD6}, {CONSUMER_NUMBER}.</div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-bold small text-uppercase mb-2 settings-section-label">SEQUENCE SCOPE</label>
                                <?php $challanScope = $institution['challan_sequence_scope'] ?? 'invoice'; ?>
                                <select class="form-select border-0 fw-semibold settings-input-control" name="challan_sequence_scope">
                                    <option value="invoice" <?php echo $challanScope === 'invoice' ? 'selected' : ''; ?>>Use Invoice ID</option>
                                    <option value="institution" <?php echo $challanScope === 'institution' ? 'selected' : ''; ?>>Institution-wide</option>
                                    <option value="year" <?php echo $challanScope === 'year' ? 'selected' : ''; ?>>Reset Every Year</option>
                                    <option value="session" <?php echo $challanScope === 'session' ? 'selected' : ''; ?>>Reset Every Session</option>
                                </select>
                            </div>
                        </div>

                        <hr class="my-4 settings-divider">

                        <!-- Late Fee Automation Section -->
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 settings-icon-amber">
                                <i class="fas fa-clock fs-5"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0 text-dark settings-title">Late Fee Automation</h5>
                                <p class="text-muted small mb-0 settings-subtitle">Define how overdue penalties are computed</p>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2 settings-sublabel">Policy Type</label>
                                <select id="lateFeeType" class="form-select border-0 fw-semibold settings-input-control" name="late_fee_type">
                                    <option value="fixed" <?php echo ($sms_settings['late_fee_type'] === 'fixed') ? 'selected' : ''; ?>>Fixed Fine</option>
                                    <option value="percentage" <?php echo ($sms_settings['late_fee_type'] === 'percentage') ? 'selected' : ''; ?>>% of Total</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2 settings-sublabel">Fine Amount</label>
                                <div class="input-group">
                                    <span class="input-group-text border-0 text-muted fw-semibold settings-unit-span" id="lateFeeUnit"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? '%' : INST_CURRENCY_SYMBOL); ?></span>
                                    <input type="number" step="0.01" class="form-control border-0 fw-semibold settings-input-control has-addon-left" name="late_fee_value" value="<?php echo floatval($sms_settings['late_fee_value'] ?? 0); ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2 settings-sublabel">Grace Days</label>
                                <input type="number" class="form-control border-0 fw-semibold settings-input-control" name="late_fee_grace" value="<?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?>">
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-sm settings-submit-btn">
                                <i class="fas fa-lock me-2"></i>Apply Changes
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>

        <!-- Right Column: Enterprise Billing + Data Import -->
        <div class="col-lg-5">
            <!-- Enterprise Challan Info Card -->
            <div class="card border-0 shadow-sm rounded-4 text-white mb-4 overflow-hidden position-relative settings-enterprise-card">
                <div class="card-body p-4 position-relative z-2">
                    <div class="mb-3">
                        <span class="enterprise-card-pill">Professional Challans</span>
                        <h4 class="fw-bold text-white mb-2 enterprise-card-title">Enterprise Billing</h4>
                    </div>
                    <p class="text-white text-opacity-75 small mb-4 enterprise-card-desc">Your students see these details when they view their fee vouchers online or download the PDF of the bank challan.</p>
                    
                    <ul class="list-unstyled small mb-0 d-flex flex-column gap-2">
                        <li class="d-flex align-items-center gap-2 text-white enterprise-feature-item"><i class="fas fa-check-circle text-success fs-6"></i> Centralized Ledger Integration</li>
                        <li class="d-flex align-items-center gap-2 text-white enterprise-feature-item"><i class="fas fa-check-circle text-success fs-6"></i> Multi-Bank Support</li>
                        <li class="d-flex align-items-center gap-2 text-white enterprise-feature-item"><i class="fas fa-check-circle text-success fs-6"></i> Automated Penalty Calculation</li>
                    </ul>
                </div>
                <div class="position-absolute enterprise-bg-icon-wrap">
                    <i class="fas fa-file-invoice text-white enterprise-bg-icon"></i>
                </div>
            </div>

            <!-- Historic CSV Importer -->
            <div class="card border-0 shadow-sm rounded-4 bg-white settings-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 settings-icon-green">
                            <i class="fas fa-file-csv fs-5"></i>
                        </div>
                        <h5 class="fw-bold mb-0 text-dark settings-title">Data Import</h5>
                    </div>
                    <p class="text-muted small mb-4 settings-subtitle">Migrating from another software? Use our CSV importer to bring in historical records safely.</p>
                    
                    <form id="importFinanceForm" method="POST" data-ajax-self="true" data-fees-submit="import-historical-data" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="import_historic_csv">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="mb-3">
                            <div class="p-4 rounded-4 text-center import-dropzone">
                                <div class="d-flex justify-content-center mb-3">
                                    <div class="rounded-circle d-flex align-items-center justify-content-center import-upload-icon">
                                        <i class="fas fa-arrow-up"></i>
                                    </div>
                                </div>
                                <input type="file" class="form-control mx-auto import-file-input" name="csv_file" accept=".csv" required>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="fees.php?action=download_csv_template" target="_blank" class="btn border-0 rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 btn-import-template" title="Download CSV Template">
                                <i class="fas fa-download"></i>
                            </a>
                            <button type="submit" class="btn btn-success border-0 rounded-3 flex-grow-1 fw-bold py-2.5 shadow-sm btn-import-submit">
                                Start Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
