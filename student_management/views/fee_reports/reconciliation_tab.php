<?php
/**
 * ScholarAIMS - Bank Reconciliation Report View Partial
 * Phase 2 Finance Reports & Analytics
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}

$recon = $bank_reconciliation ?? [
    'is_retired'          => false,
    'status_message'      => 'Bank statement reconciliation is active. Uploads are reviewed before posting.',
    'total_batches'       => 0,
    'total_rows'          => 0,
    'matched_rows'        => 0,
    'posted_rows'         => 0,
    'partial_rows'        => 0,
    'duplicate_rows'      => 0,
    'unmatched_rows'      => 0,
    'invalid_rows'        => 0,
    'exception_rows'      => 0,
    'resolved_rows'       => 0,
    'credited_rows'       => 0,
    'refunded_rows'       => 0,
    'rejected_rows'       => 0,
    'pending_rows'        => 0,
    'total_bank_amount'   => 0.0,
    'total_posted_amount' => 0.0,
    'total_credited_amount' => 0.0,
    'total_refunded_amount' => 0.0,
    'difference_amount'   => 0.0,
    'rows'                => [],
];

$rows = $recon['rows'] ?? [];
$isReconciled = (abs($recon['difference_amount']) < 0.01 && $recon['total_rows'] > 0);
?>

<div class="card border-0 shadow-sm rounded-3 fee-report-main-card">
    <div class="card-body p-4">
        <!-- Tab Section Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center">
                    <i class="fas fa-university text-secondary me-2"></i>Bank Reconciliation Summary
                </h5>
                <p class="text-muted font-size-13 mb-0">
                    Staged statement rows, posting results, and exceptions for the selected period.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2 rounded-pill font-size-12 fw-semibold">
                    <i class="fas fa-check-circle me-1"></i> Active Workflow
                </span>
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill font-size-12">
                    <i class="fas fa-list-ol me-1 text-secondary"></i> <?= (int)$recon['total_rows'] ?> Statement Rows
                </span>
            </div>
        </div>

        <?php if (!empty($recon['is_truncated'])): ?>
            <div class="alert alert-warning py-2">Totals cover all <?= (int)$recon['total_rows'] ?> filtered rows. The detail table shows only the newest 1,000 rows.</div>
        <?php endif; ?>

        <div class="alert alert-light border d-flex flex-wrap gap-3 py-2 font-size-12">
            <span><strong><?= (int)$recon['pending_rows'] ?></strong> pending</span>
            <span><strong><?= (int)$recon['credited_rows'] ?></strong> credited (Rs. <?= number_format((float)$recon['total_credited_amount'], 2) ?>)</span>
            <span><strong><?= (int)$recon['refunded_rows'] ?></strong> externally returned (Rs. <?= number_format((float)$recon['total_refunded_amount'], 2) ?>)</span>
            <span><strong><?= (int)$recon['rejected_rows'] ?></strong> rejected with evidence</span>
        </div>



        <!-- Prominent Retirement & Workflow Notice Alert -->
        <div class="alert alert-secondary border-secondary-subtle rounded-3 p-3 mb-4 d-flex align-items-start gap-3">
            <div class="fee-recon-stat-icon bg-secondary text-white rounded-circle flex-shrink-0" style="width: 40px; height: 40px; display: inline-flex; align-items: center; justify-content: center;">
                <i class="fas fa-info-circle fa-lg"></i>
            </div>
            <div class="flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h6 class="fw-bold text-dark mb-0">Review Before Posting</h6>
                    <span class="badge bg-success text-white rounded-pill font-size-11">Active</span>
                </div>
                <p class="font-size-13 text-muted mb-2">
                    Bank statement uploads are staged first. Only reviewed eligible rows are posted through the central fee payment service and reflected in the <strong>General Ledger &amp; Daybook</strong>.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="daybook?tab=reports" data-module="daybook.php?tab=reports" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1 font-size-12 fw-semibold">
                        <i class="fas fa-university me-1"></i> Open Daybook Bank Book
                    </a>
                    <a href="fee-reports/student-ledger" data-module="fee_reports.php?report=student-ledger" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1 font-size-12 fw-semibold">
                        <i class="fas fa-book-open me-1"></i> Fee Ledger Audit Bridge
                    </a>
                    <a href="fee-reports/daily-cash" data-module="fee_reports.php?report=daily-cash" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 font-size-12 fw-semibold">
                        <i class="fas fa-cash-register me-1"></i> View Daily Collection Register
                    </a>
                    <a href="fee_invoices.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1 font-size-12 fw-semibold">
                        <i class="fas fa-file-invoice me-1"></i> Manage Fee Invoices
                    </a>
                </div>
            </div>
        </div>

        <!-- Historical Summary Cards (Preserved for compatibility and historical batches) -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Statement Batches</span>
                        <div class="fee-recon-stat-icon bg-secondary-subtle text-secondary">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-dark mb-1 font-size-22">
                        <?= (int)$recon['total_batches'] ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$recon['total_rows'] ?> reviewed/staged rows
                    </span>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 fee-recon-stat-box">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Posted Amount</span>
                        <div class="fee-recon-stat-icon bg-success-subtle text-success">
                            <i class="fas fa-check-double"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-success mb-1 font-size-22">
                        Rs. <?= number_format($recon['total_posted_amount'], 2) ?>
                    </h4>
                    <span class="font-size-12 text-muted">
                        <?= (int)$recon['posted_rows'] ?> statement rows posted
                    </span>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="p-3 rounded-2 border bg-white shadow-none h-100 fee-recon-stat-box border-secondary-subtle">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider">Reconciliation Architecture</span>
                        <div class="fee-recon-stat-icon bg-primary-subtle text-primary">
                            <i class="fas fa-balance-scale"></i>
                        </div>
                    </div>
                    <h4 class="fw-bold text-primary mb-1 font-size-18">
                        General Ledger
                    </h4>
                    <span class="font-size-12 text-muted">
                        Primary reconciliation via Daybook Bank Book
                    </span>
                </div>
            </div>
        </div>

        <!-- Detailed Bank Scroll Records Table (Preserved DOM & IDs for tests) -->
        <div class="table-responsive rounded-2 border">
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
                                    <div class="sa-table-empty-icon icon-secondary">
                                        <i class="fas fa-university"></i>
                                    </div>
                                    <div class="sa-table-empty-title">No Bank Statement Rows</div>
                                    <p class="sa-table-empty-desc mb-3">
                                        No staged or posted bank statement rows exist for this period. Upload and review statements from the <strong>Bank Reconciliation</strong> workspace.
                                    </p>
                                    <div class="sa-table-empty-actions">
                                        <a href="daybook?tab=reports" data-module="daybook.php?tab=reports" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1.5 fw-semibold">
                                            <i class="fas fa-university me-1"></i> Open Daybook Bank Book
                                        </a>
                                        <a href="fee-reports/payments" data-module="fee_reports.php?report=payments" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold ms-1">
                                            <i class="fas fa-receipt me-1"></i> View Fee Collections
                                        </a>
                                        <a href="fee-reports/student-ledger" data-module="fee_reports.php?report=student-ledger" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1.5 fw-semibold ms-1">
                                            <i class="fas fa-book-open me-1"></i> Fee Ledger Bridge
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r):
                            $matchStatus = $r['match_status'] ?? 'unmatched';
                            $postingStatus = $r['posting_status'] ?? 'exception';
                            $bankAmt = (float)($r['paid_amount'] ?? 0);
                            $postedAmt = (float)($r['posted_amount'] ?? 0);
                        ?>
                            <tr class="bank-scroll-row">
                                <td class="ps-3" data-label="Batch / Ref">
                                    <div class="fw-bold text-dark font-size-13">
                                        Batch #<?= (int)$r['batch_id'] ?>
                                    </div>
                                    <span class="font-size-11 text-muted d-block text-truncate" style="max-width: 160px;" title="<?= htmlspecialchars($r['original_filename'] ?? '') ?>">
                                        <?= htmlspecialchars($r['original_filename'] ?? 'Scroll File') ?>
                                    </span>
                                </td>
                                <td data-label="Statement Date">
                                    <span class="font-size-13 fw-semibold text-dark">
                                        <?= htmlspecialchars(formatDisplayDate($r['statement_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td data-label="Challan / Consumer #">
                                    <span class="badge bg-light text-dark border font-size-12 px-2 py-1 font-monospace">
                                        <?= htmlspecialchars($r['reference_no'] ?? '—') ?>
                                    </span>
                                </td>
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
                                <td class="text-end" data-label="Bank Amount">
                                    <span class="font-size-13 fw-bold text-dark font-monospace">
                                        <?= number_format($bankAmt, 2) ?>
                                    </span>
                                </td>
                                <td class="text-end" data-label="Posted Amount">
                                    <span class="font-size-13 fw-bold font-monospace <?= $postedAmt > 0 ? 'text-success' : 'text-muted' ?>">
                                        <?= number_format($postedAmt, 2) ?>
                                    </span>
                                </td>
                                <td class="text-center" data-label="Match Status">
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11">
                                        <?= htmlspecialchars(ucfirst($matchStatus)) ?>
                                    </span>
                                </td>
                                <td class="text-center" data-label="Posting Status">
                                    <span class="badge bg-light text-muted border rounded-pill px-2 py-1 font-size-11">
                                        <?= htmlspecialchars(ucfirst($postingStatus)) ?>
                                    </span>
                                </td>
                                <td data-label="Exception / Reason">
                                    <?php if (!empty($r['exception_reason'])): ?>
                                        <span class="font-size-12 text-danger d-block text-truncate" style="max-width: 220px;" title="<?= htmlspecialchars($r['exception_reason']) ?>">
                                            <i class="fas fa-info-circle me-1"></i><?= htmlspecialchars($r['exception_reason']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted font-size-12">—</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Posted Ref">
                                    <?php if (!empty($r['posted_payment_id'])): ?>
                                        <span class="badge bg-light text-primary border font-size-12 px-2 py-1 font-monospace">
                                            RCPT-#<?= (int)$r['posted_payment_id'] ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted font-size-12">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3 text-muted font-size-12" data-label="Recorded At">
                                    <?= htmlspecialchars(formatDisplayDateTime($r['row_created_at'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
