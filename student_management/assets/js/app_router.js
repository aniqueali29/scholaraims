/**
 * ScholarAIMS Single Page Application (SPA) Router Engine
 * Handles dynamic module fetching, history push/pop state, CSRF synchronization, and form submission interception.
 */
(function () {
  const config = window.appRouterConfig || {};
  const loginUrl = config.loginUrl || '../auth/login.php';

  var currentModule = config.initialModule || 'dashboard_home.php';
  window.currentModule = currentModule;
  var activeModuleRequest = null;
  var moduleRequestSerial = 0;
  let routerPosition = window.history.state?.routerPosition ?? 0;
  let policyReturn = null;
  let entryIndex = window.navigation?.currentEntry?.index;
  var forbiddenModules = new Set();

  if (typeof window.currentCsrfToken === 'undefined') {
    const metaCsrf = document.querySelector('meta[name="csrf-token"]');
    window.currentCsrfToken = metaCsrf ? metaCsrf.getAttribute('content') : '';
  }

  const MODULE_SHORT_NAMES = {
    'dashboard_home': 'dashboard',
    'attendance_records': 'attendance-records',
    'global_attendance': 'global-attendance',
    'global_attendance_records': 'global-records',
    'student_exit_authorizations': 'exit-authorizations',
    'student_admissions': 'admissions',
    'roll_number_settings': 'roll-number-settings',
    'payroll': 'payroll',
    'daybook': 'daybook',
    'admit_card_builder': 'admit-cards',
    'homework': 'assignments',
    'homework_review': 'assignment-review',
    'academic_policies': 'academic-policies',
    'academic_policies.php': 'academic-policies',
    'id_card_builder': 'id-cards',
    'qr_generator': 'qr-generator',
    'library_books': 'library-books',
    'library_transactions': 'library-transactions',
    'library_audit': 'library-audit',
    'staff_library': 'staff-library',
    'fees': 'finance',
    'finance_dashboard': 'finance-dashboard',
    'finance_dashboard.php': 'finance-dashboard',
    'expense_management': 'expense-management',
    'fee_invoices': 'invoices',
    'student_fee_structure': 'student-fee-structure',
    'admission_form_vouchers': 'admission-form-vouchers',
    'admission_form_vouchers.php': 'admission-form-vouchers',
    'provisional_admission': 'admissions/provisional',
    'provisional_admission.php': 'admissions/provisional',
    'admission_collect_fees': 'admission-collect-fees',
    'admission_collect_fees.php': 'admission-collect-fees',
    'admission_reports': 'admission-reports',
    'admission_reports.php': 'admission-reports',
    'sbte_registration_reports': 'sbte-registration-reports',
    'sbte_registration_reports.php': 'sbte-registration-reports',
    'sbte_registration_summary': 'sbte-registration-summary',
    'sbte_registration_summary.php': 'sbte-registration-summary',
    'student_locations': 'admission-locations',
    'student_locations.php': 'admission-locations',
    'fee_reports': 'fee-reports',
    'finance_settings': 'finance-settings',
    'finance_settings.php': 'finance-settings',
    'bank_reconciliation': 'bank-reconciliation',
    'bank_reconciliation.php': 'bank-reconciliation',
    'finance_help': 'finance-help',
    'finance_help.php': 'finance-help',
    'manage_classes': 'classes',
    'registration_builder': 'reg-builder',
    'performance': 'performance',
    'student_performance_view': 'student-performance-view',
    'online_classes': 'online-classes',
    'institution_profile': 'institution-profile',
    'email_center': 'email-center',
    'staff_profile': 'staff-profile',
    'sms_report': 'communication-history',
    'sms_debug': 'sms-debug',
    'audit_logs': 'audit-logs',
    'security_center': 'security-center',
    'license_status': 'license-status',
    'promotion_management': 'promotion-management',
    'promotion_management.php': 'promotion-management',
    'students': 'students',
    'create': 'students/create',
    'student_create': 'students/create',
    'student_create.php': 'students/create',
    'settings/module_management': 'module-management',
    'settings/staff_management': 'staff-management',
    'settings/role_management': 'role-management',
    'student_credential_settings': 'settings/student-credentials',
    'student_credentials': 'settings/student-credentials',
    'print_bulk_challans': 'print-bulk-challans',
    'print_bulk_challans.php': 'print-bulk-challans',
    'print_challan': 'print-challan',
    'print_challan.php': 'print-challan',
    'print_admission_form_voucher': 'print-admission-form-voucher',
    'print_admission_form_voucher.php': 'print-admission-form-voucher'
  };
  if (window.SAUrls) {
    window.SAUrls.moduleShortNames = MODULE_SHORT_NAMES;
  }

  const REVERSE_SHORT_NAMES = {};
  for (let key in MODULE_SHORT_NAMES) {
    const cleanKey = key.replace(/\.php$/, '');
    REVERSE_SHORT_NAMES[MODULE_SHORT_NAMES[key]] = cleanKey + '.php';
  }
  REVERSE_SHORT_NAMES['promotion-management'] = 'promotion_management.php';
  REVERSE_SHORT_NAMES['promotion_management'] = 'promotion_management.php';
  REVERSE_SHORT_NAMES['students/create'] = 'student_create.php';
  REVERSE_SHORT_NAMES['students/add'] = 'student_create.php';
  REVERSE_SHORT_NAMES['create'] = 'student_create.php';
  REVERSE_SHORT_NAMES['students-create'] = 'student_create.php';
  REVERSE_SHORT_NAMES['student-create'] = 'student_create.php';
  REVERSE_SHORT_NAMES['sms-report'] = 'sms_report.php';
  REVERSE_SHORT_NAMES['role-designation'] = 'settings/role_management.php';
  REVERSE_SHORT_NAMES['online-admissions'] = 'student_admissions.php';
  REVERSE_SHORT_NAMES['admission-records'] = 'student_admissions.php';
  REVERSE_SHORT_NAMES['admission-form'] = 'registration_builder.php';
  REVERSE_SHORT_NAMES['admit-card-builder'] = 'admit_card_builder.php';
  REVERSE_SHORT_NAMES['settings/student-credentials'] = 'student_credential_settings.php';
  REVERSE_SHORT_NAMES['student-credentials'] = 'student_credential_settings.php';
  REVERSE_SHORT_NAMES['student_credentials'] = 'student_credential_settings.php';

  const TRANSIENT_QUERY_KEYS = new Set(['activated', 'sync_license', 'sync']);

  const FEE_REPORT_SLUGS = {
    'daily-cash': 'daily-cash',
    'daily_cash': 'daily-cash',
    'payments': 'payments',
    'collections': 'payments',
    'challan-register': 'challan-register',
    'challans': 'challan-register',
    'defaulters': 'defaulters',
    'installment-balances': 'installment-balances',
    'installments': 'installment-balances',
    'student-fee-position': 'student-fee-position',
    'student_fee_position': 'student-fee-position',
    'technology-summary': 'technology-summary',
    'technology_summary': 'technology-summary',
    'fee-heads': 'fee-heads',
    'other-fees': 'fee-heads',
    'other_fees': 'fee-heads',
    'concessions': 'concessions',
    'student-ledger': 'student-ledger',
    'ledger': 'student-ledger',
    'admit-card-clearance': 'admit-card-clearance',
    'clearance': 'admit-card-clearance',
    'reconciliation': 'student-ledger',
    'overview': 'student-fee-position',
    'rollup': 'student-fee-position'
  };

  function isTransientQueryKey(key) {
    return TRANSIENT_QUERY_KEYS.has(key);
  }

  // Helper: Normalize module name for fetching (ensure .php before query params)
  function getModuleFile(u) {
    if (!u || u === 'dashboard') return 'dashboard_home.php';
    let parts = u.split('?');
    let file = parts[0].replace(/\.php$/, '');
    let query = parts.length > 1 ? '?' + parts.slice(1).join('?') : '';

    if (query.includes('tab=settings')) {
      if (file === 'fees' || file === 'finance' || file === 'fees.php') {
        return 'finance_settings.php?tab=voucher_bank';
      }
      if (file === 'payroll' || file === 'payroll.php') {
        return 'finance_settings.php?tab=salary_policy';
      }
    }

    if (query.includes('tab=expenses')) {
      if (file === 'fees' || file === 'finance' || file === 'fees.php') {
        return 'expense_management.php';
      }
    }

    if (query.includes('tab=bank_scroll')) {
      if (file === 'fees' || file === 'finance' || file === 'fees.php') {
        return 'bank_reconciliation.php';
      }
    }

    if (file.startsWith('fee-reports/') || file.startsWith('fee_reports/')) {
      let slug = file.replace(/^fee[-_]reports\//, '');
      let canonicalSlug = FEE_REPORT_SLUGS[slug] || slug;
      let glue = query ? '&' : '?';
      return 'fee_reports.php' + (query || '') + glue + 'report=' + encodeURIComponent(canonicalSlug);
    }

    if (FEE_REPORT_SLUGS[file] && file !== 'overview' && file !== 'rollup') {
      let glue = query ? '&' : '?';
      return 'fee_reports.php' + (query || '') + glue + 'report=' + encodeURIComponent(FEE_REPORT_SLUGS[file]);
    }

    if (REVERSE_SHORT_NAMES[file]) {
      return REVERSE_SHORT_NAMES[file] + query;
    }
    if (u.includes('.php')) {
      return u;
    }
    file = file.replace(/-/g, '_');
    return file + '.php' + query;
  }

  function getAppBasePath() {
    return window.SAUrls ? window.SAUrls.appBasePath() : '';
  }

  function getAjaxTargetUrl(fileUrl) {
    return window.SAUrls ? window.SAUrls.studentManagement(fileUrl) : fileUrl;
  }
  window.getAjaxTargetUrl = getAjaxTargetUrl;
  window.getAppBasePath = getAppBasePath;

  function getModuleNameFromPath(pathname) {
    let appBase = getAppBasePath();
    let normalized = pathname || '';
    if (appBase && normalized.startsWith(appBase + '/')) {
      normalized = normalized.substring(appBase.length);
    } else if (appBase && normalized === appBase) {
      normalized = '/';
    }
    let pParts = normalized.split('/').filter(Boolean);
    let fullCleanPath = pParts.join('/');
    if (fullCleanPath.startsWith('fee-reports/')) {
      return fullCleanPath;
    }
    if (REVERSE_SHORT_NAMES[fullCleanPath]) {
      return fullCleanPath;
    }
    let lastPart = pParts.pop() || '';
    if (lastPart && lastPart !== 'student_management' && lastPart !== 'index.php' && lastPart !== 'index') {
      if (FEE_REPORT_SLUGS[lastPart] && lastPart !== 'overview' && lastPart !== 'rollup') {
        return 'fee-reports/' + FEE_REPORT_SLUGS[lastPart];
      }
      return lastPart;
    }
    return '';
  }

  function getCleanDisplayUrl(u) {
    return window.SAUrls ? window.SAUrls.cleanModuleUrl(u, MODULE_SHORT_NAMES) : (u || 'dashboard');
  }

  // --- Global CSRF Synchronization ---
  window.updateCsrfState = function (newToken) {
    if (!newToken) return;
    window.currentCsrfToken = newToken;
    if (typeof jQuery !== 'undefined') {
      jQuery('meta[name="csrf-token"]').attr('content', newToken);
      jQuery('#module-content input[name="csrf_token"]').val(newToken);
      jQuery('.modal input[name="csrf_token"]').val(newToken);
    } else {
      const meta = document.querySelector('meta[name="csrf-token"]');
      if (meta) meta.setAttribute('content', newToken);
      document.querySelectorAll('#module-content input[name="csrf_token"], .modal input[name="csrf_token"]').forEach(el => el.value = newToken);
    }
    console.log("CSRF Handshake Synchronized.");
  };

  function normalizeModuleCspNonces(response) {
    if (typeof response !== 'string') return response;
    const nonceEl = document.querySelector('script[nonce], style[nonce]');
    const activeNonce = nonceEl ? (nonceEl.nonce || nonceEl.getAttribute('nonce')) : '';
    if (!activeNonce) return response;

    let html = response.replace(/<(script|style)\b([^>]*?)\snonce=(["']).*?\3/gi, '<$1$2 nonce="' + activeNonce + '"');
    html = html.replace(/<(script|style)\b(?![^>]*\bnonce=)/gi, '<$1 nonce="' + activeNonce + '"');
    return html;
  }

  function preloadModuleStyles(html, done) {
    if (typeof html !== 'string') {
      done(html);
      return;
    }

    const template = document.createElement('template');
    template.innerHTML = html;
    const links = Array.from(template.content.querySelectorAll('link[rel~="stylesheet"][href]'));

    if (!links.length) {
      done(html);
      return;
    }

    let pending = 0;
    let finished = false;

    const finish = () => {
      if (finished || pending > 0) return;
      finished = true;
      done(template.innerHTML);
    };

    links.forEach(link => {
      const href = link.href || link.getAttribute('href');
      if (!href) return;

      // Skip base shell stylesheets already loaded in app_head.php to protect CSS cascade precedence
      if (
        href.includes('bootstrap.min.css') ||
        href.includes('bootstrap.css') ||
        href.includes('simplebar.min.css') ||
        href.includes('select2.min.css') ||
        href.includes('tabler-icons.min.css') ||
        href.includes('font-awesome-6/css/all.min.css') ||
        href.includes('app_shell.css') ||
        href.includes('ui_typography.css') ||
        href.includes('ui_components.css') ||
        href.includes('student_owner_portal.css')
      ) {
        link.remove();
        return;
      }

      const alreadyLoaded = Array.from(document.querySelectorAll('head link[rel~="stylesheet"][href]')).some(existing => existing.href === href || existing.getAttribute('href') === href);
      link.remove();

      if (alreadyLoaded) return;

      const headLink = document.createElement('link');
      headLink.rel = 'stylesheet';
      headLink.href = href;
      if (link.media) headLink.media = link.media;
      pending++;
      headLink.onload = headLink.onerror = () => {
        pending--;
        finish();
      };
      document.head.appendChild(headLink);
    });

    setTimeout(() => {
      pending = 0;
      finish();
    }, 1500);
    finish();
  }

  function renderModuleUnavailable(message) {
    const $ = jQuery;
    const safeMessage = $('<div>').text(message || 'This module is disabled or you do not have access.').html();
    try { localStorage.removeItem('sa_active_module'); } catch (e) { }
    $('#top-loader').removeClass('loading').addClass('finished');
    $('#module-content').html(
      '<div class="alert alert-warning d-flex align-items-center gap-2">' +
      '<i class="ti ti-lock"></i><span>' + safeMessage + '</span>' +
      '</div>'
    );
    $('#module-content').removeClass('is-loading');
    setTimeout(() => { $('#top-loader').removeClass('finished'); }, 700);
  }

  function recoverFromForbiddenModule(message) {
    forbiddenModules.add(getModuleFile(currentModule));
    try { localStorage.removeItem('sa_active_module'); } catch (e) { }
    if (forbiddenModules.size === 1 && typeof window.showToast === 'function') {
      window.showToast(message || 'You do not have permission to access that page.', 'warning');
    }
    const nextLink = Array.from(document.querySelectorAll('#sidebarnav a[data-module]'))
      .find(link => !forbiddenModules.has(getModuleFile(link.dataset.module)));
    if (!nextLink) {
      renderModuleUnavailable(message || 'No accessible module is available for this account.');
      return;
    }
    const fallback = nextLink.dataset.module;
    window.history.replaceState({ module: fallback, routerPosition }, '', getCleanDisplayUrl(fallback));
    loadModule(fallback, null, false);
  }

  function clearStaleModuleModals() {
    const $ = jQuery;
    $('body > .modal').not('#smartConfirmModal, #smartPromptModal, #accountAnnouncementModal').each(function () {
      try { const inst = bootstrap.Modal.getInstance(this); if (inst) inst.dispose(); } catch (e) { }
      $(this).remove();
    });
    if (!$('#accountAnnouncementModal').hasClass('show')) {
      $('.modal-backdrop').remove();
      $('body').removeClass('modal-open sa-scroll-locked').css({ 'overflow': '', 'padding-right': '' });
    }
  }

  // Function to load modules
  function loadModule(url, element, pushState = true) {
    const policyPage = document.querySelector('#academic-policies[data-unsaved="1"]');
    if (policyPage && pushState && typeof window.smartConfirm === 'function') {
      window.smartConfirm('Leave academic policies?', 'Unsaved edits will be discarded.', () => {
        if (!policyPage.isConnected) return;
        policyPage.dataset.unsaved = '0';
        loadModule(url, element, pushState);
      });
      return;
    }
    const $ = jQuery;
    const requestSerial = ++moduleRequestSerial;
    if (activeModuleRequest && activeModuleRequest.readyState !== 4) {
      activeModuleRequest.abort();
    }

    // Purge stale Bootstrap modal state left by the previous module.
    clearStaleModuleModals();

    const fileUrl = getModuleFile(url);
    currentModule = fileUrl;
    window.currentModule = fileUrl;
    try {
      localStorage.setItem('sa_active_module', fileUrl);
    } catch (e) { }

    // Capture current sidebar scroll position & active element
    const sidebarScrollContainer = document.querySelector('.scroll-sidebar .simplebar-content-wrapper') || document.querySelector('.scroll-sidebar') || document.querySelector('.left-sidebar');
    const savedSidebarScroll = sidebarScrollContainer ? sidebarScrollContainer.scrollTop : 0;
    let activeItem = null;

    // Update active state in sidebar
    if (typeof window.setActiveSidebarItem === 'function') {
      activeItem = window.setActiveSidebarItem(url, element);
    }

    // Keep active sidebar item visible in view without jumping to top
    if (activeItem && activeItem.length && activeItem[0]) {
      const el = activeItem[0];
      const container = sidebarScrollContainer || document.querySelector('.scroll-sidebar');
      if (container) {
        const elRect = el.getBoundingClientRect();
        const containerRect = container.getBoundingClientRect();
        if (elRect.top < containerRect.top || elRect.bottom > containerRect.bottom) {
          el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else if (sidebarScrollContainer) {
          sidebarScrollContainer.scrollTop = savedSidebarScroll;
        }
      }
    }

    // Auto-close sidebar on mobile after selection
    if (window.innerWidth < 1200) {
      $("body").removeClass("show-sidebar");
      $("#main-wrapper").removeClass("show-sidebar");
    }

    // Use a page-owned loader only when that exact route has one; otherwise keep
    // the settled module visible instead of guessing the next page's geometry.
    $('#top-loader').removeClass('finished').addClass('loading');
    const moduleContent = document.getElementById('module-content');
    const hasPageLoader = window.SAPageLoaders && window.SAPageLoaders.show(fileUrl, moduleContent);
    if (!hasPageLoader) $('#module-content').addClass('is-loading');

    // Commit browser history only after the requested module loads successfully.
    const pendingDisplayUrl = pushState ? getCleanDisplayUrl(url) : null;

    // Fetch content through the physical student_management path.
    let ajaxTarget = getAjaxTargetUrl(fileUrl);
    activeModuleRequest = $.ajax({
      url: ajaxTarget,
      type: 'GET',
      data: { ajax: 1 },
      success: function (response) {
        if (requestSerial !== moduleRequestSerial) return;
        // Handle JSON License Errors
        if (typeof response === 'object' && response.status === 'license_error') {
          window.location.href = response.redirect;
          return;
        }

        if (typeof response === 'object' && response.status === 'redirect' && response.redirect) {
          loadModule(response.redirect);
          return;
        }

        if (typeof response === 'object' && (response.status === 'error' || response.success === false)) {
          renderModuleUnavailable(response.message || 'This module is disabled or you do not have access.');
          return;
        }

        // Check if the response is actually the login page (happens on session timeout)
        if (typeof response === 'string' && response.includes('id="togglePassword"') && response.includes('name="email"') && response.includes('name="password"')) {
          console.warn("Session expired or unauthorized access detected. Redirecting to login...");
          window.location.reload(); // Force full page reload to trigger PHP redirect to login.
          return;
        }

        if (typeof response === 'string' && response.trim() === 'Access Denied.') {
          renderModuleUnavailable();
          return;
        }

        preloadModuleStyles(normalizeModuleCspNonces(response), function (readyResponse) {
          if (requestSerial !== moduleRequestSerial) return;
          if (pendingDisplayUrl) {
            window.history.pushState({ module: fileUrl, routerPosition: ++routerPosition }, '', pendingDisplayUrl);
            entryIndex = window.navigation?.currentEntry?.index;
          }
          clearStaleModuleModals();
          $('#module-content').html(readyResponse);
          if (window.SAPageLoaders) window.SAPageLoaders.clear(moduleContent);
          $('#module-content select[data-current-status]').each(function () {
            if (this.dataset.currentStatus) this.value = this.dataset.currentStatus;
          });
          if (typeof window.enhanceSearchBoxes === 'function') {
            window.enhanceSearchBoxes($('#module-content')[0]);
          }
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').removeClass('is-loading');
          forbiddenModules.clear();

          // Restore sidebar scroll position
          if (sidebarScrollContainer) {
            sidebarScrollContainer.scrollTop = savedSidebarScroll;
          }
          if (typeof window.scrollActiveSidebarItemIntoView === 'function') {
            setTimeout(window.scrollActiveSidebarItemIntoView, 80);
          }
          window.dispatchEvent(new CustomEvent('scholaraims:module-loaded', { detail: { module: fileUrl } }));

          // Clean up any lingering tour guide toast from previous views
          const existingTourToast = document.getElementById('financeTourGuideToast');
          if (existingTourToast) {
            existingTourToast.remove();
          }

          // Reset loader state after it fades out
          setTimeout(() => {
            $('#top-loader').removeClass('finished');
          }, 700);
        });
      },
      error: function (xhr, status, error) {
        if (status === 'abort' || requestSerial !== moduleRequestSerial) return;
        if (xhr.status === 401) {
          window.location.href = loginUrl;
          return;
        }
        if (xhr.status === 403) {
          recoverFromForbiddenModule(xhr.responseJSON && xhr.responseJSON.message);
          return;
        }
        if (xhr.status === 410) {
          recoverFromForbiddenModule('This page has been retired. Opening an available page.');
          return;
        }
        if (xhr.status === 404) {
          renderModuleUnavailable('This module page was not found.');
          return;
        }
        console.error("Error loading module:", error);
        $('#top-loader').removeClass('loading').addClass('finished');
        if (window.SAPageLoaders) window.SAPageLoaders.clear(moduleContent);
        $('#module-content').html('<div class="alert alert-danger">Error loading content. Please refresh the page and try again.</div>');
        $('#module-content').removeClass('is-loading');
      },
      complete: function () {
        if (requestSerial === moduleRequestSerial) activeModuleRequest = null;
      }
    });
    return activeModuleRequest;
  }

  // Expose loadModule globally
  window.loadModule = loadModule;

  // Handle Back/Forward Browser Buttons
  window.onpopstate = function (event) {
    // Restore the current entry before asking, so cancellation keeps both the URL and the edited DOM.
    const nextIndex = window.navigation?.currentEntry?.index;
    const delta = Number.isInteger(nextIndex) && Number.isInteger(entryIndex)
      ? nextIndex - entryIndex : event.state?.routerPosition - routerPosition;
    const policy = document.querySelector('#academic-policies[data-unsaved="1"]');
    if (policy && Number.isInteger(delta) && typeof window.smartConfirm === 'function') {
      if (delta) {
        policyReturn = delta;
        window.history.go(-delta);
        return;
      }
      if (policyReturn) {
        const requested = policyReturn;
        policyReturn = null;
        window.smartConfirm('Leave academic policies?', 'Unsaved edits will be discarded.', () => {
          if (!policy.isConnected) return;
          policy.dataset.unsaved = '0';
          window.history.go(requested);
        });
        return;
      }
    }
    policyReturn = null;
    entryIndex = nextIndex;
    routerPosition = event.state?.routerPosition ?? routerPosition;
    if (event.state && event.state.module) {
      loadModule(event.state.module, null, false);
    } else {
      const urlParams = new URLSearchParams(window.location.search);
      let rawModule = urlParams.get('module');
      if (!rawModule) {
        rawModule = getModuleNameFromPath(window.location.pathname);
      }
      if (!rawModule) rawModule = 'dashboard';
      let fileToLoad = getModuleFile(rawModule);

      let params = [];
      for (const [key, value] of urlParams) {
        if (key !== 'module' && !isTransientQueryKey(key)) {
          params.push(key + '=' + encodeURIComponent(value));
        }
      }
      if (params.length > 0) {
        fileToLoad += (fileToLoad.includes('?') ? '&' : '?') + params.join('&');
      }

      loadModule(fileToLoad, null, false);
    }
  };

  // Handle form submissions inside the dynamic content area
  $(document).on('submit', '#module-content form', function (e) {
    // EXEMPT setup wizard from global handler - it has its own logic
    if (this.id === 'setupWizardForm') return;
    // Let explicitly marked mutation forms complete their server-side redirect.
    if (this.hasAttribute('data-native-submit')) return;
    // EXEMPT forms that handle their own AJAX submission
    if ($(this).data('ajax-self') || $(this).attr('data-ajax-self') !== undefined) return;
    // Let standalone previews and downloads submit to their named tab or window.
    if (this.target && this.target.toLowerCase() !== '_self') return;

    e.preventDefault();
    var form = $(this);
    var action = form.attr('action');
    var url = action;

    // If action is empty or #, use current module (preserve parameters)
    if (!url || url === '#' || url === '') {
      url = currentModule;
    }

    var method = (form.attr('method') || form.prop('method') || 'GET').toUpperCase();

    // For GET forms (like filters), use serialization
    if (method.toUpperCase() === 'GET') {
      var data = form.serialize();
      var fullUrl = url + (url.includes('?') ? '&' : '?') + data;
      loadModule(fullUrl);
      return;
    }

    // For POST forms
    var formData = new FormData(this);
    var submitter = e.originalEvent && e.originalEvent.submitter;
    if (submitter && submitter.name) {
      formData.append(submitter.name, submitter.value || '1');
    }

    // Append ajax=1 to URL for the backend to know
    var postUrl = getAjaxTargetUrl(url);
    if (postUrl.indexOf('?') !== -1) {
      postUrl += '&ajax=1';
    } else {
      postUrl += '?ajax=1';
    }

    $('#top-loader').removeClass('finished').addClass('loading');
    $('#module-content').addClass('is-loading');

    $.ajax({
      url: postUrl,
      type: 'POST',
      data: formData,
      processData: false,
      contentType: false,
      cache: false,
      success: function (response) {
        // Handle JSON License Errors
        if (typeof response === 'object' && response.status === 'license_error') {
          window.location.href = response.redirect;
          return;
        }

        if (typeof response === 'object' && response.status === 'redirect' && response.redirect) {
          if (form.is('[data-page-redirect]')) {
            window.location.assign(getCleanDisplayUrl(response.redirect));
            return;
          }
          loadModule(response.redirect);
          return;
        }

        preloadModuleStyles(normalizeModuleCspNonces(response), function (readyResponse) {
          $('#module-content').html(readyResponse);
          $('#top-loader').removeClass('loading').addClass('finished');
          $('#module-content').removeClass('is-loading');

          // Reset loader state after it fades out
          setTimeout(() => {
            $('#top-loader').removeClass('finished');
          }, 700);
          clearStaleModuleModals();
        });
      },
      error: function (xhr, status, error) {
        if (xhr.status === 401) {
          window.location.href = loginUrl;
          return;
        }
        console.error("Error submitting form:", error);
        $('#top-loader').removeClass('loading').addClass('finished');
        $('#module-content').html('<div class="alert alert-danger">Error processing form submission. Please try again.</div>');
        $('#module-content').removeClass('is-loading');
      }
    });
  });

  // Load default module on page load
  $(document).ready(function () {
    const urlParams = new URLSearchParams(window.location.search);
    let rawModule = urlParams.get('module');

    if (!rawModule) {
      rawModule = getModuleNameFromPath(window.location.pathname);
    }

    // Check localStorage if no specific module in URL
    if (!rawModule) {
      try {
        const savedMod = localStorage.getItem('sa_active_module');
        if (savedMod) {
          rawModule = savedMod;
        }
      } catch (e) { }
    }

    if (!rawModule) rawModule = 'dashboard';

    let fileToLoad = getModuleFile(rawModule);
    let cleanDisplayUrl = getCleanDisplayUrl(rawModule);

    let extraParams = [];
    for (const [key, value] of urlParams) {
      if (key !== 'module' && key !== 'welcome_token' && key !== 'demo_welcome' && !isTransientQueryKey(key)) {
        extraParams.push(key + '=' + encodeURIComponent(value));
      }
    }

    if (extraParams.length > 0) {
      cleanDisplayUrl += (cleanDisplayUrl.includes('?') ? '&' : '?') + extraParams.join('&');
      fileToLoad += (fileToLoad.includes('?') ? '&' : '?') + extraParams.join('&');
    }

    window.history.replaceState({ module: fileToLoad, routerPosition }, '', cleanDisplayUrl);

    loadModule(fileToLoad, null, false);
  });
})();
