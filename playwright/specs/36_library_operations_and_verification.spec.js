// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_library_operations_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  const args = action === 'cleanup' ? [fixtureScript, '--cleanup'] : [fixtureScript];
  const output = execFileSync(phpBinary, args, { encoding: 'utf8' }).trim();
  return JSON.parse(output);
}

test.describe('Phase 4.5 Track 4.5.2 & 4.5.3 — Library Operations & Borrower Verification', () => {
  test.beforeAll(() => {
    if (!credentials.admin.email || !credentials.admin.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('36.01: Book catalog inventory module loads catalog table, filters by title, and opens Add Book modal', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });

    // Assert catalog elements are visible
    await expect(page.locator('.lib-filter-card')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#bookSearchInput')).toBeVisible();
    await expect(page.locator('#bookCategorySelect')).toBeVisible();
    await expect(page.locator('#bookRackSelect')).toBeVisible();
    await expect(page.locator('.lib-table-card')).toBeVisible();

    // Filter by test fixture book 1 title
    const searchInput = page.locator('#bookSearchInput');
    await searchInput.fill(fixture.book1_title);
    await searchInput.press('Enter');

    // Assert row displays the fixture book
    const bookRow = page.locator('.lib-book-row, table tbody tr').first();
    await expect(bookRow).toBeVisible();
    await expect(bookRow).toContainText(fixture.book1_title);

    // Open Add Book Modal
    const openAddModalBtn = page.locator('button[data-bs-target="#addBookModal"]').first();
    await expect(openAddModalBtn).toBeVisible();
    await openAddModalBtn.click();

    const addModal = page.locator('#addBookModal');
    await expect(addModal).toBeVisible();
    await expect(addModal.locator('input[name="title"]')).toBeVisible();
    await expect(addModal.locator('input[name="author"]')).toBeVisible();
    await expect(addModal.locator('input[name="isbn"]')).toBeVisible();
    await expect(addModal.locator('input[name="total_qty"], input[name="quantity"]')).toBeVisible();

    // Dismiss modal cleanly
    await addModal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(addModal).not.toBeVisible();

    expect(errors.filter(e => !e.includes('favicon'))).toHaveLength(0);
  });

  test('36.02: Lending operations & checkout desk loads transactions, opens Issue modal with audience cascade, Return modal, and Renew modal', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=library_transactions.php', { waitUntil: 'domcontentloaded' });

    // Assert transactions table card & search
    await expect(page.locator('.lib-table-card')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#txSearchInput')).toBeVisible();

    // Search for fixture student borrower
    const searchInput = page.locator('#txSearchInput');
    await searchInput.fill(fixture.student_name);
    await searchInput.press('Enter');

    // Locate active transaction row for our fixture
    const txRow = page.locator('.lib-table tbody tr').filter({ hasText: fixture.book1_title }).first();
    await expect(txRow).toBeVisible();
    await expect(txRow).toContainText(fixture.student_name);

    // Assert Return and Renew action buttons are present
    const returnBtn = txRow.locator('.js-btn-return-book');
    const renewBtn = txRow.locator('.js-btn-renew-book');
    await expect(returnBtn).toBeVisible();
    await expect(renewBtn).toBeVisible();

    // Test Renew Book Modal submission and due date extension
    const initialDue = await renewBtn.getAttribute('data-due');
    await renewBtn.click();
    const renewModal = page.locator('#renewBookModal');
    await expect(renewModal).toBeVisible();
    await expect(page.locator('#renew_book_title')).toContainText(fixture.book1_title);
    await expect(page.locator('#renew_borrower_name')).toContainText(fixture.student_name);
    await expect(page.locator('#renew_extension_days')).toBeVisible();

    // Select +30 days extension and submit
    await page.locator('#renew_extension_days').selectOption('30');
    await page.locator('#renew_notes').fill('Extended via Playwright E2E spec 36');
    await page.locator('#saveRenewBookBtn').click();

    // Verify modal closes and updated transaction has changed due date
    await expect(renewModal).not.toBeVisible({ timeout: 10000 });
    await page.waitForTimeout(1000);

    // Re-locate row and assert due date attribute was extended
    const updatedTxRow = page.locator('.lib-table tbody tr').filter({ hasText: fixture.book1_title }).first();
    await expect(updatedTxRow).toBeVisible();
    const updatedRenewBtn = updatedTxRow.locator('.js-btn-renew-book');
    const updatedDue = await updatedRenewBtn.getAttribute('data-due');
    expect(updatedDue).toBeTruthy();
    expect(updatedDue).not.toBe(initialDue);

    // Test Return Book Modal
    const updatedReturnBtn = updatedTxRow.locator('.js-btn-return-book');
    await updatedReturnBtn.click();
    const returnModal = page.locator('#returnBookModal');
    await expect(returnModal).toBeVisible();
    await expect(page.locator('#return_book_title')).toContainText(fixture.book1_title);
    await expect(page.locator('#return_fine_amount')).toBeVisible();
    await returnModal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(returnModal).not.toBeVisible();

    // Test Issue Book Modal borrower type cascade
    const openIssueBtn = page.locator('button[data-bs-target="#issueBookModal"]').first();
    await expect(openIssueBtn).toBeVisible();
    await openIssueBtn.click();

    const issueModal = page.locator('#issueBookModal');
    await expect(issueModal).toBeVisible();
    await expect(page.locator('.js-borrower-student-box')).toBeVisible();
    await expect(page.locator('.js-borrower-staff-box')).not.toBeVisible();

    // Toggle borrower type to Staff
    await page.locator('#issue_borrower_type').selectOption('staff');
    await expect(page.locator('.js-borrower-staff-box')).toBeVisible();
    await expect(page.locator('.js-borrower-student-box')).not.toBeVisible();

    // Toggle back to Student
    await page.locator('#issue_borrower_type').selectOption('student');
    await expect(page.locator('.js-borrower-student-box')).toBeVisible();
    await expect(page.locator('.js-borrower-staff-box')).not.toBeVisible();

    await issueModal.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(issueModal).not.toBeVisible();

    expect(errors.filter(e => !e.includes('favicon'))).toHaveLength(0);
  });

  test('36.03: Library analytics and reporting dashboard loads KPI cards, circulation analytics, and borrower tables', async ({ page }) => {
    const errors = [];
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    await page.goto('student_management/index.php?module=library_analytics.php', { waitUntil: 'domcontentloaded' });

    // Assert KPI Container & Cards
    const kpiContainer = page.locator('#library-analytics-stats-container, .perf-kpi-row');
    await expect(kpiContainer).toBeVisible({ timeout: 15000 });

    const totalBooksStat = page.locator('#stat-total-books');
    await expect(totalBooksStat).toBeVisible();
    const totalVal = await totalBooksStat.innerText();
    expect(parseInt(totalVal.replace(/,/g, ''), 10)).toBeGreaterThan(0);

    const activeLoansStat = page.locator('#stat-active-loans');
    await expect(activeLoansStat).toBeVisible();
    const activeVal = await activeLoansStat.innerText();
    expect(parseInt(activeVal.replace(/,/g, ''), 10)).toBeGreaterThanOrEqual(1);

    // Assert Charts or Activity Sections
    await expect(page.locator('.sa-module-page')).toBeVisible();

    expect(errors.filter(e => !e.includes('favicon'))).toHaveLength(0);
  });
});
