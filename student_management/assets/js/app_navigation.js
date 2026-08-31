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

  // Helper: Find and highlight active sidebar link item
  function setActiveSidebarItem(url, element) {
    if (typeof jQuery === 'undefined') return null;
    const $ = jQuery;

    $('.sidebar-link').removeClass('active');
    $('.sidebar-item').removeClass('selected active');

    if (element && $(element).is('.sidebar-link')) {
      const $el = $(element);
      $el.addClass('active');
      $el.closest('.sidebar-item').addClass('selected active');
      return $el;
    }

    if (!url) return null;

    const rawName = url.split('?')[0].replace(/\.php$/, '');
    const cleanUrl = url.split('?')[0].replace(/\.php$/, '').replace(/_/g, '-');
    const fileBaseName = rawName.split('/').pop();

    let matched = null;

    $('.sidebar-link').each(function () {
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
        $(this).addClass('active');
        $(this).closest('.sidebar-item').addClass('selected active');
        $(this).closest('ul.collapse').addClass('in show');
        matched = $(this);
        return false;
      }
    });

    // Expand parent submenus for active items
    document.querySelectorAll("ul#sidebarnav ul li a.active").forEach(function (link) {
      var parentUl = link.closest("ul");
      if (parentUl) {
        parentUl.classList.add("in");
        if (parentUl.parentElement) {
          parentUl.parentElement.classList.add("selected");
        }
      }
    });

    if (matched) {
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
    const hasArrowBtn = e.target.closest('#sidebarnav a.has-arrow, #sidebarnav .sidebar-item > a');
    if (hasArrowBtn && hasArrowBtn.nextElementSibling && hasArrowBtn.nextElementSibling.tagName === 'UL') {
      const submenu = hasArrowBtn.nextElementSibling;
      const isOpen = submenu.classList.contains('in');
      const parentUl = hasArrowBtn.closest('ul');

      if (!isOpen) {
        if (parentUl) {
          parentUl.querySelectorAll('ul.in').forEach(function (sub) {
            sub.classList.remove('in');
          });
        }
        submenu.classList.add('in');
        hasArrowBtn.classList.add('active');
        if (hasArrowBtn.parentElement) hasArrowBtn.parentElement.classList.add('selected');
      } else {
        submenu.classList.remove('in');
        hasArrowBtn.classList.remove('active');
        if (hasArrowBtn.parentElement) hasArrowBtn.parentElement.classList.remove('selected');
      }
    }

    // SPA Module link navigation delegation
    const moduleLink = e.target.closest('a.sidebar-link[data-module], a.profile-menu-item-clean[data-module], .js-search-result[data-module], .js-btn-load-module[data-module], .js-load-module[data-module], [data-fees-action="load-module"][data-module], [data-attendance-action="load-module"][data-module], [data-global-attendance-action="load-module"][data-module], [data-action="load-module"][data-module], [data-nav-module]');
    if (moduleLink) {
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
