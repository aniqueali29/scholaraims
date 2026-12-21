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
          'assignments': 'student_homework.php',
          'quizzes': 'student_quizzes.php',
          'quiz_review': 'student_quiz_review.php',
          'announcements': 'student_announcements.php',
          'online_classes': 'student_online_classes.php',
          'library': 'student_library.php',
          'profile': 'student_profile.php'
      };
      const HASH_ALIASES = { timetables: 'timetable', homework: 'assignments' };
      const PORTAL_MODULE_ALIASES = { quiz_review: 'quizzes', assignments: 'homework' };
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

      function portalLoaderBlock(className) {
          return '<span class="sapl-block ' + (className || '') + '"></span>';
      }

      // Only static labels and layout fragments are used in loading placeholders.
      function portalSkeleton(label, layout, content) {
          const block = portalLoaderBlock;
          return '<div class="sapl-page" role="status" aria-label="Loading ' + label + '">' +
              '<div aria-hidden="true"><header class="sp-page-heading">' +
              block('is-crumb') + block('is-heading') + block('is-description') + '</header>' +
              '<div class="sapl-body sapl-' + layout + '">' + content + '</div></div></div>';
      }

      function portalMetrics(group, count = 4) {
          const metric = '<article class="stat-card">' + portalLoaderBlock('is-icon') +
              '<div>' + portalLoaderBlock('is-label') + portalLoaderBlock('is-value') + '</div></article>';
          return '<div class="sapl-metrics sapl-' + group + ' cols-' + count + '">' + metric.repeat(count) + '</div>';
      }

      function portalRegister(group, columns, rows = 4) {
          const block = portalLoaderBlock;
          const cells = block('is-cell').repeat(columns);
          const row = '<div class="sapl-row sapl-' + group + '-row">' + cells + '</div>';
          return '<div class="sapl-panel sapl-register"><div class="sapl-row sapl-head">' +
              cells + '</div>' + row.repeat(rows) + '</div>';
      }

      function portalTabs() {
          return '<div class="sapl-tabs">' + portalLoaderBlock('is-tab').repeat(2) + '</div>';
      }

      function portalFeesLoader() {
          return portalSkeleton('fees', 'fees', portalMetrics('fees-kpis', 3) + portalRegister('fees', 7, 3));
      }

      function portalProfileLoader() {
          const block = portalLoaderBlock;
          const field = '<div>' + block('is-label') + block('is-field') + '</div>';
          return portalSkeleton('profile', 'profile',
              '<div class="sapl-profile-layout"><div class="sapl-panel sapl-identity">' +
              block('is-avatar') + block('is-title') + block('is-line').repeat(4) +
              '</div><div class="sapl-panel sapl-profile-form">' + block('is-title') + field.repeat(6) + '</div></div>');
      }

      function portalSubjectsLoader() {
          const block = portalLoaderBlock;
          const card = '<article class="sapl-panel sapl-subject-card">' + block('is-icon') +
              block('is-title') + block('is-line').repeat(2) + block('is-label') + '</article>';
          return portalSkeleton('subjects', 'subjects', block('is-search') + '<section>' + card.repeat(6) + '</section>');
      }

      function portalTimetableLoader() {
          const block = portalLoaderBlock;
          const day = '<article>' + block('is-title') + block('is-period').repeat(3) + '</article>';
          return portalSkeleton('timetable', 'timetable', block('is-label') +
              '<div class="sapl-panel sapl-timetable-grid">' + day.repeat(7) + '</div>');
      }

      function portalAttendanceLoader(moduleUrl) {
          const subjectMode = new URLSearchParams(moduleUrl.split('?')[1]).get('type') === 'subject';
          const block = portalLoaderBlock;
          return portalSkeleton('attendance', 'attendance', portalTabs() + portalMetrics('attendance-kpis') +
              '<div class="sapl-panel sapl-attendance-progress">' + block('is-title') + block('is-line') +
              block('is-label') + '</div>' + portalRegister('attendance', subjectMode ? 3 : 4));
      }

      function portalPerformanceLoader() {
          return portalSkeleton('performance', 'performance', portalMetrics('performance-kpis') +
              '<div class="sapl-panel sapl-performance-chart">' + portalLoaderBlock('is-title') +
              portalLoaderBlock('is-chart') + '</div>' + portalRegister('performance', 5));
      }

      function portalHomeworkLoader() {
          return portalSkeleton('assignments', 'homework', portalMetrics('homework-kpis') + portalRegister('homework', 4));
      }

      function portalQuizzesLoader() {
          return portalSkeleton('quizzes', 'quizzes', portalTabs() +
              '<div class="sapl-panel sapl-quizzes-notice">' + portalLoaderBlock('is-line').repeat(2) +
              '</div>' + portalRegister('quizzes', 7));
      }

      function portalScanLoader() {
          return portalSkeleton('attendance scanner', 'scan', '<div class="sapl-panel sapl-scan-reader">' +
              portalLoaderBlock('is-camera') + portalLoaderBlock('is-field') +
              portalLoaderBlock('sapl-scan-feedback') + '</div>');
      }

      function portalAnnouncementsLoader() {
          const block = portalLoaderBlock;
          const card = '<article class="sapl-panel sapl-announcement-card">' + block('is-pill') +
              block('is-title') + block('is-line').repeat(2) + block('is-label') + '</article>';
          return portalSkeleton('announcements', 'announcements', card.repeat(3));
      }

      function portalOnlineClassesLoader() {
          return portalSkeleton('online classes', 'online', portalMetrics('online-kpis') + portalRegister('online', 6));
      }

      function portalLibraryLoader() {
          return portalSkeleton('library', 'library', portalMetrics('library-kpis', 3) + portalTabs() +
              '<div class="sapl-filters">' + portalLoaderBlock('is-field').repeat(2) + '</div>' + portalRegister('library', 6));
      }

      function portalQuizReviewLoader() {
          const block = portalLoaderBlock;
          const question = '<div class="sapl-panel sapl-review-question">' + block('is-title') + block('is-line').repeat(2) + '</div>';
          return portalSkeleton('quiz review', 'review', block('is-pill') +
              '<div class="sapl-panel sapl-review-summary">' + block('is-title') + block('is-label') +
              '</div>' + portalMetrics('review-kpis') + question.repeat(3));
      }

      function portalOverviewLoader() {
          const enabled = key => ENABLED_PORTAL_MODULES.has(key);
          const block = portalLoaderBlock;
          const pair = '<div>' + block('is-label') + block('is-value') + '</div>';
          const stats = ['attendance', 'timetable', 'quizzes', 'fees'].filter(enabled)
              .map(() => '<article>' + block('sp-icon') + pair + '</article>').join('');
          const row = '<div class="sp-line">' + block('sp-icon') + pair + block('is-tag') + '</div>';
          const panels = ['timetable', 'homework', 'announcements', 'fees'].filter(enabled)
              .map(() => '<section><header>' + block('is-title') + block('is-tag') + '</header>' + row.repeat(3) + '</section>').join('');
          return '<div class="sp-home sapl-overview" role="status" aria-label="Loading dashboard">' +
              '<header class="sp-hero"><div>' + block('is-date') + block('is-heading') + block('is-subtitle') + '</div></header>' +
              '<div class="sp-stats">' + stats + '</div><div class="sp-grid">' + panels + '</div></div>';
      }

      const PORTAL_PAGE_LOADERS = {
          'student_overview.php': portalOverviewLoader,
          'student_fees_view.php': portalFeesLoader,
          'student_profile.php': portalProfileLoader,
          'student_subjects_view.php': portalSubjectsLoader,
          'student_timetables.php': portalTimetableLoader,
          'student_attendance.php': portalAttendanceLoader,
          'student_performance.php': portalPerformanceLoader,
          'student_homework.php': portalHomeworkLoader,
          'student_quizzes.php': portalQuizzesLoader,
          'student_scan.php': portalScanLoader,
          'student_announcements.php': portalAnnouncementsLoader,
          'student_online_classes.php': portalOnlineClassesLoader,
          'student_library.php': portalLibraryLoader,
          'student_quiz_review.php': portalQuizReviewLoader
      };

      function showPortalPageLoader(moduleUrl, target) {
          const moduleFile = String(moduleUrl || '').split('?')[0];
          const loader = PORTAL_PAGE_LOADERS[moduleFile];
          if (!target || typeof loader !== 'function') return false;
          target.innerHTML = loader(moduleUrl);
          target.classList.add('is-portal-page-loading');
          target.setAttribute('aria-busy', 'true');
          return true;
      }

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
      let currentPageRequest;
      function handleHashChange() {
          currentPageRequest?.abort();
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
              const activeRoute = hashName === 'quiz_review' ? 'quizzes' : hashName;
              const moduleLink = document.querySelector(`#sidebar a[href="#${activeRoute}"]`);
              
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

      function updateNotificationBadges(result) {
          const total = Number(result.unread_count || 0);
          const setCount = (badge, count) => {
              if (!badge) return;
              badge.textContent = count > 99 ? '99+' : String(count);
              badge.title = count + ' unread';
              badge.classList.toggle('d-none', !count);
          };
          setCount(document.querySelector('.portal-notification-badge'), total);
          document.querySelector('.portal-notification-toggle')?.setAttribute('aria-label', 'Notifications, ' + total + ' unread');
          document.querySelectorAll('#sidebar [data-module-count]').forEach(badge => {
              setCount(badge, result.module_counts?.[badge.dataset.moduleCount] || 0);
          });
          document.querySelector('.portal-notification-mark-all')?.classList.toggle('d-none', total <= result.announcement_unread_count);
      }

      function refreshStudentNotifications() {
          if (document.hidden) return;
          fetch('student_notifications.php', { headers: { 'Accept': 'application/json' } })
              .then(response => response.ok ? response.json() : null)
              .then(result => {
                  if (!result?.success) return;
                  updateNotificationBadges(result);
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
                      markAll.disabled = false;
                      document.querySelectorAll('.portal-notification-item.is-unread:not([data-notification-source="announcement"])').forEach(item => item.classList.remove('is-unread'));
                      updateNotificationBadges(result);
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
                      updateNotificationBadges(result);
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
                      updateNotificationBadges(result);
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

      const mobileWidth = window.matchMedia('(max-width: 991.98px)');
      const mobileMenu = document.getElementById('sp-menu');
      const portalSidebar = document.getElementById('sidebar');
      const dock = document.querySelector('.sp-dock');
      if (mobileMenu && portalSidebar && dock) {
          dock.querySelector('button').addEventListener('click', () => {
              mobileMenu.append(portalSidebar);
              mobileMenu.showModal();
              portalSidebar.scrollTop = 0;
          });
          mobileMenu.addEventListener('close', () => {
              if (!mobileMenu.open) dock.before(portalSidebar);
          });
          mobileMenu.addEventListener('click', event => {
              if (event.target.closest('a') || event.clientY < mobileMenu.getBoundingClientRect().top) mobileMenu.close();
          });
          mobileWidth.addEventListener('change', () => mobileMenu.close());
      }

      // Label each field when a wide table stacks on small screens.
      function labelPortalRows(root) {
          root.querySelectorAll('.table-responsive table:not(.student-invoices table)').forEach(table => {
              const headers = table.tHead?.rows[0]?.cells;
              if (!headers || headers.length < 3 || table.tHead.rows.length !== 1) return;
              for (const row of table.tBodies[0]?.rows || []) {
                  if (row.cells.length !== headers.length || row.querySelector('[colspan],[rowspan]')) continue;
                  row.classList.add('sp-record');
                  Array.from(row.cells).forEach((cell, index) => {
                      cell.dataset.spLabel = headers[index].textContent.trim();
                  });
              }
          });
      }

      function loadModuleContent(moduleUrl, element) {
          currentPageRequest = new AbortController();
          const { signal } = currentPageRequest;
          const contentArea = document.getElementById('content-area');
          
          // Update Sidebar Active State
          document.querySelectorAll('.sidebar .nav-item').forEach(li => li.classList.remove('active'));
          if(element && element.parentElement) {
              element.parentElement.classList.add('active');
          }

          mobileMenu?.close();
          const route = element?.getAttribute('href');
          const shortcuts = document.querySelectorAll('.sp-dock a');
          const inDock = Array.from(shortcuts).some(link => link.hash === route);
          document.querySelectorAll('.sp-dock > *').forEach(item => {
              const selected = item.matches('a') ? item.hash === route : !inDock;
              if (selected) item.setAttribute('aria-current', 'page');
              else item.removeAttribute('aria-current');
          });
          if (mobileWidth.matches) window.scrollTo({top: 0, behavior: 'instant'});

          // Use exact page geometry when it exists; retain the honest spinner fallback elsewhere.
          if (!showPortalPageLoader(moduleUrl, contentArea) && window.SASkeleton) {
              window.SASkeleton.replace(contentArea, 'details', 'Loading student portal section');
          }
          const stylesReady = loadModuleStyles(moduleUrl);

          // Fetch content through the physical student_management path.
          let fetchTarget = moduleUrl;
          if (!fetchTarget.startsWith('student_management/') && !fetchTarget.startsWith('/')) {
              fetchTarget = window.SAUrls ? window.SAUrls.studentManagement(fetchTarget) : fetchTarget;
          }
          const cspNonce = document.querySelector('script[nonce]')?.nonce || '';
          fetch(fetchTarget + (fetchTarget.includes('?') ? '&' : '?') + 'ajax=1', {
              signal,
              method: 'GET',
              headers: cspNonce ? { 'X-CSP-Nonce': cspNonce } : {}
          })
              .then(response => {
                  if (!response.ok) throw new Error("Network response was not ok");
                  return response.text();
              })
              .then(async html => {
                  if (signal.aborted) return;
                  // Safety Check: If response is JSON, we likely got a data response instead of UI
                  if (html.trim().startsWith('{')) {
                      try {
                          const data = JSON.parse(html);
                          if (data.status) {
                             console.warn("Received JSON instead of HTML. Retrying load...");
                             // Avoid infinite loops - only retry if not already retrying
                             if (!moduleUrl.includes('_retry=')) {
                                 setTimeout(() => {
                                     if (!signal.aborted) loadModule(moduleUrl + (moduleUrl.includes('?') ? '&' : '?') + '_retry=1', element);
                                 }, 400);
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
                  if (signal.aborted) return;
                   contentArea.classList.remove('is-portal-page-loading');
                   contentArea.removeAttribute('aria-busy');
                   if (window.SASkeleton) window.SASkeleton.hide(contentArea);
                  contentArea.innerHTML = html;
                  labelPortalRows(contentArea);
                  // Re-initialize plugins if needed (e.g., DataTables, Charts) here
                  executeScripts(contentArea);
              })
              .catch(error => {
                  if (signal.aborted) return;
                  console.error('Error loading module:', error);
                   contentArea.classList.remove('is-portal-page-loading');
                   contentArea.removeAttribute('aria-busy');
                   if (window.SASkeleton) window.SASkeleton.hide(contentArea);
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
