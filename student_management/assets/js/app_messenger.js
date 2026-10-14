/**
 * ScholarAIMS Messenger & Multi-Channel SMS Compose Controller
 * Handles SMS/WhatsApp/Email modal, dynamic merge tags, student auto-complete, and queue triggering.
 */
(function () {
  // Teardown previous listeners for Messenger
  $(document).off('.appMessenger');

  let smsIti = null;
  let intlTelInputPromise = null;
  let recipientSearchRequest = null;
  let composeRequestKey = '';

  function appUrl(path) {
    return window.SAUrls ? window.SAUrls.appPath(path) : '../' + String(path || '').replace(/^\/+/, '');
  }

  function escapeHtml(text) {
    return String(text ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function notify(message, type = 'error') {
    if (typeof window.showToast === 'function') window.showToast(message, type);
  }

  function loadIntlTelInput() {
    if (window.intlTelInput) return Promise.resolve();
    if (intlTelInputPromise) return intlTelInputPromise;

    intlTelInputPromise = new Promise((resolve, reject) => {
      if (!document.querySelector('link[href*="intlTelInput.css"]')) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = appUrl('student_management/assets/vendors/intl-tel-input/css/intlTelInput.css');
        document.head.appendChild(link);
      }

      const script = document.createElement('script');
      const nonceTag = document.querySelector('script[nonce]');
      if (nonceTag && nonceTag.nonce) {
        script.nonce = nonceTag.nonce;
      }
      script.src = appUrl('student_management/assets/vendors/intl-tel-input/js/intlTelInput.min.js');
      script.onload = resolve;
      script.onerror = reject;
      document.head.appendChild(script);
    });

    return intlTelInputPromise;
  }

  function initIntlTelInput() {
    return loadIntlTelInput().then(() => {
      if (!smsIti) {
      const input = document.querySelector("#smsPhoneInput");
      if (input && window.intlTelInput) {
        smsIti = window.intlTelInput(input, {
          separateDialCode: true,
          preferredCountries: ["pk", "ae", "sa", "us"],
          utilsScript: appUrl('student_management/assets/vendors/intl-tel-input/js/utils.js')
        });
      }
      }
      return smsIti;
    });
  }

  function openComposeSmsModal() {
    composeRequestKey = (window.crypto && typeof window.crypto.randomUUID === 'function')
      ? window.crypto.randomUUID()
      : Date.now().toString(36) + Math.random().toString(36).slice(2);
    const overlay = $('#composeSmsOverlay');
    overlay.addClass('is-open');

    // Context Discovery: Look for current student details in the DOM
    const context = document.querySelector('#messenger-context');
    if (context) {
      const name = context.getAttribute('data-name');
      const phone = context.getAttribute('data-phone');
      const sid = context.getAttribute('data-student-id');

      $('#smsStudentSearch').val(name);
      $('#smsStudentId').val(sid);
      $('#selectedRecipientTag').removeClass('d-none');
      initIntlTelInput().then(() => {
        if (smsIti && phone) smsIti.setNumber(phone);
        else $('#smsPhoneInput').val(phone || '');
      });
    } else {
      $('#smsStudentSearch').val('');
      $('#smsPhoneInput').val('');
      $('#smsStudentId').val('');
      $('#selectedRecipientTag').addClass('d-none');
      initIntlTelInput().then(() => {
        if (smsIti) smsIti.setNumber('');
      });
    }

    $('#smsMessageContent').val('').focus();
    $('#emailSubjectInput').val('New Notification from ScholarAIMS');
    $('#emailAddressInput').val('');
    $('#charCount').text('0 characters');
    $('#smsSearchSuggestions').hide();
    $('body').addClass('sa-scroll-locked');
    toggleMessengerFields(); // Reset field visibility
  }

  function toggleMessengerFields() {
    const mode = $('#smsMessagingMode').val();
    if (mode === 'email') {
      $('#emailSubjectContainer').removeClass('d-none');
      $('#emailAddressContainer').removeClass('d-none');
      // Hide phone row if email is pure
      $('#smsPhoneInput').closest('.col-7').addClass('d-none');
    } else {
      $('#emailSubjectContainer').addClass('d-none');
      $('#emailAddressContainer').addClass('d-none');
      $('#smsPhoneInput').closest('.col-7').removeClass('d-none');
    }
  }

  function insertSmsTag(tag) {
    const textarea = document.getElementById('smsMessageContent');
    if (!textarea) return;
    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const text = textarea.value;
    const before = text.substring(0, start);
    const after = text.substring(end, text.length);
    textarea.value = (before + tag + after);
    textarea.selectionStart = textarea.selectionEnd = start + tag.length;
    textarea.focus();

    // Trigger character count calculation manually
    $('#smsMessageContent').trigger('input');
  }

  function closeComposeSmsModal() {
    $('#composeSmsOverlay').removeClass('is-open');
    $('body').removeClass('sa-scroll-locked');
  }

  function selectSmsRecipient(name, phone, id, email = '') {
    $('#smsStudentSearch').val(name);
    initIntlTelInput().then(() => {
      if (smsIti && phone) smsIti.setNumber(phone);
      else $('#smsPhoneInput').val(phone);
    });
    $('#smsStudentId').val(id);
    $('#emailAddressInput').val(email);
    $('#smsSearchSuggestions').hide();
  }

  function sendCustomSms() {
    initIntlTelInput().finally(() => sendCustomSmsReady());
  }

  function sendCustomSmsReady() {
    const phone = smsIti ? smsIti.getNumber() : $('#smsPhoneInput').val();
    const msg = $('#smsMessageContent').val();
    const mode = $('#smsMessagingMode').val();
    const sid = $('#smsStudentId').val();
    const email = $('#emailAddressInput').val();
    const subject = $('#emailSubjectInput').val();

    if (mode !== 'email') {
      if (!phone || !msg) {
        notify('Please provide a recipient phone and message content', 'warning');
        return;
      }
    } else {
      if (!email || !msg || !subject) {
        notify('Please provide email address, subject and message content', 'warning');
        return;
      }
    }

    const btn = $('#sendSmsBtn');
    btn.prop('disabled', true).html('SENDING... <i class="ti ti-loader-2 icon-spin ms-1"></i>');

    const csrfToken = window.currentCsrfToken || (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '');

    $.ajax({
      url: appUrl('api/send_custom_sms.php'),
      type: 'POST',
      data: {
        phone: phone,
        message: msg,
        mode: mode,
        student_id: sid,
        email: email,
        subject: subject,
        idempotency_key: composeRequestKey,
        csrf_token: csrfToken
      },
      dataType: 'json',
      success: function (res) {
        btn.prop('disabled', false).html('<span>Send Message Now</span><i class="ti ti-send sa-send-icon"></i>');
        if (res && res.status === 'success') {
          if (typeof window.showToast === 'function') {
            window.showToast('Success! Message queued for delivery.', 'success');
          }
          closeComposeSmsModal();
          composeRequestKey = '';
        } else {
          const errMsg = (res && res.message) ? res.message : 'Unable to send message';
          notify(errMsg, 'error');
        }
      },
      error: function (xhr) {
        btn.prop('disabled', false).html('<span>Send Message Now</span><i class="ti ti-send sa-send-icon"></i>');
        const errMsg = xhr && xhr.responseJSON && xhr.responseJSON.message
          ? xhr.responseJSON.message
          : 'System Error: Unable to reach messaging server';
        notify(errMsg, 'error');
      }
    });
  }

  // Expose global methods
  window.openComposeSmsModal = openComposeSmsModal;
  window.closeComposeSmsModal = closeComposeSmsModal;
  window.insertSmsTag = insertSmsTag;
  window.selectSmsRecipient = selectSmsRecipient;
  window.sendCustomSms = sendCustomSms;

  // Handle student search in SMS modal
  $(document).on('keydown.appMessenger', '#smsStudentSearch', function (e) {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const val = $(this).val().trim();
    const suggestions = $('#smsSearchSuggestions');
    if (recipientSearchRequest) recipientSearchRequest.abort();
    if (val.length < 2) { suggestions.empty().hide(); return; }

    recipientSearchRequest = $.ajax({
      url: appUrl('api/global_search.php'),
      method: 'GET',
      data: { q: val },
      dataType: 'json'
    }).done(function (res) {
      if (!Array.isArray(res)) {
        suggestions.html('<div class="p-2 text-muted small">Unable to load recipients.</div>').show();
        return;
      }

      const students = res.filter(i => i.type === 'student');
      if (students.length === 0) {
        suggestions.html('<div class="p-2 text-muted small">No matching students found.</div>').show();
        return;
      }

      let html = '';

      students.forEach(s => {
        const phone = s.phone || (s.meta && s.meta.match(/📞\s*([0-9+]+)/) ? s.meta.match(/📞\s*([0-9+]+)/)[1] : '');
        const email = s.email || (s.meta && s.meta.match(/📧\s*([^\s|<]+)/) ? s.meta.match(/📧\s*([^\s|<]+)/)[1] : '');
        const id = s.student_id || s.id || (s.url && s.url.match(/student_id=(\d+)/) ? s.url.match(/student_id=(\d+)/)[1] : '');

        html += `
          <div class="p-2 border-bottom cursor-pointer hover-bg-light js-select-sms-recipient sa-clickable" data-name="${escapeHtml(s.title)}" data-phone="${escapeHtml(phone)}" data-id="${escapeHtml(id)}" data-email="${escapeHtml(email)}">
              <div class="fw-bold small">${escapeHtml(s.title)}</div>
              <div class="text-muted sa-suggestion-meta">${escapeHtml(s.meta || '')}</div>
          </div>
        `;
      });
      suggestions.html(html).show();
    }).fail(function (_xhr, status) {
      if (status !== 'abort') {
        suggestions.html('<div class="p-2 text-danger small">Recipient search failed.</div>').show();
      }
    }).always(function () {
      recipientSearchRequest = null;
    });
  });

  // Character counter
  $(document).on('input.appMessenger', '#smsMessageContent', function () {
    $('#charCount').text($(this).val().length + ' characters');
  });

  // Modal delegation
  $(document).on('click.appMessenger', '#composeSmsOverlay', function (e) {
    if (e.target === this) {
      closeComposeSmsModal();
      return;
    }

    if (e.target.closest('.js-close-compose-sms')) {
      closeComposeSmsModal();
      return;
    }

    const tagBtn = e.target.closest('.js-insert-sms-tag');
    if (tagBtn) {
      insertSmsTag(tagBtn.dataset.tag);
      return;
    }

    const recipient = e.target.closest('.js-select-sms-recipient');
    if (recipient) {
      selectSmsRecipient(recipient.dataset.name, recipient.dataset.phone, recipient.dataset.id, recipient.dataset.email);
    }
  });

  $(document).on('change.appMessenger', '#smsMessagingMode', toggleMessengerFields);
  $(document).on('click.appMessenger', '#sendSmsBtn', sendCustomSms);

  // Escape key handler
  $(document).on('keydown.appMessenger', function (e) {
    if (e.key === 'Escape' && $('#composeSmsOverlay').is(':visible')) {
      closeComposeSmsModal();
    }
  });
})();
