<?php
/**
 * Student ID Card Print Scripts Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<script nonce="<?= CSP_NONCE ?>">
window.addEventListener('load', () => {
    // Check if images are loaded or failed
    document.querySelectorAll('img').forEach(img => {
        if (!img.complete || !img.naturalWidth) {
            img.classList.add('is-hidden');
            if (img.nextElementSibling) img.nextElementSibling.classList.remove('qr-fallback-icon', 'is-hidden');
        }
    });
});
document.addEventListener('error', function(e) {
    if (e.target && e.target.tagName === 'IMG' && e.target.classList.contains('js-qr-img')) {
        e.target.classList.add('is-hidden');
        if (e.target.nextElementSibling) e.target.nextElementSibling.classList.remove('qr-fallback-icon', 'is-hidden');
    }
}, true);
document.getElementById('btnPrintIdCards')?.addEventListener('click', () => window.print());
</script>
