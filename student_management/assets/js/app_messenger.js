/**
 * ScholarAIMS Messenger & Multi-Channel SMS Compose Controller
 * Handles SMS/WhatsApp/Email modal, dynamic merge tags, student auto-complete, and queue triggering.
 */
(function () {
  let smsIti = null;

  function escapeHtml(text) {
    return String(text ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function initIntlTelInput() {
    if (!smsIti) {
      const input = document.querySelector("#smsPhoneInput");
      if (input && window.intlTelInput) {
        smsIti = window.intlTelInput(input, {
          separateDialCode: true,
          preferredCountries: ["pk", "ae", "sa", "us"],
          utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js"
        });
      }
    }
  }

  function openComposeSmsModal() {
    const overlay = $('#composeSmsOverlay');
    overlay.addClass('is-open');

    initIntlTelInput();

    // Context Discovery: Look for current student details in the DOM
    const context = document.querySelector('#messenger-context');
    if (context) {
      const name = context.getAttribute('data-name');
      const phone = context.getAttribute('data-phone');
      const sid = context.getAttribute('data-student-id');

      $('#smsStudentSearch').val(name);
      if (smsIti && phone) smsIti.setNumber(phone);
      else $('#smsPhoneInput').val(phone || '');
      $('#smsStudentId').val(sid);
      $('#selectedRecipientTag').removeClass('d-none');
    } else {
      $('#smsStudentSearch').val('');
      $('#smsPhoneInput').val('');
      if (smsIti) smsIti.setNumber('');
      $('#smsStudentId').val('');
      $('#selectedRecipientTag').addClass('d-none');
    }

    $('#smsMessageContent').val('').focus();
    $('#emailSubjectInput').val('New Notification from ScholarAims');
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
    initIntlTelInput();
    if (smsIti && phone) {
      smsIti.setNumber(phone);
    } else {
      $('#smsPhoneInput').val(phone);
    }
    $('#smsStudentId').val(id);
    $('#emailAddressInput').val(email);
    $('#smsSearchSuggestions').hide();
  }

  function sendCustomSms() {
    initIntlTelInput();
    const phone = smsIti ? smsIti.getNumber() : $('#smsPhoneInput').val();
    const msg = $('#smsMessageContent').val();
    const mode = $('#smsMessagingMode').val();
    const sid = $('#smsStudentId').val();
    const email = $('#emailAddressInput').val();
    const subject = $('#emailSubjectInput').val();

    if (mode !== 'email') {
      if (!phone || !msg) {
        if (typeof window.showToast === 'function') {
          window.showToast('Please provide a recipient phone and message content', 'warning');
        } else {
          alert('Please provide a recipient phone and message content');
        }
        return;
      }
    } else {
      if (!email || !msg || !subject) {
        if (typeof window.showToast === 'function') {
          window.showToast('Please provide email address, subject and message content', 'warning');
        } else {
          alert('Please provide email address, subject and message content');
        }
        return;
      }
    }

    const btn = $('#sendSmsBtn');
    btn.prop('disabled', true).html('SENDING... <i class="ti ti-loader-2 icon-spin ms-1"></i>');

    const csrfToken = window.currentCsrfToken || (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '');

    $.ajax({
      url: '../api/send_custom_sms.php',
      type: 'POST',
      data: {
        phone: phone,
        message: msg,
        mode: mode,
        student_id: sid,
        email: email,
        subject: subject,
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
          if (typeof window.processSMSQueue === 'function') {
            window.processSMSQueue(true); // Force process immediately
          }
        } else {
          const errMsg = (res && res.message) ? res.message : 'Unable to send message';
          if (typeof window.showToast === 'function') {
            window.showToast(errMsg, 'error');
          } else {
            alert(errMsg);
          }
        }
      },
      error: function () {
        btn.prop('disabled', false).html('<span>Send Message Now</span><i class="ti ti-send sa-send-icon"></i>');
        if (typeof window.showToast === 'function') {
          window.showToast('System Error: Unable to reach messaging server', 'error');
        } else {
          alert('System Error: Unable to reach messaging server');
        }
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
  $(document).on('input', '#smsStudentSearch', function () {
    const val = $(this).val();
    if (val.length < 2) { $('#smsSearchSuggestions').hide(); return; }

    $.get('../api/global_search.php', { q: val }, function (res) {
      let html = '';
      if (!Array.isArray(res)) { $('#smsSearchSuggestions').hide(); return; }
      const students = res.filter(i => i.type === 'student');
      if (students.length === 0) { $('#smsSearchSuggestions').hide(); return; }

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
      $('#smsSearchSuggestions').html(html).show();
    });
  });

  // Character counter
  $(document).on('input', '#smsMessageContent', function () {
    $('#charCount').text($(this).val().length + ' characters');
  });

  // Modal delegation
  $(document).on('click', '#composeSmsOverlay', function (e) {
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

  $(document).on('change', '#smsMessagingMode', toggleMessengerFields);
  $(document).on('click', '#sendSmsBtn', sendCustomSms);

  // Escape key handler
  $(document).on('keydown', function (e) {
    if (e.key === 'Escape' && $('#composeSmsOverlay').is(':visible')) {
      closeComposeSmsModal();
    }
  });
})();
