<!-- Global Compose SMS Modal -->
<div class="search-modal-overlay" id="composeSmsOverlay">
  <div class="search-modal sa-compose-modal mx-3 mx-sm-auto">
    <div class="px-3 px-sm-4 py-3 d-flex align-items-center justify-content-between border-bottom sa-compose-header">
      <div class="d-flex align-items-center gap-2">
        <i class="ti ti-message-2-share sa-compose-icon"></i>
        <h6 class="m-0 fw-700 sa-compose-title">Messenger</h6>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="kbd-hint js-close-compose-sms sa-compose-esc">ESC</span>
      </div>
    </div>

    <div class="p-3 p-sm-4 sa-compose-body pb-4">
      <!-- Recipient Input -->
      <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <label class="small fw-700 text-slate-500 text-uppercase sa-compose-label">Recipient</label>
          <span id="selectedRecipientTag" class="badge rounded-pill bg-indigo-50 text-indigo-600 px-2 py-1 d-none sa-compose-tag">Student Linked</span>
        </div>
        <div class="position-relative sa-recipient-search-wrap">
          <input type="text" id="smsStudentSearch" class="form-control-saas"
            placeholder="Search student or type name..." autocomplete="off">
          <i class="ti ti-search position-absolute sa-compose-search-icon"></i>
          <div id="smsSearchSuggestions" class="sms-suggestions-container-saas"></div>
        </div>
      </div>

      <div class="row g-3 mb-3 mb-sm-4">
        <div class="col-12 col-sm-7">
          <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Phone Number</label>
          <div class="iti-container-saas">
            <input type="tel" id="smsPhoneInput" class="form-control-saas w-100">
          </div>
        </div>
        <div class="col-12 col-sm-5">
          <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Channel</label>
          <select id="smsMessagingMode" class="form-select-saas w-100">
            <option value="sms">SMS Text</option>
            <option value="whatsapp">WhatsApp</option>
            <option value="email">Email</option>
          </select>
        </div>
        <input type="hidden" id="smsStudentId" value="">
      </div>

      <!-- Email Specific Field: Subject -->
      <div id="emailSubjectContainer" class="mb-4 d-none">
        <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Email Subject</label>
        <input type="text" id="emailSubjectInput" class="form-control-saas" placeholder="Enter email subject...">
      </div>

      <!-- Alternate Contact Info (For Email) -->
      <div id="emailAddressContainer" class="mb-4 d-none">
        <label class="small fw-700 text-slate-500 text-uppercase mb-2 d-block sa-compose-label">Email Address</label>
        <input type="email" id="emailAddressInput" class="form-control-saas" placeholder="example@email.com">
      </div>

      <div class="mb-4">
        <div class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-start align-items-sm-center mb-2 gap-2">
          <label class="small fw-700 text-slate-500 text-uppercase sa-compose-label mb-0">Message Content</label>
          <div class="d-flex flex-wrap gap-1" id="dynamicTagsHelper">
            <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Student Name]"
              title="Insert student name">Name</button>
            <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Student Class/Year]"
              title="Insert class/year">Class</button>
            <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Roll No]"
              title="Insert roll number">Roll</button>
            <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Time]" title="Insert current time">Time</button>
            <button class="tag-helper-btn js-insert-sms-tag" data-tag="[Date]" title="Insert current date">Date</button>
          </div>
        </div>
        <div class="position-relative">
          <textarea id="smsMessageContent" class="form-control-saas sa-no-resize" rows="4" placeholder="Type your message here..."></textarea>
          <div class="char-count-saas" id="charCount">0 characters</div>
        </div>
      </div>

      <button class="btn-primary-saas w-100" id="sendSmsBtn">
        <span>Send Message Now</span>
        <i class="ti ti-send sa-send-icon"></i>
      </button>
      <div class="mt-3 text-center d-flex align-items-center justify-content-center gap-1 opacity-50 sa-compose-footnote">
        <i class="ti ti-lock"></i>
        End-to-End Audit Trail Enabled
      </div>
    </div>
  </div>
</div>
