// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const screenshotDir = path.resolve(__dirname, '../screenshots');

test.describe('Student UI Portal & Workflow Review', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test('Workflow 01: Imported Student Login with Roll Number and Password', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);

    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
    
    // Login with sample imported student: 19-MT-1 / Falcon#969
    await page.fill('#exampleInputEmail1', '19-MT-1');
    await page.fill('#exampleInputPassword1', 'Falcon#969');
    await auth.solveMathCaptcha();

    await Promise.all([
      page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
      page.click('#loginSubmit')
    ]);

    await expect(page).toHaveURL(/\/portal(?:#.*)?$/, { timeout: 15000 });
    await expect(page.locator('#content-area .db-card').first()).toBeVisible({ timeout: 15000 });
    await expect(page.getByText('Personal Fee Summary & Challan')).toBeVisible();
    await expect(page.getByText('Student Quick Actions')).toBeVisible();

    // Screenshot
    await page.screenshot({ path: path.join(screenshotDir, 'workflow_01_student_login.png'), fullPage: false });

    // Assert zero PHP fatal errors or notices in page
    const pageHtml = await page.content();
    expect(pageHtml).not.toContain('Fatal error');
    expect(pageHtml).not.toContain('Uncaught mysqli_sql_exception');
    expect(pageHtml).not.toContain('Parse error');

    errorMonitor.assertNoErrors('Student Portal Landing');
  });

  test('Workflow 02: Student Portal UI Components and Navigation Render Cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);

    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
    await page.fill('#exampleInputEmail1', '19-MT-1');
    await page.fill('#exampleInputPassword1', 'Falcon#969');
    await auth.solveMathCaptcha();

    await Promise.all([
      page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
      page.click('#loginSubmit')
    ]);

    await expect(page).toHaveURL(/\/portal(?:#.*)?$/, { timeout: 15000 });
    await expect(page.locator('#content-area .db-card').first()).toBeVisible({ timeout: 15000 });

    await page.evaluate(() => { window.location.hash = 'fees'; });
    await expect(page.getByRole('heading', { name: 'My Fees & Vouchers' })).toBeVisible({ timeout: 15000 });
    await expect(page.getByText('Total Billed')).toBeVisible();

    await page.screenshot({ path: path.join(screenshotDir, 'workflow_02_student_portal.png'), fullPage: false });

    // Check page title and structure
    const pageTitle = await page.title();
    expect(pageTitle).toBeTruthy();

    const bodyHtml = await page.content();
    expect(bodyHtml).not.toContain('Fatal error');
    expect(bodyHtml).not.toContain('Uncaught Error');

    errorMonitor.assertNoErrors('Student Portal Navigation');
  });

  test('Workflow 03: Public fee voucher lookup is available without login', async ({ page }) => {
    await page.goto('fee-voucher', { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('heading', { name: 'Find your fee voucher' })).toBeVisible();
    await expect(page.getByLabel('Student roll number')).toBeVisible();
    await expect(page.getByLabel('Date of birth or full CNIC/B-Form')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Open latest voucher' })).toBeVisible();
  });
});
