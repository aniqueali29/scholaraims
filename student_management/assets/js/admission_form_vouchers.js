(function () {
  'use strict';

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('js-voucher-confirm')) return;
    if (form.dataset.confirmed === '1') {
      delete form.dataset.confirmed;
      return;
    }

    event.preventDefault();
    event.stopPropagation();

    var title = form.dataset.confirmTitle || 'Confirm Action';
    var message = form.dataset.confirmMessage || 'Are you sure you want to continue?';
    var run = function () {
      form.dataset.confirmed = '1';
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    };

    if (typeof window.smartConfirm === 'function') {
      window.smartConfirm(title, message, run);
    } else if (typeof window.showToast === 'function') {
      window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
    }
  }, true);
})();
