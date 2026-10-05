// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const fixtureScript = path.resolve(__dirname, '../setup_lifecycle_transfer_fixture.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
const prefix = `E2E_LC_TRF_${Date.now().toString(36).toUpperCase()}`;
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Lifecycle pending shift transfer modal', () => {
  test.beforeAll(() => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin credentials not configured');
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (credentials.admin?.email && credentials.admin?.password) {
      runFixture('cleanup');
    }
  });

  test('shows pending voucher panel instead of editable shift transfer form', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);

    await page.goto(`student_management/students.php?context=admission&search_roll=${encodeURIComponent(fixture.roll)}`, { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle').catch(() => {});

    await page.locator(`#studentActionsMenu${fixture.studentId}`).click();
    const lifecycleButton = page.locator(`.js-btn-lifecycle[data-student-id="${fixture.studentId}"]`).first();
    await expect(lifecycleButton).toBeVisible({ timeout: 10000 });
    await lifecycleButton.click();

    const modal = page.locator('#admissionLifecycleModal');
    await expect(modal).toBeVisible({ timeout: 8000 });
    await expect(modal.locator('#lifecycleModalStatusPill')).toHaveText(/PENDING TRANSFER/i);

    const pendingAction = modal.locator('.js-lifecycle-act-btn[data-action="transfer_shift_pending"]');
    await expect(pendingAction).toBeVisible();
    await expect(modal.locator('.js-lifecycle-act-btn[data-action="transfer_shift"]')).toHaveCount(0);

    await expect(modal.locator('#lifecycleActionFormTitle')).toHaveText(/Shift Transfer Pending/i);
    await expect(modal.getByText(/Shift transfer is pending payment/i)).toBeVisible();
    await expect(modal.getByText(/Morning to Evening/i).first()).toBeVisible();
    await expect(modal.locator('#submitLifecycleActionBtn')).toBeHidden();
    await expect(modal.locator('#lifecycleFormAction')).toHaveValue('');
    await expect(modal.locator('select[name="new_shift"]')).toHaveCount(0);
    await expect(modal.getByRole('link', { name: /Print Voucher/i })).toBeVisible();
    await expect(modal.getByRole('link', { name: /Collect Fee/i })).toBeVisible();

    errorMonitor.assertNoErrors('65.01 Pending transfer modal');
  });
});
