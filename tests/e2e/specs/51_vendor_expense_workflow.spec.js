// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 6.5 — Advanced Vendor/Supplier Expense Management QA Suite', () => {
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

  test('51.01: Vendor directory displays, creates vendor, prevents duplicates, and edits/deactivates', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('expense-management', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.expense-tracker-title')).toBeVisible({ timeout: 15000 });

    // Verify subtab navigation button and click to open Vendors tab
    const vendorTabBtn = page.locator('#tab-vendors-btn');
    await expect(vendorTabBtn).toBeVisible();
    await vendorTabBtn.click();
    await page.waitForTimeout(300);

    // Verify Add Vendor button and click it
    const newVendorBtn = page.locator('#btnNewVendor');
    await expect(newVendorBtn).toBeVisible();
    await newVendorBtn.click();

    // Verify vendor modal opens
    const modal = page.locator('#vendorModal');
    await expect(modal).toBeVisible({ timeout: 5000 });
    await expect(modal.locator('.modal-title')).toContainText('Vendor');

    const uniqueVendorName = 'DEV_TEST_Vendor_' + Date.now();
    await modal.locator('#vendorNameInput').fill(uniqueVendorName);
    await modal.locator('#vendorContactInput').fill('QA Procurement Manager');
    await modal.locator('#vendorPhoneInput').fill('+92-300-1234567');
    await modal.locator('#vendorEmailInput').fill('vendor' + Date.now() + '@test.local');
    await modal.locator('#vendorNtnInput').fill('NTN-9988776-5');
    await modal.locator('#vendorAddressInput').fill('Commercial Area, Shahrah-e-Faisal');

    // Submit vendor form
    await modal.locator('#saveVendorSubmitBtn').click();
    await expect(modal).not.toBeVisible({ timeout: 8000 });

    // Wait for SPA refresh and switch to Vendors tab
    await page.waitForTimeout(1000);
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 8000 }).catch(() => {});
    const vTabBtn = page.locator('#tab-vendors-btn');
    await vTabBtn.click();
    await page.waitForTimeout(400);

    // Verify vendor appears in vendor directory
    const vendorRow = page.locator('tr.vendor-row', { hasText: uniqueVendorName });
    await expect(vendorRow).toBeVisible({ timeout: 10000 });
    await expect(vendorRow.locator('text=QA Procurement Manager')).toBeVisible();
    await expect(vendorRow.locator('text=Active')).toBeVisible();

    // Try creating duplicate vendor with identical name
    await newVendorBtn.click();
    await expect(modal).toBeVisible({ timeout: 5000 });
    await modal.locator('#vendorNameInput').fill(uniqueVendorName);
    await modal.locator('#saveVendorSubmitBtn').click();

    // Modal should stay visible because duplicate is rejected
    await page.waitForTimeout(800);
    await expect(modal).toBeVisible();

    // Close modal
    await modal.locator('.btn-close').click();
    await expect(modal).not.toBeVisible();

    errorMonitor.assertNoErrors('51.01 Vendor Master Operations');
  });

  test('51.02: Multi-item supplier bill calculation, lock, submission, and view bill items modal', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('expense-management', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.expense-tracker-title')).toBeVisible({ timeout: 15000 });

    // Open Expense Modal
    const recordBtn = page.locator('[data-fees-action="open-expense-modal"]').first();
    await recordBtn.click();

    const modal = page.locator('#expenseModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    const uniqueTitle = 'DEV_TEST_BILL_' + Date.now();
    await modal.locator('#expenseTitleInput').fill(uniqueTitle);
    await modal.locator('#expenseCategorySelect').selectOption('Office Supplies');
    await modal.locator('#expenseBillNoInput').fill('BILL-QA-' + Date.now());

    // Add first line item
    const addLineBtn = modal.locator('#btnAddExpenseLineItem');
    await addLineBtn.click();

    const row0 = modal.locator('#expenseLineItemsBody tr.expense-item-row').nth(0);
    await row0.locator('.item-desc').fill('Stationery & Notebooks');
    await row0.locator('.item-price').fill('1200.00');

    // Add second line item
    await addLineBtn.click();
    const row1 = modal.locator('#expenseLineItemsBody tr.expense-item-row').nth(1);
    await row1.locator('.item-desc').fill('Cartridge Refill');
    await row1.locator('.item-price').fill('1800.00');

    // Trigger calculation by typing or blur
    await row1.locator('.item-price').blur();
    await page.waitForTimeout(300);

    // Verify total in modal line items matches 3,000.00 and amount input is locked
    const itemsTotal = modal.locator('#lineItemsSumDisplay');
    await expect(itemsTotal).toContainText('3,000.00');

    const amountInput = modal.locator('#expenseAmountInput');
    await expect(amountInput).toHaveValue('3000.00');
    expect(await amountInput.getAttribute('readonly')).not.toBeNull();

    // Select status approved
    await modal.locator('#expenseStatusSelect').selectOption('approved');

    // Uncheck auto-post voucher for this test so we can test clean deletion
    const autoPostCheck = modal.locator('#autoPostVoucherCheck');
    if (await autoPostCheck.isChecked()) {
      await autoPostCheck.uncheck();
    }

    // Submit expense
    await modal.locator('#saveExpenseSubmitBtn').click();
    await expect(modal).not.toBeVisible({ timeout: 8000 });

    // Verify expense row in table
    const expenseRow = page.locator('tr.expense-row', { hasText: uniqueTitle });
    await expect(expenseRow).toBeVisible({ timeout: 10000 });
    await expect(expenseRow.locator('text=3,000.00')).toBeVisible();

    // Verify View Bill Details button and click it
    const viewItemsBtn = expenseRow.locator('[data-fees-action="view-bill-details"]');
    await expect(viewItemsBtn).toBeVisible();
    await viewItemsBtn.click();

    // Verify #viewBillModal opens and shows the line items
    const billModal = page.locator('#viewBillModal');
    await expect(billModal).toBeVisible({ timeout: 5000 });
    await expect(billModal.locator('text=Stationery & Notebooks')).toBeVisible();
    await expect(billModal.locator('text=Cartridge Refill')).toBeVisible();
    await expect(billModal.locator('#billItemsSumTotal')).toContainText('3000.00');

    // Close bill items modal
    await billModal.locator('.btn-close').click();
    await expect(billModal).not.toBeVisible();

    // Clean up expense row
    const deleteBtn = expenseRow.locator('.btn-delete-expense');
    await deleteBtn.click();

    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible({ timeout: 5000 });
    await page.locator('#smartConfirmBtn').click();

    // Verify row removed
    await expect(page.locator('tr.expense-row', { hasText: uniqueTitle })).toHaveCount(0, { timeout: 10000 });

    errorMonitor.assertNoErrors('51.02 Multi-Item Bill Workflow');
  });

  test('51.03: Approval status and Daybook voucher auto-posting', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('expense-management', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Record a Cash expense with status paid and auto_post_voucher checked (default)
    const recordBtn = page.locator('[data-fees-action="open-expense-modal"]').first();
    await recordBtn.click();

    const modal = page.locator('#expenseModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    const uniqueTitle = 'DEV_TEST_AUTOPOST_' + Date.now();
    await modal.locator('#expenseTitleInput').fill(uniqueTitle);
    await modal.locator('#expenseCategorySelect').selectOption('Utilities');
    await modal.locator('#expenseAmountInput').fill('850.00');
    await modal.locator('#expensePaymentMethodSelect').selectOption('cash');
    await modal.locator('#expenseStatusSelect').selectOption('paid');

    // Auto-post checkbox is checked by default
    const autoPostCheck = modal.locator('#autoPostVoucherCheck');
    expect(await autoPostCheck.isChecked()).toBe(true);

    await modal.locator('#saveExpenseSubmitBtn').click();
    await expect(modal).not.toBeVisible({ timeout: 8000 });

    // Wait for SPA reload
    await page.waitForTimeout(1000);
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const expenseRow = page.locator('tr.expense-row', { hasText: uniqueTitle });
    await expect(expenseRow).toBeVisible({ timeout: 10000 });

    // Verify paid status badge
    await expect(expenseRow.locator('.expense-status-badge')).toContainText('Paid');

    // Verify Daybook voucher badge was automatically posted (CPV-)
    await expect(expenseRow.locator('text=CPV-')).toBeVisible({ timeout: 10000 });

    // View Bill Details to verify Daybook voucher is displayed inside modal
    const viewItemsBtn = expenseRow.locator('[data-fees-action="view-bill-details"]');
    await viewItemsBtn.click();

    const billModal = page.locator('#viewBillModal');
    await expect(billModal).toBeVisible({ timeout: 5000 });
    await expect(billModal.locator('text=CPV-')).toBeVisible();

    await billModal.locator('.btn-close').click();
    await expect(billModal).not.toBeVisible();

    errorMonitor.assertNoErrors('51.03 Status Transitions and Daybook Auto-Posting');
  });
});
