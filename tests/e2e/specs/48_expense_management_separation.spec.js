// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 4.3 — Expense Management Separation QA Suite', () => {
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

  test('48.01: Fee Management no longer displays Expenses tab and redirects legacy tab=expenses', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Visit Fee Management
    await page.goto('finance', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('#financeTabs')).toBeVisible({ timeout: 15000 });

    // Assert Expenses tab button does not exist in #financeTabs
    await expect(page.locator('button[data-bs-target="#expenses"]')).toHaveCount(0);

    // Assert only Fee Structures and Bank Scroll remain
    await expect(page.locator('button[data-bs-target="#structures"]')).toBeVisible();
    await expect(page.locator('button[data-bs-target="#bank_scroll"]')).toBeVisible();

    // 2. Direct visit to fees.php?tab=expenses must redirect to expense-management or expense_management.php
    await page.goto('student_management/fees.php?tab=expenses', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(500);
    const currentUrl = page.url();
    expect(currentUrl).toMatch(/expense[-_]management/);

    errorMonitor.assertNoErrors('48.01 Fee Management Cleanup & Redirect');
  });

  test('48.02: Expense Management opens from sidebar, renders KPI cards and Expense Tracker table', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('dashboard', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Open Finance submenu in sidebar
    const financeMenuToggle = page.locator('a[data-group="finance"]');
    if (await financeMenuToggle.isVisible()) {
      const isExpanded = await financeMenuToggle.getAttribute('aria-expanded');
      if (isExpanded !== 'true') {
        await financeMenuToggle.click();
        await page.waitForTimeout(300);
      }
    }

    // Verify sidebar labels
    await expect(page.locator('#submenu-finance a[data-module="fees.php"]')).toContainText('Fee Management');
    const expenseSidebarLink = page.locator('#submenu-finance a[data-module="expense_management.php"]');
    await expect(expenseSidebarLink).toBeVisible();
    await expect(expenseSidebarLink).toContainText('Expense Management');

    // Click Expense Management
    await expenseSidebarLink.click();
    await page.waitForTimeout(500);

    // Assert page elements
    await expect(page.locator('.expense-tracker-title')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.finance-container').locator('text=Expense Management').first()).toBeVisible();

    // Verify Filter Bar
    await expect(page.locator('#filterPreset')).toBeVisible();
    await expect(page.locator('#filterCategory')).toBeVisible();

    // Verify 4 KPI cards
    await expect(page.locator('.stat-card', { hasText: 'TOTAL EXPENSES' })).toBeVisible();
    await expect(page.locator('.stat-card', { hasText: 'AVERAGE EXPENSE' })).toBeVisible();
    await expect(page.locator('.stat-card', { hasText: 'HIGHEST OUTFLOW' })).toBeVisible();
    await expect(page.locator('.stat-card', { hasText: 'RECORDED ENTRIES' })).toBeVisible();

    // Verify Visual Analytics: Spending Trend & Category Breakdown
    await expect(page.locator('text=Spending Trend')).toBeVisible();
    await expect(page.locator('#expenseTrendChart')).toBeVisible();
    await expect(page.locator('text=Category Breakdown')).toBeVisible();

    // Verify Export CSV and Record Expense buttons
    await expect(page.locator('a[href*="action=export_csv"]')).toBeVisible();
    const recordBtn = page.locator('[data-fees-action="open-expense-modal"]').first();
    await expect(recordBtn).toBeVisible();

    errorMonitor.assertNoErrors('48.02 Expense Management Shell');
  });

  test('48.03: Record Expense modal opens, validates inputs, records expense, and deletes safely', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('expense-management', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.expense-tracker-title')).toBeVisible({ timeout: 15000 });

    // Open modal
    const recordBtn = page.locator('[data-fees-action="open-expense-modal"]').first();
    await recordBtn.click();

    const modal = page.locator('#expenseModal');
    await expect(modal).toBeVisible({ timeout: 5000 });
    await expect(modal.locator('.modal-title')).toContainText('Record Expense');

    // Fill form
    const uniqueTitle = 'DEV_TEST_EXP_' + Date.now();
    await modal.locator('input[name="title"]').fill(uniqueTitle);
    await modal.locator('select[name="category"]').selectOption('Utilities');
    await modal.locator('input[name="amount"]').fill('250.00');
    await modal.locator('textarea[name="description"]').fill('Automated QA Test Expense');
    await modal.locator('#autoPostVoucherCheck').uncheck();

    // Submit form
    await modal.locator('button[type="submit"]').click();

    // Wait for modal to hide
    await expect(modal).not.toBeVisible({ timeout: 8000 });

    // Verify newly added expense row appears in table
    const row = page.locator('tr.expense-row', { hasText: uniqueTitle });
    await expect(row).toBeVisible({ timeout: 10000 });

    // Delete test expense
    const deleteBtn = row.locator('.btn-delete-expense');
    await deleteBtn.click();

    // Verify smartConfirm modal appears (zero native browser dialogs)
    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible({ timeout: 5000 });
    await page.locator('#smartConfirmBtn').click();

    // Verify row disappears
    await expect(page.locator('tr.expense-row', { hasText: uniqueTitle })).toHaveCount(0, { timeout: 10000 });

    errorMonitor.assertNoErrors('48.03 Record & Delete Expense Flow');
  });
});
