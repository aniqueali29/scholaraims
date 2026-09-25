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

  document.addEventListener('click', function (event) {
    var clearBtn = event.target.closest('.btn-search-clear');
    if (!clearBtn) return;

    var wrapper = clearBtn.parentElement;
    var input = wrapper && wrapper.querySelector('input[name="q"].search-input-clearable');
    var form = input && input.closest('form');
    if (!form || !form.action || form.action.indexOf('admission_form_vouchers.php') === -1) return;

    window.setTimeout(function () {
      if (input.value === '') {
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          form.submit();
        }
      }
    }, 0);
  }, true);
})();
