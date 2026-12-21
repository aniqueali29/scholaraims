<?php
/**
 * ScholarAIMS - Invoices Table and Pagination Partial
 */
if (!defined('CSP_NONCE')) exit;
$can_manage_admissions = !empty($can_manage_admissions);
$renderDatesCell = static function($issueDate, $dueDate, $receivedDate, array $payments = []): void {
    $dates = [
        ['label' => 'Issued', 'value' => $issueDate, 'class' => 'invoice-date-issued'],
        ['label' => 'Due', 'value' => $dueDate, 'class' => 'invoice-date-due'],
        ['label' => 'Received', 'value' => $receivedDate, 'class' => 'invoice-date-received'],
    ];
    ?>
                <td class="small invoice-cell-dates" data-label="Dates">
                    <div class="invoice-dates" aria-label="Invoice dates">
                        <?php foreach ($dates as $date): ?>
                            <div class="invoice-date-row <?php echo $date['class']; ?>">
                                <span class="invoice-date-label"><?php echo $date['label']; ?></span>
                                <?php if ($date['label'] === 'Received' && $payments): ?>
                                    <span class="invoice-date-value invoice-payment-history">
                                        <?php foreach ($payments as $payment): ?>
                                            <span class="invoice-payment-entry">
                                                <span><?php echo htmlspecialchars(formatDisplayDate($payment['date']), ENT_QUOTES, 'UTF-8'); ?></span>
                                                <small><?php echo htmlspecialchars($payment['reference'] . ' · ' . INST_CURRENCY_SYMBOL . ' ' . number_format($payment['amount'], 2), ENT_QUOTES, 'UTF-8'); ?></small>
                                            </span>
                                        <?php endforeach; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="invoice-date-value">
                                        <?php echo !empty($date['value']) ? htmlspecialchars(formatDisplayDate($date['value']), ENT_QUOTES, 'UTF-8') : '—'; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </td>
    <?php
};
$renderGroupedDatesCell = static function(): void {
    ?>
                <td class="small invoice-cell-dates invoice-cell-dates-group" data-label="Dates">
                    <div class="invoice-group-dates">
                        <i class="fas fa-calendar-days" aria-hidden="true"></i>
                        <span>
                            <strong>Multiple dates</strong>
                            <small>Expand to view invoice dates</small>
                        </span>
                    </div>
                </td>
    <?php
};
$renderInvoiceRow = function(array $inv, bool $isChild = false, $parentGroupId = null, bool $isLastChild = false) use ($renderDatesCell, $is_email_enabled, $is_sms_enabled, $can_collect_payments, $can_adjust_invoices, $can_discount_invoices, $can_notify_invoices, $can_delete_invoices) {
    $status = strtolower(trim((string)($inv['status'] ?? '')));
    $st_cls = 'st-' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    $consumer_ref = htmlspecialchars($inv['voucher_number'] ?? $inv['consumer_number'] ?? '—', ENT_QUOTES, 'UTF-8');
    $rollRef = trim((string)($inv['roll_no'] ?? ''));
    $oldRollRef = trim((string)($inv['old_roll_no'] ?? ''));
    $studentSession = trim((string)($inv['student_session_name'] ?? ''));
    $rowClass = $isChild ? ' invoice-installment-child d-none' . ($isLastChild ? ' invoice-installment-child-last' : '') : '';
    $rowAttrs = $isChild && $parentGroupId ? ' data-parent-group="' . htmlspecialchars((string)$parentGroupId, ENT_QUOTES, 'UTF-8') . '"' : '';
    $installmentLabel = '';
    if ($isChild && !empty($inv['installment_no']) && !empty($inv['installment_count'])) {
        $installmentRange = (string)(int)$inv['installment_no'];
        if (preg_match('/^installments:(\d+)-(\d+)$/', (string)($inv['billing_period_key'] ?? ''), $rangeMatch)) {
            $installmentRange = (int)$rangeMatch[1] . '-' . (int)$rangeMatch[2];
        }
        $installmentLabel = 'Installment ' . $installmentRange . '/' . (int)$inv['installment_count'];
    }
    $balance = (float)($inv['balance_amount'] ?? max(0, (float)($inv['total_amount'] ?? 0) - (float)($inv['paid_amount'] ?? 0)));
    $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
    $discountAmount = (float)($inv['discount_amount'] ?? 0);
    $discountReason = trim((string)($inv['discount_reason'] ?? '')) ?: 'Discount applied';
    $grossAmount = (float)($inv['total_amount'] ?? 0) + $discountAmount;
    $discountRate = $grossAmount > 0 ? (int)round(($discountAmount / $grossAmount) * 100) : 0;
    $discountLabel = $status === 'exempted'
        ? 'Exempted' . ($discountRate > 0 ? ' · ' . $discountRate . '%' : '')
        : ($discountRate > 0 ? $discountRate . '% concession' : 'Discount applied');
    $canCollectThisInvoice = $can_collect_payments
        && $balance > 0.009
        && in_array($status, ['unpaid', 'partial', 'overdue'], true);
    ?>
            <tr class="invoice-row<?php echo $rowClass; ?>" data-invoice-id="<?php echo (int)$inv['id']; ?>"<?php echo $rowAttrs; ?>>
                <td class="text-center invoice-cell-select" data-label="Select">
                    <input type="checkbox" class="form-check-input invoice-check" value="<?php echo (int)$inv['id']; ?>" data-due-date="<?php echo htmlspecialchars((string)($inv['due_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Select invoice #<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>">
                </td>
                <td class="text-center text-muted smaller invoice-cell-ref" data-label="Ref">
                    <span class="invoice-ref-badge">#<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-consumer" data-label="Voucher">
                    <span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo $consumer_ref; ?></span>
                </td>
                <td class="invoice-student-cell invoice-cell-student" data-label="Student">
                    <div class="fw-bold text-dark text-truncate invoice-student-name" title="<?php echo htmlspecialchars($inv['student_name']); ?>"><?php echo htmlspecialchars($inv['student_name']); ?></div>
                    <div class="small text-muted invoice-student-meta">
                        <?php if ($rollRef !== ''): ?>
                            <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($rollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($oldRollRef !== '' && strcasecmp($oldRollRef, $rollRef) !== 0): ?>
                            <span class="badge bg-light text-secondary border font-monospace" title="Management workbook roll number">Excel: <?php echo htmlspecialchars($oldRollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($studentSession !== ''): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span><?php echo htmlspecialchars($studentSession, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted invoice-student-meta">
                        <span><?php echo htmlspecialchars($inv['class_name'] . ' Class' . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '')); ?></span>
                        <?php if (!empty($inv['tech_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-primary fw-bold"><?php echo htmlspecialchars($inv['tech_name']); ?></span>
                        <?php elseif (!empty($inv['dept_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-info"><?php echo htmlspecialchars($inv['dept_name']); ?></span>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="invoice-title-cell invoice-cell-title" data-label="Title">
                    <?php if ($installmentLabel !== ''): ?>
                        <div class="invoice-child-kicker"><i class="fas fa-level-up-alt"></i><?php echo htmlspecialchars($installmentLabel, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="invoice-title-text"><i class="fas fa-file-invoice invoice-title-icon me-1 text-primary"></i><span><?php echo htmlspecialchars(formatDisplayPeriodText($inv['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <?php if (!empty($inv['admission_lifecycle_label'])): ?>
                        <div class="small mt-1"><span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25"><i class="fas fa-user-plus me-1"></i><?php echo htmlspecialchars((string)$inv['admission_lifecycle_label'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($inv['admission_credit_label'])): ?>
                        <div class="small mt-1"><span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="fas fa-coins me-1"></i><?php echo htmlspecialchars((string)$inv['admission_credit_label'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <?php endif; ?>
                    <?php if ($discountAmount > 0): ?>
                        <div class="small mt-1 text-warning-emphasis invoice-discount-summary">
                            <span class="badge bg-warning text-dark invoice-discount-badge" title="<?php echo htmlspecialchars($discountReason, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($discountReason, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-percent me-1"></i><?php echo htmlspecialchars($discountLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span>− <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($discountAmount, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endif; ?>
                </td>
                <?php $renderDatesCell($inv['issue_date'] ?? null, $inv['due_date'] ?? null, $inv['last_received_date'] ?? null, (array)($inv['captured_payments'] ?? [])); ?>
                <td class="fw-bold invoice-cell-amount" data-label="Amount">
                    <span class="invoice-field-label">Total Amount</span>
                    <span class="invoice-field-value invoice-val-amount"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-success small fw-bold invoice-cell-paid" data-label="Paid">
                    <span class="invoice-field-label">Paid Amount</span>
                    <span class="invoice-field-value invoice-val-paid"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="<?php echo $balanceClass; ?> small fw-bold invoice-cell-balance" data-label="Balance">
                    <span class="invoice-field-label">Balance</span>
                    <span class="invoice-field-value invoice-val-balance"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if ((float)($inv['carried_balance'] ?? 0) > 0): ?>
                        <span class="d-block small text-muted">Earlier unpaid: <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['carried_balance'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="d-block text-primary">Payable together: <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['payable_with_carry'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-center invoice-cell-status" data-label="Status">
                    <span class="inv-status <?php echo $st_cls; ?>"><?php echo htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center text-nowrap invoice-cell-action" data-label="Action">
                    <div class="d-flex justify-content-center align-items-center gap-1 invoice-action-buttons" data-tour="inv-row-actions">
                        <?php if ($canCollectThisInvoice): ?>
                    <button class="btn btn-sm btn-white text-success border rounded-circle shadow-sm btn-action-sm invoice-btn-pay" data-fee-action="open-payment-modal" data-invoice="<?php echo htmlspecialchars(json_encode($inv), ENT_QUOTES); ?>" title="Collect Payment" data-tour="inv-row-collect">
                                <i class="fas fa-hand-holding-usd"></i><span class="invoice-btn-label">Collect</span>
                            </button>
                        <?php endif; ?>
                        <?php if (!empty($inv['token'])): ?>
                        <button class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm invoice-btn-print" data-fee-action="print-challan" data-token="<?php echo htmlspecialchars($inv['token'], ENT_QUOTES, 'UTF-8'); ?>" title="Print Challan" data-tour="inv-row-challan">
                            <i class="fas fa-print"></i><span class="invoice-btn-label">Challan</span>
                        </button>
                        <?php endif; ?>
                        <div class="dropdown d-inline-block invoice-action-dropdown-wrap">
                            <button class="btn btn-sm btn-white text-secondary border rounded-circle shadow-sm btn-action-sm dropdown-toggle no-caret invoice-btn-more" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="More Options" data-tour="inv-row-more">
                                <i class="fas fa-ellipsis-v"></i><span class="invoice-btn-label">More</span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 py-2 invoice-action-dropdown">
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-ledger" data-student-id="<?php echo (int)$inv['student_id']; ?>">
                                        <i class="fas fa-list-ul text-primary invoice-action-icon"></i> Student Ledger
                                    </button>
                                </li>
                        <?php if ($can_adjust_invoices && in_array($status, ['unpaid', 'overdue'], true) && floatval($inv['paid_amount']) <= 0 && empty($inv['has_payment_history']) && empty($inv['late_fee_applied'])): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-voucher-reissue" data-id="<?php echo (int)$inv['id']; ?>" data-student="<?php echo htmlspecialchars((string)$inv['student_name'], ENT_QUOTES, 'UTF-8'); ?>" data-voucher="<?php echo $consumer_ref; ?>" data-due-date="<?php echo htmlspecialchars((string)$inv['due_date'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-calendar-plus text-primary invoice-action-icon"></i> Reissue / Extend Voucher
                                    </button>
                                </li>
                                <?php endif; ?>
                        <?php if ($inv['status'] !== 'paid' && floatval($inv['paid_amount']) <= 0 && empty($inv['fee_assignment_id']) && $can_adjust_invoices): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="split-invoice" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>" data-due-date="<?php echo htmlspecialchars($inv['due_date'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-columns text-info invoice-action-icon"></i> Split Installments
                                    </button>
                                </li>
                                <?php endif; ?>
                        <?php if ($inv['status'] !== 'paid' && floatval($inv['paid_amount']) <= 0 && empty($inv['fee_assignment_id']) && $can_discount_invoices): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-discount-modal" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="fas fa-percent text-warning invoice-action-icon"></i> Apply Discount
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($is_email_enabled && $can_notify_invoices): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="resend-email" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="far fa-envelope text-info invoice-action-icon"></i> Resend Email
                                    </button>
                                </li>
                                <?php endif; ?>
                                <?php if ($is_sms_enabled && $can_notify_invoices): ?>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="resend-sms" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="fas fa-sms text-warning invoice-action-icon"></i> Resend SMS
                                    </button>
                                </li>
                                <?php endif; ?>
                        <?php if ($inv['status'] !== 'paid' && empty($inv['fee_assignment_id']) && $can_delete_invoices): ?>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li>
                                    <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 text-danger" data-fee-action="delete-invoice" data-id="<?php echo (int)$inv['id']; ?>">
                                        <i class="fas fa-trash invoice-action-icon"></i> Delete Invoice
                                    </button>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </td>
            </tr>
    <?php
};
$renderAdmissionVoucherRow = function(array $row) use ($renderDatesCell, $can_manage_admissions, $can_collect_payments, $can_adjust_admission_form_payment_dates) {
    $status = strtolower((string)($row['status'] ?? 'unpaid'));
    $isRecovered = (string)($row['legacy_source'] ?? '') === 'deleted_voucher_recovery';
    $statusClass = $status === 'paid' ? 'st-paid' : ($status === 'cancelled' ? 'st-cancelled' : 'st-unpaid');
    $isLinked = !empty($row['student_id']);
    $balance = $status === 'cancelled' ? 0.0 : max(0, (float)($row['amount'] ?? 0) - (float)($row['paid_amount'] ?? 0));
    $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
    ?>
            <tr class="invoice-row" data-admission-voucher-id="<?php echo (int)$row['id']; ?>">
                <td class="text-center invoice-cell-select" data-label="Select">
                    <i class="fas fa-file-signature text-primary"></i>
                </td>
                <td class="text-center text-muted smaller invoice-cell-ref" data-label="Ref">
                    <span class="invoice-ref-badge">F-<?php echo (int)$row['id']; ?></span>
                </td>
                <td class="text-center invoice-cell-consumer" data-label="Voucher">
                    <span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="invoice-student-cell invoice-cell-student" data-label="Student">
                    <div class="fw-bold text-dark text-truncate invoice-student-name" title="<?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars((string)$row['candidate_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <div class="small text-muted invoice-student-meta">
                        <?php if ($isRecovered): ?>
                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Recovered historical record</span>
                        <?php elseif ($isLinked && !empty($row['linked_roll_no'])): ?>
                            <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars((string)$row['linked_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php else: ?>
                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25"><?php echo $status === 'paid' ? 'Ready for Admission' : 'Form Fee Outstanding'; ?></span>
                        <?php endif; ?>
                        <?php if (!empty($row['session_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span><?php echo htmlspecialchars((string)$row['session_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted invoice-student-meta">
                        <?php if (!empty($row['father_name'])): ?>
                            <span>Father: <?php echo htmlspecialchars((string)$row['father_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($row['technology_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-primary fw-bold"><?php echo htmlspecialchars((string)$row['technology_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="invoice-title-cell invoice-cell-title" data-label="Title">
                    <div class="invoice-title-text"><i class="fas fa-file-signature invoice-title-icon me-1 text-primary"></i><span>Admission Form Fee</span></div>
                    <?php if ($isLinked && !empty($row['linked_student_name'])): ?>
                        <div class="small text-muted">Linked: <?php echo htmlspecialchars((string)$row['linked_student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </td>
                <?php $renderDatesCell($row['issue_date'] ?? null, $row['due_date'] ?? null, $row['paid_at'] ?? null); ?>
                <td class="fw-bold invoice-cell-amount" data-label="Amount">
                    <span class="invoice-field-label"><?php echo $isRecovered ? 'Original printed amount' : 'Total Amount'; ?></span>
                    <span class="invoice-field-value invoice-val-amount"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format((float)$row['amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="<?php echo $isRecovered ? 'text-warning' : 'text-success'; ?> small fw-bold invoice-cell-paid" data-label="Paid">
                    <span class="invoice-field-label"><?php echo $isRecovered ? 'Payment' : 'Paid Amount'; ?></span>
                    <span class="invoice-field-value invoice-val-paid"><?php if ($isRecovered && $status !== 'paid'): ?>Unverified<?php else: ?><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format((float)$row['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
                </td>
                <td class="<?php echo $balanceClass; ?> small fw-bold invoice-cell-balance" data-label="Balance">
                    <span class="invoice-field-label"><?php echo $isRecovered ? 'Payable balance' : 'Balance'; ?></span>
                    <span class="invoice-field-value invoice-val-balance"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-status" data-label="Status">
                    <span class="inv-status <?php echo $statusClass; ?>"><?php echo $isRecovered ? ($status === 'paid' ? 'Reconciled · Locked' : 'Recovered · Locked') : htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center text-nowrap invoice-cell-action" data-label="Action">
                    <div class="d-flex justify-content-center align-items-center gap-1 invoice-action-buttons">
                        <?php if ($status === 'unpaid' && $can_collect_payments): ?>
                            <button type="button" class="btn btn-sm btn-white text-success border rounded-circle shadow-sm btn-action-sm invoice-btn-pay" data-fee-action="collect-admission-voucher" data-ref="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>" title="Collect Form Fee">
                                <i class="fas fa-hand-holding-usd"></i><span class="invoice-btn-label">Collect</span>
                            </button>
                        <?php elseif ($status === 'paid' && !$isRecovered && !$isLinked && $can_manage_admissions): ?>
                            <a class="btn btn-sm btn-white text-primary border rounded-circle shadow-sm btn-action-sm" href="<?php echo htmlspecialchars('admissions/provisional?voucher_ref=' . rawurlencode((string)$row['voucher_no']), ENT_QUOTES, 'UTF-8'); ?>" data-module="<?php echo htmlspecialchars('provisional_admission.php?voucher_ref=' . rawurlencode((string)$row['voucher_no']), ENT_QUOTES, 'UTF-8'); ?>" title="Start Provisional Admission">
                                <i class="fas fa-user-plus"></i><span class="invoice-btn-label">Use</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($status === 'paid' && !$isRecovered && $can_adjust_admission_form_payment_dates): ?>
                            <button type="button" class="btn btn-sm btn-white text-primary border rounded-circle shadow-sm btn-action-sm" data-fee-action="open-admission-form-payment-date-correction" data-id="<?php echo (int)$row['id']; ?>" data-date="<?php echo htmlspecialchars(substr((string)($row['paid_at'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>" data-voucher="<?php echo htmlspecialchars((string)$row['voucher_no'], ENT_QUOTES, 'UTF-8'); ?>" title="Correct Payment Received Date">
                                <i class="fas fa-calendar-check"></i><span class="invoice-btn-label">Received Date</span>
                            </button>
                        <?php endif; ?>
                        <?php if ($status !== 'cancelled' && !$isRecovered): ?><a class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm invoice-btn-print" href="<?php echo htmlspecialchars(getAppBaseUrl() . 'print-admission-form-voucher?token=' . rawurlencode((string)$row['token']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Print Challan">
                            <i class="fas fa-print"></i><span class="invoice-btn-label">Challan</span>
                        </a><?php endif; ?>
                        <?php if ($isRecovered): ?><span class="small text-muted">Locked</span><?php endif; ?>
                    </div>
                </td>
            </tr>
    <?php
};
$renderGroupTotalsRow = function(array $inv, $groupId) {
    $total = (float)($inv['listed_total_amount'] ?? $inv['total_amount'] ?? 0);
    $paid = (float)($inv['listed_paid_amount'] ?? $inv['paid_amount'] ?? 0);
    $balance = (float)($inv['listed_balance_amount'] ?? max(0, $total - $paid));
    $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
    ?>
            <tr class="invoice-row invoice-installment-child invoice-installment-child-last invoice-group-total-row d-none" data-parent-group="<?php echo htmlspecialchars((string)$groupId, ENT_QUOTES, 'UTF-8'); ?>">
                <td colspan="6" class="invoice-group-total-label"></td>
                <td class="fw-bold invoice-cell-amount" data-label="Total">
                    <span class="invoice-total-head">Listed total</span>
                    <span class="invoice-field-value invoice-val-amount"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($total, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-success fw-bold invoice-cell-paid" data-label="Paid">
                    <span class="invoice-total-head">Paid</span>
                    <span class="invoice-field-value invoice-val-paid"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($paid, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="<?php echo $balanceClass; ?> fw-bold invoice-cell-balance" data-label="Balance">
                    <span class="invoice-total-head">Balance</span>
                    <span class="invoice-field-value invoice-val-balance"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="invoice-cell-status"></td>
                <td class="invoice-cell-action"></td>
            </tr>
    <?php
};
$renderLedgerSectionRow = function(array $section, string $sectionKey, $groupId) {
    if (empty($section['count'])) return;
    $isPackage = $sectionKey === 'package';
    $icon = $isPackage ? 'fa-layer-group' : ($sectionKey === 'historical' ? 'fa-clock-rotate-left' : 'fa-receipt');
    $balance = (float)($section['balance'] ?? 0);
    $discount = (float)($section['discount_amount'] ?? 0);
    $displayTotal = (float)$section['total_amount'];
    $issuedTotal = (float)($section['issued_total_amount'] ?? $displayTotal);
    $unbilledAmount = (float)($section['unbilled_amount'] ?? 0);
    $discountLabel = trim((string)($section['discount_label'] ?? ''));
    ?>
            <tr class="invoice-installment-child invoice-ledger-section-row invoice-ledger-section-<?php echo htmlspecialchars($sectionKey, ENT_QUOTES, 'UTF-8'); ?> d-none" data-parent-group="<?php echo htmlspecialchars((string)$groupId, ENT_QUOTES, 'UTF-8'); ?>">
                <td colspan="11">
                    <div class="invoice-ledger-section-content">
                        <div class="invoice-ledger-section-title">
                            <i class="fas <?php echo $icon; ?>"></i>
                            <span><?php echo htmlspecialchars((string)$section['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="badge bg-white text-secondary border rounded-pill"><?php echo (int)$section['count']; ?></span>
                        </div>
                        <div class="invoice-ledger-section-figures">
                            <span><?php echo $isPackage ? 'Contract' : 'Total'; ?> <b><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($displayTotal, 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                            <?php if ($isPackage): ?>
                                <span>Issued <b><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($issuedTotal, 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                                <span>Not yet billed <b class="text-muted"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($unbilledAmount, 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                            <?php endif; ?>
                            <?php if ($isPackage && $discount > 0): ?>
                                <span>Discount <b class="text-warning"><?php echo $discountLabel !== '' ? htmlspecialchars($discountLabel . ' · ', ENT_QUOTES, 'UTF-8') : ''; ?>− <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($discount, 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                            <?php endif; ?>
                            <span>Paid <b class="text-success"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$section['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                            <span>Due <b class="<?php echo $balance > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></b></span>
                        </div>
                    </div>
                </td>
            </tr>
    <?php
};
?>
<!-- Table -->
<div class="table-responsive table-responsive-invoices" data-tour="inv-table-wrap">
    <table class="table table-hover align-middle table-compact invoice-table" data-tour="inv-table">
        <thead class="bg-light text-secondary">
            <tr class="text-uppercase small fw-bold">
                <th class="text-center invoice-col-select" data-tour="inv-col-select">
                    <input type="checkbox" class="form-check-input" id="selectAllInvoices" aria-label="Select all invoices">
                </th>
                <th class="text-center invoice-col-ref">Ref</th>
                <th class="text-center invoice-col-consumer">Voucher</th>
                <th class="invoice-student-header invoice-col-student" data-tour="inv-col-student">Student</th>
                <th class="invoice-title-header invoice-col-title">Title</th>
                <th class="text-nowrap invoice-col-dates invoice-col-due" data-tour="inv-col-due">Dates</th>
                <th class="text-nowrap invoice-col-amount" data-tour="inv-col-amounts">Amount</th>
                <th class="text-nowrap invoice-col-paid">Paid</th>
                <th class="text-nowrap invoice-col-balance">Balance</th>
                <th class="text-center invoice-col-status" data-tour="inv-col-status">Status</th>
                <th class="text-center invoice-col-action" data-tour="inv-col-action">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($invoices as $inv): ?>
                <?php if (!empty($inv['is_student_group'])):
                    $children = $inv['invoice_children'] ?? [];
                    $isInstallmentSchedule = !empty($inv['is_installment_schedule']);
                    $groupId = (string)($inv['student_group_id'] ?? ('student_' . (int)$inv['student_id']));
                    $tokens = array_values(array_filter(array_map(fn($row) => $row['token'] ?? '', $children)));
                    $st_cls = 'st-' . htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8');
                    $consumer_ref = htmlspecialchars($inv['consumer_number'] ?? '—', ENT_QUOTES, 'UTF-8');
                    $rollRef = trim((string)($inv['roll_no'] ?? ''));
                    $oldRollRef = trim((string)($inv['old_roll_no'] ?? ''));
                    $studentSession = trim((string)($inv['student_session_name'] ?? ''));
                    $balance = (float)($inv['balance_amount'] ?? max(0, (float)($inv['total_amount'] ?? 0) - (float)($inv['paid_amount'] ?? 0)));
                    $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
                ?>
            <tr class="invoice-row invoice-installment-summary" data-installment-group="<?php echo htmlspecialchars($groupId, ENT_QUOTES, 'UTF-8'); ?>" data-invoice-id="<?php echo (int)$inv['id']; ?>">
                <td class="text-center invoice-cell-select" data-label="Select">
                    <button type="button" class="btn btn-sm btn-white border rounded-circle shadow-sm btn-action-sm invoice-installment-toggle" data-fee-action="toggle-installment-group" data-group-id="<?php echo htmlspecialchars($groupId, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo $isInstallmentSchedule ? 'Show installments' : 'Show vouchers'; ?>" aria-expanded="false">
                        <i class="fas fa-chevron-down"></i><span class="invoice-btn-label">Show</span>
                    </button>
                </td>
                <td class="text-center text-muted smaller invoice-cell-ref" data-label="Ref">
                    <span class="invoice-ref-badge">#<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-consumer" data-label="Voucher">
                    <span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo $consumer_ref; ?></span>
                </td>
                <td class="invoice-student-cell invoice-cell-student" data-label="Student">
                    <div class="fw-bold text-dark text-truncate invoice-student-name" title="<?php echo htmlspecialchars($inv['student_name']); ?>"><?php echo htmlspecialchars($inv['student_name']); ?></div>
                    <?php if (!empty($inv['father_name'])): ?>
                        <div class="small text-muted invoice-student-meta"><span>Father: <?php echo htmlspecialchars((string)$inv['father_name'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <?php endif; ?>
                    <div class="small text-muted invoice-student-meta">
                        <?php if ($rollRef !== ''): ?>
                            <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($rollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($oldRollRef !== '' && strcasecmp($oldRollRef, $rollRef) !== 0): ?>
                            <span class="badge bg-light text-secondary border font-monospace" title="Management workbook roll number">Excel: <?php echo htmlspecialchars($oldRollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($studentSession !== ''): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span><?php echo htmlspecialchars($studentSession, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted invoice-student-meta">
                        <span><?php echo htmlspecialchars($inv['class_name'] . ' Class' . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '')); ?></span>
                        <?php if (!empty($inv['tech_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-primary fw-bold"><?php echo htmlspecialchars($inv['tech_name']); ?></span>
                        <?php elseif (!empty($inv['dept_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-info"><?php echo htmlspecialchars($inv['dept_name']); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($inv['technology_transfer_from_roll'])): ?>
                        <div class="small invoice-student-meta">
                            <span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning-subtle" title="Change of Technology">
                                <i class="fas fa-exchange-alt me-1" aria-hidden="true"></i>COT: <?php echo htmlspecialchars((string)$inv['technology_transfer_from_roll'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </td>
                <td class="invoice-title-cell invoice-cell-title" data-label="Title">
                    <div class="invoice-title-text invoice-installment-title"><i class="fas fa-layer-group invoice-title-icon me-1 text-primary"></i><span><?php echo htmlspecialchars(formatDisplayPeriodText($inv['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <div class="invoice-installment-meta">
                        <?php if ($isInstallmentSchedule): ?>
                            <?php echo (int)($inv['installment_display_count'] ?? $inv['invoice_count']); ?> installments
                            <span>&bull;</span>
                            <?php echo (int)($inv['paid_invoice_count'] ?? 0); ?> paid / <?php echo (int)$inv['unpaid_invoice_count']; ?> due
                        <?php else: ?>
                            <?php echo (int)($inv['package_invoice_count'] ?? 0); ?> package
                            <?php if ((int)($inv['historical_invoice_count'] ?? 0) > 0): ?>
                                <span>&bull;</span>
                                <?php echo (int)$inv['historical_invoice_count']; ?> previous
                            <?php endif; ?>
                            <span>&bull;</span>
                            <?php echo (int)($inv['standalone_invoice_count'] ?? 0); ?> other
                            <span>&bull;</span>
                            <?php echo !empty($inv['is_filtered_scope']) ? 'filtered package due' : 'package due'; ?> <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)($inv['package_balance'] ?? 0), 2), ENT_QUOTES, 'UTF-8'); ?>
                            <span>&bull;</span>
                            issued <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)($inv['package_issued_amount'] ?? 0), 2), ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ((float)($inv['package_unbilled_amount'] ?? 0) > 0): ?>
                                <span>&bull;</span> not yet billed <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['package_unbilled_amount'], 2), ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                            <?php if ((float)($inv['standalone_balance'] ?? 0) > 0): ?>
                                <span>&bull;</span> other due <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['standalone_balance'], 2), ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($inv['is_filtered_scope']) && !empty($inv['account_contract_summary'])): ?>
                        <div class="small text-muted mt-1">Overall package contract due <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['account_contract_summary']['balance'], 2), ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <?php if ((float)($inv['contract_discount_amount'] ?? 0) > 0 && !empty($inv['concession_summary'])): ?>
                        <div class="small mt-1">
                            <span class="badge bg-warning text-dark"><i class="fas fa-percent me-1"></i><?php echo htmlspecialchars((string)$inv['concession_summary'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="text-muted ms-1">Gross <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['contract_gross_amount'], 2), ENT_QUOTES, 'UTF-8'); ?> · Discount <?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$inv['contract_discount_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endif; ?>
                </td>
                <?php $renderGroupedDatesCell(); ?>
                <td class="fw-bold invoice-cell-amount" data-label="Total">
                    <span class="invoice-field-label">Total Amount</span>
                    <span class="invoice-field-value invoice-val-amount"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-success small fw-bold invoice-cell-paid" data-label="Paid">
                    <span class="invoice-field-label">Paid Amount</span>
                    <span class="invoice-field-value invoice-val-paid"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="<?php echo $balanceClass; ?> small fw-bold invoice-cell-balance" data-label="Balance">
                    <span class="invoice-field-label">Balance</span>
                    <span class="invoice-field-value invoice-val-balance"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-status" data-label="Status">
                    <span class="inv-status <?php echo $st_cls; ?>"><?php echo htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center text-nowrap invoice-cell-action" data-label="Action">
                    <div class="d-flex justify-content-center align-items-center gap-1 invoice-action-buttons" data-tour="inv-row-actions">
                        <button class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm invoice-btn-print" data-fee-action="print-installment-group" data-tokens="<?php echo htmlspecialchars(implode(',', $tokens), ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo $isInstallmentSchedule ? 'Print All Installments' : 'Print All Vouchers'; ?>">
                            <i class="fas fa-print"></i><span class="invoice-btn-label">Print All</span>
                        </button>
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-white text-secondary border rounded-circle shadow-sm btn-action-sm invoice-btn-more" data-bs-toggle="dropdown" aria-expanded="false" title="Payment arrangement actions">
                                <i class="fas fa-ellipsis-v"></i><span class="invoice-btn-label">More</span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 p-2 invoice-action-dropdown">
                                <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-ledger" data-student-id="<?php echo (int)$inv['student_id']; ?>">
                                    <i class="fas fa-list-ul text-primary invoice-action-icon"></i> View Payment Arrangement
                                </button>
                                <?php if ($rollRef !== '' && checkPermission('admission_lifecycle') && checkPermission('fee_invoices')): ?>
                                <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="<?php echo htmlspecialchars(getAppBaseUrl(), ENT_QUOTES, 'UTF-8'); ?>fee-paid-advance-concession?roll=<?php echo rawurlencode($rollRef); ?>" target="_blank" rel="noopener">
                                    <i class="fas fa-percent text-warning invoice-action-icon"></i> Paid Tuition Half Freeship
                                </a>
                                <?php endif; ?>
                                <?php if (!empty($can_adjust_invoices)): ?>
                                <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-future-arrangement" data-student-id="<?php echo (int)$inv['student_id']; ?>" data-student-label="<?php echo htmlspecialchars(trim((string)$inv['student_name'] . ' · ' . (string)($inv['roll_no'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="fas fa-pen-to-square text-primary invoice-action-icon"></i> Edit Future Arrangement
                                </button>
                                <?php endif; ?>
                                <?php if (!empty($can_issue_invoices)): ?>
                                <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="show-scheduled-billing-modal" data-student-id="<?php echo (int)$inv['student_id']; ?>" data-student-label="<?php echo htmlspecialchars(trim((string)$inv['student_name'] . ' · ' . (string)($inv['roll_no'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" data-run-type="monthly_installments">
                                    <i class="fas fa-file-invoice-dollar text-success invoice-action-icon"></i> Generate Next Challan
                                </button>
                                <?php endif; ?>
                                <?php if (!empty($can_issue_invoices) && !empty($can_adjust_invoices)): ?>
                                <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="show-scheduled-billing-modal" data-student-id="<?php echo (int)$inv['student_id']; ?>" data-student-label="<?php echo htmlspecialchars(trim((string)$inv['student_name'] . ' · ' . (string)($inv['roll_no'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" data-run-type="final_settlement">
                                    <i class="fas fa-flag-checkered text-warning invoice-action-icon"></i> Final Settlement
                                </button>
                                <?php endif; ?>
                                <?php if (!empty($inv['reschedulable_package_invoices']) && $can_adjust_invoices): ?>
                                <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2" data-fee-action="open-package-reschedule" data-student-id="<?php echo (int)$inv['student_id']; ?>" data-student-name="<?php echo htmlspecialchars((string)$inv['student_name'], ENT_QUOTES, 'UTF-8'); ?>" data-schedule="<?php echo htmlspecialchars(json_encode($inv['reschedulable_package_invoices'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="fas fa-calendar-alt text-primary invoice-action-icon"></i> Reschedule Issued Challans
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </td>
            </tr>
                    <?php
                    $currentLedgerSection = null;
                    foreach ($children as $child) {
                        $childSection = (string)($child['ledger_section'] ?? 'standalone');
                        if ($childSection !== $currentLedgerSection) {
                            $renderLedgerSectionRow($inv['ledger_sections'][$childSection] ?? [], $childSection, $groupId);
                            $currentLedgerSection = $childSection;
                        }
                        $renderInvoiceRow($child, true, $groupId, false);
                    }
                    $collectionSources = $inv['collection_sources'] ?? [];
                    ?>
                    <?php if ($collectionSources):
                        $sourceTotal = array_sum(array_map(static fn(array $source): float => (float)($source['amount'] ?? 0), $collectionSources));
                    ?>
                    <tr class="invoice-installment-child invoice-ledger-section-row d-none" data-parent-group="<?php echo htmlspecialchars((string)$groupId, ENT_QUOTES, 'UTF-8'); ?>">
                        <td colspan="11"><div class="invoice-ledger-section-content"><div class="invoice-ledger-section-title"><i class="fas fa-scale-balanced text-success"></i><span>Actual Collection Sources</span><span class="badge bg-white text-secondary border rounded-pill"><?php echo count($collectionSources); ?></span></div><div class="invoice-ledger-section-figures"><span>Audited evidence <b class="text-success"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format($sourceTotal, 2), ENT_QUOTES, 'UTF-8'); ?></b></span><span class="text-muted">Invoice allocation unchanged</span></div></div></td>
                    </tr>
                    <?php foreach ($collectionSources as $source):
                        $sourceKind = ($source['source_kind'] ?? '') === 'emergency_voucher' ? 'Emergency voucher' : 'Old local voucher';
                    ?>
                    <tr class="invoice-installment-child d-none" data-parent-group="<?php echo htmlspecialchars((string)$groupId, ENT_QUOTES, 'UTF-8'); ?>">
                        <td></td><td class="text-center text-muted">—</td><td class="text-center"><span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars((string)$source['reference_no'], ENT_QUOTES, 'UTF-8'); ?></span></td><td><div class="fw-bold small"><?php echo htmlspecialchars((string)$inv['student_name'], ENT_QUOTES, 'UTF-8'); ?></div></td><td><div class="fw-bold small"><?php echo htmlspecialchars($sourceKind, ENT_QUOTES, 'UTF-8'); ?></div><div class="small text-muted">Audited collection evidence</div></td><td><div class="small"><span class="text-muted">Received</span><br><b class="text-success"><?php echo htmlspecialchars(formatDisplayDate((string)$source['received_date']), ENT_QUOTES, 'UTF-8'); ?></b></div></td><td class="fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$source['amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td><td class="text-success fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' ' . number_format((float)$source['amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td><td class="text-success fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL . ' 0.00', ENT_QUOTES, 'UTF-8'); ?></td><td class="text-center"><span class="inv-status st-paid">DOCUMENTED</span></td><td></td>
                    </tr>
                    <?php endforeach; endif; ?>
                    <?php $renderGroupTotalsRow($inv, $groupId); ?>
                <?php elseif (!empty($inv['is_installment_group'])):
                    $children = $inv['installment_children'] ?? [];
                    $groupId = (int)($inv['installment_group_id'] ?? 0);
                    $tokens = array_values(array_filter(array_map(fn($row) => $row['token'] ?? '', $children)));
                    $st_cls = 'st-' . htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8');
                    $consumer_ref = htmlspecialchars($inv['consumer_number'] ?? '—', ENT_QUOTES, 'UTF-8');
                    $rollRef = trim((string)($inv['roll_no'] ?? ''));
                    $oldRollRef = trim((string)($inv['old_roll_no'] ?? ''));
                    $studentSession = trim((string)($inv['student_session_name'] ?? ''));
                    $balance = (float)($inv['balance_amount'] ?? max(0, (float)($inv['total_amount'] ?? 0) - (float)($inv['paid_amount'] ?? 0)));
                    $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
                ?>
            <tr class="invoice-row invoice-installment-summary" data-installment-group="<?php echo $groupId; ?>" data-invoice-id="<?php echo (int)$inv['id']; ?>">
                <td class="text-center invoice-cell-select" data-label="Select">
                    <button type="button" class="btn btn-sm btn-white border rounded-circle shadow-sm btn-action-sm invoice-installment-toggle" data-fee-action="toggle-installment-group" data-group-id="<?php echo $groupId; ?>" title="Show installments" aria-expanded="false">
                        <i class="fas fa-chevron-down"></i><span class="invoice-btn-label">Show</span>
                    </button>
                </td>
                <td class="text-center text-muted smaller invoice-cell-ref" data-label="Ref">
                    <span class="invoice-ref-badge">#<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-consumer" data-label="Voucher">
                    <span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo $consumer_ref; ?></span>
                </td>
                <td class="invoice-student-cell invoice-cell-student" data-label="Student">
                    <div class="fw-bold text-dark text-truncate invoice-student-name" title="<?php echo htmlspecialchars($inv['student_name']); ?>"><?php echo htmlspecialchars($inv['student_name']); ?></div>
                    <div class="small text-muted invoice-student-meta">
                        <?php if ($rollRef !== ''): ?>
                            <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($rollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($oldRollRef !== '' && strcasecmp($oldRollRef, $rollRef) !== 0): ?>
                            <span class="badge bg-light text-secondary border font-monospace" title="Management workbook roll number">Excel: <?php echo htmlspecialchars($oldRollRef, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                        <?php if ($studentSession !== ''): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span><?php echo htmlspecialchars($studentSession, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted invoice-student-meta">
                        <span><?php echo htmlspecialchars($inv['class_name'] . ' Class' . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '')); ?></span>
                        <?php if (!empty($inv['tech_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-primary fw-bold"><?php echo htmlspecialchars($inv['tech_name']); ?></span>
                        <?php elseif (!empty($inv['dept_name'])): ?>
                            <span class="invoice-meta-dot">&bull;</span> <span class="text-info"><?php echo htmlspecialchars($inv['dept_name']); ?></span>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="invoice-title-cell invoice-cell-title" data-label="Title">
                    <div class="invoice-title-text invoice-installment-title"><i class="fas fa-layer-group invoice-title-icon me-1 text-primary"></i><span><?php echo htmlspecialchars(formatDisplayPeriodText($inv['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></div>
                    <div class="invoice-installment-meta">
                        <?php echo (int)$inv['installment_total_count']; ?> installments
                        <span>&bull;</span>
                        <?php echo (int)$inv['installment_paid_count']; ?> paid / <?php echo (int)$inv['installment_due_count']; ?> due
                    </div>
                </td>
                <?php $renderGroupedDatesCell(); ?>
                <td class="fw-bold invoice-cell-amount" data-label="Total">
                    <span class="invoice-field-label">Schedule Total</span>
                    <span class="invoice-field-value invoice-val-amount"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-success small fw-bold invoice-cell-paid" data-label="Paid">
                    <span class="invoice-field-label">Paid Amount</span>
                    <span class="invoice-field-value invoice-val-paid"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="<?php echo $balanceClass; ?> small fw-bold invoice-cell-balance" data-label="Balance">
                    <span class="invoice-field-label">Balance</span>
                    <span class="invoice-field-value invoice-val-balance"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($balance, 2), ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center invoice-cell-status" data-label="Status">
                    <span class="inv-status <?php echo $st_cls; ?>"><?php echo htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td class="text-center text-nowrap invoice-cell-action" data-label="Action">
                    <div class="d-flex justify-content-center align-items-center gap-1 invoice-action-buttons" data-tour="inv-row-actions">
                        <button class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm invoice-btn-print" data-fee-action="print-installment-group" data-tokens="<?php echo htmlspecialchars(implode(',', $tokens), ENT_QUOTES, 'UTF-8'); ?>" title="Print All Installments">
                            <i class="fas fa-print"></i><span class="invoice-btn-label">Print All</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-white text-secondary border rounded-circle shadow-sm btn-action-sm invoice-btn-more" data-fee-action="open-ledger" data-student-id="<?php echo (int)$inv['student_id']; ?>" title="Student Ledger">
                            <i class="fas fa-list-ul"></i><span class="invoice-btn-label">Ledger</span>
                        </button>
                    </div>
                </td>
            </tr>
                    <?php foreach ($children as $child) $renderInvoiceRow($child, true, $groupId, false); ?>
                    <?php $renderGroupTotalsRow($inv, $groupId); ?>
                <?php else: ?>
                    <?php $renderInvoiceRow($inv); ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach (($admission_form_vouchers ?? []) as $admissionVoucher): ?>
                <?php $renderAdmissionVoucherRow($admissionVoucher); ?>
            <?php endforeach; ?>
            <?php if (empty($invoices) && empty($admission_form_vouchers)): ?>
            <tr class="invoice-empty-row"><td colspan="11" class="text-center py-5 text-muted"><i class="fas fa-file-invoice fa-2x mb-3 d-block opacity-25"></i>No invoices found.</td></tr>
<?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Persistent Records Status & Pagination Bar -->
<?php if ($total_records > 0): ?>
<?php
$recordsLabel = in_array(($f_type ?? 'all'), ['all', 'admission_forms'], true)
    ? 'record'
    : (!empty($invoices) && !empty($invoices[0]['is_student_group']) ? 'student group' : 'invoice');
?>
<div class="px-4 py-3 border-top bg-light d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 rounded-bottom-4 invoice-pagination-bar" data-tour="inv-pagination">
    <div class="d-flex flex-column flex-sm-row align-items-center gap-3"><div class="text-muted small text-center text-md-start invoice-pagination-info">Showing <b><?php echo $total_records > 0 ? $offset + 1 : 0; ?></b> to <b><?php echo min($offset + $limit, $total_records); ?></b> of <b><?php echo $total_records; ?></b> <?php echo $recordsLabel . ($total_records === 1 ? '' : 's'); ?></div><label class="small text-muted d-flex align-items-center gap-2 mb-0">Show <select id="invoiceLimitFilter" class="form-select form-select-sm w-auto" aria-label="Invoice records per page"><option value="10" <?php echo $limit===10?'selected':''; ?>>10</option><option value="25" <?php echo $limit===25?'selected':''; ?>>25</option><option value="50" <?php echo $limit===50?'selected':''; ?>>50</option><option value="100" <?php echo $limit===100?'selected':''; ?>>100</option></select></label></div>
    <?php if ($total_pages > 1): ?>
    <nav class="invoice-pagination-nav">
        <ul class="pagination pagination-sm mb-0 gap-1 flex-wrap justify-content-center">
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
                    <button type="button" class="page-link rounded-2 border-0 shadow-none <?php echo $page == $i ? 'text-white invoice-page-active' : 'bg-white text-dark'; ?>" data-fee-action="page-search" data-page="<?php echo $i; ?>"><?php echo $i; ?></button>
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
