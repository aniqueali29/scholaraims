(function() {
    const ctx = document.getElementById('studentPerfChart');
    if (!ctx || typeof Chart === 'undefined') return;

    let labels = [];
    let data = [];

    try {
        labels = JSON.parse(ctx.dataset.labels || '[]');
        data = JSON.parse(ctx.dataset.values || '[]');
    } catch (e) {
        labels = [];
        data = [];
    }

    if (window.studentPerfChartInstance) {
        window.studentPerfChartInstance.destroy();
    }

    window.studentPerfChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Average Score (%)',
                data: data,
                backgroundColor: 'rgba(75, 73, 172, 0.7)',
                borderColor: 'rgba(75, 73, 172, 1)',
                borderWidth: 1,
                borderRadius: 5,
                barPercentage: 0.5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    grid: {
                        color: 'rgba(200, 200, 200, 0.1)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            },
            plugins: {
                legend: { display: false }
            }
        }
    });
})();
