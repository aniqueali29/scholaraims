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

      // Handle hash-based navigation
      function handleHashChange() {
          let rawHash = window.location.hash.substring(1);
          if (!rawHash) rawHash = 'overview';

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

          let targetFile = HASH_MAP[hashName] || (hashName + '.php');
          const moduleOnly = targetFile.split('?')[0];

          if (ALLOWED_MODULES.includes(moduleOnly)) {
              const moduleLink = document.querySelector(`a[href="#${hashName}"]`) || document.querySelector(`a[href="#student_${hashName}"]`);
              
              // Clean URL in browser address bar: /scholaraims/portal#announcements
              let pathname = window.location.pathname;
              let appBase = '/scholaraims';
              let smIdx = pathname.indexOf('/student_management');
              if (smIdx !== -1) {
                  appBase = pathname.substring(0, smIdx);
              } else {
                  let pParts = pathname.split('/').filter(Boolean);
                  if (pParts.length > 0) {
                      appBase = '/' + pParts[0];
                  }
              }
              if (appBase === '/' || !appBase) appBase = '';
              let cleanBasePath = appBase + '/portal';
              
              history.replaceState(null, '', cleanBasePath + '#' + hashName + queryStr);
              loadModuleContent(targetFile + queryStr, moduleLink);
          } else {
              console.warn('Blocked unauthorized module load attempt:', rawHash);
          }
      }

      // Listen for hash changes
      window.addEventListener('hashchange', handleHashChange);
      
      // Load initial module on page load
      document.addEventListener("DOMContentLoaded", handleHashChange);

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

          // Fetch Content with Cache Buster - target physical student_management/ path
          let fetchTarget = moduleUrl;
          if (!fetchTarget.startsWith('student_management/') && !fetchTarget.startsWith('/scholaraims/student_management/')) {
              fetchTarget = '/scholaraims/student_management/' + fetchTarget;
          }
          const cacheBuster = '&_t=' + Date.now();
          const cspNonce = document.querySelector('script[nonce]')?.nonce || '';
          fetch(fetchTarget + (fetchTarget.includes('?') ? '&' : '?') + 'ajax=1' + cacheBuster, {
              method: 'GET',
              headers: cspNonce ? { 'X-CSP-Nonce': cspNonce } : {}
          })
              .then(response => {
                  if (!response.ok) throw new Error("Network response was not ok");
                  return response.text();
              })
              .then(html => {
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

                  contentArea.innerHTML = html;
                  activateInjectedStyles(contentArea);
                  // Re-initialize plugins if needed (e.g., DataTables, Charts) here
                  executeScripts(contentArea);
              })
              .catch(error => {
                  console.error('Error loading module:', error);
                  contentArea.innerHTML = '<div class="alert alert-danger">Error loading content. Please try again later or Reload the page.</div>';
              });
      }
      
      // Helper to execute scripts in injected HTML
      function activateInjectedStyles(container) {
          const nonce = document.querySelector('script[nonce]')?.nonce || '';
          document.querySelectorAll('style[data-module-style="student-portal"]').forEach((style) => style.remove());
          container.querySelectorAll('style').forEach((style) => {
              const newStyle = document.createElement('style');
              if (nonce) newStyle.setAttribute('nonce', nonce);
              newStyle.setAttribute('data-module-style', 'student-portal');
              newStyle.textContent = style.textContent;
              document.head.appendChild(newStyle);
              style.remove();
          });
      }

      // Helper to execute scripts in injected HTML
      // Theme Toggle Logic
      const themeToggle = document.getElementById('theme-toggle');
      const themeIcon = document.getElementById('theme-icon');
      
      let currentTheme = localStorage.getItem('scholaraims_theme') || 'light';
      document.documentElement.setAttribute('data-theme', currentTheme);
      updateThemeIcon(currentTheme);

      if (themeToggle) {
          themeToggle.addEventListener('click', () => {
              currentTheme = currentTheme === 'dark' ? 'light' : 'dark';
              document.documentElement.setAttribute('data-theme', currentTheme);
              localStorage.setItem('scholaraims_theme', currentTheme);
              updateThemeIcon(currentTheme);
          });
      }

      function updateThemeIcon(theme) {
          if (theme === 'light') {
              themeIcon.className = 'fas fa-moon';
          } else {
              themeIcon.className = 'fas fa-sun';
          }
      }

      function executeScripts(container) {
          const scripts = container.querySelectorAll("script");
          const nonce = document.querySelector('script[nonce]')?.nonce || '';
          scripts.forEach((script) => {
              const newScript = document.createElement("script");
              if (nonce) newScript.setAttribute('nonce', nonce);
              if (script.src) {
                  newScript.src = script.src;
                  newScript.async = true;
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
