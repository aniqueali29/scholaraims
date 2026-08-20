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
            <div class="card border-0 shadow-sm rounded-4 p-4" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Payroll (<?php echo date('F'); ?>)</div>
                <div class="fw-bold text-primary mb-1" style="font-size: 1.35rem; color: #2563eb !important; font-weight: 700;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['total'] ?? 0, 2); ?></div>
                <div class="small text-muted" style="font-size: 0.75rem; color: #94a3b8 !important;"><i class="fas fa-calendar-check me-1"></i> Current period</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 p-4" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Staff Members Paid</div>
                <div class="fw-bold text-success mb-1" style="font-size: 1.35rem; color: #16a34a !important; font-weight: 700;"><?php echo $sal_stats['staff_count'] ?? 0; ?> <small class="fw-normal text-muted" style="font-size: 0.85rem; color: #94a3b8 !important;">/ <?php echo count($staff_list); ?></small></div>
                <div class="small text-muted" style="font-size: 0.75rem; color: #94a3b8 !important;"><i class="fas fa-users me-1"></i> This month</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 p-4" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="text-uppercase fw-bold mb-1" style="color: #0284c7; font-size: 0.72rem; letter-spacing: 0.5px;">Average Net Salary</div>
                <div class="fw-bold mb-1" style="font-size: 1.35rem; color: #d97706 !important; font-weight: 700;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($sal_stats['avg_sal'] ?? 0, 0); ?></div>
                <div class="small text-muted" style="font-size: 0.75rem; color: #94a3b8 !important;"><i class="fas fa-calculator me-1"></i> Month average</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Pay Staff Form Card -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="card-body p-4" style="display: block !important;">
                    <h5 class="fw-bold mb-4 d-flex align-items-center text-dark" style="font-size: 1rem; color: #0f172a !important;">
                        <i class="fas fa-hand-holding-usd me-2" style="color: #2563eb;"></i>Pay Staff
                    </h5>
                    <form id="payrollForm" data-ajax-self data-fees-submit="record-salary">
                        <input type="hidden" name="action" value="record_salary">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <div class="mb-3">
                            <label class="form-label small fw-bold" style="color: #0284c7 !important; font-size: 0.78rem;">Select Staff Member</label>
                            <select class="form-select rounded-3 border-0 bg-light" name="user_id" id="salaryStaffSelect" required style="background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; border-radius: 10px !important; font-size: 0.85rem;">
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
                                <label class="form-label small fw-bold" style="color: #0284c7 !important; font-size: 0.78rem;">Month</label>
                                <select class="form-select rounded-3 border-0 bg-light" name="month" required style="background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; border-radius: 10px !important; font-size: 0.85rem;">
                                    <?php for($m=1; $m<=12; $m++): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $m == date('n') ? 'selected' : ''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold" style="color: #0284c7 !important; font-size: 0.78rem;">Year</label>
                                <input type="number" class="form-control rounded-3 border-0 bg-light" name="year" value="<?php echo date('Y'); ?>" required style="background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; border-radius: 10px !important; font-size: 0.85rem;">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold" style="color: #0284c7 !important; font-size: 0.78rem;">Net Salary (<?php echo INST_CURRENCY_SYMBOL; ?>)</label>
                            <input type="number" step="0.01" class="form-control rounded-3 border-0 bg-light" name="net_salary" id="salaryAmountInput" placeholder="Rs." required style="background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; border-radius: 10px !important; font-size: 0.85rem;">
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-bold" style="color: #0284c7 !important; font-size: 0.78rem;">Remarks</label>
                            <textarea class="form-control rounded-3 border-0 bg-light" name="remarks" rows="2" placeholder="Bonus, deductions, or general notes..." style="background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; border-radius: 10px !important; font-size: 0.85rem;"></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-2.5 shadow-sm fw-bold" style="background-color: #2563eb; border-color: #2563eb; font-size: 0.9rem;">
                            <i class="fas fa-check-circle me-2"></i>Confirm Payment
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Payroll History Card -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 h-100" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff;">
                <div class="card-body p-4" style="display: block !important;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0 text-dark" style="font-size: 1rem; color: #0f172a !important;">Payroll History</h5>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm px-3 py-1 rounded-pill" data-fees-action="export-payroll" data-format="excel" style="background-color: #f1f5f9; color: #1e293b; font-size: 0.75rem; border: 1px solid #e2e8f0;">
                                <i class="fas fa-file-excel me-1 text-success"></i>Excel
                            </button>
                            <button type="button" class="btn btn-sm px-3 py-1 rounded-pill" data-fees-action="export-payroll" data-format="pdf" style="background-color: #f1f5f9; color: #1e293b; font-size: 0.75rem; border: 1px solid #e2e8f0;">
                                <i class="fas fa-file-pdf me-1 text-danger"></i>PDF
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="border-color: #f1f5f9 !important;">
                            <thead style="background-color: transparent !important;">
                                <tr style="border-bottom: 1px solid #e2e8f0 !important;">
                                    <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">STAFF MEMBER</th>
                                    <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">PERIOD</th>
                                    <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">AMOUNT</th>
                                    <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">PAID ON</th>
                                    <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">STATUS</th>
                                    <th class="text-end" style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important;">ACTIONS</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payroll_history)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted" style="color: #94a3b8 !important;">
                                            <i class="fas fa-receipt d-block mb-2 fs-2 opacity-25"></i>
                                            No payroll records found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($payroll_history as $pay): 
                                        $email_hash = md5($pay['staff_email'] ?? '');
                                        $initial = strtoupper(substr($pay['staff_name'] ?? 'S', 0, 1));
                                        $fallback = 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="#2563eb"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="sans-serif" font-weight="bold" font-size="28">' . htmlspecialchars($initial) . '</text></svg>');
                                        
                                        $avatarPath = '';
                                        $absAvatarDir = __DIR__ . '/../../uploads/avatars/';
                                        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $ext) {
                                            if (file_exists($absAvatarDir . $email_hash . '.' . $ext)) {
                                                $avatarPath = '../api/view_avatar.php?user_id=' . (int)$pay['staff_user_id'] . '&v=' . rawurlencode((string)filemtime($absAvatarDir . $email_hash . '.' . $ext));
                                                break;
                                            }
                                        }
                                        $displayPic = !empty($avatarPath) ? $avatarPath : $fallback;

                                        $status_cls = 'background-color: #dcfce7; color: #16a34a;';
                                        $status_lbl = 'Paid';
                                        if($pay['status'] === 'voided') {
                                            $status_cls = 'background-color: #fee2e2; color: #ef4444;';
                                            $status_lbl = 'Void';
                                        }
                                    ?>
                                    <tr class="<?php echo $pay['status'] === 'voided' ? 'opacity-50' : ''; ?>" style="border-bottom: 1px solid #f8fafc;">
                                        <td style="padding: 14px 16px;">
                                            <div class="d-flex align-items-center gap-3">
                                                <img src="<?php echo $displayPic; ?>" 
                                                     class="rounded-circle border" width="36" height="36" style="object-fit: cover;">
                                                <div>
                                                    <div class="fw-bold mb-0 text-dark" style="font-size: 0.85rem; color: #0f172a !important;"><?php echo htmlspecialchars($pay['staff_name']); ?></div>
                                                    <div class="small text-muted text-capitalize" style="font-size: 0.72rem; color: #64748b !important;"><?php echo str_replace('_', ' ', $pay['staff_role']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="fw-bold" style="font-size: 0.85rem; color: #64748b !important; padding: 14px 16px;"><?php echo date('F Y', mktime(0,0,0,$pay['month'],1, $pay['year'])); ?></td>
                                        <td class="fw-bold" style="font-size: 0.88rem; color: #2563eb !important; padding: 14px 16px;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($pay['net_salary'], 2); ?></td>
                                        <td class="small" style="font-size: 0.82rem; color: #64748b !important; padding: 14px 16px;"><?php echo date('M d, Y', strtotime($pay['payment_date'])); ?></td>
                                        <td style="padding: 14px 16px;"><span class="badge rounded-pill px-3 py-1" style="<?php echo $status_cls; ?> font-size: 0.7rem; font-weight: 500;"><?php echo $status_lbl; ?></span></td>
                                        <td class="text-end" style="padding: 14px 16px;">
                                            <div class="d-flex justify-content-end gap-1">
                                                <button type="button" class="btn btn-sm btn-light rounded-circle p-0" title="Print Receipt" data-fees-action="print-salary-receipt" data-id="<?php echo (int)$pay['id']; ?>" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <i class="fas fa-print" style="font-size: 0.75rem; color: #2563eb;"></i>
                                                </button>
                                                <?php if ($pay['status'] !== 'voided'): ?>
                                                <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0" title="Void Payment" data-fees-action="void-salary" data-id="<?php echo (int)$pay['id']; ?>" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; background: #fef2f2; border: none;">
                                                    <i class="fas fa-ban" style="font-size: 0.75rem; color: #ef4444;"></i>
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
