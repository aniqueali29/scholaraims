// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 2 — Authentication & Security E2E', () => {
  const credentials = getTestCredentials();

  test('01.01: Login page loads with HTTP 200, strict CSP, and no external CDN dependencies', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const response = await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
    
    expect(response?.status()).toBe(200);

    // Verify CSP Header presence
    const csp = response?.headers()['content-security-policy'] || '';
    expect(csp).toBeTruthy();
    expect(csp).toContain("img-src 'self' data: blob:");

    // Verify zero external CDN links in DOM
    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('cdn.jsdelivr.net');
    expect(html).not.toContain('fonts.googleapis.com');

    // Assert zero console/network errors
    errorMonitor.assertNoErrors('Login page load');
  });

  test('01.02: Login page form contains CSRF token and Math CAPTCHA', async ({ page }) => {
    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });

    // CSRF Token field check
    const csrfInput = page.locator('input[name="csrf_token"]');
    await expect(csrfInput).toBeAttached();
    const csrfVal = await csrfInput.getAttribute('value');
    expect(csrfVal).toBeTruthy();
    expect(csrfVal?.length).toBeGreaterThanOrEqual(32);

    // Math CAPTCHA check
    const captchaImg = page.locator('#captcha-img');
    await expect(captchaImg).toBeVisible();
    const captchaInput = page.locator('#captcha');
    await expect(captchaInput).toBeVisible();
  });

  test('01.03: Invalid credentials trigger in-page error message without unhandled crashes', async ({ page }) => {
    const auth = new AuthHelper(page);
    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });

    await page.fill('#exampleInputEmail1', 'nonexistent_user_999@scholaraims.test');
    await page.fill('#exampleInputPassword1', 'Invalid_Password_123!');
    await auth.solveMathCaptcha();

    await page.click('#loginSubmit');

    const alertDanger = page.locator('.alert-danger');
    await expect(alertDanger).toBeVisible({ timeout: 10000 });
    const alertText = await alertDanger.innerText();
    expect(alertText).toContain('Invalid credentials');
  });

  test('01.04: Incorrect CAPTCHA answer is rejected with validation message', async ({ page }) => {
    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });

    await page.fill('#exampleInputEmail1', credentials.admin.email || 'admin@scholaraims.test');
    await page.fill('#exampleInputPassword1', 'Any_Password!');
    await page.fill('#captcha', '99999'); // Deliberately wrong answer

    await page.click('#loginSubmit');

    const alertDanger = page.locator('.alert-danger');
    await expect(alertDanger).toBeVisible({ timeout: 10000 });
    const alertText = await alertDanger.innerText();
    expect(alertText.toLowerCase()).toContain('captcha');
  });

  test('01.05: Valid credentials authenticate successfully and reach main dashboard', async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Test credentials not configured (E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD)');
      return;
    }

    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);

    await auth.login(credentials.admin.email, credentials.admin.password);

    // Verify we arrived at dashboard
    await expect(page).toHaveURL(/dashboard|student_management/, { timeout: 15000 });

    // Verify main app layout elements
    const appShell = page.locator('#main-wrapper, #module-content');
    await expect(appShell.first()).toBeVisible({ timeout: 10000 });

    // Verify zero PHP warnings/notices
    await auth.assertNoPhpErrors();
    errorMonitor.assertNoErrors('Dashboard authenticated landing');
  });

  test('01.06: Logout cleanly terminates session and returns to login gateway', async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await auth.logout();

    // Verify redirected back to login page (clean URL /login or /auth/login.php)
    await expect(page).toHaveURL(/login/i, { timeout: 10000 });
    const loginForm = page.locator('#loginForm');
    await expect(loginForm).toBeVisible();
  });

  test('01.07: Protected administrative routes reject anonymous access', async ({ page }) => {
    // Attempt accessing internal pages directly without session
    const response = await page.goto('student_management/dashboard_home.php', { waitUntil: 'domcontentloaded' });
    
    // Either redirected to login (clean url or php) or HTTP 401/403/302
    const currentUrl = page.url();
    const isRedirectedToLogin = currentUrl.includes('login');
    const isBlocked = [401, 403, 302].includes(response?.status() || 0);

    expect(isRedirectedToLogin || isBlocked).toBe(true);
  });

  test('01.08: CSRF-protected endpoint rejects invalid or missing CSRF token', async ({ page, request }) => {
    // Send raw POST request without valid CSRF token to protected AJAX endpoint
    const response = await request.post('student_management/departments.php', {
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      },
      form: {
        action: 'add_department',
        dept_name: 'E2E_Test_Hacker',
        csrf_token: 'INVALID_TOKEN_ATTACK'
      }
    });

    const status = response.status();
    // Should return 401 (unauthorized) or JSON error
    if (status === 200) {
      const data = await response.json().catch(() => ({}));
      expect(data.status || data.error).toMatch(/error|denied|invalid/i);
    } else {
      expect([401, 403, 400]).toContain(status);
    }
  });
});
