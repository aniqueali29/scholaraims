// Handle dynamic logout to preserve hash
      // Issue 4.9: Correct Logout
      function handleLogout() {
          window.location.href = document.body.dataset.logoutUrl || 'logout';
      }

      // Issue 4.5: Secure Module Whitelist
      const ALLOWED_MODULES = [
          'student_overview.php',
          'student_subjects_view.php',
          'student_timetables.php',
          'student_attendance.php',
          'student_fees_view.php',
          'student_scan.php',
          'student_performance.php',
          'student_homework.php',
          'student_quizzes.php',
          'student_quiz_review.php',
          'student_announcements.php',
          'student_online_classes.php',
          'student_library.php',
          'student_profile.php'
      ];

      const HASH_MAP = {
          'overview': 'student_overview.php',
          'subjects': 'student_subjects_view.php',
          'timetable': 'student_timetables.php',
          'attendance': 'student_attendance.php',
          'fees': 'student_fees_view.php',
          'scan': 'student_scan.php',
          'performance': 'student_performance.php',
          'homework': 'student_homework.php',
          'quizzes': 'student_quizzes.php',
          'quiz_review': 'student_quiz_review.php',
          'announcements': 'student_announcements.php',
          'online_classes': 'student_online_classes.php',
          'library': 'student_library.php',
          'profile': 'student_profile.php'
      };
      const HASH_ALIASES = { timetables: 'timetable' };
      const PORTAL_MODULE_ALIASES = { quiz_review: 'quizzes' };
      const ENABLED_PORTAL_MODULES = new Set((document.body.dataset.portalModules || '').split(',').filter(Boolean));

      const MODULE_STYLES = {
          'student_overview.php': ['dashboard_home.css', 'student_overview.css'],
          'student_subjects_view.php': ['student_subjects.css'],
          'student_timetables.php': ['student_timetables.css'],
          'student_attendance.php': ['student_attendance.css'],
          'student_fees_view.php': ['student_fees.css'],
          'student_scan.php': ['student_scan.css'],
          'student_performance.php': ['student_performance.css'],
          'student_homework.php': ['student_homework.css'],
          'student_quizzes.php': ['student_quizzes.css'],
          'student_quiz_review.php': ['student_quiz_review.css'],
          'student_announcements.php': ['student_announcements.css'],
          'student_online_classes.php': ['student_online_classes.css'],
          'student_library.php': ['student_library.css'],
          'student_profile.php': ['student_profile.css']
      };

      function loadModuleStyles(moduleUrl) {
          const moduleFile = (moduleUrl || '').split('?')[0];
          const files = MODULE_STYLES[moduleFile] || [];
          const version = document.body.dataset.assetVersion || '';
          return Promise.all(files.map((file) => new Promise((resolve) => {
              const href = 'assets/css/' + file + (version ? '?v=' + encodeURIComponent(version) : '');
              const fullHref = new URL(href, document.baseURI).href;
              const exists = Array.from(document.querySelectorAll('link[rel~="stylesheet"][href]'))
                  .some(link => link.href === fullHref);
              if (exists) {
                  resolve();
                  return;
              }
              const link = document.createElement('link');
              link.rel = 'stylesheet';
              link.href = href;
              link.onload = link.onerror = resolve;
              document.head.appendChild(link);
          })));
      }

      // Handle hash-based navigation
      function handleHashChange() {
          let rawHash = window.location.hash.substring(1);
          if (!rawHash) rawHash = ENABLED_PORTAL_MODULES.has('overview')
              ? 'overview'
              : (document.querySelector('#sidebar a[href^="#"]')?.getAttribute('href') || '').substring(1);

          const paramPos = rawHash.indexOf('?');
          let hashName = paramPos !== -1 ? rawHash.substring(0, paramPos) : rawHash;
          const queryStr = paramPos !== -1 ? rawHash.substring(paramPos) : '';

          // Normalize legacy hashes (e.g., student_announcements or student_announcements.php)
          if (hashName.startsWith('student_')) {
              hashName = hashName.substring(8);
          }
          if (hashName.endsWith('.php')) {
              hashName = hashName.slice(0, -4);
          }
          if (hashName.endsWith('_view')) {
              hashName = hashName.slice(0, -5);
          }
          hashName = HASH_ALIASES[hashName] || hashName;

          let targetFile = HASH_MAP[hashName] || (hashName + '.php');
          const moduleOnly = targetFile.split('?')[0];

          const accessModule = PORTAL_MODULE_ALIASES[hashName] || hashName;
          if (ALLOWED_MODULES.includes(moduleOnly) && ENABLED_PORTAL_MODULES.has(accessModule)) {
              const moduleLink = document.querySelector(`a[href="#${hashName}"]`) || document.querySelector(`a[href="#student_${hashName}"]`);
              
              // Clean URL in browser address bar: /portal#announcements or /app/portal#announcements
              const cleanPortalUrl = window.SAUrls ? window.SAUrls.portalUrl(hashName + queryStr) : '#'+ hashName + queryStr;
              history.replaceState(null, '', cleanPortalUrl);
              loadModuleContent(targetFile + queryStr, moduleLink);
          } else {
              console.warn('Blocked unauthorized module load attempt:', rawHash);
              const contentArea = document.getElementById('content-area');
              if (contentArea) {
                  contentArea.innerHTML = '<div class="alert alert-warning m-4">This portal page is unavailable.</div>';
              }
          }
      }

      // Listen for hash changes
      window.addEventListener('hashchange', handleHashChange);
      
      // Load initial module on page load
      document.addEventListener("DOMContentLoaded", handleHashChange);

      function updateNotificationBadges(totalCount, announcementCount) {
          const total = Number(totalCount || 0);
          const announcements = Number(announcementCount || 0);
          const badge = document.querySelector('.portal-notification-badge');
          if (badge) {
              badge.textContent = Math.min(99, total);
              badge.classList.toggle('d-none', total === 0);
          }
          const announcementBadge = document.querySelector('.portal-sidebar-badge');
          if (announcementBadge) {
              announcementBadge.textContent = Math.min(99, announcements);
              announcementBadge.classList.toggle('d-none', announcements === 0);
          }
          document.querySelector('.portal-notification-mark-all')?.classList.toggle('d-none', total <= announcements);
      }

      function refreshStudentNotifications() {
          if (document.hidden) return;
          fetch('student_notifications.php', { headers: { 'Accept': 'application/json' } })
              .then(response => response.ok ? response.json() : null)
              .then(result => {
                  if (!result?.success) return;
                  updateNotificationBadges(result.unread_count, result.announcement_unread_count);
                  const list = document.querySelector('.portal-notification-list');
                  if (!list) return;
                  list.replaceChildren();
                  if (!result.notifications.length) {
                      const empty = document.createElement('div');
                      empty.className = 'portal-notification-empty';
                      empty.textContent = 'You are all caught up.';
                      list.appendChild(empty);
                      return;
                  }
                  const icons = { quiz: 'fa-clipboard-question', online_class: 'fa-video', homework: 'fa-book-open', announcement: 'fa-bullhorn' };
                  result.notifications.forEach(notice => {
                      const item = document.createElement('a');
                      item.className = 'portal-notification-item' + (Number(notice.is_read) ? '' : ' is-unread');
                      item.href = '#' + notice.route;
                      item.dataset.notificationId = notice.id;
                      item.dataset.notificationSource = notice.source_type;
                      const icon = document.createElement('span');
                      icon.className = 'portal-notification-icon';
                      const iconGlyph = document.createElement('i');
                      iconGlyph.className = 'fas ' + (icons[notice.source_type] || 'fa-bell');
                      icon.appendChild(iconGlyph);
                      const copy = document.createElement('span');
                      copy.className = 'portal-notification-copy';
                      const title = document.createElement('strong');
                      title.textContent = notice.title;
                      const message = document.createElement('small');
                      message.textContent = notice.message;
                      copy.append(title, message);
                      item.append(icon, copy);
                      list.appendChild(item);
                  });
              })
              .catch(() => {});
      }

      window.setInterval(refreshStudentNotifications, 60000);
      document.addEventListener('visibilitychange', refreshStudentNotifications);

      function syncResponsiveSidebarState() {
          if (window.matchMedia('(max-width: 991px)').matches) {
              document.body.classList.remove('sidebar-icon-only');
          } else if (localStorage.getItem('sidebar_collapsed') === 'true') {
              document.body.classList.add('sidebar-icon-only');
          }
      }

      syncResponsiveSidebarState();
      window.addEventListener('resize', syncResponsiveSidebarState);

      // Prevent full page reload on hash link clicks (e.g. sidebar navigation)
      document.addEventListener('click', function(e) {
          const passwordToggle = e.target.closest('[data-password-toggle]');
          if (passwordToggle) {
               e.preventDefault();
              const passwordInput = document.getElementById(passwordToggle.dataset.passwordToggle || '');
              if (!passwordInput) return;
              const showPassword = passwordInput.type === 'password';
              passwordInput.type = showPassword ? 'text' : 'password';
              passwordToggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
              passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
              const icon = passwordToggle.querySelector('i');
              if (icon) icon.className = showPassword ? 'fas fa-eye-slash' : 'fas fa-eye';
              return;
          }

          const markAll = e.target.closest('.portal-notification-mark-all');
          if (markAll) {
              e.preventDefault();
              e.stopPropagation();
              const body = new URLSearchParams({
                  action: 'mark_all_read',
                  csrf_token: document.body.dataset.csrfToken || ''
              });
              markAll.disabled = true;
              fetch('student_notifications.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })
                  .then(response => response.ok ? response.json() : null)
                  .then(result => {
                      if (!result?.success) {
                          markAll.disabled = false;
                          return;
                      }
                      document.querySelectorAll('.portal-notification-item.is-unread').forEach(item => item.classList.remove('is-unread'));
                      updateNotificationBadges(result.unread_count, result.announcement_unread_count);
                  });
              return;
          }

          const announcementRead = e.target.closest('.announcement-mark-read[data-notification-id]');
          if (announcementRead) {
              e.preventDefault();
              const body = new URLSearchParams({
                  notification_id: announcementRead.dataset.notificationId,
                  csrf_token: document.body.dataset.csrfToken || ''
              });
              announcementRead.disabled = true;
              fetch('student_notifications.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })
                  .then(response => response.ok ? response.json() : null)
                  .then(result => {
                      if (!result?.success) {
                          announcementRead.disabled = false;
                          return;
                      }
                      const card = announcementRead.closest('.announcement-card');
                      if (card) card.classList.remove('is-unread');
                      const matchingNotification = document.querySelector('.portal-notification-item[data-notification-id="' + announcementRead.dataset.notificationId + '"]');
                      if (matchingNotification) matchingNotification.classList.remove('is-unread');
                      const status = document.createElement('span');
                      status.className = 'announcement-read-status';
                      const icon = document.createElement('i');
                      icon.className = 'fas fa-check-double';
                      status.append(icon, document.createTextNode(' Read'));
                      announcementRead.replaceWith(status);
                      updateNotificationBadges(result.unread_count, result.announcement_unread_count);
                  })
                  .catch(() => { announcementRead.disabled = false; });
              return;
          }

          const notification = e.target.closest('.portal-notification-item[data-notification-id]');
          if (notification && notification.classList.contains('is-unread') && notification.dataset.notificationSource !== 'announcement') {
              const body = new URLSearchParams({
                  notification_id: notification.dataset.notificationId,
                  csrf_token: document.body.dataset.csrfToken || ''
              });
              fetch('student_notifications.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })
                  .then(response => response.ok ? response.json() : null)
                  .then(result => {
                      if (!result?.success) return;
                      notification.classList.remove('is-unread');
                      updateNotificationBadges(result.unread_count, result.announcement_unread_count);
                  });
          }

          const moduleButton = e.target.closest('.js-btn-load-module[data-module]');
          if (moduleButton) {
              e.preventDefault();
              const mod = moduleButton.dataset.module;
              if (mod && typeof loadModule === 'function') loadModule(mod, moduleButton);
              return;
          }

          const hashLink = e.target.closest('a[href^="#"]');
          if (hashLink) {
              const href = hashLink.getAttribute('href');
              if (href && href.length > 1 && !href.startsWith('#!')) {
                  e.preventDefault();
                  const hash = href.substring(1);
                  if (window.location.hash === '#' + hash) {
                      handleHashChange();
                  } else {
                      window.location.hash = hash;
                  }
              }
          }
      });

      const triggerLogout = function(e) {
           e.preventDefault();
           if (typeof handleLogout === 'function') handleLogout();
       };
       document.getElementById('btnSidebarLogout')?.addEventListener('click', triggerLogout);
       document.getElementById('btnHeaderLogout')?.addEventListener('click', triggerLogout);

      function loadModule(url, element = null) {
          let cleanHash = url;
          if (cleanHash.startsWith('#')) cleanHash = cleanHash.substring(1);
          if (cleanHash.startsWith('student_')) cleanHash = cleanHash.substring(8);
          if (cleanHash.endsWith('.php')) cleanHash = cleanHash.slice(0, -4);
          if (cleanHash.endsWith('_view')) cleanHash = cleanHash.slice(0, -5);
          cleanHash = HASH_ALIASES[cleanHash] || cleanHash;
          window.location.hash = cleanHash;
      }

      function loadModuleContent(moduleUrl, element) {
          const contentArea = document.getElementById('content-area');
          
          // Update Sidebar Active State
          document.querySelectorAll('.sidebar .nav-item').forEach(li => li.classList.remove('active'));
          if(element && element.parentElement) {
              element.parentElement.classList.add('active');
          }

          // Auto-close sidebar on mobile after selection
          if (window.innerWidth < 992) {
              const sidebar = document.getElementById('sidebar');
              if (sidebar && sidebar.classList.contains('active')) {
                  sidebar.classList.remove('active');
                  // Some templates use a toggler button that needs reset
                  const toggler = document.querySelector('.navbar-toggler-right');
                  if(toggler && !toggler.classList.contains('collapsed')) {
                       // toggler.click(); // Avoid triggering click as it might reopen
                  }
              }
              // Force remove 'active' from sidebar-offcanvas if present
               document.querySelector('.sidebar-offcanvas').classList.remove('active');
          }

          // Show Loading
          contentArea.innerHTML = '<div class="d-flex justify-content-center align-items-center h-100 portal-loading-shell"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
          const stylesReady = loadModuleStyles(moduleUrl);

          // Fetch content through the physical student_management path.
          let fetchTarget = moduleUrl;
          if (!fetchTarget.startsWith('student_management/') && !fetchTarget.startsWith('/')) {
              fetchTarget = window.SAUrls ? window.SAUrls.studentManagement(fetchTarget) : fetchTarget;
          }
          const cspNonce = document.querySelector('script[nonce]')?.nonce || '';
          fetch(fetchTarget + (fetchTarget.includes('?') ? '&' : '?') + 'ajax=1', {
              method: 'GET',
              headers: cspNonce ? { 'X-CSP-Nonce': cspNonce } : {}
          })
              .then(response => {
                  if (!response.ok) throw new Error("Network response was not ok");
                  return response.text();
              })
              .then(async html => {
                  // Safety Check: If response is JSON, we likely got a data response instead of UI
                  if (html.trim().startsWith('{')) {
                      try {
                          const data = JSON.parse(html);
                          if (data.status) {
                             console.warn("Received JSON instead of HTML. Retrying load...");
                             // Avoid infinite loops - only retry if not already retrying
                             if (!moduleUrl.includes('_retry=')) {
                                 setTimeout(() => loadModule(moduleUrl + (moduleUrl.includes('?') ? '&' : '?') + '_retry=1', element), 400);
                                 return;
                             }
                          }
                      } catch(e) { }
                  }
                  
                  // Check if the response is actually the login page (happens on session timeout)
                  if (typeof html === 'string' && (html.includes('id="togglePassword"') || html.includes('name="email"') && html.includes('name="password"'))) {
                      console.warn("Session expired. Redirecting...");
                      window.location.reload();
                      return;
                  }

                  await stylesReady;
                  contentArea.innerHTML = html;
                  // Re-initialize plugins if needed (e.g., DataTables, Charts) here
                  executeScripts(contentArea);
              })
              .catch(error => {
                  console.error('Error loading module:', error);
                  contentArea.innerHTML = '<div class="alert alert-danger">Error loading content. Please try again later or Reload the page.</div>';
              });
      }
      
      function executeScripts(container) {
          const scripts = container.querySelectorAll("script");
          const nonce = document.querySelector('script[nonce]')?.nonce || '';
          scripts.forEach((script) => {
              const newScript = document.createElement("script");
              if (nonce) newScript.setAttribute('nonce', nonce);
              if (script.src) {
                  const existingScript = Array.from(document.scripts).some(existing => existing !== script && existing.src === script.src);
                  if (existingScript) return;
                  newScript.src = script.src;
                  newScript.async = false;
              } else {
                  // Wrap in IIFE/Block to prevent 'Identifier has already been declared' errors with let/const
                  newScript.textContent = '{' + script.textContent + '}';
              }
              document.body.appendChild(newScript);
          });
      }

      // Sidebar Collapse Persistence
      const sidebarToggler = document.querySelector('[data-toggle="minimize"]');
      if (sidebarToggler) {
          sidebarToggler.addEventListener('click', () => {
              // Defer so that Skydash template.js can toggle the class first
              setTimeout(() => {
                  localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-icon-only'));
              }, 50);
          });
      }
