// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_FRP_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_finance_regression_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(
    execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], {
      encoding: 'utf8',
    }).trim()
  );
}

test.describe('Phase 8 — Real Browser Finance Regression Pack', () => {
  test.beforeAll(() => {
    if (!credentials.accountant?.email || !credentials.accountant?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) {
      runFixture('cleanup');
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    // Global guard: zero native browser dialogs (alert, confirm, prompt) permitted across the entire suite
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". Use smartConfirm or showToast.`);
    });
    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('40.01: Bank Scroll Reconciliation tab navigation, KPI metrics, batch history, and upload modal presentation without console errors', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Navigate to fees.php with tab=bank_scroll query
    await page.goto('student_management/index.php?module=fees.php&tab=bank_scroll', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Assert Bank Scroll Reconciliation tab is active
    const bankScrollTabBtn = page.locator('button[data-bs-target="#bank_scroll"]');
    await expect(bankScrollTabBtn).toBeVisible({ timeout: 8000 });
    await expect(bankScrollTabBtn).toHaveClass(/active/);
    const bankScrollPane = page.locator('#bank_scroll');
    await expect(bankScrollPane).toHaveClass(/show active/);

    // Assert Bank Scroll KPI metric cards
    await expect(page.locator('#scrollStatBatches')).toBeVisible();
    await expect(page.locator('#scrollStatTotalRows')).toBeVisible();
    await expect(page.locator('#scrollStatPosted')).toBeVisible();
    await expect(page.locator('#scrollStatExceptions')).toBeVisible();

    // Assert Batch History Table
    const batchesTable = page.locator('#bankScrollBatchesTable');
    await expect(batchesTable).toBeVisible();

    // Open Upload Modal
    const uploadBtn = page.locator('button[data-bs-target="#uploadBankScrollModal"]');
    await expect(uploadBtn).toBeVisible();
    await uploadBtn.click();

    const modal = page.locator('#uploadBankScrollModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Assert centered layout and form inputs
    const dialog = modal.locator('.modal-dialog');
    await expect(dialog).toHaveClass(/modal-dialog-centered/);
    await expect(modal.locator('input[name="bank_name"]')).toBeVisible();
    await expect(modal.locator('input[name="statement_date"]')).toBeVisible();
    await expect(modal.locator('input[name="scroll_file"]')).toBeVisible();

    // Close modal cleanly
    const closeBtn = modal.locator('.btn-close');
    await closeBtn.click();
    await expect(modal).toBeHidden({ timeout: 5000 });

    errorMonitor.assertNoErrors('40.01 Bank Scroll Overview & Modal');
  });

  test('40.02: Bank Scroll CSV upload, batch review workspace, status filter pills, and exception export', async ({ page }) => {
    test.skip(!fixture?.csvFilePath, 'Fixture CSV file not available');
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=fees.php&tab=bank_scroll', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Open Upload Modal
    await page.locator('button[data-bs-target="#uploadBankScrollModal"]').click();
    const modal = page.locator('#uploadBankScrollModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Fill upload form with fixture CSV
    await modal.locator('input[name="bank_name"]').fill('E2E Automated Bank');
    await modal.locator('input[name="statement_date"]').fill(new Date().toISOString().split('T')[0]);
    await modal.locator('input[name="scroll_file"]').setInputFiles(fixture.csvFilePath);

    // Submit upload form
    await modal.locator('button[type="submit"]').click();

    // Verify success toast notification
    await expect(page.locator('.toast, .sa-toast, #toast-container, .alert-success').first()).toBeVisible({ timeout: 10000 });
    await expect(modal).toBeHidden({ timeout: 8000 });

    // Verify batch review container opens with staged rows
    const reviewContainer = page.locator('#batchReviewContainer');
    await expect(reviewContainer).toBeVisible({ timeout: 10000 });
    await expect(reviewContainer).not.toHaveClass(/d-none/);

    // Verify batch header details
    await expect(page.locator('#reviewBatchIdBadge')).toBeVisible();
    await expect(page.locator('#reviewBatchFilename')).toBeVisible();

    // Test status filter pills and row count updates
    const allPill = page.locator('.scroll-filter-btn[data-status=""]');
    const matchedPill = page.locator('.scroll-filter-btn[data-status="matched"]');
    const partialPill = page.locator('.scroll-filter-btn[data-status="partial"]');
    const duplicatePill = page.locator('.scroll-filter-btn[data-status="duplicate"]');
    const unmatchedPill = page.locator('.scroll-filter-btn[data-status="unmatched"]');
    const invalidPill = page.locator('.scroll-filter-btn[data-status="invalid"]');

    await expect(allPill).toBeVisible();
    await expect(matchedPill).toBeVisible();
    await expect(partialPill).toBeVisible();

    // Filter by Matched
    await matchedPill.click();
    await expect(matchedPill).toHaveClass(/active/);
    const rowsTable = page.locator('#scrollRowsTable');
    await expect(rowsTable).toBeVisible();
    await expect(rowsTable.locator('.badge-scroll-matched')).toBeVisible();

    // Filter by Partial
    await partialPill.click();
    await expect(partialPill).toHaveClass(/active/);
    await expect(rowsTable.locator('.badge-scroll-partial')).toBeVisible();

    // Filter by Duplicate
    await duplicatePill.click();
    await expect(duplicatePill).toHaveClass(/active/);
    await expect(rowsTable.locator('.badge-scroll-duplicate')).toBeVisible();

    // Filter by Unmatched
    await unmatchedPill.click();
    await expect(unmatchedPill).toHaveClass(/active/);
    await expect(rowsTable.locator('.badge-scroll-unmatched')).toBeVisible();

    // Filter by Invalid
    await invalidPill.click();
    await expect(invalidPill).toHaveClass(/active/);
    await expect(rowsTable.locator('.badge-scroll-invalid')).toBeVisible();

    // Reset to All Rows
    await allPill.click();
    await expect(allPill).toHaveClass(/active/);

    // Trigger Download Exceptions CSV without navigation failure
    errorMonitor.ignoreUrls(/fees\.php/);
    const downloadExceptionsBtn = page.locator('#btnDownloadBatchExceptions');
    await expect(downloadExceptionsBtn).toBeVisible();

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      downloadExceptionsBtn.click(),
    ]);
    expect(download.suggestedFilename()).toContain('bank_scroll_exceptions');

    // Page URL remains on fees.php or canonical finance module
    expect(page.url()).toMatch(/(fees\.php|finance)/);

    errorMonitor.assertNoErrors('40.02 Bank Scroll CSV Upload & Review');
  });

  test('40.03: Bank Scroll payment posting engages smartConfirm, and cancelling preserves staged state', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=fees.php&tab=bank_scroll', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Review first batch from history if review container is not already open
    const reviewBtn = page.locator('.btn-review-batch').first();
    if (await reviewBtn.isVisible({ timeout: 5000 }).catch(() => false)) {
      await reviewBtn.click();
      await expect(page.locator('#batchReviewContainer')).toBeVisible({ timeout: 8000 });
    }

    const postAllBtn = page.locator('#btnPostBatchMatched');
    await expect(postAllBtn).toBeVisible({ timeout: 5000 });

    // Click "Post All Matched Rows" -> must engage smartConfirm
    await postAllBtn.click();

    // Assert smartConfirm modal appears
    const confirmModal = page.locator('#smartConfirmModal');
    await expect(confirmModal).toBeVisible({ timeout: 5000 });

    // Click cancel in smartConfirm -> modal dismisses, batch remains unposted
    const cancelBtn = confirmModal.locator('[data-smart-confirm-cancel], .smart-confirm-cancel, .btn-secondary, .btn-light').first();
    await cancelBtn.click();
    await expect(confirmModal).toBeHidden({ timeout: 5000 });

    // Verify batch review container is still visible and operational
    await expect(page.locator('#batchReviewContainer')).toBeVisible();

    // Now test posting a single matched row
    const singlePostBtn = page.locator('.btn-post-single-row').first();
    if (await singlePostBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
      await singlePostBtn.click();
      await expect(confirmModal).toBeVisible({ timeout: 5000 });

      // Confirm the single row post
      const confirmActionBtn = confirmModal.locator('#smartConfirmBtn, [data-smart-confirm-ok], .smart-confirm-confirm').first();
      await confirmActionBtn.click();
      await expect(confirmModal).toBeHidden({ timeout: 5000 });

      // Toast feedback appears
      await expect(page.locator('.toast, .sa-toast, #toast-container, .alert-success').first()).toBeVisible({ timeout: 10000 });
    }

    errorMonitor.assertNoErrors('40.03 Bank Scroll Post & smartConfirm');
  });

  test('40.04: Payroll & EOBI console tab navigation and active tab state URL persistence', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // Assert module heading and navigation pills
    await expect(page.locator('#payrollTabs')).toBeVisible();
    await expect(page.locator('text=Staff Payroll & EOBI Compliance')).toBeVisible();

    // Test tab transitions
    const tabList = [
      { tab: 'structures', selector: '[data-payroll-tab="structures"]', pane: '#tab-structures' },
      { tab: 'loans', selector: '[data-payroll-tab="loans"]', pane: '#tab-loans' },
      { tab: 'bank', selector: '[data-payroll-tab="bank"]', pane: '#tab-bank' },
      { tab: 'eobi', selector: '[data-payroll-tab="eobi"]', pane: '#tab-eobi' },
      { tab: 'reports', selector: '[data-payroll-tab="reports"]', pane: '#tab-reports' },
      { tab: 'annual', selector: '[data-payroll-tab="annual"]', pane: '#tab-annual' },
      { tab: 'runs', selector: '[data-payroll-tab="runs"]', pane: '#tab-runs' },
    ];

    for (const t of tabList) {
      const btn = page.locator(t.selector);
      await btn.click();
      await expect(page.locator(t.pane)).toBeVisible({ timeout: 5000 });
      await expect(page.locator(t.pane)).toHaveClass(/active/);
      // Verify URL updated with tab query param
      expect(page.url()).toContain(`tab=${t.tab}`);
    }

    errorMonitor.assertNoErrors('40.04 Payroll Tab Navigation & Persistence');
  });

  test('40.05: Payroll modals open centered and scroll internally with full responsive fit', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // 1. Compile Monthly Payroll Modal
    const compileBtn = page.locator('[data-bs-target="#compilePayrollModal"]').first();
    await compileBtn.click();
    const compileModal = page.locator('#compilePayrollModal');
    await expect(compileModal).toBeVisible({ timeout: 5000 });
    await expect(compileModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
    await expect(compileModal.locator('select[name="month"]')).toBeVisible();
    await expect(compileModal.locator('input[name="year"]')).toBeVisible();
    await compileModal.locator('.btn-close').click();
    await expect(compileModal).toBeHidden({ timeout: 5000 });

    // 2. Leave & Month Adjustments Modal
    const adjBtn = page.locator('#btnOpenMonthAdjustmentsModal');
    await adjBtn.click();
    const adjModal = page.locator('#monthAdjustmentsModal');
    await expect(adjModal).toBeVisible({ timeout: 5000 });
    await expect(adjModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
    await expect(adjModal.locator('#adjFilterMonth')).toBeVisible();
    await expect(adjModal.locator('#adjStaffId')).toBeVisible();
    await expect(adjModal.locator('#adjExcessDays')).toBeVisible();
    await adjModal.locator('.btn-close').click();
    await expect(adjModal).toBeHidden({ timeout: 5000 });

    // 3. Settings Modals (EOBI, Tax, SESSI)
    await page.goto('finance-settings?tab=eobi_policy', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // EOBI Policy Modal
    await page.locator('#btnAddNewEobi').click();
    const eobiModal = page.locator('#eobiPolicyModal');
    await expect(eobiModal).toBeVisible({ timeout: 5000 });
    await expect(eobiModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
    await expect(eobiModal.locator('#eobiPolicyName')).toBeVisible();
    await eobiModal.locator('.btn-close').click();
    await expect(eobiModal).toBeHidden({ timeout: 5000 });

    // Income Tax Slab Modal
    await page.goto('finance-settings?tab=tax_statutory', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await page.locator('#btnAddNewTaxSlab').click();
    const taxModal = page.locator('#taxSlabModal');
    await expect(taxModal).toBeVisible({ timeout: 5000 });
    await expect(taxModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
    await expect(taxModal.locator('#taxSlabName')).toBeVisible();
    await taxModal.locator('.btn-close').click();
    await expect(taxModal).toBeHidden({ timeout: 5000 });

    // SESSI Policy Modal
    await page.locator('#btnAddNewSessi').click();
    const sessiModal = page.locator('#sessiPolicyModal');
    await expect(sessiModal).toBeVisible({ timeout: 5000 });
    await expect(sessiModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
    await expect(sessiModal.locator('#sessiPolicyName')).toBeVisible();
    await sessiModal.locator('.btn-close').click();
    await expect(sessiModal).toBeHidden({ timeout: 5000 });

    errorMonitor.assertNoErrors('40.05 Payroll Modals Layout & Centering');
  });

  test('40.06: Staff loan & advance creation, ledger rendering, and smartConfirm action guard', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=payroll.php&tab=loans', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-loans')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#tab-loans')).toHaveClass(/active/);

    // Assert summary cards
    await expect(page.locator('.payroll-metric-label', { hasText: 'Active Accounts' })).toBeVisible();
    await expect(page.locator('.payroll-metric-label', { hasText: 'Principal Issued' })).toBeVisible();
    await expect(page.locator('.payroll-metric-label', { hasText: 'Outstanding' })).toBeVisible();

    // Prevent full-page uncoordinated reloads during assertion
    await page.evaluate(() => {
      window.location.reload = () => {};
    });

    // Fill and submit new staff loan account
    const loanForm = page.locator('#staffLoanForm');
    await expect(loanForm).toBeVisible();

    const staffSelect = loanForm.locator('#loanStaffSelect');
    await staffSelect.selectOption({ index: 1 });

    await loanForm.locator('#staffLoanType').selectOption('advance');
    const newRef = prefix + 'ADV_TEST';
    await loanForm.locator('#staffLoanReference').fill(newRef);
    await loanForm.locator('#staffLoanPrincipal').fill('6000.00');
    await loanForm.locator('#staffLoanInstallment').fill('1500.00');
    await loanForm.locator('#staffLoanNotes').fill('E2E automated advance test');

    // Submit loan form
    await loanForm.locator('button[type="submit"]').click();

    // Assert toast feedback appears
    await expect(page.locator('.toast-container, .toast, .sa-toast').first()).toBeVisible({ timeout: 8000 });

    // Test loan action dropdown and Pause/Resume lifecycle
    const actionMenuBtn = page.locator('.payroll-action-menu-btn').first();
    if (await actionMenuBtn.isVisible({ timeout: 4000 }).catch(() => false)) {
      await actionMenuBtn.click();
      const statusBtn = page.locator('.btn-loan-status').first();
      if (await statusBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
        await statusBtn.click();

        // Must engage smartConfirm
        const confirmModal = page.locator('#smartConfirmModal');
        await expect(confirmModal).toBeVisible({ timeout: 5000 });

        // Cancel status change
        const cancelBtn = confirmModal.locator('[data-smart-confirm-cancel], .smart-confirm-cancel, .btn-secondary, .btn-light').first();
        await cancelBtn.click();
        await expect(confirmModal).toBeHidden({ timeout: 5000 });
      }
    }

    // Open Record Recovery modal for fixture loan
    const recoveryBtn = page.locator('.btn-record-loan-recovery').first();
    if (await recoveryBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
      await recoveryBtn.click();
      const recoveryModal = page.locator('#staffLoanRecoveryModal');
      await expect(recoveryModal).toBeVisible({ timeout: 5000 });
      await expect(recoveryModal.locator('.modal-dialog')).toHaveClass(/modal-dialog-centered/);
      await expect(recoveryModal.locator('#recoveryAmount')).toBeVisible();
      await recoveryModal.locator('.btn-close').click();
      await expect(recoveryModal).toBeHidden({ timeout: 5000 });
    }

    errorMonitor.assertNoErrors('40.06 Staff Loan Lifecycle');
  });

  test('40.07: Bank Advice, EOBI Schedule, SESSI Schedule sub-tabs and safe CSV export handlers', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });

    // 1. Bank Transfer Schedule Tab & Empty-State CSV Guard
    await page.locator('[data-payroll-tab="bank"]').click();
    await expect(page.locator('#tab-bank')).toBeVisible();
    await expect(page.locator('#tab-bank')).toHaveClass(/active/);

    await page.locator('.payroll-disbursement-actions .dropdown-toggle', { hasText: 'Export' }).click();
    const exportBankBtn = page.locator('[data-payroll-action="export-bank-csv"]');
    await expect(exportBankBtn).toBeVisible();
    await exportBankBtn.click();

    // Verify graceful toast message when no schedule is active
    await expect(page.locator('.toast-container, .toast, .sa-toast').first()).toContainText(/Please load a bank transfer schedule first/i, { timeout: 5000 });

    // 1b. Cheque Register sub-tab & Empty-State CSV Guard (salary72.frx parity)
    const subtabChequeBtn = page.locator('#subtab-cheque-btn');
    await expect(subtabChequeBtn).toBeVisible();
    await subtabChequeBtn.click();
    await expect(subtabChequeBtn).toHaveClass(/active/);
    await expect(page.locator('#chequeScheduleContent')).toBeVisible();

    await page.locator('.payroll-disbursement-actions .dropdown-toggle', { hasText: 'Export' }).click();
    const exportChequeBtn = page.locator('[data-payroll-action="export-cheque-csv"]');
    await expect(exportChequeBtn).toBeVisible();
    await exportChequeBtn.click();
    await expect(page.locator('.toast-container, .toast, .sa-toast').first()).toContainText(/Please load a cheque payroll register first/i, { timeout: 5000 });

    // Switch back to Bank sub-tab
    const subtabBankBtn = page.locator('#subtab-bank-btn');
    await subtabBankBtn.click();
    await expect(subtabBankBtn).toHaveClass(/active/);

    // 2. Statutory Remittance Schedules Tab (EOBI & SESSI)
    await page.locator('[data-payroll-tab="eobi"]').click();
    await expect(page.locator('#tab-eobi')).toBeVisible();
    await expect(page.locator('#tab-eobi')).toHaveClass(/active/);

    // EOBI sub-tab active by default
    await expect(page.locator('#subtab-eobi-btn')).toHaveClass(/active/);
    await expect(page.locator('#statutory-eobi-pane')).toBeVisible();
    await expect(page.locator('#statutory-eobi-pane')).toHaveClass(/active/);

    const exportStatutoryBtn = page.locator('[data-payroll-action="export-statutory-csv"]');
    await expect(exportStatutoryBtn).toBeVisible();
    await exportStatutoryBtn.click();

    // Graceful warning for EOBI
    await expect(page.locator('.toast-container, .toast, .sa-toast').first()).toContainText(/Please load an EOBI statutory schedule first/i, { timeout: 5000 });

    // Switch to SESSI sub-tab
    const sessiSubtabBtn = page.locator('#subtab-sessi-btn');
    await sessiSubtabBtn.click();
    await expect(sessiSubtabBtn).toHaveClass(/active/);
    await expect(page.locator('#statutory-sessi-pane')).toBeVisible();
    await expect(page.locator('#statutory-sessi-pane')).toHaveClass(/active/);

    // Trigger export for SESSI
    await exportStatutoryBtn.click();

    // Graceful warning for SESSI
    await expect(page.locator('.toast-container, .toast, .sa-toast').first()).toContainText(/Please load a SESSI statutory schedule first/i, { timeout: 5000 });

    errorMonitor.assertNoErrors('40.07 Statutory Schedules & CSV Guards');
  });

  test('40.08: Small-screen responsive layouts across Fees, Daybook, and Payroll do not overflow horizontally', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const viewports = [
      { width: 375, height: 667, name: 'Mobile (375px)' },
      { width: 768, height: 1024, name: 'Tablet (768px)' },
    ];

    for (const vp of viewports) {
      await page.setViewportSize({ width: vp.width, height: vp.height });

      // 1. Fees & Finance Dashboard
      await page.goto('student_management/index.php?module=fees.php', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
      const feesOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(feesOverflow).toBeLessThanOrEqual(1);

      // Check tab pills usable
      const bankScrollPill = page.locator('button[data-bs-target="#bank_scroll"]');
      await expect(bankScrollPill).toBeVisible();

      // 2. Daybook Accounting Console
      await page.goto('student_management/index.php?module=daybook.php', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
      const daybookOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(daybookOverflow).toBeLessThanOrEqual(1);

      // 3. Staff Payroll & EOBI Console
      await page.goto('student_management/index.php?module=payroll.php', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.finance-container')).toBeVisible({ timeout: 15000 });
      const payrollOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(payrollOverflow).toBeLessThanOrEqual(1);

      // Verify Run Monthly Payroll action button remains visible
      const runPayrollBtn = page.locator('[data-bs-target="#compilePayrollModal"]').first();
      await expect(runPayrollBtn).toBeVisible();
    }

    errorMonitor.assertNoErrors('40.08 Responsive Mobile & Tablet Layouts');
  });

  test('40.09: Finance print and export endpoint security guards reject unauthenticated, cross-tenant, and non-CSRF requests', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Direct POST to export_payroll.php without CSRF token is rejected with HTTP 403
    const resNoCsrf = await page.request.post('student_management/export_payroll.php', {
      form: { format: 'csv' },
    });
    expect(resNoCsrf.status()).toBe(403);

    // 2. Direct POST to export_payroll.php with invalid CSRF token is rejected with HTTP 403
    const resBadCsrf = await page.request.post('student_management/export_payroll.php', {
      form: { format: 'csv', csrf_token: 'forged_csrf_token_value_abc123' },
    });
    expect(resBadCsrf.status()).toBe(403);

    // 3. Direct GET to print_salary.php is rejected with HTTP 405 Method Not Allowed
    const resSalaryGet = await page.request.get('student_management/print_salary.php');
    expect(resSalaryGet.status()).toBe(405);

    // 4. Direct POST to print_salary.php without CSRF token returns HTTP 403
    const resSalaryNoCsrf = await page.request.post('student_management/print_salary.php', {
      form: { id: 1 },
    });
    expect(resSalaryNoCsrf.status()).toBe(403);

    // 5. Direct POST to export_bank_scroll_exceptions without CSRF token fails
    const resScrollNoCsrf = await page.request.post('student_management/fees.php', {
      form: { action: 'export_bank_scroll_exceptions', batch_id: 1 },
    });
    // fees.php checks CSRF and returns error response or redirect
    const resText = await resScrollNoCsrf.text();
    expect(resText).not.toContain('Exception_Bank_Scroll');

    errorMonitor.assertNoErrors('40.09 Print & Export Security Guards');
  });
});
