<?php
/**
 * Overview Metrics & Revenue Trends Chart Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-coins text-primary page-title-icon"></i>
            Finance Dashboard
        </h2>
        <p class="text-secondary mb-0"><i class="fas fa-globe me-1"></i> Fee Structures, Expenses, Payroll &amp; Settings</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <button type="button" class="btn btn-primary rounded-pill shadow-sm px-3 px-md-4 text-nowrap" data-fees-action="load-module" data-module="fee_invoices.php" style="min-width: 120px;">
            <i class="fas fa-file-invoice-dollar me-2"></i>Invoices
        </button>
    </div>
</div>

<!-- STATS & ANALYTICS SECTION -->
<div class="row g-4 mb-4">
    <!-- Stats Cards (Left) -->
    <div class="col-lg-4">
        <div class="row g-3 h-100">
            <div class="col-12">
                <div class="stat-card">
                    <div class="stat-label">Total Billed</div>
                    <div class="stat-value text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_billed'] ?? 0, 2); ?></div>
                </div>
            </div>
            <div class="col-12">
                <div class="stat-card">
                    <div class="stat-label">Collected</div>
                    <div class="stat-value text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_collected'] ?? 0, 2); ?></div>
                </div>
            </div>
            <div class="col-12">
                <div class="stat-card">
                    <div class="stat-label">Pending</div>
                    <div class="stat-value text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_pending'] ?? $stats['pending'] ?? 0, 2); ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Chart (Right) -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 h-100 analytics-card">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-chart-line me-2 text-primary"></i>Revenue Trends (6 Months)
                </h6>
                <span class="badge bg-light text-secondary rounded-pill fw-normal px-3 py-1 small">Realtime</span>
            </div>
            <div class="card-body">
                 <div class="fees-chart-box">
                     <canvas id="revenueChart"></canvas>
                 </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
(function() {
    const initChart = () => {
        const canvas = document.getElementById('revenueChart');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        
        let grade1 = ctx.createLinearGradient(0, 0, 0, 250);
        grade1.addColorStop(0, 'rgba(75, 73, 172, 0.2)');
        grade1.addColorStop(1, 'rgba(75, 73, 172, 0)');
        
        let grade2 = ctx.createLinearGradient(0, 0, 0, 250);
        grade2.addColorStop(0, 'rgba(16, 185, 129, 0.2)');
        grade2.addColorStop(1, 'rgba(16, 185, 129, 0)');

        let grade3 = ctx.createLinearGradient(0, 0, 0, 250);
        grade3.addColorStop(0, 'rgba(239, 68, 68, 0.2)');
        grade3.addColorStop(1, 'rgba(239, 68, 68, 0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($months); ?>,
                datasets: [
                    {
                        label: 'Billed',
                        data: <?php echo json_encode($billed_data); ?>,
                        borderColor: '#4B49AC',
                        backgroundColor: grade1,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 3
                    },
                    {
                        label: 'Collected',
                        data: <?php echo json_encode($collected_data); ?>,
                        borderColor: '#10b981',
                        backgroundColor: grade2,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 3
                    },
                    {
                        label: 'Expenses',
                        data: <?php echo json_encode($expense_chart_data); ?>,
                        borderColor: '#ef4444',
                        backgroundColor: grade3,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { 
                    legend: { position: 'top', align: 'end', labels: { boxWidth: 10, usePointStyle: true } },
                    tooltip: { backgroundColor: '#fff', titleColor: '#333', bodyColor: '#666', borderColor: '#eee', borderWidth: 1 }
                },
                scales: {
                    y: { beginAtZero: true, grid: { borderDash: [2, 4], color: '#f0f0f0' }, ticks: { callback: v => '<?php echo INST_CURRENCY_CODE; ?> ' + v/1000 + 'k' } },
                    x: { grid: { display: false } }
                }
            }
        });
    };
    setTimeout(initChart, 100);
})();
</script>
