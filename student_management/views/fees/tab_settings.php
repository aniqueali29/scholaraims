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
            <div class="card border-0 shadow-sm rounded-4 p-4" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="card-body p-0" style="display: block !important;">
                    
                    <!-- Header -->
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background-color: #e0f2fe; color: #0284c7; border-radius: 12px !important;">
                            <i class="fas fa-university fs-5"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem; color: #0f172a !important;">Voucher & Bank Settings</h5>
                            <p class="text-muted small mb-0" style="font-size: 0.82rem; color: #64748b !important;">Configure your bank details for printed challans</p>
                        </div>
                    </div>

                    <form id="settingsForm" data-ajax-self data-fees-submit="save-settings" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="save_settings">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        
                        <!-- Voucher Brand Logo -->
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-uppercase mb-2" style="color: #0284c7 !important; font-size: 0.72rem; letter-spacing: 0.5px;">VOUCHER BRAND LOGO</label>
                            <div class="d-flex align-items-center gap-3 p-3" style="background-color: #f8fafc; border-radius: 14px;">
                                <div class="bg-white rounded-3 p-2 border d-flex align-items-center justify-content-center flex-shrink-0" style="width: 68px; height: 60px; border-color: #e2e8f0 !important; border-radius: 12px !important;">
                                    <?php if (!empty($institution['voucher_logo_url'])): ?>
                                        <img src="../<?php echo htmlspecialchars($institution['voucher_logo_url']); ?>" alt="Voucher Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                    <?php else: ?>
                                        <i class="fas fa-image text-muted fa-2x"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control" name="voucher_logo" accept="image/*">
                                    <div class="form-text mt-1.5 ms-2" style="font-size: 0.72rem; color: #94a3b8;">Recommended: 300x120px PNG with transparency. Max 2MB.</div>
                                </div>
                            </div>
                        </div>

                        <!-- Banking Institution -->
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-uppercase mb-2" style="color: #0284c7 !important; font-size: 0.72rem; letter-spacing: 0.5px;">BANKING INSTITUTION</label>
                            <div class="input-group">
                                <span class="input-group-text border-0" style="background-color: #f8fafc; color: #94a3b8; border-top-left-radius: 12px; border-bottom-left-radius: 12px; padding-left: 16px;"><i class="fas fa-landmark"></i></span>
                                <input type="text" class="form-control border-0 fw-semibold" name="bank_name" placeholder="e.g. Meezan Bank Limited" value="<?php echo htmlspecialchars($institution['bank_name'] ?? ''); ?>" style="background-color: #f8fafc !important; border-top-right-radius: 12px; border-bottom-right-radius: 12px; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                            </div>
                        </div>

                        <!-- Account Title & IBAN -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase mb-2" style="color: #0284c7 !important; font-size: 0.72rem; letter-spacing: 0.5px;">ACCOUNT TITLE</label>
                                <input type="text" class="form-control border-0 fw-semibold" name="account_title" placeholder="School Name" value="<?php echo htmlspecialchars($institution['account_title'] ?? ''); ?>" style="background-color: #f8fafc !important; border-radius: 12px !important; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase mb-2" style="color: #0284c7 !important; font-size: 0.72rem; letter-spacing: 0.5px;">IBAN / ACCOUNT NO</label>
                                <input type="text" class="form-control border-0 fw-semibold" name="account_number" placeholder="0101-0101-01" value="<?php echo htmlspecialchars($institution['account_number'] ?? ''); ?>" style="background-color: #f8fafc !important; border-radius: 12px !important; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                            </div>
                        </div>

                        <!-- Challan Instructions -->
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-uppercase mb-2" style="color: #0284c7 !important; font-size: 0.72rem; letter-spacing: 0.5px;">CHALLAN INSTRUCTIONS</label>
                            <textarea class="form-control border-0" name="challan_notes" rows="2" placeholder="Note: Please deposit fee by 10th of every month." style="background-color: #f8fafc !important; border-radius: 12px !important; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;"><?php echo htmlspecialchars($institution['challan_instructions'] ?? ''); ?></textarea>
                        </div>

                        <hr class="my-4" style="border-color: #f1f5f9;">

                        <!-- Late Fee Automation Section -->
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background-color: #fef3c7; color: #d97706; border-radius: 12px !important;">
                                <i class="fas fa-clock fs-5"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem; color: #0f172a !important;">Late Fee Automation</h5>
                                <p class="text-muted small mb-0" style="font-size: 0.82rem; color: #64748b !important;">Define how overdue penalties are computed</p>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2" style="font-size: 0.78rem; color: #64748b !important;">Policy Type</label>
                                <select id="lateFeeType" class="form-select border-0 fw-semibold" name="late_fee_type" style="background-color: #f8fafc !important; border-radius: 12px !important; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                                    <option value="fixed" <?php echo ($sms_settings['late_fee_type'] === 'fixed') ? 'selected' : ''; ?>>Fixed Fine</option>
                                    <option value="percentage" <?php echo ($sms_settings['late_fee_type'] === 'percentage') ? 'selected' : ''; ?>>% of Total</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2" style="font-size: 0.78rem; color: #64748b !important;">Fine Amount</label>
                                <div class="input-group">
                                    <span class="input-group-text border-0 text-muted fw-semibold" id="lateFeeUnit" style="background-color: #f8fafc !important; border-top-left-radius: 12px; border-bottom-left-radius: 12px; font-size: 0.85rem; padding-left: 14px; color: #64748b;"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? '%' : INST_CURRENCY_SYMBOL); ?></span>
                                    <input type="number" step="0.01" class="form-control border-0 fw-semibold" name="late_fee_value" value="<?php echo floatval($sms_settings['late_fee_value'] ?? 0); ?>" style="background-color: #f8fafc !important; border-top-right-radius: 12px; border-bottom-right-radius: 12px; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-2" style="font-size: 0.78rem; color: #64748b !important;">Grace Days</label>
                                <input type="number" class="form-control border-0 fw-semibold" name="late_fee_grace" value="<?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?>" style="background-color: #f8fafc !important; border-radius: 12px !important; font-size: 0.85rem; color: #1e293b; padding: 11px 14px;">
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-sm" style="background-color: #2563eb; border-color: #2563eb; font-size: 0.95rem;">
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
            <div class="card border-0 shadow-sm rounded-4 text-white mb-4 overflow-hidden position-relative" style="background-color: #0f172a; border-radius: 16px !important; min-height: 225px;">
                <div class="card-body p-4 position-relative" style="display: block !important; z-index: 2;">
                    <div class="mb-3">
                        <span style="color: #38bdf8; font-size: 0.85rem; font-weight: 600;">Professional Challans</span>
                        <h4 class="fw-bold text-white mb-2" style="font-size: 1.35rem;">Enterprise Billing</h4>
                    </div>
                    <p class="text-white text-opacity-75 small mb-4" style="font-size: 0.82rem; max-width: 78%; line-height: 1.5; color: #94a3b8 !important;">Your students see these details when they view their fee vouchers online or download the PDF of the bank challan.</p>
                    
                    <ul class="list-unstyled small mb-0 d-flex flex-column gap-2">
                        <li class="d-flex align-items-center gap-2 text-white" style="font-size: 0.82rem;"><i class="fas fa-check-circle text-success fs-6"></i> Centralized Ledger Integration</li>
                        <li class="d-flex align-items-center gap-2 text-white" style="font-size: 0.82rem;"><i class="fas fa-check-circle text-success fs-6"></i> Multi-Bank Support</li>
                        <li class="d-flex align-items-center gap-2 text-white" style="font-size: 0.82rem;"><i class="fas fa-check-circle text-success fs-6"></i> Automated Penalty Calculation</li>
                    </ul>
                </div>
                <div class="position-absolute" style="right: -10px; bottom: -10px; z-index: 1; opacity: 0.14; pointer-events: none;">
                    <i class="fas fa-file-invoice text-white" style="font-size: 130px;"></i>
                </div>
            </div>

            <!-- Historic CSV Importer -->
            <div class="card border-0 shadow-sm rounded-4 bg-white" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important;">
                <div class="card-body p-4" style="display: block !important;">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background-color: #dcfce7; color: #16a34a; border-radius: 12px !important;">
                            <i class="fas fa-file-csv fs-5"></i>
                        </div>
                        <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem; color: #0f172a !important;">Data Import</h5>
                    </div>
                    <p class="text-muted small mb-4" style="font-size: 0.82rem; color: #64748b !important; line-height: 1.4;">Migrating from another software? Use our CSV importer to bring in historical records safely.</p>
                    
                    <form id="importFinanceForm" data-ajax-self data-fees-submit="import-historical-data" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="import_historic_csv">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="mb-3">
                            <div class="p-4 rounded-4 text-center" style="background-color: #f8fafc; border-radius: 14px; border: 1px solid #e2e8f0;">
                                <div class="d-flex justify-content-center mb-3">
                                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background-color: #64748b; color: #ffffff;">
                                        <i class="fas fa-arrow-up"></i>
                                    </div>
                                </div>
                                <input type="file" class="form-control mx-auto" name="csv_file" accept=".csv" required style="max-width: 95%;">
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="fees.php?action=download_csv_template" target="_blank" class="btn border-0 rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="background-color: #f8fafc; color: #1e293b; width: 48px; height: 42px; border-radius: 10px !important;" title="Download CSV Template">
                                <i class="fas fa-download"></i>
                            </a>
                            <button type="submit" class="btn btn-success border-0 rounded-3 flex-grow-1 fw-bold py-2.5 shadow-sm" style="background-color: #22c55e; color: #ffffff; font-size: 0.9rem; border-radius: 10px !important;">
                                Start Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
