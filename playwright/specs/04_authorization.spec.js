// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 6 — Role & Authorization Boundary Isolation', () => {
  const credentials = getTestCredentials();

  test('04.01: Admin role has full access to administrative and system configuration modules', async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Verify access to sensitive admin module (e.g. system backups / institution profile)
    await page.goto('student_management/system_backups.php', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/system-backups|system_backups\.php|dashboard/, { timeout: 10000 });
    
    const pageHtml = await page.content();
    expect(pageHtml).not.toContain('Access Denied');
  });

  test('04.02: Staff role cannot access restricted system settings or backups', async ({ page }) => {
    if (!credentials.staff.email || !credentials.staff.password) {
      test.skip(true, 'SKIPPED: Staff test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.staff.email, credentials.staff.password);

    // Try accessing backup module directly as staff
    const response = await page.goto('student_management/system_backups.php', { waitUntil: 'domcontentloaded' });
    const currentUrl = page.url();
    const isRedirectedAway = !currentUrl.includes('system_backups.php') || currentUrl.includes('dashboard');
    const isDeniedResponse = [403, 401, 302].includes(response?.status() || 0);

    const bodyText = await page.innerText('body').catch(() => '');
    const hasDeniedText = bodyText.includes('Access Denied') || bodyText.includes('Unauthorized');

    expect(isRedirectedAway || isDeniedResponse || hasDeniedText).toBe(true);
  });

  test('04.03: Student role lands on student portal and is isolated from staff management', async ({ page }) => {
    if (!credentials.student.email || !credentials.student.password) {
      test.skip(true, 'SKIPPED: Student test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.student.email, credentials.student.password);

    // Verify redirected or landed on portal
    await expect(page).toHaveURL(/portal|student_portal/i, { timeout: 15000 });

    // Attempt accessing staff/admin management as student
    const res = await page.goto('student_management/dashboard_home.php', { waitUntil: 'domcontentloaded' });
    const targetUrl = page.url();
    const isRedirectedToPortal = targetUrl.includes('portal') || targetUrl.includes('login.php');
    const isForbidden = [403, 401, 302].includes(res?.status() || 0);

    expect(isRedirectedToPortal || isForbidden).toBe(true);
  });
});
