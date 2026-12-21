// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Milestone 3 — Low-Stock Controls, Stock Audit History & Reservation Queue', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('27.01: Add and Edit book modals render low-stock alert threshold inputs', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    // Open Add Book Modal
    await page.locator('.btn-add-main[data-bs-target="#addBookModal"]').click();
    await expect(page.locator('#addBookModal')).toBeVisible();
    await expect(page.locator('#addBookModal input[name="low_stock_threshold"]')).toBeVisible();
    await expect(page.locator('#addBookModal input[name="low_stock_threshold"]')).toHaveValue('2');
    await page.locator('#addBookModal [data-bs-dismiss="modal"]').first().click();

    // If books exist, test Edit Book Modal
    const editBtns = page.locator('.js-btn-edit-book');
    if ((await editBtns.count()) > 0) {
      await openFirstBookActionMenu(page);
      await page.locator('.lib-book-action-dropdown.show .js-btn-edit-book').first().click();
      await expect(page.locator('#editBookModal')).toBeVisible();
      await expect(page.locator('#edit_low_stock_threshold')).toBeVisible();
      await page.locator('#editBookModal [data-bs-dismiss="modal"]').first().click();
    }
  });

  test('27.02: Stock Movement Audit Trail modal opens and renders history table', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    const historyBtns = page.locator('.js-btn-stock-history');
    if ((await historyBtns.count()) > 0) {
      await openFirstBookActionMenu(page);
      await page.locator('.lib-book-action-dropdown.show .js-btn-stock-history').first().click();
      await expect(page.locator('#stockHistoryModal')).toBeVisible();
      await expect(page.locator('#stockHistoryBookTitle')).not.toBeEmpty();
      await expect(page.locator('#stockHistoryTableBody')).toBeVisible();
      await page.locator('#stockHistoryModal [data-bs-dismiss="modal"]').first().click();
    }
  });

  test('27.03: Reservation Queue modal opens and displays live queue status', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    await openFirstBookActionMenu(page);
    const queueBtn = page.locator('.lib-book-action-dropdown.show .js-btn-resv-queue').first();
    await expect(queueBtn).toBeVisible();
    await queueBtn.click();

    await expect(page.locator('#reservationQueueModal')).toBeVisible();
    await expect(page.locator('#resvQueueBookTitle')).not.toBeEmpty();
    await expect(page.locator('#resvQueueCountBadge')).toBeVisible();
    await expect(page.locator('#resvQueueTableBody')).toBeVisible();
    await page.locator('#reservationQueueModal [data-bs-dismiss="modal"]').first().click();
    await expect(page.locator('#reservationQueueModal')).not.toBeVisible();
  });

  test('27.04: Reservation History modal opens from dropdown and supports queue toggle', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-books-card-container')).toBeVisible({ timeout: 15000 });

    await openFirstBookActionMenu(page);
    const historyBtn = page.locator('.lib-book-action-dropdown.show .js-btn-resv-history').first();
    await expect(historyBtn).toBeVisible();
    await historyBtn.click();

    await expect(page.locator('#reservationHistoryModal')).toBeVisible();
    await expect(page.locator('#resvHistoryBookTitle')).not.toBeEmpty();
    await expect(page.locator('#resvHistoryTableBody')).toBeVisible();

    // Verify cross-modal switching from History to Queue and back
    await page.locator('#btnResvHistoryToQueue').click();
    await expect(page.locator('#reservationQueueModal')).toBeVisible();

    await page.locator('#btnResvQueueToHistory').click();
    await expect(page.locator('#reservationHistoryModal')).toBeVisible();

    await page.locator('#reservationHistoryModal [data-bs-dismiss="modal"]').first().click();
    await expect(page.locator('#reservationHistoryModal')).not.toBeVisible();
  });
});

async function openFirstBookActionMenu(page) {
  await page.locator('.lib-book-action-toggle').first().click();
  await expect(page.locator('.lib-book-action-dropdown.show').first()).toBeVisible();
}
