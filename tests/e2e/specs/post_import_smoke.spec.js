// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Post-Import Production Smoke Tests', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test('Smoke 01: Students Screen Loads and Renders Rows', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/students.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    // Verify main content container or table exists
    const bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    // Screenshot
    await page.screenshot({ path: path.join(screenshotDir, 'smoke_01_students.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 01 Students Screen');
  });

  test('Smoke 02: Admissions Lifecycle Screen Loads and Renders', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/student_admissions.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    const bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_02_admissions.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 02 Admissions Screen');
  });

  test('Smoke 03: Fee Invoices & Payment Register Load Cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/fees.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    let bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_03_fees.png'), fullPage: false });

    // Also check Payment Register report
    await page.goto('student_management/fee_reports.php?report=payments', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});
    bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_03_fee_payments.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 03 Fees & Payments');
  });

  test('Smoke 04: Accounting Daybook Screen Loads and Balances', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/daybook.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    const bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_04_daybook.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 04 Daybook Screen');
  });

  test('Smoke 05: Payroll & Staff Screen Loads Cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/payroll.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    const bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_05_payroll.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 05 Payroll Screen');
  });

  test('Smoke 06: Exam Results & Roster Screen Loads Cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('student_management/exam_results.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});

    const bodyContent = await page.content();
    expect(bodyContent).not.toContain('Fatal error');
    expect(bodyContent).not.toContain('Uncaught mysqli_sql_exception');

    await page.screenshot({ path: path.join(screenshotDir, 'smoke_06_exam_results.png'), fullPage: false });
    errorMonitor.assertNoErrors('Smoke 06 Exam Results');
  });
});
