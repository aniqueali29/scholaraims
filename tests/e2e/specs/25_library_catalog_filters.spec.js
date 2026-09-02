// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Milestone 1 — Library Catalog Multi-Field Search, Filters & Pagination', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('25.01: Catalog toolbar renders search, rack, category, source, stock, sort, and per-page controls', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-filter-card')).toBeVisible({ timeout: 15000 });

    await expect(page.locator('#bookSearchInput')).toBeVisible();
    await expect(page.locator('#bookCategorySelect')).toBeVisible();
    await expect(page.locator('#bookRackSelect')).toBeVisible();
    await expect(page.locator('#bookSourceSelect')).toBeVisible();
    await expect(page.locator('#bookStockSelect')).toBeVisible();
    await expect(page.locator('#bookSortSelect')).toBeVisible();
    await expect(page.locator('#bookPerPageSelect')).toBeVisible();
    await expect(page.locator('.lib-results-count')).toBeVisible();
  });

  test('25.02: Search triggers on Enter and filters the book list', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-filter-card')).toBeVisible({ timeout: 15000 });

    const searchInput = page.locator('#bookSearchInput');
    await searchInput.fill('NonExistentBookSearchStringXYZ');
    await searchInput.press('Enter');

    // Wait for filtered catalog
    await expect(page.locator('.lib-empty-state, .lib-book-row').first()).toBeVisible();
    await expect(page.locator('.lib-empty-state')).toContainText(/No Matching Books Found|No library catalog items match/i);
    await expect(page.locator('#clearFiltersBtn, #emptyResetFiltersBtn').first()).toBeVisible();

    // Reset filters
    await page.locator('#clearFiltersBtn, #emptyResetFiltersBtn').first().click();
    await expect(page.locator('#bookSearchInput')).toHaveValue('');
  });

  test('25.03: Category, source, and stock status dropdowns trigger catalog refresh', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lib-filter-card')).toBeVisible({ timeout: 15000 });

    // 1. Test Category selection if options exist
    const categoryOptions = await page.locator('#bookCategorySelect option').allInnerTexts();
    if (categoryOptions.length > 1) {
      await page.locator('#bookCategorySelect').selectOption({ index: 1 });
      await expect(page.locator('.lib-filter-card')).toBeVisible();
      await expect(page.locator('.lib-results-count')).toBeVisible();
      await page.locator('#bookCategorySelect').selectOption('');
    }

    // 2. Test Source selection if options exist
    const sourceOptions = await page.locator('#bookSourceSelect option').allInnerTexts();
    if (sourceOptions.length > 1) {
      await page.locator('#bookSourceSelect').selectOption({ index: 1 });
      await expect(page.locator('.lib-filter-card')).toBeVisible();
      await expect(page.locator('.lib-results-count')).toBeVisible();
      await page.locator('#bookSourceSelect').selectOption('');
    }

    // 3. Test Stock status selection
    await page.locator('#bookStockSelect').selectOption('available');
    await expect(page.locator('.lib-filter-card')).toBeVisible();
    await expect(page.locator('.lib-results-count')).toBeVisible();

    await page.locator('#bookStockSelect').selectOption('out_of_stock');
    await expect(page.locator('.lib-filter-card')).toBeVisible();

    await page.locator('#bookStockSelect').selectOption('all');
    await expect(page.locator('.lib-filter-card')).toBeVisible();
  });

  test('25.04: Responsive layout has zero horizontal overflow across mobile and desktop', async ({ page }) => {
    for (const width of [320, 768, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.lib-filter-card')).toBeVisible({ timeout: 15000 });

      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(1);
    }
  });
});
