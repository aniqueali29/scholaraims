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

  function loadingMarkup(label) {
    var safeLabel = String(label || 'Loading').replace(/[&<>]/g, function (character) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[character];
    });
    return '<div class="sa-request-loader" role="status" aria-live="polite">' +
      '<span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span>' +
      '<span>' + safeLabel + '...</span></div>';
  }

  // Request-bound loading states must not pretend to know the final page geometry.
  window.SASkeleton = {
    show: function (target, type, label) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return null;
      this.hide(target);
      target.classList.add('is-request-loading');
      target.setAttribute('aria-busy', 'true');
      target.insertAdjacentHTML('beforeend', loadingMarkup(label));
      return target.querySelector(':scope > .sa-request-loader');
    },
    replace: function (target, type, label) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return null;
      this.hide(target);
      target.classList.add('is-request-loading');
      target.setAttribute('aria-busy', 'true');
      target.innerHTML = loadingMarkup(label);
      return target.firstElementChild;
    },
    hide: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.classList.remove('is-request-loading');
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-request-loader').forEach(function (node) { node.remove(); });
    },
    showRows: function (target, columns, label) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return null;
      columns = Math.max(1, parseInt(columns, 10) || 1);
      target.setAttribute('aria-busy', 'true');
      target.innerHTML = '<tr class="sa-request-loader-row"><td colspan="' + columns + '">' +
        loadingMarkup(label) + '</td></tr>';
      return target.firstElementChild;
    },
    hideRows: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-request-loader-row').forEach(function (node) { node.remove(); });
    }
  };

  function ledgerBlock(className) {
    return '<span class="sa-ledger-loader-block ' + (className || '') + '"></span>';
  }

  window.SAInvoiceLedgerLoader = {
    show: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return null;
      this.hide(target);
      var rows = '';
      for (var index = 0; index < 6; index++) {
        rows += '<div class="sa-ledger-loader-row">' + ledgerBlock().repeat(9) + '</div>';
      }
      target.classList.add('is-ledger-loading');
      target.setAttribute('aria-busy', 'true');
      target.insertAdjacentHTML('beforeend', '<div class="sa-ledger-loading-shell" role="status" aria-live="polite" aria-label="Loading student financial ledger">' +
        '<div class="sa-ledger-loader-summary">' + ('<article>' + ledgerBlock('is-icon') + '<div>' + ledgerBlock('is-label') + ledgerBlock('is-value') + '</div></article>').repeat(3) + '</div>' +
        '<div class="sa-ledger-loader-tabs">' + ledgerBlock('is-tab').repeat(3) + '</div>' +
        '<div class="sa-ledger-loader-table"><div class="sa-ledger-loader-table-head">' + ledgerBlock().repeat(9) + '</div>' + rows + '</div>' +
        '<span class="visually-hidden">Loading student financial ledger...</span></div>');
      return target.querySelector(':scope > .sa-ledger-loading-shell');
    },
    hide: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.classList.remove('is-ledger-loading');
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-ledger-loading-shell').forEach(function (node) { node.remove(); });
    }
  };

  function studentModalBlock(className) {
    return '<span class="sa-student-modal-loader-block ' + (className || '') + '"></span>';
  }

  function showStudentModalLoader(target, modifier, markup, label) {
    if (typeof target === 'string') target = document.querySelector(target);
    if (!target) return null;
    window.SAStudentModalLoaders.hide(target);
    target.classList.add('is-student-modal-loading');
    target.setAttribute('aria-busy', 'true');
    target.insertAdjacentHTML('beforeend', '<div class="sa-student-modal-loading-shell ' + modifier + '" role="status" aria-live="polite" aria-label="' + label + '">' + markup + '<span class="visually-hidden">' + label + '...</span></div>');
    return target.querySelector(':scope > .sa-student-modal-loading-shell');
  }

  window.SAStudentModalLoaders = {
    showLifecycle: function (target) {
      return showStudentModalLoader(target, 'is-lifecycle',
        '<div class="sa-lifecycle-loader-actions">' + ('<article>' + studentModalBlock('is-icon') + studentModalBlock('is-action-title') + studentModalBlock('is-action-copy') + '</article>').repeat(8) + '</div>',
        'Loading admission lifecycle');
    },
    showSbte: function (target) {
      return showStudentModalLoader(target, 'is-sbte',
        '<section class="sa-sbte-modal-loader-student">' + ('<div>' + studentModalBlock('is-label') + studentModalBlock('is-value') + '</div>').repeat(6) + '</section>' +
        '<div class="sa-sbte-modal-loader-progress">' + studentModalBlock('is-section-title') + '<div>' + studentModalBlock('is-badge') + studentModalBlock('is-badge') + '</div></div>' +
        '<div class="sa-sbte-modal-loader-prerequisites">' + ('<div>' + studentModalBlock('is-label') + studentModalBlock('is-control') + '</div>').repeat(2) + '</div>' +
        '<section class="sa-sbte-modal-loader-fees"><div class="sa-sbte-modal-loader-fees-head">' + studentModalBlock('is-section-title') + studentModalBlock('is-small-button') + '</div><div>' + ('<div>' + studentModalBlock('is-label') + studentModalBlock('is-control') + '</div>').repeat(3) + '</div></section>' +
        '<section class="sa-sbte-modal-loader-status">' + ('<article>' + studentModalBlock('is-toggle') + '<div>' + studentModalBlock('is-action-title') + studentModalBlock('is-action-copy') + '</div></article>').repeat(2) + '</section>',
        'Loading SBTE registration');
    },
    hide: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.classList.remove('is-student-modal-loading');
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-student-modal-loading-shell').forEach(function (node) { node.remove(); });
    }
  };

  function operationalBlock(className) {
    return '<span class="sa-operational-loader-block ' + (className || '') + '"></span>';
  }

  function showOperationalLoader(target, modifier, markup, label) {
    if (typeof target === 'string') target = document.querySelector(target);
    if (!target) return null;
    window.SAOperationalLoaders.hide(target);
    target.classList.add('is-operational-loading');
    target.setAttribute('aria-busy', 'true');
    target.insertAdjacentHTML('beforeend', '<div class="sa-operational-loading-shell ' + modifier + '" role="status" aria-live="polite" aria-label="' + label + '">' + markup + '<span class="visually-hidden">' + label + '...</span></div>');
    return target.querySelector(':scope > .sa-operational-loading-shell');
  }

  function operationalRows(columns, count) {
    var rows = '';
    for (var row = 0; row < count; row++) {
      rows += '<div class="sa-operational-loader-row is-' + columns + '-columns">' + operationalBlock().repeat(columns) + '</div>';
    }
    return rows;
  }

  function showOperationalTableRows(target, columns, count, modifier) {
    if (typeof target === 'string') target = document.querySelector(target);
    if (!target) return null;
    target.setAttribute('aria-busy', 'true');
    var cells = '';
    for (var column = 0; column < columns; column++) cells += '<td><span class="sa-operational-loader-block"></span></td>';
    var rows = '';
    for (var row = 0; row < count; row++) rows += '<tr class="sa-operational-table-loader-row ' + modifier + '">' + cells + '</tr>';
    target.innerHTML = rows;
    return target.firstElementChild;
  }

  window.SAOperationalLoaders = {
    showExpenseBill: function (target) {
      return showOperationalLoader(target, 'is-expense-bill',
        '<div class="sa-expense-bill-loader-kpis">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(4) + '</div>' +
        '<div class="sa-expense-bill-loader-meta">' + ('<article>' + operationalBlock('is-title') + operationalBlock() + operationalBlock('is-short') + '</article>').repeat(2) + '</div>' +
        '<div class="sa-operational-loader-table"><div class="sa-operational-loader-head is-6-columns">' + operationalBlock().repeat(6) + '</div>' + operationalRows(6, 4) + '</div>',
        'Loading expense bill details');
    },
    showPayrollSchedule: function (target, columns) {
      columns = columns === 9 ? 9 : 6;
      return showOperationalLoader(target, 'is-payroll-schedule',
        '<div class="sa-operational-loader-table"><div class="sa-operational-loader-head is-' + columns + '-columns">' + operationalBlock().repeat(columns) + '</div>' + operationalRows(columns, 5) + '</div>',
        'Loading payroll run details');
    },
    showAttendanceRoster: function (target) {
      return showOperationalLoader(target, 'is-attendance-roster',
        '<div class="sa-attendance-roster-loader-kpis">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(6) + '</div>' +
        '<div class="sa-attendance-roster-loader-filters">' + operationalBlock('is-search') + operationalBlock('is-control') + operationalBlock('is-control') + operationalBlock('is-control') + '</div>' +
        '<div class="sa-operational-loader-table"><div class="sa-operational-loader-head is-5-columns">' + operationalBlock().repeat(5) + '</div>' + operationalRows(5, 6) + '</div>',
        'Loading attendance session roster');
    },
    showExitStudentLookup: function (target) {
      return showOperationalLoader(target, 'is-exit-student-lookup',
        ('<div class="sa-exit-lookup-loader-row">' + operationalBlock('is-avatar') + '<div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div></div>').repeat(3),
        'Searching students for exit authorization');
    },
    showVoucherLookup: function (target) {
      return showOperationalLoader(target, 'is-voucher-lookup',
        operationalBlock('is-lookup-status'),
        'Searching for voucher');
    },
    showStudentProfile: function (target) {
      return showOperationalLoader(target, 'is-student-profile',
        '<section class="sa-student-profile-loader-section"><div class="sa-student-profile-loader-photo">' + operationalBlock('is-photo') + operationalBlock('is-small-button') + operationalBlock('is-small-button') + '</div><div class="sa-student-profile-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(8) + '</div></section>' +
        '<section class="sa-student-profile-loader-section is-placement"><div class="sa-student-profile-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(6) + '</div></section>',
        'Loading student profile');
    },
    showEnrollment: function (target) {
      return showOperationalLoader(target, 'is-enrollment-form',
        '<div class="sa-enrollment-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(12) + '</div>' +
        '<div class="sa-enrollment-loader-notice">' + operationalBlock('is-icon') + '<div>' + operationalBlock('is-title') + operationalBlock() + '</div></div>',
        'Loading enrollment form');
    },
    showAdmissionDetails: function (target) {
      return showOperationalLoader(target, 'is-admission-details',
        '<div class="sa-admission-details-loader-grid">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(10) + '</div>',
        'Loading admission application details');
    },
    showFeePlan: function (target) {
      var item = '<div class="sa-fee-plan-loader-item">' + operationalBlock('is-control').repeat(8) + '</div>';
      return showOperationalLoader(target, 'is-fee-plan',
        '<div class="sa-fee-plan-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(6) + '</div>' +
        '<div class="sa-fee-plan-loader-heading">' + operationalBlock('is-title') + operationalBlock('is-button') + '</div>' +
        '<div class="sa-fee-plan-loader-items"><div class="sa-fee-plan-loader-item is-head">' + operationalBlock().repeat(8) + '</div>' + item.repeat(3) + '</div>',
        'Loading fee package');
    },
    showFutureArrangement: function (target) {
      return showOperationalLoader(target, 'is-future-arrangement',
        '<div class="sa-future-arrangement-loader-notice">' + operationalBlock('is-context') + '</div>' +
        '<div class="sa-future-arrangement-loader-package">' + operationalBlock('is-label') + operationalBlock('is-control') + operationalBlock('is-short') + '</div>' +
        '<div class="sa-future-arrangement-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(5) + '</div>' +
        '<div class="sa-future-arrangement-loader-reason">' + operationalBlock('is-label') + operationalBlock('is-textarea') + operationalBlock('is-short') + '</div>' +
        '<div class="sa-future-arrangement-loader-history"><header>' + operationalBlock('is-title') + operationalBlock('is-short') + '</header><div class="sa-operational-loader-head is-3-columns">' + operationalBlock().repeat(3) + '</div>' + operationalRows(3, 3) + '</div>',
        'Loading future payment arrangement');
    },
    showAssignedPackages: function (target) {
      return showOperationalLoader(target, 'is-assigned-packages',
        '<div class="sa-assigned-package-loader-field">' + operationalBlock('is-label') + operationalBlock('is-control') + operationalBlock('is-short') + '</div>' +
        '<div class="sa-assigned-package-loader-field">' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>' +
        '<div class="sa-assigned-package-loader-field is-compact">' + operationalBlock('is-label') + operationalBlock('is-control') + operationalBlock('is-short') + '</div>',
        'Loading assigned fee packages');
    },
    showClassSectionScope: function (target) {
      var choice = '<article class="sa-class-scope-loader-choice">' + operationalBlock('is-icon') + operationalBlock('is-title') + '</article>';
      return showOperationalLoader(target, 'is-class-section-scope',
        '<div class="sa-class-scope-loader-heading"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-toggle') + '</div>' +
        '<div class="sa-class-scope-loader-grid">' + choice.repeat(6) + '</div>',
        'Loading class section scope');
    },
    showClassSectionRoster: function (target) {
      return showOperationalLoader(target, 'is-class-section-roster',
        '<div class="sa-class-roster-loader-toolbar">' + operationalBlock('is-search') + operationalBlock('is-control') + operationalBlock('is-button') + '</div>' +
        '<div class="sa-class-roster-loader-counts">' + operationalBlock('is-pill').repeat(4) + '</div>' +
        '<div class="sa-operational-loader-table"><div class="sa-operational-loader-head is-5-columns">' + operationalBlock().repeat(5) + '</div>' + operationalRows(5, 6) + '</div>',
        'Loading class student roster');
    },
    showVoucherDetails: function (target) {
      return showOperationalLoader(target, 'is-voucher-details',
        '<div class="sa-voucher-loader-meta">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(3) + '<article class="is-narration">' + operationalBlock('is-label') + operationalBlock('is-value') + '</article></div>' +
        '<div class="sa-operational-loader-table"><div class="sa-voucher-loader-head">' + operationalBlock().repeat(4) + '</div>' + ('<div class="sa-voucher-loader-row"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock() + operationalBlock() + operationalBlock() + '</div>').repeat(5) + '<footer>' + operationalBlock('is-label') + operationalBlock('is-value') + operationalBlock('is-value') + '</footer></div>',
        'Loading accounting voucher details');
    },
    showProgramFacultyRoster: function (target) {
      return showOperationalLoader(target, 'is-program-faculty-roster',
        '<div class="sa-program-faculty-loader-head">' + operationalBlock().repeat(5) + '</div>' + ('<div class="sa-program-faculty-loader-row"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + operationalBlock() + operationalBlock('is-pill') + operationalBlock() + '</div>').repeat(6),
        'Loading program faculty roster');
    },
    showGlobalAttendanceRoster: function (target) {
      return showOperationalLoader(target, 'is-global-attendance-roster',
        '<div class="sa-global-attendance-loader-kpis">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(6) + '</div>' +
        '<div class="sa-global-attendance-loader-filters">' + operationalBlock('is-search') + operationalBlock('is-control') + operationalBlock('is-control') + '</div>' +
        '<div class="sa-global-attendance-loader-table"><div class="sa-global-attendance-loader-head">' + operationalBlock().repeat(5) + '</div>' + ('<div class="sa-global-attendance-loader-row"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock() + operationalBlock() + operationalBlock() + operationalBlock('is-pill') + '</div>').repeat(6) + '</div>',
        'Loading global attendance roster');
    },
    showStaffAccessControls: function (target) {
      var permissionCard = '<article class="sa-staff-access-loader-card">' + operationalBlock('is-checkbox') + operationalBlock('is-title') + '</article>';
      var notice = '<div class="sa-staff-access-loader-notice">' + operationalBlock('is-icon') + operationalBlock('is-context') + '</div>';
      return showOperationalLoader(target, 'is-staff-access-controls',
        '<div class="sa-staff-access-loader-toolbar">' + operationalBlock('is-context') + '<div>' + operationalBlock('is-button') + operationalBlock('is-button') + '</div></div>' +
        notice.repeat(2) +
        '<div class="sa-staff-access-loader-jumpbar">' + operationalBlock('is-pill').repeat(6) + '</div>' +
        '<section class="sa-staff-access-loader-category">' + operationalBlock('is-title') + '<div>' + permissionCard.repeat(9) + '</div></section>',
        'Loading staff access controls');
    },
    showHistoricalPayrollRows: function (target) {
      return showOperationalTableRows(target, 10, 6, 'sa-historical-payroll-loader-row');
    },
    showPayrollAttendanceRows: function (target) {
      return showOperationalTableRows(target, 7, 5, 'sa-payroll-attendance-loader-row');
    },
    showLibraryStockHistoryRows: function (target) {
      return showOperationalTableRows(target, 7, 5, 'sa-library-stock-history-loader-row');
    },
    showLibraryReservationQueueRows: function (target) {
      return showOperationalTableRows(target, 7, 5, 'sa-library-reservation-queue-loader-row');
    },
    showLibraryReservationHistoryRows: function (target) {
      return showOperationalTableRows(target, 6, 5, 'sa-library-reservation-history-loader-row');
    },
    showAttendanceRefreshRows: function (target) {
      return showOperationalTableRows(target, 5, 6, 'sa-attendance-refresh-loader-row');
    },
    showGlobalScanRecordRows: function (target) {
      return showOperationalTableRows(target, 5, 6, 'sa-global-scan-record-loader-row');
    },
    showKioskLiveLogRows: function (target) {
      return showOperationalTableRows(target, 5, 5, 'sa-kiosk-live-log-loader-row');
    },
    showStudentCredentialLookupRows: function (target) {
      return showOperationalTableRows(target, 7, 5, 'sa-student-credential-lookup-loader-row');
    },
    showInvoiceStudentSearch: function (target) {
      return showOperationalLoader(target, 'is-invoice-student-search',
        ('<div class="sa-invoice-student-search-loader-row"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div></div>').repeat(4),
        'Searching students');
    },
    showCommandPaletteSearch: function (target) {
      return showOperationalLoader(target, 'is-command-palette-search',
        ('<div class="sa-command-palette-loader-row">' + operationalBlock('is-icon') + '<div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + '</div>').repeat(5),
        'Searching ScholarAIMS');
    },
    showAttendanceMultiRollValidation: function (target) {
      return showOperationalLoader(target, 'is-attendance-multi-roll',
        '<div class="sa-attendance-multi-roll-loader-head">' + operationalBlock('is-title') + operationalBlock('is-button') + '</div>' +
        ('<div class="sa-attendance-multi-roll-loader-row"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-status') + '</div>').repeat(5),
        'Validating attendance roll numbers');
    },
    showQuizAttemptReview: function (target) {
      var card = '<article class="sa-quiz-attempt-review-loader-card"><header>' + operationalBlock('is-pill') + operationalBlock('is-status') + '</header>' + operationalBlock('is-title') + operationalBlock('is-line') + operationalBlock('is-short') + '</article>';
      return showOperationalLoader(target, 'is-quiz-attempt-review', card.repeat(4), 'Loading quiz attempt review');
    },
    showProvisionalAdmissionDetails: function (target) {
      return showOperationalLoader(target, 'is-provisional-admission-details',
        '<section class="sa-provisional-admission-loader-identity">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-value') + operationalBlock('is-short') + '</div>').repeat(4) + '</section>' +
        '<section class="sa-provisional-admission-loader-form">' + operationalBlock('is-title') + '<div>' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(6) + '</div></section>' +
        '<section class="sa-provisional-admission-loader-roll"><div>' + operationalBlock('is-label') + operationalBlock('is-short') + '</div>' + operationalBlock('is-value') + '</section>' +
        '<section class="sa-provisional-admission-loader-fees"><header>' + operationalBlock('is-title') + operationalBlock('is-control') + '</header>' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-control') + operationalBlock('is-value') + '</article>').repeat(2) + '</section>',
        'Loading provisional admission details');
    },
    showPerformanceStudentPicker: function (target) {
      return showOperationalLoader(target, 'is-performance-student-picker',
        '<div class="sa-operational-loader-table"><div class="sa-performance-picker-loader-head">' + operationalBlock().repeat(3) + '</div>' + ('<div class="sa-performance-picker-loader-row">' + operationalBlock() + operationalBlock() + operationalBlock('is-score') + '</div>').repeat(7) + '</div>',
        'Loading students for performance entry');
    },
    showPermanentDeleteDependencies: function (target) {
      return showOperationalLoader(target, 'is-permanent-delete-dependencies',
        '<div class="sa-permanent-delete-loader-warning">' + operationalBlock('is-title') + operationalBlock('is-line') + operationalBlock('is-short') + '</div>' +
        operationalBlock('is-context') +
        '<div class="sa-permanent-delete-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(4) + '</div>',
        'Checking student dependencies');
    },
    showStudentScanResult: function (target) {
      return showOperationalLoader(target, 'is-student-scan-result',
        operationalBlock('is-result-icon') + operationalBlock('is-title') + operationalBlock('is-line'),
        'Processing student attendance scan');
    },
    showAssignedStaffMembers: function (target) {
      var staffRow = '<div class="sa-assigned-staff-loader-row"><div>' + operationalBlock('is-avatar') + '<span class="sa-assigned-staff-loader-copy">' + operationalBlock('is-title') + operationalBlock('is-short') + '</span></div><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + '<div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-status') + '</div>';
      return showOperationalLoader(target, 'is-assigned-staff-members',
        '<div class="sa-assigned-staff-loader-toolbar">' + operationalBlock('is-search') + operationalBlock('is-pill') + '</div>' +
        '<div class="sa-assigned-staff-loader-table"><div class="sa-assigned-staff-loader-head">' + operationalBlock().repeat(5) + '</div>' + staffRow.repeat(5) + '</div>',
        'Loading assigned staff members');
    },
    showStudentAccountStatement: function (target) {
      return showOperationalLoader(target, 'is-student-account-statement',
        '<div class="sa-account-statement-loader-kpis">' + ('<article>' + operationalBlock('is-label') + operationalBlock('is-value') + '</article>').repeat(3) + '</div>' +
        '<div class="sa-account-statement-loader-tabs">' + operationalBlock('is-pill') + operationalBlock('is-pill') + '</div>' +
        '<div class="sa-account-statement-loader-table"><div class="sa-account-statement-loader-head">' + operationalBlock().repeat(6) + '</div>' + ('<div class="sa-account-statement-loader-row">' + operationalBlock().repeat(6) + '</div>').repeat(6) + '</div>',
        'Generating student account statement');
    },
    showMarksRosterRows: function (target) {
      return showOperationalTableRows(target, 12, 6, 'sa-marks-roster-loader-row');
    },
    hideMarksRosterRows: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-marks-roster-loader-row').forEach(function (node) { node.remove(); });
    },
    showScheduledBillingRows: function (target) {
      return showOperationalTableRows(target, 8, 5, 'sa-scheduled-billing-loader-row');
    },
    showBulkOneOffRows: function (target) {
      return showOperationalTableRows(target, 6, 5, 'sa-bulk-one-off-loader-row');
    },
    showPromotionHistoryRows: function (target) {
      return showOperationalTableRows(target, 7, 6, 'sa-promotion-history-loader-row');
    },
    hideTableRows: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-operational-table-loader-row').forEach(function (node) { node.remove(); });
    },
    showPerformanceRoster: function (target) {
      return showOperationalLoader(target, 'is-performance-roster',
        '<div class="sa-performance-roster-loader-toolbar">' + operationalBlock('is-title') + operationalBlock('is-score') + operationalBlock('is-button') + '</div>' +
        '<div class="sa-operational-loader-table"><div class="sa-operational-loader-head is-3-columns">' + operationalBlock().repeat(3) + '</div>' + operationalRows(3, 7) + '</div>',
        'Loading assessment roster');
    },
    showEmailActivity: function (target) {
      return showOperationalLoader(target, 'is-email-activity',
        '<div class="sa-operational-loader-table"><div class="sa-email-activity-loader-head">' + operationalBlock().repeat(7) + '</div>' +
        ('<div class="sa-email-activity-loader-row">' + operationalBlock() + '<div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + operationalBlock() + operationalBlock() + operationalBlock('is-action') + '</div>').repeat(6) + '</div>' +
        '<div class="sa-email-activity-loader-pagination">' + operationalBlock('is-short') + '<div>' + operationalBlock('is-page') + operationalBlock('is-page') + operationalBlock('is-page') + '</div></div>',
        'Loading email delivery history');
    },
    showCommunicationLookup: function (target) {
      return showOperationalLoader(target, 'is-communication-lookup',
        ('<div class="sa-communication-lookup-row">' + operationalBlock('is-avatar') + '<div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-chevron') + '</div>').repeat(4),
        'Searching communication recipients');
    },
    showStaffProfile: function (target) {
      return showOperationalLoader(target, 'is-staff-profile',
        '<div class="sa-staff-profile-loader-photo">' + operationalBlock('is-avatar') + '<div>' + operationalBlock('is-button') + operationalBlock('is-title') + operationalBlock('is-short') + '</div></div>' +
        '<div class="sa-staff-profile-loader-fields">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(8) + '</div>' +
        '<div class="sa-staff-profile-loader-divider">' + operationalBlock('is-title') + '</div>' +
        '<div class="sa-staff-profile-loader-fields is-two-columns">' + ('<div>' + operationalBlock('is-label') + operationalBlock('is-control') + '</div>').repeat(4) + '</div>',
        'Loading staff profile');
    },
    showRolePermissions: function (target) {
      return showOperationalLoader(target, 'is-role-permissions',
        operationalBlock('is-context') +
        '<section class="sa-role-permissions-loader-designation">' + operationalBlock('is-label') + operationalBlock('is-control') + operationalBlock('is-help') + '</section>' +
        '<div class="sa-role-permissions-loader-heading">' + operationalBlock('is-title') + operationalBlock('is-action') + '</div>' +
        '<div class="sa-role-permissions-loader-grid">' + ('<article>' + operationalBlock('is-checkbox') + operationalBlock('is-title') + '</article>').repeat(10) + '</div>',
        'Loading role permissions');
    },
    showGradingSchemes: function (target) {
      var categoryRows = ('<div class="sa-grading-scheme-loader-category"><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + '</div>').repeat(3);
      var card = '<article class="sa-grading-scheme-loader-card">' +
        '<header><div>' + operationalBlock('is-title') + operationalBlock('is-short') + '</div>' + operationalBlock('is-pill') + '</header>' +
        '<section><div class="sa-grading-scheme-loader-section-head">' + operationalBlock('is-label') + operationalBlock('is-pill') + '</div><div class="sa-grading-scheme-loader-categories">' + categoryRows + '</div></section>' +
        '<footer><div class="sa-grading-scheme-loader-total">' + operationalBlock('is-label') + operationalBlock('is-value') + '</div>' + operationalBlock('is-control') + '<div class="sa-grading-scheme-loader-actions">' + operationalBlock('is-button') + operationalBlock('is-button') + '</div></footer>' +
        '</article>';
      return showOperationalLoader(target, 'is-grading-schemes',
        '<div class="sa-grading-schemes-loader-grid">' + card.repeat(3) + '</div>',
        'Loading grading schemes');
    },
    showManualExamRows: function (target) {
      return showOperationalTableRows(target, 8, 5, 'sa-manual-exam-loader-row');
    },
    showPerformanceAnalyticsRows: function (target) {
      return showOperationalTableRows(target, 6, 6, 'sa-performance-analytics-loader-row');
    },
    hide: function (target) {
      if (typeof target === 'string') target = document.querySelector(target);
      if (!target) return;
      target.classList.remove('is-operational-loading');
      target.removeAttribute('aria-busy');
      target.querySelectorAll(':scope > .sa-operational-loading-shell').forEach(function (node) { node.remove(); });
    }
  };

})();
