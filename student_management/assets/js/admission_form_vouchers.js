(function () {
  'use strict';

  function currentVoucherModule() {
    return window.currentModule || 'admission_form_vouchers.php';
  }

  function submitVoucherAction(form) {
    var data = new FormData(form);
    data.set('response_format', 'json');

    var action = form.getAttribute('action') || 'admission_form_vouchers.php';
    var url = action + (action.indexOf('?') === -1 ? '?ajax=1' : '&ajax=1');

    fetch(url, {
      method: 'POST',
      body: data,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (response) { return response.json(); })
      .then(function (result) {
        var ok = result && result.status === 'success';
        if (typeof window.showToast === 'function') {
          window.showToast((result && result.message) || (ok ? 'Voucher updated.' : 'Unable to update voucher.'), ok ? 'success' : 'danger');
        }
        if (ok && typeof window.loadModule === 'function') {
          window.loadModule(currentVoucherModule(), null, false);
        }
      })
      .catch(function () {
        if (typeof window.showToast === 'function') {
          window.showToast('Unable to update voucher. Please try again.', 'danger');
        }
      });
  }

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
      submitVoucherAction(form);
    };

    if (typeof window.smartConfirm === 'function') {
      window.smartConfirm(title, message, run);
    } else if (typeof window.showToast === 'function') {
      window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
    }
  }, true);

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('js-voucher-revert')) return;
    if (form.dataset.confirmed === '1') {
      delete form.dataset.confirmed;
      return;
    }

    event.preventDefault();
    event.stopPropagation();

    var voucherNo = form.dataset.voucherNo || '';
    var reason = form.querySelector('input[name="reason"]');
    if (!reason || reason.value.trim() === '') {
      if (typeof window.showToast === 'function') window.showToast('Reason is required before reverting a paid voucher.', 'warning');
      return;
    }

    var run = function (typedValue) {
      if ((typedValue || '').trim() !== voucherNo) {
        if (typeof window.showToast === 'function') window.showToast('Voucher number confirmation did not match.', 'danger');
        return;
      }
      var confirmInput = form.querySelector('input[name="confirm_voucher_no"]');
      if (confirmInput) confirmInput.value = voucherNo;
      submitVoucherAction(form);
    };

    if (typeof window.smartPrompt === 'function') {
      window.smartPrompt('Revert Paid Voucher', 'Type ' + voucherNo + ' to revert this paid voucher to unpaid.', '', run);
    } else if (typeof window.showToast === 'function') {
      window.showToast('Input dialog is unavailable. Please refresh and try again.', 'danger');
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
