(function() {
    const savedTheme = localStorage.getItem('scholaraims_theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
})();
