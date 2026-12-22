/**
 * ScholarAIMS Library Analytics Client Handler
 */

(function() {
    $(document).off('click', '.js-analytics-page-btn').on('click', '.js-analytics-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const url = `dashboard_home.php?view=library&tx_page=${page}`;
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    });

    // Export to CSV/PDF
    $(document).off('click', '[data-library-action="export"][data-source="library_analytics"]').on('click', '[data-library-action="export"][data-source="library_analytics"]', function(e) {
        e.preventDefault();
        const format = $(this).data('format') || 'csv';
        const source = $(this).data('source');
        const csrf = $('meta[name="csrf-token"]').attr('content') || $('input[name="csrf_token"]').first().val() || '';
        
        const previewForm = document.createElement('form');
        previewForm.method = 'POST';
        previewForm.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        previewForm.target = 'scholaraims_library_preview';
        previewForm.style.display = 'none';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            previewForm.appendChild(input);
        };

        addInput('source', source);
        addInput('doc_type', format);
        addInput('csrf_token', csrf);

        document.body.appendChild(previewForm);
        previewForm.submit();
        document.body.removeChild(previewForm);

        if (typeof showToast === 'function') {
            showToast(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        } else if (typeof notify === 'function') {
            notify(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        }
    });
})();


