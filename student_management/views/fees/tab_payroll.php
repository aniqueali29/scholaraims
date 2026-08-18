<?php
/**
 * Staff Payroll Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'salary' ? 'show active' : ''; ?>" id="salary">
    <!-- Salary Quick Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="stat-card border-0 shadow-sm">
                <div class="stat-label">Payroll (<?php echo date('F'); ?>)</div>
                <div class="stat-value text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['total'] ?? 0, 2); ?></div>
                <div class="small text-muted mt-1"><i class="fas fa-calendar-check me-1"></i> Current period</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card border-0 shadow-sm">
                <div class="stat-label">Staff Members Paid</div>
                <div class="stat-value text-success"><?php echo $sal_stats['staff_count'] ?? 0; ?> <small class="fw-normal text-muted fs-6">/ <?php echo count($staff_list); ?></small></div>
                <div class="small text-muted mt-1"><i class="fas fa-users me-1"></i> This month</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card border-0 shadow-sm">
                <div class="stat-label">Average Net Salary</div>
                <div class="stat-value fees-stat-warning"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['avg_sal'] ?? 0, 0); ?></div>
                <div class="small text-muted mt-1"><i class="fas fa-calculator me-1"></i> Month average</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3 d-flex align-items-center">
                        <i class="fas fa-hand-holding-usd text-primary me-2"></i>Pay Staff
                    </h5>
                    <form id="payrollForm" data-ajax-self data-fees-submit="record-salary">
                        <input type="hidden" name="action" value="record_salary">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Select Staff Member</label>
                            <select class="form-select rounded-3 border-0 bg-light fw-bold" name="user_id" id="salaryStaffSelect" required>
                                <option value="">Choose...</option>
                                <?php if(empty($staff_list)): ?>
                                    <option disabled>No staff members found.</option>
                                <?php else: ?>
                                    <?php foreach ($staff_list as $stf): ?>
                                        <option value="<?php echo $stf['id']; ?>"><?php echo htmlspecialchars($stf['name']); ?> (<?php echo ucfirst($stf['role']); ?>)</option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-secondary">Month</label>
                                <select class="form-select rounded-3 border-0 bg-light fw-bold" name="month" required>
                                    <?php for($m=1; $m<=12; $m++): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $m == date('n') ? 'selected' : ''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-secondary">Year</label>
                                <input type="number" class="form-control rounded-3 border-0 bg-light fw-bold" name="year" value="<?php echo date('Y'); ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Net Salary (<?php echo INST_CURRENCY_SYMBOL; ?>)</label>
                            <div class="input-group">
                                <span class="input-group-text border-0 bg-light text-muted fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                <input type="number" step="0.01" class="form-control rounded-end-3 border-0 bg-light fw-bold" name="net_salary" id="salaryAmountInput" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Remarks</label>
                            <textarea class="form-control rounded-3 border-0 bg-light" name="remarks" rows="2" placeholder="Bonus, deductions, or general notes..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 shadow-sm fw-bold">
                            <i class="fas fa-check-circle me-2"></i>Confirm Payment
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0">Payroll History</h5>
                        <div class="btn-group">
                            <button type="button" class="btn btn-sm btn-light border-0 rounded-start-pill px-3" data-fees-action="export-payroll" data-format="excel">
                                <i class="fas fa-file-excel me-1 text-success"></i>Excel
                            </button>
                            <button type="button" class="btn btn-sm btn-light border-0 rounded-end-pill px-3" data-fees-action="export-payroll" data-format="pdf">
                                <i class="fas fa-file-pdf me-1 text-danger"></i>PDF
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle table-compact">
                            <thead class="bg-light">
                                <tr class="text-uppercase small fw-bold text-secondary">
                                    <th>Staff Member</th>
                                    <th>Period</th>
                                    <th>Amount</th>
                                    <th>Paid On</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payroll_history)): ?>
                                    <tr><td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fas fa-receipt d-block mb-2 fs-2 opacity-25"></i>
                                        No payroll records found.
                                    </td></tr>
                                <?php else: ?>
                                    <?php foreach ($payroll_history as $pay): 
                                        $email_hash = md5($pay['staff_email'] ?? '');
                                        $fallback = "https://ui-avatars.com/api/?name=" . urlencode($pay['staff_name']) . "&background=4B49AC&color=fff&size=64";
                                        
                                        $avatarPath = '';
                                        $absAvatarDir = __DIR__ . '/../../uploads/avatars/';
                                        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $ext) {
                                            if (file_exists($absAvatarDir . $email_hash . '.' . $ext)) {
                                                $avatarPath = '../api/view_avatar.php?user_id=' . (int)$pay['staff_user_id'] . '&v=' . rawurlencode((string)filemtime($absAvatarDir . $email_hash . '.' . $ext));
                                                break;
                                            }
                                        }
                                        $displayPic = !empty($avatarPath) ? $avatarPath : $fallback;

                                        $status_cls = 'bg-success';
                                        $status_lbl = 'Paid';
                                        if($pay['status'] === 'voided') {
                                            $status_cls = 'bg-danger';
                                            $status_lbl = 'Void';
                                        }
                                    ?>
                                    <tr class="<?php echo $pay['status'] === 'voided' ? 'opacity-50 grayscale' : ''; ?>">
                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <img src="<?php echo $displayPic; ?>" 
                                                     class="rounded-circle border fees-cover-img" width="36" height="36">
                                                <div>
                                                    <div class="fw-bold mb-0 text-dark"><?php echo htmlspecialchars($pay['staff_name']); ?></div>
                                                    <div class="small text-muted text-capitalize"><?php echo str_replace('_', ' ', $pay['staff_role']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="fw-bold text-secondary"><?php echo date('F Y', mktime(0,0,0,$pay['month'],1, $pay['year'])); ?></td>
                                        <td class="fw-bold text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($pay['net_salary'], 2); ?></td>
                                        <td class="small text-secondary"><?php echo date('M d, Y', strtotime($pay['payment_date'])); ?></td>
                                        <td><span class="badge <?php echo $status_cls; ?> text-white rounded-pill px-3"><?php echo $status_lbl; ?></span></td>
                                        <td class="text-end">
                                            <div class="d-flex justify-content-end gap-1">
                                                <button type="button" class="btn btn-action-sm btn-white border rounded-circle text-primary" title="Print Receipt" data-fees-action="print-salary-receipt" data-id="<?php echo (int)$pay['id']; ?>">
                                                    <i class="fas fa-print"></i>
                                                </button>
                                                <?php if ($pay['status'] !== 'voided'): ?>
                                                <button type="button" class="btn btn-action-sm btn-white border rounded-circle text-danger" title="Void Payment" data-fees-action="void-salary" data-id="<?php echo (int)$pay['id']; ?>">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
