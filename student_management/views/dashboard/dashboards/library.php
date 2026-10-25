<?php
/**
 * Library operational dashboard.
 * Data is prepared by LibraryService::getAnalyticsDashboardData().
 */
$analytics = $analytics ?? [];
$kpis = $analytics['kpis'] ?? [];
$trend = $analytics['circulation_trend'] ?? [];
$trendMax = 1;
foreach ($trend as $day) {
    $trendMax = max($trendMax, (int)($day['issued'] ?? 0), (int)($day['returned'] ?? 0));
}
$hasBookAccess = !empty($capabilities['can_library_books']);
$hasTransactionAccess = !empty($capabilities['can_library_transactions']);
$hasAuditAccess = !empty($capabilities['can_library_audit']);
?>

<section class="library-dashboard" aria-label="Library dashboard">
    <div class="library-dashboard-toolbar">
        <div>
            <span class="library-dashboard-eyebrow">Operational overview</span>
            <strong>Library Desk</strong>
        </div>
        <div class="library-dashboard-actions" aria-label="Library quick actions">
            <?php if ($hasTransactionAccess): ?>
                <button type="button" class="library-dashboard-action primary" data-dashboard-module="library_transactions.php">
                    <i class="fas fa-right-left"></i><span>Issue / Return</span>
                </button>
            <?php endif; ?>
            <?php if ($hasBookAccess): ?>
                <button type="button" class="library-dashboard-action" data-dashboard-module="library_books.php">
                    <i class="fas fa-book"></i><span>Book Inventory</span>
                </button>
            <?php endif; ?>
            <?php if ($hasAuditAccess): ?>
                <button type="button" class="library-dashboard-action" data-dashboard-module="library_audit.php">
                    <i class="fas fa-clipboard-check"></i><span>Stock Audit</span>
                </button>
            <?php endif; ?>
            <button type="button" class="library-dashboard-action" data-library-action="export" data-source="library_analytics" data-format="pdf">
                <i class="fas fa-file-export"></i><span>Export Report</span>
            </button>
        </div>
    </div>

    <div class="library-dashboard-kpis">
        <?php
        $dashboardKpis = [
            ['Total Titles', $kpis['total_titles'] ?? 0, 'Catalogued book titles', 'fa-book-open', 'blue'],
            ['Physical Copies', $kpis['total_books'] ?? 0, 'Copies across all racks', 'fa-layer-group', 'purple'],
            ['Available Copies', $kpis['available_books'] ?? 0, 'Ready to issue', 'fa-circle-check', 'green'],
            ['Active Checkouts', $kpis['active_loans'] ?? 0, 'Currently with borrowers', 'fa-book-bookmark', 'cyan'],
            ['Overdue Loans', $kpis['overdue_count'] ?? 0, 'Require follow-up', 'fa-triangle-exclamation', 'red'],
            ['Reservations', $kpis['active_reservations'] ?? 0, 'Active borrower requests', 'fa-clock-rotate-left', 'amber'],
        ];
        foreach ($dashboardKpis as [$label, $value, $context, $icon, $tone]): ?>
            <article class="library-dashboard-kpi tone-<?= $tone ?>">
                <div>
                    <span><?= htmlspecialchars($label) ?></span>
                    <strong><?= number_format((int)$value) ?></strong>
                    <small><?= htmlspecialchars($context) ?></small>
                </div>
                <i class="fas <?= htmlspecialchars($icon) ?>" aria-hidden="true"></i>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="library-dashboard-grid library-dashboard-grid-primary">
        <section class="library-dashboard-panel">
            <header>
                <div><i class="fas fa-calendar-day"></i><h2>Today's Library Desk</h2></div>
                <span><?= htmlspecialchars(date('M j, Y')) ?></span>
            </header>
            <div class="library-today-grid">
                <div><span>Issued Today</span><strong><?= number_format((int)($kpis['issued_today'] ?? 0)) ?></strong><i class="fas fa-arrow-up-right-from-square"></i></div>
                <div><span>Returned Today</span><strong><?= number_format((int)($kpis['returned_today'] ?? 0)) ?></strong><i class="fas fa-rotate-left"></i></div>
                <div><span>Due Today</span><strong><?= number_format((int)($kpis['due_today'] ?? 0)) ?></strong><i class="fas fa-hourglass-half"></i></div>
                <div><span>Waiting Reservations</span><strong><?= number_format((int)($kpis['active_reservations'] ?? 0)) ?></strong><i class="fas fa-bookmark"></i></div>
            </div>
        </section>

        <section class="library-dashboard-panel">
            <header>
                <div><i class="fas fa-bell"></i><h2>Attention Required</h2></div>
                <span>Live</span>
            </header>
            <div class="library-attention-list">
                <?php
                $attentionItems = [
                    ['Overdue loans', $kpis['overdue_count'] ?? 0, 'library_transactions.php?status=overdue', 'red'],
                    ['Low-stock titles', $kpis['low_stock_titles'] ?? 0, 'library_books.php?stock_status=low_stock', 'amber'],
                    ['Lost books', $kpis['lost_count'] ?? 0, 'library_transactions.php?status=lost', 'purple'],
                    ['Outstanding charges', 'Rs. ' . number_format((float)($kpis['total_fines'] ?? 0), 2), 'library_transactions.php', 'green'],
                ];
                foreach ($attentionItems as [$label, $value, $module, $tone]): ?>
                    <button type="button" data-dashboard-module="<?= htmlspecialchars($module) ?>" class="library-attention-item tone-<?= $tone ?>">
                        <span><?= htmlspecialchars($label) ?></span>
                        <strong><?= is_int($value) ? number_format($value) : htmlspecialchars((string)$value) ?></strong>
                        <i class="fas fa-chevron-right"></i>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <section class="library-dashboard-panel library-trend-panel">
        <header>
            <div><i class="fas fa-chart-column"></i><h2>Seven-Day Circulation</h2></div>
            <div class="library-trend-legend"><span class="issued">Issued</span><span class="returned">Returned</span></div>
        </header>
        <div class="library-trend-chart" role="img" aria-label="Books issued and returned during the last seven days">
            <?php foreach ($trend as $day):
                $issued = (int)($day['issued'] ?? 0);
                $returned = (int)($day['returned'] ?? 0);
            ?>
                <div class="library-trend-day">
                    <div class="library-trend-bars">
                        <span class="issued" style="height: <?= max(4, (int)round(($issued / $trendMax) * 100)) ?>%" title="<?= $issued ?> issued"></span>
                        <span class="returned" style="height: <?= max(4, (int)round(($returned / $trendMax) * 100)) ?>%" title="<?= $returned ?> returned"></span>
                    </div>
                    <small><?= htmlspecialchars(date('D', strtotime((string)$day['date']))) ?></small>
                    <b><?= $issued + $returned ?></b>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php include __DIR__ . '/../../library/analytics/analytics_charts.php'; ?>
    <?php include __DIR__ . '/../../library/analytics/analytics_tables.php'; ?>
</section>
