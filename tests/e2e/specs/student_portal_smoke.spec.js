// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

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

    // Check we navigated away from login.php
    const currentUrl = page.url();
    expect(currentUrl).not.toContain('login.php');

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
    await page.fill('#exampleInputEmail1', 'std202619mt1');
    await page.fill('#exampleInputPassword1', 'Falcon#969');
    await auth.solveMathCaptcha();

    await Promise.all([
      page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
      page.click('#loginSubmit')
    ]);

    await page.screenshot({ path: path.join(screenshotDir, 'workflow_02_student_portal.png'), fullPage: false });

    // Check page title and structure
    const pageTitle = await page.title();
    expect(pageTitle).toBeTruthy();

    const bodyHtml = await page.content();
    expect(bodyHtml).not.toContain('Fatal error');
    expect(bodyHtml).not.toContain('Uncaught Error');

    errorMonitor.assertNoErrors('Student Portal Navigation');
  });
});
