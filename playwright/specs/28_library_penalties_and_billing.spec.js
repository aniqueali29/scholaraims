// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Library Penalties, Damaged Books & Fee Invoice Billing', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('28.01: Return Book Modal displays fine billing notices and inputs', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-table-card')).toBeVisible({ timeout: 15000 });

    const returnBtns = page.locator('.js-btn-return-book');
    if ((await returnBtns.count()) > 0) {
      await returnBtns.first().click();
      await expect(page.locator('#returnBookModal')).toBeVisible();
      await expect(page.locator('#return_book_title')).not.toBeEmpty();
      await expect(page.locator('#return_fine_amount')).toBeVisible();
      await page.locator('#returnBookModal [data-bs-dismiss="modal"]').first().click();
      await expect(page.locator('#returnBookModal')).not.toBeVisible();
    }
  });

  test('28.02: Report Lost / Damaged Modal provides condition selection and penalty inputs', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-table-card')).toBeVisible({ timeout: 15000 });

    const markLostBtns = page.locator('.js-btn-mark-lost');
    if ((await markLostBtns.count()) > 0) {
      await markLostBtns.first().click();
      await expect(page.locator('#markLostModal')).toBeVisible();
      await expect(page.locator('#lost_book_title')).not.toBeEmpty();
      await expect(page.locator('#lost_condition_mode')).toBeVisible();
      await expect(page.locator('#lost_penalty_fee_input')).toBeVisible();
      await expect(page.locator('#lost_notes_input')).toBeVisible();

      // Test changing condition mode
      await page.locator('#lost_condition_mode').selectOption('repairable');
      await expect(page.locator('#saveMarkLostBtn')).toContainText('Confirm Damage Fine');

      await page.locator('#lost_condition_mode').selectOption('irreparable');
      await expect(page.locator('#saveMarkLostBtn')).toContainText('Confirm Lost & Bill');

      await page.locator('#markLostModal [data-bs-dismiss="modal"]').first().click();
      await expect(page.locator('#markLostModal')).not.toBeVisible();
    }
  });
});
