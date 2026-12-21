// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper } = require('../helpers/auth.helper');

const RELEASE_BASE = process.env.RELEASE_BASE_URL || 'http://localhost/scholaraims_release_test/';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?\/scholaraims(_release_test)?\/$/.test(RELEASE_BASE)) {
  throw new Error('Release validation requires an isolated localhost installation');
}

test.describe('ScholarAIMS Fresh Production Release Package Verification', () => {
  const adminCredentials = {
    email: 'release_admin@scholaraims.test',
    password: process.env.RELEASE_TEST_ADMIN_PASSWORD || 'ReleaseAdminPass123!'
  };

  /**
   * Helper: Solve Arithmetic Math Captcha on fresh installation
   */
  async function solveMathCaptcha(page) {
    const captchaImg = page.locator('#captchaImg, img[src*="captcha_gen.php"]');
    if (await captchaImg.isVisible({ timeout: 2000 }).catch(() => false)) {
      const refreshBtn = page.locator('#btnRefreshCaptcha');
      if (await refreshBtn.isVisible().catch(() => false)) {
        await Promise.all([
          page.waitForResponse(resp => resp.url().includes('captcha_gen.php') && resp.status() === 200),
          refreshBtn.click()
        ]);
      }

      const svgData = await captchaImg.evaluate((img) => {
        const src = img.getAttribute('src') || '';
        if (src.startsWith('data:image/svg+xml;utf8,')) {
          return decodeURIComponent(src.replace('data:image/svg+xml;utf8,', ''));
        }
        return '';
      });

      if (svgData) {
        const match = svgData.match(/(\d+)\s*([+\-*])\s*(\d+)\s*=\s*\?/);
        if (match) {
          const num1 = parseInt(match[1], 10);
          const op = match[2];
          const num2 = parseInt(match[3], 10);
          let ans = 0;
          if (op === '+') ans = num1 + num2;
          else if (op === '-') ans = num1 - num2;
          else if (op === '*') ans = num1 * num2;
          const input = page.locator('input[name="captcha_answer"], #captchaInput');
          await input.fill(String(ans));
        }
      }
    }
  }

  /**
   * Helper: Login to fresh installation
   */
  async function loginAsReleaseAdmin(page) {
    const auth = new AuthHelper(page);
    await page.goto(`${RELEASE_BASE}auth/login.php`, { waitUntil: 'domcontentloaded' });
    await auth.login(adminCredentials.email, adminCredentials.password, '/student_management', `${RELEASE_BASE}auth/login.php`);
  }

  test('Phase 3: Installer Security & Access Verification', async ({ page, request }) => {
    const errorMonitor = new ErrorMonitor(page);
    errorMonitor.ignoreUrls(/\.env/, /install\/index\.php/, /install\/schema\.sql/, /license_server/);

    // 1. .env direct download is blocked (HTTP 403)
    const envRes = await request.get(`${RELEASE_BASE}.env`);
    expect(envRes.status()).toBe(403);

    // 2. A locked installer must redirect before rendering any setup content.
    // APIRequestContext follows redirects by default, so inspect this response directly.
    const installRes = await request.get(`${RELEASE_BASE}install/index.php`, { maxRedirects: 0 });
    expect(installRes.status()).toBe(302);
    expect(installRes.headers()['location']).toBe('../');

    // 3. install/schema.sql is protected (HTTP 403)
    const schemaRes = await request.get(`${RELEASE_BASE}install/schema.sql`);
    expect(schemaRes.status()).toBe(403);

    // 4. license_server is absent from customer package (HTTP 403 or 404)
    const licenseRes = await request.get(`${RELEASE_BASE}license_server/`);
    expect([403, 404]).toContain(licenseRes.status());

    errorMonitor.assertNoErrors('Installer Security Checks');
  });

  test('Phase 4: First Login, Session & Dashboard Load', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const loginRes = await page.goto(`${RELEASE_BASE}auth/login.php`, { waitUntil: 'domcontentloaded' });
    expect(loginRes?.status()).toBe(200);

    // Check no external CDNs in login page
    const loginHtml = await page.content();
    expect(loginHtml).not.toContain('cdnjs.cloudflare.com');
    expect(loginHtml).not.toContain('fonts.googleapis.com');

    // Login as Admin using AuthHelper
    const auth = new AuthHelper(page);
    await auth.login(adminCredentials.email, adminCredentials.password, '/student_management', `${RELEASE_BASE}auth/login.php`);

    await expect(page).toHaveURL(/student_management|dashboard/);
    const dashboardHtml = await page.content();
    expect(dashboardHtml).toContain('Dashboard');

    // Test clean logout
    await auth.logout();
    await expect(page).toHaveURL(/login|auth/);

    errorMonitor.assertNoErrors('First Login');
  });

  test('Phase 5: High-Value Local Assets Audit', async ({ request }) => {
    const assets = [
      'student_management/assets/vendors/bootstrap/css/bootstrap.min.css',
      'student_management/assets/vendors/bootstrap/js/bootstrap.bundle.min.js',
      'student_management/assets/vendors/font-awesome-6/css/all.min.css',
      'student_management/assets/vendors/tabler-icons/tabler-icons.min.css',
      'student_management/assets/vendors/datatables/dataTables.bootstrap5.min.css',
      'student_management/assets/vendors/qrcode/qrcode.min.js',
      'student_management/assets/vendors/html5-qrcode/html5-qrcode.min.js',
      'student_management/assets/vendors/jszip/jszip.min.js',
      'student_management/assets/vendors/pdfmake/pdfmake.min.js',
      'student_management/assets/vendors/sortable/Sortable.min.js',
      'student_management/assets/css/app_shell.css'
    ];

    for (const asset of assets) {
      const res = await request.get(`${RELEASE_BASE}${asset}`);
      expect(res.status(), `Asset failed: ${asset}`).toBe(200);
    }
  });

  test('Phase 6: Core SPA Navigation across 18 modules', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    const modules = [
      'dashboard_home.php',
      'students.php',
      'student_admissions.php',
      'fees.php',
      'fee_invoices.php',
      'attendance.php',
      'attendance_records.php',
      'timetables.php',
      'subjects.php',
      'departments.php',
      'homework.php',
      'quizzes.php',
      'performance.php',
      'library_books.php',
      'settings/staff_management.php',
      'institution_profile.php',
      'system_backups.php',
      'license_status.php'
    ];

    for (const mod of modules) {
      await page.evaluate((m) => {
        if (typeof window.loadModule === 'function') {
          window.loadModule(m);
        }
      }, mod);

      await page.waitForTimeout(300);
      const content = page.locator('#module-content');
      await expect(content).toBeVisible({ timeout: 10000 });
      const html = await content.innerHTML();
      expect(html).not.toContain('This module is disabled or you do not have access');
    }

    errorMonitor.assertNoErrors('SPA Navigation Audit');
  });

  test('Phase 7: Fresh Database Business Flow (Create Department & Subject)', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    // 1. Navigate to Departments
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('departments.php');
      }
    });
    await page.waitForTimeout(500);

    const testDeptName = `RELEASE_TEST_Dept_${Date.now()}`;

    // Add Department
    const addDeptBtn = page.locator('button[data-bs-target="#addDeptModal"], .btn-add-dept, button:has-text("Add Department"), button:has-text("New Department")').first();
    await expect(addDeptBtn).toBeVisible({ timeout: 10000 });
    await addDeptBtn.click();

    const addModal = page.locator('#addDeptModal');
    await expect(addModal).toBeVisible({ timeout: 5000 });
    await addModal.locator('input[name="dept_name"]').fill(testDeptName);
    await addModal.locator('textarea[name="description"]').fill('Release verification department');

    const submitAdd = addModal.locator('#addDeptSubmit, button[type="submit"]').first();
    await submitAdd.click();

    await expect(addModal).not.toBeVisible({ timeout: 10000 });

    const deptCard = page.locator(`.dept-card-horizontal:has-text("${testDeptName}"), #module-content:has-text("${testDeptName}")`);
    await expect(deptCard.first()).toBeVisible({ timeout: 10000 });

    // Clean up created department
    const cardEl = page.locator(`.dept-card-horizontal:has-text("${testDeptName}")`).first();
    const menuBtn = cardEl.locator('.card-menu-btn');
    if (await menuBtn.isVisible().catch(() => false)) {
      await menuBtn.click();
      const deleteBtn = cardEl.locator('.js-delete-dept');
      await deleteBtn.click();

      const confirmModal = page.locator('#smartConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });

      const confirmBtn = confirmModal.locator('#smartConfirmBtn, .smart-confirm-btn');
      await confirmBtn.click();
      await page.waitForTimeout(500);
    }

    errorMonitor.assertNoErrors('Fresh Database Business Flow');
  });

  test('Phase 8: QR, 2FA, & Printable Route Integrity', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await loginAsReleaseAdmin(page);

    // 1. QR Generator module
    await page.evaluate(() => {
      if (typeof window.loadModule === 'function') {
        window.loadModule('qr_generator.php');
      }
    });
    await page.waitForTimeout(500);
    await expect(page.locator('#module-content')).toBeVisible({ timeout: 10000 });

    // 2. 2FA setup page
    await page.goto(`${RELEASE_BASE}auth/setup_2fa.php`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('body')).toBeVisible();

    // 3. Printable challan route
    const challanRes = await page.goto(`${RELEASE_BASE}registration-portal/print_challan.php`, { waitUntil: 'domcontentloaded' });
    expect(challanRes?.status()).toBe(200);
    const challanHtml = await page.content();
    expect(challanHtml).not.toContain('cdnjs.cloudflare.com');

    // 4. Printable admit card route
    const admitRes = await page.goto(`${RELEASE_BASE}registration-portal/print_admit_card.php`, { waitUntil: 'domcontentloaded' });
    expect(admitRes?.status()).toBe(200);
    const admitHtml = await page.content();
    expect(admitHtml).not.toContain('cdnjs.cloudflare.com');

    errorMonitor.assertNoErrors('QR, 2FA & Printables');
  });
});
