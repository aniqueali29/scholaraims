/**
 * ScholarAIMS App Shell & Responsive Layout Engine
 * Handles responsive sidebar modes, viewport breakpoints, and shell state.
 */
(function () {
  'use strict';

  function setSidebarType() {
    var width = window.innerWidth > 0 ? window.innerWidth : (window.screen ? window.screen.width : 1200);
    var mainWrapper = document.getElementById('main-wrapper');
    if (!mainWrapper) return;

    if (width < 1199) {
      mainWrapper.setAttribute('data-sidebartype', 'mini-sidebar');
      mainWrapper.classList.add('mini-sidebar');
    } else {
      mainWrapper.setAttribute('data-sidebartype', 'full');
      mainWrapper.classList.remove('mini-sidebar');
    }
  }

  // Bind on DOM ready and window resize
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setSidebarType);
  } else {
    setSidebarType();
  }

  window.addEventListener('resize', setSidebarType);

  // Expose to window for dynamic router re-evaluations if needed
  window.setSidebarType = setSidebarType;
})();
