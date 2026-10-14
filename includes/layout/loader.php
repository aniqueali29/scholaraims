<!-- Page Loader -->
<div id="page-loader" class="loader-wrapper">
    <div class="loader-content">
        <div class="loader-circle circle-1"></div>
        <div class="loader-circle circle-2"></div>
        <div class="loader-brand"></div>
    </div>
</div>

<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
    window.addEventListener('load', function() {
        const loader = document.getElementById('page-loader');
        if (loader && !window.MANUAL_LOADER_HIDE) {
            // Minimal delay to ensure smooth transition even on fast loads
            setTimeout(function() {
                loader.classList.add('hidden');
                // Remove from DOM after transition to free resources
                setTimeout(function() {
                    loader.remove();
                }, 500);
            }, 300);
        }
    });
</script>
