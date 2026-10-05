// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const credentials = getTestCredentials();

test('Test fee heads empty filter state', async ({ page }) => {
  test.skip(!credentials.accountant?.email || !credentials.accountant?.password);
  const errors = [];
  page.on('console', msg => {
    if (msg.type() === 'error') errors.push(msg.text());
  });
  page.on('pageerror', err => errors.push(err.message));

  const auth = new AuthHelper(page);
  await auth.login(credentials.accountant.email, credentials.accountant.password);

  await page.goto('fee-reports?tab=collections&filter=this_year', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

  // 1. Fee Collections Tab (Active by default, has 0 payments in this_year in test fixture)
  await expect(page.locator('#tab-collections')).toBeVisible();
  const paymentEmptyRow = page.locator('.report-empty-row');
  if (await paymentEmptyRow.isVisible()) {
    await expect(paymentEmptyRow.locator('.sa-table-empty-state')).toBeVisible();
    await expect(paymentEmptyRow).toContainText('No payment records found');
  }

  // 2. Bank Reconciliation Tab
  const reconBtn = page.locator('#tab-reconciliation-btn');
  await reconBtn.click();
  await expect(page.locator('#tab-reconciliation')).toBeVisible();
  const reconEmptyRow = page.locator('.bank-scroll-empty-row');
  if (await reconEmptyRow.isVisible()) {
    await expect(reconEmptyRow.locator('.sa-table-empty-state')).toBeVisible();
    await expect(reconEmptyRow).toContainText('Bank Statement Scroll Processing Retired');
  }

  // 3. Outstanding & Defaulters Tab
  const defBtn = page.locator('#tab-defaulters-btn');
  await defBtn.click();
  await expect(page.locator('#tab-defaulters')).toBeVisible();
  await expect(page.locator('#defaultersTable')).toBeVisible();

  // 4. Other Fees / Fee Heads Tab
  const tabBtn = page.locator('#tab-fee-heads-btn');
  await tabBtn.click();
  await expect(tabBtn).toHaveClass(/active/);
  await expect(page.locator('#tab-fee-heads')).toBeVisible();

  // Click SBTE & Board Exams
  const sbteBtn = page.locator('.fee-head-filter-btn[data-filter-type="sbte_board"]');
  if (await sbteBtn.isVisible()) {
    await sbteBtn.click();
    await expect(sbteBtn).toHaveClass(/active/);
  }

  await page.waitForTimeout(500);
  const emptyCard = page.locator('#feeHeadsFilterEmptyCard');
  if (await emptyCard.isVisible()) {
    await expect(emptyCard).toContainText('No Fee Heads in Selected Category');
    await expect(emptyCard).toContainText('Exam Fees');
    await expect(page.locator('#feeHeadsShowingText')).toContainText('Showing 0 fee heads');

    // Click Show All Categories
    const resetBtn = page.locator('#feeHeadsResetFilterBtn');
    await expect(resetBtn).toBeVisible();
    await resetBtn.click();
    await expect(emptyCard).toBeHidden();
  } else {
    const visibleCount = await page.locator('#feeHeadsTable tbody tr[data-category-type]:visible').count();
    expect(visibleCount).toBeGreaterThan(0);
    const allBtn = page.locator('.fee-head-filter-btn[data-filter-type="all"]');
    if (await allBtn.isVisible()) {
      await allBtn.click();
    }
  }

  await expect(page.locator('#feeHeadsTable')).toBeVisible();
  const visibleRowsAfter = await page.locator('#feeHeadsTable tbody tr[data-category-type]:visible').count();
  console.log('Visible rows after reset:', visibleRowsAfter);
  expect(visibleRowsAfter).toBeGreaterThan(0);

  console.log('Console errors captured:', errors);
  expect(errors.filter(e => !e.includes('favicon'))).toHaveLength(0);
});
