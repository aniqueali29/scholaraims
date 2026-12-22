/**
 * ScholarAIMS Navigation & Shell UI Controller
 * Handles sidebar drawer toggling, mobile backdrop dismiss, active item highlight, and action delegation.
 */
(function () {
  // Global UI Heartbeat (SPA Stabilization)
  // Ensures any Select2 components that appear via AJAX or Modals are initialized
  setInterval(function () {
    if (typeof jQuery !== 'undefined' && typeof jQuery.fn.select2 === 'function') {
      jQuery('.tech-select2:not(.select2-hidden-accessible)').each(function () {
        const $el = jQuery(this);
        const modalId = $el.closest('.modal').attr('id');
        const config = {
          placeholder: 'Select Technologies',
          allowClear: true,
          width: '100%'
        };
        if (modalId) config.dropdownParent = jQuery('#' + modalId);
        $el.select2(config);
      });
    }
  }, 500);

  function getSidebarScrollContainer() {
    return document.querySelector('.scroll-sidebar .simplebar-content-wrapper')
      || document.querySelector('.scroll-sidebar')
      || document.querySelector('.left-sidebar');
  }

  function scrollSidebarItemIntoView(item) {
    const el = item && item.jquery ? item[0] : item;
    const container = getSidebarScrollContainer();
    if (!el || !container) return;

    const elRect = el.getBoundingClientRect();
    const containerRect = container.getBoundingClientRect();
    const padding = 24;

    if (elRect.top < containerRect.top + padding || elRect.bottom > containerRect.bottom - padding) {
      const delta = elRect.top - containerRect.top - padding;
      container.scrollTop += delta;
    }
  }

  function scrollActiveSidebarItemIntoView() {
    const active = document.querySelector('.sidebar-link.active');
    if (!active) return;
    scrollSidebarItemIntoView(active);
  }

  function getSidebarModuleKey(url) {
    return String(url || '').split('?')[0].replace(/\.php$/i, '').toLowerCase();
  }

  function getStoredSidebarGroup(moduleKey) {
    try {
      return localStorage.getItem('sa_sidebar_group:' + moduleKey) || '';
    } catch (e) {
      return '';
    }
  }

  function storeSidebarGroup(moduleKey, link) {
    if (!moduleKey || !link || !link.length) return;
    const group = link.closest('ul.collapse').prev('a[data-group]').data('group');
    if (!group) return;
    try {
      localStorage.setItem('sa_sidebar_group:' + moduleKey, group);
    } catch (e) { }
  }

  // Helper: Find and highlight active sidebar link item
  function setActiveSidebarItem(url, element) {
    if (typeof jQuery === 'undefined') return null;
    const $ = jQuery;

    $('.sidebar-link').removeClass('active');
    $('.sidebar-item').removeClass('selected active');

    let matched = null;

    if (element && $(element).is('.sidebar-link')) {
      // The group title opens the dashboard and selects the first numbered link.
      matched = $(element).is('.policy-sidebar-group > a')
        ? $('#submenu-policy-steps a[data-module]').first()
        : $(element);
    } else if (url) {
      const rawName = url.split('?')[0].replace(/\.php$/, '');
      const cleanUrl = url.split('?')[0].replace(/\.php$/, '').replace(/_/g, '-');
      const fileBaseName = rawName.split('/').pop();
      const storedGroup = getStoredSidebarGroup(getSidebarModuleKey(fileBaseName));
      const query = url.includes('?') ? url.slice(url.indexOf('?') + 1) : '';
      const params = new URLSearchParams(query);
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

      if (fileBaseName === 'dashboard_home') {
        const requestedView = String(params.get('view') || '');
        const targetModule = requestedView
          ? 'dashboard_home.php?view=' + requestedView
          : 'dashboard_home.php';
        const viewLink = $('.sidebar-link[data-module="' + targetModule + '"]').first();
        matched = viewLink.length
          ? viewLink
          : $('.sidebar-link[data-module="dashboard_home.php"]').first();
      }

      if (fileBaseName === 'student_performance_view' || fileBaseName === 'student-performance-view') {
        const source = String(params.get('from') || '').replace(/\.php$/i, '').toLowerCase();
        const requestedGroup = String(params.get('group') || '').toLowerCase();
        const targetModule = source === 'performance' ? 'performance.php'
          : (source === 'sms_report' ? 'sms_report.php' : 'students.php');
        const preferredGroup = targetModule === 'students.php'
          ? (['academic', 'admission', 'identity'].includes(requestedGroup) ? requestedGroup : (getStoredSidebarGroup('students') || $('#sidebarnav ul.collapse.show, #sidebarnav ul.collapse.in').first().prev('a[data-group]').data('group') || 'admission'))
          : '';

        $('.sidebar-link[data-module]').each(function () {
          const $link = $(this);
          const moduleKey = getSidebarModuleKey($link.data('module'));
          if (moduleKey !== getSidebarModuleKey(targetModule)) return;
          if (preferredGroup) {
            const group = $link.closest('ul.collapse').prev('a[data-group]').data('group');
            if (group !== preferredGroup) return;
          }
          matched = $link;
          return false;
        });
      }

      if (!matched && fileBaseName === 'students') {
        const requestedContext = String(params.get('context') || params.get('group') || 'academic').toLowerCase();
        const preferredGroup = requestedContext === 'admission'
          ? 'admission'
          : (requestedContext === 'examination' ? 'identity' : 'academic');
        $('.sidebar-link[data-module]').each(function () {
          const $link = $(this);
          if (getSidebarModuleKey($link.data('module')) !== 'students') return;
          const group = $link.closest('ul.collapse').prev('a[data-group]').data('group');
          if (group !== preferredGroup) return;
          matched = $link;
          return false;
        });
      }

      if (!matched && (fileBaseName === 'provisional_admission' || fileBaseName === 'provisional-admission')) {
        matched = $('#submenu-admission .sidebar-link[data-module="admission_form_vouchers.php"]').first();
      }

      if (['academic_policies', 'academic-policies'].includes(fileBaseName)) {
        const workspace = params.get('workspace') || 'policies';
        const links = $('#submenu-identity [data-module^="academic_policies.php"]');
        const target = links.filter(function () {
          const query = String(this.dataset.module).split('?')[1] || '';
          return (new URLSearchParams(query).get('workspace') || 'policies') === workspace;
        }).first();
        if (target.length) matched = target;
      }
      if (['sbte_registration_summary', 'sbte-registration-summary'].includes(fileBaseName)) {
        matched = $('#submenu-identity [data-module="sbte_registration_reports.php"]').first();
      }

      let reportSlug = params.get('report') || params.get('tab');
      if (!reportSlug && (rawName.startsWith('fee-reports/') || rawName.startsWith('fee_reports/'))) {
        const slugPart = rawName.replace(/^fee[-_]reports\//, '').split('/')[0];
        reportSlug = FEE_REPORT_SLUGS[slugPart] || slugPart;
      }
      if (!reportSlug && FEE_REPORT_SLUGS[fileBaseName]) {
        reportSlug = FEE_REPORT_SLUGS[fileBaseName];
      }
      if (reportSlug && FEE_REPORT_SLUGS[reportSlug]) {
        reportSlug = FEE_REPORT_SLUGS[reportSlug];
      }

      if (reportSlug) {
        $('.sidebar-link[data-module]').each(function () {
          const moduleUrl = String($(this).data('module') || '');
          const moduleQuery = moduleUrl.includes('?') ? moduleUrl.slice(moduleUrl.indexOf('?') + 1) : '';
          const itemSlug = new URLSearchParams(moduleQuery).get('report') || new URLSearchParams(moduleQuery).get('tab');
          if (itemSlug === reportSlug || (FEE_REPORT_SLUGS[itemSlug] === reportSlug)) {
            matched = $(this);
            return false;
          }
        });
      }

      // A substring match for fees.php also selects admission_collect_fees.php.
      if (!matched && fileBaseName === 'fees') {
        const fees = $('#sidebarnav .sidebar-link[data-module="fees.php"]').first();
        if (fees.length) matched = fees;
      }

      if (!matched && storedGroup) {
        $('#sidebarnav a[data-group]').filter(function () {
          return String($(this).data('group') || '') === storedGroup;
        }).next('ul').find('.sidebar-link[data-module]').each(function () {
          const moduleAttr = getSidebarModuleKey($(this).data('module'));
          if (moduleAttr === getSidebarModuleKey(fileBaseName)) {
            matched = $(this);
            return false;
          }
        });
      }

      if (!matched) $('.sidebar-link:not(.has-arrow)').each(function () {
        const onclickAttr = $(this).attr('onclick') || '';
        const hrefAttr = $(this).attr('href') || '';
        const moduleAttr = $(this).data('module') || '';
        const targetStr = (onclickAttr + ' ' + hrefAttr + ' ' + moduleAttr).toLowerCase();

        if (
          targetStr.includes("'" + rawName.toLowerCase() + "'") ||
          targetStr.includes("'" + fileBaseName.toLowerCase() + "'") ||
          targetStr.includes("'" + cleanUrl.toLowerCase() + "'") ||
          targetStr.includes(fileBaseName.toLowerCase() + '.php') ||
          targetStr.includes(rawName.replace(/-/g, '_').toLowerCase()) ||
          targetStr.includes(rawName.replace(/_/g, '-').toLowerCase())
        ) {
          matched = $(this);
          return false;
        }
      });
    }

    if (matched && matched.length) {
      storeSidebarGroup(getSidebarModuleKey(url), matched);
      matched.addClass('active');
      matched.closest('.sidebar-item').addClass('selected active');

      // Expand every ancestor group for nested navigation items.
      const $ancestorMenus = matched.parents('ul.collapse');
      if ($ancestorMenus.length) {
        $('#sidebarnav ul.collapse').not($ancestorMenus).removeClass('in show').attr('aria-expanded', 'false');
        $('#sidebarnav a.has-arrow, #sidebarnav a.fee-reports-toggle, #sidebarnav .policy-steps-toggle').removeClass('active').attr('aria-expanded', 'false');
        $('#sidebarnav .sidebar-item.has-submenu').removeClass('selected active');

        $ancestorMenus.each(function () {
          const $menu = $(this);
          const $toggle = $menu.prev('a, .policy-steps-toggle');
          $menu.addClass('in show').attr('aria-expanded', 'true');
          $toggle.addClass('active').attr('aria-expanded', 'true');
          $toggle.closest('.sidebar-item.has-submenu').addClass('selected');
        });
      } else {
        // Direct top-level item (e.g. Dashboard): collapse all submenus
        $('#sidebarnav ul.collapse').removeClass('in show').attr('aria-expanded', 'false');
        $('#sidebarnav .sidebar-item.has-submenu').removeClass('selected active');
        $('#sidebarnav a.has-arrow, #sidebarnav a.fee-reports-toggle, #sidebarnav .policy-steps-toggle').removeClass('active').attr('aria-expanded', 'false');
      }

      setTimeout(function () {
        scrollSidebarItemIntoView(matched);
      }, 80);
    }

    return matched;
  }

  // Toggle Sidebar
  function toggleSidebar() {
    if (typeof jQuery === 'undefined') return;
    const $ = jQuery;
    $('#main-wrapper').toggleClass('show-sidebar');
    $('body').toggleClass('show-sidebar');
    if (window.innerWidth >= 1200) {
      $('#main-wrapper').toggleClass('mini-sidebar');
    }
  }

  // Close Sidebar (Mobile)
  function closeSidebar() {
    if (typeof jQuery === 'undefined') return;
    const $ = jQuery;
    $('#main-wrapper').removeClass('show-sidebar');
    $('body').removeClass('show-sidebar');
  }

  // Handle Dynamic Logout
  function handleLogout() {
    const currentPath = window.location.pathname + window.location.search;
    window.location.href = '../auth/logout.php?redirect=' + encodeURIComponent(currentPath);
  }

  // Expose global navigation helpers
  window.setActiveSidebarItem = setActiveSidebarItem;
  window.scrollActiveSidebarItemIntoView = scrollActiveSidebarItemIntoView;
  window.toggleSidebar = toggleSidebar;
  window.closeSidebar = closeSidebar;
  window.handleLogout = handleLogout;

  document.addEventListener('DOMContentLoaded', function () {
    [80, 250, 600].forEach(function (delay) {
      setTimeout(scrollActiveSidebarItemIntoView, delay);
    });
  });

  // Global Navigation Click Delegations
  document.addEventListener('click', function (e) {
    // Sidebar toggle buttons
    const sidebarBtn = e.target.closest('.sidebartoggler, #headerCollapse, #sidebarCollapse');
    if (sidebarBtn) {
      e.preventDefault();
      e.stopPropagation();
      toggleSidebar();
      return;
    }

    // Close sidebar when clicking outside on mobile devices
    if (window.innerWidth < 1200 && typeof jQuery !== 'undefined' && jQuery('#main-wrapper').hasClass('show-sidebar')) {
      if (!e.target.closest('.left-sidebar')) {
        closeSidebar();
      }
    }

    // Floating actions
    const createQuizBtn = e.target.closest('#btnFloatingCreateQuiz');
    if (createQuizBtn) {
      e.preventDefault();
      if (typeof window.loadModule === 'function') window.loadModule('create_quiz.php');
      return;
    }

    const addOnlineClassBtn = e.target.closest('#btnFloatingAddOnlineClass');
    if (addOnlineClassBtn) {
      const modalEl = document.getElementById('addClassModal');
      if (modalEl && typeof bootstrap !== 'undefined') {
        e.preventDefault();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }
      return;
    }

    // Sidebar Submenu Accordion Toggle
    const hasArrowBtn = e.target.closest('#sidebarnav a.has-arrow, #sidebarnav .sidebar-item > a, #sidebarnav .policy-steps-toggle');
    if (hasArrowBtn && hasArrowBtn.classList.contains('fee-reports-toggle')) return;
    if (hasArrowBtn && hasArrowBtn.nextElementSibling && hasArrowBtn.nextElementSibling.tagName === 'UL') {
      e.preventDefault();
      const submenu = hasArrowBtn.nextElementSibling;
      const isOpen = submenu.classList.contains('in') || submenu.classList.contains('show');
      const parentUl = hasArrowBtn.closest('ul');

      if (!isOpen) {
        if (parentUl) {
          parentUl.querySelectorAll('ul.first-level').forEach(function (sub) {
            sub.classList.remove('in', 'show');
            sub.setAttribute('aria-expanded', 'false');
            if (sub.previousElementSibling) {
              sub.previousElementSibling.setAttribute('aria-expanded', 'false');
              sub.previousElementSibling.classList.remove('active');
            }
            if (sub.parentElement) {
              sub.parentElement.classList.remove('selected', 'active');
            }
          });
        }
        submenu.classList.add('in', 'show');
        submenu.setAttribute('aria-expanded', 'true');
        hasArrowBtn.classList.add('active');
        hasArrowBtn.setAttribute('aria-expanded', 'true');
        if (hasArrowBtn.parentElement) hasArrowBtn.parentElement.classList.add('selected');
      } else {
        submenu.classList.remove('in', 'show');
        submenu.setAttribute('aria-expanded', 'false');
        hasArrowBtn.classList.remove('active');
        hasArrowBtn.setAttribute('aria-expanded', 'false');
        if (hasArrowBtn.parentElement) hasArrowBtn.parentElement.classList.remove('selected', 'active');
      }
      return;
    }

    // SPA Module link navigation delegation
    const moduleLink = e.target.closest('a[data-module], .js-search-result[data-module], .js-btn-load-module[data-module], .js-load-module[data-module], [data-fees-action="load-module"][data-module], [data-attendance-action="load-module"][data-module], [data-global-attendance-action="load-module"][data-module], [data-action="load-module"][data-module], [data-nav-module]');
    if (moduleLink) {
      if (moduleLink.target && moduleLink.target.toLowerCase() !== '_self') return;
      if (moduleLink.hasAttribute('download')) return;
      e.preventDefault();
      const targetModule = moduleLink.dataset.module || moduleLink.dataset.navModule;
      if (targetModule) {
        if (typeof window.loadModule === 'function') {
          window.loadModule(targetModule, moduleLink);
        } else if (typeof loadModule === 'function') {
          loadModule(targetModule, moduleLink);
        }
      }
      return;
    }

    // Global Modal triggers
    if (e.target.closest('.js-open-session-modal')) {
      e.preventDefault();
      if (typeof window.openSessionModal === 'function') window.openSessionModal();
      else if (typeof openSessionModal === 'function') openSessionModal();
      return;
    }

    if (e.target.closest('.js-toggle-search-modal')) {
      e.preventDefault();
      if (typeof window.toggleSearchModal === 'function') window.toggleSearchModal();
      else if (typeof toggleSearchModal === 'function') toggleSearchModal();
      return;
    }

    if (e.target.closest('.js-open-compose-sms')) {
      e.preventDefault();
      if (typeof window.openComposeSmsModal === 'function') window.openComposeSmsModal();
      else if (typeof openComposeSmsModal === 'function') openComposeSmsModal();
      return;
    }

    if (e.target.closest('.js-handle-logout')) {
      e.preventDefault();
      handleLogout();
      return;
    }
  });
})();
