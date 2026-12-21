<?php if (!$isAjax): ?>
<script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js" nonce="<?= $e(CSP_NONCE) ?>"></script>
<?php require_once __DIR__.'/../../../includes/toast_notifications.php'; ?>
<?php endif; ?>
<script nonce="<?= $e(CSP_NONCE) ?>">
(() => {
    const form = document.querySelector('#sbteReportFilters, #sbteSummaryFilters');
    if (!form) return;
    const message = <?= json_encode($reportValidationError, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
    if (message) window.showToast(message + ' Showing the default filters.', 'danger');
    const from = form.elements.date_from;
    const to = form.elements.date_to;
    function validate() {
        const invalid = !!(from.value && to.value && from.value > to.value);
        to.classList.toggle('is-invalid', invalid);
        to.setAttribute('aria-invalid', String(invalid));
        return !invalid;
    }
    from.addEventListener('input', validate);
    to.addEventListener('input', validate);
    form.addEventListener('submit', event => {
        if (validate()) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        to.focus();
        window.showToast('Choose a Date To on or after Date From.', 'danger');
    }, true);
})();
</script>
