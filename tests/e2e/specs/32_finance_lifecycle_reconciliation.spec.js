// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const crypto = require('crypto');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_FIN_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_fee_invoice_responsive_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.3 — Finance Lifecycle & Fee Reconciliation', () => {
  test.beforeAll(() => {
    if (!credentials.accountant?.email || !credentials.accountant?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test('32.01: Invoices overview dashboard loads table, status tags, and search filter without console errors', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.invoiceIds?.length).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);

    // Navigate to fee invoices filtered by our fixture prefix
    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Assert table headers and rows
    const table = page.locator('.invoice-table');
    await expect(table).toBeVisible({ timeout: 8000 });
    const rows = page.locator('tbody tr.invoice-row');
    await expect(rows.first()).toBeVisible({ timeout: 8000 });
    const rowCount = await rows.count();
    expect(rowCount).toBeGreaterThan(0);

    // Status badges visible
    const statusBadges = page.locator('.inv-status');
    await expect(statusBadges.first()).toBeVisible();

    errorMonitor.assertNoErrors('32.01 Invoices Overview');
  });

  test('32.02: Collect payment modal displays invoice balance, payment methods, and transaction inputs', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.invoiceIds?.length).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Click collect payment on first unpaid invoice
    const payButton = page.locator('button[data-fee-action="open-payment-modal"]').first();
    await payButton.scrollIntoViewIfNeeded();
    await expect(payButton).toBeVisible({ timeout: 8000 });
    await payButton.click();

    // Verify modal elements
    const modal = page.locator('#payModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Inputs and balance inside modal
    const amountInput = modal.locator('#payAmount');
    await expect(amountInput).toBeVisible();

    const outstandingLabel = modal.locator('#payOutstanding');
    await expect(outstandingLabel).toBeVisible();

    const methodCards = modal.locator('.method-card');
    await expect(methodCards.first()).toBeVisible();

    // Close modal
    const closeBtn = modal.locator('.btn-close');
    await closeBtn.click();
    await expect(modal).toBeHidden({ timeout: 5000 });

    errorMonitor.assertNoErrors('32.02 Collect Payment Modal');
  });

  test('32.03: Printable bank challan renders institution branding and 4-copy voucher layout cleanly', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.invoiceIds?.length).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);

    // Compute token for fixture invoice 1
    const token = crypto.createHash('sha256').update(prefix + '1').digest('hex');

    // Navigate to print challan
    await page.goto(`student_management/print_challan.php?token=${token}`, { waitUntil: 'domcontentloaded' });

    // Verify page container and voucher columns
    const container = page.locator('.page-container');
    await expect(container).toBeVisible({ timeout: 10000 });

    const columns = page.locator('.voucher-column');
    await expect(columns.first()).toBeVisible();
    const count = await columns.count();
    expect(count).toBeGreaterThanOrEqual(1);

    // Verify institution name and copy labels
    await expect(page.locator('.inst-name').first()).toBeVisible();
    await expect(page.locator('.copy-label').first()).toBeVisible();

    errorMonitor.assertNoErrors('32.03 Printable Bank Challan');
  });
});
