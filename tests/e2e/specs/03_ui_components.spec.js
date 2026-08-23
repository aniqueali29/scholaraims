// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 5 — Critical Modern UI Components & Dialogs', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    // Fail immediately if any native dialog (alert, confirm, prompt) is triggered
    page.on('dialog', async (dialog) => {
      const type = dialog.type();
      const message = dialog.message();
      await dialog.dismiss().catch(() => {});
      throw new Error(`UNEXPECTED NATIVE BROWSER DIALOG DETECTED: [${type}] "${message}". ScholarAIMS must use in-page smartConfirm or custom toast UI.`);
    });

    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
  });

  test('03.01: Custom Toast Notification system renders success and error toasts', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Trigger success toast
    await page.evaluate(() => {
      if (typeof window['showToast'] === 'function') {
        window['showToast']('E2E Success Operation Verified', 'success', 4000);
      }
    });

    const successToast = page.locator('.toast-container .toast.bg-success, .toast-container .toast:has-text("E2E Success Operation Verified")');
    await expect(successToast).toBeVisible({ timeout: 5000 });
    await expect(successToast).toContainText('E2E Success Operation Verified');

    // Trigger error toast
    await page.evaluate(() => {
      if (typeof window['showToast'] === 'function') {
        window['showToast']('E2E Validation Alert Verified', 'danger', 4000);
      }
    });

    const errorToast = page.locator('.toast-container .toast.bg-danger, .toast-container .toast:has-text("E2E Validation Alert Verified")');
    await expect(errorToast).toBeVisible({ timeout: 5000 });
    await expect(errorToast).toContainText('E2E Validation Alert Verified');

    errorMonitor.assertNoErrors('Toast notification test');
  });

  test('03.02: In-Page Smart Confirmation component opens, handles Cancel/Confirm without native dialogs', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Trigger smartConfirm with positional arguments (title, message, onConfirm)
    const resultPromise = page.evaluate(() => {
      return new Promise((resolve) => {
        if (typeof window['smartConfirm'] === 'function') {
          window['smartConfirm'](
            'E2E Confirm Test',
            'Are you sure you want to test smart confirmation?',
            () => resolve('CONFIRMED')
          );
        } else {
          resolve('NOT_AVAILABLE');
        }
      });
    });

    // Verify in-page modal is visible
    const modal = page.locator('#smartConfirmModal');
    await expect(modal).toBeVisible({ timeout: 5000 });
    await expect(modal).toContainText('E2E Confirm Test');

    // Click Confirm button
    const confirmBtn = modal.locator('#smartConfirmBtn, .smart-confirm-btn');
    await confirmBtn.click();

    // Verify promise resolved to CONFIRMED
    const resolution = await resultPromise;
    expect(resolution).toBe('CONFIRMED');

    // Verify modal is closed
    await expect(modal).not.toBeVisible({ timeout: 5000 });

    errorMonitor.assertNoErrors('Smart confirmation test');
  });

  test('03.03: Modal Lifecycle: Opens, renders form controls, closes cleanly without backdrop corruption', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // Navigate to departments module
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('departments.php');
      }
    });

    await expect(page.locator('#module-content')).toBeVisible({ timeout: 15000 });

    // Find and click the Add Department button (which triggers #addDeptModal)
    const addBtn = page.locator('button[data-bs-target="#addDeptModal"], button:has-text("New Department"), button:has-text("Add Department")').first();
    await expect(addBtn).toBeVisible({ timeout: 10000 });
    await addBtn.click();

    // Verify modal opens
    const modal = page.locator('#addDeptModal');
    await expect(modal).toBeVisible({ timeout: 5000 });

    // Verify form input inside modal
    const deptNameInput = modal.locator('input[name="dept_name"]');
    await expect(deptNameInput).toBeVisible();

    // Close modal via close/cancel button
    const cancelBtn = modal.locator('button.btn-close, button[data-bs-dismiss="modal"]:has-text("Cancel")').first();
    await cancelBtn.click();

    // Verify modal closes
    await expect(modal).not.toBeVisible({ timeout: 5000 });

    // Verify no lingering backdrops and body is unlocked
    const backdrop = page.locator('.modal-backdrop');
    await expect(backdrop).toHaveCount(0);

    const isBodyLocked = await page.evaluate(() => document.body.classList.contains('modal-open'));
    expect(isBodyLocked).toBe(false);

    errorMonitor.assertNoErrors('Modal lifecycle test');
  });
});
