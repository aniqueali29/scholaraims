(function() {
    if (window.matchMedia('(min-width: 992px)').matches && localStorage.getItem('sidebar_collapsed') === 'true') {
        document.body.classList.add('sidebar-icon-only');
    }
})();
