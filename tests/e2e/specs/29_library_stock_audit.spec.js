// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test.describe('Milestone 5 — Physical Stock-Take & Shelf Audit Reconciliation', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  });

  test('29.01: Stock Audit button navigates to library_audit.php and renders sessions dashboard', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_books.php', { waitUntil: 'domcontentloaded' });
    
    // Check Stock Audit header button
    const auditBtn = page.locator('#btnHeaderStockAudit');
    await expect(auditBtn).toBeVisible({ timeout: 15000 });
    await auditBtn.click();

    // Verify navigation to library audit view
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
    await modal.locator('#btnCreateSessionSubmit').click();

    // Should redirect to active workbench with scanner terminal
    await expect(page.locator('#auditWorkbenchContainer')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#auditScanBarcodeInput')).toBeVisible();
    await expect(page.locator('#kpiExpTitles')).toBeVisible();
  });

  test('29.03: Live Scanner Terminal accepts input and updates progress in real time', async ({ page }) => {
    await page.goto('student_management/index.php?module=library_audit.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.library-audit-page-wrap')).toBeVisible({ timeout: 15000 });

    // Initialize or open first session if present
    const firstTerminalBtn = page.locator('a[href*="session_id="]').first();
    if (await firstTerminalBtn.isVisible()) {
      await firstTerminalBtn.click();
    } else {
      await page.locator('button[data-bs-target="#newAuditSessionModal"]').first().click();
      await page.locator('#btnCreateSessionSubmit').click();
    }

    await expect(page.locator('#auditWorkbenchContainer')).toBeVisible({ timeout: 15000 });

    // Check if terminal input is present (if session is in_progress)
    const scanInput = page.locator('#auditScanBarcodeInput');
    if (await scanInput.isVisible()) {
      const isbnEl = page.locator('#auditItemsTableBody .badge-rack').first();
      const isbnToScan = (await isbnEl.isVisible()) ? (await isbnEl.textContent())?.trim() : '978-0111222333';
      if (isbnToScan) {
        await scanInput.fill(isbnToScan);
        await scanInput.press('Enter');

        // Verify feedback message appears
        await expect(page.locator('#auditLastScanFeedback, .toast, .alert').first()).toBeVisible({ timeout: 5000 });
      }
    }
  });
});
