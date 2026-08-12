(function() {
    document.querySelectorAll('.student-attendance-page .attendance-progress-bar[data-progress]').forEach(function(bar) {
        var value = Number(bar.dataset.progress);
        if (!Number.isFinite(value)) value = 0;
        value = Math.min(100, Math.max(0, value));
        bar.style.width = value + '%';
    });
})();
