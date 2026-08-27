<?php
/**
 * View Partial: Print-ready invoice report canvas.
 *
 * Variables expected:
 * - $institution_name (string)
 * - $doc_title (string)
 * - $doc_subtitle (string)
 * - $institution_logo (string)
 * - $rows (array)
 * - $metrics (array)
 * - $filters (array)
 */

$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$money = static fn($value): string => 'Rs. ' . number_format((float)$value, 2);
$statusClass = static function ($status): string {
    $status = strtolower((string)($status ?: 'unpaid'));
    return preg_replace('/[^a-z0-9_-]/', '', $status) ?: 'unpaid';
};
?>
<div class="doc-scale-wrapper" id="docScaleWrapper">
    <article class="doc-paper-sheet invoice-report-sheet">
        <header class="invoice-report-header">
            <div class="report-brand">
                <?php if (!empty($institution_logo)): ?>
                    <img src="<?= $e($institution_logo) ?>" alt="<?= $e($institution_name) ?> logo" class="report-logo">
                <?php endif; ?>
                <div>
                    <p class="report-kicker">ScholarAIMS Finance</p>
                    <h1 class="report-title"><?= $e($institution_name) ?></h1>
                    <p><?= $e($doc_title) ?> &middot; <?= $e($doc_subtitle) ?></p>
                </div>
            </div>
            <div class="report-meta">
                <span>Generated</span>
                <strong><?= date('d M Y, h:i A') ?></strong>
                <?php if (!empty($filters['f_status']) && $filters['f_status'] !== 'all'): ?>
                    <span>Status</span>
                    <strong><?= $e(ucfirst((string)$filters['f_status'])) ?></strong>
                <?php endif; ?>
                <?php if (!empty($filters['q_inv'])): ?>
                    <span>Search</span>
                    <strong><?= $e($filters['q_inv']) ?></strong>
                <?php endif; ?>
            </div>
        </header>

        <section class="report-summary-grid" aria-label="Invoice summary">
            <div>
                <span>Total Invoices</span>
                <strong><?= count($rows) ?></strong>
            </div>
            <div>
                <span>Total Billed</span>
                <strong><?= $money($metrics['total_amount'] ?? 0) ?></strong>
            </div>
            <div>
                <span>Total Collected</span>
                <strong class="text-positive"><?= $money($metrics['total_paid'] ?? 0) ?></strong>
            </div>
            <div>
                <span>Balance Due</span>
                <strong class="text-danger"><?= $money($metrics['total_balance'] ?? 0) ?></strong>
            </div>
        </section>

        <section class="report-table-card">
            <table class="invoice-report-table">
                <thead>
                    <tr>
                        <th class="col-narrow">#</th>
                        <th>Ref</th>
                        <th>Consumer</th>
                        <th>Student</th>
                        <th>Fee Title</th>
                        <th>Due Date</th>
                        <th class="num">Amount</th>
                        <th class="num">Paid</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="9" class="report-empty">No fee invoice records found for these filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $index => $inv): ?>
                            <?php
                                $status = strtolower((string)($inv['status'] ?? 'unpaid'));
                                $dueDate = !empty($inv['due_date']) ? date('M d, Y', strtotime((string)$inv['due_date'])) : 'N/A';
                                $program = (string)($inv['prog_name'] ?? '');
                            ?>
                            <tr>
                                <td class="col-narrow"><?= $index + 1 ?></td>
                                <td class="mono">#<?= $e($inv['id'] ?? '') ?></td>
                                <td class="mono"><?= $e($inv['consumer_number'] ?: 'N/A') ?></td>
                                <td>
                                    <strong><?= $e($inv['student_name'] ?? 'N/A') ?></strong>
                                    <small><?= $e(trim(($inv['class_name'] ?? '') . ($program && $program !== 'N/A' ? ' - ' . $program : ''))) ?></small>
                                </td>
                                <td><?= $e($inv['title'] ?? 'N/A') ?></td>
                                <td><?= $e($dueDate) ?></td>
                                <td class="num"><?= $money($inv['total_amount'] ?? 0) ?></td>
                                <td class="num"><?= $money($inv['paid_amount'] ?? 0) ?></td>
                                <td>
                                    <span class="preview-status-pill status-<?= $e($statusClass($status)) ?>"><?= $e(strtoupper($status)) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="6">Summary Totals</td>
                            <td class="num"><?= $money($metrics['total_amount'] ?? 0) ?></td>
                            <td class="num"><?= $money($metrics['total_paid'] ?? 0) ?></td>
                            <td><?= count($rows) ?> records</td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </section>

        <footer class="invoice-report-footer">
            <span>Verified financial report generated by ScholarAIMS ERP.</span>
            <span>Page 1 of 1</span>
        </footer>
    </article>
</div>
