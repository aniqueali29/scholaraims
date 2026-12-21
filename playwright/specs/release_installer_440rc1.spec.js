// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, generateTotp } = require('../helpers/auth.helper');

const RELEASE_BASE = process.env.RELEASE_TEST_HOME || '';
test.use({ trace: 'off', video: 'off', screenshot: 'off' });
test.beforeEach(() => {
  test.skip(!RELEASE_BASE, 'Requires an explicitly isolated release installation');
  expect(RELEASE_BASE).toMatch(/^http:\/\/127\.0\.0\.1:\d+\/scholaraims\/$/);
  expect(process.env.DB_NAME).toMatch(/^DEV_TEST_exam_[a-z0-9]+_install$/i);
  expect(process.env.DB_USER).toMatch(/^DEV_TEST_/i);
  expect(Number(process.env.DB_PORT)).toBeGreaterThan(1024);
  expect(Number(process.env.DB_PORT)).not.toBe(3306);
});
const adminCredentials = {
  email: 'release_admin_440rc1@scholaraims.test',
  password: process.env.RELEASE_TEST_ADMIN_PASSWORD || ''
};
const installerLicense = {
  key: process.env.RELEASE_TEST_LICENSE_KEY || '',
  email: process.env.RELEASE_TEST_LICENSE_EMAIL || '',
  secret: process.env.RELEASE_TEST_LICENSE_SECRET || ''
};

/**
 * Helper: Login to fresh installation using newly created installer admin
 */
let releaseSecret = "";
async function loginAsReleaseAdmin(page) {
  const auth = new AuthHelper(page);
  await page.goto(`${RELEASE_BASE}auth/login.php`, { waitUntil: 'domcontentloaded' });
  if (!releaseSecret) {
    await page.fill('#exampleInputEmail1', adminCredentials.email);
    await page.fill('#exampleInputPassword1', adminCredentials.password);
    await auth.solveMathCaptcha();
    await page.click('#loginSubmit');
    await page.waitForURL(/setup_2fa/);
    releaseSecret = (await page.locator('.secret-key').innerText()).trim();
    await page.fill('#twoFactorCode', generateTotp(releaseSecret));
    await page.getByRole('button', { name: /Enable two-factor security/ }).click();
    await expect(page.locator('body')).toContainText('Authentication is now ENABLED');
    await page.goto(RELEASE_BASE + 'dashboard');
    return;
  }
  process.env.E2E_ADMIN_TOTP_SECRET = releaseSecret;
  await auth.login(adminCredentials.email, adminCredentials.password, '/dashboard', `${RELEASE_BASE}auth/login.php`);
}

