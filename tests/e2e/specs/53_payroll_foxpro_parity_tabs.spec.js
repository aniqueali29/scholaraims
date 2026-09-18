// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('FoxPro Parity — Payroll Module Extensions QA Suite', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('53.01: Verify Provident Fund tab and modal dialogs', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=pf', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const pfTabBtn = page.locator('button[data-payroll-tab="pf"]');
    await expect(pfTabBtn).toBeVisible({ timeout: 15000 });
    await expect(pfTabBtn).toHaveClass(/active/);

    const pfPane = page.locator('#tab-pf');
    await expect(pfPane).toBeVisible();

    // Verify KPI metrics
    await expect(pfPane.getByText('Employee Deduction Rate', { exact: true })).toBeVisible();
    await expect(pfPane.getByText('Employer Matching Share', { exact: true })).toBeVisible();

    // Verify Configure Rate Policy Modal
    const configBtn = pfPane.locator('button:has-text("Configure PF Rates")');
    if (await configBtn.isVisible()) {
      await configBtn.click();
      const modal = page.locator('#pfPolicyModal');
      await expect(modal).toBeVisible();
      await modal.locator('button.btn-close').click();
    }

    await page.screenshot({ path: path.join(screenshotDir, 'payroll_pf_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors('53.01 Provident Fund Presentation');
  });

  test('53.02: Verify Bank Advice Letters tab and generation modal', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=bank_letters', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const bankLettersTabBtn = page.locator('button[data-payroll-tab="bank_letters"]');
    await expect(bankLettersTabBtn).toBeVisible({ timeout: 15000 });
    await expect(bankLettersTabBtn).toHaveClass(/active/);

    const lettersPane = page.locator('#tab-bank-letters');
    await expect(lettersPane).toBeVisible();

    // Verify Generate Bank Advice Letter button and modal
    const generateBtn = lettersPane.locator('button:has-text("Generate Bank Advice Letter")');
    await expect(generateBtn).toBeVisible();
    await generateBtn.click();

    const letterModal = page.locator('#generateBankLetterModal');
    await expect(letterModal).toBeVisible();
    await letterModal.locator('button.btn-close').click();

    await page.screenshot({ path: path.join(screenshotDir, 'payroll_bank_letters_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors('53.02 Bank Letters Presentation');
  });

  test('53.03: Verify Advances & Loans tab and modals', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=advances', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const advancesTabBtn = page.locator('button[data-payroll-tab="advances"]');
    await expect(advancesTabBtn).toBeVisible({ timeout: 15000 });
    await expect(advancesTabBtn).toHaveClass(/active/);

    const advancesPane = page.locator('#tab-advances');
    await expect(advancesPane).toBeVisible();

    // Verify Loan Balances KPI cards
    await expect(advancesPane.getByText('Total Loan Principal', { exact: true })).toBeVisible();
    await expect(advancesPane.getByText('Loan Recoveries to Date', { exact: true })).toBeVisible();
    await expect(advancesPane.getByText('Outstanding Loan Balance', { exact: true })).toBeVisible();

    // Verify Issue Advance modal
    const issueBtn = advancesPane.locator('button:has-text("Issue Expense Advance")');
    if (await issueBtn.isVisible()) {
      await issueBtn.click();
      const advModal = page.locator('#newAdvanceModal');
      await expect(advModal).toBeVisible();
      await advModal.locator('button.btn-close').click();
    }

    await page.screenshot({ path: path.join(screenshotDir, 'payroll_advances_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors('53.03 Advances & Loans Presentation');
  });

  test('53.04: Verify Historical DBF Archive tab and search filters', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=historical', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const histTabBtn = page.locator('button[data-payroll-tab="historical"]');
    await expect(histTabBtn).toBeVisible({ timeout: 15000 });
    await expect(histTabBtn).toHaveClass(/active/);

    const histPane = page.locator('#tab-historical');
    await expect(histPane).toBeVisible();

    // Verify Summary KPI cards
    await expect(histPane.getByText('Archived Records', { exact: true })).toBeVisible();
    await expect(histPane.getByText('Years Span', { exact: true })).toBeVisible();

    // Verify Search form
    const searchForm = page.locator('#historicalSearchForm');
    await expect(searchForm).toBeVisible();

    await page.screenshot({ path: path.join(screenshotDir, 'payroll_historical_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors('53.04 Historical DBF Presentation');
  });

  test('53.05: Verify Attendance & Leave Adjustments modal parity fields', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const openAdjBtn = page.locator('#btnOpenMonthAdjustmentsModal');
    await expect(openAdjBtn).toBeVisible();
    await openAdjBtn.click();

    const adjModal = page.locator('#monthAdjustmentsModal');
    await expect(adjModal).toBeVisible();

    // Verify FoxPro leave_loan_100 parity fields are in DOM
    await expect(adjModal.locator('#adjMorningExcess')).toBeVisible();
    await expect(adjModal.locator('#adjEveningExcess')).toBeVisible();
    await expect(adjModal.locator('#adjCasualLeave')).toBeVisible();
    await expect(adjModal.locator('#adjMedicalLeave')).toBeVisible();
    await expect(adjModal.locator('#adjEarnedLeave')).toBeVisible();
    await expect(adjModal.locator('#adjAbsentDays')).toBeVisible();
    await expect(adjModal.locator('#adjLateJoiningDays')).toBeVisible();
    await expect(adjModal.locator('#adjExcessDays')).toBeVisible();
    await expect(adjModal.locator('#adjManualDeduction')).toBeVisible();

    await adjModal.locator('button.btn-close').click();

    errorMonitor.assertNoErrors('53.05 Attendance & Leave Adjustments Parity');
  });
});
