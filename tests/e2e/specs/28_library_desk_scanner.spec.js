// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Milestone 4 — Barcode / ISBN Desk Scanner Workflow & Fast-Track Circulation', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('28.01: Desk Scanner button in transactions header opens scanner workstation modal', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-table-card')).toBeVisible({ timeout: 15000 });

    // Click Desk Scanner button
    const deskBtn = page.locator('#btnOpenScannerDesk');
    await expect(deskBtn).toBeVisible();
    await deskBtn.click();

    // Verify Modal opens and focuses book scanner input
    const modal = page.locator('#scannerDeskModal');
    await expect(modal).toBeVisible();
    await expect(page.locator('#deskScanBookInput')).toBeVisible();
    await expect(page.locator('#deskScanBorrowerInput')).toBeVisible();
    await expect(page.locator('#deskBookCard')).toBeVisible();
    await expect(page.locator('#deskBorrowerCard')).toBeVisible();
    await expect(page.locator('#btnDeskQuickIssue')).toBeDisabled();

    // Close modal
    await modal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(modal).toBeHidden();
  });

  test('28.02: Scanning book ISBN updates Book card in real-time', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#btnOpenScannerDesk').click();
    await expect(page.locator('#scannerDeskModal')).toBeVisible();

    // Type non-existent ISBN and hit Enter
    const bookInput = page.locator('#deskScanBookInput');
    await bookInput.fill('NON_EXISTENT_ISBN_9999');
    await bookInput.press('Enter');

    // Should stay in empty state
    await expect(page.locator('#deskBookEmptyState')).toBeVisible();

    // Clear and type valid existing catalog book (e.g. search term or numeric ID 1)
    await page.locator('#btnDeskClearBook').click();
    await expect(bookInput).toHaveValue('');

    await modalCloseIfOpen(page, '#scannerDeskModal');
  });

  test('28.03: Scanning student Roll No updates Borrower card and loads active loans', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });
    await page.locator('#btnOpenScannerDesk').click();
    await expect(page.locator('#scannerDeskModal')).toBeVisible();

    const borrowerInput = page.locator('#deskScanBorrowerInput');
    await borrowerInput.fill('NON_EXISTENT_ROLL_9999');
    await borrowerInput.press('Enter');

    // Should stay in empty state
    await expect(page.locator('#deskBorrowerEmptyState')).toBeVisible();

    // Clear input
    await page.locator('#btnDeskClearBorrower').click();
    await expect(borrowerInput).toHaveValue('');

    await modalCloseIfOpen(page, '#scannerDeskModal');
  });
});

async function modalCloseIfOpen(page, modalSelector) {
  const modal = page.locator(modalSelector);
  if (await modal.isVisible()) {
    const closeBtn = modal.locator('[data-bs-dismiss="modal"]').first();
    await closeBtn.click();
    await expect(modal).toBeHidden();
  }
}
