/**
 * Admission Collect Fees interactions.
 * Keeps lookup and collection submissions inside the SPA without a page reload.
 */
(function () {
    'use strict';

    function moduleRoot() {
        return document.querySelector('[data-admission-collect-fees]');
    }

    function withAjax(url) {
        var parsed = new URL(url || 'admission_collect_fees.php', window.location.href);
        parsed.searchParams.set('ajax', '1');
        return parsed.toString();
    }

    function controllerEndpoint() {
        var root = moduleRoot();
        return root ? root.dataset.controllerEndpoint : '';
    }

    function setBusy(form, busy) {
        form.setAttribute('aria-busy', busy ? 'true' : 'false');
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
            button.disabled = busy;
        });
        var topLoader = document.getElementById('top-loader');
        if (topLoader) topLoader.classList.toggle('loading', busy);
    }

    function showError(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, 'danger');
        }
    }

    async function loadResult(redirect) {
        if (typeof window.loadModule === 'function') {
            await window.loadModule(redirect, null, true);
            return;
        }

        var redirectQuery = new URL(redirect, window.location.href).search;
        var response = await fetch(withAjax(controllerEndpoint() + redirectQuery), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        });
        if (!response.ok) throw new Error('Unable to refresh Collect Fees.');

        var html = await response.text();
        var parsed = new DOMParser().parseFromString(html, 'text/html');
        var nextRoot = parsed.querySelector('[data-admission-collect-fees]');
        var currentRoot = moduleRoot();
        if (!nextRoot || !currentRoot) throw new Error('Invalid Collect Fees response.');

        currentRoot.replaceWith(nextRoot);
        window.history.pushState({}, '', redirect);
        initializeModule();
    }

    async function submitForm(form) {
        if (form.getAttribute('aria-busy') === 'true') return;
        setBusy(form, true);

        try {
            var response = await fetch(withAjax(controllerEndpoint()), {
                method: (form.getAttribute('method') || 'POST').toUpperCase(),
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });
            var contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
                throw new Error('The fee service returned an invalid response. Please refresh and try again.');
            }
            var result = await response.json();
            if (!response.ok || result.status !== 'redirect' || !result.redirect) {
                throw new Error(result.message || 'The fee request could not be completed.');
            }
            await loadResult(result.redirect);
        } catch (error) {
            const action = form.elements.namedItem('action')?.value;
            showError(action === 'collect_invoice' || action === 'collect_admission_form_voucher'
                ? 'Payment not confirmed. Check the voucher and payment history before retrying.'
                : (error && error.message ? error.message : 'The fee request could not be completed.'));
            setBusy(form, false);
        }
    }

    function syncEmergencyReceivedAmount(form) {
        var receivedAmount = form.querySelector('#emergencyReceivedAmount');
        if (!receivedAmount) return;
        var total = Array.from(form.querySelectorAll('.js-emergency-target:checked')).reduce(function (sum, checkbox) {
            return sum + (Number(checkbox.dataset.availableAmount) || 0);
        }, 0);
        receivedAmount.value = total > 0 ? total.toFixed(2) : '';
    }

    function syncReferenceRequirement(method) {
        var form = method.closest('form');
        var reference = form ? form.querySelector('input[name="transaction_ref"]') : null;
        var required = form ? form.querySelector('[data-reference-required]') : null;
        if (!reference) return;
        var isRequired = method.value !== 'cash';
        reference.required = isRequired;
        if (required) required.classList.toggle('d-none', !isRequired);
    }

    function initializeModule() {
        var root = moduleRoot();
        if (!root) return;
        var emergencyForm = root.querySelector('#admissionEmergencyPaymentForm');
        if (emergencyForm) syncEmergencyReceivedAmount(emergencyForm);
        root.querySelectorAll('select[data-payment-method]').forEach(syncReferenceRequirement);
    }

    if (!window.__admissionCollectFeesBound) {
        window.__admissionCollectFeesBound = true;
        document.addEventListener('submit', function (event) {
            var form = event.target.closest('[data-admission-collect-fees] form[data-ajax-self]');
            if (!form) return;
            event.preventDefault();
            submitForm(form);
        });
        document.addEventListener('change', function (event) {
            if (event.target.matches('[data-admission-collect-fees] .js-emergency-target')) {
                var emergencyForm = event.target.closest('#admissionEmergencyPaymentForm');
                if (emergencyForm) syncEmergencyReceivedAmount(emergencyForm);
            }
            if (event.target.matches('[data-admission-collect-fees] select[data-payment-method]')) {
                syncReferenceRequirement(event.target);
            }
        });
        window.addEventListener('scholaraims:module-loaded', initializeModule);
    }

    initializeModule();
})();
