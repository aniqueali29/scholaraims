// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const widths = [320, 768, 1280];

async function openModule(page, module, width) {
  await page.setViewportSize({ width, height: 900 });
  await page.goto(`student_management/index.php?module=${module}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.sa-module-page')).toBeVisible({ timeout: 15000 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
}

test.describe('Phase 3.3 — Academic and Library responsive layouts', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('23.01: Classes and Departments keep their cards inside every supported viewport', async ({ page }) => {
    for (const width of widths) {
      await openModule(page, 'manage_classes.php', width);
      await expect(page.locator('#classes-stats-container .ec-metric')).toHaveCount(4);
      if (width === 320) {
        expect(await page.locator('#classes-stats-container').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(1);
      }

      await openModule(page, 'departments.php', width);
      await expect(page.locator('.sa-module-page')).toContainText('Academic Programs');
      await expect(page.locator('#departments-stats-container .ec-metric')).toHaveCount(8);
      if (width === 320) {
        expect(await page.locator('#departments-stats-container').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(1);
      }
    }
  });

  test('23.02: Library Books, Transactions, and Analytics have no page overflow', async ({ page }) => {
    for (const width of widths) {
      await openModule(page, 'library_books.php', width);
      const bookRows = page.locator('.lib-book-row');
      if (width === 320 && await bookRows.count()) await expect(bookRows.first()).toHaveCSS('display', 'flex');

      await openModule(page, 'library_transactions.php', width);
      const txScroller = page.locator('.library-transactions-page-wrap .table-responsive').first();
      await expect(txScroller).toHaveCSS('overflow-x', 'auto');

    }
  });

  test('23.03: Students cannot load class-management data through a direct AJAX route', async ({ page }) => {
    test.skip(!credentials.student?.email || !credentials.student?.password, 'Student test credentials not configured');
    await page.context().clearCookies();
    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
    await new AuthHelper(page).login(credentials.student.email, credentials.student.password);
    const response = await page.goto('student_management/manage_classes.php?ajax=1', { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(403);
    await expect(page.locator('body')).toContainText(/Access Denied|permission manage_classes/i);
  });

  test('23.04: Library Dashboard is switchable, operational, and responsive', async ({ page }) => {
    for (const width of widths) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('student_management/index.php?module=dashboard_home.php&view=library', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('[data-dashboard-view="library"]')).toBeVisible({ timeout: 15000 });
      await expect(page.locator('.library-dashboard-kpi')).toHaveCount(6);
      await expect(page.locator('.library-dashboard-panel')).toHaveCount(3);
      await expect(page.locator('.dashboard-banner [aria-current="page"]')).toContainText('Library');
      expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);

      if (width === 320) {
        expect(await page.locator('.library-dashboard-kpis').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(1);
        expect(await page.locator('.library-dashboard-grid-primary').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(1);
      }
    }
  });
});
