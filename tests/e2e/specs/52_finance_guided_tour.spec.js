// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Interactive Finance Guided Tour (ALT + G) QA Suite', () => {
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

  /**
   * Helper: Wait for ScholarAIMS loading spinners to detach
   */
  async function waitForPageReady(page) {
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});
    await page.locator('#top-loader.loading').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});
    await page.locator('#module-content > *:not(#loader-fallback):not(.spinner-border)').first().waitFor({ state: 'visible', timeout: 15000 }).catch(() => {});
    await page.locator('#module-content.is-loading').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});
    await page.waitForTimeout(300);
  }

  test('52.01: Pressing ALT + G launches guided tour on every supported finance page with multi-step depth', async ({ page }) => {
    test.setTimeout(90000);
    const errorMonitor = new ErrorMonitor(page);

    const supportedPages = [
      { route: 'finance', name: 'Finance Dashboard / Fees', readySelector: '.sa-module-page, .sa-page-header-main' },
      { route: 'invoices', name: 'Invoices Ledger', readySelector: '.invoice-filter-toolbar, .table-responsive-invoices' },
      { route: 'fee-reports', name: 'Fee Reports & Analytics', readySelector: '.fee-reports-page-wrap' },
      { route: 'expense-management', name: 'Expense Management', readySelector: '#tab-expenses-btn' },
      { route: 'payroll', name: 'Staff Payroll & EOBI', readySelector: '#payrollTabs' },
      { route: 'daybook', name: 'Accounting Daybook', readySelector: '#daybookTabs' },
      { route: 'finance-settings', name: 'Finance Settings', readySelector: '#financeSettingsTabs' },
      { route: 'finance-help', name: 'Finance Help & Operations Guide', readySelector: '#financeHelpContainer, [data-tour="help-container"]' },
    ];

    for (const item of supportedPages) {
      await page.goto(item.route, { waitUntil: 'domcontentloaded' });
      await waitForPageReady(page);
      if (item.readySelector) {
        await expect(page.locator(item.readySelector).first()).toBeVisible({ timeout: 15000 });
      }

      // Trigger tour via keyboard shortcut ALT + G
      await page.keyboard.press('Alt+KeyG');

      // Verify tour popover appears
      const popover = page.locator('.driver-popover');
      await expect(popover).toBeVisible({ timeout: 8000 });

      // Verify progress text shows multi-step depth (> 1 step, typically 10-25)
      const progressText = page.locator('.driver-popover-progress-text');
      await expect(progressText).toBeVisible();
      const text = await progressText.innerText();
      const match = text.match(/Step\s+(\d+)\s+of\s+(\d+)/i);
      expect(match, `Progress text format on ${item.name} should match "Step X of Y", got "${text}"`).not.toBeNull();

      if (match) {
        const currentStep = parseInt(match[1], 10);
        const totalSteps = parseInt(match[2], 10);
        expect(currentStep).toBe(1);
        expect(totalSteps, `${item.name} tour must have multi-step depth (> 1 step)`).toBeGreaterThan(1);
      }

      // Dismiss tour cleanly using Escape
      await page.keyboard.press('Escape');
      await page.waitForTimeout(350);
      await expect(popover).not.toBeVisible();
    }

    errorMonitor.assertNoErrors();
  });

  test('52.02: Next, Previous, and Close / Skip controls operate cleanly across tour steps', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Press keyboard shortcut: ALT + G
    await page.keyboard.press('Alt+KeyG');

    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const progressText = page.locator('.driver-popover-progress-text');
    await expect(progressText).toContainText('Step 1 of');

    // Click Next button to advance to Step 2
    const nextBtn = page.locator('.driver-popover-next-btn');
    await expect(nextBtn).toBeVisible();
    await nextBtn.click();
    await page.waitForTimeout(400);
    await expect(progressText).toContainText('Step 2 of');

    // Click Previous button to return to Step 1
    const prevBtn = page.locator('.driver-popover-prev-btn');
    await expect(prevBtn).toBeVisible();
    await prevBtn.click();
    await page.waitForTimeout(400);
    await expect(progressText).toContainText('Step 1 of');

    // Close the tour using Close button
    const closeBtn = page.locator('.driver-popover-close-btn');
    await expect(closeBtn).toBeVisible();
    await closeBtn.click();
    await page.waitForTimeout(400);

    // Verify popover is dismissed
    await expect(popover).not.toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('52.03: Expense Management tour activates Vendors tab and returns safely without mutating data', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('expense-management', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#tab-expenses-btn')).toBeVisible({ timeout: 15000 });

    const vendorsTabBtn = page.locator('#tab-vendors-btn');
    const expensesTabBtn = page.locator('#tab-expenses-btn');
    await expect(expensesTabBtn).toHaveClass(/active/);
    await expect(vendorsTabBtn).not.toHaveClass(/active/);

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    // Step through the tour until vendors tab is activated
    const nextBtn = page.locator('.driver-popover-next-btn');
    let activated = false;
    for (let i = 0; i < 25; i++) {
      const isVendorsActive = await vendorsTabBtn.evaluate(el => el.classList.contains('active')).catch(() => false);
      if (isVendorsActive) {
        activated = true;
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(activated, 'Vendors tab should be activated automatically by the tour').toBe(true);
    await expect(vendorsTabBtn).toHaveClass(/active/);

    // Dismiss tour safely
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    await expect(popover).not.toBeVisible();

    // Verify no modal backdrop lingers and page is clean
    const backdrops = await page.locator('.modal-backdrop').count();
    expect(backdrops).toBe(0);

    errorMonitor.assertNoErrors();
  });

  test('52.04: Staff Payroll tour activates at least two payroll tabs automatically', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#payrollTabs')).toBeVisible({ timeout: 15000 });

    const runsTabBtn = page.locator('[data-payroll-tab="runs"]');
    const structuresTabBtn = page.locator('[data-payroll-tab="structures"]');

    // Initially runs tab is active
    await expect(runsTabBtn).toHaveClass(/active/);

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const activeTabsSeen = new Set(['runs']);
    const nextBtn = page.locator('.driver-popover-next-btn');

    for (let i = 0; i < 22; i++) {
      const isStructuresActive = await structuresTabBtn.evaluate(el => el.classList.contains('active')).catch(() => false);
      if (isStructuresActive) {
        activeTabsSeen.add('structures');
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(activeTabsSeen.size, 'Payroll tour must demonstrate at least two tabs').toBeGreaterThanOrEqual(2);
    await expect(structuresTabBtn).toHaveClass(/active/);

    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    await expect(popover).not.toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('52.05: Accounting Daybook tour activates at least two Daybook tabs automatically', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('daybook', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#daybookTabs')).toBeVisible({ timeout: 15000 });

    const daybookTabBtn = page.locator('#tab-daybook-btn');
    const vouchersTabBtn = page.locator('#tab-vouchers-btn');

    // Initially daybook tab is active
    await expect(daybookTabBtn).toHaveClass(/active/);

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const activeTabsSeen = new Set(['daybook']);
    const nextBtn = page.locator('.driver-popover-next-btn');

    for (let i = 0; i < 22; i++) {
      const isVouchersActive = await vouchersTabBtn.evaluate(el => el.classList.contains('active')).catch(() => false);
      if (isVouchersActive) {
        activeTabsSeen.add('vouchers');
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(activeTabsSeen.size, 'Daybook tour must demonstrate at least two tabs').toBeGreaterThanOrEqual(2);
    await expect(vouchersTabBtn).toHaveClass(/active/);

    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    await expect(popover).not.toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('52.06: Finance Settings tour activates at least two settings tabs automatically', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('finance-settings', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#financeSettingsTabs')).toBeVisible({ timeout: 15000 });

    const bankTabBtn = page.locator('[data-tab-name="voucher_bank"]');
    const challanTabBtn = page.locator('[data-tab-name="challan_print"]');

    // Initially voucher_bank tab is active
    await expect(bankTabBtn).toHaveClass(/active/);

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const activeTabsSeen = new Set(['voucher_bank']);
    const nextBtn = page.locator('.driver-popover-next-btn');

    for (let i = 0; i < 22; i++) {
      const isChallanActive = await challanTabBtn.evaluate(el => el.classList.contains('active')).catch(() => false);
      if (isChallanActive) {
        activeTabsSeen.add('challan_print');
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(activeTabsSeen.size, 'Finance Settings tour must demonstrate at least two tabs').toBeGreaterThanOrEqual(2);
    await expect(challanTabBtn).toHaveClass(/active/);

    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    await expect(popover).not.toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('52.07: Modal explanation steps open modal safely, highlight fields, and close without saving or mutating records', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('invoices', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#invoicesTable, [data-tour="inv-table-wrap"]')).toBeVisible({ timeout: 15000 });

    // Capture initial row count
    const initialRows = await page.locator('#invoicesTable tbody tr').count();

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const payModal = page.locator('#payModal');
    const nextBtn = page.locator('.driver-popover-next-btn');

    // Step through until the payment modal is safely opened
    let modalOpenedDuringTour = false;
    for (let i = 0; i < 26; i++) {
      const isModalOpen = await payModal.evaluate(el => el.classList.contains('show')).catch(() => false);
      if (isModalOpen) {
        modalOpenedDuringTour = true;
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(modalOpenedDuringTour, 'Pay modal should be safely opened during the invoice tour steps').toBe(true);
    await expect(payModal).toHaveClass(/show/);

    // Verify modal fields can be highlighted inside the open modal
    const payInput = page.locator('#payAmount, [data-tour="inv-pay-input"]');
    await expect(payInput).toBeVisible();

    // Advance to next step or dismiss the tour
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);

    // Verify modal was closed safely upon exiting the tour
    await expect(popover).not.toBeVisible();
    await expect(payModal).not.toHaveClass(/show/);

    // Verify modal backdrop was cleanly removed
    const backdrops = await page.locator('.modal-backdrop').count();
    expect(backdrops).toBe(0);

    // Verify NO data was mutated: row count remains identical
    const finalRows = await page.locator('#invoicesTable tbody tr').count();
    expect(finalRows).toBe(initialRows);

    errorMonitor.assertNoErrors();
  });

  test('52.08: Zero mutations occur during full tour walkthrough across finance pages', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Verify that running the tour does not post any form or mutate vouchers
    await page.goto('daybook', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#daybookTabs')).toBeVisible({ timeout: 15000 });

    const initialDaybookRows = await page.locator('#pane-daybook table tbody tr').count();

    // Trigger ALT + G and step through multiple steps
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const nextBtn = page.locator('.driver-popover-next-btn');
    for (let i = 0; i < 8; i++) {
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(300);
      }
    }

    // Dismiss tour
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);

    // Verify row count unchanged
    const finalDaybookRows = await page.locator('#pane-daybook table tbody tr').count();
    expect(finalDaybookRows).toBe(initialDaybookRows);

    errorMonitor.assertNoErrors();
  });

  test('52.09: Fee Reports tour switches to Defaulters tab and highlights defaulters table cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const defaultersTabBtn = page.locator('#tab-defaulters-btn, [data-tour="reports-tab-defaulters"]');
    const collectionsTabBtn = page.locator('#tab-collections-btn, [data-tour="reports-tab-collections"]');
    await expect(collectionsTabBtn).toHaveClass(/active/);

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const nextBtn = page.locator('.driver-popover-next-btn');
    let defaultersActivated = false;

    for (let i = 0; i < 20; i++) {
      const isActive = await defaultersTabBtn.evaluate(el => el.classList.contains('active')).catch(() => false);
      if (isActive) {
        defaultersActivated = true;
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(defaultersActivated, 'Defaulters tab should be activated automatically by the tour').toBe(true);
    await expect(defaultersTabBtn).toHaveClass(/active/);

    // Verify defaulters table container is in DOM
    const defaultersTable = page.locator('[data-tour="reports-defaulters-table"]').first();
    await expect(defaultersTable).toBeVisible({ timeout: 5000 });

    // Dismiss tour safely
    await page.keyboard.press('Escape');
    await page.waitForTimeout(400);
    await expect(popover).not.toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('52.10: Tour definitions and popover copy contain zero forbidden or scary terms', async ({ page }) => {
    // Read the finance_tour.js file directly to inspect all registered step copy
    const tourScriptPath = path.resolve(__dirname, '../../../student_management/assets/js/finance_tour.js');
    const tourScriptContent = fs.readFileSync(tourScriptPath, 'utf8');

    // Extract the TOUR_REGISTRY section
    const registryMatch = tourScriptContent.match(/const TOUR_REGISTRY\s*=\s*\{([\s\S]*?)\n\s*\};/);
    expect(registryMatch, 'TOUR_REGISTRY must be defined in finance_tour.js').not.toBeNull();
    const registryContent = registryMatch ? registryMatch[1] : '';

    const forbiddenPatterns = [
      { pattern: /63\/17\/10\/5\/5/, name: '63/17/10/5/5' },
      { pattern: /ACTION\s+REQUIRED/i, name: 'ACTION REQUIRED' },
      { pattern: /sub-ledger/i, name: 'sub-ledger' },
      { pattern: /subledger/i, name: 'subledger' },
      { pattern: /\bdatabase\b/i, name: 'database' },
      { pattern: /test-import/i, name: 'test-import' },
      { pattern: /salary60/i, name: 'salary60' },
      { pattern: /salary72/i, name: 'salary72' },
      { pattern: /\.frx\b/i, name: '.frx' },
      { pattern: /\.dbf\b/i, name: '.dbf' },
      { pattern: /\.scx\b/i, name: '.scx' },
    ];

    for (const { pattern, name } of forbiddenPatterns) {
      const match = registryContent.match(pattern);
      expect(match, `Forbidden term "${name}" must not appear anywhere in TOUR_REGISTRY copy`).toBeNull();
    }
  });

  test('52.11: Payroll compilation modal opens safely during tour and closes without compiling or modifying records', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll', { waitUntil: 'domcontentloaded' });
    await waitForPageReady(page);
    await expect(page.locator('#payrollTabs')).toBeVisible({ timeout: 15000 });

    const initialRows = await page.locator('#payrollRunsTable tbody tr').count();

    // Trigger ALT + G
    await page.keyboard.press('Alt+KeyG');
    const popover = page.locator('.driver-popover');
    await expect(popover).toBeVisible({ timeout: 6000 });

    const compileModal = page.locator('#compilePayrollModal');
    const nextBtn = page.locator('.driver-popover-next-btn');

    let compileModalOpened = false;
    for (let i = 0; i < 22; i++) {
      const isOpen = await compileModal.evaluate(el => el.classList.contains('show')).catch(() => false);
      if (isOpen) {
        compileModalOpened = true;
        break;
      }
      if (await nextBtn.isVisible()) {
        await nextBtn.click();
        await page.waitForTimeout(350);
      } else {
        break;
      }
    }

    expect(compileModalOpened, 'Compile payroll modal should be opened safely during the tour').toBe(true);
    await expect(compileModal).toHaveClass(/show/);

    // Dismiss tour via Escape
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);

    // Verify modal is closed and backdrop removed
    await expect(popover).not.toBeVisible();
    await expect(compileModal).not.toHaveClass(/show/);
    const backdrops = await page.locator('.modal-backdrop').count();
    expect(backdrops).toBe(0);

    // Verify no payroll run was compiled or created
    const finalRows = await page.locator('#payrollRunsTable tbody tr').count();
    expect(finalRows).toBe(initialRows);

    errorMonitor.assertNoErrors();
  });
});
