(function() {
    // The portal retains module scripts while replacing their content on navigation.
    if (!document.documentElement.dataset.examPrintBound) {
        document.documentElement.dataset.examPrintBound = '1';
        document.addEventListener('click', event => {
            const printButton = event.target.closest?.('#print-published-exams');
            const section = printButton?.closest('section[aria-labelledby="published-exams"]');
            if (!section || !section.isConnected) return;
            const path = [];
            for (let parent = section.parentElement; parent; parent = parent.parentElement) {
                path.push(parent);
                parent.classList.add('exam-print-path');
            }
            try {
                window.print();
            } finally {
                path.forEach(parent => parent.classList.remove('exam-print-path'));
            }
        });
    }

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
