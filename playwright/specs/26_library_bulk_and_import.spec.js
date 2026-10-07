// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Phase 2 — Library Bulk Operations & Safe Catalog CSV Import', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('26.01: Selection checkboxes toggle floating bulk toolbar and update count badge', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    const checkboxes = page.locator('.js-book-checkbox');
    const count = await checkboxes.count();

    if (count > 0) {
      // Toolbar should initially be hidden
      await expect(page.locator('#libraryBulkToolbar')).toBeHidden();

      // Check first item
      await checkboxes.first().check();
      await expect(page.locator('#libraryBulkToolbar')).toBeVisible();
      await expect(page.locator('#bulkSelectedCount')).toHaveText('1');

      // Check second item if exists
      if (count > 1) {
        await checkboxes.nth(1).check();
        await expect(page.locator('#bulkSelectedCount')).toHaveText('2');
      }

      // Test "Clear" button
      await page.locator('#bulkBtnClear').click();
      await expect(page.locator('#bulkSelectedCount')).toHaveText('0');
      await expect(page.locator('#selectAllBooks')).not.toBeChecked();

      // Test Select All header checkbox
      await page.locator('#selectAllBooks').check();
      await expect(page.locator('#libraryBulkToolbar')).toBeVisible();
      const allSelectedCount = await page.locator('#bulkSelectedCount').innerText();
      expect(parseInt(allSelectedCount, 10)).toBe(count);

      // Uncheck Select All
      await page.locator('#selectAllBooks').uncheck();
      await expect(page.locator('#bulkSelectedCount')).toHaveText('0');
    }
  });

  test('26.02: Bulk action modals open and reflect selected items', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    const checkboxes = page.locator('.js-book-checkbox');
    const count = await checkboxes.count();

    if (count > 0) {
      await checkboxes.first().check();
      await expect(page.locator('#libraryBulkToolbar')).toBeVisible();

      // 1. Bulk Category Modal
      await page.locator('#bulkBtnCategory').click();
      await expect(page.locator('#bulkCategoryModal')).toBeVisible();
      await expect(page.locator('#bulkCatCount')).toHaveText('1');
      await page.locator('#bulkCategoryModal .btn-close, #bulkCategoryModal .btn-light').first().click();
      await expect(page.locator('#bulkCategoryModal')).toBeHidden();

      // 2. Bulk Rack Modal
      await page.locator('#bulkBtnRack').click();
      await expect(page.locator('#bulkRackModal')).toBeVisible();
      await expect(page.locator('#bulkRackCount')).toHaveText('1');
      await page.locator('#bulkRackModal .btn-close, #bulkRackModal .btn-light').first().click();
      await expect(page.locator('#bulkRackModal')).toBeHidden();

      // 3. Bulk Stock Modal
      await page.locator('#bulkBtnStock').click();
      await expect(page.locator('#bulkStockModal')).toBeVisible();
      await expect(page.locator('#bulkStockCount')).toHaveText('1');
      await expect(page.locator('#bulk_stock_reason')).toBeVisible();
      await page.locator('#bulkStockModal .btn-close, #bulkStockModal .btn-light').first().click();
      await expect(page.locator('#bulkStockModal')).toBeHidden();
    }
  });

  test('26.03: Import Books modal renders Step 1 upload and template download link', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.sa-btn-import')).toBeVisible({ timeout: 15000 });

    // Open Import Modal
    await page.locator('.sa-btn-import').click();
    await expect(page.locator('#importBooksModal')).toBeVisible();

    // Verify Step 1 components
    await expect(page.locator('#importStepUpload')).toBeVisible();
    await expect(page.locator('#importCsvFileInput')).toBeVisible();
    await expect(page.locator('#btnValidateImport')).toBeDisabled();
    await expect(page.locator('a[href*="download_import_template"]')).toBeVisible();

    // Close modal
    await page.locator('#importBooksModal .btn-close, #importBooksModal .btn-light').first().click();
    await expect(page.locator('#importBooksModal')).toBeHidden();
  });
});
