// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const screenshotDir = path.resolve(__dirname, '../screenshots');

test.describe('Student UI Portal & Workflow Review', () => {
  test.beforeAll(() => {
    if (!process.env.E2E_STUDENT_ROLL || !process.env.E2E_STUDENT_PASSWORD) throw Error('Configure the isolated student roll and password');
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test('Workflow 01: Imported Student Login with Roll Number and Password', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);

    await page.goto('auth/login.php', { waitUntil: 'domcontentloaded' });
    
    await page.fill('#exampleInputEmail1', process.env.E2E_STUDENT_ROLL || '');
    await page.fill('#exampleInputPassword1', process.env.E2E_STUDENT_PASSWORD || '');
    await auth.solveMathCaptcha();

    await Promise.all([
      page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
      page.click('#loginSubmit')
    ]);

    await expect(page).toHaveURL(/\/portal(?:#.*)?$/, { timeout: 15000 });
    await expect(page.locator('.sp-home .sp-grid section').first()).toBeVisible({ timeout: 15000 });
    await expect(page.getByText('Fee summary')).toBeVisible();
    await expect(page.locator('#sidebar .sp-group').filter({hasText: 'Academics'})).toBeVisible();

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
    await page.fill('#exampleInputEmail1', process.env.E2E_STUDENT_ROLL || '');
    await page.fill('#exampleInputPassword1', process.env.E2E_STUDENT_PASSWORD || '');
    await auth.solveMathCaptcha();

    await Promise.all([
      page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
      page.click('#loginSubmit')
    ]);

    await expect(page).toHaveURL(/\/portal(?:#.*)?$/, { timeout: 15000 });
    await expect(page.locator('.sp-home .sp-grid section').first()).toBeVisible({ timeout: 15000 });

    await page.evaluate(() => { window.location.hash = 'fees'; });
    await expect(page.getByText('Contract Total')).toBeVisible({ timeout: 15000 });
    await expect(page.getByRole('navigation', { name: 'Breadcrumb' })).toContainText('Home');
    await expect(page.getByRole('navigation', { name: 'Breadcrumb' })).toContainText('My fees');
    await expect(page.getByRole('heading', { name: 'My Fees & Vouchers' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Print Current Voucher' })).toHaveCount(0);
    await expect(page.locator('.student-fee-summary .fee-summary-card')).toHaveCount(3);
    await expect(page.locator('.student-fee-summary .fee-summary-card .icon-circle')).toHaveCount(3);

    await page.screenshot({ path: path.join(screenshotDir, 'workflow_02_student_portal.png'), fullPage: false });

    await page.evaluate(() => { window.location.hash = 'profile'; });
    await expect(page.getByRole('heading', { name: 'Personal Details' })).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#studentProfileUsername')).toBeVisible();
    await expect(page.locator('#studentProfileUsername')).not.toHaveValue('');
    const profileUsername = await page.locator('#studentProfileUsername').inputValue();
    await expect(page.locator('#studentProfileSummaryUsername')).toHaveText(profileUsername);
    await expect(page.locator('#studentProfileEmail')).toBeVisible();
    await expect(page.locator('#studentEmailRequestOtp')).toBeVisible();
    expect(await page.evaluate(() => window.studentProfileEmailHandlersBound === true)).toBe(true);
    await page.locator('#studentProfileEmail').fill('');
    await page.locator('#studentEmailRequestOtp').evaluate((button) => button.click());
    await expect(page.locator('#studentEmailChangeHelp')).toContainText('Enter a valid email address');
    let otpRequestBody = '';
    await page.route('**/student_profile.php?ajax=1', async (route) => {
      otpRequestBody = route.request().postData() || '';
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ status: 'success', message: 'OTP accepted for UI test.', request_id: 1 })
      });
    });
    await page.locator('#studentProfileEmail').fill('e2e_test_otp@example.invalid');
    await page.locator('#studentEmailRequestOtp').evaluate((button) => button.click());
    await expect(page.locator('#studentEmailOtpPanel')).toBeVisible();
    expect(otpRequestBody).toContain('request_email_change');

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
    await expect(page.getByRole('heading', { name: /How to find your voucher/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'View my vouchers' })).toBeVisible();

    await page.setViewportSize({ width: 375, height: 812 });
    await expect(page.locator('.voucher-lookup-card')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  });
});
