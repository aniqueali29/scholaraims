const { test, expect } = require('@playwright/test');
const path = require('path');

if (process.env.E2E_SYSTEM_CHROME === '1') test.use({ channel: 'chrome', video: 'off' });

test('forbidden dashboard opens a permitted sidebar module once', async ({ page }) => {
  await page.route('https://router.test/dashboard', route => route.fulfill({ body: '<html></html>' }));
  await page.goto('https://router.test/dashboard');
  await page.setContent(`
    <div id="top-loader"></div>
    <nav id="sidebarnav"><a class="sidebar-link" data-module="students.php?context=examination" href="students.php?context=examination">Registration Students</a></nav>
    <div id="module-content"></div>
  `);
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/vendors/jquery/jquery.min.js') });
  await page.evaluate(() => {
    window.appRouterConfig = { initialModule: 'dashboard_home.php' };
    window.requests = [];
    window.toasts = [];
    window.showToast = message => window.toasts.push(message);
    jQuery.ajax = options => {
      window.requests.push(options.url);
      setTimeout(() => {
        if (options.url.includes('dashboard_home.php')) options.error({ status: 403, responseJSON: { message: 'Dashboard denied' } }, 'error', 'Forbidden');
        else options.success('<div id="permitted-module">Registration Students</div>');
        options.complete?.();
      }, 0);
      return { readyState: 4, abort() {} };
    };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/app_router.js') });
  await expect(page.locator('#permitted-module')).toHaveText('Registration Students');
  expect(await page.evaluate(() => window.requests)).toEqual(['dashboard_home.php', 'students.php?context=examination']);
  expect(await page.evaluate(() => window.toasts)).toHaveLength(1);
  await expect(page).toHaveURL(/students\.php\?context=examination$/);
});

test('forbidden pages stop retrying when no permitted module remains', async ({ page }) => {
  await page.route('https://router.test/dashboard', route => route.fulfill({ body: '<html></html>' }));
  await page.goto('https://router.test/dashboard');
  await page.setContent('<div id="top-loader"></div><nav id="sidebarnav"><a data-module="finance_settings.php" href="finance_settings.php">Finance Settings</a></nav><div id="module-content"></div>');
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/vendors/jquery/jquery.min.js') });
  await page.evaluate(() => {
    window.appRouterConfig = { initialModule: 'dashboard_home.php' };
    window.requests = [];
    window.showToast = () => {};
    jQuery.ajax = options => {
      window.requests.push(options.url);
      setTimeout(() => {
        options.error({ status: 403, responseJSON: { message: 'Access denied' } }, 'error', 'Forbidden');
        options.complete?.();
      }, 0);
      return { readyState: 4, abort() {} };
    };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/app_router.js') });
  await expect(page.locator('#module-content')).toContainText('Access denied');
  await page.waitForTimeout(200);
  expect(await page.evaluate(() => window.requests)).toEqual(['dashboard_home.php', 'finance_settings.php']);
});
