<?php
/**
 * Overview Metrics & Revenue Trends Chart Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap btn-go-invoices" data-fees-action="load-module" data-module="fee_invoices.php" data-tour="fees-btn-go-invoices">
    <i class="fas fa-file-invoice"></i>
    <span>Go to Invoices</span>
</button>
<?php
$feesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-coins',
    'title' => 'Finance Dashboard',
    'subtitle' => 'Fee structures, billing plans, and bank scroll reconciliation',
    'actions' => $feesHeaderActions,
]);
?>

<!-- STATS & ANALYTICS SECTION -->
<div class="row g-4 mb-4" data-tour="fees-stats-section">
    <!-- Stats Cards (Left) -->
    <div class="col-lg-4">
        <div class="d-flex flex-column justify-content-between h-100 gap-3">
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white flex-fill d-flex flex-column justify-content-center" data-tour="fees-kpi-billed">
                <div class="stat-label">TOTAL BILLED</div>
                <div class="stat-value text-dark"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_billed'] ?? 0, 2); ?></div>
            </div>
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white flex-fill d-flex flex-column justify-content-center" data-tour="fees-kpi-collected">
                <div class="stat-label">COLLECTED</div>
                <div class="stat-value text-success"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_collected'] ?? 0, 2); ?></div>
            </div>
            <div class="stat-card card border-0 shadow-sm rounded-4 p-4 bg-white flex-fill d-flex flex-column justify-content-center" data-tour="fees-kpi-pending">
                <div class="stat-label">PENDING</div>
                <div class="stat-value text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($stats['total_pending'] ?? $stats['pending'] ?? 0, 2); ?></div>
            </div>
        </div>
    </div>

    <!-- Chart (Right) -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 h-100 analytics-card" data-tour="fees-chart-card">
            <div class="card-header bg-white border-0 pt-3 pb-2 px-4 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2 trends-heading">
                    <i class="fas fa-chart-line text-primary"></i>
                    <span>Revenue Trends (6 Months)</span>
                </h6>
                <span class="badge rounded-pill fw-normal px-3 py-1.5 realtime-badge">Realtime</span>
            </div>
            <div class="card-body px-4 pb-4 pt-2">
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
        grade1.addColorStop(0, 'rgba(75, 73, 172, 0.25)');
        grade1.addColorStop(1, 'rgba(75, 73, 172, 0.01)');
        
        let grade2 = ctx.createLinearGradient(0, 0, 0, 250);
        grade2.addColorStop(0, 'rgba(16, 185, 129, 0.2)');
        grade2.addColorStop(1, 'rgba(16, 185, 129, 0.01)');

        let grade3 = ctx.createLinearGradient(0, 0, 0, 250);
        grade3.addColorStop(0, 'rgba(239, 68, 68, 0.2)');
        grade3.addColorStop(1, 'rgba(239, 68, 68, 0.01)');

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
                        pointRadius: 4,
                        pointBackgroundColor: '#4B49AC'
                    },
                    {
                        label: 'Collected',
                        data: <?php echo json_encode($collected_data); ?>,
                        borderColor: '#10b981',
                        backgroundColor: grade2,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 4,
                        pointBackgroundColor: '#10b981'
                    },
                    {
                        label: 'Expenses',
                        data: <?php echo json_encode($expense_chart_data); ?>,
                        borderColor: '#ef4444',
                        backgroundColor: grade3,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 4,
                        pointBackgroundColor: '#ef4444'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { 
                    legend: { 
                        position: 'top', 
                        align: 'end', 
                        labels: { 
                            boxWidth: 12, 
                            boxHeight: 12,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            font: { size: 12 },
                            color: '#64748b'
                        } 
                    },
                    tooltip: { 
                        backgroundColor: '#ffffff', 
                        titleColor: '#0f172a', 
                        bodyColor: '#475569', 
                        borderColor: '#e2e8f0', 
                        borderWidth: 1,
                        padding: 10,
                        usePointStyle: true
                    }
                },
                scales: {
                    y: { 
                        beginAtZero: true, 
                        grid: { borderDash: [3, 3], color: '#f1f5f9' }, 
                        ticks: { 
                            color: '#64748b',
                            font: { size: 11 },
                            callback: function(v) {
                                return '<?php echo INST_CURRENCY_CODE; ?> ' + (v >= 1000 ? (v / 1000) + 'k' : (v === 0 ? '0k' : v));
                            }
                        } 
                    },
                    x: { 
                        grid: { display: false },
                        ticks: {
                            color: '#64748b',
                            font: { size: 11 }
                        }
                    }
                }
            }
        });
    };
    setTimeout(initChart, 100);
})();
</script>

