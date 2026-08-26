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

  function appBasePath(pathname) {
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
    const clean = (path || '').replace(/^\/+/, '');
    if (clean.startsWith('student_management/')) {
      return appPath(clean);
    }
    return appPath('student_management/' + clean);
  }

  function cleanModuleUrl(moduleUrl, shortNames) {
    let value = moduleUrl || 'dashboard';
    const parts = value.split('?');
    let file = parts[0].replace(/\.php$/, '');
    const query = parts.length > 1 ? '?' + parts.slice(1).join('?') : '';
    const last = file.split('/').pop();
    const route = (shortNames && (shortNames[file] || shortNames[last])) || last.replace(/_/g, '-');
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
