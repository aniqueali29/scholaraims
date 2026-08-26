<?php
/**
 * ScholarAIMS - Invoices Table and Pagination Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Table -->
<div class="table-responsive table-responsive-invoices">
    <table class="table table-hover align-middle table-compact">
        <thead class="bg-light text-secondary">
            <tr class="text-uppercase small fw-bold">
                <th style="width: 35px;" class="text-center">
                    <input type="checkbox" class="form-check-input" id="selectAllInvoices">
                </th>
                <th class="text-center" style="width: 55px; cursor: pointer;" data-fee-action="sort-table" data-column="1">Ref <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                <th class="text-center" style="width: 130px; cursor: pointer;" data-fee-action="sort-table" data-column="2">Consumer # <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                <th class="invoice-student-header" style="min-width: 130px; max-width: 160px;">Student</th>
                <th class="invoice-title-header" style="width: 170px; max-width: 190px;">Title</th>
                <th class="text-nowrap" style="width: 95px; cursor: pointer;" data-fee-action="sort-table" data-column="5">Due Date <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                <th class="text-nowrap" style="width: 100px; cursor: pointer;" data-fee-action="sort-table" data-column="6">Amount <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                <th class="text-nowrap" style="width: 90px; cursor: pointer;" data-fee-action="sort-table" data-column="7">Paid <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                <th class="text-center" style="width: 85px;">Status</th>
                <th class="text-center" style="width: 100px;">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($invoices as $inv):
                $st_cls = 'st-' . htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8');
                $consumer_ref = htmlspecialchars($inv['consumer_number'] ?? '—', ENT_QUOTES, 'UTF-8');
            ?>
            <tr>
                <td class="text-center">
                    <input type="checkbox" class="form-check-input invoice-check" value="<?php echo $inv['id']; ?>">
                </td>
                <td class="text-center text-muted smaller">#<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="text-center"><span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo $consumer_ref; ?></span></td>
                <td class="invoice-student-cell">
                    <div class="fw-bold text-dark text-truncate" style="max-width: 160px;" title="<?php echo htmlspecialchars($inv['student_name']); ?>"><?php echo htmlspecialchars($inv['student_name']); ?></div>
                    <div class="small text-muted" style="font-size: 0.75rem; line-height: 1.2;">
                        <?php echo htmlspecialchars($inv['class_name'] . ' Class' . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '')); ?>
                        <?php if (!empty($inv['tech_name'])): ?>
                            <br><span class="text-primary fw-bold" style="font-size: 0.7rem;"><?php echo htmlspecialchars($inv['tech_name']); ?></span>
                        <?php elseif (!empty($inv['dept_name'])): ?>
                            <br><span class="text-info" style="font-size: 0.7rem;"><?php echo htmlspecialchars($inv['dept_name']); ?></span>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="invoice-title-cell">
                    <div class="invoice-title-text"><?php echo htmlspecialchars($inv['title']); ?></div>
                </td>
                <td class="small text-nowrap">
                    <?php 
                        $due_st = strtotime($inv['due_date']);
                        echo ($due_st && $due_st > 0) ? date('M d, Y', $due_st) : '<span class="text-danger">Not Set</span>'; 
                    ?>
                </td>
                <td class="fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="text-success small fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="text-center">
                    <span class="inv-status <?php echo $st_cls; ?>"><?php echo htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center text-nowrap">
                    <div class="d-flex justify-content-center align-items-center gap-1">
                        <?php if ($inv['status'] !== 'paid'): ?>
                            <button class="btn btn-sm btn-white text-success border rounded-circle shadow-sm btn-action-sm" data-fee-action="open-payment-modal" data-invoice="<?php echo htmlspecialchars(json_encode($inv), ENT_QUOTES); ?>" title="Collect Payment">
                                <i class="fas fa-hand-holding-usd"></i>
                            </button>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm" data-fee-action="print-challan" data-token="<?php echo htmlspecialchars($inv['token'], ENT_QUOTES, 'UTF-8'); ?>" title="Print Challan">
                            <i class="fas fa-print"></i>
                        </button>

                        <!-- More Actions Dropdown -->
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm btn-white text-secondary border rounded-circle shadow-sm btn-action-sm dropdown-toggle no-caret" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="More Options">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 py-2 invoice-action-dropdown" style="font-size: 0.85rem; min-width: 190px; z-index: 1070;">
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-ledger" data-student-id="<?php echo (int)$inv['student_id']; ?>">
                                        <i class="fas fa-list-ul text-primary" style="width: 18px;"></i> Student Ledger
                                    </button>
                                </li>
                                <?php if ($inv['status'] !== 'paid' && floatval($inv['paid_amount']) <= 0): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="split-invoice" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>" data-due-date="<?php echo htmlspecialchars($inv['due_date'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-columns text-info" style="width: 18px;"></i> Split Installments
                                    </button>
                                </li>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-discount-modal" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-percent text-warning" style="width: 18px;"></i> Apply Discount
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($is_email_enabled): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="resend-email" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="far fa-envelope text-info" style="width: 18px;"></i> Resend Email
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($is_sms_enabled): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="resend-sms" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="fas fa-sms text-warning" style="width: 18px;"></i> Resend SMS
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($inv['status'] !== 'paid'): ?>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 text-danger" data-fee-action="delete-invoice" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="fas fa-trash" style="width: 18px;"></i> Delete Invoice
                                    </button>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($invoices)): ?>
            <tr><td colspan="10" class="text-center py-5 text-muted"><i class="fas fa-file-invoice fa-2x mb-3 d-block opacity-25"></i>No invoices found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Persistent Records Status & Pagination Bar -->
<?php if ($total_records > 0): ?>
<div class="px-4 py-3 border-top bg-light d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 rounded-bottom-4">
    <div class="text-muted small">
        Showing <b><?php echo $offset + 1; ?></b> to <b><?php echo min($offset + count($invoices), $total_records); ?></b> of <b><?php echo $total_records; ?></b> <?php echo $total_records === 1 ? 'invoice' : 'invoices'; ?>
    </div>
    <?php if ($total_pages > 1): ?>
    <nav>
        <ul class="pagination pagination-sm mb-0 gap-1">
            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-fee-action="page-search" data-page="<?php echo $page - 1; ?>"><i class="fas fa-chevron-left small"></i></button>
            </li>
            <?php
            $start_page = max(1, $page - 2);
            $end_page   = min($total_pages, $page + 2);
            if ($start_page > 1) {
                echo '<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-fee-action="page-search" data-page="1">1</button></li>';
                if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>';
            }
            for ($i = $start_page; $i <= $end_page; $i++):
            ?>
                <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                    <button type="button" class="page-link rounded-2 border-0 shadow-none <?php echo $page == $i ? 'text-white' : 'bg-white text-dark'; ?>" style="<?php echo $page == $i ? 'background-color: #4B49AC !important;' : ''; ?>" data-fee-action="page-search" data-page="<?php echo $i; ?>"><?php echo $i; ?></button>
                </li>
            <?php endfor;
            if ($end_page < $total_pages) {
                if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>';
                echo '<li class="page-item"><button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-fee-action="page-search" data-page="'.$total_pages.'">'.$total_pages.'</button></li>';
            }
            ?>
            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark" data-fee-action="page-search" data-page="<?php echo $page + 1; ?>"><i class="fas fa-chevron-right small"></i></button>
            </li>
        </ul>
    </nav>
    <?php endif; ?>
</div>
<?php endif; ?>
