(function () {
    'use strict';
    const root = document.getElementById('alumniPage');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';

    const form = root.querySelector('#alumniFilters');
    const grid = root.querySelector('#alumniGrid');
    const resultsWrap = root.querySelector('#alumniResultsWrap');
    const layoutButtons = root.querySelectorAll('[data-alumni-layout]');

    function setLayout(layout) {
        const selected = layout === 'list' ? 'list' : 'card';
        grid?.classList.toggle('is-list-view', selected === 'list');
        resultsWrap?.classList.toggle('is-list-view', selected === 'list');
        grid?.setAttribute('data-layout', selected);
        layoutButtons.forEach(function (button) {
            const active = button.dataset.alumniLayout === selected;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        try { localStorage.setItem('scholaraims.alumni.layout', selected); } catch (error) {}
    }

    let savedLayout = 'card';
    try { savedLayout = localStorage.getItem('scholaraims.alumni.layout') || 'card'; } catch (error) {}
    setLayout(savedLayout);

    layoutButtons.forEach(function (button) {
        button.addEventListener('click', function () { setLayout(button.dataset.alumniLayout); });
    });

    form?.addEventListener('submit', function (event) {
        if (typeof window.loadModule !== 'function') return;
        event.preventDefault();
        const params = new URLSearchParams(new FormData(form));
        for (const [key, value] of Array.from(params.entries())) if (!value) params.delete(key);
        window.loadModule('alumni.php' + (params.toString() ? '?' + params.toString() : ''));
    });

    root.addEventListener('click', function (event) {
        const button = event.target.closest('[data-alumni-export]');
        if (!button) return;
        const params = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams(window.location.search);
        for (const [key, value] of Array.from(params.entries())) if (!value) params.delete(key);
        params.set('source', 'alumni_directory');
        params.set('doc_type', button.dataset.alumniExport || 'csv');
        params.set('limit', 'all');
        const url = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview?' + params.toString();
        window.open(url, 'scholaraims_alumni_preview', 'noopener');
    });
})();