test.describe.serial('ScholarAIMS Customer-Facing Installer & Post-Install Browser Validation', () => {

  test('Phase C: Complete the real customer-facing installer wizard', async ({ page }) => {
    test.setTimeout(180000);

    expect(adminCredentials.password, 'RELEASE_TEST_ADMIN_PASSWORD must be provided securely through the process environment').not.toBe('');
    expect(installerLicense.key, 'RELEASE_TEST_LICENSE_KEY must be provided securely through the process environment').not.toBe('');
    expect(installerLicense.email, 'RELEASE_TEST_LICENSE_EMAIL must be provided securely through the process environment').not.toBe('');

    const response = await page.goto(`${RELEASE_BASE}install/index.php`, { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(200);
    await expect(page.locator('#freshForm')).toBeVisible();
    await expect(page.locator('body')).toContainText('v' + process.env.RELEASE_TEST_VERSION);

    await page.locator('#db_host').fill('127.0.0.1:' + process.env.DB_PORT);
    await page.locator('#db_name').fill(process.env.DB_NAME);
    await page.locator('#db_user').fill(process.env.DB_USER);
    await page.locator('#db_pass').fill(process.env.DB_PASS);
    await page.locator('#btnTestDb').click();
    await expect(page.locator('#dbStatusPill')).toContainText('Connected!', { timeout: 15000 });

    await page.locator('#btnNextStep').click();
    await expect(page.locator('#stepPanel2')).toHaveClass(/active/);
    await page.locator('#inst_name').fill('RELEASE_TEST_440RC1_Institution');
    await page.locator('#admin_email').fill(adminCredentials.email);
    await page.locator('#admin_pass').fill(adminCredentials.password);

    await page.locator('#btnNextStep').click();
    await expect(page.locator('#stepPanel3')).toHaveClass(/active/);
    await page.locator('#license_key').fill(installerLicense.key);
    await page.locator('#license_email').fill(installerLicense.email);
    if (installerLicense.secret) {
      await page.locator('#activation_token').fill(installerLicense.secret);
    }

    await page.locator('#btnNextStep').click();
    await expect(page.locator('body')).toContainText('Installation Successful!', { timeout: 120000 });
    await expect(page.getByRole('link', { name: /Administrator Portal/i })).toBeVisible();
  });

  test('Phase E.1: Installer Security & Access Verification', async ({ request }) => {
    // 1. .env direct download is blocked (HTTP 403)
    const envRes = await request.get(`${RELEASE_BASE}.env`);
    expect(envRes.status()).toBe(403);

    // 2. A locked installer must redirect before rendering any setup content.
    const installRes = await request.get(`${RELEASE_BASE}install/index.php`, { maxRedirects: 0 });
    expect(installRes.status()).toBe(302);
    expect(installRes.headers()['location']).toBe('../');

    // 3. install/schema.sql is protected (HTTP 403)
    const schemaRes = await request.get(`${RELEASE_BASE}install/schema.sql`);
    expect(schemaRes.status()).toBe(403);

    // 4. license_server is absent from customer package (HTTP 403 or 404)
    const licenseRes = await request.get(`${RELEASE_BASE}license_server/`);
    expect([403, 404]).toContain(licenseRes.status());
  });

  test('Phase E.2: High-Value Local Assets & Zero External CDN Audit', async ({ page, request }) => {
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/favicon/);

    const assets = [
      'student_management/assets/vendors/bootstrap/css/bootstrap.min.css',
      'student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js',
      'student_management/assets/vendors/font-awesome-6/css/all.min.css',
      'student_management/assets/vendors/tabler-icons/tabler-icons.min.css',
      'student_management/assets/vendors/datatables/datatables.min.css',
      'student_management/assets/vendors/qrcode/qrcode.min.js',
      'student_management/assets/vendors/html5-qrcode/html5-qrcode.min.js',
      'student_management/assets/vendors/jszip/jszip.min.js',
      'student_management/assets/vendors/pdfmake/pdfmake.min.js',
      'student_management/assets/vendors/sortable/sortable.min.js',
      'student_management/assets/css/app_shell.css'
    ];

    for (const asset of assets) {
      const res = await request.get(`${RELEASE_BASE}${asset}`);
      expect(res.status(), `Asset failed: ${asset}`).toBe(200);
    }

    // Check login page has 0 external CDNs
    const loginRes = await page.goto(`${RELEASE_BASE}auth/login.php`, { waitUntil: 'domcontentloaded' });
    expect(loginRes?.status()).toBe(200);
    const loginHtml = await page.content();
    expect(loginHtml).not.toContain('cdnjs.cloudflare.com');
    expect(loginHtml).not.toContain('fonts.googleapis.com');
    expect(loginHtml).not.toContain('cdn.jsdelivr.net');

    errorMonitor.assertNoErrors('Local Assets & Zero CDN');
  });

  test('Phase E.3: Administrator Login, Session Management & Dashboard Load', async ({ page, context }) => {
    const errorMonitor = new ErrorMonitor(page);

    await loginAsReleaseAdmin(page);

    // Verify dashboard load
    await expect(page).toHaveURL(/student_management|dashboard/);
    const dashboardHtml = await page.content();
    expect(dashboardHtml).toContain('Dashboard');
    expect(dashboardHtml).not.toContain('cdnjs.cloudflare.com');
    expect(dashboardHtml).not.toContain('fonts.googleapis.com');

    // Verify session cookies exist
    const cookies = await context.cookies();
    const sessionCookie = cookies.find(c => c.name.toLowerCase().includes('session') || c.name.toLowerCase().includes('scholaraims'));
    expect(sessionCookie, 'Session cookie must be established').toBeTruthy();

    // Verify clean logout
    await page.goto(`${RELEASE_BASE}auth/logout.php`, { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/login|auth/);

    errorMonitor.assertNoErrors('Login, Session & Dashboard Load');
  });

  test('Phase E.4: Core SPA Navigation across Required Modules', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    const modules = [
      { name: 'Dashboard', file: 'dashboard_home.php' },
      { name: 'Students', file: 'students.php' },
      { name: 'Departments', file: 'departments.php' },
      { name: 'Fee Packages', file: 'fees.php' },
      { name: 'Invoices', file: 'fee_invoices.php' },
      { name: 'Fee Reports', file: 'fee_reports.php' },
      { name: 'Daybook', file: 'daybook.php' },
      { name: 'Finance Overview', file: 'fee_reports.php?tab=reconciliation' }
    ];

    for (const mod of modules) {
      console.log(`[E2E SPA] Testing module navigation: ${mod.name} (${mod.file})...`);
      await page.evaluate((m) => {
        if (typeof window.loadModule === 'function') {
          window.loadModule(m);
        }
      }, mod.file);

      await page.waitForTimeout(600);
      const content = page.locator('#module-content');
      await expect(content).toBeVisible({ timeout: 10000 });
      const html = await content.innerHTML();
      expect(html).not.toContain('Fatal error');
      expect(html).not.toContain('Parse error');
      expect(html).not.toContain('SQLSTATE');
      expect(html).not.toContain('This module is disabled or you do not have access');
    }

    errorMonitor.assertNoErrors('Core SPA Navigation');
  });

  test('Phase E.5: Invoices Installment Features & Plan Creation', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    // 1. Navigate to Fee Packages
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('fees.php');
      }
    });
    await page.waitForTimeout(600);
    await expect(page.locator('#module-content')).toBeVisible();

    // 2. Navigate to Fee Invoices
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('fee_invoices.php');
      }
    });
    await page.waitForTimeout(600);
    const invoicesContent = page.locator('#module-content');
    await expect(invoicesContent).toBeVisible();

    const invHtml = await invoicesContent.innerHTML();
    expect(invHtml).not.toContain('Fatal error');
    expect(invHtml).not.toContain('SQLSTATE');
    await expect(invoicesContent.locator('#splitForm')).toHaveCount(1);
    await expect(invoicesContent.locator('#splitParts')).toHaveCount(1);

    errorMonitor.assertNoErrors('Invoices Installment Verification');
  });

  test('Phase E.6: Fee Reports Parity & Legacy Bank Scroll Fallback', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    // Navigate to fee_reports.php
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('fee_reports.php');
      }
    });
    await page.waitForTimeout(800);
    const content = page.locator('#module-content');
    await expect(content).toBeVisible();

    // Verify fee report tabs
    const tabs = [
      'daily_cash',
      'challan_register',
      'installment_balance',
      'other_fee_register',
      'concession',
      'ledger'
    ];

    for (const tab of tabs) {
      console.log(`[E2E Report] Checking fee report tab: ${tab}...`);
      await page.evaluate((t) => {
        if (typeof window.loadModule === 'function') {
          window.loadModule(`fee_reports.php?tab=${t}`);
        }
      }, tab);
      await page.waitForTimeout(500);
      const tabHtml = await content.innerHTML();
      expect(tabHtml).not.toContain('Fatal error');
      expect(tabHtml).not.toContain('SQLSTATE');
      expect(tabHtml).not.toContain('Undefined variable');
    }

    // Verify disabled Bank Scroll tab fallback
    console.log('[E2E Report] Checking legacy ?tab=bank_scroll fallback...');
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('fee_reports.php?tab=bank_scroll');
      }
    });
    await page.waitForTimeout(500);
    const scrollHtml = await content.innerHTML();
    expect(scrollHtml).not.toContain('Fatal error');
    expect(scrollHtml).not.toContain('SQLSTATE');

    errorMonitor.assertNoErrors('Fee Reports Parity');
  });

  test('Phase E.7: Security Route Guards (Real HTTP Fail-Closed Checks)', async ({ page, request }) => {
    // 1. Anonymous request to protected student_management endpoint gets real HTTP 302 redirect to login
    const anonRes = await request.get(`${RELEASE_BASE}student_management/fee_invoices.php`, { maxRedirects: 0 });
    expect(anonRes.status()).toBe(302);
    expect(anonRes.headers()['location']).toContain('login');

    // 2. Anonymous request to fee_reports.php gets real HTTP 302 redirect
    const anonReportRes = await request.get(`${RELEASE_BASE}student_management/fee_reports.php`, { maxRedirects: 0 });
    expect(anonReportRes.status()).toBe(302);
    expect(anonReportRes.headers()['location']).toContain('login');

    // 3. An authenticated POST with an invalid CSRF token fails at the CSRF gate.
    await loginAsReleaseAdmin(page);
    const csrfFailRes = await page.request.post(`${RELEASE_BASE}student_management/fees.php?ajax=1`, {
      form: { action: 'delete_invoice', id: 999 },
      maxRedirects: 0
    });
    expect(csrfFailRes.status()).toBe(200);
    const csrfBody = await csrfFailRes.text();
    expect(csrfBody).toContain('Invalid or expired security token');
  });

});
