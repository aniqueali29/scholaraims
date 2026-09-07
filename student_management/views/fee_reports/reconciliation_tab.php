<?php
/**
 * ScholarAIMS - Bank Reconciliation & Scroll Analytics Tab View Partial
 * Phase 2 Finance Reports & Analytics
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$recon = $bank_reconciliation ?? [
    'total_batches'       => 0,
    'total_rows'          => 0,
    'matched_rows'        => 0,
    'posted_rows'         => 0,
    'partial_rows'        => 0,
    'duplicate_rows'      => 0,
    'unmatched_rows'      => 0,
    'invalid_rows'        => 0,
    'exception_rows'      => 0,
    'total_bank_amount'   => 0.0,
    'total_posted_amount' => 0.0,
    'difference_amount'   => 0.0,
    'rows'                => [],
];

$rows = $recon['rows'] ?? [];
$isReconciled = (abs($recon['difference_amount']) < 0.01 && $recon['total_rows'] > 0);
?>

<div class="card border-0 shadow-sm rounded-4 fee-report-main-card">
    <div class="card-body p-4">
        <!-- Tab Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-university text-info me-2"></i>Bank Reconciliation & Scroll Analytics
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Reconciles uploaded bank scrolls against posted fee payment transactions for the selected statement period.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-file-invoice me-1 text-primary"></i> <?= (int)$recon['total_batches'] ?> Batches
                </span>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-list-ol me-1 text-info"></i> <?= (int)$recon['total_rows'] ?> Scroll Rows
                </span>
            </div>
        </div>

        <!-- Reconciliation Financial Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Total Bank Scroll Amount</span>
                        <div class="fee-recon-stat-icon bg-info-subtle text-info">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-dark mb-1 font-size-22">
                        Rs. <?= number_format($recon['total_bank_amount'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$recon['total_rows'] ?> transactions across <?= (int)$recon['total_batches'] ?> batches
                    </span>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Total Realized / Posted Amount</span>
                        <div class="fee-recon-stat-icon bg-success-subtle text-success">
                            <i class="fas fa-check-double"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-success mb-1 font-size-22">
                        Rs. <?= number_format($recon['total_posted_amount'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$recon['posted_rows'] ?> rows posted to student fee ledger
                    </span>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="p-3 rounded-3 border bg-white shadow-none h-100 fee-recon-stat-box <?= $recon['difference_amount'] > 0.005 ? 'border-warning' : 'border-success' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Difference / Unreconciled</span>
                        <div class="fee-recon-stat-icon <?= $recon['difference_amount'] > 0.005 ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' ?>">
                            <i class="fas <?= $recon['difference_amount'] > 0.005 ? 'fa-exclamation-triangle' : 'fa-balance-scale' ?>"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold <?= $recon['difference_amount'] > 0.005 ? 'text-warning' : 'text-success' ?> mb-1 font-size-22">
                        Rs. <?= number_format($recon['difference_amount'], 2) ?>
                    </h4>
                    <span class="font-size-12 <?= $recon['difference_amount'] > 0.005 ? 'text-warning fw-semibold' : 'text-success' ?>">
                        <?php if ($recon['total_rows'] === 0): ?>
                            No scroll transactions in period
                        <?php elseif ($isReconciled): ?>
                            <i class="fas fa-check-circle me-1"></i> All scroll entries posted
                        <?php else: ?>
                            <i class="fas fa-clock me-1"></i> Pending posting or exception resolution
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Row Status Breakdown Badges -->
        <div class="p-3 rounded-3 bg-light border mb-4 d-flex flex-wrap align-items-center gap-2">
            <span class="fw-bold text-dark font-size-12 me-2 text-uppercase tracking-wider">
                <i class="fas fa-filter me-1 text-muted"></i>Row Breakdown:
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-circle text-success me-1 font-size-9"></i> Matched (Ready): <strong class="ms-1"><?= (int)$recon['matched_rows'] ?></strong>
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-check-circle text-primary me-1 font-size-9"></i> Posted: <strong class="ms-1"><?= (int)$recon['posted_rows'] ?></strong>
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-adjust text-warning me-1 font-size-9"></i> Partial: <strong class="ms-1"><?= (int)$recon['partial_rows'] ?></strong>
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-copy text-secondary me-1 font-size-9"></i> Duplicate: <strong class="ms-1"><?= (int)$recon['duplicate_rows'] ?></strong>
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-question-circle text-danger me-1 font-size-9"></i> Unmatched: <strong class="ms-1"><?= (int)$recon['unmatched_rows'] ?></strong>
            </span>
            <?php if (($recon['invalid_rows'] ?? 0) > 0): ?>
            <span class="badge bg-white text-danger border border-danger-subtle px-3 py-2 rounded-pill font-size-12">
                <i class="fas fa-times-circle me-1 font-size-9"></i> Invalid: <strong class="ms-1"><?= (int)$recon['invalid_rows'] ?></strong>
            </span>
            <?php endif; ?>
        </div>

        <!-- Detailed Bank Scroll Records Table -->
        <div class="table-responsive">
            <table class="table align-middle table-hover mb-0 fee-report-table" id="bankScrollTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">BATCH / REF</th>
                        <th>STATEMENT DATE</th>
                        <th>CHALLAN / CONSUMER #</th>
                        <th>STUDENT / INVOICE</th>
                        <th class="text-end">BANK AMOUNT (PKR)</th>
                        <th class="text-end">POSTED AMOUNT (PKR)</th>
                        <th class="text-center">MATCH STATUS</th>
                        <th class="text-center">POSTING STATUS</th>
                        <th>EXCEPTION / REASON</th>
                        <th>POSTED REF</th>
                        <th class="text-end pe-3">RECORDED AT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr class="bank-scroll-empty-row">
                            <td colspan="11" class="text-center py-5 border-0">
                                <div class="sa-table-empty-state">
                                    <div class="sa-table-empty-icon icon-info">
                                        <i class="fas fa-university"></i>
                                    </div>
                                    <div class="sa-table-empty-title">No bank scroll records found</div>
                                    <p class="sa-table-empty-desc mb-3">
                                        No bank statement scroll files or reconciliation rows exist for the selected statement period (<strong><?= htmlspecialchars(date('M d, Y', strtotime($start_date ?? 'today')), ENT_QUOTES, 'UTF-8') ?></strong> &ndash; <strong><?= htmlspecialchars(date('M d, Y', strtotime($end_date ?? 'today')), ENT_QUOTES, 'UTF-8') ?></strong>). Try selecting a different date range or upload a bank statement scroll to reconcile transactions.
                                    </p>
                                    <div class="sa-table-empty-actions">
                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1.5 fw-semibold" data-empty-filter="this_year">
                                            <i class="fas fa-calendar-alt me-1"></i> View Full Year
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r):
                            $matchStatus = $r['match_status'] ?? 'unmatched';
                            $postingStatus = $r['posting_status'] ?? 'exception';
                            $isPosted = !empty($r['is_posted']);
                            $bankAmt = (float)($r['paid_amount'] ?? 0);
                            $postedAmt = (float)($r['posted_amount'] ?? 0);
                        ?>
                            <tr class="bank-scroll-row">
                                <!-- Batch / Reference -->
                                <td class="ps-3" data-label="Batch / Ref">
                                    <div class="fw-bold text-dark font-size-13">
                                        Batch #<?= (int)$r['batch_id'] ?>
                                    </div>
                                    <span class="font-size-11 text-muted d-block text-truncate" style="max-width: 160px;" title="<?= htmlspecialchars($r['original_filename'] ?? '') ?>">
                                        <?= htmlspecialchars($r['original_filename'] ?? 'Scroll File') ?>
                                    </span>
                                </td>

                                <!-- Statement Date -->
                                <td data-label="Statement Date">
                                    <span class="font-size-13 fw-semibold text-dark">
                                        <?= !empty($r['statement_date']) ? date('M d, Y', strtotime($r['statement_date'])) : '—' ?>
                                    </span>
                                </td>

                                <!-- Challan / Consumer # -->
                                <td data-label="Challan / Consumer #">
                                    <span class="badge bg-light text-dark border font-size-12 px-2 py-1 font-monospace">
                                        <?= htmlspecialchars($r['reference_no'] ?? '—') ?>
                                    </span>
                                </td>

                                <!-- Student / Invoice if matched -->
                                <td data-label="Student / Invoice">
                                    <?php if (!empty($r['student_name'])): ?>
                                        <div class="fw-bold text-dark font-size-13">
                                            <?= htmlspecialchars($r['student_name']) ?>
                                        </div>
                                        <span class="font-size-11 text-muted d-block">
                                            Roll: <?= htmlspecialchars($r['student_roll_no'] ?? 'N/A') ?>
                                            <?php if (!empty($r['invoice_title'])): ?>
                                                • <?= htmlspecialchars($r['invoice_title']) ?>
                                            <?php endif; ?>
                                        </span>
                                    <?php elseif (!empty($r['matched_invoice_id'])): ?>
                                        <span class="font-size-13 text-dark">Invoice #<?= (int)$r['matched_invoice_id'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted font-size-12 italic">Unlinked / No Match</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Bank Amount -->
                                <td class="text-end" data-label="Bank Amount">
                                    <span class="font-size-13 fw-bold text-dark font-monospace">
                                        <?= number_format($bankAmt, 2) ?>
                                    </span>
                                </td>

                                <!-- Posted Amount -->
                                <td class="text-end" data-label="Posted Amount">
                                    <span class="font-size-13 fw-bold font-monospace <?= $postedAmt > 0 ? 'text-success' : 'text-muted' ?>">
                                        <?= number_format($postedAmt, 2) ?>
                                    </span>
                                </td>

                                <!-- Match Status -->
                                <td class="text-center" data-label="Match Status">
                                    <?php if ($matchStatus === 'matched'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-check me-1"></i>Matched
                                        </span>
                                    <?php elseif ($matchStatus === 'posted'): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-check-double me-1"></i>Posted
                                        </span>
                                    <?php elseif ($matchStatus === 'partial'): ?>
                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-adjust me-1"></i>Partial
                                        </span>
                                    <?php elseif ($matchStatus === 'duplicate'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-copy me-1"></i>Duplicate
                                        </span>
                                    <?php elseif ($matchStatus === 'invalid'): ?>
                                        <span class="badge bg-danger text-white rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-times me-1"></i>Invalid
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11">
                                            <i class="fas fa-question me-1"></i>Unmatched
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Posting Status -->
                                <td class="text-center" data-label="Posting Status">
                                    <?php if ($postingStatus === 'posted'): ?>
                                        <span class="badge bg-success rounded-pill px-2 py-1 font-size-11">
                                            Posted
                                        </span>
                                    <?php elseif ($postingStatus === 'pending_post'): ?>
                                        <span class="badge bg-info text-dark rounded-pill px-2 py-1 font-size-11">
                                            Ready to Post
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border rounded-pill px-2 py-1 font-size-11">
                                            Exception
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Exception / Reason -->
                                <td data-label="Exception / Reason">
                                    <?php if (!empty($r['exception_reason'])): ?>
                                        <span class="font-size-12 text-danger d-block text-truncate" style="max-width: 220px;" title="<?= htmlspecialchars($r['exception_reason']) ?>">
                                            <i class="fas fa-info-circle me-1"></i><?= htmlspecialchars($r['exception_reason']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted font-size-12">—</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Posted Ref -->
                                <td data-label="Posted Ref">
                                    <?php if (!empty($r['posted_payment_id'])): ?>
                                        <span class="badge bg-light text-primary border font-size-12 px-2 py-1 font-monospace">
                                            RCPT-#<?= (int)$r['posted_payment_id'] ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted font-size-12">—</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Recorded At -->
                                <td class="text-end pe-3 text-muted font-size-12" data-label="Recorded At">
                                    <?= !empty($r['row_created_at']) ? date('M d, Y H:i', strtotime($r['row_created_at'])) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot class="table-light">
                        <tr class="fw-bold font-size-13 text-dark">
                            <td colspan="4" class="text-end ps-3">TOTALS:</td>
                            <td class="text-end font-monospace">Rs. <?= number_format($recon['total_bank_amount'], 2) ?></td>
                            <td class="text-end font-monospace text-success">Rs. <?= number_format($recon['total_posted_amount'], 2) ?></td>
                            <td colspan="5" class="pe-3 text-end font-size-12 text-muted">
                                Unreconciled: <strong class="<?= $recon['difference_amount'] > 0.005 ? 'text-warning' : 'text-success' ?> font-monospace">Rs. <?= number_format($recon['difference_amount'], 2) ?></strong>
                            </td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
