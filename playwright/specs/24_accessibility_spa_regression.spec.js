// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

function contrastRatio(first, second) {
  const luminance = color => color.slice(0, 3).map(value => value / 255).map(value => value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
    .reduce((total, value, index) => total + value * [0.2126, 0.7152, 0.0722][index], 0);
  const [a, b] = [luminance(first), luminance(second)].sort((left, right) => right - left);
  return (a + 0.05) / (b + 0.05);
}

async function loginFresh(page, account) {
  await page.context().clearCookies();
  await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
  await new AuthHelper(page).login(account.email, account.password);
}

test.describe('Phase 3.4 — Keyboard, focus, and SPA regression checks', () => {
  test('24.01: Daily Cash filters and submission work by keyboard with named controls', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await loginFresh(page, credentials.accountant);
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    const date = page.getByLabel('Collection Date', { exact: true });
    await date.fill('2001-01-01');
    const filter = page.locator('#dailyFilterSubmitBtn');
    await expect(filter).toHaveAccessibleName(/Filter/i);
    await filter.focus();
    await page.keyboard.press('Shift+Tab');
    await expect(page.locator('#dailyFilterSearch')).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(filter).toBeFocused();
    const response = page.waitForResponse(result => result.request().method() === 'GET'
      && result.url().includes('fee_reports.php')
      && new URL(result.url()).searchParams.get('daily_date') === '2001-01-01');
    await page.keyboard.press('Enter');
    expect((await response).ok()).toBeTruthy();
    await expect(date).toHaveValue('2001-01-01');
  });

  test('24.02: Department modal traps focus and restores it to its keyboard trigger', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await loginFresh(page, credentials.admin);
    await page.goto('student_management/index.php?module=departments.php', { waitUntil: 'domcontentloaded' });
    const trigger = page.locator('button[data-bs-target="#addDeptModal"], button:has-text("New Department"), button:has-text("Add Department")').first();
    await expect(trigger).toBeVisible({ timeout: 15000 });
    await trigger.focus();
    await page.keyboard.press('Enter');
    const modal = page.locator('#addDeptModal');
    await expect(modal).toBeVisible();
    await expect.poll(() => modal.evaluate(element => element.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(modal).not.toBeVisible();
    await expect(trigger).toBeFocused();
  });

  test('24.03: Repeated SPA visits make one module request per navigation and leave no modal backdrop', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await loginFresh(page, credentials.admin);
    const requests = [];
    page.on('request', request => {
      if (request.method() === 'GET' && request.url().includes('student_management/') && request.url().includes('ajax=1')) requests.push(request.url());
    });

    for (const module of ['fee_reports.php?filter=this_month', 'library_books.php', 'fee_reports.php?filter=this_month']) {
      const response = page.waitForResponse(result => result.request().method() === 'GET'
        && result.url().includes(module.split('?')[0])
        && result.url().includes('ajax=1'));
      await page.evaluate(target => window.loadModule(target), module);
      await response;
      await expect(page.locator('#module-content')).not.toBeEmpty();
    }

    // The student fee position panel fetches its own content after the shell loads.
    const reports = requests.filter(url => url.includes('fee_reports.php')).map(url => new URL(url));
    const panel = url => url.searchParams.get('student_position_content') === '1';
    expect(reports.filter(url => !panel(url))).toHaveLength(2);
    expect(reports.filter(panel).length).toBeLessThanOrEqual(2);
    expect(requests.filter(url => url.includes('library_books.php')).length).toBe(1);
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
  });

  test('24.04: Reflow, visible focus, contrast, and the Fee Reports filter visual stay stable at 200% equivalent width', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await loginFresh(page, credentials.accountant);
    await page.setViewportSize({ width: 640, height: 900 });
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await page.locator('#dailyFilterDate').fill('2001-01-01');
    const generate = page.locator('#dailyFilterSubmitBtn');
    await generate.evaluate(element => element.focus({ focusVisible: true }));
    await expect(generate).toBeFocused();
    const colors = await generate.evaluate(element => {
      const style = getComputedStyle(element);
      return [style.color, style.backgroundColor, style.outlineColor, style.outlineWidth].map(value => value.match(/\d+/g)?.map(Number) || []);
    });
    expect(colors[3][0]).toBeGreaterThanOrEqual(3);
    expect(contrastRatio(colors[0], colors[1])).toBeGreaterThanOrEqual(4.5);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(1);
    await expect(page.locator('.fee-report-filter-panel')).toHaveScreenshot('daily-cash-controls-reflow-640.png', { animations: 'disabled' });
  });
});
