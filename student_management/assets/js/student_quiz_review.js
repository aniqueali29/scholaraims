(function() {
    document.querySelectorAll('.js-progress-width[data-progress]').forEach((bar) => {
        const value = Math.max(0, Math.min(100, Number(bar.dataset.progress || 0)));
        bar.style.width = value + '%';
    });
})();
