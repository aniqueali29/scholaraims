/**
 * ScholarAIMS shared URL helper.
 * Keeps install-folder detection and clean URL construction in one place.
 */
(function () {
  const KNOWN_ROOT_DIRS = new Set([
    'student_management',
    'auth',
    'connection',
    'includes',
    'uploads',
    'license_server',
    'api',
    'registration-portal',
    'portal'
  ]);

  function configuredAppBasePath() {
    const baseElement = document.querySelector('base[href]');
    if (!baseElement) return null;

    try {
      const basePath = new URL(baseElement.href, window.location.href).pathname
        .replace(/\/student_management\/?$/i, '')
        .replace(/\/$/, '');
      return basePath === '/' ? '' : basePath;
    } catch (e) {
      return null;
    }
  }

  function appBasePath(pathname) {
    // The server-provided <base> element is authoritative. Inferring the install
    // folder from a nested clean route such as /fee-reports/overview incorrectly
    // treats /fee-reports as the application root and poisons every later AJAX URL.
    const configuredBase = configuredAppBasePath();
    if (configuredBase !== null) return configuredBase;

    const path = pathname || window.location.pathname || '/';
    const smIdx = path.indexOf('/student_management');
    if (smIdx !== -1) {
      const base = path.substring(0, smIdx);
      return base === '/' ? '' : base;
    }

    const parts = path.split('/').filter(Boolean);
    if (parts.length > 1 && !KNOWN_ROOT_DIRS.has(parts[0]) && !parts[0].includes('.')) {
      return '/' + parts[0];
    }
    return '';
  }

  function appPath(path) {
    const base = appBasePath();
    const clean = (path || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  function studentManagement(path) {
    const value = String(path || '');
    try {
      const resolved = new URL(value, document.baseURI);
      const base = appBasePath();
      const prefix = (base || '') + '/student_management/';
      if (resolved.origin === window.location.origin && resolved.pathname.startsWith(prefix)) {
        return resolved.pathname + resolved.search + resolved.hash;
      }
    } catch (e) { }

    const clean = value.replace(/^\/+/, '');
    if (clean.startsWith('student_management/')) {
      return appPath(clean);
    }
    return appPath('student_management/' + clean);
  }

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

  function cleanModuleUrl(moduleUrl, shortNames) {
    let value = moduleUrl || 'dashboard';
    const parts = value.split('?');
    let file = parts[0].replace(/\.php$/, '');
    const query = parts.length > 1 ? '?' + parts.slice(1).join('?') : '';

    // If it's already a fee-reports nested path, preserve it cleanly
    if (file.startsWith('fee-reports/') || file.startsWith('fee_reports/')) {
      const slug = file.replace(/^fee[-_]reports\//, '');
      const canonicalSlug = FEE_REPORT_SLUGS[slug] || slug;
      return appPath('fee-reports/' + canonicalSlug + query);
    }

    // If it's a standalone fee report slug (e.g. 'daily-cash', 'daily_cash')
    if (FEE_REPORT_SLUGS[file] && file !== 'overview' && file !== 'rollup') {
      return appPath('fee-reports/' + FEE_REPORT_SLUGS[file] + query);
    }

    const last = file.split('/').pop();
    const isKnownCleanRoute = shortNames && Object.values(shortNames).includes(file);
    let route = (shortNames && (shortNames[file] || shortNames[last])) || (isKnownCleanRoute ? file : last.replace(/_/g, '-'));

    if ((file === 'fee_reports' || route === 'fee-reports' || file === 'fee-reports') && query) {
      const qParams = new URLSearchParams(query.substring(1));
      const reportSlug = qParams.get('report') || qParams.get('tab');
      if (reportSlug && FEE_REPORT_SLUGS[reportSlug]) {
        const canonicalSlug = FEE_REPORT_SLUGS[reportSlug];
        qParams.delete('report');
        qParams.delete('tab');
        const remainingQuery = qParams.toString();
        return appPath('fee-reports/' + canonicalSlug + (remainingQuery ? '?' + remainingQuery : ''));
      }
    }

    return appPath(route + query);
  }

  function portalUrl(hashAndQuery) {
    const hash = (hashAndQuery || '').replace(/^#/, '');
    return appPath('portal') + (hash ? '#' + hash : '');
  }

  window.SAUrls = Object.assign(window.SAUrls || {}, {
    appBasePath,
    appPath,
    studentManagement,
    cleanModuleUrl,
    portalUrl
  });

  window.getAppBasePath = appBasePath;
  window.getAjaxTargetUrl = studentManagement;
  window.getCleanDisplayUrl = function (moduleUrl) {
    return cleanModuleUrl(moduleUrl, window.SAUrls.moduleShortNames || {});
  };
})();
