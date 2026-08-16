/**
 * ScholarAIMS Library Analytics Client Handler
 */

(function() {
    $(document).off('click', '.js-analytics-page-btn').on('click', '.js-analytics-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const url = `library_analytics.php?tx_page=${page}`;
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    });
})();
