(function () {
  'use strict';

  function cleanModuleName(moduleUrl) {
    return String(moduleUrl || '')
      .split('?')[0]
      .replace(/^.*\//, '')
      .replace(/\.php$/, '')
      .replace(/-/g, '_');
  }

  function block(className) {
    return '<span class="sa-page-loader-block ' + (className || '') + '"></span>';
  }

  function alumniLoader() {
    var savedLayout = 'card';
    try { savedLayout = localStorage.getItem('scholaraims.alumni.layout') || 'card'; } catch (error) {}
    var listClass = savedLayout === 'list' ? ' is-list-view' : '';
    var cards = '';
    for (var index = 0; index < 6; index++) {
      cards += '<article class="sa-alumni-loader-card">' +
        '<div class="sa-alumni-loader-person">' + block('is-avatar') + '<div>' + block('is-name') + block('is-short') + '</div></div>' +
        '<div>' + block('is-label') + block('is-medium') + '</div>' +
        '<div>' + block('is-badge') + block('is-medium') + '</div>' +
        '<div>' + block('is-label') + block('is-short') + '</div>' +
        '<div>' + block('is-label') + block('is-medium') + '</div>' +
        '<div>' + block('is-badge') + block('is-badge') + '</div>' +
        '<div class="sa-alumni-loader-action">' + block('is-action') + '</div>' +
      '</article>';
    }

    return '<div class="sa-module-page alumni-page sa-alumni-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Alumni Directory">' +
      '<div class="sa-alumni-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div class="sa-alumni-loader-header-actions">' + block('is-toggle') + block('is-export') + '</div></div>' +
      '<section class="sa-alumni-loader-kpis">' +
        ('<article><span class="sa-alumni-loader-icon"></span><div>' + block('is-label') + block('is-value') + '</div></article>').repeat(4) +
      '</section>' +
      '<div class="sa-alumni-loader-filters">' + block('is-search') + '<div class="sa-alumni-loader-actions">' + block('is-button').repeat(2) + '</div><div class="sa-alumni-loader-selects">' + block('is-filter').repeat(7) + '</div>' + '</div>' +
      '<div class="sa-alumni-loader-directory-head"><div>' + block('is-section-title') + block('is-short') + '</div>' + block('is-range') + '</div>' +
      '<div class="sa-alumni-loader-results' + listClass + '">' +
        '<div class="sa-alumni-loader-list-head">' + block().repeat(7) + '</div>' +
        '<div class="sa-alumni-loader-grid">' + cards + '</div>' +
      '</div>' +
      '<span class="visually-hidden">Loading alumni records...</span>' +
    '</div>';
  }

  function financeRegisterLoader(moduleUrl) {
    const page = cleanModuleName(moduleUrl);
    const title = {
      fee_invoices: 'fee invoices',
      bank_reconciliation: 'bank reconciliation',
      emergency_receipts: 'emergency receipts',
      student_fee_structure: 'student fees and concessions'
    }[page];
    const invoice = page === 'fee_invoices';
    const student = page === 'student_fee_structure';
    const metrics = '<div class="fin-metrics">' +
      ('<article>' + block('fin-label') + block('fin-value') + block('fin-caption') + '</article>').repeat(4) + '</div>';
    const filters = '<section class="fin-fields">' + (student
      ? block('fin-search') + block('fin-action')
      : block('fin-input').repeat(invoice ? 6 : 4)) + '</section>';
    const row = '<div>' + block().repeat(5) + '</div>';
    const register = '<section class="fin-register">' + block('fin-label') + row.repeat(6) + '</section>';
    return '<div class="sa-module-page fin-loading" role="status" aria-label="Loading ' + title + '">' +
      '<header><div>' + block('fin-title') + block('fin-description') + '</div>' +
      block('fin-action').repeat(invoice ? 2 : (student || page === 'emergency_receipts' ? 0 : 1)) + '</header>' +
      (student || invoice ? '' : metrics) +
      (page === 'emergency_receipts' ? '<div class="fin-split">' + filters + filters + '</div>' : filters) +
      register + '</div>';
  }

  function feeManagementLoader() {
    var rows = '';
    for (var index = 0; index < 6; index++) {
      rows += '<div class="sa-fee-management-loader-row">' + block('is-name') + block('is-badge') + block('is-medium') + block('is-money-cell') + block('is-status') + block('is-action') + '</div>';
    }
    return '<div class="sa-module-page finance-container sa-fee-management-loader" role="status" aria-live="polite" aria-label="Loading Fee Management">' +
      '<div class="sa-fee-management-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-header-action') + block('is-header-action') + '</div></div>' +
      '<div class="sa-fee-management-loader-subnav"><div>' + block('is-tab').repeat(3) + '</div><div>' + block('is-search') + block('is-filter') + block('is-toggle') + '</div></div>' +
      '<section class="sa-fee-management-loader-table"><div class="sa-fee-management-loader-table-head">' + block().repeat(6) + '</div>' + rows + '</section>' +
      '<span class="visually-hidden">Loading fee packages...</span>' +
    '</div>';
  }

  function studentAdmissionsLoader() {
    return '<div class="sa-module-page admissions-container sa-admissions-loader" role="status" aria-live="polite" aria-label="Loading Student Admissions">' +
      '<div class="sa-admissions-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action') + block('is-action') + '</div></div>' +
      '<div class="sa-admissions-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-icon') + '</div>' + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<section class="sa-admissions-loader-funnel"><div class="sa-admissions-loader-funnel-head">' + block('is-section-title') + block('is-yield') + '</div></section>' +
      '<div class="sa-admissions-loader-filters">' + block('is-filter').repeat(10) + block('is-filter-button') + '</div>' +
      '<section class="sa-admissions-loader-table"><div class="sa-admissions-loader-table-head">' + block().repeat(9) + '</div>' + ('<div class="sa-admissions-loader-row">' + block().repeat(9) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading admission records...</span>' +
    '</div>';
  }

  function attendanceRecordsLoader() {
    return '<div class="sa-module-page att-placeholder sa-attendance-records-loader" role="status" aria-live="polite" aria-label="Loading Subject Attendance Records">' +
      '<div class="sa-attendance-records-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action') + block('is-action') + '</div></div>' +
      '<div class="sa-attendance-records-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-icon') + '</div>' + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<div class="sa-attendance-records-loader-workspace"><aside>' + block('is-section-title') + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(6) + block('is-apply') + '</aside>' +
        '<section><div class="sa-attendance-records-loader-toolbar">' + block('is-section-title') + block('is-search') + '</div><div class="sa-attendance-records-loader-table-head">' + block().repeat(5) + '</div>' + ('<div class="sa-attendance-records-loader-row">' + block().repeat(5) + '</div>').repeat(6) + '</section>' +
      '</div><span class="visually-hidden">Loading attendance history...</span></div>';
  }

  function policyBody(workspace) {
    const dashboard = workspace === 'overview';
    const stats = dashboard ? '<div class="sap-stats">' +
      ('<div>' + block('sap-icon') + '<div>' + block('sap-value') + block('sap-line') + '</div></div>').repeat(4) + '</div>' : '';
    const filters = workspace === 'policies' ? '<div class="sap-filters">' + block('sap-input').repeat(2) + '</div>' : '';
    const actions = dashboard || workspace === 'policies' ? '' : block('sap-action').repeat(workspace === 'calendar' ? 2 : 1);
    const row = '<div class="sap-row"><div>' + block('sap-line') + block('sap-detail') + '</div>' + block('sap-pill') + '</div>';
    const panel = '<div class="sap-panel"><div class="sap-toolbar">' + block('sap-heading') + actions +
      '</div>' + filters + row.repeat(2) + '</div>';
    const overview = workspace === 'overview' && document.querySelector('#submenu-policy-steps [data-module$="workspace=calendar"]');
    return '<div class="sa-policy-loader" role="status" aria-label="Loading examination workspace">' +
      stats + (overview ? '<div class="sap-overview">' + panel.repeat(2) + '</div>' : panel) + '</div>';
  }

  function academicPoliciesLoader(url) {
    const workspace = new URL(url, document.baseURI).searchParams.get('workspace') || 'policies';
    if (workspace === 'assessments') return gradingSetupLoader();
    return '<div class="sa-module-page"><div class="sap-header" aria-hidden="true"><div>' +
      block('sap-title') + block('sap-subtitle') + '</div>' +
      (workspace === 'policies' ? block('sap-tools') : '') + '</div>' +
      policyBody(workspace) + '</div>';
  }

  function expenseManagementLoader() {
    return '<div class="sa-module-page finance-container sa-expense-loader" role="status" aria-live="polite" aria-label="Loading Expense Management">' +
      '<div class="sa-expense-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(3) + '</div></div>' +
      '<div class="sa-expense-loader-tabs">' + block('is-tab').repeat(2) + '</div>' +
      '<section class="sa-expense-loader-filters">' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(4) + '<div class="sa-expense-loader-filter-actions">' + block('is-button').repeat(2) + '</div><div class="sa-expense-loader-filter-context">' + block('is-badge') + block('is-medium') + '</div></section>' +
      '<div class="sa-expense-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-value') + block('is-context') + '</div>' + block('is-icon') + '</article>').repeat(4) + '</div>' +
      '<div class="sa-expense-loader-analytics"><section>' + block('is-section-title') + '<div class="sa-expense-loader-chart"></div></section><section>' + block('is-section-title') + block('is-category-row').repeat(5) + '</section></div>' +
      '<section class="sa-expense-loader-table"><div class="sa-expense-loader-table-head">' + block().repeat(7) + '</div>' + ('<div class="sa-expense-loader-row">' + block().repeat(7) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading expense records...</span></div>';
  }

  function payrollLoader() {
    return '<div class="sa-module-page finance-container sa-payroll-loader" role="status" aria-live="polite" aria-label="Loading Staff Payroll and EOBI">' +
      '<div class="sa-payroll-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-payroll-loader-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<div class="sa-payroll-loader-tabs">' + block('is-tab').repeat(8) + '</div>' +
      '<section class="sa-payroll-loader-register"><div class="sa-payroll-loader-register-head">' + block('is-section-title') + '<div>' + block('is-small-action').repeat(3) + '</div></div><div class="sa-payroll-loader-table-head">' + block().repeat(9) + '</div>' + ('<div class="sa-payroll-loader-row">' + block().repeat(9) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading payroll registers...</span></div>';
  }

  function daybookLoader() {
    return '<div class="sa-module-page finance-container sa-daybook-loader" role="status" aria-live="polite" aria-label="Loading Accounting Daybook">' +
      '<div class="sa-daybook-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-daybook-loader-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<div class="sa-daybook-loader-tabs">' + block('is-tab').repeat(6) + '</div>' +
      '<div class="sa-daybook-loader-summary"><section>' + block('is-section-title') + block('is-money') + block('is-context') + '</section><section>' + block('is-section-title') + block('is-money') + block('is-context') + '</section></div>' +
      '<section class="sa-daybook-loader-ledger"><div class="sa-daybook-loader-ledger-head">' + block('is-section-title') + '<div>' + block('is-date') + block('is-search') + '</div></div><div class="sa-daybook-loader-table-head">' + block().repeat(7) + '</div>' + ('<div class="sa-daybook-loader-row">' + block().repeat(7) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading accounting daybook...</span></div>';
  }

  function attendanceKioskLoader() {
    return '<div class="sa-module-page att-placeholder kiosk-page-wrap sa-kiosk-loader" role="status" aria-live="polite" aria-label="Loading card scanning">' +
      '<div class="sa-kiosk-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-date') + block('is-round').repeat(2) + '</div></div>' +
      '<div class="sa-kiosk-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-icon') + '</div>' + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<div class="sa-kiosk-loader-workspace"><div><section class="sa-kiosk-loader-scanner">' + block('is-live') + block('is-scan-icon') + block('is-section-title') + block('is-context') + '<div>' + block('is-mode').repeat(3) + '</div></section><section class="sa-kiosk-loader-windows">' + block('is-section-title') + block('is-window').repeat(3) + '</section></div>' +
      '<section class="sa-kiosk-loader-logs"><div class="sa-kiosk-loader-logs-head">' + block('is-section-title') + '<div>' + block('is-search') + block('is-refresh') + '</div></div><div class="sa-kiosk-loader-table-head">' + block().repeat(5) + '</div>' + ('<div class="sa-kiosk-loader-row">' + block().repeat(5) + '</div>').repeat(6) + '</section></div>' +
      '<span class="visually-hidden">Loading attendance scanner...</span></div>';
  }

  function exitAuthorizationsLoader() {
    return '<div class="sa-module-page att-placeholder exit-auth-page sa-exit-loader" role="status" aria-live="polite" aria-label="Loading Student Exit Authorizations">' +
      '<div class="sa-exit-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-exit-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-value') + '</div>' + block('is-icon') + block('is-context') + '</article>').repeat(4) + '</div>' +
      '<section class="sa-exit-loader-register"><div class="sa-exit-loader-filters">' + block('is-search') + block('is-filter') + block('is-button') + '</div><div class="sa-exit-loader-table-head">' + block().repeat(6) + '</div>' + ('<div class="sa-exit-loader-row">' + block().repeat(6) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading exit authorizations...</span></div>';
  }

  function sbteReportLoader() {
    return '<div class="sa-module-page finance-container sa-sbte-report-loader" role="status" aria-live="polite" aria-label="Loading SBTE Registration Report">' +
      '<div class="sa-sbte-report-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(2) + '</div></div>' +
      '<div class="sa-sbte-report-loader-tabs">' + block('is-tab').repeat(5) + '</div>' +
      '<section class="sa-sbte-report-loader-context">' + ('<div>' + block('is-label') + block('is-value') + block('is-context') + '</div>').repeat(3) + '</section>' +
      '<section class="sa-sbte-report-loader-filters">' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(9) + '</section>' +
      '<section class="sa-sbte-report-loader-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(6) + '</section>' +
      '<section class="sa-sbte-report-loader-table"><div class="sa-sbte-report-loader-table-head">' + block().repeat(8) + '</div>' + ('<div class="sa-sbte-report-loader-row">' + block().repeat(8) + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading SBTE registration records...</span></div>';
  }

  function sbteSummaryLoader() {
    return '<div class="sa-module-page finance-container sa-sbte-summary-loader" role="status" aria-live="polite" aria-label="Loading SBTE Technology and Class Summary">' +
      '<div class="sa-sbte-summary-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(2) + '</div></div>' +
      '<div class="sa-sbte-summary-loader-tabs">' + block('is-tab').repeat(2) + '</div>' +
      '<section class="sa-sbte-summary-loader-context">' + ('<div>' + block('is-label') + block('is-value') + block('is-context') + '</div>').repeat(3) + '</section>' +
      '<section class="sa-sbte-summary-loader-filters">' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(9) + '</section>' +
      '<section class="sa-sbte-summary-loader-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(6) + '</section>' +
      '<section class="sa-sbte-summary-loader-fees">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(4) + '</section>' +
      '<section class="sa-sbte-summary-loader-table"><div class="sa-sbte-summary-loader-table-head">' + block().repeat(13) + '</div>' + ('<div class="sa-sbte-summary-loader-row">' + block().repeat(13) + '</div>').repeat(5) + '</section>' +
      '<span class="visually-hidden">Loading SBTE technology summary...</span></div>';
  }

  function studentRosterLoader(academic = false) {
    const row = '<div class="adm-placeholder-row">' + block('is-avatar') + block().repeat(5) + '</div>';
    if (academic) {
      return '<div class="sa-module-page adm-roster-loader academic-placeholder" role="status" aria-label="Loading students">' +
        registrationToolHeaderLoader(1, false) +
        '<section class="adm-placeholder-filters">' + block('is-search') + block('is-field').repeat(8) + '</section>' +
        admissionStages(4) + '<section class="adm-placeholder-register">' + block('is-heading') + row.repeat(8) + '</section></div>';
    }
    return '<div class="sa-module-page adm-roster-loader" role="status" aria-label="Loading admission students">' +
      registrationToolHeaderLoader(1, false) +
      '<section class="adm-placeholder-filters">' + block('is-field').repeat(10) + '</section>' +
      admissionStages(4) + '<section class="adm-placeholder-register">' + block('is-heading') + row.repeat(6) + '</section></div>';
  }

  function admissionStages(count) {
    return '<div class="adm-placeholder-stages">' +
      ('<article>' + block('is-avatar') + '<div>' + block('is-total') + block('is-caption') + '</div></article>').repeat(count) + '</div>';
  }

  function admissionCollectFeesLoader() {
    return '<div class="sa-module-page sa-collect-fees-loader" role="status" aria-label="Loading fee lookup">' +
      '<section class="adm-placeholder-search">' + block('is-receipt') + block('is-heading') + block('is-label') +
      '<div>' + block('is-search') + block('is-button') + '</div>' + block('is-hint') + '</section></div>';
  }


  function auditLogsLoader() {
    return '<div class="sa-module-page sa-audit-logs-loader" role="status" aria-live="polite" aria-label="Loading Audit and Security records">' +
      '<div class="sa-audit-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(2) + block('is-refreshed') + '</div></div>' +
      '<div class="sa-audit-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-value') + '</div></article>').repeat(4) + '</div>' +
      '<div class="sa-audit-loader-tabs">' + block('is-tab').repeat(5) + '</div>' +
      '<section class="sa-audit-loader-panel"><div class="sa-audit-loader-filters">' + block('is-date').repeat(2) + block('is-search') + block('is-filter').repeat(5) + block('is-button') + block('is-advanced') + '</div>' +
      '<div class="sa-audit-loader-table-head">' + block().repeat(5) + '</div>' + ('<div class="sa-audit-loader-row"><div>' + block('is-avatar') + '<span>' + block('is-name') + block('is-short') + '</span></div>' + block('is-pill') + block('is-detail') + block('is-ip') + block('is-time') + '</div>').repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading audit history...</span></div>';
  }

  function systemBackupsLoader() {
    return '<div class="sa-module-page sa-system-backups-loader" role="status" aria-live="polite" aria-label="Loading System Backups">' +
      '<div class="sa-backups-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(2) + '</div></div>' +
      '<section class="sa-backups-loader-banner">' + block('is-icon') + '<div>' + block('is-section-title') + block('is-context') + '</div><div>' + block('is-label') + block('is-value') + '</div></section>' +
      '<div class="sa-backups-loader-cards">' + ['drive', 'schedule'].map(kind => '<article><div class="sa-backups-loader-card-head">' + block('is-icon') + block('is-section-title') + block('is-badge') + '</div>' + (kind === 'drive' ? block('is-context').repeat(2) + block('is-meter') : '<div class="sa-backups-loader-fields">' + block('is-control').repeat(2) + '</div>') + '<div class="sa-backups-loader-card-foot">' + block('is-control') + block('is-button') + '</div></article>').join('') + '</div>' +
      '<section class="sa-backups-loader-console"><div class="sa-backups-loader-console-head">' + block('is-tab').repeat(2) + block('is-search') + block('is-button') + '</div><div class="sa-backups-loader-table-head">' + block().repeat(7) + '</div>' + ('<div class="sa-backups-loader-row">' + block().repeat(7) + '</div>').repeat(5) + '</section>' +
      '<span class="visually-hidden">Loading backup health and archives...</span></div>';
  }

  function securityCenterLoader() {
    return '<div class="sa-module-page sa-security-center-loader" role="status" aria-live="polite" aria-label="Loading Security Center">' +
      '<div class="sa-security-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-security-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-value') + '</div></article>').repeat(3) + '</div>' +
      '<div class="sa-security-loader-tabs">' + block('is-tab').repeat(2) + '</div>' +
      '<section class="sa-security-loader-panel"><div class="sa-security-loader-toolbar">' + block('is-icon') + '<div>' + block('is-section-title') + block('is-context') + '</div>' + block('is-search') + '</div>' +
      '<div class="sa-security-loader-table-head">' + block().repeat(5) + '</div>' + ('<div class="sa-security-loader-row"><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-pill') + block('is-action') + '</div>').repeat(5) + '</section>' +
      '<span class="visually-hidden">Loading security sessions and alerts...</span></div>';
  }

  function institutionProfileLoader() {
    var panelHead = '<div class="sa-profile-loader-section-head">' + block('is-icon') + block('is-section-title') + '</div>';
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var card = '<article class="sa-profile-loader-panel">' + block('is-preview') + panelHead + '</article>';
    var panel = '<section class="sa-profile-loader-panel"><div class="sa-profile-loader-section-head">' + block('is-icon') + block('is-section-title') + block('is-save') + '</div><div class="sa-profile-loader-fields">' + field.repeat(4) + '</div></section>';
    return '<div class="sa-module-page sa-institution-profile-loader" role="status" aria-live="polite" aria-label="Loading Institution Profile">' +
      '<section class="sa-profile-loader-hero"><div>' + block('is-title') + block('is-pill') + '</div></section>' +
      '<nav class="sa-profile-loader-tabs">' + block('is-tab').repeat(7) + '</nav>' +
      '<div class="sa-profile-loader-brand-grid">' + card.repeat(3) + '</div>' +
      '<div class="sa-profile-loader-content">' + panel.repeat(2) + '</div>' +
      '<span class="visually-hidden">Loading institution settings...</span></div>';
  }

  function moduleManagementLoader() {
    var row = '<div class="sa-modules-loader-row"><div>' + block('is-icon') + '<span>' + block('is-name') + block('is-short') + '</span></div>' + block('is-pill') + block('is-status') + block('is-toggle') + block('is-action') + '</div>';
    var section = '<section class="sa-modules-loader-section"><div class="sa-modules-loader-table-head">' + block().repeat(5) + '</div>';
    return '<div class="sa-module-page sa-module-management-loader" role="status" aria-live="polite" aria-label="Loading module configuration">' +
      registrationToolHeaderLoader(1) + '<div class="sa-modules-loader-tabs">' + block('is-tab').repeat(3) + '</div>' +
      section + row.repeat(4) + '</section>' + section + row.repeat(3) + '</section>' +
      '<span class="visually-hidden">Loading module configuration...</span></div>';
  }

  function promotionManagementLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var head = '<div class="sa-promotion-loader-card-head">' + block('is-icon') + block('is-section-title');
    return '<div class="sa-module-page sa-promotion-management-loader" role="status" aria-live="polite" aria-label="Loading Promotion Management">' +
      '<div class="sa-promotion-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-promotion-loader-modes">' + block().repeat(3) + '</div>' +
      '<div class="sa-promotion-loader-config">' +
        '<section>' + head + block('is-action') + '</div><div class="sa-promotion-loader-fields">' + field.repeat(6) + '</div>' + block('is-filter') + '</section>' +
        '<section>' + head + '</div><div class="sa-promotion-loader-fields is-target">' + field + block('is-hint') + field.repeat(2) + '</div>' + block('is-preview') + '</section>' +
      '</div>' +
      '<section class="sa-promotion-loader-table"><div class="sa-promotion-loader-toolbar">' + block('is-context') + block('is-pill') + '</div><div class="sa-promotion-loader-table-head">' + block().repeat(8) + '</div>' + ('<div class="sa-promotion-loader-row">' + block().repeat(8) + '</div>').repeat(5) + '</section>' +
      '<div class="sa-promotion-loader-summary">' + block('is-count') + block('is-execute') + '</div>' +
      '<span class="visually-hidden">Loading promotion workspace...</span></div>';
  }

  function classesLoader() {
    var sectionChip = '<span class="sa-classes-loader-chip">' + block('is-name') + block('is-short') + '</span>';
    var card = '<article class="sa-classes-loader-card"><header>' + block('is-icon') + '<div>' + block('is-name') + block('is-short') + '</div>' + block('is-action') + '</header><div class="sa-classes-loader-chips">' + sectionChip.repeat(3) + '</div></article>';
    return '<div class="sa-module-page sa-classes-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Classes and Sections">' +
      '<div class="sa-classes-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-classes-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-value') + block('is-label') + '</div></article>').repeat(4) + '</div>' +
      '<section class="sa-classes-loader-map"><div class="sa-classes-loader-map-head"><div>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span></div>' + block('is-pill') + '</div><div class="sa-classes-loader-grid">' + card.repeat(4) + '</div></section>' +
      '<span class="visually-hidden">Loading class and section map...</span></div>';
  }

  function subjectsLoader() {
    var card = '<article class="sa-subjects-loader-card">' + block('is-icon') + '<div>' + block('is-name') + '<div>' + block('is-pill') + block('is-pill') + '</div>' + block('is-context') + '</div>' + block('is-action') + '</article>';
    return '<div class="sa-module-page sa-subjects-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Academic Subjects">' +
      '<div class="sa-subjects-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action').repeat(2) + '</div>' +
      '<div class="sa-subjects-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-value') + block('is-label') + '</div></article>').repeat(4) + '</div>' +
      '<section class="sa-subjects-loader-panel"><div class="sa-subjects-loader-panel-head"><div>' + block('is-section-title') + block('is-context') + '</div>' + block('is-search') + '</div><div class="sa-subjects-loader-filters">' + block('is-control').repeat(5) + '</div><div class="sa-subjects-loader-results">' + block('is-context') + block('is-toggle') + '</div><div class="sa-subjects-loader-grid">' + card.repeat(6) + '</div></section>' +
      '<span class="visually-hidden">Loading subject catalog...</span></div>';
  }

  function timetableLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var view = new URLSearchParams(query).get('view') || 'class';
    var content;
    if (view === 'availability') {
      content = '<section class="sa-timetable-loader-heatmap"><div class="sa-timetable-loader-heatmap-head">' + block('is-section-title') + '</div><div class="sa-timetable-loader-heatmap-grid">' + block().repeat(65) + '</div></section>';
    } else {
      var day = '<article class="sa-timetable-loader-day"><header>' + block('is-name') + '</header>' + ('<div>' + block('is-pill') + block('is-name') + block('is-short') + '</div>').repeat(3) + '</article>';
      content = '<div class="sa-timetable-loader-mobile-tabs">' + block('is-tab').repeat(7) + '</div><div class="sa-timetable-loader-grid">' + day.repeat(7) + '</div>';
    }
    return '<div class="sa-module-page sa-timetable-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Timetable">' +
      '<div class="sa-timetable-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div></div><div class="sa-timetable-loader-controls">' + block('is-toggle') + block('is-action') +
      '<div class="sa-timetable-loader-fields">' + block('is-control').repeat(view === 'class' ? 4 : 2) + '</div></div>' + content +
      '<span class="visually-hidden">Loading timetable...</span></div>';
  }

  function libraryRegisterTitle() {
    return '<div class="lib-placeholder-title">' + block('is-icon') + block('is-name') + block('is-count') + '</div>';
  }

  function libraryBooksLoader() {
    var row = '<div class="sa-library-loader-row">' + block('is-check') + '<div>' + block('is-icon') + '<span>' + block('is-name') + block('is-short') + '</span></div>' + block('is-code') + block('is-pill') + block('is-location') + block('is-status') + block('is-price') + block('is-action') + '</div>';
    return '<div class="sa-module-page sa-library-loader" role="status" aria-live="polite" aria-label="Loading Library Book Inventory">' +
      '<div class="sa-library-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(3) + '</div></div>' +
      '<section class="sa-library-loader-toolbar"><div>' + block('is-search') + block('is-control').repeat(6) + '</div>' + block('is-context') + '</section>' +
      '<section class="sa-library-loader-table">' + libraryRegisterTitle() + '<div class="sa-library-loader-table-head">' + block().repeat(8) + '</div>' + row.repeat(7) + '</section>' +
      '<span class="visually-hidden">Loading library catalog...</span></div>';
  }

  function learningRegisterLoader(label, title) {
    var row = '<div class="sa-learning-register-loader-row"><div>' + block('is-icon') + '<span>' + block('is-name') + block('is-short') + '</span></div><div>' + block('is-pill') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-status') + block('is-action') + '</div>';
    return '<div class="sa-module-page sa-learning-register-loader is-' + label + '" role="status" aria-live="polite" aria-label="Loading ' + title + '">' +
      '<div class="learn-placeholder-head"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-button') + '</div>' +
      '<div class="learn-placeholder-filters"><div>' + block('is-icon') + block('is-name') + block('is-pill') + '</div><div>' + block('is-control').repeat(3) + block('is-search') + '</div></div>' +
      '<section class="sa-learning-register-loader-table"><div class="sa-learning-register-loader-table-head">' + block().repeat(6) + '</div>' + row.repeat(7) + '</section>' +
      '<span class="visually-hidden">Loading ' + title + '...</span></div>';
  }

  function homeworkLoader() { return learningRegisterLoader('homework', 'Assignments'); }
  function onlineClassesLoader() { return learningRegisterLoader('online-classes', 'Online Classes'); }
  function quizzesLoader() { return learningRegisterLoader('quizzes', 'Quizzes'); }

  function performanceLoader() {
    var filter = '<div>' + block('is-label') + block('is-control') + '</div>';
    return '<div class="sa-module-page sa-performance-loader" role="status" aria-live="polite" aria-label="Loading performance analytics">' +
      '<div class="sa-performance-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(2) + '</div></div>' +
      '<div class="sa-performance-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-value') + block('is-context') + '</div>' + block('is-icon') + '</article>').repeat(4) + '</div>' +
      '<section class="sa-performance-loader-filters"><div class="sa-performance-loader-filter-head">' + block('is-section-title') + '</div><div class="sa-performance-loader-filter-grid">' + filter.repeat(6) + '<div class="sa-performance-loader-filter-actions">' + block('is-button').repeat(2) + '</div></div><div>' + block('is-context') + '</div></section>' +
      '<div class="sa-performance-loader-charts"><section>' + block('is-section-title') + block('is-chart') + '</section><section>' + block('is-section-title') + ('<div class="sa-performance-loader-breakdown">' + block('is-pill') + block('is-bar') + '</div>').repeat(4) + '</section></div>' +
      '<section class="sa-performance-loader-grades"><div>' + block('is-section-title') + block('is-pill') + '</div>' + block('is-bar') + '<div>' + block('is-grade').repeat(6) + '</div></section>' +
      '<section class="sa-performance-loader-roster"><div>' + block('is-section-title') + block('is-search') + '</div><div class="sa-performance-loader-table-head">' + block().repeat(6) + '</div>' + ('<div class="sa-performance-loader-row">' + block().repeat(6) + '</div>').repeat(5) + '</section>' +
      '<span class="visually-hidden">Loading performance analytics...</span></div>';
  }

  function dashboardHomeLoader(moduleUrl) {
    const config = window.appRouterConfig?.dashboard || {};
    const params = new URLSearchParams(String(moduleUrl).split('?')[1] || '');
    const route = cleanModuleName(moduleUrl);
    const requested = route === 'examination_dashboard' ? 'examinations'
      : route === 'finance_dashboard' ? 'finance' : (params.get('view') || '').toLowerCase();
    const layouts = ['super_admin', 'faculty', 'finance', 'admissions', 'library', 'examinations'];
    const allowed = config.views || layouts;
    const key = requested === 'executive' ? 'super_admin' : requested;
    const selected = allowed.includes(key) ? key : config.defaultView;
    const view = layouts.includes(selected) ? selected : 'super_admin';
    const tabs = allowed.length > 1 ? block('dash-tab').repeat(allowed.length) : '';
    const desk = view === 'finance' && params.get('mode') === 'desk';
    const tools = { examinations: 9, library: 3, admissions: 4, finance: 2 }[view] || 0;
    const count = ['admissions', 'library'].includes(view) ? 6 : 4;
    const metric = '<article><div>' + block('dash-label') + block('dash-value') + block('dash-context') + '</div>' + block('dash-icon') + '</article>';
    const list = ('<div class="dash-row">' + block('dash-icon') + block('dash-label') + block('dash-number') + '</div>').repeat(4);
    const chart = '<div class="dash-chart">' + block('dash-column').repeat(6) + '</div>';
    const ring = '<div class="dash-distribution">' + block('dash-ring') + '<div>' + list + '</div></div>';
    const tiles = '<div class="dash-tiles">' + block('dash-tile').repeat(6) + '</div>';
    const panels = {
      super_admin: [chart, ring, chart, list],
      faculty: [tiles, list, list, list],
      finance: desk ? [tiles, list] : [chart, ring],
      admissions: [tiles, list],
      library: ['<div class="dash-tiles">' + block('dash-tile').repeat(4) + '</div>', list],
      examinations: [list, list]
    };
    const cards = '<div class="dash-metrics">' + metric.repeat(count) + '</div>';
    return '<div class="sa-dashboard-home-loader is-' + view + '" role="status" aria-label="Loading dashboard">' +
      '<div class="dash-banner">' + block('dash-date') + block('dash-heading') + block('dash-caption') + '</div>' +
      '<div class="dash-nav"><div>' + tabs + '</div>' + (view === 'examinations' ? '' : block('dash-button')) + '</div>' +
      (tools ? '<div class="dash-tools">' + (['library', 'admissions'].includes(view) ? block('dash-label') : '') + block('dash-tool').repeat(tools) + '</div>' : '') +
      (view === 'examinations' ? '' : cards) +
      '<div class="dash-panels">' + panels[view].map(body => '<section>' + block('dash-heading') + body + '</section>').join('') + '</div>' +
      (view === 'admissions' ? '<div class="dash-panels"><section>' + block('dash-heading') + list + '</section></div>' : '') +
      (view === 'library' ? '<div class="dash-panels"><section>' + block('dash-heading') + chart + '</section></div>' : '') +
      (view === 'examinations' ? '<div class="dash-metrics">' + metric.repeat(6) + '</div>' : '') +
    '</div>';
  }

  function approvalsLoader() {
    var row = '<div class="sa-approvals-loader-row"><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-pill') + '<div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-pill') + block('is-pill') + block('is-action') + '</div>';
    return '<div class="sa-module-page sa-approvals-loader" role="status" aria-live="polite" aria-label="Loading My Approvals">' +
      '<div class="sa-approvals-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div></div>' +
      '<div class="sa-approvals-loader-tabs">' + block('is-tab').repeat(5) + '</div>' +
      '<section class="sa-approvals-loader-panel"><div class="sa-approvals-loader-toolbar"><div>' +
      block('is-icon') + block('is-heading') + '</div>' + block('is-search') + '</div>' +
      '<div class="sa-approvals-loader-table-head">' + block().repeat(8) + '</div>' + row.repeat(6) + '</section>' +
      '<span class="visually-hidden">Loading approval queue...</span></div>';
  }

  function admissionFormVouchersLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var row = '<div class="sa-intake-loader-row"><div>' + block('is-name') + block('is-short').repeat(2) + '</div><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-pill') + '</div><div>' + block('is-value') + block('is-pill') + '</div><div>' + block('is-name') + block('is-short').repeat(2) + '</div><div>' + block('is-pill') + block('is-short') + '</div>' + block('is-action') + '</div>';
    return '<div class="sa-module-page finance-container sa-intake-loader" role="status" aria-live="polite" aria-label="Loading Admission Intake">' +
      '<div class="sa-intake-loader-header"><div>' + block('is-title') + block('is-subtitle').repeat(2) + '</div><div>' + block('is-action').repeat(3) + '</div></div>' +
      admissionStages(5) +
      '<section class="sa-intake-loader-panel"><div class="sa-intake-loader-filters">' + field.repeat(10) + '<div class="sa-intake-loader-filter-actions">' + block('is-button').repeat(2) + '</div></div>' +
      '<div class="sa-intake-loader-meta">' + block('is-context').repeat(2) + '</div><div class="sa-intake-loader-table-head">' + block().repeat(8) + '</div>' + row.repeat(6) + '<div class="sa-intake-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section>' +
      '<span class="visually-hidden">Loading admission form vouchers...</span></div>';
  }

  function admissionReportsLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    const requested = new URLSearchParams(query).get('report_view');
    const view = ['workflow', 'comparison'].includes(requested) ? requested : 'funnel';
    var filterCount = view === 'workflow' ? 7 : (view === 'comparison' ? 9 : 6);
    var summaryCount = view === 'comparison' ? 5 : 6;
    var columns = view === 'workflow' ? 7 : (view === 'comparison' ? 7 : 8);
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var table = '<section class="sa-admission-reports-loader-table"><div><div>' + block('is-section-title') + block('is-context') + '</div>' + block('is-pill') + '</div><div class="sa-admission-reports-loader-table-head">' + block().repeat(columns) + '</div>' + ('<div class="sa-admission-reports-loader-row is-' + columns + '-columns">' + block().repeat(columns) + '</div>').repeat(5) + '</section>';
    return '<div class="sa-module-page finance-container sa-admission-reports-loader is-' + view + '" role="status" aria-live="polite" aria-label="Loading Admission Reports">' +
      '<div class="sa-admission-reports-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(3) + '</div></div>' +
      '<nav class="sa-admission-reports-loader-tabs">' + block('is-tab').repeat(3) + '</nav>' +
      '<section class="sa-admission-reports-loader-context">' + block('is-context').repeat(3) + '</section>' +
      '<section class="sa-admission-reports-loader-filters"><div>' + block('is-section-title') + block('is-pill') + '</div><div class="sa-admission-reports-loader-filter-grid">' + field.repeat(filterCount) + block('is-button') + '</div></section>' +
      '<section class="sa-admission-reports-loader-summary">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(summaryCount) + '</section>' + table + (view === 'funnel' ? table : '') +
      '<span class="visually-hidden">Loading admission reporting data...</span></div>';
  }

  function libraryHeaderLoader(title, actions) {
    return '<div class="sa-library-phase-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div><div>' + block('is-action').repeat(actions) + '</div></div>';
  }

  function libraryTransactionsLoader() {
    var row = '<div class="sa-library-transactions-loader-row"><div>' + block('is-icon') + '<span>' + block('is-name') + block('is-short') + '</span></div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-date') + block('is-date') + block('is-status') + '<div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-action').repeat(2) + '</div></div>';
    return '<div class="sa-module-page sa-library-transactions-loader" role="status" aria-live="polite" aria-label="Loading Library Transactions">' +
      libraryHeaderLoader('Library Transactions', 3) + '<section class="sa-library-transactions-loader-toolbar">' + block('is-control') + '<div>' + block('is-search') + block('is-control') + '</div></section>' +
      '<section class="sa-library-transactions-loader-table">' + libraryRegisterTitle() + '<div class="sa-library-transactions-loader-table-head">' + block().repeat(7) + '</div>' + row.repeat(7) + '<div class="sa-library-transactions-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section>' +
      '<span class="visually-hidden">Loading lending records...</span></div>';
  }

  function libraryAuditLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var sessionMode = Number(new URLSearchParams(query).get('session_id') || 0) > 0;
    var sessionRow = '<div class="sa-library-audit-loader-session-row"><div>' + block('is-name') + block('is-short') + '</div><div>' + block('is-name') + block('is-short') + '</div>' + block('is-status') + block('is-value').repeat(2) + '<div>' + block('is-pill').repeat(2) + '</div>' + block('is-pill') + block('is-action') + '</div>';
    var workbench = '<section class="sa-library-audit-loader-overview"><div><div>' + block('is-section-title') + block('is-context') + '</div>' + block('is-action') + '</div>' + block('is-progress') + '<div class="sa-library-audit-loader-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(4) + '</div></section>' +
      '<section class="sa-library-audit-loader-scanner">' + block('is-search') + block('is-control') + '</section><section class="sa-library-audit-loader-items"><div>' + block('is-tab').repeat(5) + '</div><div class="sa-library-audit-loader-items-head">' + block().repeat(8) + '</div>' + ('<div class="sa-library-audit-loader-item-row">' + block().repeat(8) + '</div>').repeat(6) + '</section>';
    var sessions = '<section class="sa-library-audit-loader-sessions">' + libraryRegisterTitle() + '<div class="sa-library-audit-loader-sessions-head">' + block().repeat(8) + '</div>' + sessionRow.repeat(6) + '</section>';
    return '<div class="sa-module-page sa-library-audit-loader' + (sessionMode ? ' is-workbench' : '') + '" role="status" aria-live="polite" aria-label="Loading Library Stock Audit">' + libraryHeaderLoader('Library Audit', sessionMode ? 2 : 1) + (sessionMode ? workbench : sessions) + '<span class="visually-hidden">Loading stock audit...</span></div>';
  }

  function staffLibraryLoader() {
    var catalogRow = '<div class="sa-staff-library-loader-row"><div>' + block('is-icon') + '<span>' + block('is-name') + block('is-short') + '</span></div>' + block('is-code') + block('is-pill') + block('is-location') + block('is-status') + '</div>';
    return '<div class="sa-module-page sa-staff-library-loader" role="status" aria-live="polite" aria-label="Loading My Library Portal">' +
      libraryHeaderLoader('Staff Library', 0) + '<section class="sa-staff-library-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-value') + block('is-context') + '</div>' + block('is-icon') + '</article>').repeat(3) + '</section>' +
      '<nav class="sa-staff-library-loader-tabs">' + block('is-tab').repeat(2) + '</nav><section class="sa-staff-library-loader-filters">' + block('is-search') + block('is-control') + block('is-button') + '</section>' +
      '<section class="sa-staff-library-loader-table"><div class="sa-staff-library-loader-table-head">' + block().repeat(5) + '</div>' + catalogRow.repeat(7) + '</section>' +
      '<span class="visually-hidden">Loading staff library portal...</span></div>';
  }

  function registrationToolHeaderLoader(actionCount, breadcrumb) {
    return '<div class="sa-registration-tool-loader-header"><div>' + block('is-title') + block('is-subtitle') + (breadcrumb === false ? '' : block('is-breadcrumb')) + '</div><div>' + block('is-action').repeat(actionCount || 0) + '</div></div>';
  }

  function rollNumberSettingsLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    return '<div class="sa-module-page sa-roll-settings-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Roll Number & Shift">' +
      registrationToolHeaderLoader(0, false) +
      '<nav class="sa-roll-settings-loader-tabs">' + block('is-tab').repeat(4) + '</nav>' +
      '<div class="sa-roll-settings-loader-grid"><section class="sa-roll-settings-loader-form"><div class="sa-registration-tool-loader-card-head">' + block('is-section-title') + block('is-pill') + '</div>' + field.repeat(2) + '<div class="sa-roll-settings-loader-field-grid">' + field.repeat(3) + '</div>' + block('is-toggle') + block('is-button') + '</section>' +
      '<aside class="sa-roll-settings-loader-preview"><div class="sa-roll-settings-loader-hero">' + block('is-pill') + block('is-roll') + '</div><div class="sa-roll-settings-loader-simulator">' + block('is-section-title') + field.repeat(3) + '<div class="sa-roll-settings-loader-shifts">' + block('is-shift').repeat(3) + '</div></div></aside></div>' +
      '<span class="visually-hidden">Loading roll number settings...</span></div>';
  }

  function admitCardBuilderLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    return '<div class="sa-module-page sa-admit-builder-loader" role="status" aria-live="polite" aria-label="Loading Admit Card Designer">' +
      registrationToolHeaderLoader(3) + '<div class="sa-designer-loader-grid"><section class="sa-designer-loader-panel"><nav class="sa-designer-loader-tabs">' + block('is-tab').repeat(4) + '</nav><div class="sa-designer-loader-fields">' + field.repeat(6) + '</div><div class="sa-designer-loader-footer">' + block('is-button') + '</div></section>' +
      '<aside class="sa-designer-loader-preview"><div class="sa-designer-loader-toolbar">' + block('is-pill') + block('is-tools') + '</div><div class="sa-admit-builder-loader-card"><div>' + block('is-logo') + block('is-heading') + '</div><div class="sa-admit-builder-loader-body">' + block('is-photo') + '<div>' + block('is-line').repeat(6) + '</div></div>' + block('is-notice') + '</div></aside></div>' +
      '<span class="visually-hidden">Loading admit card designer...</span></div>';
  }

  function idCardBuilderLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    return '<div class="sa-module-page sa-id-builder-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Student ID Card Designer">' +
      registrationToolHeaderLoader(2, false) + '<div class="sa-designer-loader-grid"><section class="sa-designer-loader-panel"><nav class="sa-designer-loader-tabs">' + block('is-tab').repeat(4) + '</nav><div class="sa-designer-loader-fields">' + field.repeat(7) + '</div><div class="sa-designer-loader-footer">' + block('is-button') + '</div></section>' +
      '<aside class="sa-designer-loader-preview"><div class="sa-designer-loader-toolbar">' + block('is-pill') + block('is-tools') + '</div><div class="sa-id-builder-loader-cards"><div>' + block('is-photo') + block('is-heading') + block('is-line').repeat(4) + '</div><div>' + block('is-heading') + block('is-line').repeat(6) + '</div></div></aside></div>' +
      '<section class="sa-id-builder-loader-batch"><div>' + block('is-section-title') + block('is-context') + '</div><div>' + block('is-control') + block('is-control') + block('is-button') + '</div></section>' +
      '<span class="visually-hidden">Loading student ID card designer...</span></div>';
  }

  function qrGeneratorLoader() {
    var controlCard = '<section class="sa-qr-loader-control-card"><div class="sa-registration-tool-loader-card-head">' + block('is-section-title') + block('is-pill') + '</div><div class="sa-qr-loader-fields">' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(4) + '</div></section>';
    return '<div class="sa-module-page sa-qr-generator-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Bulk QR Generator">' +
      registrationToolHeaderLoader(2, false) + '<div class="sa-qr-generator-loader-grid"><div>' + controlCard.repeat(3) + '</div><aside class="sa-qr-generator-loader-canvas"><div class="sa-designer-loader-toolbar">' + block('is-pill').repeat(3) + block('is-tools') + '</div><div class="sa-qr-generator-loader-sheet">' + block('is-qr').repeat(30) + '</div></aside></div>' +
      '<span class="visually-hidden">Loading bulk QR generator...</span></div>';
  }

  function departmentsLoader() {
    var metric = '<article>' + block('is-icon') + '<div>' + block('is-value') + block('is-label') + block('is-context') + '</div></article>';
    var program = '<article class="sa-departments-loader-program"><div>' +
      block('is-name') + block('is-context') + block('is-detail') +
      '<div class="sa-departments-loader-years">' + block('is-year').repeat(3) + '</div>' +
      block('is-intake') + block('is-progress') + block('is-seats') + block('is-available') +
      '</div>' + block('is-menu') + '</article>';
    return '<div class="sa-module-page sa-departments-loader academic-placeholder" role="status" aria-live="polite" aria-label="Loading Academic Programs">' +
      '<div class="sa-departments-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</div>' +
      '<section class="sa-departments-loader-kpis">' + metric.repeat(8) + '</section>' +
      '<div class="sa-departments-loader-directory"><div class="sa-departments-loader-tools">' +
      '<div>' + block('is-title') + block('is-summary') + '</div>' + block('is-search') +
      '<div class="sa-departments-loader-fields">' + block('is-select').repeat(2) + '</div>' +
      '<div class="sa-departments-loader-results">' + block('is-count') + block('is-views') + '</div></div>' +
      '<section class="sa-departments-loader-group"><header>' + block('is-icon') + '<div>' +
      block('is-section-title') + block('is-context') + '</div>' + block('is-menu') + '</header>' +
      '<div class="sa-departments-loader-programs">' + program.repeat(12) + '</div></section></div>' +
      '<span class="visually-hidden">Loading academic programs...</span></div>';
  }

  function gradingSetupLoader() {
    var category = '<div>' + block('is-name') + block('is-value') + '</div>';
    var scheme = '<article class="sa-grading-setup-loader-card"><div>' + block('is-section-title') + block('is-pill') + '</div>' + block('is-context') + '<div class="sa-grading-setup-loader-categories">' + category.repeat(4) + '</div>' + block('is-progress') + '<div>' + block('is-button') + block('is-button') + '</div></article>';
    return '<div class="sa-module-page sa-grading-setup-loader" role="status" aria-live="polite" aria-label="Loading internal assessments">' +
      '<header class="learn-placeholder-head"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</header><section class="ia-loader-register"><nav class="sa-grading-setup-loader-tabs">' + block('is-tab').repeat(2) + block('is-create') + '</nav>' + block('is-guide') + '<section class="sa-grading-setup-loader-grid">' + scheme.repeat(3) + '</section></section>' +
      '<span class="visually-hidden">Loading internal assessments...</span></div>';
  }

  function registrationBuilderLoader() {
    var step = '<article class="sa-registration-builder-loader-step"><div>' + block('is-drag') + '<span>' + block('is-name') + block('is-pill') + '</span><span>' + block('is-action') + block('is-action') + '</span></div></article>';
    return '<div class="sa-module-page sa-registration-builder-loader" role="status" aria-live="polite" aria-label="Loading Admission Form Builder">' +
      registrationToolHeaderLoader(1, false) + '<div class="sa-modules-loader-tabs">' + block('is-tab').repeat(3) + '</div><section class="sa-registration-builder-loader-steps"><div class="sa-registration-builder-loader-card-head">' + block('is-section-title') + '<span>' + block('is-button') + block('is-button') + '</span></div>' + step.repeat(5) + '</section>' +
      '<span class="visually-hidden">Loading admission form builder...</span></div>';
  }

  function financeSettingsLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var tab = new URLSearchParams(query).get('tab') || 'voucher_bank';
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var content;
    if (tab === 'data_import') {
      content = '<div class="sa-finance-settings-loader-import"><div>' + block('is-icon') + block('is-section-title') + block('is-context') + block('is-button') + '</div><aside>' + block('is-section-title') + block('is-line').repeat(4) + '</aside></div>';
    } else if (tab === 'eobi_policy' || tab === 'tax_statutory') {
      content = '<div class="sa-finance-settings-loader-fields">' + field.repeat(4) + '</div><div class="sa-finance-settings-loader-table"><div>' + block().repeat(8) + '</div>' + ('<div>' + block().repeat(8) + '</div>').repeat(4) + '</div>';
    } else {
      content = '<div class="sa-finance-settings-loader-upload">' + block('is-icon') + block('is-control') + '</div><div class="sa-finance-settings-loader-fields">' + field.repeat(tab === 'challan_print' ? 8 : 4) + '</div>' + block('is-save');
    }
    return '<div class="sa-module-page sa-finance-settings-loader" role="status" aria-live="polite" aria-label="Loading Finance Settings">' +
      registrationToolHeaderLoader(0) + '<nav class="sa-finance-settings-loader-tabs">' + block('is-tab').repeat(7) + '</nav><section class="sa-finance-settings-loader-card"><div class="sa-finance-settings-loader-heading">' + block('is-icon') + '<div>' + block('is-section-title') + block('is-context') + '</div></div>' + content + '</section>' +
      '<span class="visually-hidden">Loading finance settings...</span></div>';
  }

  function communicationLoader(name, label, layout) {
    const header = layout === 'lookup' ? '' : '<header><div>' + block('comm-title') + block('comm-description') + '</div>'
      + block('comm-action') + '</header>';
    const rows = '<div class="comm-placeholder-row">' + block('comm-icon') + '<div>' + block('comm-line') + block('comm-short') + '</div>' + block('comm-tag') + '</div>';
    const toolbar = '<div class="comm-placeholder-bar">' + block('comm-short') + block('comm-field') + '</div>';
    const metrics = '<div class="comm-placeholder-stats">' + ('<div>' + block('comm-icon') + block('comm-short') + '</div>').repeat(4) + '</div>';
    const body = layout === 'lookup'
      ? '<section>' + block('comm-icon') + block('comm-title') + block('comm-description') + block('comm-short')
        + '<div class="comm-lookup-controls">' + block('comm-field') + block('comm-action') + '</div>' + block('comm-short') + '</section>'
      : layout === 'timeline'
      ? '<section><div class="comm-placeholder-row">' + block('comm-icon') + '<div>' + block('comm-short') + block('comm-line') + '</div>' + block('comm-tag') + '</div>'
        + '<div class="history-placeholder-stats">' + (block('comm-short')).repeat(4) + '</div></section>'
        + '<section><div class="comm-placeholder-bar">' + block('comm-short') + block('comm-tag') + '</div>' + rows.repeat(3) + '</section>'
      : (layout === 'monitor' ? block('comm-description') + metrics : '')
        + '<section>' + toolbar + rows.repeat(layout === 'monitor' ? 5 : 3) + '</section>';
    return '<div class="sa-module-page comm-placeholder sa-' + name + '-loader comm-' + layout
      + '" role="status" aria-label="Loading ' + label + '">' + header + body + '</div>';
  }

  function announcementsLoader() {
    return communicationLoader('announcements', 'announcements', 'notices');
  }

  function emailCenterLoader() {
    return communicationLoader('email-center', 'email center', 'monitor');
  }

  function smsReportLoader(moduleUrl) {
    const params = new URLSearchParams(String(moduleUrl || '').split('?')[1] || '');
    const selected = Number(params.get('student_id') || params.get('user_id') || 0) > 0 || Boolean(params.get('phone'));
    return communicationLoader('sms-report', 'communication logs', selected ? 'timeline' : 'lookup');
  }

  function staffProfileLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var dossier = Number(new URLSearchParams(query).get('id') || 0) > 0;
    var hero = '<section class="sa-staff-profile-loader-hero"><div>' + block('is-avatar') + '<span>' + block('is-title') + block('is-pill') + '<i>' + block('is-context') + block('is-context') + '</i></span></div>' + (dossier ? '<div class="sa-staff-profile-loader-facts">' + block('is-line').repeat(4) + '</div>' : '') + '</section>';
    if (dossier) {
      return '<div class="sa-module-page sa-staff-profile-loader is-dossier" role="status" aria-live="polite" aria-label="Loading Staff HR Dossier">' + registrationToolHeaderLoader(2) + hero + '<section class="sa-staff-profile-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-value') + '</div></article>').repeat(4) + '</section><div class="sa-staff-profile-loader-dossier-grid"><section>' + block('is-section-title') + block('is-line').repeat(8) + '</section><section>' + block('is-section-title') + block('is-line').repeat(6) + '</section></div><span class="visually-hidden">Loading staff HR dossier...</span></div>';
    }
    var card = '<section><div>' + block('is-section-title') + '</div><div class="sa-staff-profile-loader-fields">' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(4) + '</div></section>';
    return '<div class="sa-module-page sa-staff-profile-loader" role="status" aria-live="polite" aria-label="Loading Staff Profile">' + hero + '<div class="sa-staff-profile-loader-grid"><div>' + card.repeat(2) + '</div><aside>' + card.repeat(2) + '</aside></div><span class="visually-hidden">Loading staff profile...</span></div>';
  }

  function rolesLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var designationMode = (new URLSearchParams(query).get('tab') || 'roles') === 'designations';
    var roleCard = '<article class="sa-roles-loader-card"><div>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span>' + block('is-action') + '</div><div>' + block('is-pill') + block('is-pill') + '</div><div class="sa-roles-loader-permissions">' + block('is-chip').repeat(5) + '</div></article>';
    var roleRow = '<div class="sa-roles-loader-role-row">' + block().repeat(5) + '</div>';
    var designationRow = '<div class="sa-roles-loader-designation-row">' + block().repeat(6) + '</div>';
    var content = designationMode
      ? '<section class="sa-roles-loader-table"><div class="sa-roles-loader-designation-head">' + block().repeat(6) + '</div>' + designationRow.repeat(6) + '</section>'
      : '<section class="sa-roles-loader-register"><div class="sa-roles-loader-role-head">' + block().repeat(5) + '</div>' + roleRow.repeat(6) + '</section><section class="sa-roles-loader-mobile-grid">' + roleCard.repeat(6) + '</section>';
    return '<div class="sa-module-page sa-roles-loader" role="status" aria-live="polite" aria-label="Loading Roles and Permissions">' +
      registrationToolHeaderLoader(1) + '<nav class="sa-roles-loader-tabs">' + block('is-tab').repeat(2) + '</nav>' +
      '<section class="sa-roles-loader-toolbar">' + block('is-search') + '<div>' + block('is-pill').repeat(3) + '</div></section>' + content +
      '<span class="visually-hidden">Loading roles and permissions...</span></div>';
  }

  function studentCredentialSettingsLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var tab = new URLSearchParams(query).get('tab');
    if (!['security', 'lookup', 'policy'].includes(tab)) tab = 'batch';
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var content;
    if (tab === 'lookup') {
      content = '<section class="sa-credentials-loader-card"><div class="sa-credentials-loader-card-head">' + block('is-section-title') + block('is-pill') + '</div><div class="sa-credentials-loader-search">' + block('is-search') + block('is-button') + '</div><div class="sa-credentials-loader-table-head">' + block().repeat(7) + '</div>' + ('<div class="sa-credentials-loader-table-row">' + block().repeat(7) + '</div>').repeat(6) + '</section>';
    } else if (tab === 'batch') {
      var heading = '<div class="sc-load-heading">' + block('is-icon') + block('is-section-title') + '</div>';
      content = '<div class="sc-load-batch">' +
        '<section>' + heading + '<div class="sc-load-body"><div class="sc-load-fields">' + field.repeat(5) +
        '</div>' + block('is-summary') + '</div></section>' +
        '<section>' + heading + '<div class="sc-load-body">' + block('is-switch') + field + block('is-hint') +
        '<div class="sc-load-actions">' + block('is-button') + '</div></div></section>' +
        '<section class="sc-load-slips">' + heading + block('is-hint') + '<div class="sc-load-tools">' +
        field + block('is-button') + '</div></section></div>';
    } else if (tab === 'security') {
      content = '<div class="sa-credentials-loader-split"><section class="sa-credentials-loader-card"><div class="sa-credentials-loader-card-head">' + block('is-section-title') + '</div>' + ('<div class="sa-credentials-loader-rule">' + block('is-icon') + '<span>' + block('is-name') + block('is-context') + '</span>' + block('is-toggle') + '</div>').repeat(3) + field + '<div class="sa-credentials-loader-actions">' + block('is-button') + '</div></section><aside class="sa-credentials-loader-card">' + block('is-section-title') + block('is-line').repeat(6) + '</aside></div>';
    } else {
      content = '<div class="sa-credentials-loader-split"><div><section class="sa-credentials-loader-card"><div class="sa-credentials-loader-card-head">' + block('is-section-title') + block('is-pill') + '</div><div class="sa-credentials-loader-tiles">' + ('<div>' + block('is-name') + block('is-pill') + block('is-context') + '</div>').repeat(6) + '</div><div class="sa-credentials-loader-fields">' + field.repeat(4) + '</div></section><section class="sa-credentials-loader-card sa-credentials-loader-username">' + block('is-section-title') + '<div class="sa-credentials-loader-fields">' + field.repeat(2) + '</div></section></div><aside class="sa-credentials-loader-preview">' + block('is-section-title') + block('is-line').repeat(5) + block('is-wide-control') + block('is-wide-control') + '</aside></div>';
    }
    return '<div class="sa-module-page sa-credentials-loader" role="status" aria-live="polite" aria-label="Loading Student Credential Settings">' + '<div class="sc-load-header">' + block('is-title') + block('is-subtitle') + '</div>' + '<nav class="sa-credentials-loader-tabs">' + block('is-tab').repeat(4) + '</nav>' + content + '<span class="visually-hidden">Loading student credential settings...</span></div>';
  }

  function financeHelpLoader() {
    var role = '<article>' + block('is-icon') + '<div>' + block('is-name') + block('is-context') + '</div></article>';
    var topic = '<article class="sa-finance-help-loader-topic"><div>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span>' + block('is-action') + '</div></article>';
    return '<div class="sa-module-page sa-finance-help-loader" role="status" aria-live="polite" aria-label="Loading Finance Help">' + registrationToolHeaderLoader(0) + '<section class="sa-finance-help-loader-banner"><div>' + block('is-title') + block('is-subtitle') + '</div><aside>' + block('is-pill').repeat(3) + '</aside></section><section class="sa-finance-help-loader-controls">' + block('is-search') + '<div>' + block('is-button').repeat(2) + '</div></section><nav class="sa-finance-help-loader-nav">' + block('is-chip').repeat(12) + '</nav><section class="sa-finance-help-loader-roles">' + role.repeat(5) + '</section><section class="sa-finance-help-loader-topics">' + topic.repeat(7) + '</section><span class="visually-hidden">Loading finance operations guide...</span></div>';
  }

  function studentLocationsLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var row = '<div class="sa-locations-loader-row">' + block('is-control').repeat(4) + block('is-status') + block('is-action') + '</div>';
    return '<div class="sa-module-page sa-locations-loader" role="status" aria-live="polite" aria-label="Loading Admission Locations">' + registrationToolHeaderLoader(1, false) + '<section class="sa-locations-loader-card"><div class="sa-locations-loader-card-head">' + block('is-section-title') + block('is-context') + '</div><div class="sa-locations-loader-form">' + field.repeat(4) + block('is-button') + '</div></section><section class="sa-locations-loader-card sa-locations-loader-register"><div class="sa-locations-loader-card-head">' + block('is-section-title') + block('is-pill') + '</div><div class="sa-locations-loader-table-head">' + block().repeat(6) + '</div>' + row.repeat(6) + '</section><span class="visually-hidden">Loading admission locations...</span></div>';
  }

  function subjectAttendanceLoader(moduleUrl) {
    var query = String(moduleUrl || '').split('?')[1] || '';
    var params = new URLSearchParams(query);
    var manualMode = ['class','section','schedule_shift','lecture_start'].some(key => !!params.get(key)) || Number(params.get('technology')) > 0;
    var summary = '<aside class="sa-subject-attendance-loader-summary">' + block('is-section-title') + block('is-toggle') + block('is-ring') + '<div>' + ('<article>' + block('is-value') + block('is-label') + '</article>').repeat(5) + '</div>' + block('is-note') + '</aside>';
    var content = '<section class="sa-subject-attendance-loader-individual">' + block('is-title') + block('is-subtitle') + '<div>' + ('<div>' + block('is-label') + block('is-control') + '</div>').repeat(6) + '</div>' + block('is-search') + '</section>';
    if (manualMode) {
      var student = '<article class="sa-subject-attendance-loader-student"><div>' + block('is-avatar') + '<span>' + block('is-name') + block('is-context') + '</span></div><div>' + block('is-options') + block('is-remark') + '</div></article>';
      content += '<div class="sa-subject-attendance-loader-roster">' + student.repeat(6) + '</div>';
    }
    return '<div class="sa-module-page att-placeholder sa-subject-attendance-loader" role="status" aria-live="polite" aria-label="Loading Subject Attendance"><header class="sa-subject-attendance-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-date') + block('is-action') + '</header><div class="sa-subject-attendance-loader-layout"><main><nav class="sa-subject-attendance-loader-tabs">' + block('is-tab').repeat(3) + '</nav>' + content + '</main>' + summary + '</div><span class="visually-hidden">Loading subject attendance...</span></div>';
  }

  function dailyScanRecordsLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var row = '<div class="sa-daily-records-loader-row">' + block('is-date') + block('is-name') + block('is-mix') + block('is-progress') + block('is-action') + '</div>';
    return '<div class="sa-module-page att-placeholder sa-daily-records-loader" role="status" aria-live="polite" aria-label="Loading Daily Attendance Records">' + registrationToolHeaderLoader(2) + '<section class="sa-daily-records-loader-kpis">' + ('<article><div>' + block('is-label') + block('is-value') + block('is-context') + '</div>' + block('is-icon') + '</article>').repeat(4) + '</section><div class="sa-daily-records-loader-layout"><aside class="sa-daily-records-loader-filters">' + block('is-section-title') + field.repeat(6) + block('is-button') + '</aside><section class="sa-daily-records-loader-table"><div class="sa-daily-records-loader-toolbar">' + block('is-section-title') + block('is-search') + '</div><div class="sa-daily-records-loader-head">' + block().repeat(5) + '</div>' + row.repeat(7) + '<div class="sa-daily-records-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section></div><span class="visually-hidden">Loading daily scan records...</span></div>';
  }

  function staffManagementLoader() {
    var row = '<div class="sa-staff-management-loader-row"><div>' + block('is-avatar') + '<span class="sa-staff-management-loader-identity">' + block('is-name') + block('is-context') + block('is-context') + '</span></div><div>' + block('is-pill') + block('is-status') + '</div>' + block('is-name').repeat(2) + '<div>' + block('is-chip').repeat(3) + '</div><div>' + block('is-name') + block('is-context') + '</div><div>' + block('is-context') + '</div>' + block('is-action') + '</div>';
    return '<div class="sa-module-page sa-staff-management-loader" role="status" aria-live="polite" aria-label="Loading Staff Management"><header class="sa-staff-management-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-add') + '</header>' +
      '<div class="sa-staff-summary">' + ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-total') + '</div></article>').repeat(4) + '</div>' +
      '<div class="sa-staff-toolbar">' + block('is-icon') + block('is-heading') + block('is-search') + '</div>' +
      '<div class="sa-staff-filters">' + block('is-control').repeat(6) + '</div>' +
      '<section class="sa-staff-management-loader-table"><div class="sa-staff-management-loader-head">' + block().repeat(8) + '</div>' + row.repeat(7) + '<div class="sa-staff-management-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section><span class="visually-hidden">Loading staff directory...</span></div>';
  }

  function licenseStatusLoader() {
    var head = '<div class="sa-license-loader-head">' + block('is-icon') + block('is-name') + block('is-chip') + '</div>';
    var field = '<div>' + block('is-label') + block('is-value') + '</div>';
    var mod = '<div>' + block('is-icon') + block('is-name') + '</div>';
    return '<div class="sa-module-page sa-license-loader" role="status" aria-label="Loading license intelligence">' +
      '<div class="sa-license-loader-title"><div>' + block('is-title') + block('is-context') + '</div>' + block('is-action') + '</div>' +
      '<div class="sa-license-loader-grid">' +
        '<section>' + head + '<div class="sa-license-loader-info">' + block('is-account') + block('is-context') + block('is-plan') +
          '<div class="sa-license-loader-fields">' + field.repeat(4) + '</div></div></section>' +
        '<section>' + head + '<div class="sa-license-loader-status">' + field.repeat(3) + block('is-action') + '</div></section>' +
        '<section>' + head + '<div class="sa-license-loader-modules">' + mod.repeat(12) + '</div></section>' +
        '<section>' + head + '<div class="sa-license-loader-events">' + field.repeat(3) + '</div></section>' +
      '</div><div class="sa-license-loader-technical">' + head + '</div></div>';
  }

  function smsDebugLoader() {
    return communicationLoader('sms-debug', 'SMS monitor', 'monitor');
  }

  function resultsSummaryLoader() {
    return ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-value') + block('is-context') + '</div></article>').repeat(4);
  }

  function homeworkReviewLoader() {
    var row = '<div class="sa-homework-review-loader-row">' + block('is-check') + '<div>' + block('is-avatar') + '<span>' + block('is-name') + block('is-context') + '</span></div>' + block('is-status') + block('is-date') + block('is-grade') + block('is-action') + '</div>';
    return '<div class="sa-module-page lr-loader sa-homework-review-loader" role="status" aria-live="polite" aria-label="Loading Assignment Submissions">' + registrationToolHeaderLoader(1) + '<div class="sa-homework-review-loader-meta">' + block('is-pill').repeat(4) + '</div><section class="sa-homework-review-loader-kpis">' + resultsSummaryLoader() + '</section><section class="sa-homework-review-loader-table"><div class="sa-homework-review-loader-toolbar"><div>' + block('is-tab').repeat(4) + '</div>' + block('is-search') + '</div><div class="sa-homework-review-loader-head">' + block().repeat(6) + '</div>' + row.repeat(7) + '<div class="sa-homework-review-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section><span class="visually-hidden">Loading assignment submissions...</span></div>';
  }

  function quizBuilderLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var question = '<article class="sa-quiz-builder-loader-question"><div>' + block('is-section-title') + block('is-action') + '</div>' + block('is-wide-control') + '<div>' + block('is-control').repeat(4) + '</div><aside>' + block('is-label') + block('is-short-control') + '</aside></article>';
    return '<div class="sa-module-page sa-quiz-builder-loader" role="status" aria-live="polite" aria-label="Loading Quiz Question Builder">' + registrationToolHeaderLoader(1) + '<div class="sa-quiz-builder-loader-layout"><aside class="sa-quiz-builder-loader-settings">' + block('is-section-title') + field.repeat(9) + block('is-info') + block('is-info') + '</aside><main><div class="sa-quiz-builder-loader-heading">' + block('is-section-title') + '<span>' + block('is-button') + block('is-button') + '</span></div><div class="sa-quiz-builder-loader-questions">' + question.repeat(3) + '</div>' + block('is-add') + '</main></div><span class="visually-hidden">Loading quiz builder...</span></div>';
  }

  function quizResultsLoader() {
    var row = '<div class="sa-quiz-results-loader-row">' + block('is-check') + block('is-rank') + '<div>' + block('is-avatar') + '<span>' + block('is-name') + block('is-context') + '</span></div><div>' + block('is-score') + block('is-progress') + '</div>' + block('is-status') + '<div>' + block('is-date') + block('is-context') + '</div>' + block('is-security') + block('is-action') + '</div>';
    return '<div class="sa-module-page lr-loader sa-quiz-results-loader" role="status" aria-live="polite" aria-label="Loading Quiz Results Dashboard">' + registrationToolHeaderLoader(1) + '<div class="sa-quiz-results-loader-meta">' + block('is-pill').repeat(5) + '</div><section class="sa-quiz-results-loader-kpis">' + resultsSummaryLoader() + '</section><section class="sa-quiz-results-loader-table"><div class="sa-quiz-results-loader-toolbar"><div>' + block('is-tab').repeat(5) + '</div>' + block('is-search') + '</div><div class="sa-quiz-results-loader-head">' + block().repeat(8) + '</div>' + row.repeat(7) + '<div class="sa-quiz-results-loader-pagination">' + block('is-context') + block('is-pages') + '</div></section><span class="visually-hidden">Loading quiz results...</span></div>';
  }

  function studentPerformanceViewLoader() {
    var fact = '<div>' + block('is-label') + block('is-value') + '</div>';
    var detailCard = '<section class="sa-performance-view-loader-card">' + block('is-section-title') + fact.repeat(5) + '</section>';
    var widget = '<article class="sa-performance-view-loader-widget">' + block('is-section-title') + block('is-line').repeat(4) + '</article>';
    return '<div class="sa-module-page sa-performance-view-loader" role="status" aria-live="polite" aria-label="Loading Student Performance Detail"><section class="sa-performance-view-loader-hero"><div class="sa-performance-view-loader-profile">' + block('is-avatar') + '<span>' + block('is-title') + block('is-subtitle') + '<i>' + block('is-pill').repeat(3) + '</i></span></div><aside>' + block('is-action').repeat(2) + '</aside><div class="sa-performance-view-loader-facts">' + fact.repeat(4) + '</div></section><div class="sa-performance-view-loader-details">' + detailCard.repeat(3) + '</div><section class="sa-performance-view-loader-kpis">' + ('<article>' + block('is-icon') + '<div>' + block('is-label') + block('is-value') + block('is-context') + '</div></article>').repeat(4) + '</section><div class="sa-performance-view-loader-charts"><section>' + block('is-section-title') + block('is-chart') + '</section><section>' + block('is-section-title') + block('is-chart') + '</section></div><div class="sa-performance-view-loader-academic"><section>' + block('is-section-title') + block('is-table') + '</section><section>' + block('is-section-title') + block('is-chart') + '</section></div><div class="sa-performance-view-loader-widgets">' + widget.repeat(3) + '</div><section class="sa-performance-view-loader-attachments"><div>' + block('is-section-title') + block('is-action') + '</div><aside>' + ('<article>' + block('is-file') + block('is-name') + block('is-button') + '</article>').repeat(4) + '</aside></section><span class="visually-hidden">Loading student performance detail...</span></div>';
  }

  function studentCreateLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var card = function (className, fields) { return '<section class="sa-student-create-loader-card ' + className + '"><header>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span></header><div class="sa-student-create-loader-fields">' + field.repeat(fields) + '</div></section>'; };
    return '<div class="sa-module-page sa-student-create-loader" role="status" aria-live="polite" aria-label="Loading Create Student">' + registrationToolHeaderLoader(2) + '<form><section class="sa-student-create-loader-card sa-student-create-loader-personal"><header>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span></header><div class="sa-student-create-loader-personal-body"><aside>' + block('is-photo') + block('is-button') + '</aside><div class="sa-student-create-loader-fields">' + field.repeat(12) + '</div></div></section>' + card('sa-student-create-loader-father', 4) + card('sa-student-create-loader-previous', 8) + card('sa-student-create-loader-placement', 12) + card('sa-student-create-loader-documents', 6) + '<footer>' + block('is-context') + block('is-button') + '</footer></form><span class="visually-hidden">Loading student admission form...</span></div>';
  }

  function provisionalAdmissionLoader() {
    var field = '<div>' + block('is-label') + block('is-control') + '</div>';
    var identity = '<div>' + block('is-label') + block('is-value') + block('is-context') + '</div>';
    var plan = '<div class="sa-provisional-loader-plan"><div>' + field + '</div><div>' + field + '</div><div>' + field + '</div></div>';
    return '<div class="sa-module-page sa-provisional-loader" role="status" aria-live="polite" aria-label="Loading Provisional Admission"><header class="sa-provisional-loader-header"><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</header><section class="sa-provisional-loader-identity">' + identity.repeat(4) + '</section><section class="sa-provisional-loader-form">' + block('is-section-title') + '<div class="sa-provisional-loader-placement">' + field.repeat(6) + '</div><div class="sa-provisional-loader-roll">' + block('is-context') + block('is-value') + '</div><div class="sa-provisional-loader-fees"><header>' + block('is-icon') + '<span>' + block('is-section-title') + block('is-context') + '</span>' + block('is-control') + '</header>' + plan.repeat(2) + '<div class="sa-provisional-loader-summary">' + block('is-line').repeat(3) + '</div></div><footer>' + block('is-context') + block('is-button') + '</footer></section><span class="visually-hidden">Loading provisional admission...</span></div>';
  }

  function feeReportsRouteLoader(moduleUrl) {
    var report = new URLSearchParams(String(moduleUrl || '').split('?')[1] || '').get('report') || 'student-fee-position';
    var columns = report === 'technology-summary' ? 8 : (report === 'student-fee-position' ? 9 : 7);
    var row = '<div class="sa-fee-reports-route-row">' + block().repeat(columns) + '</div>';
    return '<div class="sa-module-page sa-fee-reports-route-loader" role="status" aria-live="polite" aria-label="Loading Fee Reports"><header><div>' + block('is-title') + block('is-subtitle') + '</div>' + block('is-action') + '</header><nav>' + block('is-tab').repeat(11) + '</nav><section class="sa-fee-reports-route-filters">' + block('is-control').repeat(6) + block('is-search') + '</section><section class="sa-fee-reports-route-kpis">' + ('<article>' + block('is-label') + block('is-value') + block('is-context') + '</article>').repeat(6) + '</section><section class="sa-fee-reports-route-table is-' + columns + '-columns"><div class="sa-fee-reports-route-head">' + block().repeat(columns) + '</div>' + row.repeat(7) + '</section><span class="visually-hidden">Loading fee report...</span></div>';
  }

  var loaders = {
    dashboard_home: dashboardHomeLoader,
    my_approvals: approvalsLoader,
    scheduled_reports: function () {
      return '<div class="sa-module-page sa-approvals-loader" role="status" aria-label="Loading scheduled reports">' +
        '<div class="sa-approvals-loader-header"><div>'+block('is-title')+block('is-subtitle')+'</div>'+block('is-action')+'</div>'+
        '<div class="sa-approvals-loader-tabs">'+block('is-tab').repeat(2)+'</div><section class="sa-approvals-loader-panel">'+
        ('<div class="sa-approvals-loader-toolbar"><div>'+block('is-icon')+block('is-heading')+'</div>'+block('is-action')+'</div>').repeat(4)+'</section></div>';
    },
    admission_form_vouchers: admissionFormVouchersLoader,
    admission_reports: admissionReportsLoader,
    library_transactions: libraryTransactionsLoader,
    library_audit: libraryAuditLoader,
    staff_library: staffLibraryLoader,
    roll_number_settings: rollNumberSettingsLoader,
    admit_card_builder: admitCardBuilderLoader,
    id_card_builder: idCardBuilderLoader,
    qr_generator: qrGeneratorLoader,
    departments: departmentsLoader,
    grading_setup: gradingSetupLoader,
    registration_builder: registrationBuilderLoader,
    finance_settings: financeSettingsLoader,
    announcements: announcementsLoader,
    email_center: emailCenterLoader,
    sms_report: smsReportLoader,
    staff_profile: staffProfileLoader,
    role_management: rolesLoader,
    student_credential_settings: studentCredentialSettingsLoader,
    student_credentials: studentCredentialSettingsLoader,
    finance_help: financeHelpLoader,
    student_locations: studentLocationsLoader,
    attendance: subjectAttendanceLoader,
    global_attendance_records: dailyScanRecordsLoader,
    staff_management: staffManagementLoader,
    license_status: licenseStatusLoader,
    sms_debug: smsDebugLoader,
    homework_review: homeworkReviewLoader,
    create_quiz: quizBuilderLoader,
    quiz_results: quizResultsLoader,
    student_performance_view: studentPerformanceViewLoader,
    student_create: studentCreateLoader,
    provisional_admission: provisionalAdmissionLoader,
    fee_reports: feeReportsRouteLoader,
    alumni: alumniLoader,
    finance_dashboard: dashboardHomeLoader,
    fees: feeManagementLoader,
    bank_reconciliation: financeRegisterLoader,
    emergency_receipts: financeRegisterLoader,
    student_fee_structure: financeRegisterLoader,
    fee_invoices: financeRegisterLoader,
    student_admissions: studentAdmissionsLoader,
    attendance_records: attendanceRecordsLoader,
    academic_policies: academicPoliciesLoader,
    examination_dashboard: dashboardHomeLoader,
    expense_management: expenseManagementLoader,
    payroll: payrollLoader,
    daybook: daybookLoader,
    global_attendance: attendanceKioskLoader,
    student_exit_authorizations: exitAuthorizationsLoader,
    sbte_registration_reports: sbteReportLoader,
    sbte_registration_summary: sbteSummaryLoader,
    admission_collect_fees: admissionCollectFeesLoader,
    audit_logs: auditLogsLoader,
    system_backups: systemBackupsLoader,
    security_center: securityCenterLoader,
    institution_profile: institutionProfileLoader,
    module_management: moduleManagementLoader,
    promotion_management: promotionManagementLoader,
    manage_classes: classesLoader,
    subjects: subjectsLoader,
    timetables: timetableLoader,
    library_books: libraryBooksLoader,
    homework: homeworkLoader,
    online_classes: onlineClassesLoader,
    quizzes: quizzesLoader,
    performance: performanceLoader
  };

  window.SAPageLoaders = {
    policyBody,
    show: function (moduleUrl, target) {
      if (!target) return false;
      const name = cleanModuleName(moduleUrl);
      const params = new URLSearchParams(String(moduleUrl).split('?')[1] || '');
      const context = params.get('context') || params.get('group') || 'academic';
      const loader = name === 'students' && ['academic', 'admission'].includes(context)
        ? () => studentRosterLoader(context === 'academic') : loaders[name];
      if (typeof loader !== 'function') return false;
      target.innerHTML = loader(moduleUrl);
      target.setAttribute('aria-busy', 'true');
      target.classList.add('has-page-loader');
      return true;
    },
    clear: function (target) {
      if (!target) return;
      target.removeAttribute('aria-busy');
      target.classList.remove('has-page-loader');
    }
  };
})();
