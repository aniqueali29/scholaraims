// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

async function cancelTestAudit(page, name) {
  await expect(page.locator('#auditWorkbenchContainer')).toContainText(name);
  await page.locator('[data-bs-target="#cancelAuditModal"]').click();
  await page.locator('#cancelAuditReason').fill('E2E_TEST completed');
  await page.locator('#btnConfirmCancelAudit').click();
  await page.locator('#smartConfirmBtn').click();
  await expect(page.locator('#auditWorkbenchContainer')).toHaveCount(0);
}

test.describe('Milestone 5 — Physical Stock-Take & Shelf Audit Reconciliation', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('29.01: Stock audit route renders sessions dashboard', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_audit.php', { waitUntil: 'domcontentloaded' });

    await expect(page).toHaveURL(/library[-_]audit/);
    await expect(page.locator('.library-audit-page-wrap')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.lib-table-card')).toBeVisible();
  });

  test('29.02: New Audit Session modal renders scope dropdowns and allows session initialization', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_audit.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.library-audit-page-wrap')).toBeVisible({ timeout: 15000 });

    // Click New Audit Session button (header)
    const newBtn = page.locator('button[data-bs-target="#newAuditSessionModal"]').first();
    await expect(newBtn).toBeVisible();
    await newBtn.click();

    // Verify modal is open
    const modal = page.locator('#newAuditSessionModal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('input[name="session_name"]')).toBeVisible();
    await expect(modal.locator('select[name="target_rack"]')).toBeVisible();
    await expect(modal.locator('select[name="target_category"]')).toBeVisible();

    // Submit session creation
    const name = 'E2E_TEST_Stock_' + Date.now();
    await modal.locator('input[name="session_name"]').fill(name);
    await modal.locator('#btnCreateSessionSubmit').click();

    // Should redirect to active workbench with scanner terminal
    await expect(page.locator('#auditWorkbenchContainer')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#auditScanBarcodeInput')).toBeVisible();
    await expect(page.locator('#kpiExpTitles')).toBeVisible();
    await cancelTestAudit(page, name);
  });

  test('29.03: Live Scanner Terminal accepts input and updates progress in real time', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_audit.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.library-audit-page-wrap')).toBeVisible({ timeout: 15000 });

    // Initialize a fresh audit session specifically for live scanning test
    const newBtn = page.locator('button[data-bs-target="#newAuditSessionModal"]').first();
    await expect(newBtn).toBeVisible();
    await newBtn.click();

    const modal = page.locator('#newAuditSessionModal');
    await expect(modal).toBeVisible();
    const name = 'E2E_TEST_Scanner_' + Date.now();
    await modal.locator('input[name="session_name"]').fill(name);
    await modal.locator('#btnCreateSessionSubmit').click();

    // Strictly expect the active workbench and barcode input
    await expect(page.locator('#auditWorkbenchContainer')).toBeVisible({ timeout: 15000 });
    const scanInput = page.locator('#auditScanBarcodeInput');
    await expect(scanInput).toBeVisible({ timeout: 15000 });

    // Extract ISBN from snapshot item table
    const isbnEl = page.locator('#auditItemsTableBody .badge-rack').first();
    await expect(isbnEl).toBeVisible({ timeout: 10000 });
    const isbnToScan = (await isbnEl.textContent())?.trim();
    expect(isbnToScan).toBeTruthy();

    // Submit live barcode scan
    await scanInput.fill(/** @type {string} */ (isbnToScan));
    await scanInput.press('Enter');

    // Strictly assert scan feedback is rendered
    await expect(page.locator('#auditLastScanFeedback')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#auditLastScanFeedbackText')).toContainText('Recorded scan');

    // Strictly assert scanned copy KPI counter incremented from 0
    await expect(page.locator('#kpiScannedCopies')).not.toHaveText('0', { timeout: 10000 });
    if (process.env.E2E_STOCK_RECONCILE === '1') {
      expect(new URL(page.url()).hostname).toBe('127.0.0.1');
      expect(process.env.DB_NAME).toMatch(/^DEV_TEST_exam_[a-z0-9]+$/i);
      expect(isbnToScan).toBe('9780306406157');
      await page.locator('[data-bs-target="#reconcileModal"]').click();
      await page.locator('#reconcileReasonInput').fill('E2E_TEST synthetic stock count');
      await page.locator('#btnConfirmReconcile').click();
      const response = page.waitForResponse(r => r.request().postData()?.includes('reconcile_session'));
      await page.locator('#smartConfirmBtn').click();
      expect((await (await response).json()).success).toBe(true);
      await expect(page.locator('#auditWorkbenchContainer')).toHaveCount(0);
      return;
    }
    await cancelTestAudit(page, name);
  });
});
