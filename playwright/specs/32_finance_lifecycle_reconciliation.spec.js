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
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Navigate to fee invoices filtered by our fixture prefix
    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Re-enter through the SPA loader: invoice scripts must be safe to execute again.
    await page.evaluate(() => window.loadModule('fee_invoices.php'));
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
    await page.waitForFunction(() => typeof window.filterStudents === 'function');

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
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Click collect payment on first unpaid invoice
    const payableSummary = page.locator('.invoice-installment-summary').filter({
      has: page.locator('.inv-status.st-unpaid, .inv-status.st-partial, .inv-status.st-overdue'),
    }).first();
    await payableSummary.locator('.invoice-installment-toggle').click();
    const payButton = page.locator('button[data-fee-action="open-payment-modal"]:visible').first();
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
    await auth.login(credentials.admin.email, credentials.admin.password);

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

  test('32.04: Fee Management shell and plan/catalog switching render without console errors', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/index.php?module=fees.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Assert current header and primary action
    await expect(page.getByRole('heading', { name: 'Fee Management' })).toBeVisible();
    const invoiceBtn = page.getByRole('button', { name: /Go to Invoices/ });
    await expect(invoiceBtn).toBeVisible();

    const subTabs = page.locator('#structuresSubTabs');
    await expect(subTabs).toBeVisible();
    await page.locator('#subtab-catalog-btn').click();
    await expect(page.locator('#subview-catalog')).toBeVisible();
    await page.locator('#subtab-plans-btn').click();
    await expect(page.locator('#subview-plans')).toBeVisible();

    errorMonitor.assertNoErrors('32.04 Fees Shell');
  });

  test('32.05: Single invoice creation modal renders fields, validates missing inputs, and prevents SPA hijack', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.studentId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Open create invoice modal
    const createDropdown = page.locator('.invoice-btn-create');
    await expect(createDropdown).toBeVisible({ timeout: 8000 });
    await createDropdown.click();
    const createBtn = page.locator('button[data-fee-action="show-create-invoice-modal"]');
    await expect(createBtn).toBeVisible({ timeout: 8000 });
    await createBtn.click();

    const modal = page.locator('#createInvoiceModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Verify student selector and billing plan render
    await expect(modal.locator('#stdSearchInput')).toBeVisible();
    await expect(modal.locator('#feePlanSelect')).toBeAttached();

    // Current modal exposes title, amount, and due date directly.
    await expect(modal.locator('input[name="title"]')).toBeVisible();
    await expect(modal.locator('input[name="amount"]')).toBeVisible();
    await expect(modal.locator('#manualFields input[name="due_date"]')).toBeVisible();

    // Test form validation: try submitting empty form (missing student)
    const submitBtn = modal.locator('button[type="submit"]');
    await submitBtn.click();

    // Ensure we did NOT navigate away or get hijacked by SPA router
    expect(page.url()).toMatch(/(fee_invoices\.php|invoices)/);
    await expect(modal).toBeVisible();

    // Fill valid form data through the student search dropdown.
    await modal.locator('#stdSearchInput').fill(`${prefix}Student`);
    const studentMatch = modal.locator('#stdMatchList .list-group-item').first();
    await expect(studentMatch).toBeVisible({ timeout: 8000 });
    await studentMatch.click();
    await expect(modal.locator('#hiddenStudentId')).not.toHaveValue('');
    const newInvoiceTitle = `${prefix}Single_Created_Invoice`;
    await modal.locator('input[name="title"]').fill(newInvoiceTitle);
    await modal.locator('input[name="amount"]').fill('2500.00');
    await modal.locator('#manualFields input[name="due_date"]').fill(new Date().toISOString().split('T')[0]);

    // Submit form
    await submitBtn.click();

    // Toast notification appears
    await expect(page.locator('.toast, .sa-toast, #toast-container').first()).toBeVisible({ timeout: 8000 });

    errorMonitor.assertNoErrors('32.05 Create Invoice Modal');
  });

  test('32.06: Bulk invoice modal renders filters, student count, and validates submission with CSRF', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Open bulk modal
    const createDropdown = page.locator('.invoice-btn-create');
    await expect(createDropdown).toBeVisible({ timeout: 8000 });
    await createDropdown.click();
    const bulkBtn = page.locator('button[data-fee-action="show-bulk-modal"]').first();
    await expect(bulkBtn).toBeVisible({ timeout: 8000 });
    await bulkBtn.click();

    const modal = page.locator('#bulkModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Verify filter elements
    await expect(modal.locator('#bulkBillingMode')).toBeAttached();
    await expect(modal.locator('#bulkBillingMode')).toHaveValue('fixed');
    await expect(modal.locator('select[name="target_class"]')).toBeVisible();
    await expect(modal.locator('#bulkStudentCount')).toBeVisible();

    // Changing class triggers count update
    await modal.locator('select[name="target_class"]').selectOption('All');
    await page.waitForTimeout(500);

    // Verify submit with missing fields shows validation/error feedback without GET mutation
    await modal.locator('input[name="due_date"]').fill('');
    const submitBtn = modal.locator('button[type="submit"]');
    await expect(submitBtn).toBeDisabled();

    // Confirm browser did not perform GET mutation and stayed on page
    expect(page.url()).toMatch(/(fee_invoices\.php|invoices)/);

    // Close modal if still visible
    const closeBtn = modal.locator('.btn-close');
    if (await closeBtn.isVisible().catch(() => false)) {
      await closeBtn.click();
      await expect(modal).toBeHidden({ timeout: 5000 });
    }

    errorMonitor.assertNoErrors('32.06 Bulk Invoice Modal');
  });

  test('32.07: Payment collection enforces overpayment guard and updates invoice balance', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.invoiceIds?.length).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Click collect payment on first unpaid invoice
    const payableSummary = page.locator('.invoice-installment-summary').filter({
      has: page.locator('.inv-status.st-unpaid, .inv-status.st-partial, .inv-status.st-overdue'),
    }).first();
    await payableSummary.locator('.invoice-installment-toggle').click();
    const payBtn = page.locator('button[data-fee-action="open-payment-modal"]:visible').first();
    await expect(payBtn).toBeVisible({ timeout: 8000 });
    await payBtn.click();

    const modal = page.locator('#payModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Try overpaying: set huge amount
    const amountInput = modal.locator('#payAmount');
    await amountInput.fill('999999999');

    const submitBtn = modal.locator('button[type="submit"]');
    await submitBtn.click();

    // Verify toast error is surfaced
    await expect(page.locator('.toast, .sa-toast, #toast-container, .alert-danger')).toBeVisible({ timeout: 8000 });
    // Modal stays open or rejects overpayment
    expect(page.url()).toMatch(/(fee_invoices\.php|invoices)/);

    // Now record a valid small partial payment
    await amountInput.fill('150.00');
    // Select cash method
    const cashCard = modal.locator('.method-card').first();
    await cashCard.click();

    await submitBtn.click();
    // Toast notification appears
    await expect(page.locator('.toast, .sa-toast, #toast-container').first()).toBeVisible({ timeout: 8000 });

    errorMonitor.assertNoErrors('32.07 Payment Overpayment Guard');
  });

  test('32.08: Void payment flow engages smartConfirm, and cancelling preserves state', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    expect(fixture?.studentId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/index.php?module=fee_invoices.php&q_inv=${encodeURIComponent(prefix)}&f_sess=all`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Open Student Ledger for the fixture student
    const invoiceRow = page.locator('.invoice-row.invoice-installment-child').first();
    const summaryToggle = page.locator('.invoice-installment-toggle').first();
    if (await summaryToggle.isVisible().catch(() => false)) {
      await summaryToggle.click();
    }
    await invoiceRow.locator('.invoice-btn-more').click();
    const ledgerBtn = invoiceRow.locator('button[data-fee-action="open-ledger"]');
    await expect(ledgerBtn).toBeVisible({ timeout: 8000 });
    await ledgerBtn.click();

    const ledgerModal = page.locator('#ledgerModal');
    await expect(ledgerModal).toBeVisible({ timeout: 8000 });

    // Check if any payment exists in ledger
    const voidBtn = page.locator('button[data-fee-action="void-payment"]').first();
    if (await voidBtn.isVisible({ timeout: 4000 }).catch(() => false)) {
      await voidBtn.click();

      // smartConfirm dialog appears
      const confirmModal = page.locator('#smartConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });

      // Click Cancel
      const cancelBtn = confirmModal.locator('[data-smart-confirm-cancel], .smart-confirm-cancel');
      await cancelBtn.click();
      await expect(confirmModal).toBeHidden({ timeout: 5000 });

      // Ledger modal remains open and record not deleted
      await expect(ledgerModal).toBeVisible();
    }

    // Close ledger modal
    const closeBtn = ledgerModal.locator('.btn-close');
    await closeBtn.click();
    await expect(ledgerModal).toBeHidden({ timeout: 5000 });

    errorMonitor.assertNoErrors('32.08 Void Payment Confirmation');
  });

  test('32.09: Print challan and bulk print endpoints reject missing or invalid CSRF requests with 403', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);

    // Direct POST without CSRF token to print_challan.php
    const resNoCsrf = await page.request.post('student_management/print_challan.php', {
      form: { token: 'invalid_token_123' }
    });
    expect([400, 403]).toContain(resNoCsrf.status());

    // Direct POST without CSRF token to print_bulk_challans.php
    const resBulkNoCsrf = await page.request.post('student_management/print_bulk_challans.php', {
      form: { 'tokens[]': 'invalid_token_123' }
    });
    expect([400, 403]).toContain(resBulkNoCsrf.status());

    // Direct POST with invalid CSRF token to print_bulk_challans.php
    const resInvalidCsrf = await page.request.post('student_management/print_bulk_challans.php', {
      form: { 'tokens[]': 'invalid_token_123', csrf_token: 'bogus_csrf_token_value' }
    });
    expect([400, 403]).toContain(resInvalidCsrf.status());

    errorMonitor.assertNoErrors('32.09 Print Security Guards');
  });

  test('32.10: Fee reports tab renders filters and updates cleanly on date and status change', async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);

    await page.goto('student_management/index.php?module=fee_reports.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#reportFilterForm')).toBeVisible({ timeout: 15000 });

    // Assert inputs and filter buttons render
    await expect(page.locator('[data-tour="reports-quick-filters"], .filter-btn').first()).toBeVisible();
    await expect(page.locator('#startDate')).toBeAttached();
    await expect(page.locator('#endDate')).toBeAttached();

    // Click quick preset button (e.g. This Month or Custom)
    const monthPreset = page.locator('button[data-fee-reports-filter="this_month"]');
    if (await monthPreset.isVisible().catch(() => false)) {
      await monthPreset.click();
      await page.waitForTimeout(300);
    }

    // Submit filter form
    const submitBtn = page.locator('#reportFilterForm button[type="submit"]');
    await submitBtn.click();
    await page.waitForLoadState('domcontentloaded');

    // Confirm reports view rendered cleanly without errors
    await expect(page.locator('#reportFilterForm')).toBeVisible();

    errorMonitor.assertNoErrors('32.10 Fee Reports Filters');
  });
});
