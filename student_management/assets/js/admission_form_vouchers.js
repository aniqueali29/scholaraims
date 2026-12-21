(function () {
  'use strict';

  function syncRecoveredPaymentFields(form) {
    var state = form.querySelector('.js-recover-payment-state');
    if (!state) return;
    var mode = form.querySelector('.js-recovery-mode');
    var databaseRestore = mode && mode.value === 'database_restore_paid';
    var unverifiedOption = state.querySelector('option[value="unverified"]');
    if (unverifiedOption) unverifiedOption.disabled = databaseRestore;
    if (databaseRestore) state.value = 'paid';
    var help = form.querySelector('.js-recovery-mode-help');
    if (help) {
      help.textContent = databaseRestore
        ? 'This reconstructs one verified paid voucher, posts accounting once, and restores admission eligibility.'
        : 'Ordinary recovery remains locked and requires the original create/delete audit.';
    }
    var evidence = form.querySelector('.js-recover-payment-evidence');
    if (!evidence) return;
    var paid = state.value === 'paid';
    evidence.classList.toggle('d-none', !paid);
    evidence.querySelectorAll('input, select, textarea').forEach(function (field) {
      field.disabled = !paid;
      field.required = paid;
    });
  }

  if (!window.__recoveredPaymentFormsInitialized) {
    window.__recoveredPaymentFormsInitialized = true;
    document.addEventListener('change', function (event) {
      if (!event.target.matches('.js-recover-payment-state, .js-recovery-mode')) return;
      syncRecoveredPaymentFields(event.target.closest('form'));
    });
    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (!form || !form.classList || !form.classList.contains('js-recovered-payment-form')) return;
      if (event.defaultPrevented) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      syncRecoveredPaymentFields(form);
      if (!form.reportValidity()) return;
      submitVoucherAction(form);
    }, true);
  }

  if (window.__admissionFormVouchersInitialized) return;
  window.__admissionFormVouchersInitialized = true;

  function currentVoucherModule() {
    return window.currentModule || 'admission_form_vouchers.php';
  }

  function initIssueVoucherPhone() {
    var input = document.getElementById('issueVoucherPhone');
    var form = document.getElementById('issueFormVoucherForm');
    if (!input || !form || typeof window.intlTelInput !== 'function') return;

    var existing = window.intlTelInputGlobals && window.intlTelInputGlobals.getInstance(input);
    if (existing) return;

    var phone = window.intlTelInput(input, {
      separateDialCode: true,
      initialCountry: 'pk',
      preferredCountries: ['pk', 'us', 'ae', 'gb'],
      utilsScript: 'assets/vendors/intl-tel-input/js/utils.js'
    });
    input.classList.add('iti-input-active');

    function validatePhone() {
      var hasValue = input.value.trim() !== '';
      input.classList.toggle('is-valid', hasValue && phone.isValidNumber() === true);
      input.classList.toggle('is-invalid', hasValue && phone.isValidNumber() === false);
    }

    input.addEventListener('keyup', validatePhone);
    input.addEventListener('change', validatePhone);
    input.addEventListener('countrychange', validatePhone);
    input.addEventListener('blur', function () {
      if (phone.isValidNumber()) input.value = phone.getNumber();
      validatePhone();
    });
    form.addEventListener('submit', function () {
      if (phone.isValidNumber()) input.value = phone.getNumber();
    });
  }

  function submitVoucherAction(form) {
    var inlineError = form.querySelector('.js-recovered-form-error');
    if (inlineError) {
      inlineError.textContent = '';
      inlineError.classList.add('d-none');
    }
    var submitButton = form.querySelector('button[type="submit"]');
    if (submitButton && submitButton.disabled) return;
    var submitButtonHtml = submitButton ? submitButton.innerHTML : '';
    if (submitButton) {
      submitButton.disabled = true;
      submitButton.setAttribute('aria-busy', 'true');
      submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span><span>Processing...</span>';
    }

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
        if (!ok && inlineError) {
          inlineError.textContent = (result && result.message) || 'Unable to update voucher.';
          inlineError.classList.remove('d-none');
        }
        if (typeof window.showToast === 'function') {
          window.showToast((result && result.message) || (ok ? 'Voucher updated.' : 'Unable to update voucher.'), ok ? 'success' : 'danger');
        }
        if (ok && window.bootstrap) {
          var modal = form.closest('.modal');
          if (modal) window.bootstrap.Modal.getInstance(modal)?.hide();
        }
        if (ok && typeof window.loadModule === 'function') {
          window.loadModule(currentVoucherModule(), null, false);
        }
      })
      .catch(function () {
        if (inlineError) {
          inlineError.textContent = 'Unable to submit this form. Please try again.';
          inlineError.classList.remove('d-none');
        }
        if (typeof window.showToast === 'function') {
          window.showToast('Unable to update voucher. Please try again.', 'danger');
        }
      })
      .finally(function () {
        if (submitButton) {
          submitButton.disabled = false;
          submitButton.removeAttribute('aria-busy');
          submitButton.innerHTML = submitButtonHtml;
        }
      });
  }

  function provisionalModal() {
    return document.getElementById('provisionalAdmissionModal');
  }

  function provisionalModalBody() {
    var modal = provisionalModal();
    return modal && modal.querySelector('[data-provisional-modal-body]');
  }

  function renderProvisionalModal(html) {
    var body = provisionalModalBody();
    if (!body) return;
    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
    else if (window.SASkeleton) window.SASkeleton.hide(body);
    body.innerHTML = html;
    if (typeof window.initProvisionalAdmission === 'function') {
      window.initProvisionalAdmission(body);
    }

    var result = body.querySelector('[data-provisional-admission]');
    if (result && result.dataset.resultStatus === 'error') {
      var error = result.querySelector('.alert-danger');
      if (error && typeof window.showToast === 'function') {
        window.showToast(error.textContent.trim(), 'danger');
        error.remove();
      }
    }
    if (result && result.dataset.resultStatus === 'success') {
      provisionalModal().dataset.shouldRefresh = '1';
      var message = result.querySelector('.alert-success');
      if (message && typeof window.showToast === 'function') {
        window.showToast(message.textContent.trim(), 'success');
      }
    }
  }

  function loadProvisionalModal(voucherRef) {
    var modal = provisionalModal();
    var body = provisionalModalBody();
    if (!modal || !body || !window.bootstrap) return;

    modal.dataset.shouldRefresh = '0';
    if (window.SAOperationalLoaders) {
      window.SAOperationalLoaders.showProvisionalAdmissionDetails(body);
    } else if (window.SASkeleton) {
      window.SASkeleton.replace(body, 'form', 'Loading provisional admission details');
    }
    window.bootstrap.Modal.getOrCreateInstance(modal).show();

    fetch('provisional_admission.php?ajax=1&modal=1&voucher_ref=' + encodeURIComponent(voucherRef), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (response) {
        if (!response.ok) throw new Error('Unable to load provisional admission.');
        return response.text();
      })
      .then(renderProvisionalModal)
      .catch(function () {
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
        else if (window.SASkeleton) window.SASkeleton.hide(body);
        body.innerHTML = '<div class="alert alert-danger mb-0">Unable to load provisional admission. Please close this window and try again.</div>';
      });
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || form.id !== 'issueFormVoucherForm') return;
    event.preventDefault();
    event.stopPropagation();
    if (!form.reportValidity()) return;
    submitVoucherAction(form);
  }, true);

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('js-voucher-confirm')) return;
    if (form.dataset.confirmed === '1') {
      delete form.dataset.confirmed;
      return;
    }

    event.preventDefault();
    event.stopPropagation();
    if (!form.reportValidity()) return;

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
    if (!form || !form.classList || !form.classList.contains('js-voucher-reissue')) return;
    event.preventDefault();
    event.stopPropagation();
    if (!form.reportValidity()) return;
    submitVoucherAction(form);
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
    var reconcileButton = event.target.closest('.js-reconcile-recovered');
    if (reconcileButton) {
      var reconcileModal = document.getElementById('reconcileRecoveredPaymentModal');
      if (!reconcileModal) return;
      reconcileModal.querySelector('form').reset();
      reconcileModal.querySelector('#reconcileRecoveredPaymentId').value = reconcileButton.dataset.id || '';
      reconcileModal.querySelector('#reconcileRecoveredPaymentSummary').textContent =
        (reconcileButton.dataset.voucher || '') + ' · Original printed amount Rs. ' + (reconcileButton.dataset.amount || '');
      return;
    }
    var correctionButton = event.target.closest('.js-open-candidate-name-correction');
    if (correctionButton) {
      event.preventDefault();
      var correctionModal = document.getElementById('candidateNameCorrectionModal');
      if (!correctionModal || !window.bootstrap) return;
      correctionModal.querySelector('#candidateNameCorrectionId').value = correctionButton.dataset.id || '';
      correctionModal.querySelector('#candidateNameCorrectionSummary').textContent =
        (correctionButton.dataset.voucherNo || '') + ' · Name on paid form: ' + (correctionButton.dataset.candidate || '');
      correctionModal.querySelector('#candidateNameCorrectionValue').value = correctionButton.dataset.candidate || '';
      correctionModal.querySelector('#candidateNameCorrectionDocument').value = '';
      correctionModal.querySelector('#candidateNameCorrectionReason').value = '';
      window.bootstrap.Modal.getOrCreateInstance(correctionModal).show();
      return;
    }
    var restoreButton = event.target.closest('.js-open-admission-restore');
    if (restoreButton) {
      event.preventDefault();
      var restoreModal = document.getElementById('expiredAdmissionRestoreModal');
      if (!restoreModal || !window.bootstrap) return;
      document.getElementById('expiredAdmissionRestoreId').value = restoreButton.dataset.id || '';
      document.getElementById('expiredAdmissionRestoreSummary').textContent =
        (restoreButton.dataset.candidate || 'Candidate') + ' · ' + (restoreButton.dataset.voucherNo || '');
      document.getElementById('expiredAdmissionRestoreReason').value = '';
      window.bootstrap.Modal.getOrCreateInstance(restoreModal).show();
      return;
    }
    var reissueButton = event.target.closest('.js-open-voucher-reissue');
    if (reissueButton) {
      event.preventDefault();
      var modalElement = document.getElementById('admissionVoucherReissueModal');
      if (!modalElement || !window.bootstrap) return;
      var currentDue = reissueButton.dataset.dueDate || new Date().toISOString().slice(0, 10);
      var minimum = new Date(currentDue + 'T00:00:00');
      minimum.setDate(minimum.getDate() + 1);
      var today = new Date();
      today.setHours(0, 0, 0, 0);
      if (minimum < today) minimum.setTime(today.getTime());
      var minDate = minimum.getFullYear() + '-' + String(minimum.getMonth() + 1).padStart(2, '0') + '-' + String(minimum.getDate()).padStart(2, '0');
      document.getElementById('admissionVoucherReissueId').value = reissueButton.dataset.id || '';
      document.getElementById('admissionVoucherReissueSummary').textContent = (reissueButton.dataset.candidate || 'Candidate') + ' · ' + (reissueButton.dataset.voucherNo || '');
      var dueInput = document.getElementById('admissionVoucherReissueDueDate');
      dueInput.min = minDate;
      dueInput.value = minDate;
      document.getElementById('admissionVoucherReissueReason').value = '';
      window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
      return;
    }

    var provisionalButton = event.target.closest('.js-open-provisional-modal');
    if (provisionalButton) {
      event.preventDefault();
      loadProvisionalModal(provisionalButton.dataset.voucherRef || '');
      return;
    }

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

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('js-provisional-admission-form')) return;

    event.preventDefault();
    event.stopPropagation();

    var submitButton = form.querySelector('button[type="submit"]');
    var submitButtonHtml = submitButton ? submitButton.innerHTML : '';
    if (submitButton) {
      submitButton.style.minWidth = submitButton.offsetWidth + 'px';
      submitButton.disabled = true;
      submitButton.setAttribute('aria-busy', 'true');
      submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span><span>Processing...</span>';
    }
    var data = new FormData(form);
    fetch('provisional_admission.php?ajax=1&modal=1', {
      method: 'POST',
      body: data,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (response) {
        if (!response.ok) throw new Error('Unable to save provisional admission.');
        return response.text();
      })
      .then(renderProvisionalModal)
      .catch(function () {
        if (submitButton) {
          submitButton.disabled = false;
          submitButton.removeAttribute('aria-busy');
          submitButton.style.minWidth = '';
          submitButton.innerHTML = submitButtonHtml;
        }
        if (typeof window.showToast === 'function') {
          window.showToast('Unable to save provisional admission. Please try again.', 'danger');
        }
      });
  }, true);

  initIssueVoucherPhone();
  document.addEventListener('shown.bs.modal', function (event) {
    if (event.target && event.target.id === 'issueFormVoucherModal') initIssueVoucherPhone();
  });

  document.addEventListener('hidden.bs.modal', function (event) {
    if (!event.target || event.target.id !== 'provisionalAdmissionModal') return;
    var body = provisionalModalBody();
    if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(body);
    else if (window.SASkeleton) window.SASkeleton.hide(body);
    if (event.target.dataset.shouldRefresh === '1' && typeof window.loadModule === 'function') {
      window.loadModule(currentVoucherModule(), null, false);
    }
  });
})();
